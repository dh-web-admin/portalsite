<?php
require_once __DIR__ . '/../../../session_init.php';
require_once __DIR__ . '/../../../config/config.php';
if (!defined('IS_API')) define('IS_API', true);
require_once __DIR__ . '/../../../partials/permissions.php';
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
    $partNumber = isset($_POST['part_number']) ? trim($_POST['part_number']) : '';
    $nsnNumber = isset($_POST['nsn_number']) ? trim($_POST['nsn_number']) : '';
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    $makes = isset($_POST['makes']) ? json_decode($_POST['makes'], true) : [];
    $editMode = isset($_POST['edit_mode']) ? (int)$_POST['edit_mode'] : 0;
    $originalPartName = isset($_POST['original_part_name']) ? trim($_POST['original_part_name']) : '';

    if ($equipmentId <= 0 || empty($partNumber)) {
        echo json_encode(['success' => false, 'error' => 'Equipment ID and Part Number are required']);
        exit();
    }

    $conn->begin_transaction();

    // If editing, clear existing records for this equipment/part to avoid duplicates
    if ($editMode === 1 && $equipmentId > 0 && $originalPartName !== '') {
        // Remove existing equipment_parts mapping for this equipment + original part name
        $stmt = $conn->prepare("DELETE FROM equipment_parts WHERE equipment_id = ? AND part_name = ?");
        $stmt->bind_param('is', $equipmentId, $originalPartName);
        if (!$stmt->execute()) {
            throw new Exception('Failed to update part mapping: ' . $stmt->error);
        }
        $stmt->close();

        // Makes and suppliers are shared by every machine with this part
        // name. Replace them when the name stays (the form holds the new
        // list); on a rename, keep them if another machine still uses the
        // old name.
        $stmt = $conn->prepare('SELECT 1 FROM equipment_parts WHERE part_name = ? LIMIT 1');
        $stmt->bind_param('s', $originalPartName);
        $stmt->execute();
        $stillUsed = $stmt->get_result()->fetch_row() !== null;
        $stmt->close();
        if (strcasecmp($originalPartName, $partNumber) === 0 || !$stillUsed) {
            $stmt = $conn->prepare("DELETE FROM part_specifications WHERE part_name = ?");
            $stmt->bind_param('s', $originalPartName);
            $stmt->execute();
            $stmt->close();
        }
    }

    // One row per part per machine.
    $stmt = $conn->prepare('SELECT 1 FROM equipment_parts WHERE equipment_id = ? AND LOWER(part_name) = LOWER(?) LIMIT 1');
    $stmt->bind_param('is', $equipmentId, $partNumber);
    $stmt->execute();
    $duplicate = $stmt->get_result()->fetch_row() !== null;
    $stmt->close();
    if ($duplicate) {
        $conn->rollback();
        echo json_encode(['success' => false, 'error' => 'This machine already has that part']);
        exit();
    }

    // Insert into equipment_parts (new or updated name)
    $stmt = $conn->prepare("INSERT INTO equipment_parts (equipment_id, part_name, nsn_number, quantity, notes) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('issis', $equipmentId, $partNumber, $nsnNumber, $quantity, $notes);
    
    if (!$stmt->execute()) {
        throw new Exception('Failed to add part: ' . $stmt->error);
    }
    $stmt->close();

    // Insert into part_specifications for each make
    if (!empty($makes) && is_array($makes)) {
        $stmt = $conn->prepare("INSERT INTO part_specifications (part_name, make, model, other_numbers, make_lnk, supplier, supplier_name, supplier_number, supplier_email, supplier_address, supplier_price, supplier_lnk) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE make = VALUES(make), model = VALUES(model), other_numbers = VALUES(other_numbers), make_lnk = VALUES(make_lnk), supplier = VALUES(supplier), supplier_name = VALUES(supplier_name), supplier_number = VALUES(supplier_number), supplier_email = VALUES(supplier_email), supplier_address = VALUES(supplier_address), supplier_price = VALUES(supplier_price), supplier_lnk = VALUES(supplier_lnk)");
        
        foreach ($makes as $make) {
            if (!empty($make['make']) && !empty($make['partNumber'])) {
                $otherNumbers = isset($make['otherNumbers']) ? trim($make['otherNumbers']) : '';
                $makeLnk = isset($make['makeLnk']) ? trim($make['makeLnk']) : '';
                $supplier = isset($make['supplier']) ? trim($make['supplier']) : '';
                $supplierName = isset($make['supplierName']) ? trim($make['supplierName']) : '';
                $supplierNumber = isset($make['supplierNumber']) ? trim($make['supplierNumber']) : '';
                $supplierEmail = isset($make['supplierEmail']) ? trim($make['supplierEmail']) : '';
                $supplierAddress = isset($make['supplierAddress']) ? trim($make['supplierAddress']) : '';
                $supplierLnk = isset($make['supplierLnk']) ? trim($make['supplierLnk']) : '';
                $supplierPrice = null;
                if (array_key_exists('supplierPrice', $make)) {
                    $supplierPrice = $make['supplierPrice'];
                    if (is_string($supplierPrice)) {
                        $supplierPrice = trim($supplierPrice);
                        if ($supplierPrice === '') {
                            $supplierPrice = null;
                        }
                    }
                }
                
                $stmt->bind_param('ssssssssssss', $partNumber, $make['make'], $make['partNumber'], $otherNumbers, $makeLnk, $supplier, $supplierName, $supplierNumber, $supplierEmail, $supplierAddress, $supplierPrice, $supplierLnk);
                $stmt->execute();
            }
        }
        $stmt->close();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => $editMode === 1 ? 'Part updated successfully' : 'Part added successfully']);

} catch (Exception $e) {
    if (isset($conn)) {
        $conn->rollback();
    }
    error_log('add_equipment_part: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Could not save the part']);
}
