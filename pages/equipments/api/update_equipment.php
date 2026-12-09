<?php
// Suppress all error output except for JSON
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../partials/permissions.php';
header('Content-Type: application/json');
while (ob_get_level()) ob_end_clean();

if (isset($conn)) $GLOBALS['conn'] = $conn;
require_edit_api('equipments');


// Accept POST data from form
$equipmentId = isset($_POST['equipment_id']) ? (int)$_POST['equipment_id'] : 0;
if ($equipmentId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid equipment ID.']);
    exit();
}

$fields = [
    'dhss_equipment_number',
    'type',
    'operating_condition',
    'location',
    'current_hours',
    'oil_status',
    'vin',
    'vehicle_year',
    'make',
    'model',
    'engine',
    'engine_serial_number',
    'transmission',
    'trans_serial_number',
    'transfer_case_serial',
    'front_differential_serial',
    'middle_differential_serial',
    'rear_differential_serial',
    'dhcst_equipment_number'
];
$set = [];
$params = [];
$types = '';
foreach ($fields as $field) {
    if (isset($_POST[$field])) {
        $set[] = "$field = ?";
        $params[] = $_POST[$field];
        $types .= 's';
    }
}
if (empty($set)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No fields to update.']);
    exit();
}
$params[] = $equipmentId;
$types .= 'i';

$sql = "UPDATE equipments SET " . implode(', ', $set) . " WHERE equipment_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not update the equipment']);
    exit();
}
$stmt->bind_param($types, ...$params);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not update the equipment']);
    exit();
}
$stmt->close();

echo json_encode(['success' => true]);
exit();
