<?php
declare(strict_types=1);

/**
 * Server-side input validation helpers.
 * Every validator returns an array: ['valid' => bool, 'value' => mixed, 'error' => ?string].
 * User-facing error messages are in Spanish per AGENTS.md and docs/03-diseno.md §9.3.
 */

/**
 * Validate and trim a string within character length bounds (UTF-8).
 *
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_string(mixed $value, int $minLen, int $maxLen, bool $required = true): array
{
    if ($value === null || $value === '') {
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (!is_string($value)) {
        return ['valid' => false, 'value' => null, 'error' => 'El valor debe ser una cadena de texto.'];
    }

    $trimmed = trim($value);
    if ($trimmed === '') {
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    $length = mb_strlen($trimmed, 'UTF-8');
    if ($length < $minLen) {
        return ['valid' => false, 'value' => null, 'error' => "Debe tener al menos {$minLen} caracteres."];
    }
    if ($length > $maxLen) {
        return ['valid' => false, 'value' => null, 'error' => "No puede superar los {$maxLen} caracteres."];
    }

    return ['valid' => true, 'value' => $trimmed, 'error' => null];
}

/**
 * Validate and normalize an email address (trimmed and lowercased).
 *
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_email(mixed $value, int $maxLen = 191): array
{
    if (!is_string($value) || trim($value) === '') {
        return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
    }

    $normalized = mb_strtolower(trim($value), 'UTF-8');
    if (mb_strlen($normalized, 'UTF-8') > $maxLen || filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
        return ['valid' => false, 'value' => null, 'error' => 'Ingresa un correo electrónico válido.'];
    }

    return ['valid' => true, 'value' => $normalized, 'error' => null];
}

/**
 * Validate a password: minimum characters (UTF-8) and maximum length in BYTES (<= 72 for bcrypt).
 * Matches docs/04-api.md §2.1 & §9.
 *
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_password(mixed $value, int $minChars = 8, int $maxBytes = 72): array
{
    if (!is_string($value) || $value === '') {
        return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
    }

    if (mb_strlen($value, 'UTF-8') < $minChars) {
        return ['valid' => false, 'value' => null, 'error' => "La contraseña debe tener al menos {$minChars} caracteres."];
    }

    // Strict byte-length check for bcrypt compatibility
    if (strlen($value) > $maxBytes) {
        return ['valid' => false, 'value' => null, 'error' => "La contraseña no puede superar los {$maxBytes} bytes."];
    }

    return ['valid' => true, 'value' => $value, 'error' => null];
}

/**
 * Validate an integer (strictly rejecting floats and non-numeric strings).
 *
 * @return array{valid: bool, value: ?int, error: ?string}
 */
