<?php
declare(strict_types=1);

/**
 * GET /api/auth/me.php
 * Returns current authentication state, user summary (or null), and active CSRF token.
 * Contract: docs/04-api.md §2.1.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

if (empty($_SESSION['user_id'])) {
    json_success([
        'authenticated' => false,
        'user' => null,
        'csrf_token' => get_csrf_token(),
    ], 200, true);
}

$pdo = get_db_connection();
$user = fetch_session_user($pdo);

if ($user === null) {
    destroy_user_session();
    start_secure_session();
    json_success([
        'authenticated' => false,
        'user' => null,
        'csrf_token' => get_csrf_token(),
    ], 200, true);
}

if ($user['status'] === 'suspended') {
    destroy_user_session();
    json_error('ACCOUNT_SUSPENDED');
}

$_SESSION['role'] = $user['role'];
$_SESSION['full_name'] = $user['full_name'];

json_success([
    'authenticated' => true,
    'user' => [
        'id' => $user['id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'status' => $user['status'],
        'avatar' => $user['avatar'],
    ],
    'csrf_token' => get_csrf_token(),
], 200, true);
