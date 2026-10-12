<?php
/**
 * Database access helpers.
 *
 * The portal asks "does this table exist?" or "does this column exist?" 98
 * times across 60 files, always as a raw SHOW query whose result is discarded
 * immediately. Two problems with that pattern, both fixed here:
 *
 *   1. SHOW ... LIKE 'user_details' treats _ as a single-character wildcard,
 *      so it also matches userXdetails. These use information_schema with a
 *      bound parameter instead, which is exact and cannot be injected.
 *   2. The answer never changes within a request, so it is cached. A page that
 *      checks the same column inside a loop now pays for one round trip.
 */

if (!function_exists('db')) {

    /** The shared mysqli connection, loading config/config.php if needed. */
    function db(): mysqli
    {
        if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
            return $GLOBALS['conn'];
        }

        // Sets $conn in this function's scope; promote it to globals so every
        // later caller — and partials/permissions.php — finds it.
        require_once dirname(__DIR__) . '/config/config.php';
        if (isset($conn) && $conn instanceof mysqli) {
            $GLOBALS['conn'] = $conn;
            return $conn;
        }

        throw new RuntimeException('No database connection is available.');
    }

    /** True when the connection is up, without throwing. For health checks. */
    function db_available(): bool
    {
        try {
            db();
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Does $table exist in the current schema? Cached for the request.
     */
    function db_table_exists(string $table): bool
    {
        static $cache = [];
        if (array_key_exists($table, $cache)) return $cache[$table];

        $sql = 'SELECT 1 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1';

        return $cache[$table] = db_probe($sql, [$table]);
    }

    /**
     * Does $table.$column exist in the current schema? Cached for the request.
     *
     * Returns false when the table itself is missing, which is what every
     * caller of the old SHOW COLUMNS pattern already assumed.
     */
    function db_column_exists(string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) return $cache[$key];

        $sql = 'SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1';

        return $cache[$key] = db_probe($sql, [$table, $column]);
    }

    /**
     * Shared existence probe. A failure here means the schema could not be
     * read, which callers treat the same as "not present" — the behaviour the
     * hand-written SHOW checks already had via their unchecked results.
     *
     * @param array<int,string> $params
     */
    function db_probe(string $sql, array $params): bool
    {
        try {
            $stmt = db()->prepare($sql);
            if (!$stmt) return false;

            $stmt->bind_param(str_repeat('s', count($params)), ...$params);
            if (!$stmt->execute()) {
                $stmt->close();
                return false;
            }

            $res = $stmt->get_result();
            $found = (bool)($res && $res->num_rows > 0);
            $stmt->close();

            return $found;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Run a SELECT with bound parameters and return every row.
     *
     * @param array<int,scalar|null> $params
     * @return array<int,array<string,mixed>>
     */
    function db_rows(string $sql, array $params = [], string $types = ''): array
    {
        $stmt = db()->prepare($sql);
        if (!$stmt) return [];

        if ($params) {
            $stmt->bind_param($types !== '' ? $types : str_repeat('s', count($params)), ...$params);
        }
        if (!$stmt->execute()) {
            $stmt->close();
            return [];
        }

        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();

        return $rows;
    }

    /**
     * Run a SELECT with bound parameters and return the first row, or null.
     *
     * @param array<int,scalar|null> $params
     * @return array<string,mixed>|null
     */
    function db_row(string $sql, array $params = [], string $types = ''): ?array
    {
        $rows = db_rows($sql, $params, $types);
        return $rows[0] ?? null;
    }
}


