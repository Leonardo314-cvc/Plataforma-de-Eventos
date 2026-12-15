<?php
declare(strict_types=1);

/**
 * Application-wide configuration constants.
 * No secrets or environment-specific hostnames belong here.
 */

define('APP_ENV', getenv('APP_ENV') ?: 'local');
define('APP_NAME', 'Plataforma de Eventos');
define('APP_TIMEZONE', 'America/Lima');
define('APP_DB_TIMEZONE', '-05:00');
define('APP_CURRENCY', 'PEN');
define('APP_CURRENCY_SYMBOL', 'S/');

// Pagination defaults and caps (docs/04-api.md §1.6)
define('PAGINATION_CATALOG_PER_PAGE', 12);
define('PAGINATION_TABLE_PER_PAGE', 20);
define('PAGINATION_REVIEWS_PER_PAGE', 10);
define('PAGINATION_MAX_PER_PAGE', 50);

// Chat short polling interval in milliseconds (V2 — RF-20 / RNF-16)
define('CHAT_POLL_INTERVAL_MS', 3500);

// Preset image galleries (no file uploads — AGENTS.md & docs/02-arquitectura.md §4)
define('GALLERY_ALLOWED_EXTENSIONS', ['jpg', 'png', 'webp']);
define('GALLERY_EVENTS_DEFAULT_IMAGE', 'default.jpg');
define('GALLERY_EVENTS_RELATIVE_DIR', 'assets/img/events');
define('GALLERY_AVATARS_RELATIVE_DIR', 'assets/img/avatars');
