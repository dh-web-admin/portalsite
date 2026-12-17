<?php
/**
 * Shared equipment rules, used by the Equipments page and its API.
 * Functions only; needs $conn (config/config.php) to have been loaded.
 */

/** Folder where equipment uploads and note attachments are stored. */
function equipment_upload_dir(): string
{
    if (getenv('RAILWAY_ENVIRONMENT') !== false) {
        return rtrim(getenv('UPLOADS_MOUNT_PATH') ?: '/portalsite/uploads', '/') . '/equipment';
    }
    return dirname(__DIR__, 2) . '/uploads/equipment';
}

// ---------------------------------------------------------------- uploaded files
//
// A file is stored once. Each uploads row attaches it to one machine under
// one field (manuals, warranty, ...); several rows can name the same stored
// file (a manual shared by several trucks). uploads.sha256 recognises the
// same file uploaded again. A stored file is removed only when no row uses it.

/** Adds uploads.sha256 when missing (the table itself is created by the upload APIs). */
function equipment_uploads_ensure(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $t = $conn->query("SHOW TABLES LIKE 'uploads'");
    if (!$t || $t->num_rows === 0) return;
    $c = $conn->query("SHOW COLUMNS FROM uploads LIKE 'sha256'");
    if ($c && $c->num_rows === 0) {
        $conn->query('ALTER TABLE uploads ADD COLUMN sha256 CHAR(64) NULL, ADD KEY idx_sha256 (sha256)');
    }
    $done = true;
}

/** The stored file's name of an uploads row (older rows only have file_url, sometimes with a /PortalSite prefix). */
function equipment_upload_name(array $row): string
{
    return basename((string)(($row['filename'] ?? '') ?: ($row['file_url'] ?? '')));
}

/** Whether any uploads row still uses this stored file. */
function equipment_upload_in_use(mysqli $conn, string $name): bool
{
    if ($name === '') return false;
    $like = '%/' . $name;
    $stmt = $conn->prepare('SELECT 1 FROM uploads WHERE filename = ? OR file_url LIKE ? LIMIT 1');
    $stmt->bind_param('ss', $name, $like);
    $stmt->execute();
    $used = $stmt->get_result()->fetch_row() !== null;
    $stmt->close();
    return $used;
}

/** Removes stored files that no uploads row uses any more. */
function equipment_upload_remove_unused(mysqli $conn, array $names): void
{
    $dir = equipment_upload_dir();
    foreach (array_unique($names) as $name) {
        if ($name === '' || $name === '.' || $name === '..') continue;
        if (!equipment_upload_in_use($conn, $name) && is_file("$dir/$name")) @unlink("$dir/$name");
    }
}

/**
 * The uploads row of an already-stored file with this content, or null.
 * Rows from before sha256 are fingerprinted on the way (only those of the same size).
 */
function equipment_upload_same_file(mysqli $conn, string $sha, int $size): ?array
{
    equipment_uploads_ensure($conn);
    $dir = equipment_upload_dir();
    $stmt = $conn->prepare('SELECT * FROM uploads WHERE sha256 = ? OR (sha256 IS NULL AND size_bytes = ?) ORDER BY id');
    $stmt->bind_param('si', $sha, $size);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as $r) {
        $path = $dir . '/' . equipment_upload_name($r);
        if (!is_file($path)) continue;
        if ($r['sha256'] === null) {
            $h = hash_file('sha256', $path);
            $u = $conn->prepare('UPDATE uploads SET sha256 = ? WHERE id = ?');
            $id = (int)$r['id'];
            $u->bind_param('si', $h, $id);
            $u->execute();
            $u->close();
            if ($h !== $sha) continue;
        }
        return $r;
    }
    return null;
}

