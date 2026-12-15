<?php
/**
 * Saves one Project Checklist cell (used by the Cancel / Complete / Continue buttons).
 */
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../columns.php';
require_once __DIR__ . '/../../../src/project_activity.php';

header('Content-Type: application/json; charset=utf-8');

require_edit_api('project_checklist');

$project_id = isset($_POST['project_id']) ? intval($_POST['project_id']) : 0;
$column = isset($_POST['column']) ? trim((string)$_POST['column']) : '';
$value = $_POST['value'] ?? '';

if ($project_id <= 0 || $column === '') {
  http_response_code(400);
  echo json_encode(['success' => false, 'message' => 'Missing parameters']);
  exit;
}

try {
  $clean = project_checklist_clean_value($conn, $column, $value);
  if (!$clean['ok']) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $clean['message']]);
    exit;
  }
  $before = project_activity_snapshot($conn, [$project_id], [$column]);
  // Column name is safe here: it passed the PROJECT_CHECKLIST_COLUMNS check above.
  $stmt = $conn->prepare("UPDATE `Projects` SET `$column` = ? WHERE `Project_ID` = ? LIMIT 1");
  $stmt->bind_param('si', $clean['value'], $project_id);
  $stmt->execute();
  $stmt->close();
  project_activity_log_cells($conn, $before, [['project_id' => $project_id, 'column' => $column, 'value' => $clean['value']]], PROJECT_CHECKLIST_COLUMNS);
  echo json_encode(['success' => true, 'message' => 'Saved', 'value' => $clean['value']]);
} catch (Throwable $e) {
  error_log('project_checklist update_project_cell: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => 'Save failed']);
}
