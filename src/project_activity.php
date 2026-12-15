<?php
/**
 * Project activity log: a short history of what happened on the Project
 * Checklist (new projects, status changes, renames, deletes, checklist items
 * filled in). The dashboard's Project Summary reads it.
 *
 * Logging never breaks a save: any problem is written to the error log and
 * the save carries on.
 */

const PROJECT_ACTIVITY_TIMEZONE = 'America/New_York';
const PROJECT_ACTIVITY_DAYS     = 7;   // how far back the dashboard looks

/**
 * Makes sure the project_activity table exists. Created on first use, so no
 * separate database change is needed on deploy. Call it before starting a
 * transaction: CREATE TABLE would commit an open transaction.
 */
function project_activity_ensure(mysqli $conn): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $conn->query('CREATE TABLE IF NOT EXISTS `project_activity` (
            `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `project_id`   INT UNSIGNED NOT NULL,
            `project_name` VARCHAR(255) NOT NULL DEFAULT \'\',
            `action`       VARCHAR(20)  NOT NULL,
            `field`        VARCHAR(100) NULL DEFAULT NULL,
            `old_value`    TEXT NULL,
            `new_value`    TEXT NULL,
            `user_name`    VARCHAR(255) NOT NULL DEFAULT \'\',
            `created_at`   DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_created_at` (`created_at`),
            KEY `idx_project` (`project_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $ok = true;
    } catch (Throwable $e) {
        error_log('project_activity table: ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

/** Name of the person making the change, for the log. */
function project_activity_user(): string
{
    if (function_exists('current_name')) {
        try { return current_name(); } catch (Throwable $e) {}
    }
    $n = $_SESSION['name'] ?? '';
    return is_string($n) && $n !== '' ? $n : 'Someone';
}

/**
 * Records one thing that happened to a project.
 * $action: created, copied, from_bid, status, renamed, deleted, field.
 * $field is the column's label as people see it (e.g. "Get Contract").
 */
function project_activity_log(mysqli $conn, int $projectId, string $projectName, string $action,
                              ?string $field = null, ?string $old = null, ?string $new = null): void
{
    if ($projectId <= 0 || !project_activity_ensure($conn)) return;
    try {
        $user = project_activity_user();
        $stmt = $conn->prepare('INSERT INTO `project_activity`
            (`project_id`,`project_name`,`action`,`field`,`old_value`,`new_value`,`user_name`,`created_at`)
            VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())');
        $stmt->bind_param('issssss', $projectId, $projectName, $action, $field, $old, $new, $user);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('project_activity log: ' . $e->getMessage());
    }
}

/**
 * Current name and the given columns of some projects, keyed by Project_ID.
 * Used to see what a value was before a save.
 */
function project_activity_snapshot(mysqli $conn, array $projectIds, array $columns): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $projectIds))));
    if (!$ids) return [];
    $cols = array_values(array_unique(array_merge(['Project_ID', 'Project_Name'], $columns)));
    try {
        $sql = 'SELECT `' . implode('`,`', $cols) . '` FROM `Projects` WHERE `Project_ID` IN (' . implode(',', $ids) . ')';
        $out = [];
        $res = $conn->query($sql);
        while ($row = $res->fetch_assoc()) $out[(int)$row['Project_ID']] = $row;
        return $out;
    } catch (Throwable $e) {
        error_log('project_activity snapshot: ' . $e->getMessage());
        return [];
    }
}

/**
 * Logs the cells of a checklist save that actually changed.
 * $before is project_activity_snapshot() taken before the save; $changes is a
 * list of ['project_id', 'column', 'value'] that was written; $labels maps a
 * column to its label.
 */
function project_activity_log_cells(mysqli $conn, array $before, array $changes, array $labels): void
{
    foreach ($changes as $c) {
        $pid = (int)$c['project_id'];
        $col = (string)$c['column'];
        if (!isset($before[$pid]) || !array_key_exists($col, $before[$pid])) continue;
        $old = (string)($before[$pid][$col] ?? '');
        $new = (string)($c['value'] ?? '');
        if ($old === $new) continue;
        $name = (string)($before[$pid]['Project_Name'] ?? '');
        if ($col === 'Status') {
            project_activity_log($conn, $pid, $name, 'status', 'Status', $old, $new);
        } else {
            project_activity_log($conn, $pid, $name, 'field', $labels[$col] ?? str_replace('_', ' ', $col), $old, $new);
        }
    }
}

/** Turns a stored value into something readable (dates as 12/15/2026). */
function project_activity_value(?string $v): string
{
    $v = trim((string)$v);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return (int)$m[2] . '/' . (int)$m[3] . '/' . $m[1];
    if (strlen($v) > 60) $v = rtrim(substr($v, 0, 57)) . '…';
    return $v;
}

/**
 * Activity from the last few days, newest first, grouped by day.
 * Several checklist items filled in on the same project by the same person on
 * the same day are combined into one entry.
 * Returns [['label' => 'Today', 'items' => [...]], ...].
 */
function project_activity_recent(mysqli $conn, int $days = PROJECT_ACTIVITY_DAYS, int $limit = 300): array
{
    if (!project_activity_ensure($conn)) return [];
    $tz = new DateTimeZone(PROJECT_ACTIVITY_TIMEZONE);
    $utc = new DateTimeZone('UTC');
    $today = new DateTimeImmutable('today', $tz);
    $from = $today->modify('-' . ($days - 1) . ' days')->setTimezone($utc)->format('Y-m-d H:i:s');

    $stmt = $conn->prepare('SELECT * FROM `project_activity` WHERE `created_at` >= ?
                            ORDER BY `created_at` DESC, `id` DESC LIMIT ?');
    $stmt->bind_param('si', $from, $limit);
    $stmt->execute();
    $res = $stmt->get_result();

    $items = [];
    $fieldIndex = [];   // "project|user|day" => index in $items
    while ($r = $res->fetch_assoc()) {
        $at = (new DateTimeImmutable($r['created_at'], $utc))->setTimezone($tz);
        $day = $at->format('Y-m-d');
        $base = [
            'project_id' => (int)$r['project_id'],
            'project'    => $r['project_name'] !== '' ? $r['project_name'] : 'Untitled project',
            'user'       => (string)$r['user_name'],
            'at'         => $at,
            'day'        => $day,
        ];
        if ($r['action'] === 'field') {
            $key = $r['project_id'] . '|' . $r['user_name'] . '|' . $day;
            if (isset($fieldIndex[$key])) {
                $i = $fieldIndex[$key];
                // Rows come newest first, so the first value seen for a field is its latest.
                if (!isset($items[$i]['fields'][$r['field']])) {
                    $items[$i]['fields'][$r['field']] = project_activity_value($r['new_value']);
                }
                continue;
            }
            $fieldIndex[$key] = count($items);
            $items[] = $base + ['kind' => 'field', 'fields' => [(string)$r['field'] => project_activity_value($r['new_value'])]];
            continue;
        }
        $items[] = $base + [
            'kind' => (string)$r['action'],
            'old'  => project_activity_value($r['old_value']),
            'new'  => project_activity_value($r['new_value']),
        ];
    }
    $stmt->close();

    $groups = [];
    foreach ($items as $it) {
        $d = $it['day'];
        if (!isset($groups[$d])) {
            $date = new DateTimeImmutable($d, $tz);
            $diff = (int)$today->diff($date)->format('%r%a');
            $label = $diff === 0 ? 'Today' : ($diff === -1 ? 'Yesterday' : $date->format('D, M j'));
            $groups[$d] = ['label' => $label, 'items' => []];
        }
        $groups[$d]['items'][] = $it;
    }
    return array_values($groups);
}