/** equipment_id => the machine's number as people know it (TEST-101, or #12 without one). */
function equipment_labels(mysqli $conn): array
{
    $out = [];
    foreach ($conn->query("SELECT equipment_id, COALESCE(NULLIF(dhss_equipment_number, ''), NULLIF(dhcst_equipment_number, ''), CONCAT('#', equipment_id)) AS label
                             FROM equipments ORDER BY equipment_id") as $r) {
        $out[(int)$r['equipment_id']] = $r['label'];
    }
    return $out;
}

/**
 * One machine's documents of one kind (uploads.field: 'manuals', 'warranty')
 * for the documents page: newest first, only files still on disk.
 *
 *   files   [{id, name, url, ext, size, added, also_on: [other machines with the same file]}]
 *   others  with $withOthers: the files other machines have and this one does
 *           not, one per stored file: [{id (a row to attach from), name, machines: [labels]}]
 */
function equipment_documents(mysqli $conn, int $equipmentId, string $field, bool $withOthers = false): array
{
    $out = ['files' => [], 'others' => []];
    $t = $conn->query("SHOW TABLES LIKE 'uploads'");
    if (!$t || $t->num_rows === 0) return $out;

    $dir = equipment_upload_dir();
    $labels = equipment_labels($conn);
    // Every machine's files of this kind, by stored file.
    $byFile = [];
    // SELECT *: sha256 only exists once the first deduplicating upload added it.
    $stmt = $conn->prepare('SELECT * FROM uploads WHERE field = ? ORDER BY created_at DESC, id DESC');
    $stmt->bind_param('s', $field);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as $r) {
        $eid = (int)$r['equipment_id'];
        $stored = equipment_upload_name($r);
        if (!isset($labels[$eid]) || $stored === '') continue;
        $byFile[$stored] ??= ['row' => $r, 'machines' => []];
        $byFile[$stored]['machines'][$eid] = $labels[$eid];
    }

    $onDisk = [];
    $exists = function (string $stored) use ($dir, &$onDisk): bool {
        return $onDisk[$stored] ??= is_file($dir . '/' . $stored);
    };
    foreach ($rows as $r) {
        if ((int)$r['equipment_id'] !== $equipmentId) continue;
        $stored = equipment_upload_name($r);
        if ($stored === '' || !$exists($stored)) continue;
        $others = array_diff_key($byFile[$stored]['machines'] ?? [], [$equipmentId => true]);
        natcasesort($others);
        $size = (int)$r['size_bytes'] ?: (int)@filesize($dir . '/' . $stored);
        $out['files'][] = [
            'id'      => (int)$r['id'],
            'name'    => $r['original_name'] ?: $stored,
            'url'     => base_url('/uploads/equipment/' . rawurlencode($stored)),
            'ext'     => strtolower(pathinfo($stored, PATHINFO_EXTENSION)),
            'size'    => $size,
            'added'   => $r['created_at'] ? date('M j, Y', strtotime($r['created_at'])) : '',
            'also_on' => array_values($others),
        ];
    }

    if ($withOthers) {
        // "Use existing" offers only what this truck does not have yet: not the
        // same stored file, not the same content stored under another name
        // (sha256), not a copy with the same name and size. Copies of one file
        // on several trucks show once.
        $nameKey = fn(array $r): string => mb_strtolower(trim((string)$r['original_name'])) . '|' . (int)$r['size_bytes'];
        $mine = ['sha' => [], 'name' => []];
        foreach ($rows as $r) {
            if ((int)$r['equipment_id'] !== $equipmentId) continue;
            if (!empty($r['sha256'])) $mine['sha'][$r['sha256']] = true;
            if ((int)$r['size_bytes'] > 0) $mine['name'][$nameKey($r)] = true;
        }
        $offer = [];
        foreach ($byFile as $stored => $f) {
            $r = $f['row'];
            if (isset($f['machines'][$equipmentId]) || !$exists($stored)) continue;
            if (!empty($r['sha256']) && isset($mine['sha'][$r['sha256']])) continue;
            if ((int)$r['size_bytes'] > 0 && isset($mine['name'][$nameKey($r)])) continue;
            $key = !empty($r['sha256']) ? 'h:' . $r['sha256'] : 'f:' . $stored;
            if (isset($offer[$key])) {
                $offer[$key]['machines'] += $f['machines'];
                continue;
            }
            $offer[$key] = ['id' => (int)$r['id'], 'name' => $r['original_name'] ?: $stored, 'machines' => $f['machines']];
        }
        foreach ($offer as $o) {
            $machines = array_values($o['machines']);
            natcasesort($machines);
            $out['others'][] = ['id' => $o['id'], 'name' => $o['name'], 'machines' => array_values($machines)];
        }
        usort($out['others'], fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    }
    return $out;
}

/**
 * Sets a machine's engine color from its issues and returns it.
 *
 * Each issue counts once (an edited issue only as its newest copy). It counts
 * as its "condition after repair" when that is set, otherwise as the condition
 * it was reported with. The machine gets the worst: red, then yellow, then
 * green; blank when it has no issues.
 */
function equipment_recompute_engine_status(mysqli $conn, int $equipmentId): string
{
    static $hasAfter = null;
    if ($hasAfter === null) {
        $res = $conn->query("SHOW COLUMNS FROM equipment_history LIKE 'condition_after_repair'");
        $hasAfter = $res && $res->num_rows > 0;
    }
    $effective = $hasAfter
        ? "CASE WHEN TRIM(IFNULL(eh.condition_after_repair, '')) <> '' THEN eh.condition_after_repair ELSE eh.operating_condition END"
        : 'eh.operating_condition';

    $stmt = $conn->prepare(
        "SELECT MAX(CASE
                    WHEN LOWER(eff) = 'red'    OR LOWER(eff) LIKE '%inoperable%' THEN 3
                    WHEN LOWER(eff) = 'yellow' OR LOWER(eff) LIKE '%minor%'      THEN 2
                    WHEN LOWER(eff) = 'green'  OR LOWER(eff) LIKE '%fully%'      THEN 1
                    ELSE 0 END) AS worst
           FROM (SELECT $effective AS eff
                   FROM equipment_history eh
                  WHERE eh.equipment_id = ?
                    AND NOT EXISTS (SELECT 1 FROM equipment_history eh2 WHERE eh2.original_issue_id = eh.id)) t"
    );
    $stmt->bind_param('i', $equipmentId);
    $stmt->execute();
    $worst = (int)($stmt->get_result()->fetch_assoc()['worst'] ?? 0);
    $stmt->close();

    $status = [3 => 'red', 2 => 'yellow', 1 => 'green'][$worst] ?? '';
    $stmt = $conn->prepare('UPDATE equipments SET operating_condition = ? WHERE equipment_id = ?');
    $stmt->bind_param('si', $status, $equipmentId);
    $stmt->execute();
    $stmt->close();
    return $status;
}

