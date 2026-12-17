<?php
/**
 * Saves edits to a client, and copies the contact details to wherever else the
 * client appears: Bid Tracking (general contractors) and equipment parts
 * (parts suppliers). Those are matched by name.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../../../src/directory.php';

require_edit_api('client_profile');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$fields = [
    'client_name', 'client_number', 'client_type', 'union_status', 'contact_phone',
    'client_email', 'client_address', 'city', 'state', 'website', 'notes',
    'family_details', 'current_employer', 'previous_employment', 'past_projects',
];
$client = [];
foreach ($fields as $field) {
    $client[$field] = trim((string)($_POST[$field] ?? ''));
}
$clientId = (int)($_POST['client_id'] ?? 0);
$name     = $client['client_name'];

if (!$clientId || $name === '') {
    echo json_encode(['success' => false, 'message' => 'Client ID and Name are required']);
    exit;
}

$conn = db();
try {
    $old = db_row('SELECT client_name, client_type FROM clients WHERE client_id = ? LIMIT 1', [$clientId]);
    if ($old === null) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Client not found']);
        exit;
    }
    $oldName = (string)$old['client_name'];

    // Only when the name changes, so clients that already share one stay editable.
    if (strcasecmp($name, $oldName) !== 0
        && db_row('SELECT client_id FROM clients WHERE LOWER(client_name) = LOWER(?) AND client_id <> ? LIMIT 1', [$name, $clientId])) {
        echo json_encode(['success' => false, 'message' => 'Another client already has this name']);
        exit;
    }

    // All or nothing: never leave the client saved but the copies out of date.
    $conn->begin_transaction();

    $set    = implode(', ', array_map(fn($f) => "$f = ?", $fields));
    $params = array_merge(array_values($client), [$clientId]);
    $stmt   = $conn->prepare("UPDATE clients SET $set WHERE client_id = ?");
    $stmt->bind_param(str_repeat('s', count($fields)) . 'i', ...$params);
    $stmt->execute();

    $types = [strtolower($client['client_type']), strtolower((string)$old['client_type'])];

    if (in_array('general contractor', $types, true)) {
        // Blank union status means unknown: leave the contractor's as it is.
        $union   = strtolower($client['union_status']);
        $isUnion = $union === 'union' ? 1 : ($union === 'non-union' ? 0 : null);

        $stmt = $conn->prepare(
            'UPDATE general_contractor SET general_contractor_name = ?, general_contractor = ?, general_contractor_number = ?,
                general_contractor_email = ?, general_contractor_address = ?, is_union = COALESCE(?, is_union)
              WHERE LOWER(general_contractor_name) = LOWER(?)'
        );
        $stmt->bind_param('sssssis', $name, $client['current_employer'], $client['contact_phone'], $client['client_email'], $client['client_address'], $isUnion, $oldName);
        $stmt->execute();
    }

    if (in_array('parts supplier', $types, true)) {
        // The parts catalog (pages/equipments/catalog_lib.php) holds each part's supplier.
        $hasCatalog = $conn->query("SHOW TABLES LIKE 'eq_items'");
        if ($hasCatalog && $hasCatalog->num_rows > 0) {
            $stmt = $conn->prepare(
                "UPDATE eq_items SET supplier_contact = ?, supplier = ?, supplier_phone = ?, supplier_email = ?, supplier_address = ?
                  WHERE kind = 'part' AND LOWER(supplier_contact) = LOWER(?)"
            );
            $stmt->bind_param('ssssss', $name, $client['current_employer'], $client['contact_phone'], $client['client_email'], $client['client_address'], $oldName);
            $stmt->execute();
        }
    }

    $conn->commit();
    // The client row is the person: their edit updates the directory (and the GC/part rows above).
    directory_after_save($conn, 'client', [$clientId]);
    directory_after_save($conn, 'bid_gc', null, 'LOWER(general_contractor_name) = LOWER(?)', [$name]);
    directory_after_save($conn, 'part', null, 'LOWER(name) = LOWER(?)', [$name]);
    echo json_encode(['success' => true, 'message' => 'Client updated successfully']);
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $_) {}
    error_log('update_client: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update client']);
}
