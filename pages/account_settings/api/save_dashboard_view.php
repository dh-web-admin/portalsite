<?php
/**
 * Saves the signed-in person's theme (Laminar or Original). The file and the
 * dashboard_view field keep their old names; see src/theme.php.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once PORTAL_ROOT . '/src/theme.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$user = current_user();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$view = (string)($_POST['dashboard_view'] ?? '');
try {
    if (!theme_save(db(), (int)$user['id'], $view)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Unknown dashboard view']);
        exit;
    }
    echo json_encode(['success' => true, 'dashboard_view' => $view]);
} catch (Throwable $e) {
    error_log('save_dashboard_view: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not save. Please try again.']);
}
