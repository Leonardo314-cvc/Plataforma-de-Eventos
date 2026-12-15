<?php
declare(strict_types=1);

/**
 * GET /api/admin/summary.php
 * Global platform metrics for administrators (users, events, registrations, simulated PEN revenue).
 * Contract: docs/04-api.md §2.11 (Slice V3-D1 — V3).
 */

define('APP_CONTEXT', 'api');
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

require_http_method('GET');

$pdo = get_db_connection();
$authUser = require_auth($pdo);
require_role($authUser, 'admin');

$usersRow = $pdo->query(
    "SELECT
        COUNT(*) AS total_users,
        COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_users,
        COALESCE(SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END), 0) AS suspended_users
     FROM users"
)->fetch() ?: [];

$eventsRow = $pdo->query(
    "SELECT
        COUNT(*) AS total_events,
        COALESCE(SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END), 0) AS draft_events,
        COALESCE(SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END), 0) AS published_events,
        COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_events,
        COALESCE(SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END), 0) AS suspended_events
     FROM events"
)->fetch() ?: [];

$regsRow = $pdo->query(
    "SELECT
        COUNT(*) AS total_regs,
        COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed_regs,
        COALESCE(SUM(CASE WHEN status = 'checked_in' THEN 1 ELSE 0 END), 0) AS checked_in_regs,
        COALESCE(SUM(CASE WHEN status IN ('cancelled_by_user', 'cancelled_by_organizer') THEN 1 ELSE 0 END), 0) AS cancelled_regs
     FROM registrations"
)->fetch() ?: [];

$revRow = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN status IN ('completed', 'refunded') THEN amount ELSE 0 END), 0) AS gross_revenue,
        COALESCE(SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0 END), 0) AS refunded_amount,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) AS net_revenue
     FROM payments"
)->fetch() ?: [];

json_success([
    'users' => [
        'total' => (int) ($usersRow['total_users'] ?? 0),
        'active' => (int) ($usersRow['active_users'] ?? 0),
        'suspended' => (int) ($usersRow['suspended_users'] ?? 0),
    ],
    'events' => [
        'total' => (int) ($eventsRow['total_events'] ?? 0),
        'draft' => (int) ($eventsRow['draft_events'] ?? 0),
        'published' => (int) ($eventsRow['published_events'] ?? 0),
        'cancelled' => (int) ($eventsRow['cancelled_events'] ?? 0),
        'suspended' => (int) ($eventsRow['suspended_events'] ?? 0),
    ],
    'registrations' => [
        'total' => (int) ($regsRow['total_regs'] ?? 0),
        'confirmed' => (int) ($regsRow['confirmed_regs'] ?? 0),
        'checked_in' => (int) ($regsRow['checked_in_regs'] ?? 0),
        'cancelled' => (int) ($regsRow['cancelled_regs'] ?? 0),
    ],
    'revenue' => [
        'currency' => APP_CURRENCY,
        'gross_revenue' => number_format((float) ($revRow['gross_revenue'] ?? 0), 2, '.', ''),
        'refunded_amount' => number_format((float) ($revRow['refunded_amount'] ?? 0), 2, '.', ''),
        'net_revenue' => number_format((float) ($revRow['net_revenue'] ?? 0), 2, '.', ''),
    ],
], 200, true);
