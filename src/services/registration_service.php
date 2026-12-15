<?php
declare(strict_types=1);

/**
 * Transactional Registration & Simulated Payment Service (Slice B1 — V1).
 * Implements atomic capacity control (SELECT ... FOR UPDATE), free & simulated PEN payments,
 * failed simulated payment audit logging without consuming capacity, and cancellation with
 * 100% simulated refund.
 *
 * Source of truth: docs/02-arquitectura.md §6 & docs/04-api.md §2.5.
 */

/**
 * Generate a unique simulated payment reference code (e.g. SIM-8F29A10B3C or SIM-FAIL-8F29A10B3C).
 */
function registration_generate_reference_code(string $prefix = 'SIM'): string
{
    return $prefix . '-' . strtoupper(bin2hex(random_bytes(5)));
}

/**
 * Generate a unique QR ticket token using random_bytes() in format "QRT-" + 16 [A-Z0-9].
 */
function registration_generate_qr_token(): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $alphabetLen = strlen($alphabet); // 36
    $maxValidByte = (int) (floor(256 / $alphabetLen) * $alphabetLen) - 1; // 251

    $token = '';
    while (strlen($token) < 16) {
        $bytes = random_bytes(24);
        $byteCount = strlen($bytes);
        for ($i = 0; $i < $byteCount && strlen($token) < 16; $i++) {
            $val = ord($bytes[$i]);
            if ($val <= $maxValidByte) {
                $token .= $alphabet[$val % $alphabetLen];
            }
        }
    }

    return 'QRT-' . $token;
}

/**
 * Create or reactivate a user's registration for an event (free or simulated payment).
 *
 * @return array{ok: true, http_status: int, data: array<string, mixed>}|array{ok: false, code: string, http_status: ?int, message: ?string, details: ?array<string, string>}
 */
