<?php
/**
 * Scheduling — project calendar with day/week/month views and uploads.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

$formError = '';

$conn->query("CREATE TABLE IF NOT EXISTS scheduled_projects (
  project_id INT AUTO_INCREMENT PRIMARY KEY,
  project_name VARCHAR(255) NOT NULL,
  `start` DATETIME NOT NULL,
  `end` DATETIME NOT NULL,
  exclude_weekends TINYINT(1) NOT NULL DEFAULT 0,
  location VARCHAR(255) DEFAULT ''
  ,details TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query('CREATE TABLE IF NOT EXISTS scheduled_project_details (
  project_id INT NOT NULL,
  `day` DATE NOT NULL,
  equipments TEXT NULL,
  personnel TEXT NULL,
  PRIMARY KEY (project_id, `day`),
  CONSTRAINT fk_scheduled_project_details_project FOREIGN KEY (project_id)
    REFERENCES scheduled_projects(project_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

require_once __DIR__ . '/project_uploads.php';
project_uploads_ensure_schema($conn);
// Images staged in the "Add Project" modal hang on this key until the project exists.
$noteUploadDraftKey = bin2hex(random_bytes(12));
project_uploads_purge_stale_drafts($conn);

// URL prefix the app is mounted on ('' in production, '/portalsite' under XAMPP),
// so /api and /uploads links resolve in both environments.
$appBaseUrl = preg_replace('#/pages/scheduling/[^/]*$#', '', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
if ($appBaseUrl === '/') { $appBaseUrl = ''; }

$startColumnSql = '`start`';
$endColumnSql = '`end`';
$projectColumns = [];
$colsRes = $conn->query('SHOW COLUMNS FROM scheduled_projects');
if ($colsRes) {
  while ($col = $colsRes->fetch_assoc()) {
    if (!empty($col['Field'])) {
      $projectColumns[$col['Field']] = true;
    }
  }
}
if (!isset($projectColumns['start']) && isset($projectColumns['start_datetime'])) {
  $startColumnSql = '`start_datetime`';
}
if (!isset($projectColumns['end']) && isset($projectColumns['end_datetime'])) {
  $endColumnSql = '`end_datetime`';
}
// Ensure exclude_weekends column exists for older schemas
if (!isset($projectColumns['exclude_weekends'])) {
  $conn->query("ALTER TABLE scheduled_projects ADD COLUMN exclude_weekends TINYINT(1) NOT NULL DEFAULT 0");
  $projectColumns['exclude_weekends'] = true;
}
// Ensure location column exists for older schemas
if (!isset($projectColumns['location'])) {
  $conn->query("ALTER TABLE scheduled_projects ADD COLUMN location VARCHAR(255) DEFAULT ''");
  $projectColumns['location'] = true;
}
// Ensure details column exists for older schemas
if (!isset($projectColumns['details'])) {
  $conn->query("ALTER TABLE scheduled_projects ADD COLUMN details TEXT NULL");
  $projectColumns['details'] = true;
}
// Ensure project_coordinates column exists for older schemas
if (!isset($projectColumns['project_coordinates'])) {
  $conn->query("ALTER TABLE scheduled_projects ADD COLUMN project_coordinates VARCHAR(120) NULL");
  $projectColumns['project_coordinates'] = true;
}

// Optional project-detail columns (Project Information / Owner / Accommodation /
// General Contractor). Only the ones that exist in the table are read/written.
$projectMetaTextColumns = array_values(array_filter([
  'project_address', 'project_city', 'project_state', 'project_coordinates',
  'hotel_name', 'hotel_address', 'hotel_confirmation', 'hotel_phone',
  'owner_name', 'owner_email', 'owner_address', 'owner_contact_name', 'owner_phone',
  'contractor_name', 'contractor_email', 'contractor_address', 'contractor_contact_name', 'contractor_phone',
], function ($c) use ($projectColumns) { return isset($projectColumns[$c]); }));
$projectMetaIntColumns = array_values(array_filter(['hotel_rooms'], function ($c) use ($projectColumns) { return isset($projectColumns[$c]); }));
$projectMetaBoolColumns = array_values(array_filter(['taxable', 'certified', 'permit'], function ($c) use ($projectColumns) { return isset($projectColumns[$c]); }));
$projectMetaAllColumns = array_merge($projectMetaTextColumns, $projectMetaIntColumns, $projectMetaBoolColumns);

// Normalize a POSTed value for one meta column.
function scheduling_meta_value_for($col, $raw, $intCols, $boolCols) {
  $s = trim((string)$raw);
  if (in_array($col, $boolCols, true)) {
    $lc = strtolower($s);
    if ($lc === 'yes' || $s === '1') return 1;
    if ($lc === 'no' || $s === '0') return 0;
    return null;
  }
  if (in_array($col, $intCols, true)) {
    return ($s === '' || !is_numeric($s)) ? null : (int)$s;
  }
  return ($s === '') ? null : $s;
}

// If the table existed previously without a `day` column, add it and migrate existing rows
$colsRes = $conn->query("SHOW COLUMNS FROM scheduled_project_details LIKE 'day'");
if ($colsRes && $colsRes->num_rows === 0) {
  // add the day column with a temporary default
  $conn->query("ALTER TABLE scheduled_project_details ADD COLUMN `day` DATE NOT NULL DEFAULT '1970-01-01'");
  // populate day with the project's start date where possible
  $conn->query('UPDATE scheduled_project_details spd JOIN scheduled_projects sp ON spd.project_id = sp.project_id SET spd.`day` = DATE(sp.' . $startColumnSql . ')');
  // change primary key to (project_id, day)
  $conn->query('ALTER TABLE scheduled_project_details DROP PRIMARY KEY, ADD PRIMARY KEY (project_id, `day`)');
  // remove temporary default (set to no default)
  $conn->query("ALTER TABLE scheduled_project_details MODIFY COLUMN `day` DATE NOT NULL");
}

// Bulk save handler to persist client-side per-day details in one request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'bulk_save_project_details') {
  header('Content-Type: application/json; charset=utf-8');
  try {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['entries']) || !is_array($data['entries'])) {
      http_response_code(400);
      echo json_encode(['success' => false, 'message' => 'Invalid payload']);
      exit();
    }

    $stmt = $conn->prepare('INSERT INTO scheduled_project_details (project_id, `day`, equipments, personnel) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE equipments = VALUES(equipments), personnel = VALUES(personnel)');
    if (!$stmt) {
      throw new Exception('Unable to prepare statement');
    }

    foreach ($data['entries'] as $entry) {
      $projectId = isset($entry['project_id']) ? (int)$entry['project_id'] : 0;
      $day = isset($entry['day']) ? trim((string)$entry['day']) : '';
      $equipments = isset($entry['equipments']) ? (string)$entry['equipments'] : '';
      $personnel = isset($entry['personnel']) ? (string)$entry['personnel'] : '';

      if ($projectId <= 0 || $day === '') {
        continue;
      }

      $stmt->bind_param('isss', $projectId, $day, $equipments, $personnel);
      $stmt->execute();
    }
    $stmt->close();

    echo json_encode(['success' => true]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to save details']);
    exit();
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_project_requirement') {
  header('Content-Type: application/json; charset=utf-8');

  $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
  $kind = trim((string)($_POST['kind'] ?? ''));
  $value = trim((string)($_POST['value'] ?? ''));

  if ($projectId <= 0 || ($kind !== 'equipments' && $kind !== 'personnel') || $value === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
  }

  try {
    $existsStmt = $conn->prepare('SELECT project_id FROM scheduled_projects WHERE project_id = ? LIMIT 1');
    if (!$existsStmt) {
      throw new Exception('Prepare failed');
    }
    $existsStmt->bind_param('i', $projectId);
    $existsStmt->execute();
    $existsRes = $existsStmt->get_result();
    $projectExists = $existsRes && $existsRes->fetch_assoc();
    $existsStmt->close();

    if (!$projectExists) {
      http_response_code(404);
      echo json_encode(['success' => false, 'message' => 'Project not found']);
      exit();
    }

    // determine target day (optional POST param 'day'), otherwise use project's start date
    $day = isset($_POST['day']) ? trim($_POST['day']) : null;
    if ($day === null || $day === '') {
      $projStmt = $conn->prepare('SELECT ' . $startColumnSql . ' AS start FROM scheduled_projects WHERE project_id = ? LIMIT 1');
      $projStmt->bind_param('i', $projectId);
      $projStmt->execute();
      $projRes = $projStmt->get_result();
      $projRow = $projRes ? $projRes->fetch_assoc() : null;
      $projStmt->close();
      $day = $projRow && !empty($projRow['start']) ? date('Y-m-d', strtotime($projRow['start'])) : date('Y-m-d');
    }

    // A requirement belongs to the selected day only; assignments on other project days stay unchanged.
    $projectDays = [$day];

    if (empty($projectDays)) {
      $projRangeStmt = $conn->prepare('SELECT ' . $startColumnSql . ' AS start, ' . $endColumnSql . ' AS end FROM scheduled_projects WHERE project_id = ? LIMIT 1');
      if (!$projRangeStmt) {
        throw new Exception('Unable to fetch project date range');
      }
      $projRangeStmt->bind_param('i', $projectId);
      $projRangeStmt->execute();
      $projRangeRes = $projRangeStmt->get_result();
      $projRangeRow = $projRangeRes ? $projRangeRes->fetch_assoc() : null;
      $projRangeStmt->close();

      if ($projRangeRow && !empty($projRangeRow['start']) && !empty($projRangeRow['end'])) {
        $cursor = new DateTimeImmutable(date('Y-m-d', strtotime($projRangeRow['start'])));
        $end = new DateTimeImmutable(date('Y-m-d', strtotime($projRangeRow['end'])));
        while ($cursor <= $end) {
          $projectDays[] = $cursor->format('Y-m-d');
          $cursor = $cursor->modify('+1 day');
        }
      }
    }

    if (empty($projectDays)) {
      $projectDays = [$day];
    }

    $ensureStmt = $conn->prepare('INSERT INTO scheduled_project_details (project_id, `day`, equipments, personnel) VALUES (?, ?, "", "") ON DUPLICATE KEY UPDATE project_id = project_id');
    if (!$ensureStmt) {
      throw new Exception('Unable to ensure project details row');
    }
    foreach ($projectDays as $projectDay) {
      $ensureStmt->bind_param('is', $projectId, $projectDay);
      $ensureStmt->execute();
    }
    $ensureStmt->close();

    $dayResults = [];
    foreach ($projectDays as $projectDay) {
      $detailsStmt = $conn->prepare('SELECT COALESCE(equipments, "") AS equipments, COALESCE(personnel, "") AS personnel FROM scheduled_project_details WHERE project_id = ? AND `day` = ? LIMIT 1');
      if (!$detailsStmt) {
        throw new Exception('Unable to fetch project details');
      }
      $detailsStmt->bind_param('is', $projectId, $projectDay);
      $detailsStmt->execute();
      $detailsRes = $detailsStmt->get_result();
      $details = $detailsRes ? $detailsRes->fetch_assoc() : ['equipments' => '', 'personnel' => ''];
      $detailsStmt->close();

      $currentCsv = isset($details[$kind]) ? (string)$details[$kind] : '';
      $items = array_values(array_filter(array_map('trim', explode(',', $currentCsv)), function ($item) {
        return $item !== '';
      }));

      if (!in_array($value, $items, true)) {
        $items[] = $value;
      }
      $updatedCsv = implode(', ', $items);

      if ($kind === 'equipments') {
        $updateStmt = $conn->prepare('UPDATE scheduled_project_details SET equipments = ? WHERE project_id = ? AND `day` = ?');
      } else {
        $updateStmt = $conn->prepare('UPDATE scheduled_project_details SET personnel = ? WHERE project_id = ? AND `day` = ?');
      }
      if (!$updateStmt) {
        throw new Exception('Unable to update project details');
      }
      $updateStmt->bind_param('sis', $updatedCsv, $projectId, $projectDay);
      $updateStmt->execute();
      $updateStmt->close();
      $details[$kind] = $updatedCsv;

      $dayResults[] = [
        'day' => $projectDay,
        'equipments' => (string)($details['equipments'] ?? ''),
        'personnel' => (string)($details['personnel'] ?? '')
      ];
    }

    $selectedFinalStmt = $conn->prepare('SELECT COALESCE(equipments, "") AS equipments, COALESCE(personnel, "") AS personnel FROM scheduled_project_details WHERE project_id = ? AND `day` = ? LIMIT 1');
    if (!$selectedFinalStmt) {
      throw new Exception('Unable to fetch updated details');
    }
    $selectedFinalStmt->bind_param('is', $projectId, $day);
    $selectedFinalStmt->execute();
    $selectedFinalRes = $selectedFinalStmt->get_result();
    $selectedFinalDetails = $selectedFinalRes ? $selectedFinalRes->fetch_assoc() : ['equipments' => '', 'personnel' => ''];
    $selectedFinalStmt->close();

    echo json_encode([
      'success' => true,
      'equipments' => (string)($selectedFinalDetails['equipments'] ?? ''),
      'personnel' => (string)($selectedFinalDetails['personnel'] ?? ''),
      'days' => $dayResults
    ]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to update requirement']);
    exit();
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove_project_requirement') {
  header('Content-Type: application/json; charset=utf-8');

  $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
  $kind = trim((string)($_POST['kind'] ?? ''));
  $value = trim((string)($_POST['value'] ?? ''));

  if ($projectId <= 0 || ($kind !== 'equipments' && $kind !== 'personnel') || $value === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
  }

  try {
    // determine target day (optional POST param 'day'), otherwise use project's start date
    $day = isset($_POST['day']) ? trim($_POST['day']) : null;
    if ($day === null || $day === '') {
      $projStmt = $conn->prepare('SELECT ' . $startColumnSql . ' AS start FROM scheduled_projects WHERE project_id = ? LIMIT 1');
      $projStmt->bind_param('i', $projectId);
      $projStmt->execute();
      $projRes = $projStmt->get_result();
      $projRow = $projRes ? $projRes->fetch_assoc() : null;
      $projStmt->close();
      $day = $projRow && !empty($projRow['start']) ? date('Y-m-d', strtotime($projRow['start'])) : date('Y-m-d');
    }

    $detailsStmt = $conn->prepare('SELECT COALESCE(equipments, "") AS equipments, COALESCE(personnel, "") AS personnel FROM scheduled_project_details WHERE project_id = ? AND `day` = ? LIMIT 1');
    if (!$detailsStmt) {
      throw new Exception('Unable to fetch project details');
    }
    $detailsStmt->bind_param('is', $projectId, $day);
    $detailsStmt->execute();
    $detailsRes = $detailsStmt->get_result();
    $details = $detailsRes ? $detailsRes->fetch_assoc() : null;
    $detailsStmt->close();

    if (!$details) {
      http_response_code(404);
      echo json_encode(['success' => false, 'message' => 'Project details not found']);
      exit();
    }

    $currentCsv = isset($details[$kind]) ? (string)$details[$kind] : '';
    $items = array_values(array_filter(array_map('trim', explode(',', $currentCsv)), function ($item) {
      return $item !== '';
    }));

    $items = array_values(array_filter($items, function ($item) use ($value) {
      return $item !== $value;
    }));

    $updatedCsv = implode(', ', $items);
    if ($kind === 'equipments') {
      $updateStmt = $conn->prepare('UPDATE scheduled_project_details SET equipments = ? WHERE project_id = ? AND `day` = ?');
    } else {
      $updateStmt = $conn->prepare('UPDATE scheduled_project_details SET personnel = ? WHERE project_id = ? AND `day` = ?');
    }
    if (!$updateStmt) {
      throw new Exception('Unable to update project details');
    }
    $updateStmt->bind_param('sis', $updatedCsv, $projectId, $day);
    $updateStmt->execute();
    $updateStmt->close();

    $finalStmt = $conn->prepare('SELECT COALESCE(equipments, "") AS equipments, COALESCE(personnel, "") AS personnel FROM scheduled_project_details WHERE project_id = ? AND `day` = ? LIMIT 1');
    if (!$finalStmt) {
      throw new Exception('Unable to fetch updated details');
    }
    $finalStmt->bind_param('is', $projectId, $day);
    $finalStmt->execute();
    $finalRes = $finalStmt->get_result();
    $finalDetails = $finalRes ? $finalRes->fetch_assoc() : ['equipments' => '', 'personnel' => ''];
    $finalStmt->close();

    echo json_encode([
      'success' => true,
      'equipments' => (string)($finalDetails['equipments'] ?? ''),
      'personnel' => (string)($finalDetails['personnel'] ?? '')
    ]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to remove requirement']);
    exit();
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_scheduled_project') {
  header('Content-Type: application/json; charset=utf-8');

  $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
  if ($projectId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid project id']);
    exit();
  }

  try {
    // The upload rows go with the project (FK cascade); drop their files too.
    foreach (project_uploads_list($conn, $projectId) as $noteImage) {
      project_uploads_unlink((string)$noteImage['filename']);
    }

    $stmtDelete = $conn->prepare('DELETE FROM scheduled_projects WHERE project_id = ? LIMIT 1');
    if (!$stmtDelete) {
      throw new Exception('Unable to prepare delete');
    }
    $stmtDelete->bind_param('i', $projectId);
    $stmtDelete->execute();
    $deleted = $stmtDelete->affected_rows > 0;
    $stmtDelete->close();

    if (!$deleted) {
      http_response_code(404);
      echo json_encode(['success' => false, 'message' => 'Project not found']);
      exit();
    }

    echo json_encode(['success' => true]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to delete project']);
    exit();
  }
}

// Delete a single scheduled_project_details row for a project on a specific day
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_project_day') {
  header('Content-Type: application/json; charset=utf-8');
  $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
  $day = isset($_POST['day']) ? trim((string)$_POST['day']) : '';
  if ($projectId <= 0 || $day === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit();
  }

  // basic YYYY-MM-DD validation
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid date']);
    exit();
  }

  try {
    $delStmt = $conn->prepare('DELETE FROM scheduled_project_details WHERE project_id = ? AND `day` = ? LIMIT 1');
    if (!$delStmt) {
      throw new Exception('Unable to prepare delete');
    }
    $delStmt->bind_param('is', $projectId, $day);
    $delStmt->execute();
    $deleted = $delStmt->affected_rows > 0;
    $delStmt->close();

    if (!$deleted) {
      http_response_code(404);
      echo json_encode(['success' => false, 'message' => 'Day not found']);
      exit();
    }

    echo json_encode(['success' => true]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to delete day']);
    exit();
  }
}

// Update project meta (location shared across all days)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_project_meta') {
  header('Content-Type: application/json; charset=utf-8');
  $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
  $location = isset($_POST['location']) ? trim((string)$_POST['location']) : '';
  $details = isset($_POST['details']) ? trim((string)$_POST['details']) : '';
  if ($projectId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid project id']);
    exit();
  }

  try {
    $up = $conn->prepare('UPDATE scheduled_projects SET location = ?, details = ? WHERE project_id = ? LIMIT 1');
    if (!$up) throw new Exception('Unable to prepare update');
    $up->bind_param('ssi', $location, $details, $projectId);
    $up->execute();
    $ok = $up->affected_rows >= 0; // 0 may mean no change but request succeeded
    $up->close();
    if (!$ok) {
      http_response_code(500);
      echo json_encode(['success' => false, 'message' => 'Unable to update']);
      exit();
    }

    echo json_encode(['success' => true, 'location' => $location, 'details' => $details]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to update project']);
    exit();
  }
}

// Replace the full set of scheduled days for a project (calendar edit in the
// Project Details modal). Adds detail rows for newly-selected days, removes rows
// for unselected days, and keeps the legacy start/end range columns in sync.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_project_days') {
  header('Content-Type: application/json; charset=utf-8');

  $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
  $daysRaw = json_decode((string)($_POST['days'] ?? '[]'), true);
  if (!is_array($daysRaw)) {
    $daysRaw = [];
  }

  $daySet = [];
  foreach ($daysRaw as $candidate) {
    if (!is_string($candidate)) {
      continue;
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $candidate);
    if ($parsed && $parsed->format('Y-m-d') === $candidate) {
      $daySet[$candidate] = true;
    }
  }
  $days = array_keys($daySet);
  sort($days);

  if ($projectId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid project id']);
    exit();
  }
  if (empty($days)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A project must keep at least one scheduled day']);
    exit();
  }

  try {
    $existsStmt = $conn->prepare('SELECT project_id FROM scheduled_projects WHERE project_id = ? LIMIT 1');
    if (!$existsStmt) {
      throw new Exception('Prepare failed');
    }
    $existsStmt->bind_param('i', $projectId);
    $existsStmt->execute();
    $projectExists = ($existsRes = $existsStmt->get_result()) && $existsRes->fetch_assoc();
    $existsStmt->close();
    if (!$projectExists) {
      http_response_code(404);
      echo json_encode(['success' => false, 'message' => 'Project not found']);
      exit();
    }

    $existingDays = [];
    $existingStmt = $conn->prepare('SELECT `day` FROM scheduled_project_details WHERE project_id = ?');
    if (!$existingStmt) {
      throw new Exception('Prepare failed');
    }
    $existingStmt->bind_param('i', $projectId);
    $existingStmt->execute();
    $existingRes = $existingStmt->get_result();
    while ($existingRes && ($existingRow = $existingRes->fetch_assoc())) {
      $existingDays[] = (string)$existingRow['day'];
    }
    $existingStmt->close();

    $daysToRemove = array_values(array_filter($existingDays, function ($day) use ($daySet) {
      return !isset($daySet[$day]);
    }));

    $conn->begin_transaction();
    try {
      $ensureStmt = $conn->prepare('INSERT INTO scheduled_project_details (project_id, `day`, equipments, personnel) VALUES (?, ?, "", "") ON DUPLICATE KEY UPDATE project_id = project_id');
      if (!$ensureStmt) {
        throw new Exception('Prepare failed');
      }
      foreach ($days as $day) {
        $ensureStmt->bind_param('is', $projectId, $day);
        $ensureStmt->execute();
      }
      $ensureStmt->close();

      if (!empty($daysToRemove)) {
        $removeStmt = $conn->prepare('DELETE FROM scheduled_project_details WHERE project_id = ? AND `day` = ?');
        if (!$removeStmt) {
          throw new Exception('Prepare failed');
        }
        foreach ($daysToRemove as $day) {
          $removeStmt->bind_param('is', $projectId, $day);
          $removeStmt->execute();
        }
        $removeStmt->close();
      }

      $startDb = $days[0] . ' 07:00:00';
      $endDb = $days[count($days) - 1] . ' 18:00:00';
      $rangeStmt = $conn->prepare('UPDATE scheduled_projects SET ' . $startColumnSql . ' = ?, ' . $endColumnSql . ' = ? WHERE project_id = ?');
      if (!$rangeStmt) {
        throw new Exception('Prepare failed');
      }
      $rangeStmt->bind_param('ssi', $startDb, $endDb, $projectId);
      $rangeStmt->execute();
      $rangeStmt->close();

      $conn->commit();
    } catch (Throwable $inner) {
      $conn->rollback();
      throw $inner;
    }

    $rows = [];
    $rowsStmt = $conn->prepare('SELECT `day`, COALESCE(equipments, "") AS equipments, COALESCE(personnel, "") AS personnel FROM scheduled_project_details WHERE project_id = ? ORDER BY `day` ASC');
    $rowsStmt->bind_param('i', $projectId);
    $rowsStmt->execute();
    $rowsRes = $rowsStmt->get_result();
    while ($rowsRes && ($row = $rowsRes->fetch_assoc())) {
      $rows[] = [
        'day' => (string)$row['day'],
        'equipments' => (string)$row['equipments'],
        'personnel' => (string)$row['personnel']
      ];
    }
    $rowsStmt->close();

    echo json_encode([
      'success' => true,
      'days' => $rows,
      'start' => $startDb,
      'end' => $endDb
    ]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to update project days']);
    exit();
  }
}

// When "Add Project" pulls from an existing project, gather Project Information +
// General Contractor details from Bid Tracking (bids + winning general_contractor)
// and the Project Checklist (Projects), flagging fields where the two disagree.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'import_existing_project') {
  header('Content-Type: application/json; charset=utf-8');
  try {
    $checklistId = isset($_GET['project_id']) ? (int)$_GET['project_id'] : 0;
    $rawName = isset($_GET['project_name']) ? trim((string)$_GET['project_name']) : '';

    $tableExists = function ($t) use ($conn) {
      $r = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'");
      return $r && $r->num_rows > 0;
    };
    $lower = function ($row) { return is_array($row) ? array_change_key_case($row, CASE_LOWER) : []; };

    // --- Project Checklist row ---
    $checklist = null;
    if ($checklistId > 0 && $tableExists('Projects')) {
      $st = $conn->prepare('SELECT * FROM Projects WHERE Project_ID = ? LIMIT 1');
      if ($st) {
        $st->bind_param('i', $checklistId);
        $st->execute();
        $rs = $st->get_result();
        $checklist = $rs ? $rs->fetch_assoc() : null;
        $st->close();
      }
    }
    $cl = $lower($checklist);
    $checklistName = $checklist ? (string)($cl['project_name'] ?? '') : $rawName;

    // Checklist names are often stored as "260007 - Project Name".
    $dhss = '';
    $cleanName = trim($checklistName);
    if (preg_match('/^\s*([0-9]{3,})\s*[-\x{2013}\x{2014}]\s*(.+)$/u', $checklistName, $mm)) {
      $dhss = trim($mm[1]);
      $cleanName = trim($mm[2]);
    } elseif (preg_match('/\b([0-9]{5,6})\b/', $checklistName, $mm2)) {
      // Fallback: a 5-6 digit project number embedded anywhere in the name.
      $dhss = $mm2[1];
    }

    // --- Bid Tracking row ---
    $bid = null;
    if ($tableExists('bids')) {
      if ($dhss !== '') {
        $st = $conn->prepare('SELECT * FROM bids WHERE dhss_project_number = ? OR TRIM(LEADING "0" FROM dhss_project_number) = TRIM(LEADING "0" FROM ?) ORDER BY bid_id DESC LIMIT 1');
        if ($st) { $st->bind_param('ss', $dhss, $dhss); $st->execute(); $rs = $st->get_result(); $bid = $rs ? $rs->fetch_assoc() : null; $st->close(); }
      }
      if (!$bid && $cleanName !== '') {
        $st = $conn->prepare('SELECT * FROM bids WHERE LOWER(TRIM(project_name)) = LOWER(TRIM(?)) ORDER BY bid_id DESC LIMIT 1');
        if ($st) { $st->bind_param('s', $cleanName); $st->execute(); $rs = $st->get_result(); $bid = $rs ? $rs->fetch_assoc() : null; $st->close(); }
      }
    }
    $bl = $lower($bid);
    $bidDhss = $bid ? trim((string)($bl['dhss_project_number'] ?? '')) : $dhss;

    // --- Winning general contractor for that project ---
    $gc = null;
    if ($tableExists('general_contractor') && $bidDhss !== '') {
      $st = $conn->prepare('SELECT * FROM general_contractor WHERE dhss_project_number = ? OR TRIM(LEADING "0" FROM dhss_project_number) = TRIM(LEADING "0" FROM ?) ORDER BY (COALESCE(winner, 0) = 1) DESC, id ASC LIMIT 1');
      if ($st) { $st->bind_param('ss', $bidDhss, $bidDhss); $st->execute(); $rs = $st->get_result(); $gc = $rs ? $rs->fetch_assoc() : null; $st->close(); }
    }
    $gl = $lower($gc);

    // --- Merge candidate values per target field ---
    $normVal = function ($v) { return strtolower(trim(preg_replace('/\s+/', ' ', (string)$v))); };
    $mkField = function (array $candidates) use ($normVal) {
      $seen = [];
      $uniq = [];
      foreach ($candidates as $c) {
        $val = trim((string)($c['value'] ?? ''));
        if ($val === '') continue;
        $k = $normVal($val);
        if (isset($seen[$k])) continue;
        $seen[$k] = true;
        $uniq[] = ['source' => (string)$c['source'], 'value' => $val];
      }
      if (count($uniq) === 0) return null;
      if (count($uniq) === 1) return ['value' => $uniq[0]['value'], 'source' => $uniq[0]['source'], 'conflict' => false];
      return ['conflict' => true, 'options' => $uniq];
    };

    $gcName = trim((string)($gl['general_contractor_name'] ?? ''));
    if ($gcName === '') $gcName = trim((string)($gl['general_contractor'] ?? ''));

    $fields = [];
    $fields['project_address']   = $mkField([['source' => 'Bid Tracking', 'value' => $bl['project_address'] ?? '']]);
    $fields['project_city']      = $mkField([
      ['source' => 'Bid Tracking', 'value' => $bl['project_city'] ?? ''],
      ['source' => 'Project Checklist', 'value' => $cl['city'] ?? ''],
    ]);
    $fields['project_state']     = $mkField([
      ['source' => 'Bid Tracking', 'value' => $bl['project_state'] ?? ''],
      ['source' => 'Project Checklist', 'value' => $cl['state'] ?? ''],
    ]);
    $fields['project_coordinates'] = $mkField([['source' => 'Bid Tracking', 'value' => $bl['project_coordinates'] ?? '']]);
    $fields['contractor_name']   = $mkField([
      ['source' => 'Bid Tracking (winning contractor)', 'value' => $gcName],
      ['source' => 'Project Checklist (Client)', 'value' => $cl['client'] ?? ''],
    ]);
    $fields['contractor_email']  = $mkField([['source' => 'Bid Tracking (winning contractor)', 'value' => $gl['general_contractor_email'] ?? '']]);
    $fields['contractor_address'] = $mkField([['source' => 'Bid Tracking (winning contractor)', 'value' => $gl['general_contractor_address'] ?? '']]);
    $fields['contractor_phone']  = $mkField([['source' => 'Bid Tracking (winning contractor)', 'value' => $gl['general_contractor_number'] ?? '']]);

    $fields = array_filter($fields, function ($f) { return $f !== null; });

    echo json_encode([
      'success' => true,
      'clean_name' => $cleanName,
      'dhss' => $bidDhss,
      'found' => [
        'checklist' => $checklist !== null,
        'bid' => $bid !== null,
        'gc' => $gc !== null,
      ],
      'fields' => (object) $fields,
    ]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to import project info']);
    exit();
  }
}

// Save the Project Details modal's editable fields (name, notes, and every
// Project Information / Owner / Accommodation / General Contractor field).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'save_project_meta') {
  header('Content-Type: application/json; charset=utf-8');
  try {
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true);
    if (!is_array($payload)) { $payload = $_POST; }

    $projectId = isset($payload['project_id']) ? (int)$payload['project_id'] : 0;
    if ($projectId <= 0) {
      http_response_code(400);
      echo json_encode(['success' => false, 'message' => 'Invalid project id']);
      exit();
    }

    $setCols = [];
    $setTypes = '';
    $setVals = [];

    if (array_key_exists('project_name', $payload)) {
      $pn = trim((string)$payload['project_name']);
      if ($pn !== '') {
        $setCols[] = 'project_name';
        $setTypes .= 's';
        $setVals[] = $pn;
      }
    }
    if (array_key_exists('details', $payload) && isset($projectColumns['details'])) {
      $setCols[] = 'details';
      $setTypes .= 's';
      $dv = trim((string)$payload['details']);
      $setVals[] = ($dv === '') ? null : $dv;
    }

    foreach ($projectMetaAllColumns as $mc) {
      if (!array_key_exists($mc, $payload)) continue;
      $setCols[] = $mc;
      $setTypes .= (in_array($mc, $projectMetaIntColumns, true) || in_array($mc, $projectMetaBoolColumns, true)) ? 'i' : 's';
      $setVals[] = scheduling_meta_value_for($mc, $payload[$mc], $projectMetaIntColumns, $projectMetaBoolColumns);
    }

    // Keep the legacy "location" string in sync with city/state so calendar tiles still show it.
    if (isset($projectColumns['location']) && (array_key_exists('project_city', $payload) || array_key_exists('project_state', $payload))) {
      $locParts = array_values(array_filter([
        trim((string)($payload['project_city'] ?? '')),
        trim((string)($payload['project_state'] ?? '')),
      ], function ($p) { return $p !== ''; }));
      $setCols[] = 'location';
      $setTypes .= 's';
      $setVals[] = implode(', ', $locParts);
    }

    if (empty($setCols)) {
      echo json_encode(['success' => true, 'updated' => 0]);
      exit();
    }

    $setSql = implode(', ', array_map(function ($c) { return '`' . $c . '` = ?'; }, $setCols));
    $stmt = $conn->prepare('UPDATE scheduled_projects SET ' . $setSql . ' WHERE project_id = ? LIMIT 1');
    if (!$stmt) { throw new Exception('Prepare failed'); }
    $setTypes .= 'i';
    $setVals[] = $projectId;
    $refs = [];
    $refs[] = &$setTypes;
    for ($i = 0; $i < count($setVals); $i++) { $refs[] = &$setVals[$i]; }
    call_user_func_array([$stmt, 'bind_param'], $refs);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true, 'updated' => count($setCols)]);
    exit();
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to save project details']);
    exit();
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_scheduled_project') {
  $projectName = trim($_POST['project_name'] ?? '');
  $selectedDates = json_decode((string)($_POST['selected_dates'] ?? '[]'), true);
  if (!is_array($selectedDates)) {
    $selectedDates = [];
  }
  $selectedDates = array_values(array_unique(array_filter($selectedDates, function ($date) {
    if (!is_string($date)) {
      return false;
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
  })));
  sort($selectedDates);

  if ($projectName === '' || empty($selectedDates)) {
    $formError = 'Project name and at least one scheduled date are required.';
  } else {
    // Keep the legacy range columns as compatibility metadata; selected dates are authoritative.
    $startDb = $selectedDates[0] . ' 07:00:00';
    $endDb = $selectedDates[count($selectedDates) - 1] . ' 18:00:00';

    $conn->begin_transaction();
    try {
      $excludeWeekendsInsert = 0;
      $detailsInsert = isset($_POST['project_details']) ? trim((string)$_POST['project_details'])
        : (isset($_POST['details']) ? trim((string)$_POST['details']) : '');

      // Derive the legacy single "location" string from the address/city/state inputs.
      $locationInsert = trim((string)($_POST['project_location'] ?? ''));
      if ($locationInsert === '') {
        $locParts = array_values(array_filter([
          trim((string)($_POST['project_city'] ?? '')),
          trim((string)($_POST['project_state'] ?? '')),
        ], function ($p) { return $p !== ''; }));
        $locationInsert = implode(', ', $locParts);
      }

      // Base columns + any project-detail columns that exist and were submitted.
      $insertCols = ['project_name', trim($startColumnSql, '`'), trim($endColumnSql, '`'), 'exclude_weekends', 'location', 'details'];
      $insertTypes = 'sssiss';
      $insertVals = [$projectName, $startDb, $endDb, $excludeWeekendsInsert, $locationInsert, $detailsInsert];

      foreach ($projectMetaAllColumns as $mc) {
        if (!array_key_exists($mc, $_POST)) continue;
        $val = scheduling_meta_value_for($mc, $_POST[$mc], $projectMetaIntColumns, $projectMetaBoolColumns);
        $insertCols[] = $mc;
        $insertTypes .= (in_array($mc, $projectMetaIntColumns, true) || in_array($mc, $projectMetaBoolColumns, true)) ? 'i' : 's';
        $insertVals[] = $val;
      }

      $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
      $colList = '`' . implode('`, `', $insertCols) . '`';
      $projectStmt = $conn->prepare('INSERT INTO scheduled_projects (' . $colList . ') VALUES (' . $placeholders . ')');
      if (!$projectStmt) {
        throw new Exception('Unable to prepare project insert.');
      }
      $bindRefs = [];
      $bindRefs[] = &$insertTypes;
      for ($i = 0; $i < count($insertVals); $i++) { $bindRefs[] = &$insertVals[$i]; }
      call_user_func_array([$projectStmt, 'bind_param'], $bindRefs);
      if (!$projectStmt->execute()) {
        throw new Exception('Unable to save project.');
      }
      $projectId = (int)$projectStmt->insert_id;
      $projectStmt->close();

      // Create rows only for dates explicitly selected in the calendar.
      $detailsStmt = $conn->prepare('INSERT INTO scheduled_project_details (project_id, `day`, equipments, personnel) VALUES (?, ?, "", "") ON DUPLICATE KEY UPDATE project_id = project_id');
      if (!$detailsStmt) {
        throw new Exception('Unable to prepare project details insert.');
      }
      foreach ($selectedDates as $dayStr) {
        $detailsStmt->bind_param('is', $projectId, $dayStr);
        if (!$detailsStmt->execute()) {
          throw new Exception('Unable to save project details for ' . $dayStr);
        }
      }
      $detailsStmt->close();

      // Adopt any note images that were staged before the project existed.
      $draftKeyPosted = trim((string)($_POST['upload_draft_key'] ?? ''));
      if ($draftKeyPosted !== '') {
        project_uploads_claim_draft($conn, $draftKeyPosted, $projectId);
      }

      $conn->commit();
      header('Location: ' . $_SERVER['REQUEST_URI']);
      exit();
    } catch (Throwable $e) {
      $conn->rollback();
      $formError = 'Unable to add project right now. Please try again.';
    }
  }
}

$employees = [];
// include profile picture when available (either in user_details.profile_picture or legacy users.profile_image)
$hasProfile = false;
$c3 = $conn->query("SHOW COLUMNS FROM users LIKE 'profile_image'");
if ($c3 && $c3->num_rows > 0) $hasProfile = true;

$empSql = 'SELECT u.id, name, COALESCE(role, "") AS role, ';
if ($hasProfile) {
  $empSql .= 'COALESCE(ud.profile_picture, u.profile_image) AS picture';
} else {
  $empSql .= 'ud.profile_picture AS picture';
}
$empSql .= ' FROM users u LEFT JOIN user_details ud ON ud.user_id = u.id WHERE name IS NOT NULL AND name <> "" ORDER BY name ASC';
$empStmt = $conn->prepare($empSql);
if ($empStmt) {
  $empStmt->execute();
  $empRes = $empStmt->get_result();
  if ($empRes) {
    while ($row = $empRes->fetch_assoc()) {
      $employees[] = $row;
    }
  }
  $empStmt->close();
}

$equipments = [];
$eqStmt = $conn->prepare('SELECT equipment_id, COALESCE(NULLIF(dhss_equipment_number, ""), NULLIF(equipment_number, ""), CONCAT("#", equipment_id)) AS equipment_label, COALESCE(NULLIF(type, ""), "Equipment") AS equipment_type, COALESCE(NULLIF(operating_condition, ""), "") AS operating_condition FROM equipments ORDER BY equipment_id ASC');
if ($eqStmt) {
  $eqStmt->execute();
  $eqRes = $eqStmt->get_result();
  if ($eqRes) {
    while ($row = $eqRes->fetch_assoc()) {
      $equipments[] = $row;
    }
  }
  $eqStmt->close();
}

$scheduledProjects = [];
$projectMetaSelectSql = '';
foreach ($projectMetaAllColumns as $mc) {
  $projectMetaSelectSql .= ', sp.`' . $mc . '` AS `' . $mc . '`';
}
 $projectsSql = 'SELECT sp.project_id, sp.project_name, sp.' . $startColumnSql . ' AS `start`, sp.' . $endColumnSql . ' AS `end`, COALESCE(spd.equipments, "") AS equipments, COALESCE(spd.personnel, "") AS personnel, COALESCE(sp.exclude_weekends, 0) AS exclude_weekends, COALESCE(sp.location, "") AS location, COALESCE(sp.details, "") AS details, COALESCE(sp.note_image_urls, "") AS note_image_urls' . $projectMetaSelectSql . ' FROM scheduled_projects sp LEFT JOIN scheduled_project_details spd ON spd.project_id = sp.project_id AND spd.`day` = DATE(sp.' . $startColumnSql . ') ORDER BY sp.' . $startColumnSql . ' ASC';
$projectsRes = $conn->query($projectsSql);
if ($projectsRes) {
  while ($row = $projectsRes->fetch_assoc()) {
    $scheduledProjects[] = $row;
  }
}

$existingChecklistProjects = [];
$projectChecklistTable = $conn->query("SHOW TABLES LIKE 'Projects'");
if ($projectChecklistTable && $projectChecklistTable->num_rows > 0) {
  $projectStatusColumn = $conn->query("SHOW COLUMNS FROM Projects LIKE 'Status'");
  $hasChecklistStatus = $projectStatusColumn && $projectStatusColumn->num_rows > 0;

  $projectListSql = $hasChecklistStatus
    ? 'SELECT Project_ID, Project_Name, Status FROM Projects ORDER BY CASE LOWER(COALESCE(Status, "")) WHEN "ongoing" THEN 1 WHEN "completed" THEN 2 WHEN "cancelled" THEN 3 ELSE 4 END, Project_Name ASC, Project_ID DESC'
    : 'SELECT Project_ID, Project_Name FROM Projects ORDER BY Project_Name ASC, Project_ID DESC';

  $projectListRes = $conn->query($projectListSql);
  if ($projectListRes) {
    while ($row = $projectListRes->fetch_assoc()) {
      $existingChecklistProjects[] = $row;
    }
  }
}

// Load per-day details for projects so client can initialize per-day view correctly
$perDayDetails = [];
$spdRes = $conn->query('SELECT project_id, `day`, COALESCE(equipments, "") AS equipments, COALESCE(personnel, "") AS personnel FROM scheduled_project_details');
if ($spdRes) {
  while ($r = $spdRes->fetch_assoc()) {
    $key = $r['project_id'] . '|' . $r['day'];
    $perDayDetails[$key] = ['equipments' => $r['equipments'], 'personnel' => $r['personnel']];
  }
}

$printIconPath = base_url('/assets/images/print.svg');

// Map of equipment_id => operating_condition (string), moved ahead of
// portal_start() so it can be handed to the page-data island instead of an
// inline <script> block built with PHP control flow.
$eqStatus = [];
foreach ($equipments as $__eq_row) {
    $__id = isset($__eq_row['equipment_id']) ? (int)$__eq_row['equipment_id'] : 0;
    $__op = isset($__eq_row['operating_condition']) ? $__eq_row['operating_condition'] : '';
    if ($__id) $eqStatus[$__id] = $__op;
}

portal_start(__DIR__, [
    'title'      => 'Scheduling',
    'body_class' => 'scheduling-page',
    'page_data'  => [
        'appBaseUrl'        => $appBaseUrl,
        'scheduledProjects' => $scheduledProjects,
        'equipmentStatus'   => $eqStatus,
        'perDayDetails'     => $perDayDetails,
    ],
    // admin-layout.css/style.css are auto-linked with their own filemtime
    // cache-busting; the hand-rolled ?v= date strings are no longer needed.
]);
?>
          <section class="scheduling-shell">
            <?php /* Crew/Equipment reference data. Not shown in the UI - assignments are managed
                     from the Crew/Equipment modal, which reads employee/equipment lists from here. */ ?>
            <div id="resourceDataStore" hidden aria-hidden="true">
              <div id="personnelList">
                <?php if (!empty($employees)): ?>
                  <?php foreach ($employees as $employee): ?>
                    <?php
                      $name = (string)($employee['name'] ?? '');
                      $roleLabel = trim((string)($employee['role'] ?? ''));
                      $parts = preg_split('/\s+/', trim($name));
                      $initials = '';
                      if (!empty($parts[0])) {
                        $initials .= strtoupper(substr($parts[0], 0, 1));
                      }
                      if (!empty($parts[1])) {
                        $initials .= strtoupper(substr($parts[1], 0, 1));
                      }
                      if ($initials === '' && $name !== '') {
                        $initials = strtoupper(substr($name, 0, 2));
                      }
                    ?>
                    <div class="requirement-source" data-requirement-kind="personnel" data-requirement-value="<?php echo htmlspecialchars($name); ?>">
                      <span class="resource-avatar"><?php echo htmlspecialchars($initials); ?></span>
                      <span class="resource-name"><?php echo htmlspecialchars($name); ?></span>
                      <span class="resource-sub"><?php echo htmlspecialchars($roleLabel !== '' ? ucfirst($roleLabel) : 'Crew Member'); ?></span>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
              <div id="equipmentList">
                <?php if (!empty($equipments)): ?>
                  <?php foreach ($equipments as $equipment): ?>
                    <?php
                      $equipmentLabel = (string)($equipment['equipment_label'] ?? '');
                      $equipmentType = trim((string)($equipment['equipment_type'] ?? 'Equipment'));
                      $equipmentInitial = strtoupper(substr($equipmentLabel, 0, 1));
                      $operating = trim((string)($equipment['operating_condition'] ?? ''));
                      $op = strtolower($operating);
                      $opClass = 'neutral';
                      if ($op === 'green' || strpos($op, 'green') !== false || strpos($op, 'good') !== false || $op === 'ok') {
                        $opClass = 'good';
                      } elseif ($op === 'yellow' || strpos($op, 'yellow') !== false || strpos($op, 'warn') !== false) {
                        $opClass = 'warn';
                      } elseif ($op === 'red' || strpos($op, 'red') !== false || strpos($op, 'bad') !== false) {
                        $opClass = 'bad';
                      }
                    ?>
                    <div class="requirement-source" data-eid="<?php echo (int)$equipment['equipment_id']; ?>" data-requirement-kind="equipments" data-requirement-value="<?php echo htmlspecialchars($equipmentLabel); ?>">
                      <span class="status-dot <?php echo htmlspecialchars($opClass); ?>" aria-hidden="true" title="<?php echo htmlspecialchars($operating === '' ? 'Unknown' : $operating); ?>"></span>
                      <span class="resource-avatar equipment"><?php echo htmlspecialchars($equipmentInitial); ?></span>
                      <span class="resource-name"><?php echo htmlspecialchars($equipmentLabel); ?></span>
                      <span class="resource-sub"><?php echo htmlspecialchars($equipmentType); ?></span>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>

            <section class="scheduler-panel" aria-label="Scheduling content">
              <div class="scheduler-topbar">
                <div class="week-controls" aria-label="Week navigation">
                  <button type="button" class="week-btn" id="prevWeekBtn" aria-label="Previous week">&#x2039;</button>
                  <button type="button" class="week-btn today" id="todayWeekBtn">Today</button>
                  <button type="button" class="week-btn" id="nextWeekBtn" aria-label="Next week">&#x203A;</button>
                </div>
                <button type="button" class="calendar-view-toggle" id="toggleCalendarViewBtn" aria-pressed="false">30-Day Calendar View</button>
                <div class="week-range" id="weekRangeLabel">Week Range <span class="today-indicator" id="todayIndicator" aria-hidden="true"></span></div>
                <div class="scheduler-actions">
                  <span class="autosave-indicator" id="autosaveIndicator" role="status" aria-live="polite"></span>
                  <button type="button" class="add-project-btn" id="openAddProjectModal">Add Project</button>
                  <button type="button" class="scheduler-icon-btn" id="printWeekBtn" aria-label="Print current week schedule" title="Print current week">
                    <img src="<?php echo htmlspecialchars($printIconPath); ?>" alt="" />
                  </button>
                </div>
              </div>

              <h1 class="scheduling-title">Scheduling</h1>
              <?php if ($formError !== ''): ?>
                <p class="scheduling-form-error"><?php echo htmlspecialchars($formError); ?></p>
              <?php endif; ?>

              <section class="schedule-calendar" aria-label="Scheduling calendar">
                <div class="weekly-board" id="weeklyBoard" aria-label="Weekly schedule board">
                  <div class="weekly-days-row" id="weeklyDaysRow"></div>
                  <div class="weekly-day-columns" id="weeklyDayColumns" aria-live="polite"></div>
                </div>
                <div class="month-board" id="monthBoard" aria-label="Monthly schedule board" hidden>
                  <div class="month-weekday-row" id="monthWeekdayRow"></div>
                  <div class="month-grid" id="monthGrid" aria-live="polite"></div>
                </div>
              </section>
            </section>
          </section>

  <div class="modal-overlay" id="addProjectModal" hidden>
    <div class="modal-card add-project-card" role="dialog" aria-modal="true" aria-labelledby="addProjectTitle">
      <div class="add-project-left">
        <div class="modal-head">
          <h2 id="addProjectTitle">Add Project</h2>
        </div>
        <div class="existing-project-tools">
          <button type="button" id="toggleExistingProjectPicker" class="secondary-btn existing-project-toggle" aria-expanded="false" aria-controls="existingProjectsPicker">
            <span>Want to add from existing project instead?</span>
            <span class="picker-chevron" aria-hidden="true">&#9662;</span>
          </button>
        </div>

        <div id="existingProjectsPicker" class="existing-project-picker" hidden>
          <label for="existingProjectSelect">Select an existing project</label>
          <select id="existingProjectSelect">
          <option value="">Choose a project...</option>
          <?php
            $existingProjectGroups = [
              'Ongoing' => [],
              'Completed' => [],
              'Cancelled' => []
            ];
            foreach ($existingChecklistProjects as $existingProject) {
              $projectName = trim((string)($existingProject['Project_Name'] ?? ''));
              $projectStatus = trim((string)($existingProject['Status'] ?? ''));
              if ($projectName === '') {
                continue;
              }
              $statusKey = $projectStatus === 'Completed' ? 'Completed' : ($projectStatus === 'Cancelled' ? 'Cancelled' : 'Ongoing');
              $existingProjectGroups[$statusKey][] = $existingProject;
            }

            foreach (['Ongoing', 'Completed', 'Cancelled'] as $statusKey) {
              $groupItems = $existingProjectGroups[$statusKey] ?? [];
              if (empty($groupItems)) {
                continue;
              }
              echo '<optgroup label="' . htmlspecialchars($statusKey, ENT_QUOTES, 'UTF-8') . '">';
              foreach ($groupItems as $existingProject) {
                $projectName = trim((string)($existingProject['Project_Name'] ?? ''));
                $projectId = (int)($existingProject['Project_ID'] ?? 0);
                echo '<option value="' . htmlspecialchars((string)$projectId, ENT_QUOTES, 'UTF-8') . '" data-project-name="' . htmlspecialchars($projectName, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($projectName, ENT_QUOTES, 'UTF-8') . '</option>';
              }
              echo '</optgroup>';
            }
          ?>
          </select>
        </div>

        <form method="post" class="project-form" id="addProjectForm" autocomplete="off">
          <input type="hidden" name="action" value="add_scheduled_project" />

          <label for="project_name">Project Name</label>
          <input id="project_name" name="project_name" type="text" required autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" />

          <label for="projectDatePicker">Select Dates</label>
          <div class="project-date-picker" id="projectDatePicker">
            <div class="date-picker-header">
              <button type="button" id="previousMonth" aria-label="Previous month">&lt;</button>
              <strong id="calendarMonth"></strong>
              <button type="button" id="nextMonth" aria-label="Next month">&gt;</button>
            </div>
            <div class="calendar-weekdays" aria-hidden="true">
              <span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span><span>Sun</span>
            </div>
            <div class="calendar-grid" id="calendarGrid"></div>
          </div>
          <input type="hidden" id="selectedDates" name="selected_dates" value="[]" />
          <p class="selected-dates-summary" id="selectedDatesSummary">No dates selected</p>
        </form>
      </div>

      <div class="add-project-notes">
        <div class="project-field-group">
          <div class="notes-field-head">
            <label for="officeNotes">Notes</label>
            <button type="button" class="notes-add-images-btn" id="addNotesImagesBtn">Add Images</button>
          </div>
          <textarea id="officeNotes" name="details" form="addProjectForm" placeholder="Add office notes"></textarea>
          <input type="hidden" id="addNotesDraftKey" name="upload_draft_key" form="addProjectForm" value="<?= htmlspecialchars($noteUploadDraftKey, ENT_QUOTES, 'UTF-8') ?>" />
          <input type="file" id="addNotesImageInput" accept="image/png,image/jpeg,image/gif,image/webp" multiple hidden />
          <p class="notes-images-status" id="addNotesImagesStatus" hidden></p>
          <div class="notes-image-gallery" id="addNotesImageGallery" hidden></div>
        </div>
      </div>

      <div class="add-project-right">
        <div class="modal-head">
          <div class="modal-head-actions">
            <button type="submit" form="addProjectForm" class="secondary-btn create-project-btn" id="createProjectBtn">Create Project</button>
            <button type="button" class="modal-close-btn" id="closeAddProjectModal" aria-label="Close add project form">X</button>
          </div>
        </div>
        <div class="add-project-details">
          <input type="hidden" name="taxable" id="addTaxableField" form="addProjectForm" />
          <input type="hidden" name="certified" id="addCertifiedField" form="addProjectForm" />
          <input type="hidden" name="permit" id="addPermitField" form="addProjectForm" />
          <section class="project-information" aria-labelledby="projectInformationTitle">
            <h3 id="projectInformationTitle">Project Information</h3>

            <div class="project-field-group">
              <input id="projectAddress" name="project_address" form="addProjectForm" type="text" placeholder="Project address" aria-label="Address" />
            </div>

            <div class="project-field-group">
              <div class="coordinates-input-row">
                <input id="projectCoordinates" name="project_coordinates" form="addProjectForm" type="text" placeholder="Coordinates (lat, lng)" aria-label="Coordinates" />
                <button type="button" class="locate-map-btn" id="addProjectLocateBtn" aria-label="Open in Google Maps" title="Open in Google Maps">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s7-7.58 7-12a7 7 0 1 0-14 0c0 4.42 7 12 7 12z"></path><circle cx="12" cy="10" r="2.5"></circle></svg>
                </button>
              </div>
            </div>

            <div class="project-information-location">
              <div class="project-field-group">
                <input id="projectCity" name="project_city" form="addProjectForm" type="text" placeholder="City" aria-label="City" />
              </div>
              <div class="project-field-group">
                <input id="projectState" name="project_state" form="addProjectForm" type="text" placeholder="State" aria-label="State" />
              </div>
            </div>

            <div class="project-status-options">
              <fieldset class="project-status-fieldset">
                <legend>Taxable</legend>
                <div class="yes-no-toggle" role="group" aria-label="Taxable">
                  <button type="button" class="toggle-option" data-toggle-name="taxable" data-toggle-value="yes" aria-pressed="false">Yes</button>
                  <button type="button" class="toggle-option" data-toggle-name="taxable" data-toggle-value="no" aria-pressed="false">No</button>
                </div>
              </fieldset>

              <fieldset class="project-status-fieldset">
                <legend>Certified</legend>
                <div class="yes-no-toggle" role="group" aria-label="Certified">
                  <button type="button" class="toggle-option" data-toggle-name="certified" data-toggle-value="yes" aria-pressed="false">Yes</button>
                  <button type="button" class="toggle-option" data-toggle-name="certified" data-toggle-value="no" aria-pressed="false">No</button>
                </div>
              </fieldset>

              <fieldset class="project-status-fieldset">
                <legend>Permit</legend>
                <div class="yes-no-toggle" role="group" aria-label="Permit">
                  <button type="button" class="toggle-option" data-toggle-name="permit" data-toggle-value="yes" aria-pressed="false">Yes</button>
                  <button type="button" class="toggle-option" data-toggle-name="permit" data-toggle-value="no" aria-pressed="false">No</button>
                </div>
              </fieldset>
            </div>
          </section>

          <section class="contact-information" aria-labelledby="contractorInformationTitle">
            <h3 id="contractorInformationTitle">General Contractor Information</h3>
            <div class="project-field-group"><input id="contractorName" name="contractor_name" form="addProjectForm" type="text" placeholder="Contractor name" aria-label="Contractor name" /></div>
            <div class="project-field-group"><input id="contractorEmail" name="contractor_email" form="addProjectForm" type="email" placeholder="contractor@example.com" aria-label="Contractor contact email" /></div>
            <div class="project-field-group"><input id="contractorAddress" name="contractor_address" form="addProjectForm" type="text" placeholder="Contractor address" aria-label="Contractor address" /></div>
            <div class="project-information-location">
              <div class="project-field-group"><input id="contractorContact" name="contractor_contact_name" form="addProjectForm" type="text" placeholder="Contact name" aria-label="Contractor contact name" /></div>
              <div class="project-field-group"><input id="contractorPhone" name="contractor_phone" form="addProjectForm" type="tel" placeholder="Phone number" aria-label="Contractor contact number" /></div>
            </div>
          </section>

          <section class="contact-information" aria-labelledby="ownerInformationTitle">
            <h3 id="ownerInformationTitle">Owner Information</h3>
            <div class="project-field-group"><input id="ownerName" name="owner_name" form="addProjectForm" type="text" placeholder="Owner name" aria-label="Owner name" /></div>
            <div class="project-field-group"><input id="ownerEmail" name="owner_email" form="addProjectForm" type="email" placeholder="owner@example.com" aria-label="Owner contact email" /></div>
            <div class="project-field-group"><input id="ownerAddress" name="owner_address" form="addProjectForm" type="text" placeholder="Owner address" aria-label="Owner address" /></div>
            <div class="project-information-location">
              <div class="project-field-group"><input id="ownerContact" name="owner_contact_name" form="addProjectForm" type="text" placeholder="Contact name" aria-label="Owner contact name" /></div>
              <div class="project-field-group"><input id="ownerPhone" name="owner_phone" form="addProjectForm" type="tel" placeholder="Phone number" aria-label="Owner contact number" /></div>
            </div>
          </section>

          <section class="contact-information accommodation-information" aria-labelledby="accommodationInformationTitle">
            <h3 id="accommodationInformationTitle">Accommodation Information</h3>
            <div class="project-field-group"><input id="hotelName" name="hotel_name" form="addProjectForm" type="text" placeholder="Hotel name" aria-label="Hotel name" /></div>
            <div class="project-field-group"><input id="hotelAddress" name="hotel_address" form="addProjectForm" type="text" placeholder="Hotel address" aria-label="Hotel address" /></div>
            <div class="accommodation-information-row">
              <div class="project-field-group"><input id="hotelRooms" name="hotel_rooms" form="addProjectForm" type="number" min="0" placeholder="No. of rooms" aria-label="Number of rooms" /></div>
              <div class="project-field-group"><input id="hotelConfirmation" name="hotel_confirmation" form="addProjectForm" type="text" placeholder="Confirmation number" aria-label="Hotel confirmation number" /></div>
            </div>
            <div class="project-field-group"><input id="hotelPhone" name="hotel_phone" form="addProjectForm" type="tel" placeholder="Hotel phone" aria-label="Hotel phone" /></div>
          </section>
        </div>
      </div>
    </div>
  </div>

    <div class="modal-overlay" id="projectDetailsModal" hidden>
    <div class="modal-card add-project-card edit-project-details-card" role="dialog" aria-modal="true" aria-labelledby="projectDetailsTitle">
      <div class="add-project-left">
        <div class="modal-head">
          <h2 id="projectDetailsTitle">Project Details</h2>
        </div>

        <form method="post" class="project-form" id="editProjectForm" autocomplete="off">
          <label for="editProjectName">Project Name</label>
          <input id="editProjectName" name="project_name" type="text" required autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" />

          <label for="editProjectDatePicker">Select Dates</label>
          <div class="project-date-picker" id="editProjectDatePicker">
            <div class="date-picker-header">
              <button type="button" id="editPreviousMonth" aria-label="Previous month">&lt;</button>
              <strong id="editCalendarMonth"></strong>
              <button type="button" id="editNextMonth" aria-label="Next month">&gt;</button>
            </div>
            <div class="calendar-weekdays" aria-hidden="true">
              <span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span><span>Sun</span>
            </div>
            <div class="calendar-grid" id="editCalendarGrid"></div>
          </div>
          <input type="hidden" id="editSelectedDatesField" name="selected_dates" value="[]" />
          <p class="selected-dates-summary" id="editSelectedDatesSummary">No dates selected</p>
        </form>
      </div>

      <div class="add-project-notes">
        <div class="project-field-group">
          <div class="notes-field-head">
            <label for="detailsOfficeNotes">Notes</label>
            <button type="button" class="notes-add-images-btn" id="detailsNotesImagesBtn">Add Images</button>
          </div>
          <textarea id="detailsOfficeNotes" placeholder="Add office notes"></textarea>
          <input type="file" id="detailsNotesImageInput" accept="image/png,image/jpeg,image/gif,image/webp" multiple hidden />
          <p class="notes-images-status" id="detailsNotesImagesStatus" hidden></p>
          <div class="notes-image-gallery" id="detailsNotesImageGallery" hidden></div>
        </div>
      </div>

      <div class="add-project-right">
        <div class="modal-head">
          <div class="modal-head-actions">
            <button type="button" class="icon-btn danger-icon-btn" id="deleteProjectDetailsBtn" aria-label="Delete project" title="Delete project">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path></svg>
            </button>
            <button type="button" class="secondary-btn edit-crew-equipment-btn" id="openCrewEquipmentFromProjectDetails">Edit Crew/Equipment</button>
            <button type="button" class="secondary-btn project-details-print-btn" id="printProjectDetailsBtn">Print</button>
            <button type="button" class="secondary-btn project-details-post-btn" id="postProjectDetailsBtn">Post</button>
            <button type="button" class="secondary-btn project-details-save-btn" id="saveProjectDetailsBtn">Save and Close</button>
            <button type="button" class="modal-close-btn" id="closeProjectDetailsModal" aria-label="Close project details">X</button>
          </div>
        </div>
        <div class="add-project-details">
          <section class="project-information" aria-labelledby="editProjectInformationTitle">
            <h3 id="editProjectInformationTitle">Project Information</h3>

            <div class="project-field-group">
              <input id="editProjectAddress" type="text" placeholder="Project address" aria-label="Address" />
            </div>

            <div class="project-field-group">
              <div class="coordinates-input-row">
                <input id="editProjectCoordinates" type="text" placeholder="Coordinates (lat, lng)" aria-label="Coordinates" />
                <button type="button" class="locate-map-btn" id="editProjectLocateBtn" aria-label="Open in Google Maps" title="Open in Google Maps">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s7-7.58 7-12a7 7 0 1 0-14 0c0 4.42 7 12 7 12z"></path><circle cx="12" cy="10" r="2.5"></circle></svg>
                </button>
              </div>
            </div>

            <div class="project-information-location">
              <div class="project-field-group">
                <input id="editProjectCity" type="text" placeholder="City" aria-label="City" />
              </div>
              <div class="project-field-group">
                <input id="editProjectState" type="text" placeholder="State" aria-label="State" />
              </div>
            </div>

            <div class="project-status-options">
              <fieldset class="project-status-fieldset">
                <legend>Taxable</legend>
                <div class="yes-no-toggle" role="group" aria-label="Taxable">
                  <button type="button" class="toggle-option" data-toggle-name="edit-taxable" data-toggle-value="yes" aria-pressed="false">Yes</button>
                  <button type="button" class="toggle-option" data-toggle-name="edit-taxable" data-toggle-value="no" aria-pressed="false">No</button>
                </div>
              </fieldset>

              <fieldset class="project-status-fieldset">
                <legend>Certified</legend>
                <div class="yes-no-toggle" role="group" aria-label="Certified">
                  <button type="button" class="toggle-option" data-toggle-name="edit-certified" data-toggle-value="yes" aria-pressed="false">Yes</button>
                  <button type="button" class="toggle-option" data-toggle-name="edit-certified" data-toggle-value="no" aria-pressed="false">No</button>
                </div>
              </fieldset>

              <fieldset class="project-status-fieldset">
                <legend>Permit</legend>
                <div class="yes-no-toggle" role="group" aria-label="Permit">
                  <button type="button" class="toggle-option" data-toggle-name="edit-permit" data-toggle-value="yes" aria-pressed="false">Yes</button>
                  <button type="button" class="toggle-option" data-toggle-name="edit-permit" data-toggle-value="no" aria-pressed="false">No</button>
                </div>
              </fieldset>
            </div>
          </section>

          <section class="contact-information" aria-labelledby="editContractorInformationTitle">
            <h3 id="editContractorInformationTitle">General Contractor Information</h3>
            <div class="project-field-group"><input id="editContractorName" type="text" placeholder="Contractor name" aria-label="Contractor name" /></div>
            <div class="project-field-group"><input id="editContractorEmail" type="email" placeholder="contractor@example.com" aria-label="Contractor contact email" /></div>
            <div class="project-field-group"><input id="editContractorAddress" type="text" placeholder="Contractor address" aria-label="Contractor address" /></div>
            <div class="project-information-location">
              <div class="project-field-group"><input id="editContractorContact" type="text" placeholder="Contact name" aria-label="Contractor contact name" /></div>
              <div class="project-field-group"><input id="editContractorPhone" type="tel" placeholder="Phone number" aria-label="Contractor contact number" /></div>
            </div>
          </section>

          <section class="contact-information" aria-labelledby="editOwnerInformationTitle">
            <h3 id="editOwnerInformationTitle">Owner Information</h3>
            <div class="project-field-group"><input id="editOwnerName" type="text" placeholder="Owner name" aria-label="Owner name" /></div>
            <div class="project-field-group"><input id="editOwnerEmail" type="email" placeholder="owner@example.com" aria-label="Owner contact email" /></div>
            <div class="project-field-group"><input id="editOwnerAddress" type="text" placeholder="Owner address" aria-label="Owner address" /></div>
            <div class="project-information-location">
              <div class="project-field-group"><input id="editOwnerContact" type="text" placeholder="Contact name" aria-label="Owner contact name" /></div>
              <div class="project-field-group"><input id="editOwnerPhone" type="tel" placeholder="Phone number" aria-label="Owner contact number" /></div>
            </div>
          </section>

          <section class="contact-information accommodation-information" aria-labelledby="editAccommodationInformationTitle">
            <h3 id="editAccommodationInformationTitle">Accommodation Information</h3>
            <div class="project-field-group"><input id="editHotelName" type="text" placeholder="Hotel name" aria-label="Hotel name" /></div>
            <div class="project-field-group"><input id="editHotelAddress" type="text" placeholder="Hotel address" aria-label="Hotel address" /></div>
            <div class="accommodation-information-row">
              <div class="project-field-group"><input id="editHotelRooms" type="number" min="0" placeholder="No. of rooms" aria-label="Number of rooms" /></div>
              <div class="project-field-group"><input id="editHotelConfirmation" type="text" placeholder="Confirmation number" aria-label="Hotel confirmation number" /></div>
            </div>
            <div class="project-field-group"><input id="editHotelPhone" type="tel" placeholder="Hotel phone" aria-label="Hotel phone" /></div>
          </section>
        </div>
      </div>
    </div>
  </div>

  <div class="modal-overlay" id="crewEquipmentModal" hidden>
    <div class="modal-card add-project-card crew-equipment-modal" role="dialog" aria-modal="true" aria-labelledby="crewEquipmentTitle">
      <div class="add-project-left crew-equipment-panel crew-project-panel" aria-labelledby="crewEquipmentProjectName">
        <div class="modal-head">
          <h2 id="crewEquipmentTitle">Crew/Equipment</h2>
        </div>
        <p class="crew-equipment-panel-label">Project</p>
        <h3 id="crewEquipmentProjectName">Project</h3>
        <p class="crew-equipment-panel-label crew-scheduled-days-label">Scheduled Days</p>
        <div class="crew-scheduled-days" id="crewScheduledDays" aria-label="Scheduled project days"></div>
      </div>
      <div class="add-project-notes crew-equipment-panel crew-assignments-panel" aria-labelledby="crewEquipmentAssignmentsTitle">
        <h3 id="crewEquipmentAssignmentsTitle">Assignments</h3>
        <p class="crew-selected-day" id="crewSelectedDay">Select a scheduled day</p>
        <button type="button" class="secondary-btn crew-apply-all-btn" id="applyCrewEquipmentToAllDays">Click here to apply this assignment to all project days</button>
        <div class="crew-assignment-group">
          <h4>Crew Members</h4>
          <div class="crew-assignment-row" id="crewAssignedPersonnel"></div>
        </div>
        <div class="crew-assignment-group">
          <h4>Equipment</h4>
          <div class="crew-assignment-row" id="crewAssignedEquipment"></div>
        </div>
      </div>
      <div class="add-project-right crew-equipment-panel crew-resources-panel" aria-label="Crew and equipment resources">
        <div class="modal-head">
          <div class="modal-head-actions">
            <button type="button" class="secondary-btn crew-save-return-btn" id="saveCrewEquipmentAndReturn">Save &amp; Go Back</button>
            <button type="button" class="modal-close-btn" id="closeCrewEquipmentModal" aria-label="Close crew and equipment">X</button>
          </div>
        </div>
        <p class="crew-equipment-panel-label" id="crewAvailablePersonnelLabel">Available Crew Members</p>
        <div class="crew-available-resources" id="crewAvailablePersonnel"></div>
        <p class="crew-equipment-panel-label" id="crewAvailableEquipmentLabel">Available Equipment</p>
        <div class="crew-available-resources" id="crewAvailableEquipment"></div>

        <div class="crew-unavailable">
          <button type="button" class="crew-unavailable-toggle" id="crewUnavailableToggle" aria-expanded="false" aria-controls="crewUnavailablePanel">
            <span id="crewUnavailableToggleLabel">Not available crew / equipment</span>
            <span class="crew-unavailable-chevron" aria-hidden="true">&#9662;</span>
          </button>
          <div class="crew-unavailable-panel" id="crewUnavailablePanel" hidden>
            <p class="crew-unavailable-hint">These are already assigned to another project on this day. Moving one here removes it from that project for this day.</p>
            <p class="crew-equipment-panel-label">Crew Members</p>
            <div class="crew-unavailable-list" id="crewUnavailablePersonnel"></div>
            <p class="crew-equipment-panel-label">Equipment</p>
            <div class="crew-unavailable-list" id="crewUnavailableEquipment"></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="modal-overlay" id="viewProjectModal" hidden>
    <div class="modal-card project-view-card" role="dialog" aria-modal="true" aria-labelledby="viewProjectTitle">
      <div class="modal-head">
        <h2 id="viewProjectTitle">Project</h2>
        <button type="button" class="modal-close-btn" id="closeViewProjectModal" aria-label="Close project details">X</button>
      </div>

      <div class="project-view-meta">
        <div class="meta-row">
          <span class="meta-label">Dates</span>
          <span class="meta-value" id="viewProjectDates">-</span>
        </div>
        <div class="meta-row">
          <span class="meta-label">Location</span>
          <span class="meta-value"><input id="viewProjectLocation" type="text" placeholder="Project location" style="width:260px;padding:6px;border-radius:6px;border:1px solid #d1d5db;" /></span>
        </div>
          <div class="meta-row">
            <span class="meta-label">Details</span>
            <span class="meta-value"><textarea id="viewProjectDetails" placeholder="Project details" style="width:100%; max-width:420px; min-height:80px; padding:8px; border-radius:6px; border:1px solid #d1d5db; box-sizing:border-box;"></textarea></span>
          </div>
      </div>

      <div class="project-view-grid">
        <section class="project-view-section" aria-label="Assigned Crew Members">
          <h3>Crew Members</h3>
          <div class="chip-drop-area" id="viewProjectPersonnel"></div>
        </section>

        <section class="project-view-section" aria-label="Assigned equipment">
          <h3>Equipment</h3>
          <div class="chip-drop-area" id="viewProjectEquipments"></div>
        </section>
      </div>

      <p class="project-view-helper">Use Edit Crew/Equipment on a project to manage its crew and equipment assignments.</p>

      <div class="project-view-actions">
        <button type="button" class="primary-btn" id="saveProjectMetaBtn" style="margin-right:8px;">Save</button>
        <button type="button" class="danger-btn" id="deleteProjectBtn">Delete Project</button>
        <button type="button" class="secondary-btn" id="closeProjectViewBtn">Close</button>
      </div>
    </div>
  </div>

  <div class="modal-overlay" id="decisionModal" hidden>
    <div class="modal-card decision-modal-card" role="dialog" aria-modal="true" aria-labelledby="decisionModalTitle">
      <div class="modal-head">
        <h2 id="decisionModalTitle">Confirm Action</h2>
      </div>
      <p class="decision-modal-message" id="decisionModalMessage"></p>
      <div class="conflict-visualization" id="conflictVisualization" style="display: none;"></div>
      <div class="conflict-projects-chips" id="conflictProjectsChips" style="display: none;"></div>
      <div class="decision-modal-actions">
        <button type="button" class="secondary-btn" id="decisionCancelBtn">Cancel</button>
        <button type="button" class="primary-btn" id="decisionConfirmBtn">OK</button>
      </div>
    </div>
    
  </div>

<?php
portal_end();
