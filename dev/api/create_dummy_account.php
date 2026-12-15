<?php
/** Creates a dummy account from a name and a role (developers only). */
require_once __DIR__ . '/../php/auth_check.php';
require_once __DIR__ . '/../../src/dummy_accounts.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'POST required']);
    exit;
}
if (!empty($isProduction)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Dummy accounts can only be made on the local copy.']);
    exit;
}

try {
    $dummy = dummy_create($conn, (string)($_POST['name'] ?? ''), (string)($_POST['role'] ?? ''));
    echo json_encode(['success' => true, 'account' => $dummy + ['role_label' => dummy_role_label($dummy['role'])]]);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('create_dummy_account: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not create the account.']);
}
