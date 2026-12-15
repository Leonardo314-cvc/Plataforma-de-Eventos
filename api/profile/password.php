<?php
declare(strict_types=1);

/**
 * POST /api/profile/password.php
 * Changes the authenticated user's password after verifying current_password.
 * Enforces min 8 chars, max 72 BYTES, distinct from current, and regenerates session ID.
 * Contract: docs/04-api.md §2.2 (Slice A2).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();
$errors = [];

$currentPassword = $body['current_password'] ?? null;
if (!is_string($currentPassword) || $currentPassword === '') {
    $errors['current_password'] = 'Este campo es obligatorio.';
} elseif (strlen($currentPassword) > 72) {
    $errors['current_password'] = 'La contraseña actual no puede superar los 72 bytes.';
}

$newPasswordResult = validate_password($body['new_password'] ?? null, 8, 72);
if (!$newPasswordResult['valid']) {
    $errors['new_password'] = (string) $newPasswordResult['error'];
}

$newPasswordConfirmation = $body['new_password_confirmation'] ?? null;
if (!is_string($newPasswordConfirmation) || $newPasswordConfirmation === '') {
    $errors['new_password_confirmation'] = 'Este campo es obligatorio.';
} elseif ($newPasswordResult['valid'] && $newPasswordConfirmation !== $newPasswordResult['value']) {
    $errors['new_password_confirmation'] = 'Las contraseñas no coinciden.';
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$newPassword = (string) $newPasswordResult['value'];

$pdo = get_db_connection();
$stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
$stmt->bindValue(':id', $authUser['id'], PDO::PARAM_INT);
$stmt->execute();
$storedHash = $stmt->fetchColumn();

if (!is_string($storedHash) || !password_verify((string) $currentPassword, $storedHash)) {
    json_error('INVALID_CURRENT_PASSWORD');
}

if ($newPassword === $currentPassword || password_verify($newPassword, $storedHash)) {
    json_error(
        'VALIDATION_ERROR',
        null,
        422,
        ['new_password' => 'La nueva contraseña debe ser distinta de la contraseña actual.']
    );
}

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);

$updateStmt = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
$updateStmt->bindValue(':password_hash', $newHash, PDO::PARAM_STR);
$updateStmt->bindValue(':id', $authUser['id'], PDO::PARAM_INT);
$updateStmt->execute();

session_regenerate_id(true);

json_success([
    'updated' => true,
    'message' => 'Contraseña actualizada correctamente.',
], 200, true);
