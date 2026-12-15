<?php
declare(strict_types=1);

/**
 * GET /api/events/show.php
 * Event detail endpoint with visibility rules for draft/suspended/cancelled and online_url.
 * Contract: docs/04-api.md §2.4 (Slice A1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

$idResult = validate_int($_GET['id'] ?? null, 1, null, true);
if (!$idResult['valid']) {
    json_error('VALIDATION_ERROR', null, 422, ['id' => (string) $idResult['error']]);
}

$eventId = (int) $idResult['value'];
$pdo = get_db_connection();

// Resolve active authenticated viewer if a session exists
$viewer = null;
if (!empty($_SESSION['user_id'])) {
    $candidate = fetch_session_user($pdo);
    if ($candidate !== null && $candidate['status'] === 'active') {
        $viewer = $candidate;
    }
}

$stmt = $pdo->prepare(
    "SELECT
        e.id,
        e.organizer_id,
        e.category_id,
        e.title,
        e.description,
        e.modality,
        e.location_address,
        e.city,
        e.latitude,
        e.longitude,
        e.online_url,
        e.start_datetime,
        e.end_datetime,
        e.capacity,
        e.price,
        e.currency,
        e.cover_image,
        e.status,
        e.cancellation_reason,
        e.moderation_reason,
        e.created_at,
        e.updated_at,
        u.full_name AS organizer_full_name,
        u.avatar AS organizer_avatar,
        u.status AS organizer_status,
        c.name AS category_name,
        c.slug AS category_slug,
        COALESCE(reg.registered_count, 0) AS registered_count,
        CASE WHEN e.end_datetime < NOW() THEN 1 ELSE 0 END AS is_past,
        CASE WHEN NOW() >= e.end_datetime THEN 1 ELSE 0 END AS has_ended,
        CASE WHEN e.start_datetime <= NOW() THEN 1 ELSE 0 END AS has_started
     FROM events e
     INNER JOIN users u ON u.id = e.organizer_id
     INNER JOIN categories c ON c.id = e.category_id
     LEFT JOIN (
        SELECT event_id, COUNT(*) AS registered_count
        FROM registrations
        WHERE status IN ('confirmed', 'checked_in')
        GROUP BY event_id
     ) reg ON reg.event_id = e.id
     WHERE e.id = :id
     LIMIT 1"
);
$stmt->bindValue(':id', $eventId, PDO::PARAM_INT);
$stmt->execute();
$event = $stmt->fetch();

if (!is_array($event)) {
    json_error('NOT_FOUND');
}

$isOwner = $viewer !== null && (int) $event['organizer_id'] === $viewer['id'];
$isAdmin = $viewer !== null && $viewer['role'] === 'admin';
$status = (string) $event['status'];
$organizerStatus = (string) $event['organizer_status'];

// draft, suspended, or organizer suspended -> visible ONLY to active owner or admin
if (in_array($status, ['draft', 'suspended'], true) || $organizerStatus === 'suspended') {
    if (!$isOwner && !$isAdmin) {
        json_error('NOT_FOUND');
    }
}

$isFavorite = false;
$myRegistration = null;
$hasActiveRegistration = false;

if ($viewer !== null) {
    $favStmt = $pdo->prepare(
        'SELECT 1 FROM favorites WHERE user_id = :user_id AND event_id = :event_id LIMIT 1'
    );
    $favStmt->bindValue(':user_id', $viewer['id'], PDO::PARAM_INT);
    $favStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $favStmt->execute();
    $isFavorite = $favStmt->fetchColumn() !== false;

    $regStmt = $pdo->prepare(
        'SELECT id, status, amount_paid, registered_at, checked_in_at, cancelled_at
         FROM registrations
         WHERE event_id = :event_id AND user_id = :user_id
         LIMIT 1'
    );
    $regStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $regStmt->bindValue(':user_id', $viewer['id'], PDO::PARAM_INT);
    $regStmt->execute();
    $regRow = $regStmt->fetch();

    if (is_array($regRow)) {
        $regStatus = (string) $regRow['status'];
        $hasActiveRegistration = in_array($regStatus, ['confirmed', 'checked_in'], true);
        $myRegistration = [
            'id' => (int) $regRow['id'],
            'status' => $regStatus,
            'amount_paid' => number_format((float) $regRow['amount_paid'], 2, '.', ''),
            'registered_at' => (string) $regRow['registered_at'],
            'checked_in_at' => $regRow['checked_in_at'] !== null ? (string) $regRow['checked_in_at'] : null,
            'cancelled_at' => $regRow['cancelled_at'] !== null ? (string) $regRow['cancelled_at'] : null,
        ];
    }
}

$modality = (string) $event['modality'];
$isOnlineOrHybrid = in_array($modality, ['online', 'hybrid'], true);

if ($isOnlineOrHybrid) {
    if ($isOwner || $isAdmin || $hasActiveRegistration) {
        $onlineUrl = $event['online_url'] !== null ? (string) $event['online_url'] : null;
        $onlineUrlLocked = false;
    } else {
        $onlineUrl = null;
        $onlineUrlLocked = true;
    }
} else {
    $onlineUrl = null;
    $onlineUrlLocked = false;
}

$capacity = (int) $event['capacity'];
$registeredCount = (int) $event['registered_count'];
$availableSpots = max(0, $capacity - $registeredCount);
$isPast = ((int) $event['is_past']) === 1;
$hasEnded = ((int) $event['has_ended']) === 1;
$hasStarted = ((int) $event['has_started']) === 1;

$revStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_reviews,
        ROUND(AVG(rating), 1) AS average_rating
     FROM reviews
     WHERE event_id = :event_id
       AND status = 'visible'"
);
$revStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$revStmt->execute();
$revRow = $revStmt->fetch() ?: [];

$totalReviews = (int) ($revRow['total_reviews'] ?? 0);
$averageRating = $totalReviews > 0 && $revRow['average_rating'] !== null
    ? round((float) $revRow['average_rating'], 1)
    : null;

$canReview = $viewer !== null
    && !$isOwner
    && $status === 'published'
    && $organizerStatus === 'active'
    && $hasEnded
    && $hasActiveRegistration;

$coverImage = $event['cover_image'] !== null && $event['cover_image'] !== ''
    ? (string) $event['cover_image']
    : null;
$coverUrl = GALLERY_EVENTS_RELATIVE_DIR . '/' . ($coverImage ?? GALLERY_EVENTS_DEFAULT_IMAGE);

$moderationReason = ($status === 'suspended' && ($isOwner || $isAdmin))
    ? ($event['moderation_reason'] !== null ? (string) $event['moderation_reason'] : null)
    : null;

$canRegister = $status === 'published'
    && $organizerStatus === 'active'
    && !$hasStarted
    && $availableSpots > 0
    && !$isOwner
    && !$hasActiveRegistration;

$canEdit = $isOwner && !in_array($status, ['suspended', 'cancelled'], true);

json_success([
    'event' => [
        'id' => (int) $event['id'],
        'organizer' => [
            'id' => (int) $event['organizer_id'],
            'full_name' => (string) $event['organizer_full_name'],
            'avatar' => $event['organizer_avatar'] !== null ? (string) $event['organizer_avatar'] : null,
        ],
        'category' => [
            'id' => (int) $event['category_id'],
            'name' => (string) $event['category_name'],
            'slug' => (string) $event['category_slug'],
        ],
        'title' => (string) $event['title'],
        'description' => (string) $event['description'],
        'modality' => $modality,
        'location_address' => $event['location_address'] !== null ? (string) $event['location_address'] : null,
        'city' => $event['city'] !== null ? (string) $event['city'] : null,
        'latitude' => $event['latitude'] !== null ? (string) $event['latitude'] : null,
        'longitude' => $event['longitude'] !== null ? (string) $event['longitude'] : null,
        'online_url' => $onlineUrl,
        'online_url_locked' => $onlineUrlLocked,
        'start_datetime' => (string) $event['start_datetime'],
        'end_datetime' => (string) $event['end_datetime'],
        'capacity' => $capacity,
        'registered_count' => $registeredCount,
        'available_spots' => $availableSpots,
        'price' => number_format((float) $event['price'], 2, '.', ''),
        'currency' => (string) $event['currency'],
        'cover_image' => $coverImage,
        'cover_url' => $coverUrl,
        'status' => $status,
        'cancellation_reason' => $event['cancellation_reason'] !== null ? (string) $event['cancellation_reason'] : null,
        'moderation_reason' => $moderationReason,
        'is_past' => $isPast,
        'created_at' => (string) $event['created_at'],
        'updated_at' => (string) $event['updated_at'],
    ],
    'viewer_context' => [
        'is_owner' => $isOwner,
        'is_favorite' => $isFavorite,
        'can_register' => $canRegister,
        'can_edit' => $canEdit,
        'can_review' => $canReview,
        'my_registration' => $myRegistration,
    ],
    'reviews_summary' => [
        'average_rating' => $averageRating,
        'total_reviews' => $totalReviews,
    ],
    'chat_room_id' => null,
], 200, true);
