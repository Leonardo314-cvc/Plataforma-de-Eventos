<?php
declare(strict_types=1);

/**
 * GET /api/organizer/attendees.php
 * Paginated attendee list for a specific event owned by the authenticated user.
 * Supports status filter, escaped LIKE search on full_name/email, and event occupancy summary.
 * Contract: docs/04-api.md §2.7 (Slice A4).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');
$authUser = require_auth();

$errors = [];

$eventIdResult = validate_int($_GET['event_id'] ?? null, 1, null, true);
if (!$eventIdResult['valid']) {
    $errors['event_id'] = (string) $eventIdResult['error'];
}

$statusResult = validate_enum(
    $_GET['status'] ?? null,
    ['all', 'confirmed', 'checked_in', 'cancelled_by_user', 'cancelled_by_organizer'],
    false,
    'all'
);
if (!$statusResult['valid']) {
    $errors['status'] = (string) $statusResult['error'];
}

$qResult = validate_string($_GET['q'] ?? null, 1, 120, false);
if (!$qResult['valid']) {
    $errors['q'] = (string) $qResult['error'];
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

$eventId = (int) $eventIdResult['value'];
$statusFilter = (string) $statusResult['value'];
$q = $qResult['value'];
$page = $pageResult['value'] ?? 1;
$perPage = $perPageResult['value'] ?? PAGINATION_TABLE_PER_PAGE;
$offset = ($page - 1) * $perPage;

$pdo = get_db_connection();

// Enforce strict ownership (404 if event does not exist, 403 FORBIDDEN_NOT_OWNER if owned by someone else)
$eventRow = require_event_owner($pdo, $eventId, $authUser['id']);

// 1. Event occupancy summary (independent of search/status filters)
$statsStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN status IN ('confirmed', 'checked_in') THEN 1 ELSE 0 END), 0) AS confirmed_count,
        COALESCE(SUM(CASE WHEN status = 'checked_in' THEN 1 ELSE 0 END), 0) AS checked_in_count
     FROM registrations
     WHERE event_id = :event_id"
);
$statsStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$statsStmt->execute();
$statsRow = $statsStmt->fetch() ?: [];

$capacity = (int) $eventRow['capacity'];
$confirmedCount = (int) ($statsRow['confirmed_count'] ?? 0);
$checkedInCount = (int) ($statsRow['checked_in_count'] ?? 0);
$occupancyPercent = $capacity > 0 ? round(($confirmedCount / $capacity) * 100, 1) : 0.0;

// 2. Build filtered WHERE clause
$where = ['r.event_id = :event_id'];
$params = [':event_id' => $eventId];

if ($statusFilter !== 'all') {
    $where[] = 'r.status = :status';
    $params[':status'] = $statusFilter;
}

if ($q !== null) {
    // Escape LIKE wildcards (%, _, and escape char !)
    $escapedLike = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(u.full_name LIKE :q_name ESCAPE '!' OR u.email LIKE :q_email ESCAPE '!')";
    $params[':q_name'] = $escapedLike;
    $params[':q_email'] = $escapedLike;
}

$whereSql = implode(' AND ', $where);

$countSql = "
    SELECT COUNT(*)
    FROM registrations r
    INNER JOIN users u ON u.id = r.user_id
    WHERE {$whereSql}
";
$countStmt = $pdo->prepare($countSql);
foreach ($params as $key => $val) {
    $countStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$countStmt->execute();
$total = (int) $countStmt->fetchColumn();

// 3. Paginated attendees list with latest non-null payment per registration (no N+1, no duplicates)
$listSql = "
    SELECT
        r.id AS registration_id,
        r.user_id,
        u.full_name,
        u.email,
        r.registered_at,
        r.status AS registration_status,
        r.amount_paid,
        r.checked_in_at,
        pay.status AS payment_status,
        pay.reference_code
    FROM registrations r
    INNER JOIN users u ON u.id = r.user_id
    LEFT JOIN (
        SELECT p1.registration_id, p1.status, p1.reference_code
        FROM payments p1
        INNER JOIN (
            SELECT registration_id, MAX(id) AS max_id
            FROM payments
            WHERE registration_id IS NOT NULL
            GROUP BY registration_id
        ) p2 ON p2.max_id = p1.id
    ) pay ON pay.registration_id = r.id
    WHERE {$whereSql}
    ORDER BY r.registered_at DESC, r.id DESC
    LIMIT :limit OFFSET :offset
";

$listStmt = $pdo->prepare($listSql);
foreach ($params as $key => $val) {
    $listStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$rows = $listStmt->fetchAll();

$eventCurrency = (string) ($eventRow['currency'] ?? APP_CURRENCY);

$items = array_map(static function (array $row) use ($eventCurrency): array {
    return [
        'registration_id' => (int) $row['registration_id'],
        'user_id' => (int) $row['user_id'],
        'full_name' => (string) $row['full_name'],
        'email' => (string) $row['email'],
        'registered_at' => (string) $row['registered_at'],
        'registration_status' => (string) $row['registration_status'],
        'amount_paid' => number_format((float) $row['amount_paid'], 2, '.', ''),
        'currency' => $eventCurrency,
        'payment_status' => $row['payment_status'] !== null ? (string) $row['payment_status'] : null,
        'reference_code' => $row['reference_code'] !== null ? (string) $row['reference_code'] : null,
        'checked_in_at' => $row['checked_in_at'] !== null ? (string) $row['checked_in_at'] : null,
    ];
}, $rows);

json_success([
    'event' => [
        'id' => (int) $eventRow['id'],
        'title' => (string) $eventRow['title'],
        'capacity' => $capacity,
        'confirmed_count' => $confirmedCount,
        'checked_in_count' => $checkedInCount,
        'occupancy_percent' => $occupancyPercent,
    ],
    'items' => $items,
    'pagination' => build_pagination($page, $perPage, $total),
], 200, true);
