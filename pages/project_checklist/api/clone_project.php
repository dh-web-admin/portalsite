<?php
/**
 * Copies a project as "Copy of …", placed directly below the original.
 */
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../../../src/project_activity.php';
header('Content-Type: application/json; charset=utf-8');

require_edit_api('project_checklist');

$project_id = isset($_POST['project_id']) ? intval($_POST['project_id']) : 0;
if ($project_id <= 0) {
  http_response_code(400);
  echo json_encode(['success' => false, 'message' => 'Missing project id']);
  exit;
}

try {
  $sel = $conn->prepare('SELECT * FROM `Projects` WHERE `Project_ID` = ? LIMIT 1');
  $sel->bind_param('i', $project_id);
  $sel->execute();
  $row = $sel->get_result()->fetch_assoc();
  $sel->close();
  if (!$row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Project not found']);
    exit;
  }

  $originalName = (string)($row['Project_Name'] ?? '');
  project_activity_ensure($conn); // before the transaction

  // The copy gets its own id and fresh created/updated dates.
  unset($row['Project_ID'], $row['created_at'], $row['updated_at']);
  $row['Project_Name'] = 'Copy of ' . ($row['Project_Name'] ?? 'Project');
  if (($row['Anticipated_Start_Date'] ?? null) === '0000-00-00') $row['Anticipated_Start_Date'] = null;

  $conn->begin_transaction();
  if (array_key_exists('Display_Order', $row)) {
    // Make room directly below the original.
    $order = (int)$row['Display_Order'];
    $shift = $conn->prepare('UPDATE `Projects` SET `Display_Order` = `Display_Order` + 1 WHERE `Display_Order` > ?');
    $shift->bind_param('i', $order);
    $shift->execute();
    $shift->close();
    $row['Display_Order'] = $order + 1;
  }

  $cols = array_keys($row);
  $sql = 'INSERT INTO `Projects` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
  $stmt = $conn->prepare($sql);
  $values = array_values($row);
  $stmt->bind_param(str_repeat('s', count($values)), ...$values);
  $stmt->execute();
  $newId = $stmt->insert_id;
  $stmt->close();
  $conn->commit();
  project_activity_log($conn, (int)$newId, (string)$row['Project_Name'], 'copied', null, $originalName, null);

  echo json_encode(['success' => true, 'message' => 'Cloned', 'new_id' => $newId]);
} catch (Throwable $e) {
  try { $conn->rollback(); } catch (Throwable $_) {}
  error_log('project_checklist clone_project: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => 'Failed to clone project']);
}
