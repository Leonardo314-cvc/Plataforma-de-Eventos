<?php
declare(strict_types=1);

/**
 * POST /api/chat/send.php
 * Sends a chat message (1..500 chars after trim) to an active room.
 * - general & public rooms: any authenticated user, WITHOUT creating a membership row.
 * - private rooms: requires membership in chat_room_members (403 ROOM_ACCESS_DENIED).
 * Stores and returns raw text; client escapes with textContent.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');

$pdo = get_db_connection();
$authUser = require_auth($pdo);
require_csrf();

$body = read_json_body();
$userId = (int) $authUser['id'];
$errors = [];

$roomIdCheck = validate_int($body['room_id'] ?? null, 1, null, true);
if (!$roomIdCheck['valid']) {
    $errors['room_id'] = (string) $roomIdCheck['error'];
}

$messageCheck = validate_string($body['message'] ?? null, 1, 500, true);
if (!$messageCheck['valid']) {
    $errors['message'] = (string) $messageCheck['error'];
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$roomId = (int) $roomIdCheck['value'];
$messageText = (string) $messageCheck['value'];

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

$insertStmt = $pdo->prepare(
    'INSERT INTO chat_messages (room_id, user_id, message)
     VALUES (:room_id, :user_id, :message)'
);
$insertStmt->execute([
    ':room_id' => $roomId,
    ':user_id' => $userId,
    ':message' => $messageText,
]);

$messageId = (int) $pdo->lastInsertId();

$createdAtStmt = $pdo->prepare('SELECT created_at FROM chat_messages WHERE id = :id LIMIT 1');
$createdAtStmt->execute([':id' => $messageId]);
$createdAt = (string) ($createdAtStmt->fetchColumn() ?: date('Y-m-d H:i:s'));

json_success([
    'message' => [
        'id' => $messageId,
        'room_id' => $roomId,
        'user_id' => $userId,
        'full_name' => (string) $authUser['full_name'],
        'avatar' => $authUser['avatar'] !== null ? (string) $authUser['avatar'] : null,
        'message' => $messageText,
        'is_own' => true,
        'created_at' => $createdAt,
    ],
], 201, true);
