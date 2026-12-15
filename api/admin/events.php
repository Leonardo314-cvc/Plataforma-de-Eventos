<?php
declare(strict_types=1);

/**
 * GET / POST /api/admin/events.php
 * - GET: paginated list of all platform events with search, status, and category filters.
 * - POST: moderate event (suspend from published/draft with reason 5..255, or reactivate from suspended to published).
 * Preserves registrations and payments without automatic refunds (RN-08).
 * Contract: docs/04-api.md §2.11 (Slice V3-D1 — V3).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method(['GET', 'POST']);

$pdo = get_db_connection();
$authUser = require_auth($pdo);
require_role($authUser, 'admin');
$adminId = (int) $authUser['id'];

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $errors = [];

    $qCheck = validate_string($_GET['q'] ?? null, 1, 120, false);
    if (!$qCheck['valid']) {
        $errors['q'] = (string) $qCheck['error'];
    }

    $statusCheck = validate_enum(
        $_GET['status'] ?? null,
        ['all', 'draft', 'published', 'cancelled', 'suspended'],
        false,
        'all'
    );
    if (!$statusCheck['valid']) {
        $errors['status'] = (string) $statusCheck['error'];
    }

    $catCheck = validate_int($_GET['category_id'] ?? null, 1, null, false);
    if (!$catCheck['valid']) {
        $errors['category_id'] = (string) $catCheck['error'];
    }

    $pageCheck = validate_int($_GET['page'] ?? null, 1, null, false);
    if (!$pageCheck['valid']) {
        $errors['page'] = (string) $pageCheck['error'];
    }

    $perPageCheck = validate_int($_GET['per_page'] ?? null, 1, PAGINATION_MAX_PER_PAGE, false);
    if (!$perPageCheck['valid']) {
        $errors['per_page'] = (string) $perPageCheck['error'];
    }

    if ($errors !== []) {
        json_error('VALIDATION_ERROR', null, 422, $errors);
    }

    $q = $qCheck['value'];
    $status = (string) $statusCheck['value'];
    $categoryId = $catCheck['value'];
    $page = $pageCheck['value'] ?? 1;
    $perPage = $perPageCheck['value'] ?? PAGINATION_TABLE_PER_PAGE;
    $offset = ($page - 1) * $perPage;

    $where = [];
    $params = [];

    if ($status !== 'all') {
        $where[] = 'e.status = :status';
        $params[':status'] = $status;
    }

    if ($categoryId !== null) {
        $where[] = 'e.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }

    if ($q !== null) {
        $escapedQ = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $likePattern = '%' . $escapedQ . '%';
        $where[] = "(e.title LIKE :q_title ESCAPE '\\\\' OR u.full_name LIKE :q_name ESCAPE '\\\\' OR u.email LIKE :q_email ESCAPE '\\\\')";
        $params[':q_title'] = $likePattern;
        $params[':q_name'] = $likePattern;
        $params[':q_email'] = $likePattern;
    }

    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM events e
         INNER JOIN users u ON u.id = e.organizer_id
         {$whereSql}"
    );
    foreach ($params as $key => $val) {
        $countStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $countStmt->execute();
    $total = (int) $countStmt->fetchColumn();

    $listStmt = $pdo->prepare(
        "SELECT
            e.id,
            e.title,
            e.modality,
            e.start_datetime,
            e.capacity,
            e.status,
            e.moderation_reason,
            e.moderated_at,
            c.name AS category_name,
            u.id AS organizer_id,
            u.full_name AS organizer_name,
            u.email AS organizer_email,
            u.status AS organizer_status,
            COALESCE(reg_agg.registered_count, 0) AS registered_count
         FROM events e
         INNER JOIN users u ON u.id = e.organizer_id
         INNER JOIN categories c ON c.id = e.category_id
         LEFT JOIN (
            SELECT event_id, COUNT(*) AS registered_count
            FROM registrations
            WHERE status IN ('confirmed', 'checked_in')
            GROUP BY event_id
         ) reg_agg ON reg_agg.event_id = e.id
         {$whereSql}
         ORDER BY e.id DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $key => $val) {
        $listStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $rows = $listStmt->fetchAll();

    $items = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'organizer' => [
                'id' => (int) $row['organizer_id'],
                'full_name' => (string) $row['organizer_name'],
                'email' => (string) $row['organizer_email'],
                'status' => (string) $row['organizer_status'],
            ],
            'category_name' => (string) $row['category_name'],
            'modality' => (string) $row['modality'],
            'start_datetime' => (string) $row['start_datetime'],
            'capacity' => (int) $row['capacity'],
            'registered_count' => (int) $row['registered_count'],
            'status' => (string) $row['status'],
            'moderation_reason' => $row['moderation_reason'] !== null ? (string) $row['moderation_reason'] : null,
            'moderated_at' => $row['moderated_at'] !== null ? (string) $row['moderated_at'] : null,
        ];
    }, $rows);

    json_success([
        'items' => $items,
        'pagination' => build_pagination($page, $perPage, $total),
    ], 200, true);
}

// POST: moderate event (suspend | reactivate)
require_csrf();
$body = read_json_body();
$errors = [];

$eventIdCheck = validate_int($body['event_id'] ?? null, 1, null, true);
if (!$eventIdCheck['valid']) {
    $errors['event_id'] = (string) $eventIdCheck['error'];
}

$actionCheck = validate_enum($body['action'] ?? null, ['suspend', 'reactivate'], true);
if (!$actionCheck['valid']) {
    $errors['action'] = 'La acción debe ser suspend o reactivate.';
}

$reasonValue = null;
if ($actionCheck['valid'] && $actionCheck['value'] === 'suspend') {
    $reasonCheck = validate_string($body['reason'] ?? null, 5, 255, true);
    if (!$reasonCheck['valid']) {
        $errors['reason'] = (string) $reasonCheck['error'];
    } else {
        $reasonValue = (string) $reasonCheck['value'];
    }
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$eventId = (int) $eventIdCheck['value'];
$action = (string) $actionCheck['value'];

$evStmt = $pdo->prepare('SELECT id, status FROM events WHERE id = :id LIMIT 1');
$evStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
$evStmt->execute();
$eventRow = $evStmt->fetch();

if (!is_array($eventRow)) {
    json_error('NOT_FOUND', 'El evento solicitado no existe.');
}

$currentStatus = (string) $eventRow['status'];
if ($currentStatus === 'cancelled') {
    json_error('EVENT_CANCELLED', 'Un evento cancelado no puede suspenderse ni reactivarse.');
}

if ($action === 'suspend') {
    if (!in_array($currentStatus, ['published', 'draft'], true)) {
        json_error('EVENT_SUSPENDED', 'Este evento ya se encuentra suspendido.', 409);
    }

    $upd = $pdo->prepare(
        "UPDATE events
         SET status = 'suspended',
             moderation_reason = :reason,
             moderated_by = :admin_id,
             moderated_at = NOW()
         WHERE id = :id"
    );
    $upd->bindValue(':reason', (string) $reasonValue, PDO::PARAM_STR);
    $upd->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
    $upd->bindValue(':id', $eventId, PDO::PARAM_INT);
    $upd->execute();

    $tsStmt = $pdo->prepare('SELECT moderated_at FROM events WHERE id = :id LIMIT 1');
    $tsStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
    $tsStmt->execute();
    $moderatedAt = (string) ($tsStmt->fetchColumn() ?: date('Y-m-d H:i:s'));

    json_success([
        'event_id' => $eventId,
        'status' => 'suspended',
        'moderation_reason' => (string) $reasonValue,
        'moderated_by' => $adminId,
        'moderated_at' => $moderatedAt,
        'message' => 'Evento suspendido por moderación.',
    ], 200, true);
}

// action === 'reactivate'
if ($currentStatus !== 'suspended') {
    json_error('VALIDATION_ERROR', 'Solo se pueden reactivar eventos suspendidos.', 409);
}

$upd = $pdo->prepare(
    "UPDATE events
     SET status = 'published',
         moderation_reason = NULL,
         moderated_by = :admin_id,
         moderated_at = NOW()
     WHERE id = :id"
);
$upd->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
$upd->bindValue(':id', $eventId, PDO::PARAM_INT);
$upd->execute();

$tsStmt = $pdo->prepare('SELECT moderated_at FROM events WHERE id = :id LIMIT 1');
$tsStmt->bindValue(':id', $eventId, PDO::PARAM_INT);
$tsStmt->execute();
$moderatedAt = (string) ($tsStmt->fetchColumn() ?: date('Y-m-d H:i:s'));

json_success([
    'event_id' => $eventId,
    'status' => 'published',
    'moderation_reason' => null,
    'moderated_by' => $adminId,
    'moderated_at' => $moderatedAt,
    'message' => 'Evento reactivado y publicado correctamente.',
], 200, true);
