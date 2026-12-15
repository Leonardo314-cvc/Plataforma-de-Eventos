<?php
declare(strict_types=1);

/**
 * Preset image gallery helpers (no file uploads — docs/02-arquitectura.md §4).
 * Validates plain filenames against public/assets/img/events/ or public/assets/img/avatars/.
 */

/**
 * Resolve absolute directory and relative public URL prefix for a gallery type.
 *
 * @return array{dir: string, relative_url: string}|null
 */
function get_gallery_config(string $type): ?array
{
    return match ($type) {
        'events' => [
            'dir' => ROOT_PATH . '/public/' . GALLERY_EVENTS_RELATIVE_DIR,
            'relative_url' => GALLERY_EVENTS_RELATIVE_DIR,
        ],
        'avatars' => [
            'dir' => ROOT_PATH . '/public/' . GALLERY_AVATARS_RELATIVE_DIR,
            'relative_url' => GALLERY_AVATARS_RELATIVE_DIR,
        ],
        default => null,
    };
}

/**
 * Scan a preset gallery directory and return selectable image items sorted alphabetically.
 * Excludes hidden files and default.jpg (for events).
 *
 * @return array<int, array{filename: string, url: string}>
 */
function list_gallery_images(string $type): array
{
    $config = get_gallery_config($type);
    if ($config === null || !is_dir($config['dir'])) {
        return [];
    }

    $entries = scandir($config['dir']);
    if ($entries === false) {
        return [];
    }

    $items = [];
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
            continue;
        }

        if ($type === 'events' && strtolower($entry) === strtolower(GALLERY_EVENTS_DEFAULT_IMAGE)) {
            continue;
        }

        $fullPath = $config['dir'] . DIRECTORY_SEPARATOR . $entry;
        if (!is_file($fullPath)) {
            continue;
        }

        $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
        if (!in_array($ext, GALLERY_ALLOWED_EXTENSIONS, true)) {
            continue;
        }

        $items[] = [
            'filename' => $entry,
            'url' => $config['relative_url'] . '/' . $entry,
        ];
    }

    usort($items, static fn(array $a, array $b): int => strcmp($a['filename'], $b['filename']));

    return $items;
}

/**
 * Strictly validate a gallery filename (basename only, allowed extension, real file inside folder).
 * Empty or null input returns valid=true with value=null (meaning use default image/initials).
 *
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_gallery_filename(?string $filename, string $type, bool $allowDefault = false): array
{
    if ($filename === null || trim($filename) === '') {
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    $config = get_gallery_config($type);
    if ($config === null) {
        return ['valid' => false, 'value' => null, 'error' => 'La imagen seleccionada no es válida o no pertenece a la galería.'];
    }

    $clean = trim($filename);

    // Reject paths, traversal, URLs, control characters, or oversized filenames
    if (
        strlen($clean) > 120
        || str_contains($clean, '/')
        || str_contains($clean, '\\')
        || str_contains($clean, '..')
        || preg_match('/[\x00-\x1F\x7F]/', $clean) === 1
        || preg_match('#^https?://#i', $clean) === 1
        || basename($clean) !== $clean
        || str_starts_with($clean, '.')
    ) {
        return ['valid' => false, 'value' => null, 'error' => 'La imagen seleccionada no es válida o no pertenece a la galería.'];
    }

    if ($type === 'events' && !$allowDefault && strtolower($clean) === strtolower(GALLERY_EVENTS_DEFAULT_IMAGE)) {
        return ['valid' => false, 'value' => null, 'error' => 'La imagen seleccionada no es válida o no pertenece a la galería.'];
    }

    $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
    if (!in_array($ext, GALLERY_ALLOWED_EXTENSIONS, true)) {
        return ['valid' => false, 'value' => null, 'error' => 'La imagen seleccionada no es válida o no pertenece a la galería.'];
    }

    $realGalleryDir = realpath($config['dir']);
    if ($realGalleryDir === false) {
        return ['valid' => false, 'value' => null, 'error' => 'La imagen seleccionada no es válida o no pertenece a la galería.'];
    }

    $realFile = realpath($realGalleryDir . DIRECTORY_SEPARATOR . $clean);
    if (
        $realFile === false
        || !is_file($realFile)
        || !str_starts_with($realFile, $realGalleryDir . DIRECTORY_SEPARATOR)
    ) {
        return ['valid' => false, 'value' => null, 'error' => 'La imagen seleccionada no es válida o no pertenece a la galería.'];
    }

    return ['valid' => true, 'value' => $clean, 'error' => null];
}
