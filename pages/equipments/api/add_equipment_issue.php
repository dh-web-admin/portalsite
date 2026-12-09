<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../partials/permissions.php';
header('Content-Type: application/json; charset=utf-8');

require_edit_api('equipments');

// Validate and collect POST data
$equipment_id = isset($_POST['equipment_id']) ? (int)$_POST['equipment_id'] : 0;
$date_reported = $_POST['date_reported'] ?? '';
$reported_issues = $_POST['reported_issues'] ?? '';
$reported_by = $_POST['reported_by'] ?? '';
$equipment_location = $_POST['equipment_location'] ?? '';
$operating_condition = $_POST['operating_condition'] ?? '';

if ($equipment_id <= 0 || !$date_reported || !$reported_issues || !$reported_by || !$equipment_location || !$operating_condition) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
    exit();
}

// Optional fields
$mechanic_diagnosis = $_POST['mechanic_diagnosis'] ?? '';
$date_repaired_raw = $_POST['date_repaired'] ?? '';
$date_repaired = !empty(trim($date_repaired_raw)) ? $date_repaired_raw : null;
$repair_mechanic = $_POST['repair_mechanic'] ?? '';
$parts_fixed = $_POST['parts_fixed'] ?? '';
$pictures = $_POST['pictures'] ?? '';
$equipment_hours_at_repair = null; // New issues should not inherit hours from other records
// Optional override: when creating an issue (or edited copy), caller may provide
// a `condition_after_repair` value indicating the equipment-level state after repair.
$condition_after_repair = isset($_POST['condition_after_repair']) ? trim((string)$_POST['condition_after_repair']) : '';
if ($date_repaired !== null && $condition_after_repair === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Choose the condition after repair.']);
    exit();
}

// Detect whether DB has the column to persist
$afterColRes = $conn->query("SHOW COLUMNS FROM equipment_history LIKE 'condition_after_repair'");
$afterColExists = ($afterColRes && $afterColRes->num_rows > 0);

// Insert into equipment_history with all fields
$is_edited_copy = isset($_POST['is_edited_copy']) ? (int)$_POST['is_edited_copy'] : 0;
$original_issue_id = isset($_POST['original_issue_id']) && $is_edited_copy ? (int)$_POST['original_issue_id'] : null;
    if ($afterColExists) {
        $stmt = $conn->prepare('INSERT INTO equipment_history (equipment_id, date_reported, reported_issues, reported_by, equipment_location, operating_condition, condition_after_repair, mechanic_diagnosis, equipment_hours_at_repair, date_repaired, repair_mechanic, parts_fixed, pictures, is_edited_copy, original_issue_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ""), ?, ?, ?, ?, ?, ?)');
    } else {
        $stmt = $conn->prepare('INSERT INTO equipment_history (equipment_id, date_reported, reported_issues, reported_by, equipment_location, operating_condition, mechanic_diagnosis, equipment_hours_at_repair, date_repaired, repair_mechanic, parts_fixed, pictures, is_edited_copy, original_issue_id) VALUES (?, ?, ?, ?, ?, ?, ?, NULLIF(?, ""), ?, ?, ?, ?, ?, ?)');
    }
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Prepare failed.']);
    exit();
}

$bindVars = [$equipment_id, $date_reported, $reported_issues, $reported_by, $equipment_location, $operating_condition];
if ($afterColExists) $bindVars[] = $condition_after_repair;
$bindVars = array_merge($bindVars, [$mechanic_diagnosis, $equipment_hours_at_repair, $date_repaired, $repair_mechanic, $parts_fixed, $pictures, $is_edited_copy, $original_issue_id]);

// Build types string dynamically
$types = '';
foreach ($bindVars as $bv) {
    if (is_int($bv)) $types .= 'i'; else $types .= 's';
}

// bind using call_user_func_array with references
$params = array_merge([$types], $bindVars);
$refs = [];
foreach ($params as $key => $value) {
    $refs[$key] = &$params[$key];
}
call_user_func_array([$stmt, 'bind_param'], $refs);
$ok = $stmt->execute();
$stmt->close();

if (!$ok) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save issue.']);
    exit();
}

// Optionally update main equipment table's location when equipment_location provided
if (!empty($equipment_location) && $equipment_id > 0) {
    $stmt3 = $conn->prepare('UPDATE equipments SET location = ? WHERE equipment_id = ?');
    if ($stmt3) {
        $stmt3->bind_param('si', $equipment_location, $equipment_id);
        $stmt3->execute();
        $stmt3->close();
    }
}

require_once __DIR__ . '/../equipment_lib.php';
equipment_recompute_engine_status($conn, (int)$equipment_id);

echo json_encode(['success' => true]);
