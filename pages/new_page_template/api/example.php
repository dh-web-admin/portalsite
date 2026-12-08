<?php
/**
 * Example endpoint — copy this file, rename it, replace its body.
 *
 * Nothing registers an endpoint anywhere: there's no router and no list of
 * endpoints to update. A file that exists under pages/<key>/api/ IS the
 * endpoint, reachable at that same path (api/whatever.php, called as a
 * relative fetch() from this page's own script.js — see script.js's
 * comment). Delete this file once you've copied it somewhere real; it isn't
 * required for the page to work.
 *
 * Two includes, not src/bootstrap.php: an endpoint returns JSON, never HTML,
 * so it skips portal_start()/portal_end() and everything layout-related
 * that bootstrap.php pulls in alongside them.
 */
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../partials/permissions.php';

// Replace 'new_page_template' with this page's real config/pages.php key. Checks
// login AND edit permission, sets the JSON content-type header, and sends
// its own 401/403 JSON response (then exits) if either check fails — so
// nothing below this line runs for a caller who shouldn't be here.
require_edit_api('new_page_template');

// Read input. $_POST for a write, $_GET for a read-only endpoint — either
// way, validate before touching the database.
$value = trim((string)($_POST['value'] ?? ''));
if ($value === '') {
    echo json_encode(['success' => false, 'message' => 'Missing value']);
    exit;
}

try {
    // $conn is a mysqli connection, available here via config/config.php.
    // Always a prepared statement with bound params — never interpolate
    // request input directly into SQL.
    //
    // $stmt = $conn->prepare('UPDATE some_table SET some_col = ? WHERE id = ?');
    // $stmt->bind_param('si', $value, $id);
    // $stmt->execute();
    // $stmt->close();

    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
