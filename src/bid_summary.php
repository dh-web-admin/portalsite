<?php
/**
 * Bid summary: the bids coming due and the recent wins.
 *
 * One source for the daily bid summary email (api/send_daily_bid_summaries.php)
 * and the Bid Summary section of the dashboard, so the two always agree.
 *
 * "Today" is the date in the company's timezone, not the server's (Railway
 * runs in UTC, which would be tomorrow already after 8 pm in Ohio).
 */

const BID_SUMMARY_TIMEZONE = 'America/New_York';
const BID_SUMMARY_DAYS     = 6;  // today + the next 5 days, as in the email
const BID_SUMMARY_WIN_DAYS = 7;  // how long a win stays in the summary

/** Today's date in the company's timezone. */
function bid_summary_today(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone(BID_SUMMARY_TIMEZONE));
}

/** 'Won', ' won ', 'WON!' -> 'won'. The status column is free text. */
function bid_summary_status_key($status): string
{
    return preg_replace('/[^a-z0-9]/', '', strtolower((string)$status));
}

/**
 * Makes sure bids has a won_at column (when the bid was switched to Won).
 * Added on first use, so no separate database change is needed on deploy.
 */
function bid_summary_ensure_won_at(mysqli $conn): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $res = $conn->query("SHOW COLUMNS FROM `bids` LIKE 'won_at'");
        if ($res && $res->num_rows === 0) {
            $conn->query('ALTER TABLE `bids` ADD COLUMN `won_at` DATETIME NULL DEFAULT NULL');
        }
        $ok = true;
    } catch (Throwable $e) {
        error_log('bid_summary won_at column: ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

/**
 * Records when a bid became Won (and forgets it if it stops being Won).
 * Call after a bid's status was saved, with its status before and after.
 */
function bid_summary_record_status_change(mysqli $conn, int $bidId, $before, $after): void
{
    $was = bid_summary_status_key($before) === 'won';
    $is  = bid_summary_status_key($after) === 'won';
    if ($was === $is || !bid_summary_ensure_won_at($conn)) return;
    try {
        $sql = $is
            ? 'UPDATE `bids` SET `won_at` = UTC_TIMESTAMP() WHERE `bid_id` = ? LIMIT 1'
            : 'UPDATE `bids` SET `won_at` = NULL WHERE `bid_id` = ? LIMIT 1';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $bidId);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('bid_summary record won: ' . $e->getMessage());
    }
}

/** The general contractor's name: client_winner holds either a name or a general_contractor id. */
function bid_summary_gc_name(mysqli $conn, array $bid): string
{
    static $cache = [];
    $cw = trim((string)($bid['client_winner'] ?? ''));
    if ($cw === '' || !ctype_digit($cw)) return $cw;
    if (!array_key_exists($cw, $cache)) {
        $cache[$cw] = '';
        try {
            $id = (int)$cw;
            $stmt = $conn->prepare('SELECT COALESCE(general_contractor, general_contractor_name) AS name FROM general_contractor WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $cache[$cw] = (string)($row['name'] ?? '');
        } catch (Throwable $e) {
            error_log('bid_summary gc name: ' . $e->getMessage());
        }
    }
    return $cache[$cw];
}

/** One bid as the summary shows it. */
function bid_summary_item(mysqli $conn, array $bid): array
{
    $address = array_values(array_filter(array_map('trim', [
        (string)($bid['project_address'] ?? ''),
        (string)($bid['project_city'] ?? ''),
        (string)($bid['project_county'] ?? ''),
        (string)($bid['project_state'] ?? ''),
    ]), 'strlen'));
    $place = array_values(array_filter(array_map('trim', [
        (string)($bid['project_city'] ?? ''),
        (string)($bid['project_state'] ?? ''),
    ]), 'strlen'));
    return [
        'bid_id'   => (int)($bid['bid_id'] ?? 0),
        'project'  => trim((string)($bid['project_name'] ?? '')),
        'number'   => trim((string)($bid['dhss_project_number'] ?? '')),
        'bid_date' => $bid['bid_date'] ? substr((string)$bid['bid_date'], 0, 10) : '',
        'address'  => implode(', ', $address),
        'place'    => implode(', ', $place),
        'gc'       => bid_summary_gc_name($conn, $bid),
        'status'   => trim((string)($bid['status'] ?? '')),
        'won_at'   => $bid['won_at'] ?? null,
    ];
}

/**
 * Bids due from today through the next 5 days, the same window as the email.
 * Returns ['today' => [...], 'tomorrow' => [...], 'later' => [...], 'dates' => [...]].
 * Every bid due on a day is included, not just the first.
 */
function bid_summary_upcoming(mysqli $conn, ?DateTimeImmutable $today = null): array
{
    $today = $today ?? bid_summary_today();
    $dates = [];
    for ($i = 0; $i < BID_SUMMARY_DAYS; $i++) {
        $dates[] = $today->modify("+$i day")->format('Y-m-d');
    }
    $out = ['today' => [], 'tomorrow' => [], 'later' => [], 'dates' => $dates];

    $first = $dates[0];
    $last  = $dates[BID_SUMMARY_DAYS - 1];
    $stmt = $conn->prepare('SELECT * FROM `bids` WHERE `bid_date` BETWEEN ? AND ? ORDER BY `bid_date` ASC, `project_name` ASC');
    $stmt->bind_param('ss', $first, $last);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $item = bid_summary_item($conn, $row);
        if ($item['bid_date'] === $dates[0])      $out['today'][] = $item;
        elseif ($item['bid_date'] === $dates[1])  $out['tomorrow'][] = $item;
        else                                      $out['later'][] = $item;
    }
    $stmt->close();
    return $out;
}

/** Bids switched to Won in the last BID_SUMMARY_WIN_DAYS days, newest first. */
function bid_summary_recent_wins(mysqli $conn, int $days = BID_SUMMARY_WIN_DAYS): array
{
    if (!bid_summary_ensure_won_at($conn)) return [];
    $wins = [];
    try {
        $stmt = $conn->prepare('SELECT * FROM `bids` WHERE `won_at` >= UTC_TIMESTAMP() - INTERVAL ? DAY ORDER BY `won_at` DESC');
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            if (bid_summary_status_key($row['status'] ?? '') !== 'won') continue;
            $wins[] = bid_summary_item($conn, $row);
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log('bid_summary recent wins: ' . $e->getMessage());
    }
    return $wins;
}

/** 2026-12-17 -> "Thu, Dec 17". */
function bid_summary_day_label(string $ymd): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $d ? $d->format('D, M j') : $ymd;
}
