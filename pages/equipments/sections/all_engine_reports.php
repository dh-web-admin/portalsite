<?php
/**
 * All Engine Reports — per-equipment issue/repair history.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

portal_start(__DIR__, [
    'title' => 'All Engine Reports',
    'css'   => ['all_engine_reports.css'],
    'js'    => ['all_engine_reports.js'],
]);
?>
                    <h1 class="admin-page-title" style="text-align:center;margin-top:6px;margin-bottom:18px;font-size:26px;font-weight:800;">All Engine Reports</h1>
                    <div style="display:flex; gap:24px; align-items:flex-start;">
                        <div style="flex:0 0 320px; max-width:320px;">
                            <div style="margin-bottom: 16px;">
                                <a href="../index.php" class="equipment-btn equipment-btn--secondary" style="padding: 10px 18px; border-radius: 8px; font-weight: 600; font-size: 14px; background: #f3f4f6; color: #6b7280; border: none; text-decoration: none; display: inline-block; margin: 0; transition: background 0.2s;">Back ← </a>
                            </div>

                            <div class="equipment-card">
                                <div class="equipment-card-title">Equipments</div>
                                <div style="max-height:60vh; overflow:auto;">
                                    <ul id="equipmentList" style="list-style:none; padding:0; margin:0;">
<?php
// Fetch equipments list (oldest first by insertion id)
$eqStmt = db()->prepare('SELECT equipment_id, dhss_equipment_number, dhcst_equipment_number, type FROM equipments ORDER BY equipment_id ASC');
$eqStmt->execute();
$eqRes = $eqStmt->get_result();
$firstId = 0;
while ($eq = $eqRes->fetch_assoc()) {
    if ($firstId === 0) $firstId = (int)$eq['equipment_id'];
    $label = htmlspecialchars(trim($eq['dhss_equipment_number'] ?: $eq['dhcst_equipment_number'] ?: ('#'.$eq['equipment_id'])));
    echo '<li style="margin-bottom:8px;">';
    echo '<button class="select-equipment-btn" data-eid="' . (int)$eq['equipment_id'] . '" style="width:100%; text-align:left; padding:10px; border-radius:6px; border:1px solid #e6e8eb; background:#fff; cursor:pointer;">' . $label . '<div style="font-size:11px; color:#556;">' . htmlspecialchars($eq['type'] ?? '') . '</div></button>';
    echo '</li>';
}
$eqStmt->close();
?>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div style="flex:1 1 auto;">
                            <div style="display:flex; justify-content:flex-end; margin-bottom:12px;">
                                <div style="display:flex; gap:12px;">
                                    <button id="downloadCsvBtn" class="download-print-btn" style="margin-right: 0;">
                                        <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M19 12l-7 7-7-7"/></svg>
                                        </span>
                                        <span style="font-size:14px;">Download CSV</span>
                                    </button>
                                    <button id="printTableBtn" class="download-print-btn" style="margin-right: 0;">
                                        <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="9" width="12" height="7" rx="2"/><path d="M6 17v2a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-2"/><polyline points="6 9 6 4 18 4 18 9"/><line x1="9" y1="13" x2="15" y2="13"/></svg>
                                        </span>
                                        <span style="font-size:14px;">Print Table</span>
                                    </button>
                                </div>
                            </div>
                            <div class="equipment-card">
                                <div class="equipment-card-title">Equipment History</div>
                                <div id="historyPanel">
                                    <!-- History table will be injected here -->
<?php
// Determine selected equipment id from GET or default
$selected = isset($_GET['selected']) ? (int)$_GET['selected'] : $firstId;
if ($selected > 0) {
    $historyStmt = db()->prepare('SELECT id, date_reported, reported_issues, reported_by, equipment_location, operating_condition, mechanic_diagnosis, date_repaired, repair_mechanic, parts_fixed, pictures, is_edited_copy, original_issue_id FROM equipment_history WHERE equipment_id = ? ORDER BY date_reported DESC, id DESC');
    $historyStmt->bind_param('i', $selected);
    $historyStmt->execute();
    $historyRes = $historyStmt->get_result();

    // Build arrays to track edited chains like equipment.php
    $allRows = [];
    $rowsById = [];
    $hasNewerVersion = [];
    if ($historyRes && $historyRes->num_rows > 0) {
        while ($row = $historyRes->fetch_assoc()) {
            $allRows[] = $row;
            $rowsById[$row['id']] = $row;
            if (!empty($row['is_edited_copy']) && !empty($row['original_issue_id'])) {
                $hasNewerVersion[$row['original_issue_id']] = true;
            }
        }
    }

    echo '<div class="history-table-area">';
    echo '<div class="history-table-scroll-x"><div style="height:1px;width:1200px;"></div></div>';
    echo '<div class="history-table-wrap" style="overflow:auto;">';
    echo '<table class="equipment-history-table" id="historyTable">';
    echo '<thead><tr><th>Issue #</th><th>Reported Issues</th><th>Reported By</th><th>Date Reported</th><th>Location</th><th>Operating Condition</th><th>Mechanic Diagnosis</th><th>Date Repaired</th><th>Repair Mechanic</th><th>Parts Fixed</th></tr></thead>';
    echo '<tbody>';
    if (count($allRows) > 0) {
        foreach ($allRows as $row) {
            $rowData = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
            $hasNewer = isset($hasNewerVersion[$row['id']]);

            $rowClass = 'equipment-history-row';
            if (!empty($row['is_edited_copy'])) {
                $rowClass .= ' equipment-history-copy-row';
            }
            if ($hasNewer) {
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

            echo '<td class="equipment-history-edit-cell">';
            if (!empty($row['is_edited_copy'])) {
                echo '<span class="equipment-edited-copy-badge" title="Edited">edited</span> ';
            }
            echo htmlspecialchars($row['id']);
            echo '</td>';

            echo '<td>' . nl2br(htmlspecialchars($row['reported_issues'] ?? '')) . '</td>';
            echo '<td>' . htmlspecialchars($row['reported_by'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($row['date_reported'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($row['equipment_location'] ?? '') . '</td>';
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
            echo '<td>' . nl2br(htmlspecialchars($row['mechanic_diagnosis'] ?? '')) . '</td>';
            echo '<td>' . htmlspecialchars($row['date_repaired'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($row['repair_mechanic'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($row['parts_fixed'] ?? '') . '</td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="10" style="text-align: center; padding: 24px; color: #94a3b8;">No history records yet. Select an equipment to view its history.</td></tr>';
    }

    echo '</tbody></table>';
    echo '</div></div>'; // close history-table-wrap and history-table-area
    $historyStmt->close();
} else {
    echo '<div style="color:#667; padding:18px;">Select an equipment to view its history.</div>';
}
?>
                                </div>
                            </div>
                        </div>
                    </div>
<?php
portal_end();
