<?php
/**
 * Oil Status — per-equipment fluid/oil parts and their remaining life.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

// Fetch equipments (id, display number, current_hours)
$equipments = [];
$equipErr = null;
try {
	$r = $conn->query("SELECT equipment_id, COALESCE(dhss_equipment_number, '') AS number, COALESCE(current_hours, 0) AS current_hours, COALESCE(type, '') AS type FROM equipments ORDER BY equipment_id ASC");
	if ($r) {
		while ($row = $r->fetch_assoc()) { $equipments[] = $row; }
		$r->free();
	} else {
		$equipErr = $conn->error;
	}
} catch (Throwable $e) {
	$equipErr = $e->getMessage();
}

// The shared catalog (../catalog_lib.php): fluids are saved once and linked to trucks.
require_once __DIR__ . '/../catalog_lib.php';
$catalogReady = false;
try { $catalogReady = eqc_ensure($conn); } catch (Throwable $e) { error_log('[oil_status] catalog: ' . $e->getMessage()); }
$catalogItemIds = [];

// Fetch parts grouped by equipment_id
$partsByEquip = [];
try {
	$qr = $conn->query("SELECT * FROM equipment_oil_parts ORDER BY id ASC");
	if ($qr) {
		while ($p = $qr->fetch_assoc()) {
			$eid = (int)($p['equipment_id'] ?? 0);
			if (!isset($partsByEquip[$eid])) $partsByEquip[$eid] = [];
			$partsByEquip[$eid][] = $p;
			if (!empty($p['item_id'])) $catalogItemIds[] = (int)$p['item_id'];
		}
		$qr->free();
	}
} catch (Throwable $e) {
	// ignore
}

portal_start(__DIR__, [
    'title' => 'Oil Status',
    'css'   => ['oil_status.css', '../catalog-field.css'],
    'js'    => ['../catalog-field.js', 'oil_status.js'],
    'page_data' => [
        'equipments'      => $equipments,
        'partsByEquip'    => $partsByEquip,
        'catalogItems'    => (object)($catalogReady ? eqc_items_for_page($conn, $catalogItemIds) : []),
        'isAdmin'         => can_edit_page('equipments'),
        'currentUserName' => $_SESSION['name'] ?? '',
    ],
]);
?>
					<div class="panel-wrapper">
						<div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left oil-status-box-2">
							<a id="backBtn" href="../view.php" class="equipment-back-btn">
								<span>Back ← </span>
							</a>
						</div>
					</div>
					<div class="oil-page-heading" aria-hidden="true">
						<h1 id="equipmentHeading"></h1>
						<div class="subtitle" id="equipmentSubtitle">Fluid Reference Sheet</div>
					</div>
							<div class="panel-wrapper">
								<div class="oil-status-panel" id="oilStatusPanel">
									<div id="partsContainer">
										<div class="oil-status-row-3">
											<div>
												<button id="showAddPartBtn" type="button" class="btn admin-only oil-status-btn">+ Add Part</button>
											</div>
										</div>
										<table id="partsTable">
								<thead>
									<tr class="oil-status-box-2">
										<th>Part</th>
										<th>Approx Capacity</th>
										<th>Fluid Type</th>
										<th>Weight</th>
										<th>Mfg</th>
										<th>Supplier</th>
										<th>Unit Cost</th>
										<th>Unit</th>
										<th>Total</th>
										<th>Notes</th>
										<th style="width:90px;text-align:left;"></th>
									</tr>
								</thead>
								<tbody id="partsTbody">
									<tr><td colspan="11" class="oil-status-cell">Select an equipment below to view parts.</td></tr>
								</tbody>
								</table>
					

							</div>
						</div>
								<div id="selectedInfo" class="selected-info outside-info" aria-live="polite"></div>

								<div class="panel-separator" aria-hidden="true"></div>

								<!-- Fluids panel (separate box) -->
								<div class="panel-wrapper">
									<!-- Alerts for low/urgent fluid conditions -->
									<div id="fluidsAlerts" style="margin-bottom:10px;"></div>
									<div class="oil-status-panel" id="fluidsPanel">
										<div class="oil-status-row-3">
											<button id="changeFluidBtn" type="button" class="btn admin-only oil-status-btn">Change Fluid</button>
										</div>
										<table id="fluidsTable" style="width:100%;">
										<thead>
										<tr>
												<th class="oil-status-box-2">Part</th>
												<th>Fluid Type</th>
											<th>Current Hours</th>
												<th>Last Changed</th>
												<th>Last reset hour</th>
												<th>Fluid Life</th>
												<th>Condition</th>
										</tr>
										</thead>
										<tbody id="fluidsTbody">
											<tr><td colspan="7" class="oil-status-cell">Select an equipment below to view fluid status.</td></tr>
										</tbody>
										</table>
									</div>
								</div>

								<!-- Add Part Modal -->
								<div id="addModal" class="admin-only" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1200;">
									<div class="oil-status-dialog">
										<h3 class="oil-status-title">Add Part</h3>
										<div class="oil-status-row-4" id="addFluidCatalog" data-catalog-group data-catalog-kind="fluid">
											<input list="existingPartsList" id="partInput" name="part" placeholder="Part name" class="oil-status-field-4">
											<datalist id="existingPartsList"></datalist>
											<div class="oil-status-row">
												<input id="approxCapacityInput" name="approx_capacity" placeholder="Approx Capacity" class="oil-status-field">
												<input id="fluidTypeInput" name="fluid_type" placeholder="Fluid Type" class="oil-status-field" data-catalog="fluid_type">
												<input id="weightInput" name="weight" placeholder="Weight" class="oil-status-field-2" data-catalog="weight">
											</div>
											<div class="oil-status-row">
												<input id="mfgInput" name="mfg" placeholder="Mfg" class="oil-status-field" data-catalog="brand">
												<input id="supplierInput" name="supplier" placeholder="Supplier" class="oil-status-field">
												<input id="unitCostInput" name="unit_cost" placeholder="Unit Cost" class="oil-status-field-2">
											</div>
											<div class="oil-status-row">
												<input id="unitInput" name="unit" placeholder="Unit" class="oil-status-field-2">
												<input id="totalInput" name="total" placeholder="Total" class="oil-status-field-2">
												<input id="notesInput" name="notes" placeholder="Notes" class="oil-status-field-5">
												<input id="oilLifeInput" name="oil_life" placeholder="Fluid life (hours)" class="oil-status-field-6">
											</div>
											<p data-catalog-note hidden></p>
											<div class="oil-status-row-5">
												<button id="submitAddPart" type="button" class="btn admin-only" style="padding:8px 12px;border-radius:8px;background:#2563eb;color:#fff;border:none;">Save</button>
												<button id="cancelAddPart" type="button" class="btn btn-ghost oil-status-btn-2">Cancel</button>
											</div>
										</div>
									</div>
								</div>

								<!-- Edit Part Modal -->
								<div id="editModal" class="admin-only" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1200;">
									<div class="oil-status-dialog">
										<h3 class="oil-status-title">Edit Part</h3>
										<input type="hidden" id="editPartId">
										<div class="oil-status-row-4" id="editFluidCatalog" data-catalog-group data-catalog-kind="fluid">
											<input id="editPartName" placeholder="Part name" list="existingPartsList" class="oil-status-field-4">
											<div class="oil-status-row">
												<input id="editApproxCapacity" placeholder="Approx Capacity" class="oil-status-field">
												<input id="editFluidType" placeholder="Fluid Type" class="oil-status-field" data-catalog="fluid_type">
												<input id="editWeight" placeholder="Weight" class="oil-status-field-2" data-catalog="weight">
											</div>
											<div class="oil-status-row">
												<input id="editMfg" placeholder="Mfg" class="oil-status-field" data-catalog="brand">
												<input id="editSupplier" placeholder="Supplier" class="oil-status-field">
												<input id="editUnitCost" placeholder="Unit Cost" class="oil-status-field-2">
											</div>
											<div class="oil-status-row">
												<input id="editUnit" placeholder="Unit" class="oil-status-field-2">
												<input id="editTotal" placeholder="Total" class="oil-status-field-2">
													<input id="editNotes" placeholder="Notes" class="oil-status-field-5">
													<input id="editOilLife" placeholder="Fluid life (hours)" class="oil-status-field-6">
											</div>
											<p data-catalog-note hidden></p>
											<div class="oil-status-row-5">
												<button id="submitEditPartBtn" type="button" class="btn admin-only" style="padding:8px 12px;border-radius:8px;background:#2563eb;color:#fff;border:none;">Save</button>
												<button id="deleteEditPartBtn" type="button" class="parts-delete-btn admin-only" style="padding:8px 12px;border-radius:8px;border:none;background:#ef4444;color:#fff;">Delete</button>
												<button id="cancelEditPartBtn" type="button" class="btn btn-ghost oil-status-btn-2">Cancel</button>
											</div>
										</div>
									</div>
								</div>

								<!-- Change Fluid Modal -->
								<div id="changeFluidModal" class="admin-only" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1300;">
									<div class="oil-status-dialog">
										<h3 id="changeFluidTitle" class="oil-status-title">Change Fluid</h3>
										<div style="margin-bottom:10px;font-size:13px;color:#4b5563;">
											Equipment #: <span id="changeFluidEquipmentLabel" style="font-weight:700;color:#0f172a;"></span>
										</div>
										<div style="display:flex;flex-direction:column;gap:10px;">
											<div class="oil-status-row-2">
												<div class="oil-status-box">
													<label for="changePartSelect" class="oil-status-label">Part</label>
													<select id="changePartSelect" class="oil-status-field-7"></select>
												</div>
												<div class="oil-status-box">
													<label for="changeFluidTypeSelect" class="oil-status-label">Fluid Type</label>
													<select id="changeFluidTypeSelect" class="oil-status-field-7"></select>
												</div>
											</div>
											<div class="oil-status-row-2">
												<div class="oil-status-box">
													<label for="changeDateInput" class="oil-status-label">Fluid change date</label>
													<input id="changeDateInput" type="date" class="oil-status-field-3" />
												</div>
												<div class="oil-status-box">
													<label for="changeHoursInput" class="oil-status-label">Equipment hours</label>
													<input id="changeHoursInput" type="number" step="0.1" class="oil-status-field-3" />
												</div>
											</div>
											<div class="oil-status-row-2">
												<div style="flex:1 1 260px;">
													<label for="changeByInput" class="oil-status-label">Changed by</label>
													<input id="changeByInput" type="text" class="oil-status-field-3" />
												</div>
											</div>
											<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:8px;">
												<button id="changeFluidSaveBtn" type="button" class="btn admin-only" style="padding:8px 14px;border-radius:8px;background:#2563eb;color:#fff;border:none;">Save</button>
												<button id="changeFluidCancelBtn" type="button" class="btn btn-ghost" style="padding:8px 14px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;">Cancel</button>
											</div>
										</div>
									</div>
								</div>
					</div>

					<!-- Bottom centered equipment selector ribbon -->
					<div id="equipmentRibbon" style="position:fixed;left:50%;transform:translateX(-50%);bottom:18px;z-index:999;background:rgba(255,255,255,0.96);padding:8px 12px;border-radius:999px;box-shadow:0 6px 20px rgba(2,6,23,0.08);display:flex;gap:8px;align-items:center;max-width:95%;overflow:auto;">
						<!-- chips inserted here -->
					</div>

<?php
portal_end();

