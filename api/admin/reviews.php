<?php
declare(strict_types=1);

/**
 * GET / POST /api/admin/reviews.php
 * - GET: paginated list of reviews (visible and hidden) with status, event_id, and q filters.
 * - POST: toggle review visibility (visible | hidden), recording moderated_by and moderated_at.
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

    $statusCheck = validate_enum($_GET['status'] ?? null, ['all', 'visible', 'hidden'], false, 'all');
    if (!$statusCheck['valid']) {
        $errors['status'] = (string) $statusCheck['error'];
    }

    $eventIdCheck = validate_int($_GET['event_id'] ?? null, 1, null, false);
    if (!$eventIdCheck['valid']) {
        $errors['event_id'] = (string) $eventIdCheck['error'];
    }

    $qCheck = validate_string($_GET['q'] ?? null, 1, 120, false);
    if (!$qCheck['valid']) {
        $errors['q'] = (string) $qCheck['error'];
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

    $status = (string) $statusCheck['value'];
    $eventId = $eventIdCheck['value'];
    $q = $qCheck['value'];
    $page = $pageCheck['value'] ?? 1;
    $perPage = $perPageCheck['value'] ?? PAGINATION_TABLE_PER_PAGE;
    $offset = ($page - 1) * $perPage;

    $where = [];
    $params = [];

    if ($status !== 'all') {
        $where[] = 'r.status = :status';
        $params[':status'] = $status;
    }

    if ($eventId !== null) {
        $where[] = 'r.event_id = :event_id';
        $params[':event_id'] = $eventId;
    }

    if ($q !== null) {
        $escapedQ = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $likePattern = '%' . $escapedQ . '%';
        $where[] = "(r.comment LIKE :q_comment ESCAPE '\\\\' OR e.title LIKE :q_title ESCAPE '\\\\' OR u.full_name LIKE :q_name ESCAPE '\\\\')";
        $params[':q_comment'] = $likePattern;
        $params[':q_title'] = $likePattern;
        $params[':q_name'] = $likePattern;
    }

    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM reviews r
         INNER JOIN events e ON e.id = r.event_id
         INNER JOIN users u ON u.id = r.user_id
         {$whereSql}"
    );
    foreach ($params as $key => $val) {
        $countStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $countStmt->execute();
    $total = (int) $countStmt->fetchColumn();

    $listStmt = $pdo->prepare(
        "SELECT
            r.id,
            r.event_id,
            r.rating,
            r.comment,
            r.status,
            r.moderated_by,
            r.moderated_at,
            r.created_at,
            e.title AS event_title,
            u.id AS user_id,
            u.full_name AS user_name,
            u.email AS user_email
         FROM reviews r
         INNER JOIN events e ON e.id = r.event_id
         INNER JOIN users u ON u.id = r.user_id
         {$whereSql}
         ORDER BY r.id DESC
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
            'event_id' => (int) $row['event_id'],
            'event_title' => (string) $row['event_title'],
            'user' => [
                'id' => (int) $row['user_id'],
                'full_name' => (string) $row['user_name'],
                'email' => (string) $row['user_email'],
            ],
            'rating' => (int) $row['rating'],
            'comment' => $row['comment'] !== null ? (string) $row['comment'] : null,
            'status' => (string) $row['status'],
            'moderated_by' => $row['moderated_by'] !== null ? (int) $row['moderated_by'] : null,
            'moderated_at' => $row['moderated_at'] !== null ? (string) $row['moderated_at'] : null,
            'created_at' => (string) $row['created_at'],
        ];
    }, $rows);

    json_success([
        'items' => $items,
        'pagination' => build_pagination($page, $perPage, $total),
    ], 200, true);
}

// POST: moderate review (visible | hidden)
require_csrf();
$body = read_json_body();
$errors = [];

$reviewIdCheck = validate_int($body['review_id'] ?? null, 1, null, true);
if (!$reviewIdCheck['valid']) {
    $errors['review_id'] = (string) $reviewIdCheck['error'];
}

$statusCheck = validate_enum($body['status'] ?? null, ['visible', 'hidden'], true);
if (!$statusCheck['valid']) {
    $errors['status'] = 'El estado debe ser visible o hidden.';
}

if ($errors !== []) {
    json_error('VALIDATION_ERROR', null, 422, $errors);
}

$reviewId = (int) $reviewIdCheck['value'];
$newStatus = (string) $statusCheck['value'];

$checkStmt = $pdo->prepare('SELECT id FROM reviews WHERE id = :id LIMIT 1');
$checkStmt->bindValue(':id', $reviewId, PDO::PARAM_INT);
$checkStmt->execute();
if ($checkStmt->fetch() === false) {
    json_error('NOT_FOUND', 'La reseña solicitada no existe.');
}

$upd = $pdo->prepare(
    'UPDATE reviews
     SET status = :status,
         moderated_by = :admin_id,
         moderated_at = NOW()
     WHERE id = :id'
);
$upd->bindValue(':status', $newStatus, PDO::PARAM_STR);
$upd->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
$upd->bindValue(':id', $reviewId, PDO::PARAM_INT);
$upd->execute();

$tsStmt = $pdo->prepare('SELECT moderated_at FROM reviews WHERE id = :id LIMIT 1');
$tsStmt->bindValue(':id', $reviewId, PDO::PARAM_INT);
$tsStmt->execute();
$moderatedAt = (string) ($tsStmt->fetchColumn() ?: date('Y-m-d H:i:s'));

json_success([
    'review_id' => $reviewId,
    'status' => $newStatus,
    'moderated_by' => $adminId,
    'moderated_at' => $moderatedAt,
    'message' => $newStatus === 'hidden'
        ? 'Reseña ocultada correctamente.'
        : 'Reseña restaurada como visible.',
], 200, true);
