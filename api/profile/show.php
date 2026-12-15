<?php
declare(strict_types=1);

/**
 * GET /api/profile/show.php
 * Returns the authenticated user's own profile (never exposes password_hash).
 * Contract: docs/04-api.md §2.2 (Slice A2).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');
$authUser = require_auth();

$pdo = get_db_connection();
$stmt = $pdo->prepare(
    'SELECT id, full_name, email, bio, phone, avatar, role, status, created_at
     FROM users
     WHERE id = :id
     LIMIT 1'
);
$stmt->bindValue(':id', $authUser['id'], PDO::PARAM_INT);
$stmt->execute();
$row = $stmt->fetch();

if (!is_array($row)) {
    destroy_user_session();
    json_error('UNAUTHENTICATED');
}

$avatar = $row['avatar'] !== null && $row['avatar'] !== '' ? (string) $row['avatar'] : null;
$avatarUrl = $avatar !== null ? (GALLERY_AVATARS_RELATIVE_DIR . '/' . $avatar) : null;

json_success([
    'profile' => [
        'id' => (int) $row['id'],
        'full_name' => (string) $row['full_name'],
        'email' => (string) $row['email'],
        'bio' => $row['bio'] !== null ? (string) $row['bio'] : null,
        'phone' => $row['phone'] !== null ? (string) $row['phone'] : null,
        'avatar' => $avatar,
        'avatar_url' => $avatarUrl,
        'role' => (string) $row['role'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ],
], 200, true);
