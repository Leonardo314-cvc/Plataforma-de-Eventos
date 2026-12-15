<?php
declare(strict_types=1);

/**
 * POST /api/auth/register.php
 * Creates a new user account (always role='user', status='active').
 * Contract: docs/04-api.md §2.1.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
require_csrf();

$body = read_json_body();
$errors = [];

$fullNameResult = validate_string($body['full_name'] ?? null, 2, 120, true);
if (!$fullNameResult['valid']) {
    $errors['full_name'] = (string) $fullNameResult['error'];
}

$emailResult = validate_email($body['email'] ?? null, 191);
if (!$emailResult['valid']) {
    $errors['email'] = (string) $emailResult['error'];
}

$passwordResult = validate_password($body['password'] ?? null, 8, 72);
if (!$passwordResult['valid']) {
    $errors['password'] = (string) $passwordResult['error'];
}

$passwordConfirmation = $body['password_confirmation'] ?? null;
if (!is_string($passwordConfirmation) || $passwordConfirmation === '') {
    $errors['password_confirmation'] = 'Este campo es obligatorio.';
} elseif ($passwordResult['valid'] && $passwordConfirmation !== $passwordResult['value']) {
    $errors['password_confirmation'] = 'Las contraseñas no coinciden.';
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$fullName = (string) $fullNameResult['value'];
$email = (string) $emailResult['value'];
$password = (string) $passwordResult['value'];

$pdo = get_db_connection();

$checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
$checkStmt->execute([':email' => $email]);
if ($checkStmt->fetch() !== false) {
    json_error('EMAIL_ALREADY_EXISTS');
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);

try {
    $insertStmt = $pdo->prepare(
        'INSERT INTO users (full_name, email, password_hash, role, status)
         VALUES (:full_name, :email, :password_hash, :role, :status)'
    );
    $insertStmt->execute([
        ':full_name' => $fullName,
        ':email' => $email,
        ':password_hash' => $passwordHash,
        ':role' => 'user',
        ':status' => 'active',
    ]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        json_error('EMAIL_ALREADY_EXISTS');
    }
    throw $e;
}

$newUserId = (int) $pdo->lastInsertId();

json_success([
    'user' => [
        'id' => $newUserId,
        'full_name' => $fullName,
        'email' => $email,
        'role' => 'user',
        'status' => 'active',
        'avatar' => null,
    ],
    'message' => 'Cuenta creada correctamente. Ya puedes iniciar sesión.',
], 201, true);
