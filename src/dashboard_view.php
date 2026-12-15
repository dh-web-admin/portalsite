<?php
/**
 * Which dashboard each person sees, chosen on Account Settings:
 *  - original: the grid of tiles on the wallpaper (default)
 *  - laminar:  page list with search, and the notification panel
 * Stored in users.dashboard_view, a column added on first use.
 */

const DASHBOARD_VIEWS = [
    'original' => 'Original',
    'laminar'  => 'Laminar',
];
const DASHBOARD_VIEW_DEFAULT = 'original';

/** Adds users.dashboard_view if it isn't there yet. */
function dashboard_view_ensure(mysqli $conn): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $res = $conn->query("SHOW COLUMNS FROM `users` LIKE 'dashboard_view'");
        if ($res && $res->num_rows === 0) {
            $conn->query('ALTER TABLE `users` ADD COLUMN `dashboard_view` VARCHAR(20) NULL DEFAULT NULL');
        }
        $ok = true;
    } catch (Throwable $e) {
        error_log('dashboard_view column: ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

/** The signed-in person's dashboard view (original when not chosen yet). */
function dashboard_view_current(mysqli $conn): string
{
    $user = function_exists('current_user') ? current_user() : null;
    if ($user === null || !dashboard_view_ensure($conn)) return DASHBOARD_VIEW_DEFAULT;
    try {
        $stmt = $conn->prepare('SELECT dashboard_view FROM users WHERE id = ? LIMIT 1');
        $id = (int)$user['id'];
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $view = (string)($stmt->get_result()->fetch_row()[0] ?? '');
        $stmt->close();
    } catch (Throwable $e) {
        error_log('dashboard_view read: ' . $e->getMessage());
        return DASHBOARD_VIEW_DEFAULT;
    }
    return isset(DASHBOARD_VIEWS[$view]) ? $view : DASHBOARD_VIEW_DEFAULT;
}

/** Saves a person's choice. Returns false for an unknown view. */
function dashboard_view_save(mysqli $conn, int $userId, string $view): bool
{
    if (!isset(DASHBOARD_VIEWS[$view]) || !dashboard_view_ensure($conn)) return false;
    $stmt = $conn->prepare('UPDATE users SET dashboard_view = ? WHERE id = ? LIMIT 1');
    $stmt->bind_param('si', $view, $userId);
    $stmt->execute();
    $stmt->close();
    return true;
}
