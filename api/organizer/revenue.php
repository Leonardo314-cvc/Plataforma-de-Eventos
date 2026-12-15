<?php
declare(strict_types=1);

/**
 * GET /api/organizer/revenue.php
 * Simulated revenue breakdown (gross, refunded, net) in PEN for the authenticated
 * organizer's events (all or a single event_id). Excludes 'failed' payments.
 * Contract: docs/04-api.md §2.7 & docs/02-arquitectura.md §7 (Slice A4).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');
$authUser = require_auth();

$eventIdResult = validate_int($_GET['event_id'] ?? null, 1, null, false);
if (!$eventIdResult['valid']) {
    json_error('VALIDATION_ERROR', null, 422, ['event_id' => (string) $eventIdResult['error']]);
}

$organizerId = $authUser['id'];
$eventId = $eventIdResult['value'];

$pdo = get_db_connection();

// Enforce ownership when filtering by a specific event_id
if ($eventId !== null) {
    require_event_owner($pdo, $eventId, $organizerId);
}

// Single aggregated query (docs/02-arquitectura.md §7.2; no N+1; excludes 'failed' payments)
$whereEventSql = $eventId !== null ? ' AND e.id = :event_id' : '';

$sql = "
    SELECT
        e.id AS event_id,
        e.title,
        e.capacity,
        COALESCE(reg.confirmed_count, 0) AS confirmed_attendees,
        COALESCE(pay.gross_revenue, 0.00) AS gross_revenue,
        COALESCE(pay.refunded_amount, 0.00) AS refunded_amount,
        COALESCE(pay.net_revenue, 0.00) AS net_revenue
    FROM events e
    LEFT JOIN (
        SELECT
            event_id,
            COUNT(*) AS confirmed_count
        FROM registrations
        WHERE status IN ('confirmed', 'checked_in')
        GROUP BY event_id
    ) reg ON reg.event_id = e.id
    LEFT JOIN (
        SELECT
            event_id,
            SUM(CASE WHEN status IN ('completed', 'refunded') THEN amount ELSE 0.00 END) AS gross_revenue,
            SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0.00 END) AS refunded_amount,
            SUM(CASE WHEN status = 'completed' THEN amount ELSE 0.00 END) AS net_revenue
        FROM payments
        GROUP BY event_id
    ) pay ON pay.event_id = e.id
    WHERE e.organizer_id = :organizer_id{$whereEventSql}
    ORDER BY e.start_datetime DESC, e.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':organizer_id', $organizerId, PDO::PARAM_INT);
if ($eventId !== null) {
    $stmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
}
$stmt->execute();
$rows = $stmt->fetchAll();

$totalConfirmed = 0;
$totalGrossCents = 0;
$totalRefundedCents = 0;
$totalNetCents = 0;

$events = [];
foreach ($rows as $row) {
    $confirmed = (int) $row['confirmed_attendees'];
    $grossCents = (int) round((float) $row['gross_revenue'] * 100);
    $refundedCents = (int) round((float) $row['refunded_amount'] * 100);
    $netCents = (int) round((float) $row['net_revenue'] * 100);

    $totalConfirmed += $confirmed;
    $totalGrossCents += $grossCents;
    $totalRefundedCents += $refundedCents;
    $totalNetCents += $netCents;

    $events[] = [
        'event_id' => (int) $row['event_id'],
        'title' => (string) $row['title'],
        'capacity' => (int) $row['capacity'],
        'confirmed_attendees' => $confirmed,
        'gross_revenue' => number_format($grossCents / 100, 2, '.', ''),
        'refunded_amount' => number_format($refundedCents / 100, 2, '.', ''),
        'net_revenue' => number_format($netCents / 100, 2, '.', ''),
    ];
}

json_success([
    'currency' => APP_CURRENCY,
    'totals' => [
        'confirmed_attendees' => $totalConfirmed,
        'gross_revenue' => number_format($totalGrossCents / 100, 2, '.', ''),
        'refunded_amount' => number_format($totalRefundedCents / 100, 2, '.', ''),
        'net_revenue' => number_format($totalNetCents / 100, 2, '.', ''),
    ],
    'events' => $events,
], 200, true);
