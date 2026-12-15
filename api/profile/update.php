<?php
declare(strict_types=1);

/**
 * POST /api/profile/update.php
 * Updates the authenticated user's own full_name, bio, phone, and preset gallery avatar.
 * Ignores email, role, status, and any client-supplied user_id.
 * Contract: docs/04-api.md §2.2 (Slice A2).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();
$errors = [];

$fullNameResult = validate_string($body['full_name'] ?? null, 2, 120, true);
if (!$fullNameResult['valid']) {
    $errors['full_name'] = (string) $fullNameResult['error'];
}

$bioResult = validate_string($body['bio'] ?? null, 1, 500, false);
if (!$bioResult['valid']) {
    $errors['bio'] = (string) $bioResult['error'];
}

$phoneResult = validate_string($body['phone'] ?? null, 1, 30, false);
if (!$phoneResult['valid']) {
    $errors['phone'] = (string) $phoneResult['error'];
} elseif ($phoneResult['value'] !== null && preg_match('/^[0-9+\-\s()]+$/', $phoneResult['value']) !== 1) {
    $errors['phone'] = 'El teléfono solo puede contener números, espacios y los símbolos + - ( ).';
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

// Validate avatar against public/assets/img/avatars/ if provided in payload
$avatar = $authUser['avatar'];
if (array_key_exists('avatar', $body)) {
    $rawAvatar = $body['avatar'];
    if ($rawAvatar === null || (is_string($rawAvatar) && trim($rawAvatar) === '')) {
        $avatar = null;
    } elseif (!is_string($rawAvatar)) {
        json_error('INVALID_GALLERY_IMAGE');
    } else {
        $avatarResult = validate_gallery_filename($rawAvatar, 'avatars');
        if (!$avatarResult['valid']) {
            json_error('INVALID_GALLERY_IMAGE');
        }
        $avatar = $avatarResult['value'];
    }
}

$fullName = (string) $fullNameResult['value'];
$bio = $bioResult['value'];
$phone = $phoneResult['value'];

$pdo = get_db_connection();
$stmt = $pdo->prepare(
    'UPDATE users
     SET full_name = :full_name,
         bio = :bio,
         phone = :phone,
         avatar = :avatar
     WHERE id = :id'
);
$stmt->bindValue(':full_name', $fullName, PDO::PARAM_STR);
$stmt->bindValue(':bio', $bio, $bio === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(':phone', $phone, $phone === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(':avatar', $avatar, $avatar === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(':id', $authUser['id'], PDO::PARAM_INT);
$stmt->execute();

// Keep PHP session name in sync so header reflects the new name immediately
$_SESSION['full_name'] = $fullName;

$avatarUrl = $avatar !== null ? (GALLERY_AVATARS_RELATIVE_DIR . '/' . $avatar) : null;

json_success([
    'profile' => [
        'id' => $authUser['id'],
        'full_name' => $fullName,
        'email' => $authUser['email'],
        'bio' => $bio,
        'phone' => $phone,
        'avatar' => $avatar,
        'avatar_url' => $avatarUrl,
    ],
    'message' => 'Perfil actualizado correctamente.',
], 200, true);
