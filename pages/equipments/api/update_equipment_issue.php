<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../partials/permissions.php';
header('Content-Type: application/json; charset=utf-8');

require_edit_api('equipments');

require_once __DIR__ . '/../equipment_lib.php';

/*
 * Updates the repair side of an issue. Only fields present in the request
 * change, so a request that sends just some of them leaves the rest alone.
 */
$issue_id = isset($_POST['issue_id']) ? (int)$_POST['issue_id'] : 0;
$stmt = $conn->prepare('SELECT * FROM equipment_history WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $issue_id);
$stmt->execute();
$issue = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$issue) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Issue not found.']);
    exit();
}

// Request field => [column, how to store it]
$columns = [
    'mechanic_diagnosis'        => 'text',
    'date_repaired'             => 'blank_null',
    'repair_mechanic'           => 'text',
    'parts_fixed'               => 'text',
    'pictures'                  => 'text',
    'operating_condition'       => 'text',
    'condition_after_repair'    => 'text',
    'equipment_hours_at_repair' => 'blank_null',
];
if (!array_key_exists('condition_after_repair', $issue)) unset($columns['condition_after_repair']);

$set = [];
$values = [];
foreach ($columns as $field => $kind) {
    if (!array_key_exists($field, $_POST)) continue;
    $value = trim((string)$_POST[$field]);
    if ($kind === 'blank_null' && $value === '') $value = null;
    $set[] = "`$field` = ?";
    $values[] = $value;
    $issue[$field] = $value;
}

// A repaired issue must say what state the machine was left in.
if (isset($columns['condition_after_repair'])
    && trim((string)($issue['date_repaired'] ?? '')) !== ''
    && trim((string)($issue['condition_after_repair'] ?? '')) === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Choose the condition after repair.']);
    exit();
}

if ($set) {
    $values[] = $issue_id;
    $stmt = $conn->prepare('UPDATE equipment_history SET ' . implode(', ', $set) . ' WHERE id = ?');
    $stmt->bind_param(str_repeat('s', count($values) - 1) . 'i', ...$values);
    $stmt->execute();
    $stmt->close();
}

$equipmentId = (int)$issue['equipment_id'];

// Optionally move the machine to a new location.
if (isset($_POST['equipment_location']) && trim((string)$_POST['equipment_location']) !== '') {
    $newLocation = trim((string)$_POST['equipment_location']);
    $stmt = $conn->prepare('UPDATE equipments SET location = ? WHERE equipment_id = ?');
    $stmt->bind_param('si', $newLocation, $equipmentId);
    $stmt->execute();
    $stmt->close();
}

equipment_recompute_engine_status($conn, $equipmentId);
echo json_encode(['success' => true]);
