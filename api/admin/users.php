<?php
declare(strict_types=1);

/**
 * GET / POST /api/admin/users.php
 * - GET: paginated list of users with q, role, status filters. NEVER returns password_hash.
 * - POST: suspend or reactivate a user account; blocks self-suspension (409 CANNOT_SUSPEND_SELF).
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

    $roleCheck = validate_enum($_GET['role'] ?? null, ['all', 'user', 'admin'], false, 'all');
    if (!$roleCheck['valid']) {
        $errors['role'] = (string) $roleCheck['error'];
    }

    $statusCheck = validate_enum($_GET['status'] ?? null, ['all', 'active', 'suspended'], false, 'all');
    if (!$statusCheck['valid']) {
        $errors['status'] = (string) $statusCheck['error'];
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
    $role = (string) $roleCheck['value'];
    $status = (string) $statusCheck['value'];
    $page = $pageCheck['value'] ?? 1;
    $perPage = $perPageCheck['value'] ?? PAGINATION_TABLE_PER_PAGE;
    $offset = ($page - 1) * $perPage;

    $where = [];
    $params = [];

    if ($role !== 'all') {
        $where[] = 'u.role = :role';
        $params[':role'] = $role;
    }

    if ($status !== 'all') {
        $where[] = 'u.status = :status';
        $params[':status'] = $status;
    }

    if ($q !== null) {
        $escapedQ = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $likePattern = '%' . $escapedQ . '%';
        $where[] = "(u.full_name LIKE :q_name ESCAPE '\\\\' OR u.email LIKE :q_email ESCAPE '\\\\')";
        $params[':q_name'] = $likePattern;
        $params[':q_email'] = $likePattern;
    }

    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u {$whereSql}");
    foreach ($params as $key => $val) {
        $countStmt->bindValue($key, $val, PDO::PARAM_STR);
    }
    $countStmt->execute();
    $total = (int) $countStmt->fetchColumn();

    $listStmt = $pdo->prepare(
        "SELECT
            u.id,
            u.full_name,
            u.email,
            u.role,
            u.status,
            u.suspension_reason,
            u.suspended_at,
            u.created_at,
            COALESCE(ev_agg.events_count, 0) AS events_count,
            COALESCE(reg_agg.registrations_count, 0) AS registrations_count
         FROM users u
         LEFT JOIN (
            SELECT organizer_id, COUNT(*) AS events_count
            FROM events
            GROUP BY organizer_id
         ) ev_agg ON ev_agg.organizer_id = u.id
         LEFT JOIN (
            SELECT user_id, COUNT(*) AS registrations_count
            FROM registrations
            GROUP BY user_id
         ) reg_agg ON reg_agg.user_id = u.id
         {$whereSql}
         ORDER BY u.id ASC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $key => $val) {
        $listStmt->bindValue($key, $val, PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $rows = $listStmt->fetchAll();

    $items = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
            'status' => (string) $row['status'],
            'suspension_reason' => $row['suspension_reason'] !== null ? (string) $row['suspension_reason'] : null,
            'suspended_at' => $row['suspended_at'] !== null ? (string) $row['suspended_at'] : null,
            'events_count' => (int) $row['events_count'],
            'registrations_count' => (int) $row['registrations_count'],
            'created_at' => (string) $row['created_at'],
        ];
    }, $rows);

    json_success([
        'items' => $items,
        'pagination' => build_pagination($page, $perPage, $total),
    ], 200, true);
}

// POST: suspend | reactivate user
require_csrf();
$body = read_json_body();
$errors = [];

$userIdCheck = validate_int($body['user_id'] ?? null, 1, null, true);
if (!$userIdCheck['valid']) {
    $errors['user_id'] = (string) $userIdCheck['error'];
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

$targetUserId = (int) $userIdCheck['value'];
$action = (string) $actionCheck['value'];

if ($action === 'suspend' && $targetUserId === $adminId) {
    json_error('CANNOT_SUSPEND_SELF');
}

$userStmt = $pdo->prepare('SELECT id, status FROM users WHERE id = :id LIMIT 1');
$userStmt->bindValue(':id', $targetUserId, PDO::PARAM_INT);
$userStmt->execute();
$targetUser = $userStmt->fetch();

if (!is_array($targetUser)) {
    json_error('NOT_FOUND', 'El usuario solicitado no existe.');
}

if ($action === 'suspend') {
    $upd = $pdo->prepare(
        "UPDATE users
         SET status = 'suspended',
             suspension_reason = :reason,
             suspended_at = NOW()
         WHERE id = :id"
    );
    $upd->bindValue(':reason', (string) $reasonValue, PDO::PARAM_STR);
    $upd->bindValue(':id', $targetUserId, PDO::PARAM_INT);
    $upd->execute();

    $tsStmt = $pdo->prepare('SELECT suspended_at FROM users WHERE id = :id LIMIT 1');
    $tsStmt->bindValue(':id', $targetUserId, PDO::PARAM_INT);
    $tsStmt->execute();
    $suspendedAt = (string) ($tsStmt->fetchColumn() ?: date('Y-m-d H:i:s'));

    json_success([
        'user_id' => $targetUserId,
        'status' => 'suspended',
        'suspension_reason' => (string) $reasonValue,
        'suspended_at' => $suspendedAt,
        'message' => 'Cuenta de usuario suspendida correctamente.',
    ], 200, true);
}

// action === 'reactivate'
$upd = $pdo->prepare(
    "UPDATE users
     SET status = 'active',
         suspension_reason = NULL,
         suspended_at = NULL
     WHERE id = :id"
);
$upd->bindValue(':id', $targetUserId, PDO::PARAM_INT);
$upd->execute();

json_success([
    'user_id' => $targetUserId,
    'status' => 'active',
    'suspension_reason' => null,
    'suspended_at' => null,
    'message' => 'Cuenta de usuario reactivada correctamente.',
], 200, true);
