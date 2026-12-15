<?php
declare(strict_types=1);

/**
 * POST /api/events/update.php
 * Updates an event owned by the authenticated user (also handles draft -> published).
 * Blocks suspended (409 EVENT_SUSPENDED) and cancelled (409 EVENT_CANCELLED) events.
 * Contract: docs/04-api.md §2.4 (Slice A3 — V1 scope, no V3 side effects).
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
$eventId = (int) $eventIdResult['value'];

$pdo = get_db_connection();
$existingEvent = require_event_owner($pdo, $eventId, $authUser['id']);

if ((string) $existingEvent['status'] === 'suspended') {
    json_error('EVENT_SUSPENDED');
}
if ((string) $existingEvent['status'] === 'cancelled') {
    json_error('EVENT_CANCELLED');
}

$errors = [];

$titleResult = validate_string($body['title'] ?? null, 3, 160, true);
if (!$titleResult['valid']) {
    $errors['title'] = (string) $titleResult['error'];
}

$descriptionResult = validate_string($body['description'] ?? null, 10, 10000, true);
if (!$descriptionResult['valid']) {
    $errors['description'] = (string) $descriptionResult['error'];
}

$categoryResult = validate_int($body['category_id'] ?? null, 1, null, true);
if (!$categoryResult['valid']) {
    $errors['category_id'] = (string) $categoryResult['error'];
}

$modalityResult = validate_enum($body['modality'] ?? null, ['in_person', 'online', 'hybrid'], true);
if (!$modalityResult['valid']) {
    $errors['modality'] = (string) $modalityResult['error'];
}

$modality = $modalityResult['valid'] ? (string) $modalityResult['value'] : null;
$needsLocation = in_array($modality, ['in_person', 'hybrid'], true);
$needsOnlineUrl = in_array($modality, ['online', 'hybrid'], true);

$locationResult = validate_string($body['location_address'] ?? null, 1, 255, $needsLocation);
if (!$locationResult['valid']) {
    $errors['location_address'] = (string) $locationResult['error'];
}

$cityResult = validate_string($body['city'] ?? null, 1, 100, $needsLocation);
if (!$cityResult['valid']) {
    $errors['city'] = (string) $cityResult['error'];
}

$onlineUrlResult = validate_http_url($body['online_url'] ?? null, 500, $needsOnlineUrl);
if (!$onlineUrlResult['valid']) {
    $errors['online_url'] = (string) $onlineUrlResult['error'];
}

// Optional paired coordinates
$latRaw = $body['latitude'] ?? null;
$lngRaw = $body['longitude'] ?? null;
$hasLat = $latRaw !== null && $latRaw !== '';
$hasLng = $lngRaw !== null && $lngRaw !== '';
$latitude = null;
$longitude = null;

if ($hasLat !== $hasLng) {
    if (!$hasLat) {
        $errors['latitude'] = 'Debes indicar la latitud junto con la longitud.';
    } else {
        $errors['longitude'] = 'Debes indicar la longitud junto con la latitud.';
    }
} elseif ($hasLat && $hasLng) {
    if (!is_numeric($latRaw) || (float) $latRaw < -90.0 || (float) $latRaw > 90.0) {
        $errors['latitude'] = 'La latitud debe estar entre -90 y 90.';
    } else {
        $latitude = number_format((float) $latRaw, 7, '.', '');
    }

    if (!is_numeric($lngRaw) || (float) $lngRaw < -180.0 || (float) $lngRaw > 180.0) {
        $errors['longitude'] = 'La longitud debe estar entre -180 y 180.';
    } else {
        $longitude = number_format((float) $lngRaw, 7, '.', '');
    }
}

$startResult = validate_datetime($body['start_datetime'] ?? null, true);
if (!$startResult['valid']) {
    $errors['start_datetime'] = (string) $startResult['error'];
}

$endResult = validate_datetime($body['end_datetime'] ?? null, true);
if (!$endResult['valid']) {
    $errors['end_datetime'] = (string) $endResult['error'];
}

if ($startResult['valid'] && $endResult['valid']) {
    $tz = new DateTimeZone(APP_TIMEZONE);
    $startDt = new DateTimeImmutable((string) $startResult['value'], $tz);
    $endDt = new DateTimeImmutable((string) $endResult['value'], $tz);
    if ($endDt <= $startDt) {
        $errors['end_datetime'] = 'La fecha de fin debe ser posterior a la fecha de inicio.';
    }
}

$capacityResult = validate_int($body['capacity'] ?? null, 1, null, true);
if (!$capacityResult['valid']) {
    $errors['capacity'] = 'El aforo debe ser un número entero mayor o igual a 1.';
}

$priceResult = validate_money($body['price'] ?? null, true);
if (!$priceResult['valid']) {
    $errors['price'] = (string) $priceResult['error'];
}

$statusResult = validate_enum($body['status'] ?? null, ['draft', 'published'], true);
if (!$statusResult['valid']) {
    $errors['status'] = 'El estado permitido es borrador (draft) o publicado (published).';
}

// Validate cover_image (preserve existing if key omitted; allow null/empty to reset to default)
$coverImage = $existingEvent['cover_image'] !== null ? (string) $existingEvent['cover_image'] : null;
$coverInvalid = false;

if (array_key_exists('cover_image', $body)) {
    $rawCover = $body['cover_image'];
    if ($rawCover === null || (is_string($rawCover) && trim($rawCover) === '')) {
        $coverImage = null;
    } elseif (!is_string($rawCover)) {
        $coverInvalid = true;
    } else {
        $coverResult = validate_gallery_filename($rawCover, 'events', false);
        if (!$coverResult['valid']) {
            $coverInvalid = true;
        } else {
            $coverImage = $coverResult['value'];
        }
    }
}

if ($coverInvalid) {
    if ($errors === []) {
        json_error(
            'INVALID_GALLERY_IMAGE',
            null,
            422,
            ['cover_image' => 'La imagen seleccionada no es válida o no pertenece a la galería.']
        );
    }
    $errors['cover_image'] = 'La imagen seleccionada no es válida o no pertenece a la galería.';
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

// Verify active category exists
$catStmt = $pdo->prepare('SELECT id FROM categories WHERE id = :id AND is_active = 1 LIMIT 1');
$catStmt->bindValue(':id', (int) $categoryResult['value'], PDO::PARAM_INT);
$catStmt->execute();
if ($catStmt->fetchColumn() === false) {
    json_error('VALIDATION_ERROR', null, 422, ['category_id' => 'La categoría seleccionada no existe o está inactiva.']);
}

$locationAddress = $modality === 'online' ? null : $locationResult['value'];
$city = $modality === 'online' ? null : $cityResult['value'];
$onlineUrl = $modality === 'in_person' ? null : $onlineUrlResult['value'];
$categoryId = (int) $categoryResult['value'];
$title = (string) $titleResult['value'];
$description = (string) $descriptionResult['value'];
$startDatetime = (string) $startResult['value'];
$endDatetime = (string) $endResult['value'];
$capacity = (int) $capacityResult['value'];
$price = (string) $priceResult['value'];
$newStatus = (string) $statusResult['value'];

$pdo->beginTransaction();
try {
    $lockStmt = $pdo->prepare('SELECT id, status FROM events WHERE id = :id FOR UPDATE');
    $lockStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
    $lockStmt->execute();
    $lockedEvent = $lockStmt->fetch();

    if (!is_array($lockedEvent)) {
        $pdo->rollBack();
        json_error('NOT_FOUND');
    }

    $currentStatus = (string) $lockedEvent['status'];
    if ($currentStatus === 'suspended') {
        $pdo->rollBack();
        json_error('EVENT_SUSPENDED');
    }
    if ($currentStatus === 'cancelled') {
        $pdo->rollBack();
        json_error('EVENT_CANCELLED');
    }

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM registrations
         WHERE event_id = :event_id AND status IN ('confirmed', 'checked_in')"
    );
    $countStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $countStmt->execute();
    $activeRegistrations = (int) $countStmt->fetchColumn();

    if ($capacity < $activeRegistrations) {
        $pdo->rollBack();
        json_error('CAPACITY_BELOW_REGISTERED');
    }

    // docs/04-api.md §1.4 & §2.4: published -> draft with >= 1 active registration returns 409 EVENT_HAS_REGISTRATIONS
    if ($currentStatus === 'published' && $newStatus === 'draft' && $activeRegistrations > 0) {
        $pdo->rollBack();
        json_error('EVENT_HAS_REGISTRATIONS');
    }

    $updateStmt = $pdo->prepare(
        'UPDATE events
         SET category_id = :category_id,
             title = :title,
             description = :description,
             modality = :modality,
             location_address = :location_address,
             city = :city,
             latitude = :latitude,
             longitude = :longitude,
             online_url = :online_url,
             start_datetime = :start_datetime,
             end_datetime = :end_datetime,
             capacity = :capacity,
             price = :price,
             currency = :currency,
             cover_image = :cover_image,
             status = :status
         WHERE id = :id'
    );
    $updateStmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
    $updateStmt->bindValue(':title', $title, PDO::PARAM_STR);
    $updateStmt->bindValue(':description', $description, PDO::PARAM_STR);
    $updateStmt->bindValue(':modality', (string) $modality, PDO::PARAM_STR);
    $updateStmt->bindValue(':location_address', $locationAddress, $locationAddress === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $updateStmt->bindValue(':city', $city, $city === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $updateStmt->bindValue(':latitude', $latitude, $latitude === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $updateStmt->bindValue(':longitude', $longitude, $longitude === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $updateStmt->bindValue(':online_url', $onlineUrl, $onlineUrl === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $updateStmt->bindValue(':start_datetime', $startDatetime, PDO::PARAM_STR);
    $updateStmt->bindValue(':end_datetime', $endDatetime, PDO::PARAM_STR);
    $updateStmt->bindValue(':capacity', $capacity, PDO::PARAM_INT);
    $updateStmt->bindValue(':price', $price, PDO::PARAM_STR);
    $updateStmt->bindValue(':currency', APP_CURRENCY, PDO::PARAM_STR);
    $updateStmt->bindValue(':cover_image', $coverImage, $coverImage === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $updateStmt->bindValue(':status', $newStatus, PDO::PARAM_STR);
    $updateStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
    $updateStmt->execute();

    $tsStmt = $pdo->prepare('SELECT updated_at FROM events WHERE id = :id LIMIT 1');
    $tsStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
    $tsStmt->execute();
    $updatedAt = (string) $tsStmt->fetchColumn();

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

json_success([
    'event' => [
        'id' => $eventId,
        'title' => $title,
        'status' => $newStatus,
        'capacity' => $capacity,
        'price' => $price,
        'currency' => APP_CURRENCY,
        'updated_at' => $updatedAt,
    ],
    'message' => 'Evento actualizado correctamente.',
], 200, true);
