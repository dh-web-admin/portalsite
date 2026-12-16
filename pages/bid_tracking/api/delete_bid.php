<?php
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';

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

// Remove the bid's GCs, unless another bid still uses the same project number
// (a few project numbers are shared by two bids; those GCs belong to both).
$gcsDeleted = 0;
try {
    if ($projectNumber !== '') {
        $other = $conn->prepare('SELECT COUNT(*) FROM bids WHERE TRIM(dhss_project_number) = ?');
        $other->bind_param('s', $projectNumber);
        $other->execute();
        $stillUsed = (int)$other->get_result()->fetch_row()[0];
        $other->close();
        if ($stillUsed === 0) {
            $del = $conn->prepare('DELETE FROM general_contractor WHERE TRIM(dhss_project_number) = ?');
            $del->bind_param('s', $projectNumber);
            $del->execute();
            $gcsDeleted = $del->affected_rows;
            $del->close();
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

echo json_encode(['success' => true, 'gcs_deleted' => $gcsDeleted]);
exit();
