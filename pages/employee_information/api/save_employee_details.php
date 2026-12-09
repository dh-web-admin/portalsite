<?php
/**
 * Replaces one section of one employee's details.
 *
 * POST JSON: {"user_id": 12, "section": "operating", "items": ["Crane", ...]}
 * Answers with that employee's details after saving.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../sections.php';

require_edit_api('employee_information');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$data    = json_decode((string)file_get_contents('php://input'), true);
$userId  = (int)($data['user_id'] ?? 0);
$section = (string)($data['section'] ?? '');
$items   = $data['items'] ?? null;

if ($userId <= 0 || !isset(EMPLOYEE_SECTIONS[$section]) || !is_array($items)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

// Trimmed, no blanks, no repeats.
$clean = [];
foreach ($items as $item) {
    if (!is_scalar($item)) continue;
    $item = trim((string)$item);
    if ($item === '' || in_array($item, $clean, true)) continue;
    if (mb_strlen($item) > EMPLOYEE_ITEM_MAX) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Each entry can be at most ' . EMPLOYEE_ITEM_MAX . ' characters']);
        exit;
    }
    $clean[] = $item;
}

$conn = db();
try {
    if (db_row('SELECT id FROM users WHERE id = ? LIMIT 1', [$userId], 'i') === null) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Employee not found']);
        exit;
    }

    $conn->begin_transaction();

    // Remove this section's rows, including ones saved under an old misspelt title.
    $del = $conn->prepare('DELETE FROM employee_details WHERE id = ?');
    foreach (db_rows('SELECT id, detail FROM employee_details WHERE user_id = ?', [$userId], 'i') as $row) {
        if (employee_section_key((string)$row['detail']) === $section) {
            $rowId = (int)$row['id'];
            $del->bind_param('i', $rowId);
            $del->execute();
        }
    }

    $title = EMPLOYEE_SECTIONS[$section];
    $ins = $conn->prepare('INSERT INTO employee_details (user_id, detail, items) VALUES (?, ?, ?)');
    foreach ($clean as $item) {
        $ins->bind_param('iss', $userId, $title, $item);
        $ins->execute();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'data' => employee_details($userId)]);
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $_) {}
    error_log('save_employee_details: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not save']);
}
