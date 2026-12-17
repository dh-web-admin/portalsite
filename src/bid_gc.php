<?php
/**
 * Bid Tracking: shared rules for the general_contractor (GC) table.
 *
 *  - One winner per project. Every write that marks a GC as the winner goes
 *    through bid_gc_make_winner(), which clears the project's other GCs and
 *    keeps bids.client_winner pointing at the same GC.
 *  - client_win_price is a number (DECIMAL). bid_gc_price_in() cleans what
 *    people type; bid_gc_price_out() shows it the way it was typed (no ".00").
 *  - bid_gc_ensure_schema() upgrades the table once: the price column becomes
 *    DECIMAL, and the project number column gets the same collation as
 *    bids.dhss_project_number so the two can be compared.
 */

/**
 * Clean a typed price. Returns [value, error]:
 *  - not sent (null)        -> [null, null]  (caller keeps the old value)
 *  - blank                  -> ['', null]    (caller stores NULL)
 *  - "$1,250.50"            -> ['1250.50', null]
 *  - anything else          -> [null, 'message']
 */
function bid_gc_price_in($raw): array
{
    if ($raw === null) return [null, null];
    $s = trim((string)$raw);
    if ($s === '') return ['', null];
    $s = str_replace([',', '$', ' '], '', $s);
    if (!preg_match('/^\d{1,12}(\.\d{1,2})?$/', $s)) {
        return [null, 'Client win price must be a number, like 125000 or 125000.50.'];
    }
    return [$s, null];
}

/** "125000.00" -> "125000", "99.50" -> "99.5"; leaves other values alone. */
function bid_gc_price_out($v)
{
    if ($v === null) return null;
    $s = (string)$v;
    if (strpos($s, '.') !== false && preg_match('/^-?\d+\.\d+$/', $s)) {
        $s = rtrim(rtrim($s, '0'), '.');
    }
    return $s;
}

/** Apply bid_gc_price_out to rows fetched from general_contractor (any key case). */
function bid_gc_rows_out(array $rows): array
{
    foreach ($rows as &$r) {
        foreach ($r as $k => $v) {
            if (strtolower($k) === 'client_win_price') $r[$k] = bid_gc_price_out($v);
        }
    }
    unset($r);
    return $rows;
}

/**
 * Make $gcId the only winner of its project, and point the project's bids at it.
 * The project number is read from the GC row itself. Returns the project number.
 */
function bid_gc_make_winner(mysqli $conn, int $gcId): ?string
{
    $st = $conn->prepare('SELECT dhss_project_number FROM general_contractor WHERE id = ? LIMIT 1');
    $st->bind_param('i', $gcId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row) return null;
    $num = (string)$row['dhss_project_number'];

    $st = $conn->prepare('UPDATE general_contractor SET winner = (id = ?) WHERE dhss_project_number = ?');
    $st->bind_param('is', $gcId, $num);
    $st->execute();
    $st->close();

    if (trim($num) !== '') {
        $idText = (string)$gcId;
        $st = $conn->prepare('UPDATE bids SET client_winner = ? WHERE TRIM(dhss_project_number) = TRIM(?)');
        $st->bind_param('ss', $idText, $num);
        $st->execute();
        $st->close();
    }
    return $num;
}

/** No winner for this project: clear the flags and the bids' client_winner. */
function bid_gc_clear_winner(mysqli $conn, string $projectNumber): void
{
    if (trim($projectNumber) === '') return;
    $st = $conn->prepare('UPDATE general_contractor SET winner = 0 WHERE dhss_project_number = ?');
    $st->bind_param('s', $projectNumber);
    $st->execute();
    $st->close();
    $st = $conn->prepare('UPDATE bids SET client_winner = NULL WHERE TRIM(dhss_project_number) = TRIM(?)');
    $st->bind_param('s', $projectNumber);
    $st->execute();
    $st->close();
}

/** Name of the project's winning GC, or '' (used for the win email and checklist). */
function bid_gc_winner_name(mysqli $conn, string $projectNumber): string
{
    if (trim($projectNumber) === '') return '';
    $st = $conn->prepare('SELECT COALESCE(NULLIF(general_contractor, \'\'), general_contractor_name) AS name FROM general_contractor WHERE dhss_project_number = ? AND winner = 1 ORDER BY id LIMIT 1');
    $st->bind_param('s', $projectNumber);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? (string)$row['name'] : '';
}

/**
 * One-time table upgrade. Cheap to call on every page load: it only reads
 * information_schema unless something needs changing. Failures are logged,
 * never shown, so the page still loads.
 */
