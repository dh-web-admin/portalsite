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

// Fetch parts grouped by equipment_id
$partsByEquip = [];
try {
	$qr = $conn->query("SELECT * FROM equipment_oil_parts ORDER BY id ASC");
	if ($qr) {
		while ($p = $qr->fetch_assoc()) {
			$eid = (int)($p['equipment_id'] ?? 0);
			if (!isset($partsByEquip[$eid])) $partsByEquip[$eid] = [];
			$partsByEquip[$eid][] = $p;
		}
		$qr->free();
	}
} catch (Throwable $e) {
	// ignore
}

portal_start(__DIR__, [
    'title' => 'Oil Status',
    'css'   => ['oil_status.css'],
    'js'    => ['oil_status.js'],
    'page_data' => [
        'equipments'      => $equipments,
        'partsByEquip'    => $partsByEquip,
        'isAdmin'         => can_edit_page('equipments'),
        'currentUserName' => $_SESSION['name'] ?? '',
    ],
]);
?>
					<div class="panel-wrapper">
						<div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left" style="text-align:left;">
							<a id="backBtn" href="../index.php" class="equipment-back-btn">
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
										<div style="display:flex;justify-content:flex-end;align-items:center;margin-bottom:8px;">
											<div>
												<button id="showAddPartBtn" type="button" class="btn admin-only" style="padding:8px 12px;border-radius:8px;">+ Add Part</button>
											</div>
										</div>
										<table id="partsTable">
								<thead>
									<tr style="text-align:left;">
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
									<tr><td colspan="11" style="color:#64748b">Select an equipment below to view parts.</td></tr>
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
										<div style="display:flex;justify-content:flex-end;align-items:center;margin-bottom:8px;">
											<button id="changeFluidBtn" type="button" class="btn admin-only" style="padding:8px 12px;border-radius:8px;">Change Fluid</button>
										</div>
										<table id="fluidsTable" style="width:100%;">
										<thead>
										<tr>
												<th style="text-align:left;">Part</th>
												<th>Fluid Type</th>
											<th>Current Hours</th>
												<th>Last Changed</th>
												<th>Last reset hour</th>
												<th>Fluid Life</th>
												<th>Condition</th>
										</tr>
										</thead>
										<tbody id="fluidsTbody">
											<tr><td colspan="7" style="color:#64748b">Select an equipment below to view fluid status.</td></tr>
										</tbody>
										</table>
									</div>
								</div>

								<!-- Add Part Modal -->
								<div id="addModal" class="admin-only" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1200;">
									<div style="background:#fff;padding:18px;border-radius:10px;min-width:520px;max-width:95%;box-shadow:0 16px 48px rgba(2,6,23,0.3);">
										<h3 style="margin:0 0 8px 0;">Add Part</h3>
										<div style="display:flex;flex-direction:column;gap:8px;">
											<input list="existingPartsList" id="partInput" name="part" placeholder="Part name" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;">
											<datalist id="existingPartsList"></datalist>
											<div style="display:flex;gap:8px;flex-wrap:wrap;">
												<input id="approxCapacityInput" name="approx_capacity" placeholder="Approx Capacity" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:140px;">
												<input id="fluidTypeInput" name="fluid_type" placeholder="Fluid Type" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:140px;">
												<input id="weightInput" name="weight" placeholder="Weight" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:120px;">
											</div>
											<div style="display:flex;gap:8px;flex-wrap:wrap;">
												<input id="mfgInput" name="mfg" placeholder="Mfg" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:140px;">
												<input id="supplierInput" name="supplier" placeholder="Supplier" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:140px;">
												<input id="unitCostInput" name="unit_cost" placeholder="Unit Cost" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:120px;">
											</div>
											<div style="display:flex;gap:8px;flex-wrap:wrap;">
												<input id="unitInput" name="unit" placeholder="Unit" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:120px;">
												<input id="totalInput" name="total" placeholder="Total" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:120px;">
												<input id="notesInput" name="notes" placeholder="Notes" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:220px;">
												<input id="oilLifeInput" name="oil_life" placeholder="Fluid life (hours)" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:160px;">
											</div>
											<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px;">
												<button id="submitAddPart" type="button" class="btn admin-only" style="padding:8px 12px;border-radius:8px;background:#2563eb;color:#fff;border:none;">Save</button>
												<button id="cancelAddPart" type="button" class="btn btn-ghost" style="padding:8px 12px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;">Cancel</button>
											</div>
										</div>
									</div>
								</div>

								<!-- Edit Part Modal -->
								<div id="editModal" class="admin-only" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1200;">
									<div style="background:#fff;padding:18px;border-radius:10px;min-width:520px;max-width:95%;box-shadow:0 16px 48px rgba(2,6,23,0.3);">
										<h3 style="margin:0 0 8px 0;">Edit Part</h3>
										<input type="hidden" id="editPartId">
										<div style="display:flex;flex-direction:column;gap:8px;">
											<input id="editPartName" placeholder="Part name" list="existingPartsList" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;">
											<div style="display:flex;gap:8px;flex-wrap:wrap;">
												<input id="editApproxCapacity" placeholder="Approx Capacity" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:140px;">
												<input id="editFluidType" placeholder="Fluid Type" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:140px;">
												<input id="editWeight" placeholder="Weight" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:120px;">
											</div>
											<div style="display:flex;gap:8px;flex-wrap:wrap;">
												<input id="editMfg" placeholder="Mfg" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:140px;">
												<input id="editSupplier" placeholder="Supplier" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:140px;">
												<input id="editUnitCost" placeholder="Unit Cost" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:120px;">
											</div>
											<div style="display:flex;gap:8px;flex-wrap:wrap;">
												<input id="editUnit" placeholder="Unit" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:120px;">
												<input id="editTotal" placeholder="Total" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:120px;">
													<input id="editNotes" placeholder="Notes" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:220px;">
													<input id="editOilLife" placeholder="Fluid life (hours)" style="padding:8px;border-radius:6px;border:1px solid #e6eef6;min-width:160px;">
											</div>
											<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px;">
												<button id="submitEditPartBtn" type="button" class="btn admin-only" style="padding:8px 12px;border-radius:8px;background:#2563eb;color:#fff;border:none;">Save</button>
												<button id="deleteEditPartBtn" type="button" class="parts-delete-btn admin-only" style="padding:8px 12px;border-radius:8px;border:none;background:#ef4444;color:#fff;">Delete</button>
												<button id="cancelEditPartBtn" type="button" class="btn btn-ghost" style="padding:8px 12px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;">Cancel</button>
											</div>
										</div>
									</div>
								</div>

								<!-- Change Fluid Modal -->
								<div id="changeFluidModal" class="admin-only" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1300;">
									<div style="background:#fff;padding:18px;border-radius:10px;min-width:520px;max-width:95%;box-shadow:0 16px 48px rgba(2,6,23,0.3);">
										<h3 id="changeFluidTitle" style="margin:0 0 8px 0;">Change Fluid</h3>
										<div style="margin-bottom:10px;font-size:13px;color:#4b5563;">
											Equipment #: <span id="changeFluidEquipmentLabel" style="font-weight:700;color:#0f172a;"></span>
										</div>
										<div style="display:flex;flex-direction:column;gap:10px;">
											<div style="display:flex;gap:10px;flex-wrap:wrap;">
												<div style="flex:1 1 200px;">
													<label for="changePartSelect" style="display:block;font-size:12px;font-weight:700;color:#4b5563;margin-bottom:4px;">Part</label>
													<select id="changePartSelect" style="width:100%;padding:8px 10px;border-radius:6px;border:1px solid #e5e7eb;background:#f9fafb;"></select>
												</div>
												<div style="flex:1 1 200px;">
													<label for="changeFluidTypeSelect" style="display:block;font-size:12px;font-weight:700;color:#4b5563;margin-bottom:4px;">Fluid Type</label>
													<select id="changeFluidTypeSelect" style="width:100%;padding:8px 10px;border-radius:6px;border:1px solid #e5e7eb;background:#f9fafb;"></select>
												</div>
											</div>
											<div style="display:flex;gap:10px;flex-wrap:wrap;">
												<div style="flex:1 1 200px;">
													<label for="changeDateInput" style="display:block;font-size:12px;font-weight:700;color:#4b5563;margin-bottom:4px;">Fluid change date</label>
													<input id="changeDateInput" type="date" style="width:100%;padding:8px 10px;border-radius:6px;border:1px solid #e5e7eb;background:#fff;" />
												</div>
												<div style="flex:1 1 200px;">
													<label for="changeHoursInput" style="display:block;font-size:12px;font-weight:700;color:#4b5563;margin-bottom:4px;">Equipment hours</label>
													<input id="changeHoursInput" type="number" step="0.1" style="width:100%;padding:8px 10px;border-radius:6px;border:1px solid #e5e7eb;background:#fff;" />
												</div>
											</div>
											<div style="display:flex;gap:10px;flex-wrap:wrap;">
												<div style="flex:1 1 260px;">
													<label for="changeByInput" style="display:block;font-size:12px;font-weight:700;color:#4b5563;margin-bottom:4px;">Changed by</label>
													<input id="changeByInput" type="text" style="width:100%;padding:8px 10px;border-radius:6px;border:1px solid #e5e7eb;background:#fff;" />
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

