<?php
declare(strict_types=1);

/**
 * GET /api/organizer/events.php
 * Lists the authenticated organizer's own events with summary metrics,
 * per-event occupancy/net revenue, moderation reason (if suspended),
 * edit/delete flags, optional status filter, and pagination.
 * Contract: docs/04-api.md §2.7 & docs/02-arquitectura.md §7 (Slice A4).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');
$authUser = require_auth();

$errors = [];

$statusResult = validate_enum(
    $_GET['status'] ?? null,
    ['all', 'draft', 'published', 'cancelled', 'suspended'],
    false,
    'all'
);
if (!$statusResult['valid']) {
    $errors['status'] = (string) $statusResult['error'];
}

$pageResult = validate_int($_GET['page'] ?? null, 1, null, false);
if (!$pageResult['valid']) {
    $errors['page'] = (string) $pageResult['error'];
}

$perPageResult = validate_int($_GET['per_page'] ?? null, 1, PAGINATION_MAX_PER_PAGE, false);
if (!$perPageResult['valid']) {
    $errors['per_page'] = (string) $perPageResult['error'];
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$organizerId = $authUser['id'];
$statusFilter = (string) $statusResult['value'];
$page = $pageResult['value'] ?? 1;
$perPage = $perPageResult['value'] ?? PAGINATION_TABLE_PER_PAGE;
$offset = ($page - 1) * $perPage;

$pdo = get_db_connection();

// 1. Global summary across ALL events owned by the authenticated user (no N+1)
$summarySql = "
    SELECT
        COUNT(e.id) AS total_events,
        COALESCE(SUM(COALESCE(reg.active_count, 0)), 0) AS active_attendees,
        COALESCE(SUM(COALESCE(pay.gross_revenue, 0.00)), 0.00) AS gross_revenue,
        COALESCE(SUM(COALESCE(pay.refunded_amount, 0.00)), 0.00) AS refunded_amount,
        COALESCE(SUM(COALESCE(pay.net_revenue, 0.00)), 0.00) AS net_revenue
    FROM events e
    LEFT JOIN (
        SELECT
            event_id,
            SUM(CASE WHEN status IN ('confirmed', 'checked_in') THEN 1 ELSE 0 END) AS active_count
        FROM registrations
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
    WHERE e.organizer_id = :organizer_id
";

$summaryStmt = $pdo->prepare($summarySql);
$summaryStmt->bindValue(':organizer_id', $organizerId, PDO::PARAM_INT);
$summaryStmt->execute();
$summaryRow = $summaryStmt->fetch() ?: [];

$summary = [
    'total_events' => (int) ($summaryRow['total_events'] ?? 0),
    'active_attendees' => (int) ($summaryRow['active_attendees'] ?? 0),
    'currency' => APP_CURRENCY,
    'gross_revenue' => number_format((float) ($summaryRow['gross_revenue'] ?? 0.0), 2, '.', ''),
    'refunded_amount' => number_format((float) ($summaryRow['refunded_amount'] ?? 0.0), 2, '.', ''),
    'net_revenue' => number_format((float) ($summaryRow['net_revenue'] ?? 0.0), 2, '.', ''),
];

// 2. Filtered total count for pagination
$where = ['e.organizer_id = :organizer_id'];
if ($statusFilter !== 'all') {
    $where[] = 'e.status = :status';
}
$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM events e WHERE {$whereSql}");
$countStmt->bindValue(':organizer_id', $organizerId, PDO::PARAM_INT);
if ($statusFilter !== 'all') {
    $countStmt->bindValue(':status', $statusFilter, PDO::PARAM_STR);
}
$countStmt->execute();
$total = (int) $countStmt->fetchColumn();

// 3. Paginated event list with aggregated registration counts and net revenue (no N+1)
$listSql = "
    SELECT
        e.id,
        e.title,
        c.name AS category_name,
        e.modality,
        e.start_datetime,
        e.end_datetime,
        e.capacity,
        COALESCE(reg.active_count, 0) AS registered_count,
        COALESCE(reg.total_history, 0) AS total_registrations_history,
        e.price,
        e.currency,
        COALESCE(pay.net_revenue, 0.00) AS net_revenue,
        e.status,
        e.moderation_reason
    FROM events e
    INNER JOIN categories c ON c.id = e.category_id
    LEFT JOIN (
        SELECT
            event_id,
            SUM(CASE WHEN status IN ('confirmed', 'checked_in') THEN 1 ELSE 0 END) AS active_count,
            COUNT(*) AS total_history
        FROM registrations
        GROUP BY event_id
    ) reg ON reg.event_id = e.id
    LEFT JOIN (
        SELECT
            event_id,
            SUM(CASE WHEN status = 'completed' THEN amount ELSE 0.00 END) AS net_revenue
        FROM payments
        GROUP BY event_id
    ) pay ON pay.event_id = e.id
    WHERE {$whereSql}
    ORDER BY e.created_at DESC, e.id DESC
    LIMIT :limit OFFSET :offset
";

$listStmt = $pdo->prepare($listSql);
$listStmt->bindValue(':organizer_id', $organizerId, PDO::PARAM_INT);
if ($statusFilter !== 'all') {
    $listStmt->bindValue(':status', $statusFilter, PDO::PARAM_STR);
}
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$rows = $listStmt->fetchAll();

$items = array_map(static function (array $row): array {
    $status = (string) $row['status'];
    $totalHistory = (int) $row['total_registrations_history'];

    return [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'category_name' => (string) $row['category_name'],
        'modality' => (string) $row['modality'],
        'start_datetime' => (string) $row['start_datetime'],
        'end_datetime' => (string) $row['end_datetime'],
        'capacity' => (int) $row['capacity'],
        'registered_count' => (int) $row['registered_count'],
        'total_registrations_history' => $totalHistory,
        'price' => number_format((float) $row['price'], 2, '.', ''),
        'currency' => (string) $row['currency'],
        'net_revenue' => number_format((float) $row['net_revenue'], 2, '.', ''),
        'status' => $status,
        'moderation_reason' => ($status === 'suspended' && $row['moderation_reason'] !== null)
            ? (string) $row['moderation_reason']
            : null,
        'can_edit' => !in_array($status, ['suspended', 'cancelled'], true),
        'can_delete_physically' => ($totalHistory === 0),
    ];
}, $rows);

json_success([
    'summary' => $summary,
    'items' => $items,
    'pagination' => build_pagination($page, $perPage, $total),
], 200, true);
