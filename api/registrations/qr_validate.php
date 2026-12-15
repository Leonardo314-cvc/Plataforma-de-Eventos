<?php
declare(strict_types=1);

/**
 * POST /api/registrations/qr_validate.php
 * Atomically validates an attendee's QR ticket token (SELECT ... FOR UPDATE)
 * for an event owned by the authenticated organizer (including admin: own events only).
 * Contract: docs/04-api.md §2.5 (Slice V2-C3 — V2).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');

$pdo = get_db_connection();
$authUser = require_auth($pdo);
require_csrf();

$body = read_json_body();
$errors = [];

$eventIdCheck = validate_int($body['event_id'] ?? null, 1, null, true);
if (!$eventIdCheck['valid']) {
    $errors['event_id'] = (string) $eventIdCheck['error'];
}

$tokenCheck = validate_string($body['qr_token'] ?? null, 8, 64, true);
$qrToken = null;
if (!$tokenCheck['valid']) {
    $errors['qr_token'] = (string) $tokenCheck['error'];
} else {
    $rawToken = (string) $tokenCheck['value'];
    if (!preg_match('/^[A-Za-z0-9\-_]+$/', $rawToken)) {
        $errors['qr_token'] = 'El código QR contiene caracteres no válidos.';
    } else {
        $qrToken = strtoupper($rawToken);
    }
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$eventId = (int) $eventIdCheck['value'];
$userId = (int) $authUser['id'];

// Strict ownership check (admin included: only own events)
require_event_owner($pdo, $eventId, $userId);

$pdo->beginTransaction();
try {
    // 1. Lock event row to verify published status atomically
    $eventStmt = $pdo->prepare(
        'SELECT id, status FROM events WHERE id = :event_id LIMIT 1 FOR UPDATE'
    );
    $eventStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $eventStmt->execute();
    $eventRow = $eventStmt->fetch();

    if (!is_array($eventRow)) {
        $pdo->rollBack();
        json_error('NOT_FOUND');
    }

    $eventStatus = (string) $eventRow['status'];
    if ($eventStatus === 'cancelled') {
        $pdo->rollBack();
        json_error('EVENT_CANCELLED');
    }
    if ($eventStatus === 'suspended') {
        $pdo->rollBack();
        json_error('EVENT_SUSPENDED');
    }
    if ($eventStatus !== 'published') {
        $pdo->rollBack();
        json_error(
            'REGISTRATION_CLOSED',
            'Solo se pueden validar entradas en eventos publicados.',
            409
        );
    }

    // 2. Lock registration row by qr_token (prevents double check-in under concurrency)
    $regStmt = $pdo->prepare(
        'SELECT
            r.id,
            r.event_id,
            r.user_id,
            r.status,
            r.checked_in_at,
            u.full_name,
            u.email
         FROM registrations r
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.qr_token = :qr_token
         LIMIT 1
         FOR UPDATE'
    );
    $regStmt->bindValue(':qr_token', (string) $qrToken, PDO::PARAM_STR);
    $regStmt->execute();
    $reg = $regStmt->fetch();

    if (!is_array($reg)) {
        $pdo->rollBack();
        json_error('QR_INVALID');
    }

    if ((int) $reg['event_id'] !== $eventId) {
        $pdo->rollBack();
        json_error('QR_EVENT_MISMATCH');
    }

    $regStatus = (string) $reg['status'];
    if ($regStatus === 'checked_in') {
        $pdo->rollBack();
        json_error('QR_ALREADY_USED');
    }

    if ($regStatus !== 'confirmed') {
        $pdo->rollBack();
        json_error('QR_REGISTRATION_CANCELLED');
    }

    $regId = (int) $reg['id'];
    $updateStmt = $pdo->prepare(
        "UPDATE registrations
         SET status = 'checked_in',
             checked_in_at = NOW(),
             checked_in_by = :checked_in_by
         WHERE id = :id"
    );
    $updateStmt->bindValue(':checked_in_by', $userId, PDO::PARAM_INT);
    $updateStmt->bindValue(':id', $regId, PDO::PARAM_INT);
    $updateStmt->execute();

    $timeStmt = $pdo->prepare('SELECT checked_in_at FROM registrations WHERE id = :id LIMIT 1');
    $timeStmt->bindValue(':id', $regId, PDO::PARAM_INT);
    $timeStmt->execute();
    $checkedInAt = (string) ($timeStmt->fetchColumn() ?: date('Y-m-d H:i:s'));

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

json_success([
    'registration_id' => $regId,
    'event_id' => $eventId,
    'attendee_name' => (string) $reg['full_name'],
    'attendee_email' => (string) $reg['email'],
    'status' => 'checked_in',
    'checked_in_at' => $checkedInAt,
    'message' => 'Entrada válida — Check-in registrado correctamente.',
], 200, true);
