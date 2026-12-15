<?php
declare(strict_types=1);

/**
 * GET /api/registrations/my.php
 * Lists the authenticated user's own registrations grouped by tab (upcoming/past/cancelled/all),
 * with tab counts, latest simulated payment details, conditional online_url, and pagination.
 * Contract: docs/04-api.md §2.5 (Slice B1 — V1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');
$authUser = require_auth();

$errors = [];

$tabResult = validate_enum(
    $_GET['tab'] ?? null,
    ['upcoming', 'past', 'cancelled', 'all'],
    false,
    'upcoming'
);
if (!$tabResult['valid']) {
    $errors['tab'] = (string) $tabResult['error'];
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

$userId = $authUser['id'];
$tab = (string) $tabResult['value'];
$page = $pageResult['value'] ?? 1;
$perPage = $perPageResult['value'] ?? PAGINATION_TABLE_PER_PAGE;
$offset = ($page - 1) * $perPage;

$pdo = get_db_connection();

// 1. Tab counts across all registrations of the authenticated user (1 query)
$countsStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN r.status IN ('confirmed', 'checked_in') AND e.end_datetime >= NOW() THEN 1 ELSE 0 END), 0) AS upcoming_count,
        COALESCE(SUM(CASE WHEN r.status IN ('confirmed', 'checked_in') AND e.end_datetime < NOW() THEN 1 ELSE 0 END), 0) AS past_count,
        COALESCE(SUM(CASE WHEN r.status IN ('cancelled_by_user', 'cancelled_by_organizer') THEN 1 ELSE 0 END), 0) AS cancelled_count
     FROM registrations r
     INNER JOIN events e ON e.id = r.event_id
     WHERE r.user_id = :user_id"
);
$countsStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
$countsStmt->execute();
$countsRow = $countsStmt->fetch() ?: [];

$counts = [
    'upcoming' => (int) ($countsRow['upcoming_count'] ?? 0),
    'past' => (int) ($countsRow['past_count'] ?? 0),
    'cancelled' => (int) ($countsRow['cancelled_count'] ?? 0),
];

// 2. Tab filter & ordering
$tabWhereSql = '';
$orderBySql = 'e.start_datetime DESC, r.id DESC';

if ($tab === 'upcoming') {
    $tabWhereSql = " AND r.status IN ('confirmed', 'checked_in') AND e.end_datetime >= NOW()";
    $orderBySql = 'e.start_datetime ASC, r.id DESC';
    $total = $counts['upcoming'];
} elseif ($tab === 'past') {
    $tabWhereSql = " AND r.status IN ('confirmed', 'checked_in') AND e.end_datetime < NOW()";
    $total = $counts['past'];
} elseif ($tab === 'cancelled') {
    $tabWhereSql = " AND r.status IN ('cancelled_by_user', 'cancelled_by_organizer')";
    $total = $counts['cancelled'];
} else {
    $total = $counts['upcoming'] + $counts['past'] + $counts['cancelled'];
}

// 3. Paginated list with latest non-null payment per registration (no N+1, no duplicate rows)
$listSql = "
    SELECT
        r.id AS registration_id,
        r.status AS registration_status,
        r.amount_paid,
        r.qr_token,
        r.checked_in_at,
        r.registered_at,
        r.cancelled_at,
        e.id AS event_id,
        e.title AS event_title,
        e.cover_image,
        e.modality,
        e.city,
        e.location_address,
        e.online_url,
        e.start_datetime,
        e.end_datetime,
        e.currency,
        e.status AS event_status,
        CASE WHEN NOW() < e.start_datetime THEN 1 ELSE 0 END AS before_start,
        pay.status AS payment_status,
        pay.simulated_method,
        pay.reference_code,
        pay.paid_at,
        pay.refunded_at,
        pay.refund_reason
    FROM registrations r
    INNER JOIN events e ON e.id = r.event_id
    LEFT JOIN (
        SELECT p1.registration_id, p1.status, p1.simulated_method, p1.reference_code,
               p1.paid_at, p1.refunded_at, p1.refund_reason
        FROM payments p1
        INNER JOIN (
            SELECT registration_id, MAX(id) AS max_id
            FROM payments
            WHERE registration_id IS NOT NULL
            GROUP BY registration_id
        ) p2 ON p2.max_id = p1.id
    ) pay ON pay.registration_id = r.id
    WHERE r.user_id = :user_id{$tabWhereSql}
    ORDER BY {$orderBySql}
    LIMIT :limit OFFSET :offset
";

$listStmt = $pdo->prepare($listSql);
$listStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$rows = $listStmt->fetchAll();

$items = array_map(static function (array $row): array {
    $regStatus = (string) $row['registration_status'];
    $eventStatus = (string) $row['event_status'];
    $modality = (string) $row['modality'];
    $isActiveReg = in_array($regStatus, ['confirmed', 'checked_in'], true);

    $coverImage = $row['cover_image'] !== null && $row['cover_image'] !== ''
        ? (string) $row['cover_image']
        : null;
    $coverUrl = GALLERY_EVENTS_RELATIVE_DIR . '/' . ($coverImage ?? GALLERY_EVENTS_DEFAULT_IMAGE);

    // online_url visible ONLY for confirmed/checked_in on online/hybrid events (RN-07.2)
    $onlineUrl = ($isActiveReg && in_array($modality, ['online', 'hybrid'], true) && $row['online_url'] !== null)
        ? (string) $row['online_url']
        : null;

    $payment = null;
    if ($row['payment_status'] !== null) {
        $payment = [
            'status' => (string) $row['payment_status'],
            'simulated_method' => $row['simulated_method'] !== null ? (string) $row['simulated_method'] : null,
            'reference_code' => $row['reference_code'] !== null ? (string) $row['reference_code'] : null,
            'paid_at' => $row['paid_at'] !== null ? (string) $row['paid_at'] : null,
            'refunded_at' => $row['refunded_at'] !== null ? (string) $row['refunded_at'] : null,
            'refund_reason' => $row['refund_reason'] !== null ? (string) $row['refund_reason'] : null,
        ];
    }

    $canCancel = $regStatus === 'confirmed'
        && ((int) $row['before_start']) === 1
        && $eventStatus === 'published';

    return [
        'registration_id' => (int) $row['registration_id'],
        'status' => $regStatus,
        'amount_paid' => number_format((float) $row['amount_paid'], 2, '.', ''),
        'currency' => (string) ($row['currency'] ?: APP_CURRENCY),
        'qr_token' => $isActiveReg && $row['qr_token'] !== null ? (string) $row['qr_token'] : null,
        'checked_in_at' => $row['checked_in_at'] !== null ? (string) $row['checked_in_at'] : null,
        'registered_at' => (string) $row['registered_at'],
        'cancelled_at' => $row['cancelled_at'] !== null ? (string) $row['cancelled_at'] : null,
        'can_cancel' => $canCancel,
        'event' => [
            'id' => (int) $row['event_id'],
            'title' => (string) $row['event_title'],
            'cover_image' => $coverImage,
            'cover_url' => $coverUrl,
            'modality' => $modality,
            'city' => $row['city'] !== null ? (string) $row['city'] : null,
            'location_address' => $row['location_address'] !== null ? (string) $row['location_address'] : null,
            'online_url' => $onlineUrl,
            'start_datetime' => (string) $row['start_datetime'],
            'end_datetime' => (string) $row['end_datetime'],
            'status' => $eventStatus,
        ],
        'payment' => $payment,
    ];
}, $rows);

json_success([
    'tab' => $tab,
    'counts' => $counts,
    'items' => $items,
    'pagination' => build_pagination($page, $perPage, $total),
], 200, true);
