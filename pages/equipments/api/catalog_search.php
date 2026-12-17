<?php
/**
 * Searches the shared equipment catalog: GET kind (filter | fluid | tire |
 * part) and q (part number, make, name, size...). Each result says how many
 * trucks use it and lists its equivalents. Used by catalog-field.js.
 */
require_once __DIR__ . '/../../../session_init.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../catalog_lib.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['email'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$kind = (string)($_GET['kind'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));
$limit = (int)($_GET['limit'] ?? 10);

try {
    if (!eqc_ensure($conn)) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'The catalog is being set up. Try again in a moment.']);
        exit;
    }
    echo json_encode(['success' => true, 'results' => eqc_search($conn, $kind, $q, $limit > 0 ? $limit : 10)]);
} catch (Throwable $e) {
    error_log('catalog_search: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Search failed']);
}
