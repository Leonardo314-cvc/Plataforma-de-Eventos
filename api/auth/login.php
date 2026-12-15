<?php
declare(strict_types=1);

/**
 * POST /api/auth/login.php
 * Authenticates a user, regenerates session ID + CSRF token, and blocks suspended accounts.
 * Contract: docs/04-api.md §2.1.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
require_csrf();

$body = read_json_body();
$errors = [];

$emailResult = validate_email($body['email'] ?? null, 191);
if (!$emailResult['valid']) {
    $errors['email'] = (string) $emailResult['error'];
}

$password = $body['password'] ?? null;
if (!is_string($password) || $password === '') {
    $errors['password'] = 'Este campo es obligatorio.';
} elseif (strlen($password) > 72) {
    $errors['password'] = 'La contraseña no puede superar los 72 bytes.';
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$email = (string) $emailResult['value'];

$pdo = get_db_connection();
$stmt = $pdo->prepare(
    'SELECT id, full_name, email, password_hash, role, status, avatar
     FROM users
     WHERE email = :email
     LIMIT 1'
);
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

// Always run password_verify(), even when the email does not exist, so the response
// time does not reveal which emails are registered (user enumeration by timing).
$dummyHash = '$2y$10$JGJE5Fy261x2Q55GPsGBcuhyCBbSyFiO5NAgeZMn.uKZJc9SEEO9C';
$hashToCheck = is_array($user) ? (string) $user['password_hash'] : $dummyHash;
$passwordMatches = password_verify((string) $password, $hashToCheck);

if (!is_array($user) || !$passwordMatches) {
    json_error('INVALID_CREDENTIALS');
}

if ((string) $user['status'] === 'suspended') {
    json_error('ACCOUNT_SUSPENDED');
}

$newCsrfToken = login_user_session($user);

json_success([
    'user' => [
        'id' => (int) $user['id'],
        'full_name' => (string) $user['full_name'],
        'email' => (string) $user['email'],
        'role' => (string) $user['role'],
        'status' => (string) $user['status'],
        'avatar' => $user['avatar'] !== null ? (string) $user['avatar'] : null,
    ],
    'csrf_token' => $newCsrfToken,
], 200, true);
