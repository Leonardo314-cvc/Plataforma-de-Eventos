<?php
declare(strict_types=1);

/**
 * POST /api/auth/logout.php
 * Terminates the active PHP session and expires the session cookie.
 * Contract: docs/04-api.md §2.1.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('POST');
require_auth();
require_csrf();

destroy_user_session();

json_success([
    'logged_out' => true,
    'message' => 'Sesión cerrada correctamente.',
], 200, true);
