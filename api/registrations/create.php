<?php
declare(strict_types=1);

/**
 * POST /api/registrations/create.php
 * Registers the authenticated user to a free or simulated-paid event using atomic
 * capacity control (SELECT ... FOR UPDATE).
 * Contract: docs/04-api.md §2.5 (Slice B1 — V1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_once ROOT_PATH . '/src/services/registration_service.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();
$errors = [];

$eventIdResult = validate_int($body['event_id'] ?? null, 1, null, true);
if (!$eventIdResult['valid']) {
    $errors['event_id'] = (string) $eventIdResult['error'];
}

$methodResult = validate_enum(
    $body['simulated_method'] ?? null,
    ['simulated_card', 'simulated_wallet', 'simulated_transfer'],
    false
);
if (!$methodResult['valid']) {
    $errors['simulated_method'] = 'Selecciona un método de pago simulado válido.';
}

$resultEnum = validate_enum(
    $body['simulated_result'] ?? null,
    ['success', 'failure'],
    false,
    'success'
);
if (!$resultEnum['valid']) {
    $errors['simulated_result'] = 'El resultado simulado debe ser "success" o "failure".';
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$pdo = get_db_connection();

$outcome = registration_create(
    $pdo,
    $authUser['id'],
    (int) $eventIdResult['value'],
    $methodResult['value'],
    (string) $resultEnum['value']
);

if (!$outcome['ok']) {
    json_error(
        $outcome['code'],
        $outcome['message'],
        $outcome['http_status'],
        $outcome['details']
    );
}

json_success($outcome['data'], $outcome['http_status'], true);
