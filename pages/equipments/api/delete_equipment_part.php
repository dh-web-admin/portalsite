<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../partials/permissions.php';
require_edit_api('equipments');
header('Content-Type: application/json');

// Simple auth check (match add_equipment_part behavior)
if (empty($_SESSION['email'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

$equipment_id = isset($_POST['equipment_id']) ? (int)$_POST['equipment_id'] : 0;
$part_name = isset($_POST['part_name']) ? trim($_POST['part_name']) : '';

if ($equipment_id <= 0 || $part_name === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid equipment or part name.']);
    exit();
}

$conn->begin_transaction();

$stmt = $conn->prepare('DELETE FROM equipment_parts WHERE equipment_id = ? AND part_name = ?');
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to prepare delete statement.']);
    exit();
}

$stmt->bind_param('is', $equipment_id, $part_name);
$ok = $stmt->execute();
$stmt->close();

if (!$ok) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to delete part.']);
    exit();
}

// Makes and suppliers are shared by every machine with this part name:
// only remove them when no machine has the part any more.
$stmt = $conn->prepare('DELETE FROM part_specifications WHERE part_name = ? AND NOT EXISTS (SELECT 1 FROM equipment_parts WHERE part_name = ?)');
if (!$stmt) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to prepare delete specs statement.']);
    exit();
}

$stmt->bind_param('ss', $part_name, $part_name);
$ok = $stmt->execute();
$stmt->close();

if (!$ok) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to delete part specifications.']);
    exit();
}

$conn->commit();

echo json_encode(['success' => true]);
