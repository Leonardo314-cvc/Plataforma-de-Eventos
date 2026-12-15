<?php
declare(strict_types=1);

/**
 * GET /api/chat/rooms.php
 * Lists the general chat room, active public rooms, and private rooms
 * where the authenticated user is a member.
 * NEVER exposes invite_code.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

$pdo = get_db_connection();
$authUser = require_auth($pdo);
$userId = (int) $authUser['id'];

$stmt = $pdo->prepare(
    "SELECT
        r.id,
        r.name,
        r.slug,
        r.description,
        r.room_type,
        r.event_id,
        r.created_by,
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
     WHERE r.is_active = 1
       AND (r.room_type IN ('general', 'public') OR my_m.user_id IS NOT NULL)
     ORDER BY FIELD(r.room_type, 'general', 'public', 'private'), r.id ASC"
);
$stmt->execute([':user_id' => $userId]);
$rows = $stmt->fetchAll();

$general = null;
$publicRooms = [];
$privateRooms = [];

foreach ($rows as $row) {
    $myRole = $row['my_role'] !== null ? (string) $row['my_role'] : null;
    $item = [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'slug' => (string) $row['slug'],
        'description' => $row['description'] !== null ? (string) $row['description'] : null,
        'room_type' => (string) $row['room_type'],
        'event_id' => $row['event_id'] !== null ? (int) $row['event_id'] : null,
        'created_by' => $row['created_by'] !== null ? (int) $row['created_by'] : null,
        'is_member' => $myRole !== null,
        'my_role' => $myRole,
        'member_count' => (int) $row['member_count'],
        'created_at' => (string) $row['created_at'],
    ];

    if ($item['room_type'] === 'general') {
        if ($general === null) {
            $general = $item;
        }
    } elseif ($item['room_type'] === 'public') {
        $publicRooms[] = $item;
    } elseif ($item['room_type'] === 'private' && $item['is_member']) {
        $privateRooms[] = $item;
    }
}

json_success([
    'general' => $general,
    'public_rooms' => $publicRooms,
    'private_rooms' => $privateRooms,
], 200, true);
