<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
// Indicate this is an API endpoint to prevent UI injection from permissions helper
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../../../src/project_activity.php';

// Require permission to edit the Project Checklist page
require_edit_api('project_checklist');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Accept both form-encoded and JSON
$input = $_POST;
if (empty($input)) {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (is_array($data)) $input = $data;
}

$projectName = isset($input['project_name']) ? trim($input['project_name']) : '';

if ($projectName === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Project name is required']);
    exit;
}

// Check if Projects table has a Status column; if so, default new rows to 'Ongoing'
$hasStatus = false;
try {
    $colRes = $conn->query("SHOW COLUMNS FROM `Projects` LIKE 'Status'");
    if ($colRes && $colRes->num_rows > 0) {
        $hasStatus = true;
    }
} catch (Exception $e) {
    $hasStatus = false;
}

try {
    // Check if Display_Order column exists; if so assign MAX(Display_Order)+1 to new project
    $hasDisplayOrder = false;
    try {
        $colRes = $conn->query("SHOW COLUMNS FROM `Projects` LIKE 'Display_Order'");
        if ($colRes && $colRes->num_rows > 0) $hasDisplayOrder = true;
    } catch (Exception $e) { $hasDisplayOrder = false; }

    // New projects go to the bottom of the list. MySQL can't read MAX() from the
    // table it is inserting into in the same statement, so read it first.
    $cols = ['Project_Name'];
    $vals = [$projectName];
    if ($hasStatus) { $cols[] = 'Status'; $vals[] = 'Ongoing'; }
    if ($hasDisplayOrder) {
        $cols[] = 'Display_Order';
        $vals[] = (string)((int)$conn->query('SELECT COALESCE(MAX(`Display_Order`), 0) + 1 FROM `Projects`')->fetch_row()[0]);
    }
    $stmt = $conn->prepare('INSERT INTO `Projects` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
    $stmt->bind_param(str_repeat('s', count($vals)), ...$vals);

    if (!$stmt->execute()) {
        $msg = $stmt->error ?: 'Insert failed';
        $stmt->close();
        throw new Exception($msg);
    }

    $newId = $stmt->insert_id;
    $stmt->close();
    project_activity_log($conn, (int)$newId, $projectName, 'created');

    echo json_encode(['success' => true, 'project_id' => $newId, 'project_name' => $projectName]);
    exit;
} catch (Throwable $e) {
    error_log('project_checklist create_project_checklist: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to create project']);
    exit;
}
