<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../partials/permissions.php';
require_edit_api('equipments');

// Validate and collect POST data
$issue_id = isset($_POST['issue_id']) ? (int)$_POST['issue_id'] : 0;
if ($issue_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid issue ID.']);
    exit();
}

// Determine equipment_id for this issue, then delete the issue record
$equipmentId = null;
$g = $conn->prepare('SELECT equipment_id FROM equipment_history WHERE id = ? LIMIT 1');
if ($g) {
    $g->bind_param('i', $issue_id);
    $g->execute();
    $resg = $g->get_result();
    if ($resg && ($rg = $resg->fetch_assoc())) {
        $equipmentId = isset($rg['equipment_id']) ? (int)$rg['equipment_id'] : null;
    }
    $g->close();
}

$stmt = $conn->prepare('DELETE FROM equipment_history WHERE id = ?');
$stmt->bind_param('i', $issue_id);
$ok = $stmt->execute();
$stmt->close();

if (!$ok) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to delete issue.']);
    exit();
}

if (!empty($equipmentId)) {
    require_once __DIR__ . '/../equipment_lib.php';
    equipment_recompute_engine_status($conn, (int)$equipmentId);
}

echo json_encode(['success' => true]);

