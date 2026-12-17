<?php
/**
 * Attaches a file another machine already has (a manual shared by several
 * trucks) to this machine: a new uploads row naming the same stored file.
 *
 * POST: equipment_id, upload_id (the other machine's uploads row), field
 * (defaults to that row's field).
 */
define('IS_API', true);

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../equipment_lib.php';

require_edit_api('equipments');

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
while (ob_get_level()) { ob_end_clean(); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$equipmentId = (int)($_POST['equipment_id'] ?? 0);
$sourceId = (int)($_POST['upload_id'] ?? 0);
if ($equipmentId <= 0 || $sourceId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing equipment or file']);
    exit;
}

try {
    equipment_uploads_ensure($conn);

    $stmt = $conn->prepare('SELECT 1 FROM equipments WHERE equipment_id = ?');
    $stmt->bind_param('i', $equipmentId);
    $stmt->execute();
    $machine = $stmt->get_result()->fetch_row() !== null;
    $stmt->close();

    $stmt = $conn->prepare('SELECT * FROM uploads WHERE id = ?');
    $stmt->bind_param('i', $sourceId);
    $stmt->execute();
    $src = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $name = $src ? equipment_upload_name($src) : '';
    if (!$machine || !$src || $name === '' || !is_file(equipment_upload_dir() . '/' . $name)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'That file is no longer available']);
        exit;
    }
    $field = trim((string)($_POST['field'] ?? '')) ?: (string)$src['field'];

    // Already on this machine?
    $like = '%/' . $name;
    $stmt = $conn->prepare('SELECT id FROM uploads WHERE equipment_id = ? AND field = ? AND (filename = ? OR file_url LIKE ?) LIMIT 1');
    $stmt->bind_param('isss', $equipmentId, $field, $name, $like);
    $stmt->execute();
    $have = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($have) {
        echo json_encode(['success' => true, 'already' => true, 'id' => (int)$have['id']]);
        exit;
    }

    $key = bin2hex(random_bytes(12));
    $url = '/uploads/equipment/' . $name;
    $by = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $size = (int)$src['size_bytes'];
    $sha = $src['sha256'] ?? null;
    $stmt = $conn->prepare('INSERT INTO uploads (upload_key, equipment_id, field, file_url, filename, original_name, mime_type, size_bytes, uploaded_by, sha256, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
    $stmt->bind_param('sisssssiis', $key, $equipmentId, $field, $url, $name, $src['original_name'], $src['mime_type'], $size, $by, $sha);
    $stmt->execute();
    $id = (int)$conn->insert_id;
    $stmt->close();

    echo json_encode(['success' => true, 'already' => false, 'id' => $id]);
} catch (Throwable $e) {
    error_log('attach_equipment_upload: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not attach the file']);
}
