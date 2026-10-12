<?php
/**
 * All Tires — tire spec cheat-sheet across all equipment.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

portal_start(__DIR__, [
    'title' => 'All Tires',
    'css'   => ['all_tires.css'],
    'js'    => ['all_tires.js'],
]);
?>
                    <!-- Edit Tire Modal. Safe to nest inside the layout's content wrappers:
                         none of them set transform/filter/contain, so this position:fixed
                         overlay still positions against the viewport, not a container. -->
                    <div id="editTireModal" style="display:none; position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.4); z-index:10000; align-items:center; justify-content:center;">
                        <div style="background:#fff; border-radius:12px; box-shadow:0 8px 32px rgba(0,0,0,0.2); padding:32px 28px; min-width:400px; max-width:96vw;">
                            <h3 style="margin-bottom:18px; font-size:1.3rem; font-weight:700; color:#374151;">Edit Tire Info</h3>
                            <form id="editTireForm">
                                <input type="hidden" name="tire_id" id="edit_tire_id">
                                <input type="hidden" name="equipment_id" id="edit_equipment_id">
                                <div style="margin-bottom:12px;">
                                    <label style="font-weight:600;color:#374151;margin-bottom:4px;display:block;">Steer Tire Make</label>
                                    <input type="text" name="steer_tire_make" id="edit_steer_tire_make" style="width:100%;padding:10px 12px;border-radius:6px;border:1px solid #d1d5db;font-size:15px;">
                                </div>
                                <div style="margin-bottom:12px;">
                                    <label style="font-weight:600;color:#374151;margin-bottom:4px;display:block;">Steer Tire Model</label>
                                    <input type="text" name="steer_tire_model" id="edit_steer_tire_model" style="width:100%;padding:10px 12px;border-radius:6px;border:1px solid #d1d5db;font-size:15px;">
                                </div>
                                <div style="margin-bottom:12px;">
                                    <label style="font-weight:600;color:#374151;margin-bottom:4px;display:block;">Steer Tire Size</label>
                                    <input type="text" name="steer_tire_size" id="edit_steer_tire_size" style="width:100%;padding:10px 12px;border-radius:6px;border:1px solid #d1d5db;font-size:15px;">
                                </div>
                                <div style="margin-bottom:12px;">
                                    <label style="font-weight:600;color:#374151;margin-bottom:4px;display:block;">Drive Tire Make</label>
                                    <input type="text" name="drive_tire_make" id="edit_drive_tire_make" style="width:100%;padding:10px 12px;border-radius:6px;border:1px solid #d1d5db;font-size:15px;">
                                </div>
                                <div style="margin-bottom:12px;">
                                    <label style="font-weight:600;color:#374151;margin-bottom:4px;display:block;">Drive Tire Model</label>
                                    <input type="text" name="drive_tire_model" id="edit_drive_tire_model" style="width:100%;padding:10px 12px;border-radius:6px;border:1px solid #d1d5db;font-size:15px;">
                                </div>
                                <div style="margin-bottom:18px;">
                                    <label style="font-weight:600;color:#374151;margin-bottom:4px;display:block;">Drive Tire Size</label>
                                    <input type="text" name="drive_tire_size" id="edit_drive_tire_size" style="width:100%;padding:10px 12px;border-radius:6px;border:1px solid #d1d5db;font-size:15px;">
                                </div>
                                <div style="display:flex;gap:16px;justify-content:flex-end;">
                                    <button type="button" id="cancelEditTireBtn" style="background:#e5e7eb;color:#374151;border:none;border-radius:6px;padding:10px 24px;font-size:15px;font-weight:600;cursor:pointer;transition:background 0.15s;">Cancel</button>
                                    <button type="submit" style="background:#43b77a;color:#fff;border:none;border-radius:6px;padding:10px 24px;font-size:15px;font-weight:600;cursor:pointer;transition:background 0.15s;">Save</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <h1 class="admin-page-title" style="text-align:center;margin-top:32px;margin-bottom:24px;">All Tires Cheat-Sheet</h1>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                        <div>
                            <a href="../index.php" class="equipment-btn equipment-btn--secondary">Back ← </a>
                        </div>
                        <div>
                            <button id="downloadCsvBtn" class="download-print-btn">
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
                    <div class="table-area engine-table-area">
                        <div class="engine-table-scroll-x" style="overflow-x:auto;width:100%;margin-bottom:8px;">
                            <div style="height:1px;width:1200px;"></div>
                        </div>
                        <table class="project-table equipment-table engine-table">
                            <thead>
                                <tr>
                                    <th>DHSS #</th>
                                    <th>Type</th>
                                    <th>Year</th>
                                    <th>Make</th>
                                    <th>Model</th>
                                    <th>Steer Tire Make</th>
                                    <th>Steer Tire Model</th>
                                    <th>Steer Tire Size</th>
                                    <th>Drive Tire Make</th>
                                    <th>Drive Tire Model</th>
                                    <th>Drive Tire Size</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT e.equipment_id, e.dhcst_equipment_number, e.dhss_equipment_number, e.type, e.vehicle_year, e.make, e.model, t.tire_id, t.steer_tire_make, t.steer_tire_model, t.steer_tire_size, t.drive_tire_make, t.drive_tire_model, t.drive_tire_size FROM equipments e LEFT JOIN tire_info t ON e.equipment_id = t.equipment_id ORDER BY e.equipment_id DESC";
                                $result = db()->query($sql);
                                if ($result && $result->num_rows > 0) {
                                    while ($row = $result->fetch_assoc()) {
                                        echo '<tr>';
                                        echo '<td>' . htmlspecialchars($row['dhss_equipment_number'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['type'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['vehicle_year'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['make'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['model'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['steer_tire_make'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['steer_tire_model'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['steer_tire_size'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['drive_tire_make'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['drive_tire_model'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['drive_tire_size'] ?? '') . '</td>';
                                        echo '<td>';
                                        echo '<button class="edit-tire-btn" ' .
                                            'data-tire_id="' . htmlspecialchars($row['tire_id'] ?? '') . '" ' .
                                            'data-equipment_id="' . htmlspecialchars($row['equipment_id'] ?? '') . '" ' .
                                            'data-steer_tire_make="' . htmlspecialchars($row['steer_tire_make'] ?? '') . '" ' .
                                            'data-steer_tire_model="' . htmlspecialchars($row['steer_tire_model'] ?? '') . '" ' .
                                            'data-steer_tire_size="' . htmlspecialchars($row['steer_tire_size'] ?? '') . '" ' .
                                            'data-drive_tire_make="' . htmlspecialchars($row['drive_tire_make'] ?? '') . '" ' .
                                            'data-drive_tire_model="' . htmlspecialchars($row['drive_tire_model'] ?? '') . '" ' .
                                            'data-drive_tire_size="' . htmlspecialchars($row['drive_tire_size'] ?? '') . '">Edit</button>';
                                        echo '</td>';
                                        echo '</tr>';
                                    }
                                } else {
                                    echo '<tr><td colspan="12">No equipment or tire info found.</td></tr>';
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>

<?php
portal_end();
