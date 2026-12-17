<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';
require_edit_api('equipments');
header('Content-Type: application/json');

// Simple auth check (match add_equipment_part behavior)
if (empty($_SESSION['email'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

$equipment_id = isset($_POST['equipment_id']) ? (int)$_POST['equipment_id'] : 0;
$part_id = isset($_POST['part_id']) ? (int)$_POST['part_id'] : 0;
$part_name = isset($_POST['part_name']) ? trim($_POST['part_name']) : '';

if ($equipment_id <= 0 || ($part_id <= 0 && $part_name === '')) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid equipment or part name.']);
    exit();
}

// Only this truck's row goes: the part stays in the catalog (../catalog_lib.php)
// for the other trucks that have it, and for the next truck that needs it.
if ($part_id > 0) {
    $stmt = $conn->prepare('DELETE FROM equipment_parts WHERE id = ? AND equipment_id = ?');
    if ($stmt) $stmt->bind_param('ii', $part_id, $equipment_id);
} else {
    $stmt = $conn->prepare('DELETE FROM equipment_parts WHERE equipment_id = ? AND part_name = ?');
    if ($stmt) $stmt->bind_param('is', $equipment_id, $part_name);
}
if (!$stmt || !$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to delete part.']);
    exit();
}
$stmt->close();

echo json_encode(['success' => true]);
