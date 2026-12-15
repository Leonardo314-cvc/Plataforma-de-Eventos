<?php
declare(strict_types=1);

/**
 * Singleton PDO connection factory.
 * Enforces utf8mb4, ERRMODE_EXCEPTION, native prepared statements, and UTC-05:00 (America/Lima).
 */

function get_db_connection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = require ROOT_PATH . '/src/config/database.php';

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['host'],
        (int) $config['port'],
        $config['dbname'],
        $config['charset']
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $pdo = new PDO($dsn, $config['user'], $config['pass'], $options);

    // Align MySQL session time zone with PHP America/Lima (-05:00)
    $timezone = $config['timezone'] ?? '-05:00';
    $stmt = $pdo->prepare('SET time_zone = :tz');
    $stmt->execute([':tz' => $timezone]);

    return $pdo;
}
