<?php
/**
 * Tires — per-equipment tire reference sheet with an inline edit modal.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

$canEditEquipments = can_edit_page('equipments');

$equipmentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($equipmentId <= 0) {
    die('Invalid equipment ID.');
}

// Fetch equipment basics
$equipment = db_row(
    'SELECT equipment_id, dhss_equipment_number, dhcst_equipment_number, type, vehicle_year, make, model, current_hours FROM equipments WHERE equipment_id = ? LIMIT 1',
    [$equipmentId],
    'i'
);

if (!$equipment) {
    die('Equipment not found.');
}

// The shared catalog (../catalog_lib.php): each side's tire is saved once and linked to trucks.
require_once __DIR__ . '/../catalog_lib.php';
$catalogReady = false;
try { $catalogReady = eqc_ensure($conn) && eqc_has_column($conn, 'tire_info', 'steer_item_id'); } catch (Throwable $e) { error_log('[tires] catalog: ' . $e->getMessage()); }

// Fetch tire info (single row per equipment expected)
$tire = db_row(
    'SELECT tire_id, steer_tire_make, steer_tire_model, steer_tire_size, drive_tire_make, drive_tire_model, drive_tire_size, '
    . ($catalogReady ? 'steer_item_id, drive_item_id' : 'NULL AS steer_item_id, NULL AS drive_item_id')
    . ' FROM tire_info WHERE equipment_id = ? ORDER BY tire_id ASC LIMIT 1',
    [$equipmentId],
    'i'
) ?? [];
$tireItems = ['steer' => null, 'drive' => null];
if ($catalogReady) {
    $found = eqc_items_for_page($conn, [(int)($tire['steer_item_id'] ?? 0), (int)($tire['drive_item_id'] ?? 0)]);
    foreach (['steer', 'drive'] as $side) {
        $id = (int)($tire[$side . '_item_id'] ?? 0);
        $tireItems[$side] = $found[$id] ?? null;
    }
}

// Fetch minimal list of all equipments for the bottom selector ribbon
$allEquipments = db_rows("SELECT equipment_id, COALESCE(dhss_equipment_number, '') AS number, COALESCE(type,'') AS type FROM equipments ORDER BY equipment_id ASC");

function display_cell($value) {
    $trimmed = trim((string)($value ?? ''));
    return $trimmed === '' ? '—' : htmlspecialchars($trimmed);
}

$equipmentLabel = '';
if (!empty($equipment['dhss_equipment_number'])) {
    $equipmentLabel = $equipment['dhss_equipment_number'];
} elseif (!empty($equipment['dhcst_equipment_number'])) {
    $equipmentLabel = $equipment['dhcst_equipment_number'];
} else {
    $equipmentLabel = '#' . $equipmentId;
}
if (!empty($equipment['type'])) {
    $equipmentLabel .= ' | ' . $equipment['type'];
}

$currentHours = isset($equipment['current_hours']) ? (string)$equipment['current_hours'] : '—';
$tireId = isset($tire['tire_id']) ? (int)$tire['tire_id'] : 0;
portal_start(__DIR__, [
    'title' => 'Tires',
    'css'   => ['tires.css', '../catalog-field.css'],
    'js'    => ['../catalog-field.js', 'tires.js'],
    'page_data' => [
        'canEdit'       => $canEditEquipments,
        'equipmentId'   => $equipmentId,
        'tireId'        => $tireId,
        'tireItems'     => $tireItems,
        'allEquipments' => $allEquipments,
    ],
]);
?>
                    <div class="panel-wrapper">
                        <div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left" style="text-align:left;">
                            <a id="backBtn" href="../view.php" class="equipment-back-btn"><span>Back ← </span></a>
                        </div>
                        <div class="selected-info" aria-live="polite">
                            <div class="hours-bubble">Current equipment hours: <?php echo display_cell($currentHours); ?></div>
                        </div>
                    </div>

                    <div class="oil-page-heading" aria-hidden="true">
                        <h1><?php echo htmlspecialchars($equipmentLabel); ?></h1>
                        <div class="subtitle">Tires Reference Sheet</div>
                    </div>

                    <div class="panel-wrapper" style="margin-top: 4px;">
                        <div class="info-row">
                            <div class="info-card">
                                <div class="card-header">
                                    <h3>Equipment Details</h3>
                                    <?php if (!empty($canEditEquipments)) { ?><button type="button" class="edit-btn" data-scope="equipment">Edit</button><?php } ?>
                                </div>
                                <ul class="info-list">
                                    <li><span class="info-label">Type</span><span class="info-value" id="eq-type-value"><?php echo display_cell($equipment['type'] ?? ''); ?></span></li>
                                    <li><span class="info-label">Year</span><span class="info-value" id="eq-year-value"><?php echo display_cell($equipment['vehicle_year'] ?? ''); ?></span></li>
                                    <li><span class="info-label">Make</span><span class="info-value" id="eq-make-value"><?php echo display_cell($equipment['make'] ?? ''); ?></span></li>
                                    <li><span class="info-label">Model</span><span class="info-value" id="eq-model-value"><?php echo display_cell($equipment['model'] ?? ''); ?></span></li>
                                </ul>
                            </div>

                            <div class="info-card">
                                <div class="card-header">
                                    <h3>Steer Tires</h3>
                                    <?php if (!empty($canEditEquipments)) { ?><button type="button" class="edit-btn" data-scope="steer">Edit</button><?php } ?>
                                </div>
                                <ul class="info-list">
                                    <li><span class="info-label">Make</span><span class="info-value" id="steer-make-value"><?php echo display_cell($tire['steer_tire_make'] ?? ''); ?></span></li>
                                    <li><span class="info-label">Model</span><span class="info-value" id="steer-model-value"><?php echo display_cell($tire['steer_tire_model'] ?? ''); ?></span></li>
                                    <li><span class="info-label">Size</span><span class="info-value" id="steer-size-value"><?php echo display_cell($tire['steer_tire_size'] ?? ''); ?></span></li>
                                </ul>
                            </div>

                            <div class="info-card">
                                <div class="card-header">
                                    <h3>Drive Tires</h3>
                                    <?php if (!empty($canEditEquipments)) { ?><button type="button" class="edit-btn" data-scope="drive">Edit</button><?php } ?>
                                </div>
                                <ul class="info-list">
                                    <li><span class="info-label">Make</span><span class="info-value" id="drive-make-value"><?php echo display_cell($tire['drive_tire_make'] ?? ''); ?></span></li>
                                    <li><span class="info-label">Model</span><span class="info-value" id="drive-model-value"><?php echo display_cell($tire['drive_tire_model'] ?? ''); ?></span></li>
                                    <li><span class="info-label">Size</span><span class="info-value" id="drive-size-value"><?php echo display_cell($tire['drive_tire_size'] ?? ''); ?></span></li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div id="notesContainer" class="notes-panel" data-equipment-id="<?php echo (int)$equipmentId; ?>">
                        <div class="notes-card">
                            <div style="flex:1">
                                <div class="card-header">
                                    <h3>Add Notes</h3>
                                    <button type="button" id="notesActionBtn" class="edit-btn">Add Note</button>
                                </div>
                                <div id="notesViewArea">
                                    <div id="notesDisplay" class="notes-display">No notes yet.</div>
                                    <textarea id="notesEditor" class="notes-editor" style="display:none;"></textarea>
                                    <div id="notesActions" class="notes-actions" style="display:none;">
                                        <button type="button" id="notesSave" class="tire-btn tire-btn--primary">Save</button>
                                        <button type="button" id="notesCancel" class="tire-btn tire-btn--secondary">Cancel</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tire-guide-spacer"></div>
                    <div class="panel-wrapper tire-guide-section">
                        <div class="tire-guide-card">
                            <h3>Tire Size Quick Guide</h3>
                            <p>The two-digit number after the slash mark in a tire size is the aspect ratio. For example, in a size P215/65 R15 tire, the 65 means that the height is equal to 65% of the tire's width. The bigger the aspect ratio, the bigger the tire's sidewall will be.</p>
                            <div class="tire-annotated">
                                <div class="tire-arc" aria-hidden="true"></div>
                            </div>
                        </div>
                    </div>
                <?php if (!empty($canEditEquipments)) { ?>
                <div id="tireEditModal" class="tire-modal" aria-hidden="true">
                    <div class="tire-modal__dialog" role="dialog" aria-modal="true" aria-label="Edit equipment and tires">
                        <div class="tire-modal__header">
                            <h3 class="tire-modal__title">Edit Details</h3>
                            <button type="button" class="tire-modal__close" id="tireModalClose" aria-label="Close">×</button>
                        </div>
                        <div class="tire-modal__error" id="tireModalError"></div>
                        <form id="tireModalForm">
                            <div class="tire-modal__body">
                                <div class="tire-modal__section" data-scope="equipment">
                                    <div class="tire-modal__field">
                                        <label for="modal_type">Type</label>
                                        <input id="modal_type" name="type" type="text" />
                                    </div>
                                    <div class="tire-modal__field">
                                        <label for="modal_year">Year</label>
                                        <input id="modal_year" name="vehicle_year" type="text" />
                                    </div>
                                    <div class="tire-modal__field">
                                        <label for="modal_make">Make</label>
                                        <input id="modal_make" name="make" type="text" />
                                    </div>
                                    <div class="tire-modal__field">
                                        <label for="modal_model">Model</label>
                                        <input id="modal_model" name="model" type="text" />
                                    </div>
                                </div>

                                <div class="tire-modal__section" data-scope="steer" id="steerTireCatalog" data-catalog-group data-catalog-kind="tire">
                                    <div class="tire-modal__field">
                                        <label for="modal_steer_make">Steer Make</label>
                                        <input id="modal_steer_make" name="steer_tire_make" type="text" autocomplete="off" data-catalog="brand" />
                                    </div>
                                    <div class="tire-modal__field">
                                        <label for="modal_steer_model">Steer Model</label>
                                        <input id="modal_steer_model" name="steer_tire_model" type="text" autocomplete="off" data-catalog="model" />
                                    </div>
                                    <div class="tire-modal__field">
                                        <label for="modal_steer_size">Steer Size</label>
                                        <input id="modal_steer_size" name="steer_tire_size" type="text" autocomplete="off" data-catalog="size" />
                                    </div>
                                    <p data-catalog-note hidden></p>
                                </div>

                                <div class="tire-modal__section" data-scope="drive" id="driveTireCatalog" data-catalog-group data-catalog-kind="tire">
                                    <div class="tire-modal__field">
                                        <label for="modal_drive_make">Drive Make</label>
                                        <input id="modal_drive_make" name="drive_tire_make" type="text" autocomplete="off" data-catalog="brand" />
                                    </div>
                                    <div class="tire-modal__field">
                                        <label for="modal_drive_model">Drive Model</label>
                                        <input id="modal_drive_model" name="drive_tire_model" type="text" autocomplete="off" data-catalog="model" />
                                    </div>
                                    <div class="tire-modal__field">
                                        <label for="modal_drive_size">Drive Size</label>
                                        <input id="modal_drive_size" name="drive_tire_size" type="text" autocomplete="off" data-catalog="size" />
                                    </div>
                                    <p data-catalog-note hidden></p>
                                </div>
                            </div>
                            <div class="tire-modal__actions">
                                <button type="button" class="tire-btn tire-btn--secondary" id="tireModalCancel">Cancel</button>
                                <button type="submit" class="tire-btn tire-btn--primary" id="tireModalSave">Save</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php } ?>
<?php
portal_end();
