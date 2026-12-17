<?php
/**
 * Attach a file to an equipment note. The file comes in pieces
 * (assets/js/chunked-upload.js, src/upload_chunks.php) so a large one gets
 * past Cloudflare's 100 MB request limit.
 *
 * POST note_id, equipment_id, plus the piece fields. Answers
 * {success, done:false} for a piece, then {success, id, name, url} for the
 * whole file, or {success:false, error}.
 */
define('IS_API', true);

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../../../src/url.php';
require_once __DIR__ . '/../../../src/upload_guard.php';
require_once __DIR__ . '/../../../src/upload_chunks.php';
require_once __DIR__ . '/../equipment_lib.php';

require_edit_api('equipments');

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
while (ob_get_level()) { ob_end_clean(); }

function note_attachment_fail(int $status, string $error): void
{
    http_response_code($status);
    echo json_encode(['success' => false, 'error' => $error, 'errors' => [$error]]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') note_attachment_fail(405, 'Method not allowed');

$noteId = (int)($_POST['note_id'] ?? 0);
$equipmentId = (int)($_POST['equipment_id'] ?? 0);
$stmt = $conn->prepare('SELECT 1 FROM equipment_notes WHERE id = ? AND equipment_id = ? LIMIT 1');
$stmt->bind_param('ii', $noteId, $equipmentId);
$stmt->execute();
$found = $stmt->get_result()->fetch_row() !== null;
$stmt->close();
if (!$found) note_attachment_fail(404, 'That note was not found.');

$chunk = upload_chunk_receive();
if ($chunk === null) note_attachment_fail(400, 'No file arrived.');
if (isset($chunk['error'])) note_attachment_fail($chunk['status'], $chunk['error']);
if (!$chunk['done']) {
    echo json_encode(['success' => true, 'done' => false, 'received' => $chunk['received']]);
    exit;
}

$file = $chunk['file'];
$ext = safe_upload_extension($file);
if ($ext === null) {
    upload_chunk_discard($file);
    note_attachment_fail(415, 'File type not allowed: ' . $file['name']);
}

$dir = equipment_upload_dir();
if (!is_dir($dir)) @mkdir($dir, 0777, true);
$stored = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', 'note_' . $noteId . '_' . uniqid() . '.' . $ext);
if (!upload_store_file($file, $dir . '/' . $stored)) {
    upload_chunk_discard($file);
    error_log('add_note_attachment: could not store ' . $stored);
    note_attachment_fail(500, 'The server could not save ' . $file['name'] . '.');
}

$name = mb_substr(basename((string)$file['name']), 0, 255);
$mime = mb_substr((string)$file['type'], 0, 100);
$size = (int)$file['size'];
$by = (int)($_SESSION['user_id'] ?? 0);
$stmt = $conn->prepare('INSERT INTO note_attachments (note_id, equipment_id, filename, original_name, mime_type, size_bytes, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
$stmt->bind_param('iisssii', $noteId, $equipmentId, $stored, $name, $mime, $size, $by);
if (!$stmt->execute()) {
    @unlink($dir . '/' . $stored);
    error_log('add_note_attachment: DB error ' . $stmt->error);
    note_attachment_fail(500, 'The server could not save ' . $file['name'] . '.');
}
$id = (int)$stmt->insert_id;
$stmt->close();

echo json_encode(['success' => true, 'id' => $id, 'name' => $name, 'url' => base_url('/uploads/equipment/' . rawurlencode($stored))]);
