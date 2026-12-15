<?php
declare(strict_types=1);

/**
 * POST /api/chat/create_room.php
 * Creates a public or private chat room and registers the creator as owner.
 * Private rooms receive a unique PRV-XXXXXX invite code generated via random_bytes().
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');

$pdo = get_db_connection();
$authUser = require_auth($pdo);
require_csrf();

$body = read_json_body();
$errors = [];

$nameCheck = validate_string($body['name'] ?? null, 3, 120, true);
if (!$nameCheck['valid']) {
    $errors['name'] = (string) $nameCheck['error'];
}

$descriptionCheck = validate_string($body['description'] ?? null, 1, 500, false);
if (!$descriptionCheck['valid']) {
    $errors['description'] = (string) $descriptionCheck['error'];
}

$typeCheck = validate_enum($body['room_type'] ?? null, ['public', 'private'], true);
if (!$typeCheck['valid']) {
    $errors['room_type'] = 'El tipo de sala debe ser pública o privada.';
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$name = (string) $nameCheck['value'];
$description = $descriptionCheck['value'];
$roomType = (string) $typeCheck['value'];
$userId = (int) $authUser['id'];

/**
 * Generate a cryptographically random PRV-XXXXXX invite code using random_bytes().
 */
function generate_chat_invite_code(): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $alphabetLen = strlen($alphabet); // 36
    $maxValidByte = (int) (floor(256 / $alphabetLen) * $alphabetLen) - 1; // 251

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

/**
 * Build a URL-safe slug from the room name with a random suffix for uniqueness.
 */
function generate_chat_room_slug(string $roomName): string
{
    $slug = mb_strtolower($roomName, 'UTF-8');
    $translit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug);
    if (is_string($translit) && $translit !== '') {
        $slug = $translit;
    }
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    if ($slug === '' || $slug === 'general') {
        $slug = 'sala';
    }
    $slug = substr($slug, 0, 120);
    $suffix = bin2hex(random_bytes(3));
    return $slug . '-' . $suffix;
}

$createdRoomId = 0;
$slug = '';
$inviteCode = null;
$maxAttempts = 6;

for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
    $slug = generate_chat_room_slug($name);
    $inviteCode = ($roomType === 'private') ? generate_chat_invite_code() : null;

    try {
        $pdo->beginTransaction();

        $insertRoom = $pdo->prepare(
            'INSERT INTO chat_rooms (name, slug, description, room_type, event_id, invite_code, created_by, is_active)
             VALUES (:name, :slug, :description, :room_type, NULL, :invite_code, :created_by, 1)'
        );
        $insertRoom->execute([
            ':name' => $name,
            ':slug' => $slug,
            ':description' => $description,
            ':room_type' => $roomType,
            ':invite_code' => $inviteCode,
            ':created_by' => $userId,
        ]);

        $createdRoomId = (int) $pdo->lastInsertId();

        $insertMember = $pdo->prepare(
            "INSERT INTO chat_room_members (room_id, user_id, role)
             VALUES (:room_id, :user_id, 'owner')"
        );
        $insertMember->execute([
            ':room_id' => $createdRoomId,
            ':user_id' => $userId,
        ]);

        $pdo->commit();
        break;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        if ($sqlState === '23000' && $driverCode === 1062 && $attempt < $maxAttempts) {
            continue;
        }
        throw $e;
    }
}

$fetchStmt = $pdo->prepare(
    'SELECT id, name, slug, description, room_type, event_id, invite_code, created_by, created_at
     FROM chat_rooms
     WHERE id = :id
     LIMIT 1'
);
$fetchStmt->execute([':id' => $createdRoomId]);
$created = $fetchStmt->fetch();

json_success([
    'room' => [
        'id' => (int) $created['id'],
        'name' => (string) $created['name'],
        'slug' => (string) $created['slug'],
        'description' => $created['description'] !== null ? (string) $created['description'] : null,
        'room_type' => (string) $created['room_type'],
        'event_id' => $created['event_id'] !== null ? (int) $created['event_id'] : null,
        'created_by' => (int) $created['created_by'],
        'is_member' => true,
        'my_role' => 'owner',
        'member_count' => 1,
        'invite_code' => $created['invite_code'] !== null ? (string) $created['invite_code'] : null,
        'created_at' => (string) $created['created_at'],
    ],
    'message' => 'Sala creada correctamente.',
], 201, true);
