<?php
declare(strict_types=1);

/**
 * POST /api/chat/join_room.php
 * Joins a public room by room_id, or a private room exclusively by invite_code.
 * Any private room_id, invalid invite_code, or inactive room always responds
 * 403 INVALID_INVITE_CODE without leaking room existence.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');

$pdo = get_db_connection();
$authUser = require_auth($pdo);
require_csrf();

$body = read_json_body();
$userId = (int) $authUser['id'];

$hasRoomId = array_key_exists('room_id', $body) && $body['room_id'] !== null && $body['room_id'] !== '';
$hasInviteCode = array_key_exists('invite_code', $body) && $body['invite_code'] !== null && $body['invite_code'] !== '';

if (!$hasRoomId && !$hasInviteCode) {
    json_error('VALIDATION_ERROR', 'Debes indicar una sala pública o un código de invitación.', 422, [
        'invite_code' => 'Ingresa un código de invitación válido o selecciona una sala pública.',
    ]);
}

if ($hasRoomId && $hasInviteCode) {
    json_error('VALIDATION_ERROR', 'Envía solo el identificador de sala pública o el código de invitación.', 422, [
        'room_id' => 'No puede combinarse con invite_code.',
        'invite_code' => 'No puede combinarse con room_id.',
    ]);
}

$room = false;

if ($hasInviteCode) {
    $codeCheck = validate_string($body['invite_code'], 1, 32, true);
    if (!$codeCheck['valid']) {
        json_error('VALIDATION_ERROR', null, 422, ['invite_code' => (string) $codeCheck['error']]);
    }
    $inviteCode = strtoupper((string) $codeCheck['value']);

    $stmt = $pdo->prepare(
        "SELECT id, name, slug, description, room_type, event_id, created_by, is_active, created_at
         FROM chat_rooms
         WHERE invite_code = :invite_code
           AND room_type = 'private'
           AND is_active = 1
         LIMIT 1"
    );
    $stmt->execute([':invite_code' => $inviteCode]);
    $room = $stmt->fetch();

    if ($room === false) {
        json_error('INVALID_INVITE_CODE');
    }
} else {
    $roomIdCheck = validate_int($body['room_id'], 1, null, true);
    if (!$roomIdCheck['valid']) {
        json_error('VALIDATION_ERROR', null, 422, ['room_id' => (string) $roomIdCheck['error']]);
    }
    $roomId = (int) $roomIdCheck['value'];

    $stmt = $pdo->prepare(
        'SELECT id, name, slug, description, room_type, event_id, created_by, is_active, created_at
         FROM chat_rooms
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $roomId]);
    $room = $stmt->fetch();

    if ($room === false || (int) $room['is_active'] !== 1 || (string) $room['room_type'] !== 'public') {
        json_error('INVALID_INVITE_CODE');
    }
}

$targetRoomId = (int) $room['id'];

$insertStmt = $pdo->prepare(
    "INSERT IGNORE INTO chat_room_members (room_id, user_id, role)
     VALUES (:room_id, :user_id, 'member')"
);
$insertStmt->execute([
    ':room_id' => $targetRoomId,
    ':user_id' => $userId,
]);

$alreadyMember = ($insertStmt->rowCount() === 0);

$roleStmt = $pdo->prepare(
    'SELECT role FROM chat_room_members WHERE room_id = :room_id AND user_id = :user_id LIMIT 1'
);
$roleStmt->execute([
    ':room_id' => $targetRoomId,
    ':user_id' => $userId,
]);
$roleRow = $roleStmt->fetch();
$myRole = $roleRow !== false ? (string) $roleRow['role'] : 'member';

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM chat_room_members WHERE room_id = :room_id');
$countStmt->execute([':room_id' => $targetRoomId]);
$memberCount = (int) $countStmt->fetchColumn();

json_success([
    'room' => [
        'id' => $targetRoomId,
        'name' => (string) $room['name'],
        'slug' => (string) $room['slug'],
        'description' => $room['description'] !== null ? (string) $room['description'] : null,
        'room_type' => (string) $room['room_type'],
        'event_id' => $room['event_id'] !== null ? (int) $room['event_id'] : null,
        'created_by' => $room['created_by'] !== null ? (int) $room['created_by'] : null,
        'is_member' => true,
        'my_role' => $myRole,
        'member_count' => $memberCount,
        'created_at' => (string) $room['created_at'],
    ],
    'already_member' => $alreadyMember,
    'message' => $alreadyMember ? 'Ya eras miembro de esta sala.' : 'Te uniste a la sala correctamente.',
], 200, true);
