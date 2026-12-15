<?php
declare(strict_types=1);

/**
 * POST /api/events/create.php
 * Creates a new event owned by the authenticated session user.
 * Contract: docs/04-api.md §2.4 (Slice A3 — V1 scope, no V3 chat room side effects).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();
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

// Optional paired coordinates (latitude/longitude)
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
    $nowDt = new DateTimeImmutable('now', $tz);
    $startDt = new DateTimeImmutable((string) $startResult['value'], $tz);
    $endDt = new DateTimeImmutable((string) $endResult['value'], $tz);

    if ($startDt <= $nowDt) {
        $errors['start_datetime'] = 'La fecha de inicio debe ser posterior a la fecha y hora actual.';
    }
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

$statusResult = validate_enum($body['status'] ?? null, ['draft', 'published'], false, 'published');
if (!$statusResult['valid']) {
    $errors['status'] = 'El estado inicial debe ser borrador (draft) o publicado (published).';
}

// Validate cover_image against preset gallery
$coverImage = null;
$coverInvalid = false;
if (array_key_exists('cover_image', $body) && $body['cover_image'] !== null && $body['cover_image'] !== '') {
    if (!is_string($body['cover_image'])) {
        $coverInvalid = true;
    } else {
        $coverResult = validate_gallery_filename($body['cover_image'], 'events', false);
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

$pdo = get_db_connection();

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

$organizerId = $authUser['id'];
$categoryId = (int) $categoryResult['value'];
$title = (string) $titleResult['value'];
$description = (string) $descriptionResult['value'];
$startDatetime = (string) $startResult['value'];
$endDatetime = (string) $endResult['value'];
$capacity = (int) $capacityResult['value'];
$price = (string) $priceResult['value'];
$status = (string) $statusResult['value'];

$insertStmt = $pdo->prepare(
    'INSERT INTO events (
        organizer_id, category_id, title, description, modality,
        location_address, city, latitude, longitude, online_url,
        start_datetime, end_datetime, capacity, price, currency,
        cover_image, status
     ) VALUES (
        :organizer_id, :category_id, :title, :description, :modality,
        :location_address, :city, :latitude, :longitude, :online_url,
        :start_datetime, :end_datetime, :capacity, :price, :currency,
        :cover_image, :status
     )'
);
$insertStmt->bindValue(':organizer_id', $organizerId, PDO::PARAM_INT);
$insertStmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
$insertStmt->bindValue(':title', $title, PDO::PARAM_STR);
$insertStmt->bindValue(':description', $description, PDO::PARAM_STR);
$insertStmt->bindValue(':modality', (string) $modality, PDO::PARAM_STR);
$insertStmt->bindValue(':location_address', $locationAddress, $locationAddress === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$insertStmt->bindValue(':city', $city, $city === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$insertStmt->bindValue(':latitude', $latitude, $latitude === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$insertStmt->bindValue(':longitude', $longitude, $longitude === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$insertStmt->bindValue(':online_url', $onlineUrl, $onlineUrl === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$insertStmt->bindValue(':start_datetime', $startDatetime, PDO::PARAM_STR);
$insertStmt->bindValue(':end_datetime', $endDatetime, PDO::PARAM_STR);
$insertStmt->bindValue(':capacity', $capacity, PDO::PARAM_INT);
$insertStmt->bindValue(':price', $price, PDO::PARAM_STR);
$insertStmt->bindValue(':currency', APP_CURRENCY, PDO::PARAM_STR);
$insertStmt->bindValue(':cover_image', $coverImage, $coverImage === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$insertStmt->bindValue(':status', $status, PDO::PARAM_STR);
$insertStmt->execute();

$eventId = (int) $pdo->lastInsertId();
$coverUrl = GALLERY_EVENTS_RELATIVE_DIR . '/' . ($coverImage ?? GALLERY_EVENTS_DEFAULT_IMAGE);

json_success([
    'event' => [
        'id' => $eventId,
        'organizer_id' => $organizerId,
        'category_id' => $categoryId,
        'title' => $title,
        'modality' => (string) $modality,
        'city' => $city,
        'location_address' => $locationAddress,
        'online_url' => $onlineUrl,
        'start_datetime' => $startDatetime,
        'end_datetime' => $endDatetime,
        'capacity' => $capacity,
        'price' => $price,
        'currency' => APP_CURRENCY,
        'cover_image' => $coverImage,
        'cover_url' => $coverUrl,
        'status' => $status,
    ],
    'message' => 'Evento creado correctamente.',
], 201, true);
