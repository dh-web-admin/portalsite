<?php
/**
 * Equipment Notes — free-text notes with file attachments, per equipment.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

// Get equipment ID early for redirects
$equipmentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Create tables if not exists
$conn->query("CREATE TABLE IF NOT EXISTS equipment_notes (id INT AUTO_INCREMENT PRIMARY KEY, equipment_id INT NOT NULL, item_text TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
$conn->query("CREATE TABLE IF NOT EXISTS note_attachments (id INT AUTO_INCREMENT PRIMARY KEY, note_id INT NOT NULL, equipment_id INT NOT NULL, filename VARCHAR(255) NOT NULL, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(100) NOT NULL DEFAULT '', size_bytes INT NOT NULL DEFAULT 0, uploaded_by INT NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");

// Upload directory (same pattern as equipment uploads)
$isProduction = getenv('RAILWAY_ENVIRONMENT') !== false;
$uploads_mount = getenv('UPLOADS_MOUNT_PATH') ?: '/portalsite/uploads';
if ($isProduction) {
    $noteUploadDir = rtrim($uploads_mount, '/') . '/equipment/';
} else {
    $noteUploadDir = __DIR__ . '/../../../uploads/equipment/';
}

// Handle attachment delete BEFORE any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_attachment_id'])) {
    $attId = (int)$_POST['delete_attachment_id'];
    if ($attId > 0) {
        $stmt = $conn->prepare('SELECT filename FROM note_attachments WHERE id = ?');
        $stmt->bind_param('i', $attId);
        $stmt->execute();
        $attRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($attRow) {
            $filePath = rtrim($noteUploadDir, '/') . '/' . basename($attRow['filename']);
            if (file_exists($filePath)) @unlink($filePath);
            $stmt = $conn->prepare('DELETE FROM note_attachments WHERE id = ?');
            $stmt->bind_param('i', $attId);
            $stmt->execute();
            $stmt->close();
        }
    }
    header('Location: notes.php?id=' . $equipmentId . '&deleted=1');
    exit();
}

// Handle note delete BEFORE any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $deleteId = (int)$_POST['delete_id'];
    if ($deleteId > 0) {
        // Delete associated attachments from disk first
        $aRes = $conn->prepare('SELECT filename FROM note_attachments WHERE note_id = ?');
        $aRes->bind_param('i', $deleteId);
        $aRes->execute();
        $aRows = $aRes->get_result();
        while ($aRow = $aRows->fetch_assoc()) {
            $fp = rtrim($noteUploadDir, '/') . '/' . basename($aRow['filename']);
            if (file_exists($fp)) @unlink($fp);
        }
        $aRes->close();
        $conn->prepare('DELETE FROM note_attachments WHERE note_id = ?')->execute();
        $stmt = $conn->prepare('DELETE FROM note_attachments WHERE note_id = ?');
        $stmt->bind_param('i', $deleteId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM equipment_notes WHERE id = ?');
        $stmt->bind_param('i', $deleteId);
        $stmt->execute();
        $stmt->close();
        header('Location: notes.php?id=' . $equipmentId . '&deleted=1');
        exit();
    }
}

// Handle note edit BEFORE any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_id'], $_POST['edit_text'])) {
    $editId = (int)$_POST['edit_id'];
    $editText = trim($_POST['edit_text']);
    if ($editId > 0 && $editText !== '') {
        $stmt = $conn->prepare('UPDATE equipment_notes SET item_text = ? WHERE id = ?');
        $stmt->bind_param('si', $editText, $editId);
        $stmt->execute();
        $stmt->close();
    }
    header('Location: notes.php?id=' . $equipmentId . '&updated=1');
    exit();
}

// Handle add BEFORE any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['item_text'], $_POST['equipment_id'])) {
    $txt = trim($_POST['item_text']);
    $eid = (int)$_POST['equipment_id'];
    if ($txt !== '' && $eid > 0) {
        $stmt = $conn->prepare('INSERT INTO equipment_notes (equipment_id, item_text) VALUES (?, ?)');
        $stmt->bind_param('is', $eid, $txt);
        $stmt->execute();
        $noteId = (int)$conn->insert_id;
        $stmt->close();

        // Handle file uploads
        if ($noteId > 0 && isset($_FILES['attachments']) && !empty($_FILES['attachments']['name'][0])) {
            if (!is_dir($noteUploadDir)) @mkdir($noteUploadDir, 0777, true);
            $uploadedBy = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
            $fileCount = count($_FILES['attachments']['name']);
            for ($i = 0; $i < $fileCount; $i++) {
                if ($_FILES['attachments']['error'][$i] !== UPLOAD_ERR_OK) continue;
                $origName = basename($_FILES['attachments']['name'][$i]);
                require_once __DIR__ . '/../../../partials/upload_guard.php';
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                if (upload_extension_is_dangerous($ext)) continue;
                $safeBase = 'note_' . $noteId . '_' . uniqid() . '.' . $ext;
                $safeBase = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $safeBase);
                $targetPath = rtrim($noteUploadDir, '/') . '/' . $safeBase;
                if (is_uploaded_file($_FILES['attachments']['tmp_name'][$i]) && move_uploaded_file($_FILES['attachments']['tmp_name'][$i], $targetPath)) {
                    @chmod($targetPath, 0644);
                    $mimeType = $_FILES['attachments']['type'][$i];
                    $sizeBytes = (int)$_FILES['attachments']['size'][$i];
                    $ins = $conn->prepare('INSERT INTO note_attachments (note_id, equipment_id, filename, original_name, mime_type, size_bytes, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $ins->bind_param('iisssii', $noteId, $eid, $safeBase, $origName, $mimeType, $sizeBytes, $uploadedBy);
                    $ins->execute();
                    $ins->close();
                }
            }
        }

        header('Location: notes.php?id=' . $eid . '&added=1');
        exit();
    }
}

// Check for success messages from redirect
$showSuccess = isset($_GET['added']) && $_GET['added'] == '1';
$showDeleted = isset($_GET['deleted']) && $_GET['deleted'] == '1';
$showUpdated = isset($_GET['updated']) && $_GET['updated'] == '1';

// Fetch all equipments for the ribbon selector (moved ahead of portal_start()
// so it can be handed to the page-data island instead of an inline <script>).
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
    'title' => 'Equipment Notes',
    'css'   => ['notes.css'],
    'js'    => ['notes.js'],
    'page_data' => [
        'allEquipments' => $allEquipments,
        'equipmentId'   => $equipmentId,
    ],
]);
?>
                <?php
                // Fetch notes
                $items = [];
                if ($equipmentId > 0) {
                    $stmt = $conn->prepare('SELECT id, item_text FROM equipment_notes WHERE equipment_id = ? ORDER BY id ASC');
                    $stmt->bind_param('i', $equipmentId);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) $items[] = $row;
                    $stmt->close();
                }
                ?>

                <div class="notes-container">
                    <div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left" style="text-align:left;">
                        <a id="backBtn" href="equipment.php?id=<?php echo $equipmentId; ?>" class="equipment-back-btn"><span>Back ← </span></a>
                    </div>
                    <div class="notes-header">
                        <div>
                            <h1 class="notes-title">Equipment Notes</h1>
                            <p class="notes-subtitle">Equipment #<?php echo htmlspecialchars($currentEqNum ?: $equipmentId); ?></p>
                        </div>
                        <button id="addNoteBtn" class="add-item-btn">+ Add Note</button>
                    </div>

                    <?php if ($showSuccess) { ?>
                        <div class="success-message">✓ Note added successfully!</div>
                    <?php } ?>

                    <?php if ($showDeleted) { ?>
                        <div class="delete-message">✓ Note deleted successfully!</div>
                    <?php } ?>

                    <?php if ($showUpdated) { ?>
                        <div class="success-message">✓ Note updated successfully!</div>
                    <?php } ?>

                    <form id="notesForm" method="POST" enctype="multipart/form-data" class="notes-form" style="display:none;">
                        <label class="form-label">New Note</label>
                        <textarea name="item_text" id="item_text" rows="3" class="form-textarea" placeholder="Enter your note here..." required></textarea>
                        <input type="hidden" name="equipment_id" value="<?php echo (int)$equipmentId; ?>">
                        <label class="file-input-label">
                            📎 Attach files
                            <input type="file" name="attachments[]" id="noteAttachments" multiple />
                        </label>
                        <div class="selected-files-preview" id="selectedFilesPreview"></div>
                        <div class="form-actions">
                            <button type="submit" class="btn-save">Save Note</button>
                            <button type="button" id="cancelNoteBtn" class="btn-cancel">Cancel</button>
                        </div>
                    </form>

                    <div class="notes-items">
                        <?php
                        // Fetch all attachments for this equipment's notes in one query
                        $attachmentsByNote = [];
                        if ($equipmentId > 0) {
                            $aStmt = $conn->prepare('SELECT id, note_id, filename, original_name, mime_type FROM note_attachments WHERE equipment_id = ? ORDER BY id ASC');
                            $aStmt->bind_param('i', $equipmentId);
                            $aStmt->execute();
                            $aResult = $aStmt->get_result();
                            while ($aRow = $aResult->fetch_assoc()) {
                                $attachmentsByNote[$aRow['note_id']][] = $aRow;
                            }
                            $aStmt->close();
                        }
                        ?>
                        <?php if (count($items) === 0) { ?>
                            <div class="empty-state">
                                <div class="empty-icon">📝</div>
                                <div class="empty-title">No notes yet</div>
                                <div class="empty-description">Click "Add Note" to start adding notes for this equipment</div>
                            </div>
                        <?php } else {
                            foreach ($items as $i => $row) {
                                $noteAtts = $attachmentsByNote[$row['id']] ?? [];
                            ?>
                                <div class="notes-item">
                                    <button type="button" class="btn-edit-pencil" title="Edit note" data-id="<?php echo (int)$row['id']; ?>">✏</button>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this note?');">
                                        <input type="hidden" name="delete_id" value="<?php echo (int)$row['id']; ?>">
                                        <button type="submit" class="btn-delete-x" title="Delete note">×</button>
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
                                            <?php if (!empty($noteAtts)) { ?>
                                            <div class="attachments-list">
                                                <?php foreach ($noteAtts as $att) {
                                                    $isImage = strpos($att['mime_type'], 'image/') === 0;
                                                    $isPdf = $att['mime_type'] === 'application/pdf';
                                                    $icon = $isImage ? '🖼️' : ($isPdf ? '📄' : '📎');
                                                    $fileUrl = '/uploads/equipment/' . htmlspecialchars(basename($att['filename']));
                                                ?>
                                                <div style="display:inline-flex;align-items:center;gap:0;">
                                                    <a href="<?php echo $fileUrl; ?>" class="attachment-chip" target="_blank" rel="noopener" title="<?php echo htmlspecialchars($att['original_name']); ?>">
                                                        <span class="att-icon"><?php echo $icon; ?></span>
                                                        <span class="att-name"><?php echo htmlspecialchars($att['original_name']); ?></span>
                                                    </a>
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this attachment?');">
                                                        <input type="hidden" name="delete_attachment_id" value="<?php echo (int)$att['id']; ?>">
                                                        <button type="submit" class="btn-delete-att" title="Remove attachment">×</button>
                                                    </form>
                                                </div>
                                                <?php } ?>
                                            </div>
                                            <?php } ?>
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
