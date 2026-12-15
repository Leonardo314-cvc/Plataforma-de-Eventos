<?php
declare(strict_types=1);

/**
 * POST /api/events/delete.php
 * Physically deletes an event (only if 0 registrations) OR logically cancels it (refunding completed payments).
 * Requires explicit action: 'delete' | 'cancel'.
 * Contract: docs/04-api.md §2.4 (Slice A3 — V1 scope, no V3 notifications).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();
$errors = [];

$eventIdResult = validate_int($body['event_id'] ?? null, 1, null, true);
if (!$eventIdResult['valid']) {
    $errors['event_id'] = (string) $eventIdResult['error'];
}

$actionResult = validate_enum($body['action'] ?? null, ['delete', 'cancel'], true);
if (!$actionResult['valid']) {
    $errors['action'] = 'Debes indicar una acción válida: "delete" o "cancel".';
}

$reasonResult = validate_string($body['cancellation_reason'] ?? null, 1, 255, false);
if (!$reasonResult['valid']) {
    $errors['cancellation_reason'] = (string) $reasonResult['error'];
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$eventId = (int) $eventIdResult['value'];
$action = (string) $actionResult['value'];
$cancellationReason = $reasonResult['value'];

$pdo = get_db_connection();
require_event_owner($pdo, $eventId, $authUser['id']);

$pdo->beginTransaction();
try {
    $lockStmt = $pdo->prepare('SELECT id, status FROM events WHERE id = :id FOR UPDATE');
    $lockStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
    $lockStmt->execute();
    $lockedEvent = $lockStmt->fetch();

    if (!is_array($lockedEvent)) {
        $pdo->rollBack();
        json_error('NOT_FOUND');
    }

    $currentStatus = (string) $lockedEvent['status'];
    if ($currentStatus === 'suspended') {
        $pdo->rollBack();
        json_error('EVENT_SUSPENDED');
    }
    if ($currentStatus === 'cancelled') {
        $pdo->rollBack();
        json_error('EVENT_CANCELLED');
    }

    if ($action === 'delete') {
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM registrations WHERE event_id = :event_id');
        $countStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        $countStmt->execute();
        $totalRegistrations = (int) $countStmt->fetchColumn();

        if ($totalRegistrations > 0) {
            $pdo->rollBack();
            json_error('EVENT_HAS_REGISTRATIONS');
        }

        $delStmt = $pdo->prepare('DELETE FROM events WHERE id = :id');
        $delStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
        $delStmt->execute();

        $pdo->commit();

        json_success([
            'event_id' => $eventId,
            'outcome' => 'deleted',
            'affected_registrations' => 0,
            'refunded_payments' => 0,
            'message' => 'Evento eliminado correctamente.',
        ], 200, true);
    }

    // action === 'cancel'
    $cancelEventStmt = $pdo->prepare(
        "UPDATE events
         SET status = 'cancelled',
             cancellation_reason = :reason,
             cancelled_at = NOW()
         WHERE id = :id"
    );
    $cancelEventStmt->bindValue(
        ':reason',
        $cancellationReason,
        $cancellationReason === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $cancelEventStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
    $cancelEventStmt->execute();

    // Lock active registrations to cancel and refund their completed payments
    $activeRegStmt = $pdo->prepare(
        "SELECT id FROM registrations
         WHERE event_id = :event_id AND status IN ('confirmed', 'checked_in')
         FOR UPDATE"
    );
    $activeRegStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $activeRegStmt->execute();
    $activeRegIds = array_map('intval', $activeRegStmt->fetchAll(PDO::FETCH_COLUMN));

    $affectedRegistrations = 0;
    $refundedPayments = 0;

    if ($activeRegIds !== []) {
        $cancelRegStmt = $pdo->prepare(
            "UPDATE registrations
             SET status = 'cancelled_by_organizer',
                 qr_token = NULL,
                 cancelled_at = NOW()
             WHERE event_id = :event_id AND status IN ('confirmed', 'checked_in')"
        );
        $cancelRegStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        $cancelRegStmt->execute();
        $affectedRegistrations = $cancelRegStmt->rowCount();

        $placeholders = [];
        foreach ($activeRegIds as $idx => $regId) {
            $placeholders[] = ':reg_' . $idx;
        }
        $inClause = implode(', ', $placeholders);

        $refundStmt = $pdo->prepare(
            "UPDATE payments
             SET status = 'refunded',
                 refunded_at = NOW(),
                 refund_reason = 'event_cancelled'
             WHERE event_id = :event_id
               AND status = 'completed'
               AND registration_id IN ({$inClause})"
        );
        $refundStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        foreach ($activeRegIds as $idx => $regId) {
            $refundStmt->bindValue(':reg_' . $idx, $regId, PDO::PARAM_INT);
        }
        $refundStmt->execute();
        $refundedPayments = $refundStmt->rowCount();
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

json_success([
    'event_id' => $eventId,
    'outcome' => 'cancelled',
    'status' => 'cancelled',
    'affected_registrations' => $affectedRegistrations,
    'refunded_payments' => $refundedPayments,
    'message' => 'Evento cancelado. Se actualizaron las inscripciones y los reembolsos simulados.',
], 200, true);
