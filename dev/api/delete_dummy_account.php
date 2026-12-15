<?php
/** Deletes a dummy account (developers only; real accounts are refused). */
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
    echo json_encode(['success' => false, 'error' => 'Dummy accounts can only be changed on the local copy.']);
    exit;
}

$id = (int)($_POST['id'] ?? 0);
try {
    if ($id > 0 && dummy_delete($conn, $id)) {
        echo json_encode(['success' => true]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'That dummy account no longer exists.']);
    }
} catch (Throwable $e) {
    error_log('delete_dummy_account: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not delete the account.']);
}
