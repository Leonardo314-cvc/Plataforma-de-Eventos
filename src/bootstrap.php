<?php
declare(strict_types=1);

/**
 * Shared application bootstrap loaded by every public page and API endpoint.
 *
 * Responsibilities:
 * - Set America/Lima timezone
 * - Compute BASE_URL and PUBLIC_BASE_URL dynamically (works in any XAMPP subfolder)
 * - Register safe error/exception/shutdown handlers (JSON for /api, no stack traces)
 * - Load configuration, helpers, PDO factory, and auth utilities
 * - Start secure PHP session and ensure a CSRF token exists (including for visitors)
 */

if (defined('APP_BOOTSTRAPPED')) {
    return;
}
define('APP_BOOTSTRAPPED', true);

define('ROOT_PATH', dirname(__DIR__));

require_once ROOT_PATH . '/src/config/app.php';

date_default_timezone_set(APP_TIMEZONE);

// Never display raw PHP errors/stack traces in HTTP responses
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Security headers for every HTML page and API response
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    // Do not reveal the exact PHP version (X-Powered-By: PHP/8.x)
    header_remove('X-Powered-By');
    // Prevent MIME sniffing and clickjacking (embedding our pages in foreign iframes)
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    // Do not leak internal URLs (?id=, ?next=, chat room ids...) to external sites
    header('Referrer-Policy: same-origin');
    // Camera only for the organizer QR scanner; nothing else needs device access
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=()');
}

/**
 * Detect whether the current HTTP request targets an /api/* endpoint.
 */
function is_api_request(): bool
{
    if (defined('APP_CONTEXT') && APP_CONTEXT === 'api') {
        return true;
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (strpos($scriptName, '/api/') !== false) {
        return true;
    }

    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    return strpos($requestUri, '/api/') !== false;
}

/**
 * Compute BASE_URL (project root URL prefix) and PUBLIC_BASE_URL automatically.
 * Supports deployment in any htdocs/<subfolder>, project root, or public/ as DocumentRoot.
 *
 * @return array{0: string, 1: string} [BASE_URL, PUBLIC_BASE_URL]
 */
function detect_base_urls(): array
{
    $rootPath = realpath(ROOT_PATH) ?: ROOT_PATH;
    $docRootRaw = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $docRoot = $docRootRaw !== '' ? (realpath($docRootRaw) ?: $docRootRaw) : '';

    $normRoot = str_replace('\\', '/', rtrim($rootPath, '/\\'));
    $normDocRoot = str_replace('\\', '/', rtrim($docRoot, '/\\'));

    // DocumentRoot points directly to /public
    if ($normDocRoot !== '' && strcasecmp($normDocRoot, $normRoot . '/public') === 0) {
        return ['', ''];
    }

    // Project lives inside DocumentRoot (standard XAMPP htdocs/<folder> or root)
    if ($normDocRoot !== '' && stripos($normRoot, $normDocRoot) === 0) {
        $relative = substr($normRoot, strlen($normDocRoot));
        if ($relative === '' || $relative[0] === '/') {
            $base = rtrim($relative, '/');
            $encodedBase = $base === ''
                ? ''
                : implode('/', array_map('rawurlencode', explode('/', $base)));
            return [$encodedBase, $encodedBase . '/public'];
        }
    }

    // Fallback: inspect SCRIPT_NAME for /public/ or /api/
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    foreach (['/public/', '/api/'] as $marker) {
        $pos = strpos($scriptName, $marker);
        if ($pos !== false) {
            $base = rtrim(substr($scriptName, 0, $pos), '/');
            return [$base, $base . '/public'];
        }
    }

    return ['', '/public'];
}

[$detectedBaseUrl, $detectedPublicBaseUrl] = detect_base_urls();
define('BASE_URL', $detectedBaseUrl);
define('PUBLIC_BASE_URL', $detectedPublicBaseUrl);

// Load core shared modules
require_once ROOT_PATH . '/src/helpers/html.php';
require_once ROOT_PATH . '/src/helpers/response.php';
require_once ROOT_PATH . '/src/helpers/validator.php';
require_once ROOT_PATH . '/src/helpers/gallery.php';
require_once ROOT_PATH . '/src/db/connection.php';
require_once ROOT_PATH . '/src/auth/session.php';
require_once ROOT_PATH . '/src/auth/csrf.php';
require_once ROOT_PATH . '/src/auth/guards.php';

/**
 * Emit a safe 500 response without exposing stack traces or SQL details.
 */
function render_internal_error_response(): void
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Internal error occurred.\n");
        return;
    }

    if (is_api_request()) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode([
            'success' => false,
            'data' => null,
            'error' => [
                'code' => 'INTERNAL_ERROR',
                'message' => 'Ocurrió un error interno. Intenta nuevamente más tarde.',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error interno</title></head>';
    echo '<body><main><h1>Error interno del servidor</h1>';
    echo '<p>Ocurrió un error inesperado. Por favor, intenta nuevamente más tarde.</p></main></body></html>';
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $exception): void {
    error_log(sprintf(
        '[%s] %s in %s:%d',
        get_class($exception),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    ));
    render_internal_error_response();
    exit(1);
});

register_shutdown_function(static function (): void {
    $error = error_get_last();
    if ($error === null) {
        return;
    }
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array($error['type'], $fatalTypes, true)) {
        return;
    }
    error_log(sprintf(
        '[FATAL %d] %s in %s:%d',
        $error['type'],
        $error['message'],
        $error['file'],
        $error['line']
    ));
    render_internal_error_response();
});

// Initialize secure PHP session and visitor/user CSRF token for HTTP requests
if (PHP_SAPI !== 'cli') {
    start_secure_session();
}
