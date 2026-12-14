<?php
/**
 * Saves every changed Project Checklist cell from Edit mode in one go.
 * Every cell is checked first; if any is invalid nothing is saved and the bad cells are listed.
 */
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../partials/permissions.php';
require_once __DIR__ . '/../columns.php';

header('Content-Type: application/json; charset=utf-8');

require_edit_api('project_checklist');

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data) || empty($data['changes']) || !is_array($data['changes'])) {
  http_response_code(400);
  echo json_encode(['success' => false, 'message' => 'Invalid payload']);
  exit;
}

try {
  $clean = [];
  $invalid = [];
  foreach ($data['changes'] as $c) {
    if (!is_array($c) || !isset($c['project_id'], $c['column']) || !array_key_exists('value', $c)) {
      http_response_code(400);
      echo json_encode(['success' => false, 'message' => 'Invalid change item']);
      exit;
    }
    $pid = intval($c['project_id']);
    $col = (string)$c['column'];
    $check = project_checklist_clean_value($conn, $col, $c['value']);
    if (!$check['ok']) {
      $invalid[] = ['project_id' => $pid, 'column' => $col, 'message' => $check['message']];
    } else {
      $clean[] = ['project_id' => $pid, 'column' => $col, 'value' => $check['value']];
    }
  }

  if ($invalid) {
    http_response_code(400);
    echo json_encode([
      'success' => false,
      'message' => implode("\n", array_unique(array_column($invalid, 'message'))),
      'invalid' => $invalid,
    ]);
    exit;
  }

  $conn->begin_transaction();
  foreach ($clean as $c) {
    // Column name is safe here: it passed the PROJECT_CHECKLIST_COLUMNS check above.
    $stmt = $conn->prepare("UPDATE `Projects` SET `{$c['column']}` = ? WHERE `Project_ID` = ? LIMIT 1");
    $stmt->bind_param('si', $c['value'], $c['project_id']);
    $stmt->execute();
    $stmt->close();
  }
  $conn->commit();
  echo json_encode(['success' => true, 'results' => $clean]);
} catch (Throwable $e) {
  try { $conn->rollback(); } catch (Throwable $_) {}
  error_log('project_checklist update_project_cells: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => 'Failed to save changes']);
}
