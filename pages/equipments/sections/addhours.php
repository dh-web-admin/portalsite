<?php
/**
 * Adjust Hours — bulk editor for filter/fluid "last changed" dates and hours.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

// Unlike the other equipments pages, this page's admin-hide block is NOT
// redundant with the automatic one in partials/permissions.php: it hides
// .save-btn, a class the automatic block's selector list doesn't include, and
// nothing on this page has "save" as its literal text for the automatic
// block's pattern-matching fallback to catch either. Kept as-is.
//
// Used to be echoed raw before portal_start() ran, landing before the
// doctype. Routed through portal_start()'s css/js opts instead, same as
// all_dimensions.php.
$css = ['addhours.css'];
$js  = ['addhours.js'];
if (!can_edit_page('equipments')) {
    $css[] = 'addhours_hide.css';
    $js[]  = 'addhours_hide.js';
}

$equipments = [];
try {
    $r = db()->query("SELECT equipment_id, COALESCE(dhss_equipment_number, '') AS number, COALESCE(current_hours,0) AS current_hours, COALESCE(type,'') AS type FROM equipments ORDER BY equipment_id ASC");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $equipments[] = $row;
        }
        $r->free();
    }
} catch (Throwable $e) {
}

// Filters grouped by equipment
$filtersByEquip = [];
try {
    $sql = "SELECT filter_id, equipment_id, filter_name, filter_date, hours FROM filter_info ORDER BY equipment_id ASC, filter_name ASC";
    $res = db()->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $eid = (int)($row['equipment_id'] ?? 0);
            if (!isset($filtersByEquip[$eid])) {
                $filtersByEquip[$eid] = [];
            }
            $filtersByEquip[$eid][] = [
                'filter_id'   => (int)($row['filter_id'] ?? 0),
                'equipment_id'=> $eid,
                'filter_name' => $row['filter_name'] ?? '',
                'filter_date' => $row['filter_date'] ?? null,
                'hours'       => $row['hours'],
            ];
        }
        $res->free();
    }
} catch (Throwable $e) {
}

// Fluids (oil parts) grouped by equipment
$fluidsByEquip = [];
try {
    $sql2 = "SELECT id, equipment_id, part, fluid_type, reset_at, current_hours FROM equipment_oil_parts ORDER BY equipment_id ASC, part ASC";
    $res2 = db()->query($sql2);
    if ($res2) {
        while ($row = $res2->fetch_assoc()) {
            $eid = (int)($row['equipment_id'] ?? 0);
            if (!isset($fluidsByEquip[$eid])) {
                $fluidsByEquip[$eid] = [];
            }
            $fluidsByEquip[$eid][] = [
                'id'            => (int)($row['id'] ?? 0),
                'equipment_id'  => $eid,
                'part'          => $row['part'] ?? '',
                'fluid_type'    => $row['fluid_type'] ?? '',
                'reset_at'      => $row['reset_at'] ?? null,
                'current_hours' => $row['current_hours'],
            ];
        }
        $res2->free();
    }
} catch (Throwable $e) {
}

portal_start(__DIR__, [
    'title' => 'Adjust Hours',
    'css'   => $css,
    'js'    => $js,
    'page_data' => [
        'equipments'     => $equipments,
        'filtersByEquip' => $filtersByEquip,
        'fluidsByEquip'  => $fluidsByEquip,
    ],
]);
?>
						<div class="hours-page-wrapper">
							<div style="margin-top:18px;margin-bottom:6px;">
								<a href="../index.php" class="btn" style="padding:8px 14px;border-radius:8px;background:#2563eb;color:#fff;border:none;text-decoration:none;">Back ← </a>
							</div>
							<div class="hours-page-header">
								<div>
									<h1>Adjust Hours</h1>
									<div class="subtitle">Edit last changed dates and equipment hours at last change.</div>
								</div>
								<button id="saveChangesBtn" type="button" class="save-btn">Save Changes</button>
							</div>

							<div class="hours-panel">
								<div class="hours-meta" id="selectedEquipmentMeta">Select an equipment below to begin.</div>
								<div class="tables-row">
									<div class="table-card">
										<h2>Air Filters</h2>
										<table id="filtersTable">
											<thead>
												<tr>
													<th>Filter Name</th>
													<th>Last Changed Date</th>
													<th>Eqp hrs @ last change</th>
												</tr>
											</thead>
											<tbody id="filtersTbody">
												<tr><td colspan="3" style="color:#64748b;">Select an equipment to view filters.</td></tr>
											</tbody>
										</table>
									</div>
									<div class="table-card">
										<h2>Fluids</h2>
										<table id="fluidsTable">
											<thead>
												<tr>
													<th>Part</th>
													<th>Fluid Type</th>
													<th>Last Changed Date</th>
													<th>Eqp hrs @ last change</th>
												</tr>
											</thead>
											<tbody id="fluidsTbody">
												<tr><td colspan="4" style="color:#64748b;">Select an equipment to view fluids.</td></tr>
											</tbody>
										</table>
									</div>
								</div>
								<div class="equipment-ribbon" id="equipmentRibbon"></div>
							</div>
						</div>

<?php
portal_end();
