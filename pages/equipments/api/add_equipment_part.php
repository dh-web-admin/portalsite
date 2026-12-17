<?php
/**
 * Saves a part of one truck (the Parts page form), new or edited.
 *
 * The truck's row (equipment_parts) holds what is its own: quantity and
 * notes. The part itself (make, part number, NSN, supplier) is a catalog item
 * shared with every truck that has it (../catalog_lib.php); the form's first
 * make block is this truck's part, the others are its alternatives.
 *
 * POST: equipment_id, part_id (0 or missing for a new part), part_number
 * (the part's name, as the form has always called it), nsn_number, notes,
 * quantity (new parts only), makes (JSON list of make blocks),
 * catalog_item_id, catalog_mode ('all' | 'this').
 * Older callers send edit_mode=1 and original_part_name instead of part_id.
 */
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../src/permissions.php';
require_once __DIR__ . '/../../../src/directory.php';
require_once __DIR__ . '/../catalog_lib.php';
require_edit_api('equipments');

header('Content-Type: application/json');

if (!isset($_SESSION['email'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit();
}

try {
    $equipmentId = isset($_POST['equipment_id']) ? (int)$_POST['equipment_id'] : 0;
    $partId = isset($_POST['part_id']) ? (int)$_POST['part_id'] : 0;
    $partName = isset($_POST['part_number']) ? trim($_POST['part_number']) : '';
    $nsnNumber = isset($_POST['nsn_number']) ? trim($_POST['nsn_number']) : '';
    $quantity = isset($_POST['quantity']) ? max(1, (int)$_POST['quantity']) : 1;
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    $makes = isset($_POST['makes']) ? json_decode($_POST['makes'], true) : [];
    if (!is_array($makes)) $makes = [];

    if ($equipmentId <= 0 || $partName === '') {
        echo json_encode(['success' => false, 'error' => 'Equipment ID and Part Number are required']);
        exit();
    }

    // The row being edited: by id, or (older callers) by its old name.
    $row = null;
    if ($partId > 0) {
        $stmt = $conn->prepare('SELECT id FROM equipment_parts WHERE id = ? AND equipment_id = ?');
        $stmt->bind_param('ii', $partId, $equipmentId);
    } elseif ((int)($_POST['edit_mode'] ?? 0) === 1 && trim($_POST['original_part_name'] ?? '') !== '') {
        $original = trim($_POST['original_part_name']);
        $stmt = $conn->prepare('SELECT id FROM equipment_parts WHERE equipment_id = ? AND part_name = ? ORDER BY id LIMIT 1');
        $stmt->bind_param('is', $equipmentId, $original);
    }
    if (isset($stmt)) {
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            echo json_encode(['success' => false, 'error' => 'That part is no longer on this machine']);
            exit();
        }
        $partId = (int)$row['id'];
    }

    // One row per part name per machine.
    $stmt = $conn->prepare('SELECT 1 FROM equipment_parts WHERE equipment_id = ? AND LOWER(part_name) = LOWER(?) AND id <> ? LIMIT 1');
    $stmt->bind_param('isi', $equipmentId, $partName, $partId);
    $stmt->execute();
    $duplicate = $stmt->get_result()->fetch_row() !== null;
    $stmt->close();
    if ($duplicate) {
        echo json_encode(['success' => false, 'error' => 'This machine already has that part']);
        exit();
    }

    $conn->begin_transaction();
    if ($partId > 0) {
        $stmt = $conn->prepare('UPDATE equipment_parts SET part_name = ?, nsn_number = ?, notes = ? WHERE id = ?');
        $stmt->bind_param('sssi', $partName, $nsnNumber, $notes, $partId);
    } else {
        $stmt = $conn->prepare('INSERT INTO equipment_parts (equipment_id, part_name, nsn_number, quantity, notes) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('issis', $equipmentId, $partName, $nsnNumber, $quantity, $notes);
    }
    if (!$stmt->execute()) {
        throw new Exception('Failed to save part: ' . $stmt->error);
    }
    $editing = $partId > 0;
    if (!$editing) $partId = (int)$conn->insert_id;
    $stmt->close();

    $catalog = eqc_part_after_save($conn, $partId, $partName, $nsnNumber, $makes,
        $_POST['catalog_item_id'] ?? null, $_POST['catalog_mode'] ?? 'this');
    $conn->commit();

    $supplierItems = array_filter(array_merge([$catalog['item_id']], $catalog['alternatives'] ?? []));
    if ($supplierItems) directory_after_save($conn, 'part', array_values($supplierItems));

    echo json_encode([
        'success' => true,
        'message' => $editing ? 'Part updated successfully' : 'Part added successfully',
        'part_id' => $partId,
        'catalog' => $catalog,
    ]);

} catch (Throwable $e) {
    if (isset($conn)) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
    }
    error_log('add_equipment_part: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Could not save the part']);
}
