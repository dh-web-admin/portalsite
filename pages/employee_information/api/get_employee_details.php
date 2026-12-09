<?php
/**
 * One employee's details. access_gate.php has already checked that the user
 * may open Employee Information.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../sections.php';

header('Content-Type: application/json; charset=utf-8');

if (current_email() === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$userId = (int)($_GET['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing user_id']);
    exit;
}

try {
    echo json_encode(['success' => true, 'data' => employee_details($userId)]);
} catch (Throwable $e) {
    error_log('get_employee_details: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not load details']);
}
