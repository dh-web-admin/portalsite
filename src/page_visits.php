<?php
/**
 * How often each person opens each page, so the Laminar dashboard can put
 * their most-used pages at the top.
 *
 * One row per person, page and day in page_visits (created on first use).
 * A visit is counted when a page is drawn (portal_start), not for background
 * saves. Refreshes and returns to the same page within 30 minutes count once.
 * Only the last 30 days decide the order, so it follows what people do now.
 */

const PAGE_VISITS_WINDOW_DAYS = 30;
const PAGE_VISITS_REPEAT_SECONDS = 1800;   // same page again within 30 min: same visit
const PAGE_VISITS_KEEP_DAYS = 60;          // older rows are cleared out

/** Creates the page_visits table if it isn't there yet. */
function page_visits_ensure(mysqli $conn): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $conn->query(
            'CREATE TABLE IF NOT EXISTS `page_visits` (
                `user_id`    INT NOT NULL,
                `page`       VARCHAR(64) NOT NULL,
                `visit_date` DATE NOT NULL,
                `visits`     INT NOT NULL DEFAULT 0,
                PRIMARY KEY (`user_id`, `page`, `visit_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $ok = true;
    } catch (Throwable $e) {
        error_log('page_visits table: ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

/**
 * The page key a page directory belongs to: .../pages/<key>/... gives <key>.
 * Returns null for anything outside pages/.
 */
function page_visits_key_for_dir(string $dir): ?string
{
    $dir = str_replace('\\', '/', $dir);
    $root = rtrim(str_replace('\\', '/', PORTAL_ROOT), '/') . '/pages/';
    if (stripos($dir . '/', $root) !== 0) return null;
    $key = strtok(substr($dir . '/', strlen($root)), '/');
    return ($key !== false && preg_match('/^[a-z0-9_]{1,64}$/', $key)) ? $key : null;
}

/** Counts a visit to $page by the signed-in person. Never breaks the page. */
function page_visits_record(string $page): void
{
    if (empty($_SESSION['email'])) return;
    $now = time();
    $last = (int)($_SESSION['page_visit_at'][$page] ?? 0);
    if ($now - $last < PAGE_VISITS_REPEAT_SECONDS) return;
    $_SESSION['page_visit_at'][$page] = $now;

    try {
        $user = current_user();
        if (!$user || $user['id'] <= 0) return;
        $conn = db();
        if (!page_visits_ensure($conn)) return;
        $stmt = $conn->prepare(
            'INSERT INTO page_visits (user_id, page, visit_date, visits) VALUES (?, ?, CURDATE(), 1)
             ON DUPLICATE KEY UPDATE visits = visits + 1'
        );
        $stmt->bind_param('is', $user['id'], $page);
        $stmt->execute();
    } catch (Throwable $e) {
        error_log('page_visits record: ' . $e->getMessage());
    }
}

/**
 * Visits per page for one person over the last 30 days: ['bid_tracking' => 12, ...].
 * Also clears that person's rows older than 60 days.
 */
function page_visits_counts(mysqli $conn, int $userId): array
{
    if ($userId <= 0 || !page_visits_ensure($conn)) return [];
    try {
        $stmt = $conn->prepare('DELETE FROM page_visits WHERE user_id = ? AND visit_date < CURDATE() - INTERVAL ' . PAGE_VISITS_KEEP_DAYS . ' DAY');
        $stmt->bind_param('i', $userId);
        $stmt->execute();

        $stmt = $conn->prepare(
            'SELECT page, SUM(visits) AS n FROM page_visits
              WHERE user_id = ? AND visit_date >= CURDATE() - INTERVAL ' . PAGE_VISITS_WINDOW_DAYS . ' DAY
              GROUP BY page'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $out = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $out[(string)$row['page']] = (int)$row['n'];
        }
        return $out;
    } catch (Throwable $e) {
        error_log('page_visits counts: ' . $e->getMessage());
        return [];
    }
}

/**
 * Page keys sorted most-visited first. Pages with the same count (including
 * never visited) keep their order in $keys, so a new person sees the usual order.
 */
function page_visits_sort(array $keys, array $counts): array
{
    $pos = array_flip($keys);
    usort($keys, fn($a, $b) => (($counts[$b] ?? 0) <=> ($counts[$a] ?? 0)) ?: ($pos[$a] <=> $pos[$b]));
    return $keys;
}
