<?php
declare(strict_types=1);

/**
 * Standardized JSON API response helpers and official error code catalog.
 * Matches docs/04-api.md §1.1–1.4 and §1.6.
 */

const API_ERROR_CATALOG = [
    'INVALID_JSON' => [400, 'El cuerpo de la petición no tiene un formato JSON válido.'],
    'UNAUTHENTICATED' => [401, 'Tu sesión expiró. Por favor, inicia sesión nuevamente.'],
    'INVALID_CREDENTIALS' => [401, 'Correo o contraseña incorrectos.'],
    'SIMULATED_PAYMENT_FAILED' => [402, 'El pago simulado fue rechazado. No se reservó ningún cupo ni se realizó cobro.'],
    'ACCOUNT_SUSPENDED' => [403, 'Tu cuenta se encuentra suspendida. Contacta al administrador.'],
    'CSRF_INVALID' => [403, 'La validación de seguridad (CSRF) falló. Recarga la página e intenta nuevamente.'],
    'FORBIDDEN' => [403, 'No tienes permisos para realizar esta acción.'],
    'FORBIDDEN_NOT_OWNER' => [403, 'No eres el organizador propietario de este evento.'],
    'ORGANIZER_CANNOT_REGISTER' => [403, 'No puedes inscribirte en tu propio evento.'],
    'REVIEW_NOT_ELIGIBLE' => [403, 'Solo puedes calificar eventos finalizados a los que estuviste inscrito.'],
    'INVALID_INVITE_CODE' => [403, 'Código de invitación inválido o sala no disponible.'],
    'ROOM_ACCESS_DENIED' => [403, 'No tienes acceso a esta sala de chat.'],
    'QR_EVENT_MISMATCH' => [403, 'Esta entrada QR pertenece a otro evento.'],
    'NOT_FOUND' => [404, 'El recurso solicitado no existe o no está disponible.'],
    'QR_INVALID' => [404, 'El código QR o código de respaldo no es válido.'],
    'METHOD_NOT_ALLOWED' => [405, 'Método HTTP no permitido para este endpoint.'],
    'EMAIL_ALREADY_EXISTS' => [409, 'Este correo ya está registrado.'],
    'ALREADY_REGISTERED' => [409, 'Ya tienes una inscripción activa en este evento.'],
    'CAPACITY_EXCEEDED' => [409, 'No quedan cupos disponibles para este evento.'],
    'REGISTRATION_CLOSED' => [409, 'Las inscripciones para este evento no están disponibles.'],
    'CANCELLATION_WINDOW_CLOSED' => [409, 'No es posible cancelar una inscripción después del inicio del evento.'],
    'EVENT_HAS_REGISTRATIONS' => [409, 'No puedes eliminar ni pasar a borrador un evento que ya tiene inscritos.'],
    'EVENT_SUSPENDED' => [409, 'Este evento está suspendido por moderación y no puede editarse.'],
    'EVENT_CANCELLED' => [409, 'Este evento fue cancelado y no admite modificaciones.'],
    'QR_ALREADY_USED' => [409, 'Esta entrada ya fue validada anteriormente.'],
    'QR_REGISTRATION_CANCELLED' => [409, 'Esta entrada fue cancelada y ya no es válida.'],
    'CANNOT_SUSPEND_SELF' => [409, 'No puedes suspender tu propia cuenta de administrador.'],
    'VALIDATION_ERROR' => [422, 'Los datos enviados contienen errores de validación.'],
    'INVALID_CURRENT_PASSWORD' => [422, 'La contraseña actual no es correcta.'],
    'CAPACITY_BELOW_REGISTERED' => [422, 'El aforo no puede ser menor a los inscritos confirmados actuales.'],
    'INVALID_GALLERY_IMAGE' => [422, 'La imagen seleccionada no es válida o no pertenece a la galería.'],
    'INTERNAL_ERROR' => [500, 'Ocurrió un error interno. Intenta nuevamente más tarde.'],
];

/**
 * Emit standard JSON security/caching headers.
 */
function send_api_headers(bool $noStore = false): void
{
    if (headers_sent()) {
        return;
    }

    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');

    // Responses for a logged-in user may carry personal data (e.g. is_favorite),
    // so they must never stay in the browser cache of a shared computer.
    $hasUserSession = session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id']);

    if ($noStore || $hasUserSession) {
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
}

/**
 * Send a standardized success JSON envelope and terminate execution.
 */
function json_success(mixed $data = null, int $httpStatus = 200, bool $noStore = false): never
{
    http_response_code($httpStatus);
    send_api_headers($noStore);

    echo json_encode([
        'success' => true,
        'data' => $data,
        'error' => null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Send a standardized error JSON envelope using the official error catalog and terminate execution.
 *
 * @param array<string, string>|null $details Optional field-level validation errors (used with VALIDATION_ERROR)
 */
function json_error(
    string $code,
    ?string $message = null,
    ?int $httpStatus = null,
    ?array $details = null,
    bool $noStore = true
): never {
    $catalogEntry = API_ERROR_CATALOG[$code] ?? [500, 'Ocurrió un error interno. Intenta nuevamente más tarde.'];
    $status = $httpStatus ?? $catalogEntry[0];
    $finalMessage = $message ?? $catalogEntry[1];

    $errorPayload = [
        'code' => $code,
        'message' => $finalMessage,
    ];

    if ($details !== null && $details !== []) {
        $errorPayload['details'] = $details;
    }

    http_response_code($status);
    send_api_headers($noStore);

    echo json_encode([
        'success' => false,
        'data' => null,
        'error' => $errorPayload,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Ensure the incoming HTTP request uses one of the allowed methods; otherwise respond 405.
 *
 * @param string|array<int, string> $allowedMethods
 */
function require_http_method(string|array $allowedMethods): void
{
    $allowed = array_map('strtoupper', is_array($allowedMethods) ? $allowedMethods : [$allowedMethods]);
    $current = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if (!in_array($current, $allowed, true)) {
        if (!headers_sent()) {
            header('Allow: ' . implode(', ', $allowed));
        }
        json_error('METHOD_NOT_ALLOWED');
    }
}

/**
 * Parse the JSON request body into an associative array.
 * Responds 400 INVALID_JSON if the body is malformed or not a JSON object.
 *
 * @return array<string, mixed>
 */
function read_json_body(bool $allowEmpty = false): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        if ($allowEmpty) {
            return [];
        }
        json_error('INVALID_JSON');
    }

    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        json_error('INVALID_JSON');
    }

    // Reject JSON arrays (lists) when an object payload is expected
    if ($decoded !== [] && array_is_list($decoded)) {
        json_error('INVALID_JSON');
    }

    return $decoded;
}

/**
 * Build the standard pagination metadata object (docs/04-api.md §1.6).
 *
 * @return array{page: int, per_page: int, total: int, total_pages: int, has_prev: bool, has_next: bool}
 */
function build_pagination(int $page, int $perPage, int $total): array
{
    $safePage = max(1, $page);
    $safePerPage = max(1, $perPage);
    $safeTotal = max(0, $total);
    $totalPages = $safeTotal === 0 ? 0 : (int) ceil($safeTotal / $safePerPage);

    return [
        'page' => $safePage,
        'per_page' => $safePerPage,
        'total' => $safeTotal,
        'total_pages' => $totalPages,
        'has_prev' => $safePage > 1 && $totalPages > 0,
        'has_next' => $safePage < $totalPages,
    ];
}
