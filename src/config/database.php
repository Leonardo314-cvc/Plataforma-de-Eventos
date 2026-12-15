<?php
declare(strict_types=1);

/**
 * Database connection configuration for local XAMPP (MySQL / MariaDB).
 *
 * Default XAMPP credentials: user 'root', empty password, database 'events_platform'.
 * Never commit real production credentials here. To override locally without modifying
 * this file, create an ignored `src/config/database.local.php` returning an array with
 * the keys you want to override, or set the DB_* environment variables.
 */

$config = [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('DB_PORT') ?: 3306),
    'dbname' => getenv('DB_NAME') ?: 'events_platform',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '',
    'charset' => 'utf8mb4',
    'timezone' => '-05:00',
];

$localOverride = __DIR__ . '/database.local.php';
if (is_file($localOverride)) {
    $overrides = require $localOverride;
    if (is_array($overrides)) {
        $config = array_merge($config, $overrides);
    }
}

return $config;
