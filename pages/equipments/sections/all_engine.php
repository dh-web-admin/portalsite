<?php
/**
 * All Engine — engine/drivetrain cheat-sheet across all equipment.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

portal_start(__DIR__, [
    'title' => 'All Engine',
    'css'   => ['all_engine.css'],
    'js'    => ['all_engine.js'],
]);
?>
                    <h1 class="admin-page-title" style="text-align:center;margin-top:32px;margin-bottom:24px;">All Engine Cheat-Sheet</h1>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                        <div>
                            <a href="../index.php" class="equipment-btn equipment-btn--secondary" style="padding: 10px 28px; border-radius: 8px; font-weight: 600; font-size: 15px; background: #f3f4f6; color: #6b7280; border: none; text-decoration: none; display: inline-block; margin: 0; transition: background 0.2s;">Back ← </a>
                        </div>
                        <div>
                            <!-- Update SVGs to use currentColor for stroke so they inherit text color -->
<button id="downloadCsvBtn" class="download-print-btn" style="margin-right: 18px;">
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
                          <!-- This empty div will sync scroll with the table below -->
                          <div style="height:1px;width:1200px;"></div>
                        </div>
                        <table class="project-table equipment-table engine-table">
                            <thead>
                                <tr>
                                    <th>DHSS #</th>
                                    <th>Type</th>
                                    <th>VIN</th>
                                    <th>Year</th>
                                    <th>Make</th>
                                    <th>Model</th>
                                    <th>Engine</th>
                                    <th>Engine Serial #</th>
                                    <th>Transmission</th>
                                    <th>Trans Serial #</th>
                                    <th>Transfer Case Serial</th>
                                    <th>Front Diff Serial</th>
                                    <th>Middle Diff Serial</th>
                                    <th>Rear Diff Serial</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT equipment_id, dhcst_equipment_number, dhss_equipment_number, type, vin, vehicle_year, make, model, engine, engine_serial_number, transmission, trans_serial_number, transfer_case_serial, front_differential_serial, middle_differential_serial, rear_differential_serial FROM equipments ORDER BY equipment_id ASC";
                                $result = db()->query($sql);
                                if ($result && $result->num_rows > 0) {
                                    while ($row = $result->fetch_assoc()) {
                                        echo '<tr>';
                                        echo '<td>' . htmlspecialchars($row['dhss_equipment_number'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['type'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['vin'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['vehicle_year'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['make'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['model'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['engine'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['engine_serial_number'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['transmission'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['trans_serial_number'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['transfer_case_serial'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['front_differential_serial'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['middle_differential_serial'] ?? '') . '</td>';
                                        echo '<td>' . htmlspecialchars($row['rear_differential_serial'] ?? '') . '</td>';
                                        // Actions column with edit button
                                        echo '<td>';
                                        echo '<button class="edit-engine-btn" '
                                            . 'data-equipment_id="' . htmlspecialchars($row['equipment_id'] ?? '') . '" '
                                            . 'data-dhcst="' . htmlspecialchars($row['dhcst_equipment_number'] ?? '') . '" '
                                            . 'data-dhss="' . htmlspecialchars($row['dhss_equipment_number'] ?? '') . '" '
                                            . 'data-engine="' . htmlspecialchars($row['engine'] ?? '') . '" '
                                            . 'data-engine_serial_number="' . htmlspecialchars($row['engine_serial_number'] ?? '') . '" '
                                            . 'data-transmission="' . htmlspecialchars($row['transmission'] ?? '') . '" '
                                            . 'data-trans_serial_number="' . htmlspecialchars($row['trans_serial_number'] ?? '') . '" '
                                            . 'data-transfer_case_serial="' . htmlspecialchars($row['transfer_case_serial'] ?? '') . '" '
                                            . 'data-front_diff="' . htmlspecialchars($row['front_differential_serial'] ?? '') . '" '
                                            . 'data-middle_diff="' . htmlspecialchars($row['middle_differential_serial'] ?? '') . '" '
                                            . 'data-rear_diff="' . htmlspecialchars($row['rear_differential_serial'] ?? '') . '">Edit</button>';
                                        echo '</td>';
                                        echo '</tr>';
                                    }
                                } else {
                                    echo '<tr><td colspan="15">No equipment found.</td></tr>';
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
    <!-- Edit Engine Modal -->
    <div id="editEngineModal" style="display:none; position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.4); z-index:10000; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:12px; box-shadow:0 8px 32px rgba(0,0,0,0.2); padding:24px 20px; min-width:360px; max-width:96vw;">
            <h3 style="margin-bottom:12px; font-size:1.2rem; font-weight:700; color:#374151;">Edit Engine Info</h3>
            <form id="editEngineForm">
                <input type="hidden" name="equipment_id" id="edit_engine_equipment_id">
                <div style="display:grid;grid-template-columns:1fr;gap:10px;">
                    <div>
                        <label style="font-weight:600;color:#374151;display:block;margin-bottom:4px;">Engine</label>
                        <input type="text" id="edit_engine_engine" name="engine" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
                    </div>
                    <div>
                        <label style="font-weight:600;color:#374151;display:block;margin-bottom:4px;">Engine Serial #</label>
                        <input type="text" id="edit_engine_serial" name="engine_serial_number" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
                    </div>
                    <div>
                        <label style="font-weight:600;color:#374151;display:block;margin-bottom:4px;">Transmission</label>
                        <input type="text" id="edit_transmission" name="transmission" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
                    </div>
                    <div>
                        <label style="font-weight:600;color:#374151;display:block;margin-bottom:4px;">Trans Serial #</label>
                        <input type="text" id="edit_trans_serial" name="trans_serial_number" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
                    </div>
                    <div>
                        <label style="font-weight:600;color:#374151;display:block;margin-bottom:4px;">Transfer Case Serial</label>
                        <input type="text" id="edit_transfer_case" name="transfer_case_serial" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
                    </div>
                    <div>
                        <label style="font-weight:600;color:#374151;display:block;margin-bottom:4px;">Front Differential Serial</label>
                        <input type="text" id="edit_front_diff" name="front_differential_serial" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
                    </div>
                    <div>
                        <label style="font-weight:600;color:#374151;display:block;margin-bottom:4px;">Middle Differential Serial</label>
                        <input type="text" id="edit_middle_diff" name="middle_differential_serial" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
                    </div>
                    <div>
                        <label style="font-weight:600;color:#374151;display:block;margin-bottom:4px;">Rear Differential Serial</label>
                        <input type="text" id="edit_rear_diff" name="rear_differential_serial" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
                    </div>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;margin-top:12px;">
                    <button type="button" id="cancelEditEngineBtn" style="background:#e5e7eb;color:#374151;border:none;border-radius:6px;padding:8px 16px;font-size:14px;cursor:pointer;">Cancel</button>
                    <button type="submit" style="background:#43b77a;color:#fff;border:none;border-radius:6px;padding:8px 16px;font-size:14px;cursor:pointer;">Save</button>
                </div>
            </form>
        </div>
    </div>
<?php
portal_end();
