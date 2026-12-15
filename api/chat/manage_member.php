<?php
declare(strict_types=1);

/**
 * POST /api/chat/manage_member.php
 * Allows ONLY the owner of a private room to kick a member or regenerate the invite code.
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

$actionCheck = validate_enum($body['action'] ?? null, ['kick_member', 'regenerate_code'], true);
if (!$actionCheck['valid']) {
    $errors['action'] = 'La acción debe ser kick_member o regenerate_code.';
}

$targetUserId = null;
if ($actionCheck['valid'] && $actionCheck['value'] === 'kick_member') {
    $targetCheck = validate_int($body['target_user_id'] ?? null, 1, null, true);
    if (!$targetCheck['valid']) {
        $errors['target_user_id'] = (string) $targetCheck['error'];
    } else {
        $targetUserId = (int) $targetCheck['value'];
    }
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$roomId = (int) $roomIdCheck['value'];
$action = (string) $actionCheck['value'];

$roomStmt = $pdo->prepare(
    "SELECT r.id, r.room_type, r.invite_code, r.is_active, m.role AS my_role
     FROM chat_rooms r
     LEFT JOIN chat_room_members m
        ON m.room_id = r.id AND m.user_id = :user_id
     WHERE r.id = :room_id
     LIMIT 1"
);
$roomStmt->execute([
    ':user_id' => $userId,
    ':room_id' => $roomId,
]);
$room = $roomStmt->fetch();

if (
    $room === false
    || (int) $room['is_active'] !== 1
    || (string) $room['room_type'] !== 'private'
    || (string) ($room['my_role'] ?? '') !== 'owner'
) {
    json_error('ROOM_ACCESS_DENIED', 'Solo el dueño de esta sala privada puede realizar esta acción.');
}

if ($action === 'kick_member') {
    if ($targetUserId === $userId) {
        json_error('VALIDATION_ERROR', 'No puedes expulsarte a ti mismo de la sala.', 422, [
            'target_user_id' => 'No puedes expulsarte a ti mismo de la sala.',
        ]);
    }

    $deleteStmt = $pdo->prepare(
        "DELETE FROM chat_room_members
         WHERE room_id = :room_id
           AND user_id = :target_user_id
           AND role <> 'owner'"
    );
    $deleteStmt->execute([
        ':room_id' => $roomId,
        ':target_user_id' => $targetUserId,
    ]);

    if ($deleteStmt->rowCount() === 0) {
        json_error('NOT_FOUND', 'El usuario indicado no pertenece a esta sala.');
    }

    json_success([
        'room_id' => $roomId,
        'action' => 'kick_member',
        'kicked_user_id' => $targetUserId,
        'message' => 'Miembro expulsado correctamente.',
    ], 200, true);
}

/**
 * Generate a cryptographically random PRV-XXXXXX invite code using random_bytes().
 */
function generate_regenerated_invite_code(): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $alphabetLen = strlen($alphabet);
    $maxValidByte = (int) (floor(256 / $alphabetLen) * $alphabetLen) - 1;

    $code = '';
    while (strlen($code) < 6) {
        $bytes = random_bytes(12);
        $byteCount = strlen($bytes);
        for ($i = 0; $i < $byteCount && strlen($code) < 6; $i++) {
            $val = ord($bytes[$i]);
            if ($val <= $maxValidByte) {
                $code .= $alphabet[$val % $alphabetLen];
            }
        }
    }

    return 'PRV-' . $code;
}

$currentCode = (string) ($room['invite_code'] ?? '');
$newCode = '';
$maxAttempts = 6;

for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
    $candidate = generate_regenerated_invite_code();
    if ($candidate === $currentCode && $attempt < $maxAttempts) {
        continue;
    }

    try {
        $updateStmt = $pdo->prepare(
            'UPDATE chat_rooms SET invite_code = :invite_code WHERE id = :room_id'
        );
        $updateStmt->execute([
            ':invite_code' => $candidate,
            ':room_id' => $roomId,
        ]);
        $newCode = $candidate;
        break;
    } catch (PDOException $e) {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        if ($sqlState === '23000' && $driverCode === 1062 && $attempt < $maxAttempts) {
            continue;
        }
        throw $e;
    }
}

json_success([
    'room_id' => $roomId,
    'action' => 'regenerate_code',
    'invite_code' => $newCode,
    'message' => 'Código de invitación regenerado correctamente.',
], 200, true);
