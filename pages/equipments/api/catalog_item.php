<?php
/**
 * The Catalog page's changes to a shared item (../catalog_lib.php).
 *
 * POST action=
 *   update    item_id + the item's fields: changes it on every truck that uses it.
 *             When the new make/part number (etc.) is already another item's,
 *             nothing changes and 'same_as' names that item (merge it instead).
 *   merge     item_id (the duplicate) + into_id: its trucks use into_id, it goes.
 *   join      item_id + other_id: interchangeable (equivalents).
 *   leave     item_id: no longer interchangeable with its group.
 *   reviewed  item_id: clears "check the makes".
 *   delete    item_id: only an item no truck uses.
 * Returns { success, items: [the changed items as the page shows them], ... }.
 */
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../../../src/directory.php';
require_once __DIR__ . '/../catalog_lib.php';
require_edit_api('equipments');

header('Content-Type: application/json');

function catalog_item_exit(array $out, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') catalog_item_exit(['success' => false, 'error' => 'Method not allowed'], 405);

try {
    if (!eqc_ensure($conn)) catalog_item_exit(['success' => false, 'error' => 'The parts catalog is being set up; try again in a moment'], 503);

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['item_id'] ?? 0);
    $item = $id > 0 ? eqc_item($conn, $id) : null;
    if (!$item) catalog_item_exit(['success' => false, 'error' => 'That item is no longer in the catalog'], 404);

    switch ($action) {
        case 'update':
            $fields = [];
            foreach (EQC_FIELDS as $f) if (array_key_exists($f, $_POST)) $fields[$f] = $_POST[$f];
            $res = eqc_update_item($conn, $id, $fields);
            if ($res['same_as']) {
                catalog_item_exit(['success' => false, 'same_as' => eqc_catalog_items($conn, [$res['same_as']])[0] ?? null,
                    'error' => 'Another entry in the catalog already has that']);
            }
            if (!$res['ok']) catalog_item_exit(['success' => false, 'error' => 'An item needs at least its identifying fields'], 400);
            if ($item['kind'] === 'part') directory_after_save($conn, 'part', [$id]);
            catalog_item_exit(['success' => true, 'items' => eqc_catalog_items($conn, [$id]), 'trucks' => $res['trucks']]);

        case 'merge':
            $into = (int)($_POST['into_id'] ?? 0);
            if (!eqc_merge_items($conn, $id, $into)) catalog_item_exit(['success' => false, 'error' => 'Those two cannot be merged'], 400);
            if ($item['kind'] === 'part') { directory_after_delete($conn, 'part'); directory_after_save($conn, 'part', [$into]); }
            catalog_item_exit(['success' => true, 'removed' => $id, 'items' => eqc_catalog_items($conn, [$into])]);

        case 'join':
            $other = (int)($_POST['other_id'] ?? 0);
            $o = eqc_item($conn, $other);
            if (!$o || $o['kind'] !== $item['kind'] || $other === $id) catalog_item_exit(['success' => false, 'error' => 'Those two cannot be linked'], 400);
            eqc_join_equivalent($conn, $id, $other);
            $group = (int)eqc_item($conn, $id)['equiv_group'];
            $ids = array_column(eqc_rows($conn, 'SELECT item_id FROM eq_items WHERE equiv_group = ?', [$group]), 'item_id');
            catalog_item_exit(['success' => true, 'items' => eqc_catalog_items($conn, $ids)]);

        case 'leave':
            $group = $item['equiv_group'] !== null ? (int)$item['equiv_group'] : 0;
            $ids = $group ? array_column(eqc_rows($conn, 'SELECT item_id FROM eq_items WHERE equiv_group = ?', [$group]), 'item_id') : [$id];
            eqc_leave_equivalents($conn, $id);
            catalog_item_exit(['success' => true, 'items' => eqc_catalog_items($conn, $ids)]);

        case 'reviewed':
            eqc_q($conn, 'UPDATE eq_items SET needs_review = 0 WHERE item_id = ?', [$id])->close();
            catalog_item_exit(['success' => true, 'items' => eqc_catalog_items($conn, [$id])]);

        case 'delete':
            $group = $item['equiv_group'] !== null ? (int)$item['equiv_group'] : 0;
            $ids = $group ? array_column(eqc_rows($conn, 'SELECT item_id FROM eq_items WHERE equiv_group = ? AND item_id <> ?', [$group, $id]), 'item_id') : [];
            if (!eqc_delete_item($conn, $id)) catalog_item_exit(['success' => false, 'error' => 'A truck still uses it'], 409);
            if ($item['kind'] === 'part') directory_after_delete($conn, 'part');
            catalog_item_exit(['success' => true, 'removed' => $id, 'items' => eqc_catalog_items($conn, $ids)]);
    }
    catalog_item_exit(['success' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('catalog_item: ' . $e->getMessage());
    catalog_item_exit(['success' => false, 'error' => 'Could not save the change'], 500);
}
