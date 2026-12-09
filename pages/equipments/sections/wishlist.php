<?php
/**
 * Equipment Wishlist — free-text wishlist items per equipment.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

// Get equipment ID early for redirects
$equipmentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Adding, editing and deleting need edit permission.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !can_edit_page('equipments')) {
    http_response_code(403);
    exit('Forbidden');
}

// Create table if not exists
db()->query("CREATE TABLE IF NOT EXISTS whishlists (id INT AUTO_INCREMENT PRIMARY KEY, equipment_id INT NOT NULL, item_text TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");

// Handle delete BEFORE any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $deleteId = (int)$_POST['delete_id'];
    if ($deleteId > 0) {
        $stmt = db()->prepare('DELETE FROM whishlists WHERE id = ?');
        $stmt->bind_param('i', $deleteId);
        $stmt->execute();
        $stmt->close();
        // Redirect to prevent re-submission on refresh
        header('Location: wishlist.php?id=' . $equipmentId . '&deleted=1');
        exit();
    }
}

// Handle edit BEFORE any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_id'], $_POST['edit_text'])) {
    $editId = (int)$_POST['edit_id'];
    $editText = trim($_POST['edit_text']);
    if ($editId > 0 && $editText !== '') {
        $stmt = db()->prepare('UPDATE whishlists SET item_text = ? WHERE id = ?');
        $stmt->bind_param('si', $editText, $editId);
        $stmt->execute();
        $stmt->close();
    }
    header('Location: wishlist.php?id=' . $equipmentId . '&updated=1');
    exit();
}

// Handle add BEFORE any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['item_text'], $_POST['equipment_id'])) {
    $txt = trim($_POST['item_text']);
    $eid = (int)$_POST['equipment_id'];
    if ($txt !== '' && $eid > 0) {
        $stmt = db()->prepare('INSERT INTO whishlists (equipment_id, item_text) VALUES (?, ?)');
        $stmt->bind_param('is', $eid, $txt);
        $stmt->execute();
        $stmt->close();
        // Redirect to prevent re-submission on refresh
        header('Location: wishlist.php?id=' . $eid . '&added=1');
        exit();
    }
}

// Check for success messages from redirect
$showSuccess = isset($_GET['added']) && $_GET['added'] == '1';
$showDeleted = isset($_GET['deleted']) && $_GET['deleted'] == '1';
$showUpdated = isset($_GET['updated']) && $_GET['updated'] == '1';

// Fetch all equipments for the ribbon selector (moved ahead of portal_start()
// so it can be handed to the page-data island instead of an inline script).
$allEquipments = [];
$eqRes = $conn->query("SELECT equipment_id, COALESCE(dhss_equipment_number, '') AS number FROM equipments ORDER BY equipment_id ASC");
if ($eqRes) {
    while ($row = $eqRes->fetch_assoc()) {
        $allEquipments[] = $row;
    }
    $eqRes->free();
}
// If no id, pick first
if ($equipmentId <= 0 && count($allEquipments) > 0) {
    $equipmentId = (int)$allEquipments[0]['equipment_id'];
}
$currentEqNum = '';
foreach ($allEquipments as $eq) {
    if ((int)$eq['equipment_id'] === $equipmentId) $currentEqNum = $eq['number'];
}

portal_start(__DIR__, [
    'title' => 'Equipment Wishlist',
    'css'   => ['wishlist.css'],
    'js'    => ['wishlist.js'],
    'page_data' => [
        'allEquipments' => $allEquipments,
        'equipmentId'   => $equipmentId,
    ],
]);
?>
                <?php
                // Fetch items
                $items = [];
                if ($equipmentId > 0) {
                    $stmt = $conn->prepare('SELECT id, item_text FROM whishlists WHERE equipment_id = ? ORDER BY id ASC');
                    $stmt->bind_param('i', $equipmentId);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) $items[] = $row;
                    $stmt->close();
                }
                ?>
                
                <div class="wishlist-container">
                    <div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left" style="text-align:left;">
                        <a id="backBtn" href="../view.php" class="equipment-back-btn"><span>Back ← </span></a>
                    </div>
                    <div class="wishlist-header">
                        <div>
                            <h1 class="wishlist-title">Equipment Wishlist</h1>
                            <p class="wishlist-subtitle">Equipment #<?php echo htmlspecialchars($currentEqNum ?: $equipmentId); ?></p>
                        </div>
                        <button id="addWishlistBtn" class="add-item-btn">+ Add Item</button>
                    </div>

                    <?php if ($showSuccess) { ?>
                        <div class="success-message">✓ Wishlist item added successfully!</div>
                    <?php } ?>

                    <?php if ($showDeleted) { ?>
                        <div class="delete-message">✓ Wishlist item deleted successfully!</div>
                    <?php } ?>

                    <?php if ($showUpdated) { ?>
                        <div class="success-message">✓ Wishlist item updated successfully!</div>
                    <?php } ?>
 
                    <form id="wishlistForm" method="POST" class="wishlist-form" style="display:none;">
                        <label class="form-label">New Wishlist Item</label>
                        <textarea name="item_text" id="item_text" rows="3" class="form-textarea" placeholder="Describe the equipment or item you'd like to add..." required></textarea>
                        <input type="hidden" name="equipment_id" value="<?php echo (int)$equipmentId; ?>">
                        <div class="form-actions">
                            <button type="submit" class="btn-save">Save Item</button>
                            <button type="button" id="cancelWishlistBtn" class="btn-cancel">Cancel</button>
                        </div>
                    </form>

                    <div class="wishlist-items">
                        <?php if (count($items) === 0) { ?>
                            <div class="empty-state">
                                <div class="empty-icon"></div>
                                <div class="empty-title">No wishlist items yet</div>
                                <div class="empty-description">Click "Add Item" to start building your wishlist</div>
                            </div>
                        <?php } else { 
                            foreach ($items as $i => $row) { ?>
                                <div class="wishlist-item">
                                    <button type="button" class="btn-edit-pencil" title="Edit item" data-id="<?php echo (int)$row['id']; ?>">✏</button>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this wishlist item?');">
                                        <input type="hidden" name="delete_id" value="<?php echo (int)$row['id']; ?>">
                                        <button type="submit" class="btn-delete-x" title="Delete item">×</button>
                                    </form>
                                    <div class="item-header">
                                        <div class="item-number"><?php echo $i + 1; ?></div>
                                        <div class="item-content">
                                            <div class="item-text"><?php echo htmlspecialchars($row['item_text']); ?></div>
                                            <form method="POST" class="inline-edit-form" id="editForm_<?php echo (int)$row['id']; ?>">
                                                <input type="hidden" name="edit_id" value="<?php echo (int)$row['id']; ?>">
                                                <textarea name="edit_text" class="inline-edit-textarea" rows="3"><?php echo htmlspecialchars($row['item_text']); ?></textarea>
                                                <div class="inline-edit-actions">
                                                    <button type="submit" class="btn-save" style="padding:7px 16px;font-size:13px;">Save</button>
                                                    <button type="button" class="btn-cancel btn-edit-cancel" style="padding:7px 16px;font-size:13px;">Cancel</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php }
                        } ?>
                    </div>
                </div>

    <div id="equipmentRibbon"></div>

<?php
portal_end();