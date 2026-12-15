<?php
declare(strict_types=1);

/**
 * GET /api/organizer/reviews.php
 * Lists visible reviews received across the authenticated organizer's own events
 * (optionally filtered by event_id validated with require_event_owner).
 * Contract: docs/04-api.md §2.7 (Slice V2-C1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');
$authUser = require_auth();

$errors = [];

$eventIdResult = validate_int($_GET['event_id'] ?? null, 1, null, false);
if (!$eventIdResult['valid']) {
    $errors['event_id'] = (string) $eventIdResult['error'];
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
$eventId = $eventIdResult['value'];
$page = $pageResult['value'] ?? 1;
$perPage = $perPageResult['value'] ?? PAGINATION_TABLE_PER_PAGE;
$offset = ($page - 1) * $perPage;

$pdo = get_db_connection();

if ($eventId !== null) {
    require_event_owner($pdo, $eventId, $organizerId);
}

$where = [
    'e.organizer_id = :organizer_id',
    "r.status = 'visible'",
];
if ($eventId !== null) {
    $where[] = 'r.event_id = :event_id';
}
$whereSql = implode(' AND ', $where);

// 1. Summary (visible reviews only)
$summarySql = "
    SELECT
        COUNT(r.id) AS total_reviews,
        ROUND(AVG(r.rating), 1) AS average_rating
    FROM reviews r
    INNER JOIN events e ON e.id = r.event_id
    WHERE {$whereSql}
";
$summaryStmt = $pdo->prepare($summarySql);
$summaryStmt->bindValue(':organizer_id', $organizerId, PDO::PARAM_INT);
if ($eventId !== null) {
    $summaryStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
}
$summaryStmt->execute();
$summaryRow = $summaryStmt->fetch() ?: [];

$totalReviews = (int) ($summaryRow['total_reviews'] ?? 0);
$averageRating = $totalReviews > 0 && $summaryRow['average_rating'] !== null
    ? round((float) $summaryRow['average_rating'], 1)
    : null;

// 2. Paginated reviews list (no N+1)
$listSql = "
    SELECT
        r.id,
        r.event_id,
        e.title AS event_title,
        r.user_id,
        u.full_name,
        u.avatar,
        r.rating,
        r.comment,
        r.created_at,
        r.updated_at
    FROM reviews r
    INNER JOIN events e ON e.id = r.event_id
    INNER JOIN users u ON u.id = r.user_id
    WHERE {$whereSql}
    ORDER BY r.created_at DESC, r.id DESC
    LIMIT :limit OFFSET :offset
";
$listStmt = $pdo->prepare($listSql);
$listStmt->bindValue(':organizer_id', $organizerId, PDO::PARAM_INT);
if ($eventId !== null) {
    $listStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
}
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$rows = $listStmt->fetchAll();

$items = array_map(static function (array $row): array {
    return [
        'id' => (int) $row['id'],
        'event_id' => (int) $row['event_id'],
        'event_title' => (string) $row['event_title'],
        'user' => [
            'id' => (int) $row['user_id'],
            'full_name' => (string) $row['full_name'],
            'avatar' => $row['avatar'] !== null ? (string) $row['avatar'] : null,
        ],
        'rating' => (int) $row['rating'],
        'comment' => $row['comment'] !== null ? (string) $row['comment'] : null,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}, $rows);

json_success([
    'summary' => [
        'average_rating' => $averageRating,
        'total_reviews' => $totalReviews,
    ],
    'items' => $items,
    'pagination' => build_pagination($page, $perPage, $totalReviews),
], 200, true);
