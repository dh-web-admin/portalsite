<?php
/**
 * All Filter Change Reports — per-equipment filter change history.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

portal_start(__DIR__, [
    'title' => 'All Filter Change Reports',
    'css'   => ['all_filter_change_reports.css'],
    'js'    => ['all_filter_change_reports.js'],
]);
?>
                    <h1 class="admin-page-title" style="text-align:center;margin-top:6px;margin-bottom:18px;font-size:26px;font-weight:800;">All Filter Change Reports</h1>
                    <div style="display:flex; gap:24px; align-items:flex-start;">
                        <div style="flex:0 0 320px; max-width:320px;">
                            <div style="margin-bottom: 16px;">
                                <a href="../view.php" class="equipment-btn equipment-btn--secondary" style="padding: 10px 18px; border-radius: 8px; font-weight: 600; font-size: 14px; background: #f3f4f6; color: #6b7280; border: none; text-decoration: none; display: inline-block; margin: 0; transition: background 0.2s;">Back ← </a>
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
                                    <button id="downloadCsvBtn" class="download-print-btn all-filter-change-reports-btn">
                                        <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M19 12l-7 7-7-7"/></svg>
                                        </span>
                                        <span style="font-size:14px;">Download CSV</span>
                                    </button>
                                    <button id="printTableBtn" class="download-print-btn all-filter-change-reports-btn">
                                        <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="9" width="12" height="7" rx="2"/><path d="M6 17v2a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-2"/><polyline points="6 9 6 4 18 4 18 9"/><line x1="9" y1="13" x2="15" y2="13"/></svg>
                                        </span>
                                        <span style="font-size:14px;">Print Table</span>
                                    </button>
                                </div>
                            </div>
                            <div class="equipment-card">
                                <div class="equipment-card-title">Filter Change History</div>
                                <div id="historyPanel">
                                    <!-- History table will be injected here -->
<?php
// Determine selected equipment id from GET or default
$selected = isset($_GET['selected']) ? (int)$_GET['selected'] : $firstId;
if ($selected > 0) {
    $historyStmt = db()->prepare('SELECT id, equipment_id, filter_id, filter_name, make, part_number, change_date, equipment_hours, changed_by, created_at FROM filter_reports WHERE equipment_id = ? ORDER BY change_date DESC, id DESC');
    $historyStmt->bind_param('i', $selected);
    $historyStmt->execute();
    $historyRes = $historyStmt->get_result();

    echo '<div class="history-table-area">';
    echo '<div class="history-table-scroll-x"><div style="height:1px;width:1200px;"></div></div>';
    echo '<div class="history-table-wrap" style="overflow:auto;">';
    echo '<table class="equipment-history-table" id="historyTable">';
    echo '<thead><tr><th>Report #</th><th>Filter</th><th>Make</th><th>Part Number</th><th>Change Date</th><th>Equipment Hours</th><th>Changed By</th><th>Recorded At</th></tr></thead>';
    echo '<tbody>';

    if ($historyRes && $historyRes->num_rows > 0) {
        while ($row = $historyRes->fetch_assoc()) {
            $changeDate = $row['change_date'] ? htmlspecialchars($row['change_date']) : '';
            $createdAt = $row['created_at'] ? htmlspecialchars($row['created_at']) : '';
            echo '<tr>';
            echo '<td>' . htmlspecialchars($row['id']) . '</td>';
            echo '<td>' . htmlspecialchars($row['filter_name'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($row['make'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($row['part_number'] ?? '') . '</td>';
            echo '<td>' . $changeDate . '</td>';
            echo '<td>' . htmlspecialchars($row['equipment_hours'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($row['changed_by'] ?? '') . '</td>';
            echo '<td>' . $createdAt . '</td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="8" style="text-align: center; padding: 24px; color: #94a3b8;">No filter change records yet. Select an equipment to view its history.</td></tr>';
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
