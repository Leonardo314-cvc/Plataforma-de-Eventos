<?php
declare(strict_types=1);

/**
 * HTML escaping and URL builder helpers for server-rendered PHP views.
 */

/**
 * Escape a string for safe output in HTML text nodes and attributes (XSS prevention).
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build an application URL relative to BASE_URL (project root).
 * Example: app_url('api/events/gallery.php') -> '/project/api/events/gallery.php'
 */
function app_url(string $path = ''): string
{
    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return BASE_URL !== '' ? BASE_URL : '/';
    }

    return BASE_URL . '/' . $cleanPath;
}

/**
 * Build a URL to a public page relative to PUBLIC_BASE_URL.
 * Example: public_url('index.php') -> '/project/public/index.php'
 */
function public_url(string $path = ''): string
{
    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return PUBLIC_BASE_URL !== '' ? PUBLIC_BASE_URL . '/' : '/';
    }

    return PUBLIC_BASE_URL . '/' . $cleanPath;
}

/**
 * Build a URL to a static asset under public/assets/.
 * Example: asset_url('css/variables.css') -> '/project/public/assets/css/variables.css'
 */
function asset_url(string $path): string
{
    return public_url('assets/' . ltrim($path, '/'));
}

/**
 * Derive up to 2 uppercase initials from a user's full name for the default avatar.
 */
function user_initials(string $fullName): string
{
    $trimmed = trim($fullName);
    if ($trimmed === '') {
        return 'U';
    }

    $parts = preg_split('/\s+/u', $trimmed) ?: [];
    if (count($parts) === 1) {
        return mb_strtoupper(mb_substr($parts[0], 0, 2, 'UTF-8'), 'UTF-8');
    }

    $first = mb_substr($parts[0], 0, 1, 'UTF-8');
    $last = mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8');

    return mb_strtoupper($first . $last, 'UTF-8');
}

/**
 * Validate a "?next=" redirect target to prevent open redirects.
 * Accepts ONLY internal relative public page paths (e.g. "event.php?id=5" or "<PUBLIC_BASE_URL>/event.php?id=5").
 * Rejects absolute URLs, schemes (http:, javascript:, etc.), protocol-relative "//", backslashes "\",
 * control characters, and directory traversal "..".
 */
function sanitize_next_url(?string $next): ?string
{
    if ($next === null) {
        return null;
    }

    $trimmed = trim($next);
    if ($trimmed === '') {
        return null;
    }

    // Reject control characters, backslashes, protocol-relative URLs, or traversal
    if (
        preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1
        || str_contains($trimmed, '\\')
        || str_contains($trimmed, '//')
        || str_contains($trimmed, '..')
    ) {
        return null;
    }

    // Reject any URI scheme before query/fragment (e.g. http:, https:, javascript:, data:)
    $pathPart = preg_split('/[?#]/', $trimmed, 2)[0] ?? '';
    if (str_contains($pathPart, ':')) {
        return null;
    }

    // Case 1: relative public PHP page filename (e.g. "event.php", "event.php?id=12")
    if (preg_match('/^[A-Za-z0-9_-]+\.php(\?[A-Za-z0-9_=&%+\-.\/]*)?(#[A-Za-z0-9_-]*)?$/', $trimmed) === 1) {
        return public_url($trimmed);
    }

    // Case 2: internal absolute path strictly inside PUBLIC_BASE_URL
    $publicPrefix = (PUBLIC_BASE_URL !== '' ? PUBLIC_BASE_URL : '') . '/';
    if (str_starts_with($trimmed, $publicPrefix)) {
        $remainder = substr($trimmed, strlen($publicPrefix));
        if (preg_match('/^[A-Za-z0-9_-]+\.php(\?[A-Za-z0-9_=&%+\-.\/]*)?(#[A-Za-z0-9_-]*)?$/', $remainder) === 1) {
            return $trimmed;
        }
    }

    return null;
}