function validate_int(mixed $value, ?int $min = null, ?int $max = null, bool $required = true): array
{
    if ($value === null || $value === '') {
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (is_bool($value)) {
        return ['valid' => false, 'value' => null, 'error' => 'Debe ser un número entero válido.'];
    }

    $filtered = filter_var($value, FILTER_VALIDATE_INT);
    if ($filtered === false) {
        return ['valid' => false, 'value' => null, 'error' => 'Debe ser un número entero válido.'];
    }

    $intValue = (int) $filtered;
    if ($min !== null && $intValue < $min) {
        return ['valid' => false, 'value' => null, 'error' => "El valor mínimo permitido es {$min}."];
    }
    if ($max !== null && $intValue > $max) {
        return ['valid' => false, 'value' => null, 'error' => "El valor máximo permitido es {$max}."];
    }

    return ['valid' => true, 'value' => $intValue, 'error' => null];
}

/**
 * Validate that a value belongs to a closed whitelist of strings.
 *
 * @param array<int, string> $allowed
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_enum(mixed $value, array $allowed, bool $required = true, ?string $default = null): array
{
    if ($value === null || $value === '') {
        if ($default !== null) {
            return ['valid' => true, 'value' => $default, 'error' => null];
        }
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (!is_string($value) || !in_array($value, $allowed, true)) {
        return ['valid' => false, 'value' => null, 'error' => 'El valor seleccionado no es válido.'];
    }

    return ['valid' => true, 'value' => $value, 'error' => null];
}

/**
 * Validate a calendar date in strict YYYY-MM-DD format.
 *
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_date(mixed $value, bool $required = true): array
{
    if ($value === null || $value === '') {
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (!is_string($value)) {
        return ['valid' => false, 'value' => null, 'error' => 'Formato de fecha inválido (usa AAAA-MM-DD).'];
    }

    $trimmed = trim($value);
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, new DateTimeZone(APP_TIMEZONE));
    $errors = DateTimeImmutable::getLastErrors();

    if ($dt === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $dt->format('Y-m-d') !== $trimmed) {
        return ['valid' => false, 'value' => null, 'error' => 'Ingresa una fecha válida (AAAA-MM-DD).'];
    }

    return ['valid' => true, 'value' => $trimmed, 'error' => null];
}

/**
 * Validate and normalize a datetime string to 'YYYY-MM-DD HH:MM:SS' in America/Lima.
 * Accepts 'YYYY-MM-DD HH:MM:SS', 'YYYY-MM-DD HH:MM', or HTML datetime-local 'YYYY-MM-DDTHH:MM'.
 *
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_datetime(mixed $value, bool $required = true): array
{
    if ($value === null || $value === '') {
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (!is_string($value)) {
        return ['valid' => false, 'value' => null, 'error' => 'Formato de fecha y hora inválido.'];
    }

    $trimmed = trim($value);
    $tz = new DateTimeZone(APP_TIMEZONE);
    $formats = ['!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d\TH:i:s', '!Y-m-d\TH:i'];

    foreach ($formats as $format) {
        $dt = DateTimeImmutable::createFromFormat($format, $trimmed, $tz);
        $errors = DateTimeImmutable::getLastErrors();
        if ($dt !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            // Confirm exact round-trip so dates like 2026-02-31 are rejected
            $expected = str_replace('!', '', $format);
            if ($dt->format($expected) === $trimmed) {
                return ['valid' => true, 'value' => $dt->format('Y-m-d H:i:s'), 'error' => null];
            }
        }
    }

    return ['valid' => false, 'value' => null, 'error' => 'Ingresa una fecha y hora válida (AAAA-MM-DD HH:MM).'];
}

/**
 * Validate a monetary amount in PEN (0.00 to 99999999.99, max 2 decimal places).
 * Returns an exact two-decimal string (e.g. "0.00", "45.50") to avoid float precision issues.
 *
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_money(mixed $value, bool $required = true): array
{
    if ($value === null || $value === '') {
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (is_int($value) || is_float($value)) {
        if ($value < 0 || $value > 99999999.99) {
            return ['valid' => false, 'value' => null, 'error' => 'El monto debe estar entre 0.00 y 99999999.99.'];
        }
        $raw = number_format((float) $value, 2, '.', '');
    } elseif (is_string($value)) {
        $raw = trim($value);
    } else {
        return ['valid' => false, 'value' => null, 'error' => 'Ingresa un monto numérico válido.'];
    }

    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw)) {
        return ['valid' => false, 'value' => null, 'error' => 'Ingresa un monto válido con hasta 2 decimales (ej. 45.00).'];
    }

    $parts = explode('.', $raw);
    $intPart = ltrim($parts[0], '0');
    if ($intPart === '') {
        $intPart = '0';
    }
    $decPart = isset($parts[1]) ? str_pad($parts[1], 2, '0', STR_PAD_RIGHT) : '00';

    return ['valid' => true, 'value' => $intPart . '.' . $decPart, 'error' => null];
}

/**
 * Validate an HTTP/HTTPS URL (required for online/hybrid events' online_url).
 *
 * @return array{valid: bool, value: ?string, error: ?string}
 */
function validate_http_url(mixed $value, int $maxLen = 500, bool $required = true): array
{
    if ($value === null || $value === '') {
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (!is_string($value)) {
        return ['valid' => false, 'value' => null, 'error' => 'El enlace virtual debe ser una URL válida (http:// o https://).'];
    }

    $trimmed = trim($value);
    if ($trimmed === '') {
        if ($required) {
            return ['valid' => false, 'value' => null, 'error' => 'Este campo es obligatorio.'];
        }
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (mb_strlen($trimmed, 'UTF-8') > $maxLen) {
        return ['valid' => false, 'value' => null, 'error' => "La URL no puede superar los {$maxLen} caracteres."];
    }

    if (!preg_match('#^https?://#i', $trimmed) || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
        return ['valid' => false, 'value' => null, 'error' => 'El enlace virtual debe ser una URL válida (http:// o https://).'];
    }

    return ['valid' => true, 'value' => $trimmed, 'error' => null];
}

/**
 * Parse a query/body boolean flag ('1', '0', 'true', 'false', true, false).
 */
function validate_bool_flag(mixed $value, bool $default = false): bool
{
    if ($value === null || $value === '') {
        return $default;
    }
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value)) {
        return $value === 1;
    }
    if (is_string($value)) {
        $lower = strtolower(trim($value));
        if (in_array($lower, ['1', 'true', 'yes'], true)) {
            return true;
        }
        if (in_array($lower, ['0', 'false', 'no'], true)) {
            return false;
        }
    }

    return $default;
}