function bid_gc_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = [];
        $res = $conn->query("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLLATION_NAME, IS_NULLABLE, COLUMN_TYPE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND ((TABLE_NAME = 'general_contractor' AND COLUMN_NAME IN ('client_win_price', 'dhss_project_number'))
                OR (TABLE_NAME = 'bids' AND COLUMN_NAME = 'dhss_project_number'))");
        while ($r = $res->fetch_assoc()) {
            $cols[$r['TABLE_NAME'] . '.' . strtolower($r['COLUMN_NAME'])] = $r;
        }
        $price = $cols['general_contractor.client_win_price'] ?? null;
        $gcNum = $cols['general_contractor.dhss_project_number'] ?? null;
        $bidNum = $cols['bids.dhss_project_number'] ?? null;

        // 1. client_win_price: text -> DECIMAL(14,2). Blank becomes NULL; "$1,250" becomes 1250.
        if ($price && strtolower($price['DATA_TYPE']) !== 'decimal') {
            $conn->query("UPDATE general_contractor SET client_win_price = NULL WHERE client_win_price IS NOT NULL AND TRIM(client_win_price) = ''");
            $conn->query("UPDATE general_contractor SET client_win_price = REPLACE(REPLACE(REPLACE(TRIM(client_win_price), ',', ''), '$', ''), ' ', '') WHERE client_win_price IS NOT NULL");
            $bad = (int)$conn->query("SELECT COUNT(*) FROM general_contractor WHERE client_win_price IS NOT NULL AND client_win_price NOT REGEXP '^[0-9]{1,12}(\\\\.[0-9]{1,2})?$'")->fetch_row()[0];
            if ($bad > 0) {
                // Do not guess: leave the column as text until those rows are fixed by hand.
                error_log("bid_gc_ensure_schema: $bad client_win_price values are not numbers; column left as text");
            } else {
                $conn->query('ALTER TABLE general_contractor MODIFY client_win_price DECIMAL(14,2) NULL DEFAULT NULL');
                error_log('bid_gc_ensure_schema: client_win_price is now DECIMAL(14,2)');
            }
        }

        // 2. Same collation for both project number columns.
        if ($gcNum && $bidNum && $bidNum['COLLATION_NAME'] && $gcNum['COLLATION_NAME'] !== $bidNum['COLLATION_NAME']) {
            $coll = preg_replace('/[^a-z0-9_]/i', '', $bidNum['COLLATION_NAME']);
            $type = preg_replace('/[^a-z0-9(),]/i', '', $gcNum['COLUMN_TYPE']);
            $null = $gcNum['IS_NULLABLE'] === 'YES' ? 'NULL DEFAULT NULL' : 'NOT NULL';
            $name = preg_replace('/[^a-z0-9_]/i', '', $gcNum['COLUMN_NAME']);
            $conn->query("ALTER TABLE general_contractor MODIFY `$name` $type CHARACTER SET utf8mb4 COLLATE $coll $null");
            error_log("bid_gc_ensure_schema: general_contractor.$name collation is now $coll");
        }
    } catch (Throwable $e) {
        error_log('bid_gc_ensure_schema: ' . $e->getMessage());
    }
}

/**
 * A project number has gone (no bid uses it any more): delete its GC rows and
 * take the number out of every directory contact's past_projects list. The
 * contacts themselves stay in the clients table. Runs inside the caller's
 * transaction; throws on a database error. Returns [gcs_deleted, clients_unlinked].
 */
function bid_gc_unlink_project(mysqli $conn, string $projectNumber): array
{
    $num = trim($projectNumber);
    if ($num === '') return [0, 0];

    $del = $conn->prepare('DELETE FROM general_contractor WHERE TRIM(dhss_project_number) = ?');
    $del->bind_param('s', $num);
    $del->execute();
    $gcsDeleted = $del->affected_rows;
    $del->close();

    $unlinked = 0;
    $like = '%' . $num . '%';
    $find = $conn->prepare('SELECT client_id, past_projects FROM clients WHERE past_projects LIKE ?');
    $find->bind_param('s', $like);
    $find->execute();
    $rows = $find->get_result()->fetch_all(MYSQLI_ASSOC);
    $find->close();

    $upd = $conn->prepare('UPDATE clients SET past_projects = ? WHERE client_id = ?');
    foreach ($rows as $r) {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string)$r['past_projects'])), 'strlen'));
        $kept = array_values(array_filter($parts, function ($p) use ($num) { return strcasecmp($p, $num) !== 0; }));
        if (count($kept) === count($parts)) continue; // only a partial match, e.g. 2600151
        $new = $kept ? implode(', ', $kept) : null;
        $id = (int)$r['client_id'];
        $upd->bind_param('si', $new, $id);
        $upd->execute();
        $unlinked++;
    }
    $upd->close();

    return [$gcsDeleted, $unlinked];
}
