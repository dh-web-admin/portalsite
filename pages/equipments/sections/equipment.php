<?php
/**
 * Equipment Details — the main per-equipment record, view and edit modes.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

// Handle save changes POST request (move this block to the top to avoid headers already sent)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !can_edit_page('equipments')) {
    http_response_code(403);
    echo '<div style="color:red;margin-bottom:16px;">Forbidden.</div>';
    exit();
}
// This admin-hide block is NOT redundant with the automatic one in
// partials/permissions.php: it additionally hides the save/delete/issue
// buttons specific to this page (button[name="save_changes"], etc.) and adds
// an \bupdate\b text pattern the automatic block doesn't have. Kept as-is.
// Used to be echoed raw before portal_start() ran, landing before the
// doctype. Routed through portal_start()'s css/js opts instead, same as
// all_dimensions.php.
$css = ['equipment.css'];
$js  = ['equipment.js'];
if (!can_edit_page('equipments')) {
    $css[] = 'equipment_hide.css';
    $js[]  = 'equipment_hide.js';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_changes']) && isset($_POST['equipment_id'])) {
    $fields = [
        'dhss_equipment_number', 'type', 'make', 'model', 'engine', 'engine_serial_number',
        'vehicle_year', 'vin', 'transmission', 'trans_serial_number', 'location', 'operating_condition'
    ];
    $updates = [];
    $params = [];
    $types = '';
    foreach ($fields as $field) {
        $updates[] = "$field = ?";
        $params[] = $_POST[$field] ?? '';
        $types .= 's';
    }
    $params[] = $_POST['equipment_id'];
    $types .= 'i';
    $sql = 'UPDATE equipments SET ' . implode(', ', $updates) . ' WHERE equipment_id = ?';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    // Redirect to view mode after save
    $redirectUrl = 'equipment.php?id=' . $_POST['equipment_id'];
    header('Location: ' . $redirectUrl);
    exit();
}

// Handle delete request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_equipment']) && isset($_POST['equipment_id'])) {
    $deleteId = (int)$_POST['equipment_id'];
    if ($deleteId > 0) {
        $stmt = $conn->prepare('DELETE FROM equipments WHERE equipment_id = ?');
        $stmt->bind_param('i', $deleteId);
        $stmt->execute();
        $redirectUrl = 'index.php';
        header('Location: ' . $redirectUrl);
        exit();
    }
}

// Get equipment ID from query string
$equipmentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($equipmentId <= 0) {
    echo "<h2>Invalid equipment ID.</h2>";
    exit();
}

// Fetch all equipments for the ribbon selector
$allEquipments = [];
try {
    $eqRes = $conn->query("SELECT equipment_id, COALESCE(dhss_equipment_number, '') AS number, COALESCE(type, '') AS type FROM equipments ORDER BY equipment_id ASC");
    if ($eqRes) {
        while ($row = $eqRes->fetch_assoc()) {
            $allEquipments[] = $row;
        }
        $eqRes->free();
    }
} catch (Throwable $e) {
    // silently ignore if equipment list fetch fails
}

// Fetch equipment details
$stmt = $conn->prepare('SELECT * FROM equipments WHERE equipment_id = ? LIMIT 1');
$stmt->bind_param('i', $equipmentId);
$stmt->execute();
$res = $stmt->get_result();
$equipment = $res ? $res->fetch_assoc() : null;

if (!$equipment) {
    echo "<h2>Equipment not found.</h2>";
    exit();
}

// Check if in edit mode
$editMode = isset($_GET['edit']) && $_GET['edit'] == '1';

portal_start(__DIR__, [
    'title' => 'Equipment Details - ' . ($equipment['dhss_equipment_number'] ?? 'N/A'),
    'css'   => $css,
    'js'    => $js,
    'page_data' => [
        'allEquipments' => $allEquipments,
        'equipmentId'   => $equipmentId,
    ],
]);
?>
                <div class="equipment-detail-page">
                    <div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left">
                        <a href="../index.php" class="equipment-back-btn">
                            <span>Back ← </span>
                        </a>
                    </div>
                    <?php if ($editMode) { ?>
<form method="POST" style="margin-bottom:0;">
<?php } ?>
<div style="display: flex; justify-content: flex-start; align-items: center; margin-bottom: 18px; gap: 12px;">
    <?php if (!$editMode) { ?>
        <a href="equipment.php?id=<?php echo $equipmentId; ?>&edit=1" class="equipment-action-btn equipment-action-btn--primary" style="min-width: 80px; padding: 8px 20px; font-size: 15px; box-shadow: 0 1px 3px rgba(0,0,0,0.07);">Edit</a>
    <?php } else { ?>
        <button class="equipment-action-btn equipment-action-btn--primary" type="submit" name="save_changes" style="min-width: 80px; padding: 8px 20px; font-size: 15px; box-shadow: 0 1px 3px rgba(0,0,0,0.07);">Save Changes</button>
        <a href="equipment.php?id=<?php echo $equipmentId; ?>" class="equipment-action-btn" style="background:#f3f6f9;color:#2563eb;border-color:#d1d5db;min-width:80px;padding:8px 20px;font-size:15px;box-shadow:0 1px 3px rgba(0,0,0,0.07);text-decoration:none;">Cancel</a>
        <input type="hidden" name="equipment_id" value="<?php echo $equipmentId; ?>" />
        <button type="submit" name="delete_equipment" class="equipment-action-btn" style="background:#ef4444;color:#fff;border-color:#ef4444;min-width:80px;padding:8px 20px;font-size:15px;box-shadow:0 1px 3px rgba(0,0,0,0.07);" onclick="return confirm('Are you sure you want to delete this equipment?');">Delete</button>
    <?php } ?>
</div>
<?php
$isRedStatus = ($equipment['operating_condition'] ?? '') === 'red' || ($equipment['oil_status'] ?? '') === 'red';
?>
<div class="equipment-details-table-wrapper<?php if ($isRedStatus) echo ' equipment-details-table-wrapper--red'; ?>">
    <div class="equipment-details-row" style="display: flex; align-items: flex-start;">
      <div class="equipment-details-table-wrapper" style="flex: 1;">
        <table class="equipment-details-table">
            <tbody>
                <tr>
                    <th class="equipment-label-cell">DHSS Equipment #</th>
                    <td class="equipment-value-cell">
                        <?php if ($editMode) { ?>
                            <input type="text" name="dhss_equipment_number" value="<?php echo htmlspecialchars($equipment['dhss_equipment_number'] ?? ''); ?>" class="equipment-editable-cell" />
                        <?php } else { ?>
                            <?php echo htmlspecialchars($equipment['dhss_equipment_number'] ?? ''); ?>
                        <?php } ?>
                    </td>
                    <th class="equipment-label-cell">Make</th>
                    <td class="equipment-value-cell equipment-value-cell--border">
                        <?php if ($editMode) { ?>
                            <input type="text" name="make" value="<?php echo htmlspecialchars($equipment['make'] ?? ''); ?>" class="equipment-editable-cell" />
                        <?php } else { ?>
                            <?php echo htmlspecialchars($equipment['make'] ?? ''); ?>
                        <?php } ?>
                    </td>
                </tr>
                <tr>
                    <th class="equipment-label-cell">Type</th>
                    <td class="equipment-value-cell">
                        <?php if ($editMode) { ?>
                            <input type="text" name="type" value="<?php echo htmlspecialchars($equipment['type'] ?? ''); ?>" class="equipment-editable-cell" />
                        <?php } else { ?>
                            <?php echo htmlspecialchars($equipment['type'] ?? ''); ?>
                        <?php } ?>
                    </td>
                    <th class="equipment-label-cell">Engine</th>
                    <td class="equipment-value-cell equipment-value-cell--border">
                        <?php if ($editMode) { ?>
                            <input type="text" name="engine" value="<?php echo htmlspecialchars($equipment['engine'] ?? ''); ?>" class="equipment-editable-cell" />
                        <?php } else { ?>
                            <?php echo htmlspecialchars($equipment['engine'] ?? ''); ?>
                        <?php } ?>
                    </td>
                </tr>
                <tr>
                    <th class="equipment-label-cell">Year</th>
                    <td class="equipment-value-cell">
                        <?php if ($editMode) { ?>
                            <input type="text" name="vehicle_year" value="<?php echo htmlspecialchars($equipment['vehicle_year'] ?? ''); ?>" class="equipment-editable-cell" />
                        <?php } else { ?>
                            <?php echo htmlspecialchars($equipment['vehicle_year'] ?? ''); ?>
                        <?php } ?>
                    </td>
                    <th class="equipment-label-cell">Engine Serial Number</th>
                    <td class="equipment-value-cell equipment-value-cell--border">
                        <?php if ($editMode) { ?>
                            <input type="text" name="engine_serial_number" value="<?php echo htmlspecialchars($equipment['engine_serial_number'] ?? ''); ?>" class="equipment-editable-cell" />
                        <?php } else { ?>
                            <?php echo htmlspecialchars($equipment['engine_serial_number'] ?? ''); ?>
                        <?php } ?>
                    </td>
                </tr>
            <tr>
    <th class="equipment-label-cell">Vin #</th>
    <td class="equipment-value-cell">
        <?php if ($editMode) { ?>
            <input type="text" name="vin" value="<?php echo htmlspecialchars($equipment['vin'] ?? ''); ?>" class="equipment-editable-cell" />
        <?php } else { ?>
            <?php echo htmlspecialchars($equipment['vin'] ?? ''); ?>
        <?php } ?>
    </td>
    <th class="equipment-label-cell">Transmission</th>
    <td class="equipment-value-cell equipment-value-cell--border">
        <?php if ($editMode) { ?>
            <input type="text" name="transmission" value="<?php echo htmlspecialchars($equipment['transmission'] ?? ''); ?>" class="equipment-editable-cell" />
        <?php } else { ?>
            <?php echo htmlspecialchars($equipment['transmission'] ?? ''); ?>
        <?php } ?>
    </td>
</tr>
<tr>
    <th class="equipment-label-cell">Model</th>
    <td class="equipment-value-cell">
        <?php if ($editMode) { ?>
            <input type="text" name="model" value="<?php echo htmlspecialchars($equipment['model'] ?? ''); ?>" class="equipment-editable-cell" />
        <?php } else { ?>
            <?php echo htmlspecialchars($equipment['model'] ?? ''); ?>
        <?php } ?>
    </td>
    <th class="equipment-label-cell">Transmission Serial</th>
    <td class="equipment-value-cell equipment-value-cell--border">
        <?php if ($editMode) { ?>
            <input type="text" name="trans_serial_number" value="<?php echo htmlspecialchars($equipment['trans_serial_number'] ?? ''); ?>" class="equipment-editable-cell" />
        <?php } else { ?>
            <?php echo htmlspecialchars($equipment['trans_serial_number'] ?? ''); ?>
        <?php } ?>
    </td>
</tr>
                <tr>
                    <th class="equipment-label-cell">Location</th>
                    <td class="equipment-value-cell">
                        <?php if ($editMode) { ?>
                            <input type="text" name="location" value="<?php echo htmlspecialchars($equipment['location'] ?? ''); ?>" class="equipment-editable-cell" />
                        <?php } else { ?>
                            <?php echo htmlspecialchars($equipment['location'] ?? ''); ?>
                        <?php } ?>
                    </td>
                    <th class="equipment-label-cell">Engine Operating Condition</th>
                    <td class="equipment-value-cell equipment-value-cell--border">
                        <?php if ($editMode) { ?>
                            <select name="operating_condition" class="equipment-editable-cell">
                                <option value="green" <?php if (($equipment['operating_condition'] ?? '') === 'green') echo 'selected'; ?>>Green</option>
                                <option value="yellow" <?php if (($equipment['operating_condition'] ?? '') === 'yellow') echo 'selected'; ?>>Yellow</option>
                                <option value="red" <?php if (($equipment['operating_condition'] ?? '') === 'red') echo 'selected'; ?>>Red</option>
                            </select>
                        <?php } else {
                            $val = trim((string)($equipment['operating_condition'] ?? ''));
                            $svgMap = [
                                'green' => 'greenengine.svg',
                                'yellow' => 'yellowengine.svg',
                                'red' => 'redengine.svg'
                            ];
                            if ($val !== '' && isset($svgMap[$val])) {
                                echo '<img src="../assets/images/' . htmlspecialchars($svgMap[$val]) . '" alt="' . htmlspecialchars($val) . ' engine" style="height:28px;vertical-align:middle;" />';
                            } else {
                                echo '<span class="equipment-pill equipment-pill--neutral">__</span>';
                            }
                        } ?>
                    </td>
                </tr>
                <tr>
                    <th class="equipment-label-cell">Filter Status</th>
                    <td class="equipment-value-cell equipment-value-cell--border" colspan="3">
                        <?php
                            $filterVal = trim((string)($equipment['air_filters'] ?? ''));
                            if ($filterVal === '') {
                                echo '<div class="equipment-filter-placeholder" data-equipment-id="' . $equipmentId . '">';
                                echo '<img src="../assets/images/nofilter.svg" alt="__" style="height:28px;vertical-align:middle;" />';
                                echo '<button class="equipment-add-filter-btn" onclick="window.location.href=\'airfilters.php?id=' . $equipmentId . '\'" style="display:none;">Add Filter</button>';
                                echo '</div>';
                            } else {
                                $fv = strtolower($filterVal);
                                $filterSvgMap = [
                                    'green' => 'greenfilter.svg',
                                    'yellow' => 'yellowfilter.svg',
                                    'red' => 'redfilter.svg'
                                ];
                                if (isset($filterSvgMap[$fv])) {
                                    echo '<img src="../assets/images/' . htmlspecialchars($filterSvgMap[$fv]) . '" alt="' . htmlspecialchars($filterVal) . '" style="height:28px;vertical-align:middle;" />';
                                } else {
                                    echo htmlspecialchars($filterVal);
                                }
                            }
                        ?>
                    </td>
                </tr>
                <tr>
                    <th class="equipment-label-cell">Oil Status</th>
                    <td class="equipment-value-cell equipment-value-cell--border" colspan="3">
                        <?php
                            $val = trim((string)($equipment['oil_status'] ?? ''));
                            $oilSvgMap = [
                                'green' => 'greenoil.svg',
                                'yellow' => 'yellowoil.svg',
                                'red' => 'redoil.svg'
                            ];
                            if ($val !== '' && isset($oilSvgMap[$val])) {
                                echo '<img src="../assets/images/' . htmlspecialchars($oilSvgMap[$val]) . '" alt="' . htmlspecialchars($val) . ' oil" style="height:28px;vertical-align:middle;" />';
                            } else {
                                echo '<div class="equipment-oil-placeholder" data-equipment-id="' . $equipmentId . '">';
                                echo '<img src="../assets/images/nooil.svg" alt="__" style="height:28px;vertical-align:middle;" />';
                                echo '<button class="equipment-add-oil-btn" onclick="window.location.href=\'oil_status.php?id=' . $equipmentId . '\'" style="display:none;">Add Oil</button>';
                                echo '</div>';
                            }
                        ?>
                    </td>
                </tr>
            </tbody>
        </table>
      </div>
    </div>
</div>
<input type="hidden" name="equipment_id" value="<?php echo $equipmentId; ?>" />
</form>

                    <hr class="equipment-section-separator" />
                    <!-- Future Sections Placeholder -->
                    <div class="equipment-future-section">
                                                <div class="equipment-tabs-container">
            <div class="equipment-tabs">
                <a class="equipment-tab" href="airfilters.php?id=<?php echo $equipmentId; ?>">Filters</a>
                <a class="equipment-tab" href="tires.php?id=<?php echo $equipmentId; ?>">Tires</a>
                <a class="equipment-tab" href="oil_status.php?id=<?php echo $equipmentId; ?>">Oil</a>
                <button class="equipment-tab">Manuals</button>
                <a class="equipment-tab" href="warranty.php?id=<?php echo $equipmentId; ?>">Warranty</a>
                <a class="equipment-tab" href="parts.php?id=<?php echo $equipmentId; ?>">Parts</a>
                <a class="equipment-tab" href="all_dimensions.php?id=<?php echo $equipmentId; ?>">Dimensions</a>
                <button class="equipment-tab">Photos</button>
                <a class="equipment-tab" id="wishlistBtn" href="wishlist.php?id=<?php echo (int)$equipmentId; ?>" style="margin-left:6px;">Wishlist</a>
                <a class="equipment-tab" href="notes.php?id=<?php echo (int)$equipmentId; ?>" style="margin-left:6px;">Notes</a>
            </div>
        </div>

                        <div style="display: flex; justify-content: flex-start; align-items: center; margin-bottom: 8px;">
                            <button id="new-issue-btn" class="admin-only" style="padding: 8px 18px; border-radius: 6px; background: #2563eb; color: #fff; font-weight: 700; font-size: 15px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.07); cursor: pointer; transition: background 0.2s;">New Issue</button>
                        </div>
                        
                        <!-- New Issue Modal -->
                        <div id="newIssueModal" class="equipment-modal" style="display:none;" aria-hidden="true">
                            <div class="equipment-modal__dialog" role="dialog" aria-modal="true" aria-label="Create new issue">
                                <div class="equipment-modal__header">
                                    <h3 class="equipment-modal__title">Create New Issue</h3>
                                    <button id="closeNewIssueModal" class="equipment-icon-btn" type="button" aria-label="Close">×</button>
                                </div>
                                <form id="newIssueForm" class="equipment-form" autocomplete="off">
                                    <input type="hidden" id="issue_equipment_id" name="equipment_id" value="<?php echo (int)$equipmentId; ?>" />
                                    <div class="equipment-form__grid" style="grid-template-columns: 1fr 1fr 1fr;">
                                        <div class="equipment-form__field">
                                            <label for="issue_date_reported">Date Reported</label>
                                            <input id="issue_date_reported" name="date_reported" type="datetime-local" required />
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="issue_reported_by">Reported by</label>
                                            <input id="issue_reported_by" name="reported_by" type="text" list="reportedByList" autocomplete="off" required />
                                            <datalist id="reportedByList">
                                                <!-- JS will populate with user names -->
                                            </datalist>
                                        </div>
                                        <div class="equipment-form__field" style="grid-column: span 2;">
                                            <label for="issue_reported_issues">Reported Issues</label>
                                            <textarea id="issue_reported_issues" name="reported_issues" rows="3" style="width:100%;resize:vertical;" required></textarea>
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="issue_equipment_location">Equipment Location</label>
                                            <input id="issue_equipment_location" name="equipment_location" type="text" required />
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="issue_operating_condition">Operating Condition</label>
                                            <select id="issue_operating_condition" name="operating_condition" required>
                                                <option value="">Select...</option>
                                                <option value="green">Fully operable</option>
                                                <option value="yellow">minor issue|operable</option>
                                                <option value="red">inoperable</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="equipment-form__actions" style="margin-top:18px;">
                                        <button id="cancelNewIssue" class="equipment-btn equipment-btn--secondary" type="button">Cancel</button>
                                        <button id="saveNewIssue" class="equipment-btn" type="submit">Save</button>
                                    </div>
                                    <div id="newIssueError" class="equipment-form__error" role="alert" style="display:none;"></div>
                                </form>
                            </div>
                        </div>

                        <!-- Edit Issue Modal -->
                        <div id="editIssueModal" class="equipment-modal" style="display:none;" aria-hidden="true">
                            <div class="equipment-modal__dialog" role="dialog" aria-modal="true" aria-label="Edit issue">
                                <div class="equipment-modal__header">
                                    <h3 class="equipment-modal__title">Edit Issue</h3>
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <button id="editTopFieldsBtn" class="equipment-btn equipment-btn--secondary" type="button" style="padding: 6px 16px; font-size: 0.9rem;">Edit</button>
                                        <button id="closeEditIssueModal" class="equipment-icon-btn" type="button" aria-label="Close">×</button>
                                    </div>
                                </div>
                                <form id="editIssueForm" class="equipment-form" autocomplete="off">
                                    <input type="hidden" id="edit_equipment_id" name="equipment_id" value="<?php echo (int)$equipmentId; ?>" />
                                    <input type="hidden" id="edit_issue_id" name="issue_id" value="" />
                                    <input type="hidden" id="edit_original_date_reported" name="original_date_reported" value="" />
                                    <input type="hidden" id="edit_original_operating_condition" name="original_operating_condition" value="" />
                                    <div class="equipment-form__grid" style="grid-template-columns: repeat(3, minmax(220px,1fr));">
                                        <div class="equipment-form__field">
                                            <label for="edit_date_reported">Date Reported</label>
                                            <input id="edit_date_reported" name="date_reported" type="date" required readonly />
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="edit_reported_by">Reported by</label>
                                            <input id="edit_reported_by" name="reported_by" type="text" list="reportedByList" autocomplete="off" required readonly />
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="edit_operating_condition">Operating Condition</label>
                                            <select id="edit_operating_condition" name="operating_condition" disabled>
                                                <option value="">Select...</option>
                                                <option value="green">Fully operable</option>
                                                <option value="yellow">minor issue|operable</option>
                                                <option value="red">inoperable</option>
                                            </select>
                                        </div>

                                        <div class="equipment-form__field" style="grid-column: span 3;">
                                            <label for="edit_reported_issues">Reported Issues</label>
                                            <textarea id="edit_reported_issues" name="reported_issues" rows="3" style="width:100%;resize:vertical;" required readonly></textarea>
                                        </div>
                                        <div class="equipment-form__field" style="grid-column: span 3;">
                                            <label for="edit_equipment_location">Equipment Location</label>
                                            <input id="edit_equipment_location" name="equipment_location" type="text" required readonly />
                                        </div>
                                        <div style="grid-column: span 3; width:100%;"><hr style="border:0;border-top:3px solid #334155;margin:12px 0 12px 0;"></div>

                                        <div class="equipment-form__field">
                                            <label for="edit_condition_after">Condition After Repair</label>
                                            <select id="edit_condition_after" name="condition_after_repair">
                                                <option value="">(leave blank to keep original)</option>
                                                <option value="green">Fully operable</option>
                                                <option value="yellow">minor issue|operable</option>
                                                <option value="red">inoperable</option>
                                            </select>
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="edit_date_repaired">Date Repaired</label>
                                            <input id="edit_date_repaired" name="date_repaired" type="date" />
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="edit_equipment_hours">Equipment Hours</label>
                                            <input id="edit_equipment_hours" name="equipment_hours_at_repair" type="number" step="1" min="0" />
                                        </div>
                                        <div class="equipment-form__field" style="grid-column: span 2;">
                                            <label for="edit_mechanic_diagnosis">Mechanic Diagnosis</label>
                                            <textarea id="edit_mechanic_diagnosis" name="mechanic_diagnosis" rows="2" style="width:100%;resize:vertical;"></textarea>
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="edit_repair_mechanic">Repair Mechanic</label>
                                            <input id="edit_repair_mechanic" name="repair_mechanic" type="text" />
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="edit_parts_fixed">Parts Fixed</label>
                                            <input id="edit_parts_fixed" name="parts_fixed" type="text" />
                                        </div>
                                        <div class="equipment-form__field">
                                            <label for="edit_pictures_input">Pictures</label>
                                            <input id="edit_pictures_input" name="pictures_files[]" type="file" accept="image/*" multiple />
                                            <input type="hidden" id="edit_existing_pictures" name="existing_pictures" value="" />
                                            <div id="edit_pictures_preview" style="margin-top:8px; display:flex; gap:8px; flex-wrap:wrap;"></div>
                                        </div>
                                    </div>
                                    <div class="equipment-form__actions" style="margin-top:18px; justify-content: space-between;">
                                        <button id="deleteEditIssue" class="equipment-btn" type="button" style="background: #dc2626; color: #fff;">Delete Issue</button>
                                        <div style="display: flex; gap: 16px;">
                                            <button id="cancelEditIssue" class="equipment-btn equipment-btn--secondary" type="button">Cancel</button>
                                            <button id="saveEditIssue" class="equipment-btn" type="submit">Update Issue</button>
                                        </div>
                                    </div>
                                    <div id="editIssueError" class="equipment-form__error" role="alert" style="display:none;"></div>
                                </form>
                            </div>
                        </div>

                        <div class="equipment-card">
                            <div class="equipment-card-header">
                                <h2 class="equipment-card-title">Equipment History</h2>
                            </div>
                            <div style="overflow-x: auto;">
                                <table class="equipment-history-table">
                                    <thead>       
                                        <tr>
                                            <th style="width: 70px;">Issue #</th>
                                            <th>Reported Issues</th>
                                            <th>Reported by</th>
                                            <th>Date Reported</th>
                                            <th>Equipment Location</th>
                                            <th>Operating Condition</th>
                                            <th>Condition After Repair</th>
                                            <th>Mechanic Diagnosis</th>
                                            <th>Equipment Hours</th>
                                            <th>Date Repaired</th>
                                            <th>Repair Mechanic</th>
                                            <th>Parts fixed</th>
                                            <th>pictures</th>
                                        </tr>
                                    </thead>
                                    <tbody>
<?php
    // Check whether the 'condition_after_repair' column exists in this database.
    $afterColRes = $conn->query("SHOW COLUMNS FROM equipment_history LIKE 'condition_after_repair'");
    if ($afterColRes && $afterColRes->num_rows > 0) {
        $afterSelect = 'condition_after_repair, ';
    } else {
        // Column doesn't exist on this install; return NULL for compatibility so code can continue
        $afterSelect = "NULL AS condition_after_repair, ";
    }

    $sql = 'SELECT id, date_reported, reported_issues, reported_by, equipment_location, operating_condition, ' . $afterSelect . 'mechanic_diagnosis, equipment_hours_at_repair, date_repaired, repair_mechanic, parts_fixed, pictures, is_edited_copy, original_issue_id FROM equipment_history WHERE equipment_id = ? ORDER BY date_reported DESC, id DESC';
    $historyStmt = $conn->prepare($sql);
    $historyStmt->bind_param('i', $equipmentId);
    $historyStmt->execute();
    $historyRes = $historyStmt->get_result();

// Build arrays to track the chain of edits
$allRows = [];
$rowsById = [];
$hasNewerVersion = []; // Track which rows have newer versions (edited copies)

if ($historyRes && $historyRes->num_rows > 0) {
    while ($row = $historyRes->fetch_assoc()) {
        $allRows[] = $row;
        $rowsById[$row['id']] = $row;
        // If this is an edited copy, mark its parent as having a newer version
        if (!empty($row['is_edited_copy']) && !empty($row['original_issue_id'])) {
            $hasNewerVersion[$row['original_issue_id']] = true;
        }
    }

    // Compute per-equipment issue numbers (local numbering starting at 1)
    // Group rows by their canonical issue id (original_issue_id if present, else id)
    $issueNumbers = [];
    $canonDates = [];
    foreach ($allRows as $r) {
        $canonical = !empty($r['original_issue_id']) ? (int)$r['original_issue_id'] : (int)$r['id'];
        // Prefer the canonical row's date_reported when available
        if (isset($rowsById[$canonical]) && !empty($rowsById[$canonical]['date_reported'])) {
            $d = $rowsById[$canonical]['date_reported'];
        } else {
            $d = $r['date_reported'] ?? '';
        }
        // keep earliest date if multiple
        if (!isset($canonDates[$canonical]) || ($d !== '' && $d < $canonDates[$canonical])) {
            $canonDates[$canonical] = $d;
        }
    }

    // Build list and sort by date asc, then id asc
    $canonList = [];
    foreach ($canonDates as $cid => $dt) {
        $canonList[] = ['id' => (int)$cid, 'date' => $dt];
    }
    usort($canonList, function($a, $b) {
        if ($a['date'] === $b['date']) return $a['id'] - $b['id'];
        return strcmp($a['date'], $b['date']);
    });

    $num = 1;
    foreach ($canonList as $c) {
        $issueNumbers[$c['id']] = $num++;
    }
}

// Debug helper: show counts when ?debug=1 is present
    if (!empty($_GET['debug'])) {
    $fetched = $historyRes ? $historyRes->num_rows : 0;
    $hiddenIds = array_keys($hasNewerVersion);
    echo '<tr><td colspan="13" style="background:#fff7ed;color:#92400e;padding:8px;font-weight:600;">Debug: fetched ' . intval($fetched) . ' rows; hidden originals: ' . htmlspecialchars(json_encode($hiddenIds)) . '</td></tr>';
}

if (count($allRows) > 0) {
    foreach ($allRows as $row) {
        $rowData = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
        $hasNewer = isset($hasNewerVersion[$row['id']]);
        
        $rowClass = 'equipment-history-row';
        if (!empty($row['is_edited_copy'])) {
            $rowClass .= ' equipment-history-copy-row';
        }
        
        // Hide rows only if they have a newer edited copy version
        // Show all standalone issues (non-edited copies) and the latest version of each edited chain
        if ($hasNewer) {
            // This row has a newer edited copy, so hide it by default
            $rowClass .= ' equipment-history-original-hidden';
        }
        
        echo '<tr class="' . $rowClass . '" data-row="' . $rowData . '"';
        if (!empty($row['is_edited_copy']) && !empty($row['original_issue_id'])) {
            echo ' data-original-id="' . htmlspecialchars($row['original_issue_id']) . '"';
        }
        if ($hasNewer) {
            echo ' data-issue-id="' . htmlspecialchars($row['id']) . '"';
        }
        echo '>';
        // Issue number column (per-equipment local numbering), with edit button and edited copy marker if needed
        // Determine canonical id for this issue (original_issue_id if present, else id)
        $canonicalId = !empty($row['original_issue_id']) ? (int)$row['original_issue_id'] : (int)$row['id'];
        $displayNumber = isset($issueNumbers[$canonicalId]) ? $issueNumbers[$canonicalId] : (int)$row['id'];
        echo '<td class="equipment-history-edit-cell">';
        if (!$hasNewer) {
            echo '<button class="equipment-history-edit-btn" aria-label="Edit">✎</button> ';
            if (!empty($row['is_edited_copy'])) {
                echo '<span class="equipment-edited-copy-badge equipment-copy-toggle" title="Click to show previous version">edited</span>';
            } else {
                echo htmlspecialchars($displayNumber);
            }
        } else {
            // Hidden previous versions just show their issue number
            echo htmlspecialchars($displayNumber);
        }
        echo '</td>';
        echo '<td>' . nl2br(htmlspecialchars($row['reported_issues'] ?? '')) . '</td>';
        echo '<td>' . htmlspecialchars($row['reported_by'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['date_reported'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['equipment_location'] ?? '') . '</td>';
        // Format operating condition for display
        $opCondition = strtolower(trim($row['operating_condition'] ?? ''));
        $opConditionDisplay = '';
        if ($opCondition === 'green') {
            $opConditionDisplay = 'Fully operable';
        } elseif ($opCondition === 'yellow') {
            $opConditionDisplay = 'minor issue|operable';
        } elseif ($opCondition === 'red') {
            $opConditionDisplay = 'inoperable';
        } else {
            $opConditionDisplay = htmlspecialchars($row['operating_condition'] ?? '');
        }
        echo '<td>' . htmlspecialchars($opConditionDisplay) . '</td>';
        // Condition After Repair column (if present)
        $afterCond = strtolower(trim($row['condition_after_repair'] ?? ''));
        $afterCondDisplay = '';
        if ($afterCond === 'green') {
            $afterCondDisplay = 'Fully operable';
        } elseif ($afterCond === 'yellow') {
            $afterCondDisplay = 'minor issue|operable';
        } elseif ($afterCond === 'red') {
            $afterCondDisplay = 'inoperable';
        } else {
            $afterCondDisplay = $row['condition_after_repair'] ?? '';
        }
        echo '<td>' . htmlspecialchars($afterCondDisplay) . '</td>';
        echo '<td>' . htmlspecialchars($row['mechanic_diagnosis'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['equipment_hours_at_repair'] ?? '') . '</td>';
        $rawDateRepaired = $row['date_repaired'] ?? '';
        $displayDateRepaired = '';
        if (trim((string)$rawDateRepaired) !== '') {
            $ts = strtotime($rawDateRepaired);
            if ($ts !== false && $ts !== -1) {
                $displayDateRepaired = date('m/d/Y', $ts);
            } else {
                $displayDateRepaired = $rawDateRepaired;
            }
        }
        echo '<td>' . htmlspecialchars($displayDateRepaired) . '</td>';
        echo '<td>' . htmlspecialchars($row['repair_mechanic'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($row['parts_fixed'] ?? '') . '</td>';
        // Pictures column: show 'View pictures' button when pictures exist
        $picsRaw = $row['pictures'] ?? '';
        $picsArr = [];
        if (trim((string)$picsRaw) !== '') {
            $tmp = array_filter(array_map('trim', explode(',', $picsRaw)));
            foreach ($tmp as $p) if ($p !== '') $picsArr[] = $p;
        }
        if (count($picsArr) > 0) {
            $picsJson = htmlspecialchars(json_encode(array_values($picsArr)), ENT_QUOTES, 'UTF-8');
            echo '<td><button class="view-pictures-btn" data-issue-id="' . htmlspecialchars($row['id']) . '" data-pictures="' . $picsJson . '">View pictures</button></td>';
        } else {
            echo '<td></td>';
        }
        echo '</tr>';
    }
} else {
    echo '<tr><td colspan="13" style="text-align: center; padding: 24px; color: #94a3b8;">No history records yet. Add equipment issues and repairs to track maintenance history.</td></tr>';
}
$historyStmt->close();
?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

<!-- Pictures viewer modal (full-viewport image) -->
<div id="picturesModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.95); z-index:12000; align-items:center; justify-content:center;">
    <div style="position:relative; width:100%; height:100%; display:flex; align-items:center; justify-content:center;">
        <img id="picturesModalImg" src="" alt="" style="max-width:100vw; max-height:100vh; width:auto; height:auto; object-fit:contain; display:block;" />

        <button id="picturesPrev" style="position:absolute; left:18px; top:50%; transform:translateY(-50%); background:rgba(0,0,0,0.5); color:#fff; border:none; width:56px; height:56px; border-radius:28px; cursor:pointer; font-size:20px; display:flex; align-items:center; justify-content:center;">◀</button>
        <button id="picturesNext" style="position:absolute; right:18px; top:50%; transform:translateY(-50%); background:rgba(0,0,0,0.5); color:#fff; border:none; width:56px; height:56px; border-radius:28px; cursor:pointer; font-size:20px; display:flex; align-items:center; justify-content:center;">▶</button>

        <button id="picturesClose" aria-label="Close pictures" style="position:absolute; right:18px; top:18px; background:rgba(0,0,0,0.6); color:#fff; border:none; padding:10px 12px; border-radius:20px; cursor:pointer; font-size:18px; z-index:13000;">✕</button>
    </div>
</div>


<!-- Bottom centered equipment selector ribbon -->
<div id="equipmentRibbon" style="position:fixed;left:50%;transform:translateX(-50%);bottom:18px;z-index:999;background:rgba(255,255,255,0.96);padding:8px 12px;border-radius:999px;box-shadow:0 6px 20px rgba(2,6,23,0.08);display:flex;gap:8px;align-items:center;max-width:95%;overflow:auto;">
    <!-- chips inserted here -->
</div>


<?php
portal_end();