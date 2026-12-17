<?php
/**
 * The shared equipment catalog: every filter, fluid, tire and part is saved
 * once, and trucks point to it.
 *
 *   eq_items   one row per real item. kind = filter | fluid | tire | part.
 *              item_key is how two entries are recognised as the same item
 *              (see eqc_item_key()); unique per kind. equiv_group joins items
 *              that can replace each other (Cat 1R-0749 = Baldwin BF7587).
 *
 * The trucks keep their own rows, which hold what differs per truck (position,
 * hours, filter life, last change, capacity, quantity):
 *
 *   filter_info.item_id            the filter (make_1 / part_number_1)
 *   equipment_oil_parts.item_id    the fluid  (fluid_type / weight / mfg)
 *   tire_info.steer_item_id        the steer tire (make / model / size)
 *   tire_info.drive_item_id        the drive tire
 *   equipment_parts.item_id        the part   (part_name / nsn_number)
 *
 * Those rows also keep their copy of the item's text (make_1, part_number_1,
 * ...), so the cheat sheets, change reports and dashboard keep reading them
 * as before. The copies are rewritten whenever the item changes
 * (eqc_sync_copies()), so the catalog is the one place that decides them.
 *
 * Editing an item changes it on every truck that uses it. Pages ask first
 * when it is used on more than one truck; "only this truck" links that truck
 * to another item instead (found or created by eqc_find_or_create()).
 */

const EQC_SCHEMA_VERSION = '1';
const EQC_KINDS = ['filter', 'fluid', 'tire', 'part'];
const EQC_FIELDS = ['name', 'brand', 'part_number', 'model', 'size', 'fluid_type', 'weight', 'nsn', 'other_numbers',
    'link', 'description', 'notes', 'supplier', 'supplier_contact', 'supplier_phone', 'supplier_email',
    'supplier_address', 'supplier_price', 'supplier_link'];
/** The fields that make an item what it is, per kind (the rest are details). */
const EQC_IDENTITY = [
    'filter' => ['brand', 'part_number'],
    'fluid'  => ['fluid_type', 'weight', 'brand'],
    'tire'   => ['brand', 'model', 'size'],
    'part'   => ['name', 'brand', 'part_number'],
];

/**
 * Where trucks use items: the table, its key, the link column, and which of
 * the row's columns are copies of item fields (item field => row column).
 */
function eqc_usages(): array
{
    return [
        'filter'     => ['table' => 'filter_info', 'pk' => 'filter_id', 'col' => 'item_id', 'kind' => 'filter',
                         'copy' => ['brand' => 'make_1', 'part_number' => 'part_number_1'], 'label' => 'filter_name'],
        'fluid'      => ['table' => 'equipment_oil_parts', 'pk' => 'id', 'col' => 'item_id', 'kind' => 'fluid',
                         'copy' => ['fluid_type' => 'fluid_type', 'weight' => 'weight', 'brand' => 'mfg'], 'label' => 'part'],
        'tire_steer' => ['table' => 'tire_info', 'pk' => 'tire_id', 'col' => 'steer_item_id', 'kind' => 'tire',
                         'copy' => ['brand' => 'steer_tire_make', 'model' => 'steer_tire_model', 'size' => 'steer_tire_size'], 'label' => null],
        'tire_drive' => ['table' => 'tire_info', 'pk' => 'tire_id', 'col' => 'drive_item_id', 'kind' => 'tire',
                         'copy' => ['brand' => 'drive_tire_make', 'model' => 'drive_tire_model', 'size' => 'drive_tire_size'], 'label' => null],
        'part'       => ['table' => 'equipment_parts', 'pk' => 'id', 'col' => 'item_id', 'kind' => 'part',
                         'copy' => ['name' => 'part_name', 'nsn' => 'nsn_number'], 'label' => null],
    ];
}

// ---------------------------------------------------------------- small helpers

function eqc_clean($v): ?string
{
    if ($v === null) return null;
    $s = trim(preg_replace('/\s+/u', ' ', (string)$v));
    return $s === '' ? null : $s;
}

/** "Chevron / Delo" -> "chevrondelo": letters and digits only, for comparing. */
function eqc_k(?string $s): string
{
    return preg_replace('/[^a-z0-9]+/', '', strtolower((string)$s));
}

/** A part number for comparing: "1R-0716" = "1r0716"; a quantity note like "(qty.2)" is ignored. */
function eqc_pn_key(?string $s): string
{
    $s = preg_replace('/\(\s*qty[^)]*\)|\bqty\.?\s*\d+/i', '', (string)$s);
    return eqc_k($s);
}

/** How two entries of a kind are recognised as the same item; null when there is nothing to go on. */
function eqc_item_key(string $kind, array $f): ?string
{
    $g = fn($k) => eqc_k($f[$k] ?? null);
    switch ($kind) {
        case 'filter':
            $pn = eqc_pn_key($f['part_number'] ?? null);
            return $pn === '' ? null : $g('brand') . '|' . $pn;
        case 'part':
            $pn = eqc_pn_key($f['part_number'] ?? null);
            if ($pn !== '') return $g('brand') . '|' . $pn;
            return $g('name') === '' ? null : 'n|' . $g('name') . '|' . $g('brand');
        case 'tire':
            $key = $g('brand') . '|' . $g('model') . '|' . $g('size');
            return $key === '||' ? null : $key;
        case 'fluid':
            $key = $g('fluid_type') . '|' . $g('weight') . '|' . $g('brand');
            return $key === '||' ? null : $key;
    }
    return null;
}

/** "Fuel Filter 1 (Qty 2)" -> "Fuel Filter": a filter's position names what it is. */
function eqc_name_from_position(?string $s): ?string
{
    $s = preg_replace('/\(\s*qty[^)]*\)/i', '', (string)$s);
    $s = preg_replace('/\s+\d+\s*$/', '', trim($s));
    return eqc_clean($s);
}

function eqc_q(mysqli $conn, string $sql, array $params = []): mysqli_stmt
{
    $st = $conn->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        $st->bind_param($types, ...$params);
    }
    $st->execute();
    return $st;
}

function eqc_rows(mysqli $conn, string $sql, array $params = []): array
{
    $st = eqc_q($conn, $sql, $params);
    $res = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $st->close();
    return $rows;
}

