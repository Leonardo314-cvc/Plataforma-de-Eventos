<?php
declare(strict_types=1);

/**
 * GET /api/favorites/list.php
 * Paginated list of the authenticated user's saved favorite events.
 * Excludes draft/suspended events and events of suspended organizers.
 * Contract: docs/04-api.md §2.6 (Slice B1 — V1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');
$authUser = require_auth();

$errors = [];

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
$page = $pageResult['value'] ?? 1;
$perPage = $perPageResult['value'] ?? PAGINATION_CATALOG_PER_PAGE;
$offset = ($page - 1) * $perPage;

$pdo = get_db_connection();

$whereSql = "f.user_id = :user_id AND e.status NOT IN ('draft', 'suspended') AND u.status = 'active'";

// 1. Total count
$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM favorites f
     INNER JOIN events e ON e.id = f.event_id
     INNER JOIN users u ON u.id = e.organizer_id
     WHERE {$whereSql}"
);
$countStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
$countStmt->execute();
$total = (int) $countStmt->fetchColumn();

// 2. Paginated favorite events with aggregated active registrations (no N+1)
$listSql = "
    SELECT
        e.id,
        e.title,
        c.name AS category_name,
        e.modality,
        e.city,
        e.location_address,
        e.start_datetime,
        e.end_datetime,
        e.price,
        e.currency,
        e.capacity,
        e.cover_image,
        e.status,
        COALESCE(reg.registered_count, 0) AS registered_count,
        CASE WHEN e.end_datetime < NOW() THEN 1 ELSE 0 END AS is_past,
        f.created_at AS favorited_at
    FROM favorites f
    INNER JOIN events e ON e.id = f.event_id
    INNER JOIN users u ON u.id = e.organizer_id
    INNER JOIN categories c ON c.id = e.category_id
    LEFT JOIN (
        SELECT event_id, COUNT(*) AS registered_count
        FROM registrations
        WHERE status IN ('confirmed', 'checked_in')
        GROUP BY event_id
    ) reg ON reg.event_id = e.id
    WHERE {$whereSql}
    ORDER BY f.created_at DESC, e.id DESC
    LIMIT :limit OFFSET :offset
";

$listStmt = $pdo->prepare($listSql);
$listStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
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
        'category_name' => (string) $row['category_name'],
        'modality' => (string) $row['modality'],
        'city' => $row['city'] !== null ? (string) $row['city'] : null,
        'location_address' => $row['location_address'] !== null ? (string) $row['location_address'] : null,
        'start_datetime' => (string) $row['start_datetime'],
        'end_datetime' => (string) $row['end_datetime'],
        'price' => number_format((float) $row['price'], 2, '.', ''),
        'currency' => (string) ($row['currency'] ?: APP_CURRENCY),
        'capacity' => $capacity,
        'available_spots' => $availableSpots,
        'cover_image' => $coverImage,
        'cover_url' => $coverUrl,
        'status' => (string) $row['status'],
        'is_past' => ((int) $row['is_past']) === 1,
        'is_favorite' => true,
        'favorited_at' => (string) $row['favorited_at'],
    ];
}, $rows);

json_success([
    'items' => $items,
    'pagination' => build_pagination($page, $perPage, $total),
], 200, true);
