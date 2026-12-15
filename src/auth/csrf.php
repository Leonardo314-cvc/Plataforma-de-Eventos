<?php
declare(strict_types=1);

/**
 * CSRF token generation and timing-safe verification (docs/02-arquitectura.md §3.2, RNF-04).
 */

/**
 * Return the active session CSRF token, generating one if needed.
 */
function get_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Regenerate and return a fresh 64-char hex CSRF token.
 */
function regenerate_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    return $_SESSION['csrf_token'];
}

/**
 * Verify a provided CSRF token against the session token using hash_equals().
 */
function verify_csrf_token(?string $providedToken): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }

    $sessionToken = $_SESSION['csrf_token'] ?? null;
    if (!is_string($sessionToken) || $sessionToken === '' || !is_string($providedToken) || $providedToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $providedToken);
}

/**
 * Enforce a valid X-CSRF-Token header on state-changing POST requests.
 * Responds 403 CSRF_INVALID if missing or invalid.
 */
function require_csrf(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method !== 'POST') {
        json_error('CSRF_INVALID');
    }

    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!is_string($headerToken) || !verify_csrf_token($headerToken)) {
        json_error('CSRF_INVALID');
    }
}
