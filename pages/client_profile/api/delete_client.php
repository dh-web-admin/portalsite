<?php
/**
 * Deletes a client.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../../../src/directory.php';

require_edit_api('client_profile');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$clientId = (int)($_POST['client_id'] ?? 0);
if (!$clientId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Client ID is required']);
    exit;
}

try {
    $stmt = db()->prepare('DELETE FROM clients WHERE client_id = ?');
    $stmt->bind_param('i', $clientId);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        // Only the old client row goes; the person stays in the directory while pages use them.
        directory_after_delete(db(), 'client');
        echo json_encode(['success' => true, 'message' => 'Client deleted successfully']);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Client not found']);
    }
} catch (Throwable $e) {
    error_log('delete_client: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to delete client']);
}
