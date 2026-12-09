<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../partials/permissions.php';
header('Content-Type: application/json');

if (isset($conn)) $GLOBALS['conn'] = $conn;
require_edit_api('equipments');

$equipmentId = isset($_POST['equipment_id']) ? (int)$_POST['equipment_id'] : 0;
if ($equipmentId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid equipment ID.']);
    exit();
}

require_once __DIR__ . '/../equipment_lib.php';
try {
    if (!equipment_delete($conn, $equipmentId)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Equipment not found.']);
        exit();
    }
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log('delete_equipment: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not delete the equipment']);
}