function registration_create(
    PDO $pdo,
    int $userId,
    int $eventId,
    ?string $simulatedMethod,
    string $simulatedResult
): array {
    $allowedMethods = ['simulated_card', 'simulated_wallet', 'simulated_transfer'];

    $pdo->beginTransaction();
    try {
        // 1. Lock event row exclusively until COMMIT/ROLLBACK (RN-01.3)
        $eventStmt = $pdo->prepare(
            "SELECT
                e.id,
                e.organizer_id,
                e.modality,
                e.online_url,
                e.price,
                e.currency,
                e.capacity,
                e.start_datetime,
                e.end_datetime,
                e.status,
                u.status AS organizer_status,
                CASE WHEN e.start_datetime <= NOW() THEN 1 ELSE 0 END AS has_started
             FROM events e
             INNER JOIN users u ON u.id = e.organizer_id
             WHERE e.id = :event_id
             FOR UPDATE"
        );
        $eventStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        $eventStmt->execute();
        $event = $eventStmt->fetch();

        if (!is_array($event)) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'NOT_FOUND',
                'http_status' => 404,
                'message' => null,
                'details' => null,
            ];
        }

        // Organizer cannot register to own event (RN-01.5)
        if ((int) $event['organizer_id'] === $userId) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'ORGANIZER_CANNOT_REGISTER',
                'http_status' => 403,
                'message' => null,
                'details' => null,
            ];
        }

        // Event must be published, organizer active, and not yet started (RN-01.6)
        if (
            (string) $event['status'] !== 'published'
            || (string) $event['organizer_status'] !== 'active'
            || ((int) $event['has_started']) === 1
        ) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'REGISTRATION_CLOSED',
                'http_status' => 409,
                'message' => null,
                'details' => null,
            ];
        }

        // 2. Check existing registration for (event_id, user_id) under lock (RN-01.4)
        $existingStmt = $pdo->prepare(
            'SELECT id, status
             FROM registrations
             WHERE event_id = :event_id AND user_id = :user_id
             FOR UPDATE'
        );
        $existingStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        $existingStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $existingStmt->execute();
        $existingReg = $existingStmt->fetch();

        if (is_array($existingReg) && in_array((string) $existingReg['status'], ['confirmed', 'checked_in'], true)) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'ALREADY_REGISTERED',
                'http_status' => 409,
                'message' => null,
                'details' => null,
            ];
        }

        // 3. Exact occupied count under event lock (RN-01.2)
        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM registrations
             WHERE event_id = :event_id
               AND status IN ('confirmed', 'checked_in')"
        );
        $countStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        $countStmt->execute();
        $occupiedCount = (int) $countStmt->fetchColumn();

        $capacity = (int) $event['capacity'];
        if ($occupiedCount >= $capacity) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'CAPACITY_EXCEEDED',
                'http_status' => 409,
                'message' => null,
                'details' => null,
            ];
        }

        $priceCents = (int) round((float) $event['price'] * 100);
        $isPaid = $priceCents > 0;
        $priceFormatted = number_format($priceCents / 100, 2, '.', '');
        $currency = (string) ($event['currency'] ?: APP_CURRENCY);

        // 4. Paid event validation & simulated payment failure branch
        if ($isPaid) {
            if ($simulatedMethod === null || !in_array($simulatedMethod, $allowedMethods, true)) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'code' => 'VALIDATION_ERROR',
                    'http_status' => 422,
                    'message' => null,
                    'details' => [
                        'simulated_method' => 'Selecciona un método de pago simulado válido.',
                    ],
                ];
            }

            if ($simulatedResult === 'failure') {
                // Release FOR UPDATE lock without creating registration or consuming capacity
                $pdo->rollBack();

                // Audit record for failed simulated attempt (registration_id = NULL)
                $failRef = registration_generate_reference_code('SIM-FAIL');
                $failStmt = $pdo->prepare(
                    "INSERT INTO payments (
                        registration_id, event_id, user_id, amount, currency,
                        simulated_method, status, reference_code, paid_at
                     ) VALUES (
                        NULL, :event_id, :user_id, :amount, :currency,
                        :method, 'failed', :reference_code, NULL
                     )"
                );
                $failStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
                $failStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
                $failStmt->bindValue(':amount', $priceFormatted, PDO::PARAM_STR);
                $failStmt->bindValue(':currency', $currency, PDO::PARAM_STR);
                $failStmt->bindValue(':method', $simulatedMethod, PDO::PARAM_STR);
                $failStmt->bindValue(':reference_code', $failRef, PDO::PARAM_STR);
                $failStmt->execute();

                return [
                    'ok' => false,
                    'code' => 'SIMULATED_PAYMENT_FAILED',
                    'http_status' => 402,
                    'message' => null,
                    'details' => null,
                ];
            }
        }

        // 5. Insert new registration or reactivate previously cancelled row with unique qr_token
        $nowStr = date('Y-m-d H:i:s');
        $amountToStore = $isPaid ? $priceFormatted : '0.00';
        $qrToken = null;
        $regId = 0;
        $maxQrAttempts = 6;

        for ($qrAttempt = 1; $qrAttempt <= $maxQrAttempts; $qrAttempt++) {
            $candidateToken = registration_generate_qr_token();
            try {
                if (is_array($existingReg)) {
                    $regId = (int) $existingReg['id'];
                    $reactivateStmt = $pdo->prepare(
                        "UPDATE registrations
                         SET status = 'confirmed',
                             amount_paid = :amount_paid,
                             qr_token = :qr_token,
                             checked_in_at = NULL,
                             checked_in_by = NULL,
                             cancelled_at = NULL,
                             registered_at = :registered_at
                         WHERE id = :id"
                    );
                    $reactivateStmt->bindValue(':amount_paid', $amountToStore, PDO::PARAM_STR);
                    $reactivateStmt->bindValue(':qr_token', $candidateToken, PDO::PARAM_STR);
                    $reactivateStmt->bindValue(':registered_at', $nowStr, PDO::PARAM_STR);
                    $reactivateStmt->bindValue(':id', $regId, PDO::PARAM_INT);
                    $reactivateStmt->execute();
                } else {
                    $insertStmt = $pdo->prepare(
                        "INSERT INTO registrations (
                            event_id, user_id, status, amount_paid, qr_token, registered_at
                         ) VALUES (
                            :event_id, :user_id, 'confirmed', :amount_paid, :qr_token, :registered_at
                         )"
                    );
                    $insertStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
                    $insertStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
                    $insertStmt->bindValue(':amount_paid', $amountToStore, PDO::PARAM_STR);
                    $insertStmt->bindValue(':qr_token', $candidateToken, PDO::PARAM_STR);
                    $insertStmt->bindValue(':registered_at', $nowStr, PDO::PARAM_STR);
                    $insertStmt->execute();
                    $regId = (int) $pdo->lastInsertId();
                }

                $qrToken = $candidateToken;
                break;
            } catch (PDOException $e) {
                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                if ($sqlState === '23000' && $driverCode === 1062 && $qrAttempt < $maxQrAttempts) {
                    continue;
                }
                throw $e;
            }
        }

        // 6. Create completed simulated payment row only for paid events (RN-03.5)
        $paymentPayload = null;
        if ($isPaid) {
            $refCode = registration_generate_reference_code('SIM');
            $payStmt = $pdo->prepare(
                "INSERT INTO payments (
                    registration_id, event_id, user_id, amount, currency,
                    simulated_method, status, reference_code, paid_at
                 ) VALUES (
                    :registration_id, :event_id, :user_id, :amount, :currency,
                    :method, 'completed', :reference_code, :paid_at
                 )"
            );
            $payStmt->bindValue(':registration_id', $regId, PDO::PARAM_INT);
            $payStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
            $payStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $payStmt->bindValue(':amount', $priceFormatted, PDO::PARAM_STR);
            $payStmt->bindValue(':currency', $currency, PDO::PARAM_STR);
            $payStmt->bindValue(':method', (string) $simulatedMethod, PDO::PARAM_STR);
            $payStmt->bindValue(':reference_code', $refCode, PDO::PARAM_STR);
            $payStmt->bindValue(':paid_at', $nowStr, PDO::PARAM_STR);
            $payStmt->execute();
            $payId = (int) $pdo->lastInsertId();

            $paymentPayload = [
                'id' => $payId,
                'simulated_method' => (string) $simulatedMethod,
                'status' => 'completed',
                'amount' => $priceFormatted,
                'currency' => $currency,
                'reference_code' => $refCode,
                'paid_at' => $nowStr,
            ];
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $modality = (string) $event['modality'];
    $onlineUrl = in_array($modality, ['online', 'hybrid'], true) && $event['online_url'] !== null
        ? (string) $event['online_url']
        : null;

    $availableSpots = max(0, $capacity - ($occupiedCount + 1));

    return [
        'ok' => true,
        'http_status' => 201,
        'data' => [
            'registration' => [
                'id' => $regId,
                'event_id' => $eventId,
                'status' => 'confirmed',
                'amount_paid' => $amountToStore,
                'currency' => $currency,
                'qr_token' => $qrToken,
                'registered_at' => $nowStr,
                'online_url' => $onlineUrl,
            ],
            'payment' => $paymentPayload,
            'available_spots' => $availableSpots,
            'message' => 'Inscripción confirmada correctamente.',
        ],
    ];
}