/**
 * Sets a machine's oil color from its oil parts and returns it: red when any
 * part is past its oil life, yellow when any has under 20% left, else green;
 * blank when it has no oil parts.
 */
function equipment_recompute_oil_status(mysqli $conn, int $equipmentId): string
{
    $stmt = $conn->prepare('SELECT COALESCE(current_hours, 0) AS ch FROM equipments WHERE equipment_id = ?');
    $stmt->bind_param('i', $equipmentId);
    $stmt->execute();
    $hours = (float)($stmt->get_result()->fetch_assoc()['ch'] ?? 0);
    $stmt->close();

    $stmt = $conn->prepare('SELECT current_hours, oil_life FROM equipment_oil_parts WHERE equipment_id = ?');
    $stmt->bind_param('i', $equipmentId);
    $stmt->execute();
    $parts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $status = $parts ? 'green' : '';
    foreach ($parts as $p) {
        $life = (float)($p['oil_life'] ?? 0);
        if ($life <= 0) continue;
        $used = max(0, $hours - (float)($p['current_hours'] ?? 0));
        $left = round(100 - ($used / $life) * 100);
        if ($left <= 0) { $status = 'red'; break; }
        if ($left < 20) $status = 'yellow';
    }

    $stmt = $conn->prepare('UPDATE equipments SET oil_status = ? WHERE equipment_id = ?');
    $stmt->bind_param('si', $status, $equipmentId);
    $stmt->execute();
    $stmt->close();
    return $status;
}

/**
 * Deletes a machine and everything that belongs to it, including its uploaded
 * files. Returns false when there is no such machine.
 */
function equipment_delete(mysqli $conn, int $equipmentId): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM equipments WHERE equipment_id = ?');
    $stmt->bind_param('i', $equipmentId);
    $stmt->execute();
    $exists = $stmt->get_result()->fetch_row() !== null;
    $stmt->close();
    if (!$exists) return false;

    // Some of these tables are only created when a feature is first used.
    $existing = [];
    foreach ($conn->query('SHOW TABLES')->fetch_all() as $row) $existing[$row[0]] = true;

    // Files to remove once the rows are gone.
    $files = [];
    $fileQueries = [
        'uploads'          => 'SELECT filename, file_url FROM uploads WHERE equipment_id = ?',
        'note_attachments' => 'SELECT filename, NULL AS file_url FROM note_attachments WHERE equipment_id = ?',
    ];
    foreach ($fileQueries as $table => $sql) {
        if (!isset($existing[$table])) continue;
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $equipmentId);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $name = basename((string)($row['filename'] ?: $row['file_url']));
            if ($name !== '' && $name !== '.' && $name !== '..') $files[] = $name;
        }
        $stmt->close();
    }

    // Children first; equipments last (dimensions would otherwise block it).
    $tables = ['note_attachments', 'notes', 'equipment_notes', 'whishlists', 'uploads', 'equipment_uploads',
               'fluid_reports', 'equipment_oil_parts', 'filter_reports', 'filter_info', 'filters',
               'tire_info', 'dimensions', 'equipment_parts', 'equipment_history', 'equipments'];
    $conn->begin_transaction();
    try {
        foreach ($tables as $table) {
            if (!isset($existing[$table])) continue;
            $stmt = $conn->prepare("DELETE FROM `$table` WHERE equipment_id = ?");
            $stmt->bind_param('i', $equipmentId);
            $stmt->execute();
            $stmt->close();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    // A file another machine still has (a shared manual) stays.
    if (isset($existing['uploads'])) {
        equipment_upload_remove_unused($conn, $files);
    } else {
        $dir = equipment_upload_dir();
        foreach (array_unique($files) as $name) {
            if (is_file("$dir/$name")) @unlink("$dir/$name");
        }
    }
    return true;
}
