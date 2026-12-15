<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
// Indicate this is an API endpoint to prevent UI injection from permissions helper
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../../../src/project_activity.php';
header('Content-Type: application/json; charset=utf-8');

require_edit_api('project_checklist');

$project_id = isset($_POST['project_id']) ? intval($_POST['project_id']) : 0;
$new_name = isset($_POST['new_name']) ? trim($_POST['new_name']) : '';

if ($project_id <= 0 || $new_name === '') {
  http_response_code(400);
  echo json_encode(['success' => false, 'message' => 'Missing parameters']);
  exit;
}

$oldName = (string)(project_activity_snapshot($conn, [$project_id], [])[$project_id]['Project_Name'] ?? '');

$stmt = $conn->prepare('UPDATE `Projects` SET `Project_Name` = ? WHERE `Project_ID` = ? LIMIT 1');
if (!$stmt) {
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => 'DB prepare failed']);
  exit;
}
$stmt->bind_param('si', $new_name, $project_id);
if ($stmt->execute()) {
  if ($oldName !== $new_name) project_activity_log($conn, $project_id, $new_name, 'renamed', null, $oldName, $new_name);
  echo json_encode(['success' => true, 'message' => 'Renamed']);
} else {
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => 'Rename failed']);
}
$stmt->close();
?>