/**
 * Cancel the authenticated user's own registration before event start_datetime.
 * Frees 1 spot immediately and issues a 100% simulated refund if a completed payment exists.
 *
 * @return array{ok: true, http_status: int, data: array<string, mixed>}|array{ok: false, code: string, http_status: ?int, message: ?string, details: ?array<string, string>}
 */
function registration_cancel(PDO $pdo, int $userId, int $registrationId): array
{
    $pdo->beginTransaction();
    try {
        // Lock registration and parent event rows (RN-06)
        $stmt = $pdo->prepare(
            "SELECT
                r.id,
                r.event_id,
                r.user_id,
                r.status,
                r.amount_paid,
                e.currency,
                CASE WHEN NOW() < e.start_datetime THEN 1 ELSE 0 END AS before_start
             FROM registrations r
             INNER JOIN events e ON e.id = r.event_id
             WHERE r.id = :id
             FOR UPDATE"
        );
        $stmt->bindValue(':id', $registrationId, PDO::PARAM_INT);
        $stmt->execute();
        $reg = $stmt->fetch();

        if (!is_array($reg)) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'NOT_FOUND',
                'http_status' => 404,
                'message' => null,
                'details' => null,
            ];
        }

        if ((int) $reg['user_id'] !== $userId) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'FORBIDDEN_NOT_OWNER',
                'http_status' => 403,
                'message' => null,
                'details' => null,
            ];
        }

        if ((string) $reg['status'] !== 'confirmed' || ((int) $reg['before_start']) !== 1) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'CANCELLATION_WINDOW_CLOSED',
                'http_status' => 409,
                'message' => null,
                'details' => null,
            ];
        }

        $cancelledAt = date('Y-m-d H:i:s');

        $updRegStmt = $pdo->prepare(
            "UPDATE registrations
             SET status = 'cancelled_by_user',
                 qr_token = NULL,
                 cancelled_at = :cancelled_at
             WHERE id = :id"
        );
        $updRegStmt->bindValue(':cancelled_at', $cancelledAt, PDO::PARAM_STR);
        $updRegStmt->bindValue(':id', $registrationId, PDO::PARAM_INT);
        $updRegStmt->execute();

        // Check for completed simulated payment linked to this registration
        $payStmt = $pdo->prepare(
            "SELECT id, amount
             FROM payments
             WHERE registration_id = :registration_id
               AND status = 'completed'
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE"
        );
        $payStmt->bindValue(':registration_id', $registrationId, PDO::PARAM_INT);
        $payStmt->execute();
        $completedPay = $payStmt->fetch();

        $refunded = false;
        $refundAmount = '0.00';

        if (is_array($completedPay)) {
            $updPayStmt = $pdo->prepare(
                "UPDATE payments
                 SET status = 'refunded',
                     refunded_at = :refunded_at,
                     refund_reason = 'user_cancelled'
                 WHERE id = :id"
            );
            $updPayStmt->bindValue(':refunded_at', $cancelledAt, PDO::PARAM_STR);
            $updPayStmt->bindValue(':id', (int) $completedPay['id'], PDO::PARAM_INT);
            $updPayStmt->execute();

            $refunded = true;
            $refundAmount = number_format((float) $completedPay['amount'], 2, '.', '');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $currency = (string) ($reg['currency'] ?: APP_CURRENCY);
    $message = $refunded
        ? 'Inscripción cancelada. Se liberó tu cupo y se registró el reembolso simulado del 100 %.'
        : 'Inscripción cancelada. Se liberó tu cupo correctamente.';

    return [
        'ok' => true,
        'http_status' => 200,
        'data' => [
            'registration_id' => $registrationId,
            'status' => 'cancelled_by_user',
            'refunded' => $refunded,
            'refund_amount' => $refundAmount,
            'currency' => $currency,
            'cancelled_at' => $cancelledAt,
            'message' => $message,
        ],
    ];
}
