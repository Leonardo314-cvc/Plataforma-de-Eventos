<?php
declare(strict_types=1);

/**
 * GET /api/chat/messages.php
 * Short polling & history endpoint per docs/04-api.md §3.
 * - Initial load (no since_id/before_id): last <= 50 messages in ASC order.
 * - Incremental polling (since_id >= 0): id > since_id in ASC order, max 50.
 * - Older history (before_id >= 1): id < before_id, max 30 returned in ASC order.
 * Releases PHP session lock (session_write_close) right after auth + room access check (RNF-16).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

$pdo = get_db_connection();
$authUser = require_auth($pdo);
$userId = (int) $authUser['id'];

$errors = [];

$roomIdCheck = validate_int($_GET['room_id'] ?? null, 1, null, true);
if (!$roomIdCheck['valid']) {
    $errors['room_id'] = (string) $roomIdCheck['error'];
}

$hasSinceId = isset($_GET['since_id']) && $_GET['since_id'] !== '';
$hasBeforeId = isset($_GET['before_id']) && $_GET['before_id'] !== '';

$sinceId = null;
if ($hasSinceId) {
    $sinceCheck = validate_int($_GET['since_id'], 0, null, true);
    if (!$sinceCheck['valid']) {
        $errors['since_id'] = (string) $sinceCheck['error'];
    } else {
        $sinceId = (int) $sinceCheck['value'];
    }
}

$beforeId = null;
if ($hasBeforeId) {
    $beforeCheck = validate_int($_GET['before_id'], 1, null, true);
    if (!$beforeCheck['valid']) {
        $errors['before_id'] = (string) $beforeCheck['error'];
    } else {
        $beforeId = (int) $beforeCheck['value'];
    }
}

if ($hasSinceId && $hasBeforeId) {
    $errors['since_id'] = 'No puedes combinar since_id y before_id en la misma consulta.';
}

$hasLimit = isset($_GET['limit']) && $_GET['limit'] !== '';
$limit = null;
if ($hasLimit) {
    $limitCheck = validate_int($_GET['limit'], 1, 50, true);
    if (!$limitCheck['valid']) {
        $errors['limit'] = (string) $limitCheck['error'];
    } else {
        $limit = (int) $limitCheck['value'];
    }
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$roomId = (int) $roomIdCheck['value'];

$roomStmt = $pdo->prepare(
    'SELECT r.id, r.room_type, r.is_active, m.role AS my_role
     FROM chat_rooms r
     LEFT JOIN chat_room_members m
        ON m.room_id = r.id AND m.user_id = :user_id
     WHERE r.id = :room_id
     LIMIT 1'
);
$roomStmt->execute([
    ':user_id' => $userId,
    ':room_id' => $roomId,
]);
$room = $roomStmt->fetch();

if ($room === false) {
    json_error('NOT_FOUND', 'La sala de chat no existe o no está disponible.');
}

$isPrivate = ((string) $room['room_type'] === 'private');
$isMember = ($room['my_role'] !== null);

if ($isPrivate && !$isMember) {
    json_error('ROOM_ACCESS_DENIED');
}

if ((int) $room['is_active'] !== 1) {
    json_error('NOT_FOUND', 'La sala de chat no existe o no está disponible.');
}

// Release PHP session file lock before querying chat_messages (RNF-16)
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$mode = 'initial';
$hasMoreNew = false;
$hasMoreHistory = null;
$lastId = 0;
$rows = [];

if ($sinceId !== null) {
    $mode = 'poll';
    $effectiveLimit = $limit ?? 50;
    $fetchLimit = $effectiveLimit + 1;

    $stmt = $pdo->prepare(
        'SELECT m.id, m.room_id, m.user_id, u.full_name, u.avatar, m.message, m.created_at
         FROM chat_messages m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.room_id = :room_id AND m.id > :since_id
         ORDER BY m.id ASC
         LIMIT :fetch_limit'
    );
    $stmt->bindValue(':room_id', $roomId, PDO::PARAM_INT);
    $stmt->bindValue(':since_id', $sinceId, PDO::PARAM_INT);
    $stmt->bindValue(':fetch_limit', $fetchLimit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    if (count($rows) > $effectiveLimit) {
        $hasMoreNew = true;
        array_pop($rows);
    }

    $hasMoreHistory = null;
    $lastId = count($rows) > 0 ? (int) $rows[count($rows) - 1]['id'] : $sinceId;
} elseif ($beforeId !== null) {
    $mode = 'history';
    $effectiveLimit = $limit ?? 30;
    $fetchLimit = $effectiveLimit + 1;

    $stmt = $pdo->prepare(
        'SELECT m.id, m.room_id, m.user_id, u.full_name, u.avatar, m.message, m.created_at
         FROM chat_messages m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.room_id = :room_id AND m.id < :before_id
         ORDER BY m.id DESC
         LIMIT :fetch_limit'
    );
    $stmt->bindValue(':room_id', $roomId, PDO::PARAM_INT);
    $stmt->bindValue(':before_id', $beforeId, PDO::PARAM_INT);
    $stmt->bindValue(':fetch_limit', $fetchLimit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    if (count($rows) > $effectiveLimit) {
        $hasMoreHistory = true;
        array_pop($rows);
    } else {
        $hasMoreHistory = false;
    }

    $rows = array_reverse($rows);
    $hasMoreNew = false;
    $lastId = count($rows) > 0 ? (int) $rows[count($rows) - 1]['id'] : 0;
} else {
    $mode = 'initial';
    $effectiveLimit = $limit ?? 50;
    $fetchLimit = $effectiveLimit + 1;

    $stmt = $pdo->prepare(
        'SELECT m.id, m.room_id, m.user_id, u.full_name, u.avatar, m.message, m.created_at
         FROM chat_messages m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.room_id = :room_id
         ORDER BY m.id DESC
         LIMIT :fetch_limit'
    );
    $stmt->bindValue(':room_id', $roomId, PDO::PARAM_INT);
    $stmt->bindValue(':fetch_limit', $fetchLimit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    if (count($rows) > $effectiveLimit) {
        $hasMoreHistory = true;
        array_pop($rows);
    } else {
        $hasMoreHistory = false;
    }

    $rows = array_reverse($rows);
    $hasMoreNew = false;
    $lastId = count($rows) > 0 ? (int) $rows[count($rows) - 1]['id'] : 0;
}

$messages = [];
foreach ($rows as $row) {
    $messages[] = [
        'id' => (int) $row['id'],
        'room_id' => (int) $row['room_id'],
        'user_id' => (int) $row['user_id'],
        'full_name' => (string) $row['full_name'],
        'avatar' => $row['avatar'] !== null ? (string) $row['avatar'] : null,
        'message' => (string) $row['message'],
        'is_own' => ((int) $row['user_id'] === $userId),
        'created_at' => (string) $row['created_at'],
    ];
}

json_success([
    'room_id' => $roomId,
    'mode' => $mode,
    'messages' => $messages,
    'last_id' => $lastId,
    'has_more_new' => $hasMoreNew,
    'has_more_history' => $hasMoreHistory,
    'poll_interval_ms' => CHAT_POLL_INTERVAL_MS,
    'server_time' => date('Y-m-d H:i:s'),
], 200, true);
