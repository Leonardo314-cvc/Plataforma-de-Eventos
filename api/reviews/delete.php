<?php
declare(strict_types=1);

/**
 * POST /api/reviews/delete.php
 * Deletes the authenticated user's own review and returns updated visible rating summary.
 * Contract: docs/04-api.md §2.8 (Slice V2-C1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();

$reviewIdResult = validate_int($body['review_id'] ?? null, 1, null, true);
if (!$reviewIdResult['valid']) {
    json_error('VALIDATION_ERROR', null, 422, ['review_id' => (string) $reviewIdResult['error']]);
}

$reviewId = (int) $reviewIdResult['value'];
$pdo = get_db_connection();

$stmt = $pdo->prepare('SELECT id, event_id, user_id FROM reviews WHERE id = :id LIMIT 1');
$stmt->bindValue(':id', $reviewId, PDO::PARAM_INT);
$stmt->execute();
$review = $stmt->fetch();

if (!is_array($review)) {
    json_error('NOT_FOUND');
}

if ((int) $review['user_id'] !== $authUser['id']) {
    json_error('FORBIDDEN_NOT_OWNER');
}

$eventId = (int) $review['event_id'];

$delStmt = $pdo->prepare('DELETE FROM reviews WHERE id = :id');
$delStmt->bindValue(':id', $reviewId, PDO::PARAM_INT);
$delStmt->execute();

// Recalculate visible summary for the event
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
    'deleted_id' => $reviewId,
    'event_id' => $eventId,
    'average_rating' => $averageRating,
    'total_reviews' => $totalReviews,
    'message' => 'Reseña eliminada correctamente.',
], 200, true);
