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

    $dir = equipment_upload_dir();
    foreach (array_unique($files) as $name) {
        if (is_file("$dir/$name")) @unlink("$dir/$name");
    }
    return true;
}
