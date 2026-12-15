<?php
declare(strict_types=1);

/**
 * POST /api/favorites/toggle.php
 * Adds or removes an event from the authenticated user's favorites list.
 * Contract: docs/04-api.md §2.6 (Slice B1 — V1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();

$eventIdResult = validate_int($body['event_id'] ?? null, 1, null, true);
if (!$eventIdResult['valid']) {
    json_error('VALIDATION_ERROR', null, 422, ['event_id' => (string) $eventIdResult['error']]);
}

$userId = $authUser['id'];
$eventId = (int) $eventIdResult['value'];
$pdo = get_db_connection();

// Check if already bookmarked by this user
$existsStmt = $pdo->prepare(
    'SELECT 1 FROM favorites WHERE user_id = :user_id AND event_id = :event_id LIMIT 1'
);
$existsStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
$existsStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$existsStmt->execute();
$alreadyFavorite = $existsStmt->fetchColumn() !== false;

if ($alreadyFavorite) {
    $delStmt = $pdo->prepare(
        'DELETE FROM favorites WHERE user_id = :user_id AND event_id = :event_id'
    );
    $delStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $delStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $delStmt->execute();

    json_success([
        'event_id' => $eventId,
        'is_favorite' => false,
        'message' => 'Evento quitado de favoritos.',
    ], 200, true);
}

// To add a new favorite, verify event exists and is publicly visible (published + active organizer)
$eventStmt = $pdo->prepare(
    "SELECT e.id
     FROM events e
     INNER JOIN users u ON u.id = e.organizer_id
     WHERE e.id = :event_id
       AND e.status = 'published'
       AND u.status = 'active'
     LIMIT 1"
);
$eventStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$eventStmt->execute();

if ($eventStmt->fetchColumn() === false) {
    json_error('NOT_FOUND');
}

$insStmt = $pdo->prepare(
    'INSERT IGNORE INTO favorites (user_id, event_id) VALUES (:user_id, :event_id)'
);
$insStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
$insStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
$insStmt->execute();

json_success([
    'event_id' => $eventId,
    'is_favorite' => true,
    'message' => 'Evento guardado en favoritos.',
], 200, true);
