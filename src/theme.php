<?php
/**
 * Portal theme: Original or Laminar, chosen by each person on Account Settings.
 *
 *  - The dashboard reads theme_current() and draws its Original or Laminar view
 *    (Laminar dashboard is released: everyone who picks Laminar gets it).
 *  - Any other page can have a Laminar version in its own folder:
 *        pages/<page>/view.php          classic version (everyone else)
 *        pages/<page>/laminar/view.php  Laminar version
 *    bootstrap.php serves the Laminar version instead of the classic one when
 *    theme_laminar_page_for_request() says so. Nothing to wire up per page:
 *    adding the laminar/ folder is enough.
 *  - Laminar page versions are released together, with the LAMINAR_PAGES
 *    environment variable:
 *        preview  (default) only developers on the Laminar theme see them
 *        on       everyone on the Laminar theme sees them
 *        off      nobody does (kill switch)
 *    Pages in THEME_LAMINAR_RELEASED (the dashboard) skip this switch.
 *  - ?view=classic on any page shows the classic version for that visit.
 *
 * Stored in users.dashboard_view (the name predates themes; values are the
 * same), a column added on first use.
 */

const THEMES = [
    'original' => 'Original',
    'laminar'  => 'Laminar',
];
const THEME_DEFAULT = 'original';

/**
 * Pages whose Laminar version is already released: everyone on the Laminar
 * theme gets it, whatever LAMINAR_PAGES says. The dashboard went out first.
 */
const THEME_LAMINAR_RELEASED = ['dashboard'];

/** Adds users.dashboard_view if it isn't there yet. */
function theme_ensure_column(mysqli $conn): bool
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
        error_log('theme column: ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

/** The signed-in person's theme (original when not chosen yet). */
function theme_current(mysqli $conn): string
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $user = function_exists('current_user') ? current_user() : null;
    if ($user === null || !theme_ensure_column($conn)) return THEME_DEFAULT;
    try {
        $stmt = $conn->prepare('SELECT dashboard_view FROM users WHERE id = ? LIMIT 1');
        $id = (int)$user['id'];
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $theme = (string)($stmt->get_result()->fetch_row()[0] ?? '');
        $stmt->close();
    } catch (Throwable $e) {
        error_log('theme read: ' . $e->getMessage());
        return THEME_DEFAULT;
    }
    return $cache = (isset(THEMES[$theme]) ? $theme : THEME_DEFAULT);
}

/** Saves a person's choice. Returns false for an unknown theme. */
function theme_save(mysqli $conn, int $userId, string $theme): bool
{
    if (!isset(THEMES[$theme]) || !theme_ensure_column($conn)) return false;
    $stmt = $conn->prepare('UPDATE users SET dashboard_view = ? WHERE id = ? LIMIT 1');
    $stmt->bind_param('si', $theme, $userId);
    $stmt->execute();
    $stmt->close();
    return true;
}

/** Release state of Laminar page versions: 'preview', 'on' or 'off'. */
function theme_laminar_pages_mode(): string
{
    $v = strtolower(trim((string)getenv('LAMINAR_PAGES')));
    return in_array($v, ['preview', 'on', 'off'], true) ? $v : 'preview';
}

/** May the signed-in person see Laminar page versions at all (release state)? */
function theme_laminar_pages_allowed(): bool
{
    $mode = theme_laminar_pages_mode();
    if ($mode === 'on') return true;
    if ($mode === 'off') return false;
    $user = function_exists('current_user') ? current_user() : null;
    return $user !== null && strtolower((string)($user['role'] ?? '')) === 'developer';
}

/** True while Laminar pages are a developer preview (for a "Preview" label). */
function theme_laminar_is_preview(): bool
{
    return theme_laminar_pages_mode() === 'preview';
}

/**
 * The Laminar version to serve for this request, or null for the classic page.
 * Only for GET/HEAD of a page's own view.php (pages/<page>/view.php): form
 * posts and API endpoints always run as written.
 */
function theme_laminar_page_for_request(mysqli $conn): ?string
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'GET' && $method !== 'HEAD') return null;
    if (($_GET['view'] ?? '') === 'classic') return null;

    $script = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
    $real = $script !== '' ? realpath($script) : false;
    if ($real === false) return null;
    $real = str_replace('\\', '/', $real);
    $pagesDir = str_replace('\\', '/', PORTAL_ROOT) . '/pages/';
    if (strncasecmp($real, $pagesDir, strlen($pagesDir)) !== 0) return null;
    $rest = substr($real, strlen($pagesDir));            // "<page>/view.php"
    if (!preg_match('#^[A-Za-z0-9_-]+/view\.php$#', $rest)) return null;

    $variant = dirname($real) . '/laminar/view.php';
    if (!is_file($variant)) return null;                 // page has no Laminar version yet
    $page = strtok($rest, '/');
    if (!in_array($page, THEME_LAMINAR_RELEASED, true) && !theme_laminar_pages_allowed()) return null;
    if (theme_current($conn) !== 'laminar') return null;
    return $variant;
}
