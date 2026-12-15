<?php
declare(strict_types=1);

/**
 * GET /api/reviews/list.php
 * Lists visible reviews, average rating (1 decimal), total count, and the viewer's own review
 * for a given event, enforcing the same event visibility rules as api/events/show.php.
 * Contract: docs/04-api.md §2.8 (Slice V2-C1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

$errors = [];

$eventIdResult = validate_int($_GET['event_id'] ?? null, 1, null, true);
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

$eventId = (int) $eventIdResult['value'];
$page = $pageResult['value'] ?? 1;
$perPage = $perPageResult['value'] ?? PAGINATION_REVIEWS_PER_PAGE;
$offset = ($page - 1) * $perPage;

$pdo = get_db_connection();

// Resolve active authenticated viewer (optional for public reads)
$viewer = null;
if (!empty($_SESSION['user_id'])) {
    $candidate = fetch_session_user($pdo);
    if ($candidate !== null && $candidate['status'] === 'active') {
        $viewer = $candidate;
    }
}

// Verify event exists and enforce visibility rules matching api/events/show.php
$eventStmt = $pdo->prepare(
    'SELECT e.id, e.organizer_id, e.status, u.status AS organizer_status
     FROM events e
     INNER JOIN users u ON u.id = e.organizer_id
     WHERE e.id = :id
     LIMIT 1'
);
$eventStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
$eventStmt->execute();
$eventRow = $eventStmt->fetch();

if (!is_array($eventRow)) {
    json_error('NOT_FOUND');
}

$isOwner = $viewer !== null && (int) $eventRow['organizer_id'] === $viewer['id'];
$isAdmin = $viewer !== null && $viewer['role'] === 'admin';
$eventStatus = (string) $eventRow['status'];
$organizerStatus = (string) $eventRow['organizer_status'];

if (in_array($eventStatus, ['draft', 'suspended'], true) || $organizerStatus === 'suspended') {
    if (!$isOwner && !$isAdmin) {
        json_error('NOT_FOUND');
    }
}

// 1. Visible reviews summary (hidden reviews NEVER count)
$summaryStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_reviews,
        ROUND(AVG(rating), 1) AS average_rating
     FROM reviews
     WHERE event_id = :event_id
       AND status = 'visible'"
);
$summaryStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$summaryStmt->execute();
$summaryRow = $summaryStmt->fetch() ?: [];

$totalReviews = (int) ($summaryRow['total_reviews'] ?? 0);
$averageRating = $totalReviews > 0 && $summaryRow['average_rating'] !== null
    ? round((float) $summaryRow['average_rating'], 1)
    : null;

// 2. Viewer's own visible review (if authenticated)
$myReview = null;
if ($viewer !== null) {
    $myStmt = $pdo->prepare(
        "SELECT id, rating, comment, created_at, updated_at
         FROM reviews
         WHERE event_id = :event_id
           AND user_id = :user_id
           AND status = 'visible'
         LIMIT 1"
    );
    $myStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $myStmt->bindValue(':user_id', $viewer['id'], PDO::PARAM_INT);
    $myStmt->execute();
    $myRow = $myStmt->fetch();

    if (is_array($myRow)) {
        $myReview = [
            'id' => (int) $myRow['id'],
            'rating' => (int) $myRow['rating'],
            'comment' => $myRow['comment'] !== null ? (string) $myRow['comment'] : null,
            'created_at' => (string) $myRow['created_at'],
            'updated_at' => (string) $myRow['updated_at'],
        ];
    }
}

// 3. Paginated visible reviews
$listStmt = $pdo->prepare(
    "SELECT
        r.id,
        r.user_id,
        r.rating,
        r.comment,
        r.created_at,
        r.updated_at,
        u.full_name,
        u.avatar
     FROM reviews r
     INNER JOIN users u ON u.id = r.user_id
     WHERE r.event_id = :event_id
       AND r.status = 'visible'
     ORDER BY r.created_at DESC, r.id DESC
     LIMIT :limit OFFSET :offset"
);
$listStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$rows = $listStmt->fetchAll();

$viewerId = $viewer !== null ? $viewer['id'] : null;

$items = array_map(static function (array $row) use ($viewerId): array {
    $authorId = (int) $row['user_id'];

    return [
        'id' => (int) $row['id'],
        'user' => [
            'id' => $authorId,
            'full_name' => (string) $row['full_name'],
            'avatar' => $row['avatar'] !== null ? (string) $row['avatar'] : null,
        ],
        'rating' => (int) $row['rating'],
        'comment' => $row['comment'] !== null ? (string) $row['comment'] : null,
        'is_mine' => $viewerId !== null && $authorId === $viewerId,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}, $rows);

json_success([
    'event_id' => $eventId,
    'average_rating' => $averageRating,
    'total_reviews' => $totalReviews,
    'my_review' => $myReview,
    'items' => $items,
    'pagination' => build_pagination($page, $perPage, $totalReviews),
], 200, true);
