<?php
declare(strict_types=1);

/**
 * GET /api/categories/list.php
 * Lists active event categories ordered by ID.
 * Contract: docs/04-api.md §2.3.
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

$pdo = get_db_connection();
$stmt = $pdo->prepare(
    'SELECT id, name, slug, description
     FROM categories
     WHERE is_active = 1
     ORDER BY id ASC'
);
$stmt->execute();
$rows = $stmt->fetchAll();

$categories = array_map(static function (array $row): array {
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'slug' => (string) $row['slug'],
        'description' => $row['description'] !== null ? (string) $row['description'] : null,
    ];
}, $rows);

json_success([
    'categories' => $categories,
], 200, false);
