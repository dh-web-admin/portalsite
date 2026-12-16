<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';

header('Content-Type: application/json; charset=utf-8');

try { require_edit_api('bid_tracking'); } catch (Throwable $ex) { http_response_code(403); echo json_encode(['success'=>false,'message'=>'Permission denied']); exit(); }

require_once __DIR__ . '/../../../src/bid_gc.php';

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$dhss = isset($_POST['dhss_project_number']) ? trim($_POST['dhss_project_number']) : '';

try {
  // One winner per project. The project comes from the GC row itself, so a
  // stale or mistyped project number from the page cannot leave two winners.
  // bids.client_winner is kept pointing at the same GC.
  // Guard: the page names the bid's project; the GC must belong to it.
  if ($id && $dhss !== '') {
    $chk = $conn->prepare('SELECT dhss_project_number FROM general_contractor WHERE id = ? LIMIT 1');
    $chk->bind_param('i', $id);
    $chk->execute();
    $gcRow = $chk->get_result()->fetch_assoc();
    $chk->close();
    $norm = function ($v) { $v = strtolower(trim((string)$v)); $t = ltrim($v, '0'); return $t === '' && $v !== '' ? '0' : $t; };
    if ($gcRow && $norm($gcRow['dhss_project_number']) !== $norm($dhss)) {
      http_response_code(409);
      echo json_encode(['success'=>false,'message'=>'That GC belongs to another project. Nothing was changed.']);
      exit;
    }
  }

  $conn->begin_transaction();
  if ($id) {
    $num = bid_gc_make_winner($conn, $id);
    if ($num === null) {
      $conn->rollback();
      http_response_code(404);
      echo json_encode(['success'=>false,'message'=>'That GC no longer exists.']);
      exit;
    }
  } elseif ($dhss !== '') {
    // No GC chosen ("--"): this project has no winner.
    bid_gc_clear_winner($conn, $dhss);
  }
  $conn->commit();
  echo json_encode(['success'=>true]);
} catch (Throwable $ex) {
  try { $conn->rollback(); } catch(Throwable $__){ }
  error_log('set_winner_general_contractor: ' . $ex->getMessage());
  http_response_code(500);
  echo json_encode(['success'=>false,'message'=>'Could not set the winner.']);
}

?>
