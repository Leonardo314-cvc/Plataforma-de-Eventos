<?php
declare(strict_types=1);

/**
 * GET /api/events/gallery.php
 * Lists selectable preset images from public/assets/img/events/ or public/assets/img/avatars/.
 * Contract: docs/04-api.md §2.4 (Fase 0 frozen endpoint).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');
require_auth();

$typeResult = validate_enum($_GET['type'] ?? null, ['events', 'avatars'], false, 'events');
if (!$typeResult['valid']) {
    json_error(
        'VALIDATION_ERROR',
        null,
        422,
        ['type' => 'El tipo de galería debe ser "events" o "avatars".']
    );
}

$type = (string) $typeResult['value'];
$items = list_gallery_images($type);

$defaultImage = $type === 'events' ? GALLERY_EVENTS_DEFAULT_IMAGE : null;
$defaultUrl = $type === 'events'
    ? (GALLERY_EVENTS_RELATIVE_DIR . '/' . GALLERY_EVENTS_DEFAULT_IMAGE)
    : null;

json_success([
    'type' => $type,
    'default_image' => $defaultImage,
    'default_url' => $defaultUrl,
    'items' => $items,
], 200, true);
