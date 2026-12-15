<?php
declare(strict_types=1);

/**
 * GET /api/events/list.php
 * Public paginated event catalog with combinable filters and search.
 * Contract: docs/04-api.md §2.4 (Slice A1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

$errors = [];

// Search text q (max 120 chars)
$qResult = validate_string($_GET['q'] ?? null, 1, 120, false);
if (!$qResult['valid']) {
    $errors['q'] = (string) $qResult['error'];
}

// Optional category_id >= 1
$categoryResult = validate_int($_GET['category_id'] ?? null, 1, null, false);
if (!$categoryResult['valid']) {
    $errors['category_id'] = (string) $categoryResult['error'];
}

// Optional modality enum
$modalityResult = validate_enum($_GET['modality'] ?? null, ['in_person', 'online', 'hybrid'], false);
if (!$modalityResult['valid']) {
    $errors['modality'] = (string) $modalityResult['error'];
}

// Optional price_type enum (default 'all')
$priceTypeResult = validate_enum($_GET['price_type'] ?? null, ['all', 'free', 'paid'], false, 'all');
if (!$priceTypeResult['valid']) {
    $errors['price_type'] = (string) $priceTypeResult['error'];
}

// Optional date range (YYYY-MM-DD)
$dateFromResult = validate_date($_GET['date_from'] ?? null, false);
if (!$dateFromResult['valid']) {
    $errors['date_from'] = (string) $dateFromResult['error'];
}

$dateToResult = validate_date($_GET['date_to'] ?? null, false);
if (!$dateToResult['valid']) {
    $errors['date_to'] = (string) $dateToResult['error'];
}

if (
    $dateFromResult['valid']
    && $dateToResult['valid']
    && $dateFromResult['value'] !== null
    && $dateToResult['value'] !== null
    && $dateToResult['value'] < $dateFromResult['value']
) {
    $errors['date_to'] = 'La fecha final debe ser igual o posterior a la fecha inicial.';
}

// Optional include_past boolean flag (default false)
$includePastRaw = $_GET['include_past'] ?? null;
if (
    $includePastRaw !== null
    && $includePastRaw !== ''
    && !in_array(strtolower(trim((string) $includePastRaw)), ['0', '1', 'true', 'false'], true)
) {
    $errors['include_past'] = 'El parámetro include_past debe ser 0 o 1.';
}
$includePast = validate_bool_flag($includePastRaw, false);

// Whitelisted sort parameter (never interpolated from raw input)
$sortWhitelist = [
    'soonest' => 'e.start_datetime ASC, e.id ASC',
    'price_asc' => 'e.price ASC, e.start_datetime ASC, e.id ASC',
    'price_desc' => 'e.price DESC, e.start_datetime ASC, e.id ASC',
];
$sortResult = validate_enum($_GET['sort'] ?? null, array_keys($sortWhitelist), false, 'soonest');
if (!$sortResult['valid']) {
    $errors['sort'] = (string) $sortResult['error'];
}

// Pagination parameters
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

$q = $qResult['value'];
$categoryId = $categoryResult['value'];
$modality = $modalityResult['value'];
$priceType = (string) $priceTypeResult['value'];
$dateFrom = $dateFromResult['value'];
$dateTo = $dateToResult['value'];
$sortKey = (string) $sortResult['value'];
$orderBySql = $sortWhitelist[$sortKey];
$page = $pageResult['value'] ?? 1;
$perPage = $perPageResult['value'] ?? PAGINATION_CATALOG_PER_PAGE;
$offset = ($page - 1) * $perPage;

$pdo = get_db_connection();

// Resolve active authenticated viewer (if any) for is_favorite
$viewerId = null;
if (!empty($_SESSION['user_id'])) {
    $viewer = fetch_session_user($pdo);
    if ($viewer !== null && $viewer['status'] === 'active') {
        $viewerId = $viewer['id'];
    }
}

// Build WHERE clause strictly with bound parameters
$where = [
    "e.status = 'published'",
    "u.status = 'active'",
];
$params = [];

if (!$includePast) {
    $where[] = 'e.end_datetime >= NOW()';
}

if ($q !== null) {
    // Escape LIKE wildcards (% and _) with explicit ESCAPE '!'
    $escapedLike = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(e.title LIKE :q_title ESCAPE '!' OR e.description LIKE :q_desc ESCAPE '!' OR COALESCE(e.city, '') LIKE :q_city ESCAPE '!' OR COALESCE(e.location_address, '') LIKE :q_addr ESCAPE '!')";
    $params[':q_title'] = $escapedLike;
    $params[':q_desc'] = $escapedLike;
    $params[':q_city'] = $escapedLike;
    $params[':q_addr'] = $escapedLike;
}

if ($categoryId !== null) {
    $where[] = 'e.category_id = :category_id';
    $params[':category_id'] = $categoryId;
}

if ($modality !== null) {
    $where[] = 'e.modality = :modality';
    $params[':modality'] = $modality;
}

if ($priceType === 'free') {
    $where[] = 'e.price = 0.00';
} elseif ($priceType === 'paid') {
    $where[] = 'e.price > 0.00';
}

if ($dateFrom !== null) {
    $where[] = 'e.start_datetime >= :date_from';
    $params[':date_from'] = $dateFrom . ' 00:00:00';
}

if ($dateTo !== null) {
    $where[] = 'e.start_datetime <= :date_to';
    $params[':date_to'] = $dateTo . ' 23:59:59';
}

$whereSql = implode(' AND ', $where);

// Total count query
$countSql = "
    SELECT COUNT(*) AS total
    FROM events e
    INNER JOIN users u ON u.id = e.organizer_id
    WHERE {$whereSql}
";
$countStmt = $pdo->prepare($countSql);
foreach ($params as $key => $val) {
    $countStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$countStmt->execute();
$total = (int) $countStmt->fetchColumn();

// Paginated items query (NEVER selects e.online_url)
$favoriteJoinSql = $viewerId !== null
    ? 'LEFT JOIN favorites f ON f.event_id = e.id AND f.user_id = :viewer_id'
    : '';
$favoriteSelectSql = $viewerId !== null
    ? 'CASE WHEN f.event_id IS NOT NULL THEN 1 ELSE 0 END AS is_favorite'
    : '0 AS is_favorite';

$listSql = "
    SELECT
        e.id,
        e.title,
        e.category_id,
        c.name AS category_name,
        c.slug AS category_slug,
        e.modality,
        e.city,
        e.location_address,
        e.start_datetime,
        e.end_datetime,
        e.price,
        e.currency,
        e.capacity,
        e.cover_image,
        COALESCE(reg.registered_count, 0) AS registered_count,
        rev.rating_avg,
        COALESCE(rev.reviews_count, 0) AS reviews_count,
        CASE WHEN e.end_datetime < NOW() THEN 1 ELSE 0 END AS is_past,
        {$favoriteSelectSql}
    FROM events e
    INNER JOIN users u ON u.id = e.organizer_id
    INNER JOIN categories c ON c.id = e.category_id
    LEFT JOIN (
        SELECT event_id, COUNT(*) AS registered_count
        FROM registrations
        WHERE status IN ('confirmed', 'checked_in')
        GROUP BY event_id
    ) reg ON reg.event_id = e.id
    LEFT JOIN (
        SELECT
            event_id,
            ROUND(AVG(rating), 1) AS rating_avg,
            COUNT(*) AS reviews_count
        FROM reviews
        WHERE status = 'visible'
        GROUP BY event_id
    ) rev ON rev.event_id = e.id
    {$favoriteJoinSql}
    WHERE {$whereSql}
    ORDER BY {$orderBySql}
    LIMIT :limit OFFSET :offset
";

$listStmt = $pdo->prepare($listSql);
foreach ($params as $key => $val) {
    $listStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
if ($viewerId !== null) {
    $listStmt->bindValue(':viewer_id', $viewerId, PDO::PARAM_INT);
}
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$rows = $listStmt->fetchAll();

$items = array_map(static function (array $row): array {
    $capacity = (int) $row['capacity'];
    $registeredCount = (int) $row['registered_count'];
    $availableSpots = max(0, $capacity - $registeredCount);
    $coverImage = $row['cover_image'] !== null && $row['cover_image'] !== ''
        ? (string) $row['cover_image']
        : null;
    $coverUrl = GALLERY_EVENTS_RELATIVE_DIR . '/' . ($coverImage ?? GALLERY_EVENTS_DEFAULT_IMAGE);

    return [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'category' => [
            'id' => (int) $row['category_id'],
            'name' => (string) $row['category_name'],
            'slug' => (string) $row['category_slug'],
        ],
        'modality' => (string) $row['modality'],
        'city' => $row['city'] !== null ? (string) $row['city'] : null,
        'location_address' => $row['location_address'] !== null ? (string) $row['location_address'] : null,
        'start_datetime' => (string) $row['start_datetime'],
        'end_datetime' => (string) $row['end_datetime'],
        'price' => number_format((float) $row['price'], 2, '.', ''),
        'currency' => (string) $row['currency'],
        'capacity' => $capacity,
        'registered_count' => $registeredCount,
        'available_spots' => $availableSpots,
        'cover_image' => $coverImage,
        'cover_url' => $coverUrl,
        'is_past' => ((int) $row['is_past']) === 1,
        'is_favorite' => ((int) $row['is_favorite']) === 1,
        'rating_avg' => $row['rating_avg'] !== null ? round((float) $row['rating_avg'], 1) : null,
        'reviews_count' => (int) $row['reviews_count'],
    ];
}, $rows);

json_success([
    'items' => $items,
    'pagination' => build_pagination($page, $perPage, $total),
], 200, false);
