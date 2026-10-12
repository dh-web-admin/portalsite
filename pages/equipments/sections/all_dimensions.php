<?php
/**
 * Dimension Cheat Sheet — per-equipment dimensions with a reference image panel.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

// Unlike the plainer equipments pages, this admin-hide block is NOT redundant
// with the automatic one in partials/permissions.php: it deliberately leaves
// #uploadImagesBtn / #uploadBtnContainer out of both its own CSS list and its
// JS id-exception, while the automatic block's CSS list *does* hide
// #uploadImagesBtn. Relying on the automatic block alone would hide the
// upload button for non-editors when the original never did. Kept as-is.
//
// This used to be echoed raw before portal_start() ran, landing before the
// doctype. Routing it through portal_start()'s css/js opts instead puts it
// in <head> and at the end of <body> where it belongs, with no behavior
// change for either permission branch.
$css = ['all_dimensions.css'];
$js  = ['all_dimensions.js'];
if (!can_edit_page('equipments')) {
    $css[] = 'all_dimensions_hide.css';
    $js[]  = 'all_dimensions_hide.js';
}

portal_start(__DIR__, [
    'title' => 'Dimension Cheat Sheet',
    'css'   => $css,
    'js'    => $js,
]);
?>
                <div class="page-top-bar" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:32px; width:100%;">
                    <div style="flex:1; display:flex; align-items:center;">
                        <a id="backBtn" href="../index.php" class="equipment-btn equipment-btn--secondary" style="padding:10px 28px;border-radius:8px;font-weight:600;font-size:15px;background:#f3f4f6;color:#6b7280;border:none;text-decoration:none;display:inline-block;margin:0;">Back ← </a>
                    </div>
                    <div style="flex:2; text-align:center;">
                        <h1 class="admin-page-title" style="font-size:2.5rem;font-weight:700;color:#374151;margin:0;">Dimension Cheat Sheet</h1>
                    </div>
                    <div style="flex:1; display:flex; justify-content:flex-end; align-items:center; gap:12px;">
                        <button id="downloadTableBtn" class="download-print-btn">
                            <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M19 12l-7 7-7-7"/></svg>
                            </span>
                            <span>Download CSV</span>
                        </button>
                        <button id="printTableBtn" class="download-print-btn">
                            <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="9" width="12" height="7" rx="2"/><path d="M6 17v2a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-2"/><polyline points="6 9 6 4 18 4 18 9"/><line x1="9" y1="13" x2="15" y2="13"/></svg>
                            </span>
                            <span>Print Table</span>
                        </button>
                    </div>
                </div>

                <div style="display:flex; flex-direction:row; gap:40px; align-items:flex-start; min-height:480px; width:100%;">
                    <div class="dimension-table-area" style="flex:2 1 0; min-width:700px; max-width:70vw;">
                        <table class="dimension-table">
                            <thead>
                            <tr>
                                <!-- ✅ REMOVED DHCS COLUMN -->
                                <th>DHSS<br>#</th>
                                <th>Make</th>
                                <th>Total<br>Height</th>
                                <th>Ground<br>Clearance</th>
                                <th>Total<br>Width</th>
                                <th>Axle<br>Width</th>
                                <th>Weight</th>
                                <th>Length<br>to Back<br>of Rear<br>Tire</th>
                                <th>Length<br>to Back<br>of Auger</th>
                                <th>L.O.A.</th>
                                <th>Actions</th>
                            </tr>
                            </thead>
                            <tbody id="dimensionTableBody">
                            <?php
                            $sql = "
                                SELECT
                                    e.equipment_id AS equipment_id,
                                    e.dhss_equipment_number,
                                    e.make,
                                    d.dimension_id,
                                    d.total_height,
                                    d.ground_clearance,
                                    d.total_width,
                                    d.axle_width,
                                    d.weight,
                                    d.length_rear_tire,
                                    d.length_auger,
                                    d.loa
                                FROM equipments e
                                LEFT JOIN dimensions d ON e.equipment_id = d.equipment_id
                                ORDER BY e.equipment_id ASC
                            ";
                            $result = db()->query($sql);

                            if ($result && $result->num_rows > 0) {
                                while ($row = $result->fetch_assoc()) {
                                    $eid = (int)($row['equipment_id'] ?? 0);
                                    $dimId = (int)($row['dimension_id'] ?? 0);

                                    if ($eid <= 0) {
                                        echo '<tr class="disabled-row"><td colspan="11" style="color:#888;font-style:italic;">Invalid equipment row</td></tr>';
                                        continue;
                                    }

                                    echo '<tr data-equipment-id="' . htmlspecialchars((string)$eid) . '">';
                                    echo '<td>' . htmlspecialchars($row['dhss_equipment_number'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['make'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['total_height'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['ground_clearance'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['total_width'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['axle_width'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['weight'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['length_rear_tire'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['length_auger'] ?? '') . '</td>';
                                    echo '<td>' . htmlspecialchars($row['loa'] ?? '') . '</td>';

                                    echo '<td>';
                                    echo '<button class="edit-dimension-btn"
                                                data-dimension_id="' . htmlspecialchars((string)$dimId) . '"
                                                data-equipment_id="' . htmlspecialchars((string)$eid) . '"
                                                data-dhss_number="' . htmlspecialchars($row['dhss_equipment_number'] ?? '') . '"
                                                data-make="' . htmlspecialchars($row['make'] ?? '') . '"
                                                data-total_height="' . htmlspecialchars($row['total_height'] ?? '') . '"
                                                data-ground_clearance="' . htmlspecialchars($row['ground_clearance'] ?? '') . '"
                                                data-total_width="' . htmlspecialchars($row['total_width'] ?? '') . '"
                                                data-axle_width="' . htmlspecialchars($row['axle_width'] ?? '') . '"
                                                data-weight="' . htmlspecialchars($row['weight'] ?? '') . '"
                                                data-length_rear_tire="' . htmlspecialchars($row['length_rear_tire'] ?? '') . '"
                                                data-length_auger="' . htmlspecialchars($row['length_auger'] ?? '') . '"
                                                data-loa="' . htmlspecialchars($row['loa'] ?? '') . '">Edit</button>';
                                    echo '</td>';

                                    echo '</tr>';
                                }
                            } else {
                                echo '<tr><td colspan="11" style="color:#888;font-style:italic;">No dimension data found.</td></tr>';
                            }
                            ?>
                            </tbody>
                        </table>
                    </div>

                    <div id="dimensionImagePanel" class="no-print" style="flex:0 0 600px; max-width:600px; min-width:400px; margin-left:auto;">
                        <div style="width:100%;text-align:center;margin-bottom:8px;">
                            <span id="dimensionImageCountMsg" style="color:#374151;font-weight:600;font-size:1.1rem;"></span>
                        </div>

                        <div id="uploadBtnContainer">
                            <button id="uploadImagesBtn" disabled>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:middle;margin-right:8px;">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                    <polyline points="17 8 12 3 7 8"></polyline>
                                    <line x1="12" y1="3" x2="12" y2="15"></line>
                                </svg>
                                Upload Selected
                            </button>
                        </div>

                        <div style="display:flex;gap:10px;align-items:center;justify-content:center;margin-bottom:8px; width:100%;">
                            <button id="addImageBtn" disabled style="opacity:0.5;cursor:not-allowed;">Add Image</button>
                        </div>

                        <div class="dimension-image-list" id="dimensionImageList" style="height: calc(100% - 120px);">
                            <span class="no-image">Select an equipment row to view images</span>
                        </div>

                        <!-- image scroller buttons removed; image list uses native scrollbar -->

                        <input type="file" id="dimensionImageInput" accept="image/*" multiple style="display:none;" />
                    </div>
                </div>

                <!-- ✅ Edit Dimension Modal -->
                <div id="editDimensionModal" style="display:none; position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.4); z-index:10000; align-items:center; justify-content:center;">
                    <div class="edit-dimension-modal-content">
                        <h3 class="edit-dimension-modal-title">Edit Dimension Info</h3>

                        <form id="editDimensionForm">
                            <input type="hidden" name="dimension_id" id="edit_dimension_id">
                            <input type="hidden" name="equipment_id" id="edit_equipment_id">

                            <div class="edit-dimension-modal-grid">
                                <div class="edit-dimension-modal-col">
                                    <!-- ✅ REMOVED DHCS FIELD -->
                                    <div class="edit-dimension-field"><label for="edit_make">Make</label><input type="text" name="make" id="edit_make" readonly></div>
                                    <div class="edit-dimension-field"><label for="edit_total_height">Total Height</label><input type="text" name="total_height" id="edit_total_height"></div>
                                    <div class="edit-dimension-field"><label for="edit_total_width">Total Width</label><input type="text" name="total_width" id="edit_total_width"></div>
                                    <div class="edit-dimension-field"><label for="edit_weight">Weight</label><input type="text" name="weight" id="edit_weight"></div>
                                    <div class="edit-dimension-field"><label for="edit_length_auger">Length to Back of Auger</label><input type="text" name="length_auger" id="edit_length_auger"></div>
                                </div>

                                <div class="edit-dimension-modal-col">
                                    <div class="edit-dimension-field"><label for="edit_dhss_number">DHSS #</label><input type="text" name="dhss_number" id="edit_dhss_number" readonly></div>
                                    <div class="edit-dimension-field"><label for="edit_ground_clearance">Ground Clearance</label><input type="text" name="ground_clearance" id="edit_ground_clearance"></div>
                                    <div class="edit-dimension-field"><label for="edit_axle_width">Axle Width</label><input type="text" name="axle_width" id="edit_axle_width"></div>
                                    <div class="edit-dimension-field"><label for="edit_length_rear_tire">Length to Back of Rear Tire</label><input type="text" name="length_rear_tire" id="edit_length_rear_tire"></div>
                                    <div class="edit-dimension-field"><label for="edit_loa">L.O.A.</label><input type="text" name="loa" id="edit_loa"></div>
                                </div>
                            </div>

                            <div class="edit-dimension-modal-actions">
                                <button type="button" id="cancelEditDimensionBtn" class="edit-dimension-cancel-btn">Cancel</button>
                                <button type="submit" class="edit-dimension-save-btn">Save</button>
                            </div>
                        </form>
                    </div>
                </div>

<?php
portal_end();