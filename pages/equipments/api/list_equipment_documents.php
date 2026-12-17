<?php
/**
 * One machine's documents of one kind, for the documents page (Manuals,
 * Warranty) to refresh its list after an upload, attach or delete without
 * reloading. GET: equipment_id, field, others=1 (also the files other
 * machines have). Same answer as equipment_documents() in ../equipment_lib.php.
 */
define('IS_API', true);
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../../../src/url.php';
require_once __DIR__ . '/../equipment_lib.php';
header('Content-Type: application/json');

if (empty($_SESSION['email'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}
$role = get_current_role();
if (!$role || !can_access((string)$role, 'equipments')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

$equipmentId = (int)($_GET['equipment_id'] ?? 0);
$field = (string)($_GET['field'] ?? '');
if ($equipmentId <= 0 || !preg_match('/^[a-z_]{1,64}$/', $field)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing equipment or kind of document']);
    exit;
}

try {
    $docs = equipment_documents($conn, $equipmentId, $field, !empty($_GET['others']));
    echo json_encode(['success' => true] + $docs);
} catch (Throwable $e) {
    error_log('list_equipment_documents: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not load the documents']);
}
