<?php
declare(strict_types=1);

/**
 * POST /api/registrations/cancel.php
 * Cancels the authenticated user's own confirmed registration before event start_datetime,
 * releasing 1 spot and issuing a 100% simulated refund if paid.
 * Contract: docs/04-api.md §2.5 (Slice B1 — V1).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_once ROOT_PATH . '/src/services/registration_service.php';

require_http_method('POST');
$authUser = require_auth();
require_csrf();

$body = read_json_body();

$regIdResult = validate_int($body['registration_id'] ?? null, 1, null, true);
if (!$regIdResult['valid']) {
    json_error('VALIDATION_ERROR', null, 422, ['registration_id' => (string) $regIdResult['error']]);
}

$pdo = get_db_connection();

$outcome = registration_cancel($pdo, $authUser['id'], (int) $regIdResult['value']);

if (!$outcome['ok']) {
    json_error(
        $outcome['code'],
        $outcome['message'],
        $outcome['http_status'],
        $outcome['details']
    );
}

json_success($outcome['data'], $outcome['http_status'], true);
