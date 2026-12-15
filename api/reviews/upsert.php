<?php
declare(strict_types=1);

/**
 * POST /api/reviews/upsert.php
 * Creates (201) or updates (200) the authenticated user's review for a finished published event.
 * Enforces RN-04: confirmed/checked_in attendee, event published & ended (NOW() >= end_datetime),
 * and not the event organizer.
 * Contract: docs/04-api.md §2.8 (Slice V2-C1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();
$errors = [];

$eventIdResult = validate_int($body['event_id'] ?? null, 1, null, true);
if (!$eventIdResult['valid']) {
    $errors['event_id'] = (string) $eventIdResult['error'];
}

$ratingResult = validate_int($body['rating'] ?? null, 1, 5, true);
if (!$ratingResult['valid']) {
    $errors['rating'] = 'La calificación debe ser un número entero entre 1 y 5.';
}

$commentResult = validate_string($body['comment'] ?? null, 1, 1000, false);
if (!$commentResult['valid']) {
    $errors['comment'] = (string) $commentResult['error'];
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$userId = $authUser['id'];
$eventId = (int) $eventIdResult['value'];
$rating = (int) $ratingResult['value'];
$comment = $commentResult['value']; // null when empty

$pdo = get_db_connection();

// 1. Load event and check existence
$eventStmt = $pdo->prepare(
    "SELECT
        e.id,
        e.organizer_id,
        e.status,
        u.status AS organizer_status,
        CASE WHEN NOW() >= e.end_datetime THEN 1 ELSE 0 END AS has_ended
     FROM events e
     INNER JOIN users u ON u.id = e.organizer_id
     WHERE e.id = :id
     LIMIT 1"
);
$eventStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
$eventStmt->execute();
$eventRow = $eventStmt->fetch();

if (!is_array($eventRow)) {
    json_error('NOT_FOUND');
}

// 2. RN-04 eligibility checks
if (
    (int) $eventRow['organizer_id'] === $userId
    || (string) $eventRow['status'] !== 'published'
    || (string) $eventRow['organizer_status'] !== 'active'
    || ((int) $eventRow['has_ended']) !== 1
) {
    json_error('REVIEW_NOT_ELIGIBLE');
}

$regStmt = $pdo->prepare(
    "SELECT id
     FROM registrations
     WHERE event_id = :event_id
       AND user_id = :user_id
       AND status IN ('confirmed', 'checked_in')
     LIMIT 1"
);
$regStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$regStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
$regStmt->execute();

if ($regStmt->fetchColumn() === false) {
    json_error('REVIEW_NOT_ELIGIBLE');
}

// 3. Upsert (1 review per user/event enforced by uq_reviews_event_user)
$existingStmt = $pdo->prepare(
    'SELECT id FROM reviews WHERE event_id = :event_id AND user_id = :user_id LIMIT 1'
);
$existingStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$existingStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
$existingStmt->execute();
$existingId = $existingStmt->fetchColumn();

if ($existingId === false) {
    $insertStmt = $pdo->prepare(
        "INSERT INTO reviews (event_id, user_id, rating, comment, status)
         VALUES (:event_id, :user_id, :rating, :comment, 'visible')"
    );
    $insertStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $insertStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $insertStmt->bindValue(':rating', $rating, PDO::PARAM_INT);
    $insertStmt->bindValue(':comment', $comment, $comment === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $insertStmt->execute();

    $reviewId = (int) $pdo->lastInsertId();
    $httpStatus = 201;
    $message = 'Reseña publicada correctamente.';
} else {
    $reviewId = (int) $existingId;
    $updateStmt = $pdo->prepare(
        'UPDATE reviews
         SET rating = :rating,
             comment = :comment
         WHERE id = :id'
    );
    $updateStmt->bindValue(':rating', $rating, PDO::PARAM_INT);
    $updateStmt->bindValue(':comment', $comment, $comment === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $updateStmt->bindValue(':id', $reviewId, PDO::PARAM_INT);
    $updateStmt->execute();

    $httpStatus = 200;
    $message = 'Reseña actualizada correctamente.';
}

// 4. Reload saved review and recalculated visible summary
$reviewStmt = $pdo->prepare(
    'SELECT id, event_id, user_id, rating, comment, status, created_at, updated_at
     FROM reviews
     WHERE id = :id
     LIMIT 1'
);
$reviewStmt->bindValue(':id', $reviewId, PDO::PARAM_INT);
$reviewStmt->execute();
$saved = $reviewStmt->fetch();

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

json_success([
    'review' => [
        'id' => (int) $saved['id'],
        'event_id' => (int) $saved['event_id'],
        'user_id' => (int) $saved['user_id'],
        'rating' => (int) $saved['rating'],
        'comment' => $saved['comment'] !== null ? (string) $saved['comment'] : null,
        'status' => (string) $saved['status'],
        'created_at' => (string) $saved['created_at'],
        'updated_at' => (string) $saved['updated_at'],
    ],
    'average_rating' => $averageRating,
    'total_reviews' => $totalReviews,
    'message' => $message,
], $httpStatus, true);
