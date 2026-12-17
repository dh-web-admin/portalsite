<?php
/**
 * Adds a client. Used by the Client Profile and Maps pages, so it lives
 * outside both, where access_gate.php does not check anything: it must check
 * login and permission itself.
 */
require_once __DIR__ . '/../../src/bootstrap.php';
require_once __DIR__ . '/../../src/directory.php';

header('Content-Type: application/json; charset=utf-8');

if (current_email() === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}
if (!can_edit_page('client_profile') && !can_edit_page('maps')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$fields = [
    'client_name', 'client_number', 'client_type', 'union_status', 'contact_phone',
    'client_email', 'client_address', 'city', 'state', 'website', 'notes',
    'family_details', 'current_employer', 'previous_employment', 'past_projects',
];
$values = [];
foreach ($fields as $field) {
    $values[] = trim((string)($_POST[$field] ?? ''));
}
$name = $values[0];

if ($name === '') {
    echo json_encode(['success' => false, 'message' => 'Client Name is required']);
    exit;
}

try {
    if (db_row('SELECT client_id FROM clients WHERE LOWER(client_name) = LOWER(?) LIMIT 1', [$name])) {
        echo json_encode(['success' => false, 'message' => 'A client with this name already exists']);
        exit;
    }

    $marks = implode(', ', array_fill(0, count($fields), '?'));
    $stmt = db()->prepare('INSERT INTO clients (' . implode(', ', $fields) . ") VALUES ($marks)");
    $stmt->bind_param(str_repeat('s', count($values)), ...$values);
    $stmt->execute();
    $newClientId = (int)$stmt->insert_id;
    directory_after_save(db(), 'client', [$newClientId]);
    echo json_encode(['success' => true, 'message' => 'Client added successfully', 'id' => $newClientId]);
} catch (Throwable $e) {
    error_log('add_client: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to add client']);
}
