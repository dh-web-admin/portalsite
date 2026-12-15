<?php
/**
 * Equipment Status for the dashboard: status changes (engine, oil, filters,
 * warranty) and reported / fixed issues.
 *
 * Oil and filter colours are not saved when they change: they are worked out
 * from engine hours and part life whenever someone looks. So this file keeps
 * a snapshot of each machine's last known colours and logs a change whenever
 * the current colour differs. It checks after every Equipment save (hooked in
 * require_edit_api) and whenever the dashboard loads, which also catches
 * changes that just happen over time, such as a warranty running out.
 *
 * Issues come straight from equipment_history, so nothing extra is stored.
 */

const EQUIPMENT_ACTIVITY_TIMEZONE = 'America/New_York';
const EQUIPMENT_ACTIVITY_DAYS     = 7;

/** The statuses tracked, with the names shown on the dashboard. */
const EQUIPMENT_STATUS_LABELS = [
    'engine'   => 'Engine',
    'oil'      => 'Oil',
    'filters'  => 'Filters',
    'warranty' => 'Warranty',
];

/** Creates the two tables on first use, so no database change is needed on deploy. */
function equipment_activity_ensure(mysqli $conn): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $conn->query('CREATE TABLE IF NOT EXISTS `equipment_status_snapshot` (
            `equipment_id` INT NOT NULL,
            `status_key`   VARCHAR(20) NOT NULL,
            `value`        VARCHAR(40) NOT NULL DEFAULT \'\',
            PRIMARY KEY (`equipment_id`, `status_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $conn->query('CREATE TABLE IF NOT EXISTS `equipment_activity` (
            `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `equipment_id`    INT NOT NULL,
            `equipment_label` VARCHAR(255) NOT NULL DEFAULT \'\',
            `status_key`      VARCHAR(20) NOT NULL,
            `old_value`       VARCHAR(40) NOT NULL DEFAULT \'\',
            `new_value`       VARCHAR(40) NOT NULL DEFAULT \'\',
            `user_name`       VARCHAR(255) NOT NULL DEFAULT \'\',
            `created_at`      DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $ok = true;
    } catch (Throwable $e) {
        error_log('equipment_activity tables: ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

/** "123 · Excavator": the machine's number and type, as people know it. */
function equipment_activity_label(array $eq): string
{
    $num = trim((string)($eq['dhss_equipment_number'] ?? ''));
    if ($num === '') $num = trim((string)($eq['equipment_number'] ?? ''));
    $type = trim((string)($eq['type'] ?? ''));
    $parts = array_values(array_filter([$num, $type], 'strlen'));
    return $parts ? implode(' · ', $parts) : 'Equipment #' . (int)($eq['equipment_id'] ?? 0);
}

/** The machine's number on its own ("WT-2"), as the dashboard names it. */
function equipment_activity_number(array $eq): string
{
    $num = trim((string)($eq['dhss_equipment_number'] ?? ''));
    if ($num === '') $num = trim((string)($eq['equipment_number'] ?? ''));
    return $num !== '' ? $num : 'Equipment #' . (int)($eq['equipment_id'] ?? 0);
}

/** Percentage of life left (0–100) once $used hours of $life have gone by. */
function equipment_activity_left(float $used, float $life): int
{
    return max(0, min(100, (int)round(100 - (max(0, $used) / $life) * 100)));
}

/**
 * Every machine's current colours, worked out the same way as the Equipment
 * page shows them: [equipment_id => ['label' => ..., 'status' => [key => colour]]].
 * A colour is green, yellow, red, or '' (nothing to show). Warranty is
 * active, expired or ''.
 */
function equipment_status_current(mysqli $conn): array
{
    $out = [];
    $res = $conn->query('SELECT equipment_id, equipment_number, dhss_equipment_number, type,
                                operating_condition, oil_status, current_hours, warranty FROM equipments');
    $hours = [];
    while ($eq = $res->fetch_assoc()) {
        $id = (int)$eq['equipment_id'];
        $hours[$id] = (float)($eq['current_hours'] ?? 0);
        $w = (string)($eq['warranty'] ?? '');
        $warranty = '';
        if ($w !== '' && $w !== '0000-00-00') {
            $warranty = $w >= (new DateTimeImmutable('today', new DateTimeZone(EQUIPMENT_ACTIVITY_TIMEZONE)))->format('Y-m-d')
                ? 'active' : 'expired';
        }
        $out[$id] = [
            'label'  => equipment_activity_label($eq),
            'status' => [
                'engine'   => strtolower(trim((string)($eq['operating_condition'] ?? ''))),
                // Machines without oil parts keep their saved oil colour, as on the Equipment page.
                'oil'      => strtolower(trim((string)($eq['oil_status'] ?? ''))),
                'filters'  => '',
                'warranty' => $warranty,
            ],
        ];
    }
    if (!$out) return $out;

    // Oil: worst of the machine's oil parts (red at 0% left, yellow under 20%).
    $oil = [];
    foreach ($conn->query('SELECT equipment_id, current_hours, oil_life FROM equipment_oil_parts') as $p) {
        $id = (int)$p['equipment_id'];
        if (!isset($out[$id])) continue;
        $worst = $oil[$id] ?? 'green';
        $life = (float)($p['oil_life'] ?? 0);
        if ($life > 0 && $worst !== 'red') {
            $left = equipment_activity_left($hours[$id] - (float)($p['current_hours'] ?? 0), $life);
            if ($left <= 0) $worst = 'red';
            elseif ($left < 20) $worst = 'yellow';
        }
        $oil[$id] = $worst;
    }
    foreach ($oil as $id => $c) $out[$id]['status']['oil'] = $c;

    // Filters: the filter closest to the end of its life decides the colour.
    try {
        $worstPct = [];
        foreach ($conn->query('SELECT equipment_id, hours, filter_life FROM filter_info') as $f) {
            $id = (int)$f['equipment_id'];
            $life = (float)($f['filter_life'] ?? 0);
            if (!isset($out[$id]) || $life <= 0) continue;
            $pct = equipment_activity_left($hours[$id] - (float)($f['hours'] ?? 0), $life);
            $worstPct[$id] = isset($worstPct[$id]) ? min($worstPct[$id], $pct) : $pct;
        }
        foreach ($worstPct as $id => $pct) {
            $out[$id]['status']['filters'] = $pct <= 0 ? 'red' : ($pct < 20 ? 'yellow' : 'green');
        }
    } catch (Throwable $e) {
        // filter_info's filter_life column is only added once the Filters page is used.
    }
    return $out;
}

/**
 * Compares every machine's colours with the snapshot and logs what changed.
 * A machine seen for the first time is only recorded, not logged. Safe to run
 * from two requests at once: a change is logged only by the request that
 * actually moved the snapshot on.
 */
function equipment_activity_sync(mysqli $conn, string $userName = ''): void
{
    if (!equipment_activity_ensure($conn)) return;
    try {
        $current = equipment_status_current($conn);
        $snap = [];
        foreach ($conn->query('SELECT equipment_id, status_key, value FROM equipment_status_snapshot') as $r) {
            $snap[(int)$r['equipment_id']][$r['status_key']] = (string)$r['value'];
        }

        $seed = $conn->prepare('INSERT IGNORE INTO equipment_status_snapshot (equipment_id, status_key, value) VALUES (?,?,?)');
        $move = $conn->prepare('UPDATE equipment_status_snapshot SET value = ? WHERE equipment_id = ? AND status_key = ? AND value = ?');
        $log  = $conn->prepare('INSERT INTO equipment_activity (equipment_id, equipment_label, status_key, old_value, new_value, user_name, created_at)
                                VALUES (?,?,?,?,?,?,UTC_TIMESTAMP())');
        foreach ($current as $id => $eq) {
            foreach ($eq['status'] as $key => $value) {
                if (!isset($snap[$id][$key])) {
                    $seed->bind_param('iss', $id, $key, $value);
                    $seed->execute();
                    continue;
                }
                $old = $snap[$id][$key];
                if ($old === $value) continue;
                $move->bind_param('siss', $value, $id, $key, $old);
                $move->execute();
                if ($move->affected_rows !== 1) continue; // someone else logged it already
                $log->bind_param('isssss', $id, $eq['label'], $key, $old, $value, $userName);
                $log->execute();
            }
        }
        // Forget machines that were deleted.
        $gone = array_diff(array_keys($snap), array_keys($current));
        if ($gone) $conn->query('DELETE FROM equipment_status_snapshot WHERE equipment_id IN (' . implode(',', array_map('intval', $gone)) . ')');
    } catch (Throwable $e) {
        error_log('equipment_activity sync: ' . $e->getMessage());
    }
}

/**
 * Checks for status changes once the current Equipment save has finished.
 * Called by require_edit_api('equipments'), so every Equipment save is covered.
 */
function equipment_activity_watch_request(): void
{
    static $registered = false;
    if ($registered || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') return;
    $registered = true;
    $user = function_exists('current_name') ? current_name() : (string)($_SESSION['name'] ?? '');
    register_shutdown_function(function () use ($user) {
        try {
            $conn = $GLOBALS['conn'] ?? null;
            if (!$conn instanceof mysqli) $conn = function_exists('db') ? db() : null;
            if ($conn instanceof mysqli) equipment_activity_sync($conn, $user);
        } catch (Throwable $e) {
            error_log('equipment_activity watch: ' . $e->getMessage());
        }
    });
}

/** First line of an issue, cut to a short summary. */
function equipment_activity_brief(?string $text, int $max = 70): string
{
    $line = trim(strtok(str_replace("\r", '', (string)$text), "\n") ?: '');
    if ($line === '') return 'Issue';
    if (function_exists('mb_strlen') ? mb_strlen($line) > $max : strlen($line) > $max) {
        $line = rtrim(function_exists('mb_substr') ? mb_substr($line, 0, $max - 1) : substr($line, 0, $max - 1)) . '…';
    }
    return $line;
}

/** How long an issue reported on $date (Y-m-d) has been open: "Today", "3 days", "5 weeks". */
function equipment_activity_age(string $date, DateTimeImmutable $today): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $today->getTimezone());
    if (!$d) return '';
    $days = max(0, (int)$d->diff($today)->format('%r%a'));
    if ($days === 0) return 'Today';
    if ($days < 14) return $days . ($days === 1 ? ' day' : ' days');
    if ($days < 60) return intdiv($days, 7) . ' weeks';
    $months = intdiv($days, 30);
    return $months < 24 ? $months . ' months' : intdiv($days, 365) . ' years';
}

/**
 * What Equipment Status shows, as one list in the order things happened,
 * newest first, grouped by day: [['label' => 'Today', 'items' => [...]], ...].
 *  - status changes from the last week;
 *  - every issue not fixed yet, however old, on the day it was reported
 *    (anything older than a week goes under "Earlier");
 *  - issues fixed in the last week, on the day they were repaired.
 */
function equipment_activity_recent(mysqli $conn, int $days = EQUIPMENT_ACTIVITY_DAYS): array
{
    $tz = new DateTimeZone(EQUIPMENT_ACTIVITY_TIMEZONE);
    $utc = new DateTimeZone('UTC');
    $today = new DateTimeImmutable('today', $tz);
    $fromDay = $today->modify('-' . ($days - 1) . ' days');
    $items = [];

    // Status changes and issues are read separately, so a problem with one
    // (logged) never hides the other.
    if (equipment_activity_ensure($conn)) try {
        $from = $fromDay->setTimezone($utc)->format('Y-m-d H:i:s');
        // Engine colour changes are left out: they follow from issues, which show on their own.
        // So are changes from or to "nothing" (a part added or removed), which say nothing useful.
        $stmt = $conn->prepare("SELECT a.*, e.equipment_number, e.dhss_equipment_number
                                  FROM equipment_activity a
                                  LEFT JOIN equipments e ON e.equipment_id = a.equipment_id
                                 WHERE a.created_at >= ? AND a.status_key <> 'engine'
                                   AND a.old_value <> '' AND a.new_value <> ''
                                 ORDER BY a.created_at DESC, a.id DESC LIMIT 300");
        $stmt->bind_param('s', $from);
        $stmt->execute();
        foreach ($stmt->get_result() as $r) {
            $at = (new DateTimeImmutable($r['created_at'], $utc))->setTimezone($tz);
            $number = $r['equipment_number'] !== null
                ? equipment_activity_number($r)
                : explode(' · ', (string)$r['equipment_label'])[0];   // machine deleted since
            $items[] = [
                'kind'   => 'status',
                'id'     => (int)$r['equipment_id'],
                'number' => $number,
                'label'  => $r['equipment_label'],
                'key'   => $r['status_key'],
                'old'   => $r['old_value'],
                'new'   => $r['new_value'],
                'by'    => $r['user_name'],
                'day'   => $at->format('Y-m-d'),
                'sort'  => $at->format('Y-m-d H:i:s'),
                'time'  => $at->format('g:i A'),
            ];
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log('equipment activity (status changes): ' . $e->getMessage());
    }

    // Issues: an edited issue only counts as its newest copy. "No repair date"
    // can be NULL or an old all-zero date; the zero date is compared as text,
    // because strict MySQL (production) refuses '0000-00-00' as a date value. Not every
    // database has the created_at / updated_at / original_issue_id columns,
    // so use them only where they exist.
    $fromDate = $fromDay->format('Y-m-d');
    $histCols = [];
    try {
        foreach ($conn->query('SHOW COLUMNS FROM equipment_history') as $c) $histCols[$c['Field']] = true;
    } catch (Throwable $e) {
        error_log('equipment activity (issues): ' . $e->getMessage());
    }
    $createdTs = isset($histCols['created_at']) ? 'UNIX_TIMESTAMP(eh.created_at)' : 'NULL';
    $updatedTs = isset($histCols['updated_at']) ? 'UNIX_TIMESTAMP(eh.updated_at)' : $createdTs;
    $newestOnly = isset($histCols['original_issue_id'])
        ? 'NOT EXISTS (SELECT 1 FROM equipment_history eh2 WHERE eh2.original_issue_id = eh.id) AND'
        : '';
    $rows = [];
    if ($histCols) try {
        $stmt = $conn->prepare(
            "SELECT eh.id, eh.equipment_id, eh.date_reported, eh.reported_issues, eh.reported_by, eh.date_repaired,
                    eh.repair_mechanic, $createdTs AS created_ts, $updatedTs AS updated_ts,
                    e.equipment_number, e.dhss_equipment_number, e.type
               FROM equipment_history eh
               JOIN equipments e ON e.equipment_id = eh.equipment_id
              WHERE $newestOnly
                    (eh.date_repaired IS NULL OR CAST(eh.date_repaired AS CHAR) = '0000-00-00' OR eh.date_repaired >= ?)"
        );
        $stmt->bind_param('s', $fromDate);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } catch (Throwable $e) {
        error_log('equipment activity (issues): ' . $e->getMessage());
    }
    // Within a day, order by when the issue was entered; without a timestamp,
    // by the order it was saved in.
    $clock = function ($ts, $id) use ($tz): string {
        if ($ts !== null && $ts !== '') return (new DateTimeImmutable('@' . (int)$ts))->setTimezone($tz)->format('H:i:s');
        return '00:00:00#' . str_pad((string)(int)$id, 10, '0', STR_PAD_LEFT);
    };
    foreach ($rows as $r) {
        $repaired = (string)($r['date_repaired'] ?? '');
        $isFixed = $repaired !== '' && $repaired !== '0000-00-00';
        if (!$isFixed) {
            $reported = (string)$r['date_reported'];
            $items[] = [
                'kind'  => 'reported',
                'id'    => (int)$r['equipment_id'],
                'label' => equipment_activity_label($r),
                'number' => equipment_activity_number($r),
                'issue' => equipment_activity_brief($r['reported_issues']),
                'issue_full' => equipment_activity_brief($r['reported_issues'], 300),
                'by'    => trim((string)$r['reported_by']),
                'age'   => equipment_activity_age($reported, $today),
                'stale' => $reported < $fromDate,   // open longer than a week
                'day'   => $reported < $fromDate ? 'earlier' : $reported,
                // Issues only have a date; within a day, order them by when they were entered.
                'sort'  => $reported . ' ' . $clock($r['created_ts'], $r['id']),
                'time'  => '',
            ];
            continue;
        }
        $day = $repaired;
        $items[] = [
            'kind'  => 'fixed',
            'id'    => (int)$r['equipment_id'],
            'label' => equipment_activity_label($r),
            'number' => equipment_activity_number($r),
            'issue' => equipment_activity_brief($r['reported_issues']),
            'issue_full' => equipment_activity_brief($r['reported_issues'], 300),
            'by'    => trim((string)$r['repair_mechanic']),
            'day'   => $day,
            // Issues only have a date; order them by when they were entered.
            'sort'  => $day . ' ' . $clock($r['updated_ts'], $r['id']),
            'time'  => '',
        ];
    }

    usort($items, fn($a, $b) => strcmp($b['sort'], $a['sort']));
    $groups = [];
    foreach ($items as $it) {
        $d = $it['day'];
        if (!isset($groups[$d]) && $d === 'earlier') {
            $groups[$d] = ['label' => 'Earlier', 'items' => []];
        } elseif (!isset($groups[$d])) {
            $date = new DateTimeImmutable($d, $tz);
            $diff = (int)$today->diff($date)->format('%r%a');
            $label = $diff === 0 ? 'Today' : ($diff === -1 ? 'Yesterday' : $date->format('D, M j'));
            $groups[$d] = ['label' => $label, 'items' => []];
        }
        $groups[$d]['items'][] = $it;
    }
    return array_values($groups);
}
