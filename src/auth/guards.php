<?php
declare(strict_types=1);

/**
 * Authentication, role, ownership, and page-level authorization guards.
 * Matches docs/02-arquitectura.md §3.1, §3.3 and docs/04-api.md §1.4.
 */

/**
 * Fetch the currently authenticated user row from DB by session user_id.
 * Returns null if no session is present or the user no longer exists.
 *
 * @return array{id: int, full_name: string, email: string, role: string, status: string, avatar: ?string}|null
 */
function fetch_session_user(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $userId = (int) $_SESSION['user_id'];
    if ($userId < 1) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, role, status, avatar
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();

    if (!is_array($row)) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'full_name' => (string) $row['full_name'],
        'email' => (string) $row['email'],
        'role' => (string) $row['role'],
        'status' => (string) $row['status'],
        'avatar' => $row['avatar'] !== null ? (string) $row['avatar'] : null,
    ];
}

/**
 * API guard: requires a valid active user session (verifies users.status in real time).
 * Responds 401 UNAUTHENTICATED or 403 ACCOUNT_SUSPENDED.
 *
 * @return array{id: int, full_name: string, email: string, role: string, status: string, avatar: ?string}
 */
function require_auth(?PDO $pdo = null): array
{
    if (empty($_SESSION['user_id'])) {
        json_error('UNAUTHENTICATED');
    }

    $db = $pdo ?? get_db_connection();
    $user = fetch_session_user($db);

    if ($user === null) {
        destroy_user_session();
        json_error('UNAUTHENTICATED');
    }

    if ($user['status'] === 'suspended') {
        destroy_user_session();
        json_error('ACCOUNT_SUSPENDED');
    }

    $_SESSION['role'] = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];

    return $user;
}

/**
 * API guard: requires the authenticated user to have a specific role (e.g. 'admin').
 * Responds 403 FORBIDDEN otherwise.
 *
 * @param array{role: string} $user
 */
function require_role(array $user, string $role): void
{
    if (($user['role'] ?? '') !== $role) {
        json_error('FORBIDDEN');
    }
}

/**
 * API guard: verifies that an event exists and belongs to the given organizer user ID.
 * Responds 404 NOT_FOUND if missing, or 403 FORBIDDEN_NOT_OWNER if owned by someone else.
 *
 * @return array<string, mixed>
 */
function require_event_owner(PDO $pdo, int $eventId, int $userId): array
{
    $stmt = $pdo->prepare('SELECT * FROM events WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!is_array($event)) {
        json_error('NOT_FOUND');
    }

    if ((int) $event['organizer_id'] !== $userId) {
        json_error('FORBIDDEN_NOT_OWNER');
    }

    return $event;
}

/**
 * Build a safe relative "next" target for login.php?next=... redirects.
 */
function build_current_page_next_param(): string
{
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');

    return $query !== '' ? ($script . '?' . $query) : $script;
}

/**
 * Page guard for private public/*.php views.
 * Redirects with 302 Found to login.php?next=<current_page> if unauthenticated or suspended.
 *
 * @return array{id: int, full_name: string, email: string, role: string, status: string, avatar: ?string}
 */
function require_page_auth(?PDO $pdo = null): array
{
    $loginUrl = public_url('login.php?next=' . rawurlencode(build_current_page_next_param()));

    if (empty($_SESSION['user_id'])) {
        header('Location: ' . $loginUrl, true, 302);
        exit;
    }

    $db = $pdo ?? get_db_connection();
    $user = fetch_session_user($db);

    if ($user === null || $user['status'] === 'suspended') {
        destroy_user_session();
        header('Location: ' . $loginUrl, true, 302);
        exit;
    }

    $_SESSION['role'] = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];

    return $user;
}

/**
 * Page guard requiring a specific role (e.g. 'admin' in public/admin.php).
 * Redirects to login.php if unauthenticated, or responds 403 Forbidden if role does not match.
 *
 * @return array{id: int, full_name: string, email: string, role: string, status: string, avatar: ?string}
 */
function require_page_role(?PDO $pdo, string $role): array
{
    $user = require_page_auth($pdo);

    if ($user['role'] !== $role) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        $homeUrl = e(public_url('index.php'));
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Acceso denegado</title></head>';
        echo '<body><main><h1>403 — Acceso denegado</h1>';
        echo '<p>No tienes permisos para acceder a esta sección.</p>';
        echo '<p><a href="' . $homeUrl . '">Volver al inicio</a></p></main></body></html>';
        exit;
    }

    return $user;
}
