<?php
declare(strict_types=1);

/**
 * GET /api/chat/room.php?room_id=N
 * Returns chat room details, member list (only if the user is a member),
 * and invite_code (only if the user is the owner of a private room).
 * Private rooms without membership return 403 ROOM_ACCESS_DENIED.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

$pdo = get_db_connection();
$authUser = require_auth($pdo);
$userId = (int) $authUser['id'];

$roomIdCheck = validate_int($_GET['room_id'] ?? null, 1, null, true);
if (!$roomIdCheck['valid']) {
    json_error('VALIDATION_ERROR', null, 422, ['room_id' => (string) $roomIdCheck['error']]);
}
$roomId = (int) $roomIdCheck['value'];

$stmt = $pdo->prepare(
    "SELECT
        r.id,
        r.name,
        r.slug,
        r.description,
        r.room_type,
        r.event_id,
        r.invite_code,
        r.created_by,
        r.is_active,
        r.created_at,
        my_m.role AS my_role,
        (
            SELECT COUNT(*)
            FROM chat_room_members cm
            WHERE cm.room_id = r.id
        ) AS member_count
     FROM chat_rooms r
     LEFT JOIN chat_room_members my_m
        ON my_m.room_id = r.id AND my_m.user_id = :user_id
     WHERE r.id = :room_id
     LIMIT 1"
);
$stmt->execute([
    ':user_id' => $userId,
    ':room_id' => $roomId,
]);
$room = $stmt->fetch();

if ($room === false) {
    json_error('NOT_FOUND', 'La sala solicitada no existe o no está disponible.');
}

$isPrivate = ((string) $room['room_type'] === 'private');
$myRole = $room['my_role'] !== null ? (string) $room['my_role'] : null;
$isMember = ($myRole !== null);

if ($isPrivate && !$isMember) {
    json_error('ROOM_ACCESS_DENIED');
}

if ((int) $room['is_active'] !== 1) {
    json_error('NOT_FOUND', 'La sala solicitada no existe o no está disponible.');
}

$members = null;
if ($isMember) {
    $membersStmt = $pdo->prepare(
        "SELECT
            u.id,
            u.full_name,
            u.avatar,
            m.role,
            m.joined_at
         FROM chat_room_members m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.room_id = :room_id
         ORDER BY FIELD(m.role, 'owner', 'member'), m.joined_at ASC, u.id ASC"
    );
    $membersStmt->execute([':room_id' => $roomId]);
    $memberRows = $membersStmt->fetchAll();

    $members = [];
    foreach ($memberRows as $mRow) {
        $members[] = [
            'id' => (int) $mRow['id'],
            'full_name' => (string) $mRow['full_name'],
            'avatar' => $mRow['avatar'] !== null ? (string) $mRow['avatar'] : null,
            'role' => (string) $mRow['role'],
            'joined_at' => (string) $mRow['joined_at'],
        ];
    }
}

$inviteCode = ($isPrivate && $myRole === 'owner' && $room['invite_code'] !== null)
    ? (string) $room['invite_code']
    : null;

json_success([
    'room' => [
        'id' => (int) $room['id'],
        'name' => (string) $room['name'],
        'slug' => (string) $room['slug'],
        'description' => $room['description'] !== null ? (string) $room['description'] : null,
        'room_type' => (string) $room['room_type'],
        'event_id' => $room['event_id'] !== null ? (int) $room['event_id'] : null,
        'created_by' => $room['created_by'] !== null ? (int) $room['created_by'] : null,
        'is_member' => $isMember,
        'my_role' => $myRole,
        'member_count' => (int) $room['member_count'],
        'invite_code' => $inviteCode,
        'created_at' => (string) $room['created_at'],
    ],
    'members' => $members,
], 200, true);
