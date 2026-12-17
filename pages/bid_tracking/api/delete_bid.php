<?php
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../../../src/directory.php';
require_once __DIR__ . '/../../../src/bid_gc.php';

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

// require permission to edit bid_tracking
try { require_edit_api('bid_tracking'); } catch (Throwable $ex) { http_response_code(403); echo json_encode(['success'=>false,'message'=>'Permission denied']); exit(); }

$input = $_POST;
$bidId = isset($input['bid_id']) ? intval($input['bid_id']) : 0;
if ($bidId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing or invalid bid_id']);
    exit();
}

// The bid's project number, so its GCs can go with it.
$projectNumber = '';
$pn = $conn->prepare('SELECT TRIM(IFNULL(dhss_project_number, \'\')) FROM bids WHERE bid_id = ? LIMIT 1');
if ($pn) {
    $pn->bind_param('i', $bidId);
    $pn->execute();
    $pnRow = $pn->get_result()->fetch_row();
    $projectNumber = $pnRow ? (string)$pnRow[0] : '';
    $pn->close();
}

$conn->begin_transaction();

// Delete the bid
$stmt = $conn->prepare('DELETE FROM bids WHERE bid_id = ? LIMIT 1');
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'DB prepare failed: ' . $conn->error]);
    exit();
}
$stmt->bind_param('i', $bidId);
try {
    $ok = $stmt->execute();
} catch (mysqli_sql_exception $e) {
    try { $conn->rollback(); } catch (Throwable $__) {}
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Execute failed: ' . $e->getMessage()]);
    exit();
}

if ($ok === false) {
    try { $conn->rollback(); } catch (Throwable $__) {}
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Delete failed: ' . $stmt->error]);
    exit();
}

$stmt->close();

// If no other bid uses this project number, the project is gone: delete its GCs
// and unlink the number from the client directory (the contacts stay).
// A few project numbers are shared by two bids; then everything stays.
$gcsDeleted = 0;
$clientsUnlinked = 0;
try {
    if ($projectNumber !== '') {
        $other = $conn->prepare('SELECT COUNT(*) FROM bids WHERE TRIM(dhss_project_number) = ?');
        $other->bind_param('s', $projectNumber);
        $other->execute();
        $stillUsed = (int)$other->get_result()->fetch_row()[0];
        $other->close();
        if ($stillUsed === 0) {
            [$gcsDeleted, $clientsUnlinked] = bid_gc_unlink_project($conn, $projectNumber);
        }
    }
    $conn->commit();
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $__) {}
    error_log('delete_bid: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Delete failed. Nothing was removed.']);
    exit();
}

directory_after_delete($conn, 'bid_gc');
echo json_encode(['success' => true, 'gcs_deleted' => $gcsDeleted, 'clients_unlinked' => $clientsUnlinked]);
exit();