function eqc_row(mysqli $conn, string $sql, array $params = []): ?array
{
    return eqc_rows($conn, $sql, $params)[0] ?? null;
}

function eqc_has_column(mysqli $conn, string $table, string $col): bool
{
    $res = $conn->query("SHOW COLUMNS FROM `$table` LIKE '" . $conn->real_escape_string($col) . "'");
    return $res && $res->num_rows > 0;
}

function eqc_has_table(mysqli $conn, string $table): bool
{
    $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $res && $res->num_rows > 0;
}

// ---------------------------------------------------------------- setup

/**
 * Creates the catalog and links the trucks' existing rows to it, once.
 * Returns false when another request is doing that right now.
 */
function eqc_ensure(mysqli $conn): bool
{
    static $ready = false;
    if ($ready) return true;
    try {
        if (eqc_has_table($conn, 'eq_meta')) {
            $v = eqc_row($conn, "SELECT v FROM eq_meta WHERE k = 'schema_version'");
            if ($v && $v['v'] === EQC_SCHEMA_VERSION) return $ready = true;
        }
    } catch (Throwable $e) { /* not there yet */ }

    $got = (int)($conn->query("SELECT GET_LOCK('portal_eq_catalog_migrate', 0)")->fetch_row()[0] ?? 0);
    if ($got !== 1) return false;
    try {
        eqc_create_tables($conn);
        $v = eqc_row($conn, "SELECT v FROM eq_meta WHERE k = 'schema_version'");
        if (!$v || $v['v'] !== EQC_SCHEMA_VERSION) {
            eqc_backfill($conn);
            eqc_q($conn, "INSERT INTO eq_meta (k, v) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [EQC_SCHEMA_VERSION])->close();
            // Parts suppliers reach the client directory from the catalog now.
            require_once __DIR__ . '/../../src/directory.php';
            directory_after_save($conn, 'part');
        }
        return $ready = true;
    } finally {
        $conn->query("SELECT RELEASE_LOCK('portal_eq_catalog_migrate')");
    }
}

function eqc_create_tables(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS eq_meta (k VARCHAR(64) NOT NULL PRIMARY KEY, v VARCHAR(255) NULL)
                  ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS eq_items (
        item_id INT AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(10) NOT NULL,
        item_key VARCHAR(255) NOT NULL,
        name VARCHAR(255) NULL,
        brand VARCHAR(255) NULL,
        part_number VARCHAR(255) NULL,
        model VARCHAR(255) NULL,
        size VARCHAR(100) NULL,
        fluid_type VARCHAR(255) NULL,
        weight VARCHAR(100) NULL,
        nsn VARCHAR(64) NULL,
        other_numbers VARCHAR(255) NULL,
        link VARCHAR(500) NULL,
        description TEXT NULL,
        notes TEXT NULL,
        supplier VARCHAR(255) NULL,
        supplier_contact VARCHAR(255) NULL,
        supplier_phone VARCHAR(255) NULL,
        supplier_email VARCHAR(255) NULL,
        supplier_address TEXT NULL,
        supplier_price DECIMAL(10,2) NULL,
        supplier_link VARCHAR(500) NULL,
        equiv_group INT NULL,
        needs_review TINYINT(1) NOT NULL DEFAULT 0,
        created_by VARCHAR(255) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_kind_key (kind, item_key),
        KEY idx_group (equiv_group),
        KEY idx_kind_pn (kind, part_number)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Link columns on the trucks' own rows (tables that exist).
    foreach (eqc_usages() as $u) {
        if (!eqc_has_table($conn, $u['table']) || eqc_has_column($conn, $u['table'], $u['col'])) continue;
        $conn->query("ALTER TABLE `{$u['table']}` ADD COLUMN `{$u['col']}` INT NULL, ADD KEY `idx_{$u['col']}` (`{$u['col']}`)");
    }
}

// ---------------------------------------------------------------- items

/** The item fields in $in, cleaned; only known fields. */
function eqc_fields(array $in): array
{
    $out = [];
    foreach (EQC_FIELDS as $f) {
        if (!array_key_exists($f, $in)) continue;
        $v = eqc_clean($in[$f]);
        if ($f === 'supplier_price' && $v !== null) $v = is_numeric(str_replace([',', '$'], '', $v)) ? (string)(float)str_replace([',', '$'], '', $v) : null;
        $out[$f] = $v;
    }
    return $out;
}

/**
 * The item of this kind with these fields: the existing one (its empty
 * details filled from $fields) or a new one. Null when $fields name nothing.
 */
function eqc_find_or_create(mysqli $conn, string $kind, array $fields, ?string $by = null): ?int
{
    $fields = eqc_fields($fields);
    $key = eqc_item_key($kind, $fields);
    if ($key === null) return null;
    $have = eqc_row($conn, 'SELECT * FROM eq_items WHERE kind = ? AND item_key = ?', [$kind, $key]);
    if ($have) {
        $set = []; $params = [];
        foreach ($fields as $f => $v) {
            if ($v === null || eqc_clean($have[$f] ?? null) !== null) continue;
            $set[] = "`$f` = ?"; $params[] = $v;
        }
        if ($set) { $params[] = (int)$have['item_id']; eqc_q($conn, 'UPDATE eq_items SET ' . implode(', ', $set) . ' WHERE item_id = ?', $params)->close(); }
        return (int)$have['item_id'];
    }
    $cols = ['kind', 'item_key', 'created_by']; $vals = [$kind, $key, $by];
    foreach ($fields as $f => $v) { if ($v !== null) { $cols[] = "`$f`"; $vals[] = $v; } }
    // ON DUPLICATE: two saves creating the same item at once get the same row.
    eqc_q($conn, 'INSERT INTO eq_items (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')
                  ON DUPLICATE KEY UPDATE item_id = LAST_INSERT_ID(item_id)', $vals)->close();
    return (int)$conn->insert_id;
}

function eqc_item(mysqli $conn, int $itemId): ?array
{
    return eqc_row($conn, 'SELECT * FROM eq_items WHERE item_id = ?', [$itemId]);
}

/**
 * Changes an item for every truck that uses it. When the new identity is
 * already another item's, nothing changes and that item's id comes back as
 * 'same_as' (the caller then links its row to it). Returns
 * ['ok' => bool, 'same_as' => ?int, 'trucks' => int].
 */
function eqc_update_item(mysqli $conn, int $itemId, array $fields): array
{
    $item = eqc_item($conn, $itemId);
    if (!$item) return ['ok' => false, 'same_as' => null, 'trucks' => 0];
    $fields = eqc_fields($fields);
    $merged = array_merge($item, $fields);
    $key = eqc_item_key($item['kind'], $merged);
    if ($key === null) return ['ok' => false, 'same_as' => null, 'trucks' => 0];
    if ($key !== $item['item_key']) {
        $other = eqc_row($conn, 'SELECT item_id FROM eq_items WHERE kind = ? AND item_key = ? AND item_id <> ?', [$item['kind'], $key, $itemId]);
        if ($other) return ['ok' => false, 'same_as' => (int)$other['item_id'], 'trucks' => 0];
    }
    $set = ['item_key = ?']; $params = [$key];
    foreach ($fields as $f => $v) { $set[] = "`$f` = ?"; $params[] = $v; }
    $params[] = $itemId;
    eqc_q($conn, 'UPDATE eq_items SET ' . implode(', ', $set) . ' WHERE item_id = ?', $params)->close();
    eqc_sync_copies($conn, $itemId);
    return ['ok' => true, 'same_as' => null, 'trucks' => count(eqc_trucks_using($conn, $itemId))];
}

/** Rewrites every truck row's copy of this item's text. */
function eqc_sync_copies(mysqli $conn, int $itemId, ?string $onlyUsage = null, ?int $onlyRow = null): void
{
    $item = eqc_item($conn, $itemId);
    if (!$item) return;
    foreach (eqc_usages() as $name => $u) {
        if ($u['kind'] !== $item['kind'] || ($onlyUsage !== null && $onlyUsage !== $name)) continue;
        if (!eqc_has_table($conn, $u['table'])) continue;
        $set = []; $params = [];
        foreach ($u['copy'] as $f => $col) {
            // A part with no name or NSN in the catalog keeps the truck's own.
            if ($item[$f] === null && ($f === 'nsn' || $f === 'name')) continue;
            $set[] = "`$col` = ?"; $params[] = $item[$f] ?? '';
        }
        if (!$set) continue;
        $sql = "UPDATE `{$u['table']}` SET " . implode(', ', $set) . " WHERE `{$u['col']}` = ?";
        $params[] = $itemId;
        if ($onlyRow !== null) { $sql .= " AND `{$u['pk']}` = ?"; $params[] = $onlyRow; }
        eqc_q($conn, $sql, $params)->close();
    }
}

/** The ids of the trucks using an item (deleted trucks left out). */
function eqc_trucks_using(mysqli $conn, int $itemId): array
{
    return array_keys(eqc_usage_counts($conn, [$itemId])[$itemId] ?? []);
}

/** item_id => [equipment_id => true] for the given items (all when null). */
function eqc_usage_counts(mysqli $conn, ?array $itemIds = null): array
{
    $out = [];
    if ($itemIds !== null) {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
        if (!$itemIds) return [];
    }
    foreach (eqc_usages() as $u) {
        if (!eqc_has_table($conn, $u['table'])) continue;
        $sql = "SELECT t.`{$u['col']}` AS item_id, t.equipment_id FROM `{$u['table']}` t
                JOIN equipments e ON e.equipment_id = t.equipment_id WHERE t.`{$u['col']}` IS NOT NULL";
        if ($itemIds !== null) $sql .= " AND t.`{$u['col']}` IN (" . implode(',', $itemIds) . ')';
        foreach ($conn->query($sql) as $r) $out[(int)$r['item_id']][(int)$r['equipment_id']] = true;
    }
    return $out;
}

/** Marks two items as interchangeable (and everything already interchangeable with either). */
function eqc_join_equivalent(mysqli $conn, int $a, int $b): void
{
    if ($a === $b || $a <= 0 || $b <= 0) return;
    $ia = eqc_item($conn, $a); $ib = eqc_item($conn, $b);
    if (!$ia || !$ib || $ia['kind'] !== $ib['kind']) return;
    $ga = $ia['equiv_group'] !== null ? (int)$ia['equiv_group'] : $a;
    $gb = $ib['equiv_group'] !== null ? (int)$ib['equiv_group'] : $b;
    $g = min($ga, $gb);
    eqc_q($conn, 'UPDATE eq_items SET equiv_group = ? WHERE item_id IN (?, ?) OR equiv_group IN (?, ?)', [$g, $a, $b, $ga, $gb])->close();
}

/** Takes an item out of its group of equivalents. */
function eqc_leave_equivalents(mysqli $conn, int $itemId): void
{
    $item = eqc_item($conn, $itemId);
    if (!$item || $item['equiv_group'] === null) return;
    $g = (int)$item['equiv_group'];
    eqc_q($conn, 'UPDATE eq_items SET equiv_group = NULL WHERE item_id = ?', [$itemId])->close();
    // The group is named after its smallest member; a group of one is no group.
    $rest = eqc_rows($conn, 'SELECT item_id FROM eq_items WHERE equiv_group = ? ORDER BY item_id', [$g]);
    if (count($rest) <= 1) {
        eqc_q($conn, 'UPDATE eq_items SET equiv_group = NULL WHERE equiv_group = ?', [$g])->close();
    } elseif ((int)$rest[0]['item_id'] !== $g) {
        eqc_q($conn, 'UPDATE eq_items SET equiv_group = ? WHERE equiv_group = ?', [(int)$rest[0]['item_id'], $g])->close();
    }
}

/** item_id => [equivalent items] for the given items. */
function eqc_equivalents(mysqli $conn, array $itemIds): array
{
    $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
    if (!$itemIds) return [];
    $in = implode(',', $itemIds);
    $out = [];
    foreach ($conn->query("SELECT a.item_id AS for_id, b.item_id, b.brand, b.part_number, b.name
                             FROM eq_items a JOIN eq_items b ON b.equiv_group = a.equiv_group AND b.item_id <> a.item_id
                            WHERE a.item_id IN ($in) ORDER BY b.brand, b.part_number") as $r) {
        $out[(int)$r['for_id']][] = ['item_id' => (int)$r['item_id'], 'brand' => $r['brand'], 'part_number' => $r['part_number'], 'name' => $r['name']];
    }
    return $out;
}

// ---------------------------------------------------------------- linking a truck's row

/**
 * After a page saves a truck's row: links it to its catalog item.
 *
 *   $usage   'filter' | 'fluid' | 'tire_steer' | 'tire_drive' | 'part'
 *   $fields  the item fields as entered (defaults to the row's own copies)
 *   $itemId  the item the row was showing or the one picked from the list
 *   $mode    'all': the entered fields are an edit of $itemId, for every truck
 *            'this' (default): this row only. If the fields still describe
 *            $itemId it stays linked; otherwise it is linked to the item
 *            they describe (found or created).
 *
 * Returns ['item_id' => ?int, 'trucks' => int (trucks sharing it),
 *          'changed_all' => bool, 'same_as' => bool (the edit matched another
 *          item, so this row was linked to that one instead)].
 */
function eqc_link_row(mysqli $conn, string $usage, int $rowId, ?array $fields = null, ?int $itemId = null, string $mode = 'this', ?string $by = null): array
{
    $u = eqc_usages()[$usage] ?? null;
    if (!$u) throw new InvalidArgumentException("Unknown usage $usage");
    $row = eqc_row($conn, "SELECT * FROM `{$u['table']}` WHERE `{$u['pk']}` = ?", [$rowId]);
    if (!$row) return ['item_id' => null, 'trucks' => 0, 'changed_all' => false, 'same_as' => false];
    if ($fields === null) {
        $fields = [];
        foreach ($u['copy'] as $f => $col) $fields[$f] = $row[$col] ?? null;
    }
    $fields = eqc_fields($fields);
    // A new filter is named after the position it was first entered for ("Fuel Filter").
    $createFields = $fields;
    if ($u['kind'] === 'filter' && !isset($createFields['name']) && !empty($u['label'])) $createFields['name'] = eqc_name_from_position($row[$u['label']] ?? null);

    $item = $itemId ? eqc_item($conn, $itemId) : null;
    if ($item && $item['kind'] !== $u['kind']) $item = null;
    $out = ['item_id' => null, 'trucks' => 0, 'changed_all' => false, 'same_as' => false];
    $key = eqc_item_key($u['kind'], $fields);

    if ($key === null) {
        // The row names nothing now (e.g. an emptied filter slot): no item.
        $target = null;
    } elseif ($item && $key === $item['item_key']) {
        // Still the same item: keep it, and fill its empty details.
        $target = (int)$item['item_id'];
        eqc_find_or_create($conn, $u['kind'], $fields, $by);
    } elseif ($item && $mode === 'all') {
        $res = eqc_update_item($conn, (int)$item['item_id'], $fields);
        if ($res['ok']) { $target = (int)$item['item_id']; $out['changed_all'] = true; }
        else { $target = $res['same_as'] ?? eqc_find_or_create($conn, $u['kind'], $createFields, $by); $out['same_as'] = $res['same_as'] !== null; }
    } else {
        $target = eqc_find_or_create($conn, $u['kind'], $createFields, $by);
    }

    eqc_q($conn, "UPDATE `{$u['table']}` SET `{$u['col']}` = ? WHERE `{$u['pk']}` = ?", [$target, $rowId])->close();
    if ($target !== null) {
        if ($out['changed_all']) eqc_sync_copies($conn, $target);
        else eqc_sync_copies($conn, $target, $usage, $rowId);
        $out['trucks'] = count(eqc_trucks_using($conn, $target));
    }
    $out['item_id'] = $target;
    return $out;
}

/** For pages: eqc_link_row() that never throws (the page's own save already happened). */
function eqc_after_save(mysqli $conn, string $usage, int $rowId, ?array $fields = null, $itemId = null, $mode = 'this'): array
{
    try {
        if (!eqc_ensure($conn)) return ['item_id' => null, 'trucks' => 0, 'changed_all' => false, 'same_as' => false];
        $by = function_exists('current_email') ? current_email() : ($_SESSION['email'] ?? null);
        $itemId = is_numeric($itemId) && (int)$itemId > 0 ? (int)$itemId : null;
        return eqc_link_row($conn, $usage, $rowId, $fields, $itemId, $mode === 'all' ? 'all' : 'this', $by);
    } catch (Throwable $e) {
        error_log("eqc_after_save($usage, $rowId): " . $e->getMessage());
        return ['item_id' => null, 'trucks' => 0, 'changed_all' => false, 'same_as' => false];
    }
}

// ---------------------------------------------------------------- search

/**
 * Items of a kind matching $q (part number, brand, name, model, size, fluid
 * type), best first, with how many trucks use each and their equivalents.
 */
function eqc_search(mysqli $conn, string $kind, string $q, int $limit = 12): array
{
    $limit = max(1, min(50, $limit));
    $k = eqc_k($q);
    if (!in_array($kind, EQC_KINDS, true) || strlen($k) < 2) return [];
    // Every word somewhere in the item's text, or the part number typed with or without dashes.
    $words = array_values(array_filter(preg_split('/\s+/', strtolower(trim($q))), fn($w) => eqc_k($w) !== ''));
    $hay = "LOWER(CONCAT_WS(' ', i.name, i.brand, i.part_number, i.model, i.size, i.fluid_type, i.weight, i.other_numbers, i.nsn))";
    $pn = "REPLACE(REPLACE(REPLACE(REPLACE(LOWER(IFNULL(i.part_number,'')), '-', ''), ' ', ''), '.', ''), '/', '')";
    $wordSql = implode(' AND ', array_fill(0, count($words), "$hay LIKE ?"));
    $params = [$k, $k . '%', $kind];
    foreach ($words as $w) $params[] = '%' . $w . '%';
    $params[] = '%' . $k . '%';
    $params[] = min(150, $limit * 4);
    $rows = eqc_rows($conn,
        "SELECT i.*, (CASE WHEN $pn = ? THEN 0 WHEN $pn LIKE ? THEN 1 ELSE 2 END) AS rank_
           FROM eq_items i
          WHERE i.kind = ? AND (($wordSql) OR $pn LIKE ?)
          ORDER BY rank_, i.brand, i.part_number, i.name, i.model
          LIMIT ?",
        $params);
    // Within a rank, what trucks actually have comes first.
    $items = eqc_describe($conn, $rows);
    $order = array_keys($items);
    usort($order, fn($a, $b) => [(int)$rows[$a]['rank_'], -$items[$a]['trucks'], $a] <=> [(int)$rows[$b]['rank_'], -$items[$b]['trucks'], $b]);
    return array_slice(array_map(fn($i) => $items[$i], $order), 0, $limit);
}

/** Adds 'trucks' (how many use it) and 'equivalents' to item rows. */
function eqc_describe(mysqli $conn, array $rows): array
{
    $ids = array_map(fn($r) => (int)$r['item_id'], $rows);
    $usage = eqc_usage_counts($conn, $ids);
    $eq = eqc_equivalents($conn, $ids);
    $out = [];
    foreach ($rows as $r) {
        $id = (int)$r['item_id'];
        $item = ['item_id' => $id, 'kind' => $r['kind']];
        foreach (EQC_FIELDS as $f) $item[$f] = $r[$f];
        $item['needs_review'] = (int)($r['needs_review'] ?? 0);
        $item['trucks'] = count($usage[$id] ?? []);
        $item['equivalents'] = $eq[$id] ?? [];
        $out[] = $item;
    }
    return $out;
}

// ---------------------------------------------------------------- first fill

/**
 * Links every existing truck row to a catalog item, merging duplicates.
 * Rows already linked are left alone, so running it again changes nothing.
 * Rows that name nothing (empty filter slots) stay unlinked; rows of deleted
 * trucks are skipped. Returns counts.
 */
function eqc_backfill(mysqli $conn): array
{
    $counts = [];
    // New items take each field's most common spelling among the rows that
    // will share them ("Gear Oil" x5 beats "Gear oil" x1).
    $best = eqc_backfill_spellings($conn);
    $pick = function (string $kind, array $fields) use ($best): array {
        $key = eqc_item_key($kind, $fields);
        if ($key === null) return $fields;
        foreach ($fields as $f => $v) {
            if ($v !== null && isset($best[$kind][$key][$f])) $fields[$f] = $best[$kind][$key][$f];
        }
        return $fields;
    };
    $conn->begin_transaction();
    try {
        // ----- filters: make_1/part_number_1 is the filter, make_2/part_number_2 an equivalent.
        if (eqc_has_table($conn, 'filter_info')) {
            $n = 0; $swapped = 0;
            foreach (eqc_rows($conn, 'SELECT f.* FROM filter_info f JOIN equipments e ON e.equipment_id = f.equipment_id WHERE f.item_id IS NULL ORDER BY f.filter_id') as $r) {
                $brand = eqc_clean($r['make_1'] ?? null); $pn = eqc_clean($r['part_number_1'] ?? null);
                // Make and part number typed the wrong way round ("U3L3FE" / "Buyers").
                if ($brand !== null && $pn !== null && !preg_match('/\d/', $pn) && preg_match('/\d/', $brand)) { [$brand, $pn] = [$pn, $brand]; $swapped++; }
                $fields = $pick('filter', ['brand' => $brand, 'part_number' => $pn, 'name' => eqc_name_from_position($r['filter_name'] ?? null)]);
                $id = eqc_find_or_create($conn, 'filter', $fields, 'migration');
                if ($id === null) continue;
                eqc_q($conn, 'UPDATE filter_info SET item_id = ? WHERE filter_id = ?', [$id, (int)$r['filter_id']])->close();
                eqc_sync_copies($conn, $id, 'filter', (int)$r['filter_id']);
                $b2 = eqc_clean($r['make_2'] ?? null); $p2 = eqc_clean($r['part_number_2'] ?? null);
                if ($b2 !== null && $p2 !== null && !preg_match('/\d/', $p2) && preg_match('/\d/', $b2)) [$b2, $p2] = [$p2, $b2];
                $alt = eqc_find_or_create($conn, 'filter', $pick('filter', ['brand' => $b2, 'part_number' => $p2, 'name' => $fields['name']]), 'migration');
                if ($alt !== null) eqc_join_equivalent($conn, $id, $alt);
                $n++;
            }
            $counts['filter_rows_linked'] = $n;
            $counts['filter_make_pn_swapped'] = $swapped;
        }

        // ----- fluids
        if (eqc_has_table($conn, 'equipment_oil_parts')) {
            $n = 0;
            foreach (eqc_rows($conn, 'SELECT o.* FROM equipment_oil_parts o JOIN equipments e ON e.equipment_id = o.equipment_id WHERE o.item_id IS NULL ORDER BY o.id') as $r) {
                $id = eqc_find_or_create($conn, 'fluid', $pick('fluid', ['fluid_type' => $r['fluid_type'] ?? null, 'weight' => $r['weight'] ?? null, 'brand' => $r['mfg'] ?? null]), 'migration');
                if ($id === null) continue;
                eqc_q($conn, 'UPDATE equipment_oil_parts SET item_id = ? WHERE id = ?', [$id, (int)$r['id']])->close();
                eqc_sync_copies($conn, $id, 'fluid', (int)$r['id']);
                $n++;
            }
            $counts['fluid_rows_linked'] = $n;
        }

        // ----- tires: steer and drive
        if (eqc_has_table($conn, 'tire_info')) {
            $n = 0;
            foreach (eqc_rows($conn, 'SELECT t.* FROM tire_info t JOIN equipments e ON e.equipment_id = t.equipment_id WHERE t.steer_item_id IS NULL OR t.drive_item_id IS NULL ORDER BY t.tire_id') as $r) {
                foreach (['steer', 'drive'] as $axle) {
                    if ($r[$axle . '_item_id'] !== null) continue;
                    $id = eqc_find_or_create($conn, 'tire', $pick('tire', ['brand' => $r[$axle . '_tire_make'] ?? null, 'model' => $r[$axle . '_tire_model'] ?? null, 'size' => $r[$axle . '_tire_size'] ?? null]), 'migration');
                    if ($id === null) continue;
                    eqc_q($conn, "UPDATE tire_info SET {$axle}_item_id = ? WHERE tire_id = ?", [$id, (int)$r['tire_id']])->close();
                    eqc_sync_copies($conn, $id, 'tire_' . $axle, (int)$r['tire_id']);
                    $n++;
                }
            }
            $counts['tire_sides_linked'] = $n;
        }

        // ----- parts: specs were matched to trucks by part name only, so a
        // name with several specs ("Engine": Cummins, Mack, Oshkosh) showed
        // all of them on every truck. Each spec becomes an item, and a truck
        // gets the one made by its own make when there is one, else the first.
        // When no truck's make matched, the specs read as alternatives of one
        // part (Fuel Pump: Interstate or Butol) and become equivalents; when
        // one did, they are different parts per truck (engines). Either way
        // they are marked for review.
        if (eqc_has_table($conn, 'equipment_parts')) {
            $specs = [];
            if (eqc_has_table($conn, 'part_specifications')) {
                foreach (eqc_rows($conn, 'SELECT * FROM part_specifications ORDER BY id') as $s) {
                    $specs[strtolower(trim((string)$s['part_name']))][] = $s;
                }
            }
            $specItem = function (array $s) use ($conn) {
                return eqc_find_or_create($conn, 'part', [
                    'name' => $s['part_name'] ?? null, 'brand' => $s['make'] ?? null, 'part_number' => $s['model'] ?? null,
                    'other_numbers' => $s['other_numbers'] ?? null, 'link' => $s['make_lnk'] ?? null,
                    'description' => $s['description'] ?? null, 'notes' => $s['notes'] ?? null,
                    'supplier' => $s['supplier'] ?? null, 'supplier_contact' => $s['supplier_name'] ?? null,
                    'supplier_phone' => $s['supplier_number'] ?? null, 'supplier_email' => $s['supplier_email'] ?? null,
                    'supplier_address' => $s['supplier_address'] ?? null, 'supplier_price' => $s['supplier_price'] ?? null,
                    'supplier_link' => $s['supplier_lnk'] ?? null,
                ], 'migration');
            };
            $n = 0; $review = 0; $several = []; $makeMatched = [];
            foreach (eqc_rows($conn, 'SELECT p.*, e.make AS truck_make FROM equipment_parts p JOIN equipments e ON e.equipment_id = p.equipment_id WHERE p.item_id IS NULL ORDER BY p.id') as $r) {
                $nameKey = strtolower(trim((string)$r['part_name']));
                $list = $specs[$nameKey] ?? [];
                $ids = [];
                foreach ($list as $s) { $i = $specItem($s); if ($i !== null) $ids[] = $i; }
                $ids = array_values(array_unique($ids));
                if (!$ids) {
                    $id = eqc_find_or_create($conn, 'part', ['name' => $r['part_name'] ?? null, 'nsn' => $r['nsn_number'] ?? null], 'migration');
                } else {
                    $id = $ids[0];
                    $tm = eqc_k($r['truck_make'] ?? null);
                    if ($tm !== '') foreach ($list as $s) if (eqc_k($s['make'] ?? null) === $tm) { $id = $specItem($s) ?? $id; $makeMatched[$nameKey] = true; break; }
                    if (count($ids) > 1) $several[$nameKey] = $ids;
                    if (eqc_clean($r['nsn_number'] ?? null) !== null) eqc_find_or_create($conn, 'part', ['name' => $r['part_name'], 'brand' => eqc_item($conn, $id)['brand'], 'part_number' => eqc_item($conn, $id)['part_number'], 'nsn' => $r['nsn_number']]);
                }
                if ($id === null) continue;
                eqc_q($conn, 'UPDATE equipment_parts SET item_id = ? WHERE id = ?', [$id, (int)$r['id']])->close();
                eqc_sync_copies($conn, $id, 'part', (int)$r['id']);
                $n++;
            }
            foreach ($several as $nameKey => $ids) {
                if (empty($makeMatched[$nameKey])) foreach ($ids as $other) eqc_join_equivalent($conn, $ids[0], $other);
                eqc_q($conn, 'UPDATE eq_items SET needs_review = 1 WHERE item_id IN (' . implode(',', $ids) . ')')->close();
                $review++;
            }
            // Specs no truck uses any more still belong in the catalog.
            foreach ($specs as $list) foreach ($list as $s) $specItem($s);
            $counts['part_rows_linked'] = $n;
            $counts['part_names_with_several_specs'] = $review;
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return $counts;
}

/** kind => item_key => field => the most common spelling, over the rows the first fill will link. */
function eqc_backfill_spellings(mysqli $conn): array
{
    $tally = [];
    $add = function (string $kind, array $fields) use (&$tally) {
        $fields = eqc_fields($fields);
        $key = eqc_item_key($kind, $fields);
        if ($key === null) return;
        foreach ($fields as $f => $v) if ($v !== null) $tally[$kind][$key][$f][$v] = ($tally[$kind][$key][$f][$v] ?? 0) + 1;
    };
    $swap = function (?string $b, ?string $p): array {
        $b = eqc_clean($b); $p = eqc_clean($p);
        return ($b !== null && $p !== null && !preg_match('/\d/', $p) && preg_match('/\d/', $b)) ? [$p, $b] : [$b, $p];
    };
    if (eqc_has_table($conn, 'filter_info')) {
        foreach (eqc_rows($conn, 'SELECT f.make_1, f.part_number_1, f.make_2, f.part_number_2 FROM filter_info f JOIN equipments e ON e.equipment_id = f.equipment_id WHERE f.item_id IS NULL') as $r) {
            [$b, $p] = $swap($r['make_1'], $r['part_number_1']); $add('filter', ['brand' => $b, 'part_number' => $p]);
            [$b, $p] = $swap($r['make_2'], $r['part_number_2']); $add('filter', ['brand' => $b, 'part_number' => $p]);
        }
    }
    if (eqc_has_table($conn, 'equipment_oil_parts')) {
        foreach (eqc_rows($conn, 'SELECT o.fluid_type, o.weight, o.mfg FROM equipment_oil_parts o JOIN equipments e ON e.equipment_id = o.equipment_id WHERE o.item_id IS NULL') as $r) {
            $add('fluid', ['fluid_type' => $r['fluid_type'], 'weight' => $r['weight'], 'brand' => $r['mfg']]);
        }
    }
    if (eqc_has_table($conn, 'tire_info')) {
        foreach (eqc_rows($conn, 'SELECT t.* FROM tire_info t JOIN equipments e ON e.equipment_id = t.equipment_id') as $r) {
            foreach (['steer', 'drive'] as $a) $add('tire', ['brand' => $r[$a . '_tire_make'], 'model' => $r[$a . '_tire_model'], 'size' => $r[$a . '_tire_size']]);
        }
    }
    $best = [];
    foreach ($tally as $kind => $keys) foreach ($keys as $key => $fields) foreach ($fields as $f => $spellings) {
        arsort($spellings);
        $best[$kind][$key][$f] = (string)array_key_first($spellings);
    }
    return $best;
}

// ---------------------------------------------------------------- page helpers

/**
 * After a filter row is saved: links make_1/part_number_1 (the filter) and
 * records make_2/part_number_2 as its equivalent. $post carries
 * catalog_item_id and catalog_mode from the page. Never throws.
 */
function eqc_filter_after_save(mysqli $conn, int $filterId, array $post): array
{
    $res = eqc_after_save($conn, 'filter', $filterId, null, $post['catalog_item_id'] ?? null, $post['catalog_mode'] ?? 'this');
    try {
        if ($res['item_id']) {
            $row = eqc_row($conn, 'SELECT make_2, part_number_2, filter_name FROM filter_info WHERE filter_id = ?', [$filterId]);
            $alt = $row ? eqc_find_or_create($conn, 'filter', ['brand' => $row['make_2'], 'part_number' => $row['part_number_2'],
                'name' => eqc_name_from_position($row['filter_name'])], function_exists('current_email') ? current_email() : null) : null;
            if ($alt !== null && $alt !== $res['item_id']) eqc_join_equivalent($conn, $res['item_id'], $alt);
        }
    } catch (Throwable $e) {
        error_log("eqc_filter_after_save($filterId): " . $e->getMessage());
    }
    return eqc_result_for_page($conn, $res);
}

/** A make block of the Parts form (make, partNumber, otherNumbers, ...) as item fields. */
function eqc_part_fields(array $m, ?string $name): array
{
    return eqc_fields([
        'name' => $name, 'brand' => $m['make'] ?? null, 'part_number' => $m['partNumber'] ?? null,
        'other_numbers' => $m['otherNumbers'] ?? null, 'link' => $m['makeLnk'] ?? null,
        'supplier' => $m['supplier'] ?? null, 'supplier_contact' => $m['supplierName'] ?? null,
        'supplier_phone' => $m['supplierNumber'] ?? null, 'supplier_email' => $m['supplierEmail'] ?? null,
        'supplier_address' => $m['supplierAddress'] ?? null, 'supplier_price' => $m['supplierPrice'] ?? null,
        'supplier_link' => $m['supplierLnk'] ?? null,
    ]);
}

/**
 * After the Parts form saves a truck's row (equipment_parts): the first make
 * block is the part this truck has; the others are its alternatives (the
 * part's group of equivalents, the same on every truck).
 *
 *   $makes  the form's make blocks; each may carry itemId (the item it was
 *           loaded from) and loaded (true when its details came from that
 *           item, so they are an edit of it)
 *   $itemId / $mode  as eqc_link_row()
 *
 * The part's name, NSN and details are shared: editing them on the part a
 * truck already had changes them for every truck. Saving also clears the
 * part's "needs review" mark. Returns eqc_result_for_page() plus
 * 'alternatives' => [item ids]. Never throws.
 */
function eqc_part_after_save(mysqli $conn, int $rowId, ?string $name, ?string $nsn, array $makes, $itemId = null, $mode = 'this'): array
{
    $res = ['item_id' => null, 'trucks' => 0, 'changed_all' => false, 'same_as' => false];
    $alts = [];
    try {
        if (!eqc_ensure($conn)) return eqc_result_for_page($conn, $res) + ['alternatives' => []];
        $by = function_exists('current_email') ? current_email() : ($_SESSION['email'] ?? null);
        $itemId = is_numeric($itemId) && (int)$itemId > 0 ? (int)$itemId : null;
        $mode = $mode === 'all' ? 'all' : 'this';
        $makes = array_values(array_filter($makes, 'is_array'));
        $fields = eqc_part_fields($makes[0] ?? [], $name) + ['nsn' => eqc_clean($nsn)];

        $res = eqc_link_row($conn, 'part', $rowId, $fields, $itemId, $mode, $by);
        $target = $res['item_id'];
        if ($target !== null && $target === $itemId && !$res['changed_all']) {
            // Still the part the truck had: its name, NSN and details as edited.
            $before = eqc_item($conn, $target);
            $upd = eqc_update_item($conn, $target, $fields);
            if ($upd['ok'] && $mode === 'all' && $before && eqc_clean($before['name']) !== $fields['name']) $res['changed_all'] = true;
            $res['trucks'] = count(eqc_trucks_using($conn, $target));
        }

        if ($target !== null) {
            foreach (array_slice($makes, 1) as $m) {
                $f = eqc_part_fields($m, $name);
                if (eqc_item_key('part', $f) === null || ($f['brand'] === null && $f['part_number'] === null)) continue;
                $given = is_numeric($m['itemId'] ?? null) ? eqc_item($conn, (int)$m['itemId']) : null;
                if ($given && $given['kind'] === 'part' && !empty($m['loaded'])
                    && eqc_item_key('part', array_merge($given, $f)) === $given['item_key']) {
                    // The alternative as shown, edited: its details (it keeps its own name).
                    unset($f['name']);
                    eqc_update_item($conn, (int)$given['item_id'], $f);
                    $altId = (int)$given['item_id'];
                } else {
                    $altId = eqc_find_or_create($conn, 'part', $f, $by);
                }
                if ($altId !== null && $altId !== $target && !in_array($altId, $alts, true)) {
                    eqc_join_equivalent($conn, $target, $altId);
                    $alts[] = $altId;
                }
            }
            // Alternatives taken off the list leave the group (only when the
            // form showed this part's list: loaded or picked, not typed).
            $item = $target === $itemId ? eqc_item($conn, $target) : null;
            if ($item && $item['equiv_group'] !== null) {
                foreach (eqc_rows($conn, 'SELECT item_id FROM eq_items WHERE equiv_group = ? AND item_id <> ?', [(int)$item['equiv_group'], $target]) as $r) {
                    if (!in_array((int)$r['item_id'], $alts, true)) eqc_leave_equivalents($conn, (int)$r['item_id']);
                }
            }
            eqc_q($conn, 'UPDATE eq_items SET needs_review = 0 WHERE item_id IN (' . implode(',', array_merge([$target], $alts)) . ')')->close();
        }
    } catch (Throwable $e) {
        error_log("eqc_part_after_save($rowId): " . $e->getMessage());
    }
    return eqc_result_for_page($conn, $res) + ['alternatives' => $alts];
}

/**
 * For the Parts page: item_id => the item with every field, and its
 * alternatives with every field too (the form shows and edits their details).
 */
function eqc_parts_for_page(mysqli $conn, array $itemIds): array
{
    $out = eqc_items_for_page($conn, $itemIds);
    try {
        $altIds = [];
        foreach ($out as $it) foreach ($it['equivalents'] as $e) $altIds[] = (int)$e['item_id'];
        $full = $altIds ? eqc_items_for_page($conn, $altIds) : [];
        foreach ($out as $id => $it) {
            $out[$id]['equivalents'] = array_values(array_filter(array_map(fn($e) => $full[(int)$e['item_id']] ?? null, $it['equivalents'])));
        }
    } catch (Throwable $e) {
        error_log('eqc_parts_for_page: ' . $e->getMessage());
    }
    return $out;
}

// ---------------------------------------------------------------- the Catalog page

/** equipment_id => its number as people know it (TEST-101, or #12). */
function eqc_truck_labels(mysqli $conn): array
{
    $out = [];
    foreach ($conn->query("SELECT equipment_id, COALESCE(NULLIF(dhss_equipment_number, ''), NULLIF(dhcst_equipment_number, ''), CONCAT('#', equipment_id)) AS label FROM equipments") as $r) {
        $out[(int)$r['equipment_id']] = $r['label'];
    }
    return $out;
}

/** Items (all, or the given ids) as the Catalog page shows them: eqc_describe() plus 'truck_list' [{id, label}]. */
function eqc_catalog_items(mysqli $conn, ?array $itemIds = null): array
{
    if ($itemIds !== null) {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
        if (!$itemIds) return [];
        $rows = eqc_rows($conn, 'SELECT * FROM eq_items WHERE item_id IN (' . implode(',', $itemIds) . ')');
    } else {
        $rows = eqc_rows($conn, 'SELECT * FROM eq_items ORDER BY kind, name, brand, part_number, model, fluid_type');
    }
    $labels = eqc_truck_labels($conn);
    $usage = eqc_usage_counts($conn, $itemIds);
    $out = [];
    foreach (eqc_describe($conn, $rows) as $it) {
        $list = [];
        foreach (array_keys($usage[$it['item_id']] ?? []) as $eid) $list[] = ['id' => $eid, 'label' => $labels[$eid] ?? ('#' . $eid)];
        usort($list, fn($a, $b) => strnatcasecmp($a['label'], $b['label']));
        $it['truck_list'] = $list;
        $out[] = $it;
    }
    return $out;
}

/**
 * Two entries that are the same item (typed differently, before the catalog
 * recognised them): every truck using $from uses $into instead, and $from
 * goes. Returns false when they are not the same kind.
 */
function eqc_merge_items(mysqli $conn, int $from, int $into): bool
{
    $a = eqc_item($conn, $from); $b = eqc_item($conn, $into);
    if (!$a || !$b || $from === $into || $a['kind'] !== $b['kind']) return false;
    $conn->begin_transaction();
    try {
        foreach (eqc_usages() as $u) {
            if ($u['kind'] !== $a['kind'] || !eqc_has_table($conn, $u['table'])) continue;
            eqc_q($conn, "UPDATE `{$u['table']}` SET `{$u['col']}` = ? WHERE `{$u['col']}` = ?", [$into, $from])->close();
        }
        // Its alternatives become the kept one's; its empty details are filled from it.
        if ($a['equiv_group'] !== null) {
            foreach (eqc_rows($conn, 'SELECT item_id FROM eq_items WHERE equiv_group = ? AND item_id NOT IN (?, ?)', [(int)$a['equiv_group'], $from, $into]) as $r) {
                eqc_join_equivalent($conn, $into, (int)$r['item_id']);
            }
            eqc_leave_equivalents($conn, $from);
        }
        $fill = [];
        foreach (EQC_FIELDS as $f) if (eqc_clean($b[$f]) === null && eqc_clean($a[$f]) !== null) $fill[$f] = $a[$f];
        eqc_q($conn, 'DELETE FROM eq_items WHERE item_id = ?', [$from])->close();
        if ($fill) eqc_find_or_create($conn, $b['kind'], array_merge($b, $fill));
        eqc_sync_copies($conn, $into);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return true;
}

/** Deletes an item no truck uses. Returns false when a truck still has it. */
function eqc_delete_item(mysqli $conn, int $itemId): bool
{
    $item = eqc_item($conn, $itemId);
    if (!$item || eqc_trucks_using($conn, $itemId)) return false;
    // Rows of deleted trucks may still point at it.
    foreach (eqc_usages() as $u) {
        if ($u['kind'] !== $item['kind'] || !eqc_has_table($conn, $u['table'])) continue;
        eqc_q($conn, "UPDATE `{$u['table']}` SET `{$u['col']}` = NULL WHERE `{$u['col']}` = ?", [$itemId])->close();
    }
    eqc_leave_equivalents($conn, $itemId);
    eqc_q($conn, 'DELETE FROM eq_items WHERE item_id = ?', [$itemId])->close();
    return true;
}

/** The link result plus the item as the page shows it (fields, trucks, equivalents). */
function eqc_result_for_page(mysqli $conn, array $res): array
{
    $res['item'] = null;
    try {
        if ($res['item_id']) {
            $row = eqc_item($conn, (int)$res['item_id']);
            if ($row) $res['item'] = eqc_describe($conn, [$row])[0];
        }
    } catch (Throwable $e) {
        error_log('eqc_result_for_page: ' . $e->getMessage());
    }
    return $res;
}

/**
 * For a page listing truck rows: item_id => ['trucks' => n, 'label' => text,
 * 'equivalents' => [...]] for the given items. Never throws.
 */
function eqc_items_for_page(mysqli $conn, array $itemIds): array
{
    $out = [];
    try {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
        if (!$itemIds) return [];
        $rows = eqc_rows($conn, 'SELECT * FROM eq_items WHERE item_id IN (' . implode(',', $itemIds) . ')');
        foreach (eqc_describe($conn, $rows) as $it) $out[$it['item_id']] = $it;
    } catch (Throwable $e) {
        error_log('eqc_items_for_page: ' . $e->getMessage());
    }
    return $out;
}
