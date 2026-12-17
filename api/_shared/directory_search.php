<?php
/**
 * Searches the shared contact directory: GET q (name, company, email or phone),
 * optional role (e.g. "General Contractor") to list those first, optional
 * company (a company name) to list its people first (alone when q is empty),
 * optional limit.
 * Used by every page that asks for a person or a company, so it lives outside
 * the pages, where access_gate.php checks nothing: it checks login itself.
 */
require_once __DIR__ . '/../../src/bootstrap.php';
require_once __DIR__ . '/../../src/directory.php';

header('Content-Type: application/json; charset=utf-8');

if (current_email() === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
$role = trim((string)($_GET['role'] ?? ''));
$company = trim((string)($_GET['company'] ?? ''));
$limit = (int)($_GET['limit'] ?? 20);

try {
    $conn = db();
    if (!directory_ensure($conn)) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'The directory is being set up. Try again in a moment.']);
        exit;
    }
    echo json_encode(['success' => true, 'results' => directory_search($conn, $q, $role !== '' ? $role : null, $limit > 0 ? $limit : 20, $company !== '' ? $company : null)]);
} catch (Throwable $e) {
    error_log('directory_search: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Search failed']);
}
