<?php
/**
 * Equipments — fleet overview table with status indicators.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

$canEditEquipments = can_edit_page('equipments');

// This admin-hide block is NOT redundant with the automatic one in
// partials/permissions.php: it additionally hides #newEquipmentBtn,
// .warranty-add-btn and .equipment-open-edit, none of which are in the
// automatic block's selector list. Kept as-is.
//
// Used to be echoed raw before portal_start() ran, landing before the
// doctype. Routed through portal_start()'s css opt instead, same as
// all_dimensions.php.
$css = ['index.css'];
if (empty($canEditEquipments)) {
	$css[] = 'index_hide.css';
}


// Fetch equipment rows
$equipments = [];
$equipmentsError = null;


$sql = "SELECT equipment_id, dhss_equipment_number, type, operating_condition, location, current_hours, oil_status, air_filters, warranty, tires,
	vin, vehicle_year, make, model, engine, engine_serial_number, transmission, trans_serial_number, transfer_case_serial,
	front_differential_serial, middle_differential_serial, rear_differential_serial, dhcst_equipment_number
	FROM equipments
	ORDER BY equipment_id ASC";

try {
	$res = $conn->query($sql);
	if ($res === false) {
		$equipmentsError = $conn->error;
	} else {
		while ($row = $res->fetch_assoc()) {
			$equipments[] = $row;
		}
		$res->free();

						// Dynamically compute oil status per equipment from equipment_oil_parts
						try {
							// collect ids
							$ids = array_map(function($r){ return (int)($r['equipment_id'] ?? 0); }, $equipments);
							$ids = array_filter($ids);
							if (count($ids) > 0) {
								$in = implode(',', array_map('intval', $ids));
								$partsByEquip = [];
								$qr = $conn->query("SELECT * FROM equipment_oil_parts WHERE equipment_id IN (" . $in . ") ORDER BY id ASC");
								if ($qr) {
									while ($p = $qr->fetch_assoc()) {
										$eid = (int)($p['equipment_id'] ?? 0);
										if (!isset($partsByEquip[$eid])) $partsByEquip[$eid] = [];
										$partsByEquip[$eid][] = $p;
									}
									$qr->free();
								}
								// For each equipment, compute worst oil condition across its parts
								foreach ($equipments as &$eq) {
									$eid = (int)($eq['equipment_id'] ?? 0);
									$parts = $partsByEquip[$eid] ?? [];
									// if no parts, leave existing oil_status as-is
									if (count($parts) === 0) continue;
									$equipCurrent = is_numeric($eq['current_hours'] ?? null) ? floatval($eq['current_hours']) : 0.0;
									$worst = 'green';
									foreach ($parts as $p) {
										$partCurrent = is_numeric($p['current_hours'] ?? null) ? floatval($p['current_hours']) : 0.0;
										$diff = $equipCurrent - $partCurrent;
										if (!is_numeric($diff) || $diff < 0) $diff = 0;
										$oilLife = is_numeric($p['oil_life'] ?? null) ? floatval($p['oil_life']) : 0.0;
										$conditionPct = 100;
										if ($oilLife > 0) {
											$usedPercent = ($diff / $oilLife) * 100;
											$conditionPct = max(0, min(100, (int)round(100 - $usedPercent)));
										}
										if ($conditionPct <= 0) { $worst = 'red'; break; }
										if ($conditionPct < 20 && $worst !== 'red') { $worst = 'yellow'; }
									}
									// override oil_status for display
									$eq['oil_status'] = $worst;
								}
								unset($eq);
							}
						} catch (Throwable $e) {
							// ignore dynamic status errors and leave DB value
						}

						// Dynamically compute air filter status based on filter life/usage
						try {
							$filterIds = array_map(function($r){ return (int)($r['equipment_id'] ?? 0); }, $equipments);
							$filterIds = array_filter($filterIds);
							if (count($filterIds) > 0) {
								$in = implode(',', array_map('intval', $filterIds));
								$filtersByEquip = [];
								$airFilterUpdates = [];
								$qrFilters = $conn->query("SELECT equipment_id, hours, filter_life FROM filter_info WHERE equipment_id IN (" . $in . ") ORDER BY filter_id ASC");
								if ($qrFilters) {
									while ($f = $qrFilters->fetch_assoc()) {
										$eid = (int)($f['equipment_id'] ?? 0);
										if (!isset($filtersByEquip[$eid])) $filtersByEquip[$eid] = [];
										$filtersByEquip[$eid][] = $f;
									}
									$qrFilters->free();
								}
								foreach ($equipments as &$eq) {
									$eid = (int)($eq['equipment_id'] ?? 0);
									$filters = $filtersByEquip[$eid] ?? [];
									// If there are no filter rows, clear stored air_filters and schedule NULL persistence
									if (count($filters) === 0) {
										if (($eq['air_filters'] ?? null) !== null) {
											$airFilterUpdates[] = [
												'status' => null,
												'id' => $eid
											];
										}
										$eq['air_filters'] = null;
										$eq['air_filters_status'] = null;
										continue;
									}
									$equipHours = is_numeric($eq['current_hours'] ?? null) ? (float)$eq['current_hours'] : 0.0;
									$worstCondition = null;
									foreach ($filters as $filterRow) {
										$life = is_numeric($filterRow['filter_life'] ?? null) ? (float)$filterRow['filter_life'] : 0.0;
										if ($life <= 0) continue;
										$lastReset = is_numeric($filterRow['hours'] ?? null) ? (float)$filterRow['hours'] : 0.0;
										$hoursSince = $equipHours - $lastReset;
										if (!is_numeric($hoursSince) || $hoursSince < 0) $hoursSince = 0.0;
										$usedPercent = ($hoursSince / $life) * 100.0;
										$conditionPct = max(0, min(100, (int)round(100 - $usedPercent)));
										if ($worstCondition === null || $conditionPct < $worstCondition) {
											$worstCondition = $conditionPct;
										}
									}
									if ($worstCondition !== null) {
										$eq['air_filters_condition_pct'] = $worstCondition;
										if ($worstCondition <= 0) {
											$computedStatus = 'red';
										} elseif ($worstCondition < 20) {
											$computedStatus = 'yellow';
										} else {
											$computedStatus = 'green';
										}
										$eq['air_filters_status'] = $computedStatus;
										if (($eq['air_filters'] ?? null) !== $computedStatus) {
											$airFilterUpdates[] = [
												'status' => $computedStatus,
												'id' => $eid
											];
										}
										$eq['air_filters'] = $computedStatus;
									}
								}
								unset($eq);
								if (!empty($airFilterUpdates)) {
									try {
										$stmtUpdateAir = $conn->prepare('UPDATE equipments SET air_filters = ? WHERE equipment_id = ?');
										$stmtUpdateAirNull = $conn->prepare('UPDATE equipments SET air_filters = NULL WHERE equipment_id = ?');
										if ($stmtUpdateAir || $stmtUpdateAirNull) {
											foreach ($airFilterUpdates as $upd) {
												$statusVal = $upd['status'];
												$idVal = $upd['id'];
												if ($statusVal === null) {
													if ($stmtUpdateAirNull) {
														$stmtUpdateAirNull->bind_param('i', $idVal);
														$stmtUpdateAirNull->execute();
													}
												} else {
													if ($stmtUpdateAir) {
														$stmtUpdateAir->bind_param('si', $statusVal, $idVal);
														$stmtUpdateAir->execute();
													}
												}
											}
											if ($stmtUpdateAir) $stmtUpdateAir->close();
											if ($stmtUpdateAirNull) $stmtUpdateAirNull->close();
										}
									} catch (Throwable $inner) {
										// swallow persistence issues; UI still shows computed values
									}
								}
							}
						} catch (Throwable $e) {
							// ignore filter aggregation issues silently
						}
		// Custom sort: red engine (operating_condition) or oil_status first, then yellow, then green, then others
		usort($equipments, function($a, $b) {
			$getStatus = function($row) {
				$eng = strtolower(trim($row['operating_condition'] ?? ''));
				$oil = strtolower(trim($row['oil_status'] ?? ''));
				// Priority: red > yellow > green > other
				if ($eng === 'red' || $oil === 'red') return 0;
				if ($eng === 'yellow' || $oil === 'yellow') return 1;
				if ($eng === 'green' || $oil === 'green') return 2;
				return 3;
			};
			$aStatus = $getStatus($a);
			$bStatus = $getStatus($b);
			if ($aStatus !== $bStatus) return $aStatus - $bStatus;
			// fallback: keep original order (by equipment_id asc)
			return ($a['equipment_id'] ?? 0) - ($b['equipment_id'] ?? 0);
		});
	}
} catch (Throwable $e) {
	$equipmentsError = $e->getMessage();
}

function eq_normalize_status($value) {
	$val = strtolower(trim((string)$value));
	if ($val === '') return 'neutral';
	// Handle specific color values first (green, yellow, red)
	if ($val === 'green') return 'good';
	if ($val === 'yellow') return 'warn';
	if ($val === 'red') return 'bad';
	// Handle other common status values
	if (strpos($val, 'good') !== false || strpos($val, 'ok') !== false || strpos($val, 'pass') !== false || $val === 'yes') return 'good';
	if (strpos($val, 'warn') !== false || strpos($val, 'soon') !== false || strpos($val, 'due') !== false || strpos($val, 'needs') !== false) return 'warn';
	if (strpos($val, 'bad') !== false || strpos($val, 'fail') !== false || strpos($val, 'no') !== false || strpos($val, 'down') !== false || strpos($val, 'out') !== false) return 'bad';
	return 'neutral';
}

function eq_format_warranty($dateValue) {
	if ($dateValue === null || $dateValue === '') {
		return ['label' => '—', 'state' => 'neutral'];
	}
	$ts = strtotime((string)$dateValue);
	if ($ts === false) {
		return ['label' => (string)$dateValue, 'state' => 'neutral'];
	}
	$today = strtotime(date('Y-m-d'));
	if ($ts >= $today) {
		return ['label' => date('Y-m-d', $ts), 'state' => 'good'];
	}
	return ['label' => date('Y-m-d', $ts), 'state' => 'bad'];
}

// Helper: echo inline SVG scaled to a given height (falls back to <img>)
function echo_svg_inline($filename, $height = 28) {
	$safe = basename($filename);
	$path = __DIR__ . '/assets/images/' . $safe;
	if (file_exists($path)) {
		$svg = file_get_contents($path);
		// Inject style attribute on the first <svg ...> tag to force height
		$svg = preg_replace('/<svg\b([^>]*)>/i', '<svg $1 style="height:' . intval($height) . 'px;width:auto;vertical-align:middle;">', $svg, 1);
		echo $svg;
	} else {
		echo '<img src="assets/images/' . htmlspecialchars($safe) . '" alt="' . htmlspecialchars(pathinfo($safe, PATHINFO_FILENAME)) . '" style="height:' . intval($height) . 'px;vertical-align:middle;" />';
	}
}
portal_start(__DIR__, [
    'title' => 'Equipments',
    'css'   => $css,
    'js'    => ['index.js'],
]);
?>
					<section class="equipment-page" aria-label="Equipment management">
						<div class="equipment-topbar" role="region" aria-label="Equipment actions">
							<button id="newEquipmentBtn" class="equipment-btn equipment-btn--green" type="button"><span class="btn-icon">+</span><span class="btn-label">Add Equipment</span></button>
							<div class="equipment-ribbon" aria-label="Cheat sheets">
								<a href="sections/all_engine.php" class="equipment-ribbon__item">All Eng Cheat Sheet</a>
								<a href="sections/all_filters.php" class="equipment-ribbon__item">Filter Cheat Sheet</a>
								<a href="sections/all_tires.php" class="equipment-ribbon__item">Tire Cheat Sheet</a>
								<a href="sections/all_dimensions.php" class="equipment-ribbon__item">Dimension Cheat Sheet</a>
							</div>
							<div class="equipment-ribbon" aria-label="Reports">
								<a href="sections/all_engine_reports.php" class="equipment-ribbon__item equipment-ribbon__item--danger">Engine Reports</a>
								<a href="sections/all_oil_change_reports.php" class="equipment-ribbon__item">Oil Change Reports</a>
								<a href="sections/all_filter_change_reports.php" class="equipment-ribbon__item">Filter Change Reports</a>
							</div>
						</div>

						<?php if ($equipmentsError): ?>
							<div class="equipment-alert equipment-alert--error" role="alert">
								<strong>Database error:</strong>
								<span><?php echo htmlspecialchars($equipmentsError); ?></span>
								<div class="equipment-alert__hint">Check that the <code>equipments</code> table exists in the database.</div>
							</div>
						<?php endif; ?>

						<div class="table-area">
							<div class="table-wrap">
								<div class="table-container" role="region" aria-label="Equipment table">
									<table class="project-table equipment-table" role="table" aria-label="Equipment list">
										<thead>
											<tr>
												<th scope="col">
													<span class="equip-th">
														<span class="equip-th__label">Equipment #</span>
														<button class="equip-sort-btn" type="button" aria-label="Sort equipment number" data-sort="equipment_number">▾</button>
													</span>
												</th>
												<th scope="col">
													<span class="equip-th">
														<span class="equip-th__label">Type</span>
														<button class="equip-sort-btn" type="button" aria-label="Filter type" data-sort="type">▾</button>
													</span>
												</th>
												<th scope="col">Location</th>
												<th scope="col">
													<span class="equip-th">
														<span class="equip-th__label">Current Hours</span>
														<button class="equip-sort-btn" type="button" aria-label="Sort current hours" data-sort="current_hours">▾</button>
													</span>
												</th>
												<th scope="col">
													<span class="equip-th">
														<span class="equip-th__label">Engine Status</span>
															<button class="equip-sort-btn" type="button" aria-label="Sort engine status" data-sort="operating_condition">▾</button>
													</span>
												</th>
												<th scope="col">
													<span class="equip-th">
														<span class="equip-th__label">Oil Status</span>
														<button class="equip-sort-btn" type="button" aria-label="Sort oil status" data-sort="oil_status">▾</button>
													</span>
												</th>
												<th scope="col">
													<span class="equip-th">
														<span class="equip-th__label">Filter Status</span>
														<button class="equip-sort-btn" type="button" aria-label="Filter status" data-sort="air_filters">▾</button>
													</span>
												</th>
												<th scope="col">Tires</th>
												<th scope="col">Warranty</th>
											</tr>
										</thead>
										<tbody>
											<?php if (count($equipments) === 0): ?>
												<tr>
													<td class="equipment-empty" colspan="9">No equipment yet. Once rows exist in the database, they'll show up here.</td>
												</tr>
											<?php else: ?>
												<?php $eqIndex = 0; ?>
												<?php foreach ($equipments as $eq): ?>
													<?php
														$opState = eq_normalize_status($eq['operating_condition'] ?? '');
														$oilState = eq_normalize_status($eq['oil_status'] ?? '');
														$filterState = eq_normalize_status($eq['air_filters_status'] ?? ($eq['air_filters'] ?? ''));
														$tiresState = eq_normalize_status($eq['tires'] ?? '');
														$warranty = eq_format_warranty($eq['warranty'] ?? null);
														$eqNumSort = strtolower(trim((string)($eq['dhss_equipment_number'] ?? '')));
														$hoursSort = is_numeric($eq['current_hours'] ?? null) ? (float)$eq['current_hours'] : 0.0;
													?>
													<?php
														$val = trim((string)($eq['operating_condition'] ?? ''));
														$rowColor = '';
														$isRedEngine = ($eq['operating_condition'] ?? '') === 'red';
														$isRedOil = ($eq['oil_status'] ?? '') === 'red';
														if ($val === 'green') $rowColor = 'equipment-row--green';
														elseif ($val === 'yellow') $rowColor = 'equipment-row--yellow';
														elseif ($val === 'red') $rowColor = 'equipment-row--red';
														$rowFontRed = ($isRedEngine || $isRedOil) ? ' equipment-row--font-red' : '';
													?>
													<tr
													   class="<?php echo $rowColor . $rowFontRed; ?>"
													   data-equipment-id="<?php echo (int)$eq['equipment_id']; ?>"
													   data-equipment-number="<?php echo htmlspecialchars($eq['dhss_equipment_number'] ?? ''); ?>"
													   data-type="<?php echo htmlspecialchars($eq['type'] ?? ''); ?>"
													   data-operating-condition="<?php echo htmlspecialchars($eq['operating_condition'] ?? ''); ?>"
													   data-location="<?php echo htmlspecialchars($eq['location'] ?? ''); ?>"
													   data-current-hours="<?php echo htmlspecialchars($eq['current_hours'] ?? '0'); ?>"
													   data-oil-status="<?php echo htmlspecialchars($eq['oil_status'] ?? ''); ?>"
													   data-vin="<?php echo htmlspecialchars($eq['vin'] ?? ''); ?>"
													   data-vehicle-year="<?php echo htmlspecialchars($eq['vehicle_year'] ?? ''); ?>"
													   data-make="<?php echo htmlspecialchars($eq['make'] ?? ''); ?>"
													   data-model="<?php echo htmlspecialchars($eq['model'] ?? ''); ?>"
													   data-engine="<?php echo htmlspecialchars($eq['engine'] ?? ''); ?>"
													   data-engine-serial-number="<?php echo htmlspecialchars($eq['engine_serial_number'] ?? ''); ?>"
													   data-transmission="<?php echo htmlspecialchars($eq['transmission'] ?? ''); ?>"
													   data-trans-serial-number="<?php echo htmlspecialchars($eq['trans_serial_number'] ?? ''); ?>"
													   data-transfer-case-serial="<?php echo htmlspecialchars($eq['transfer_case_serial'] ?? ''); ?>"
													   data-front-differential-serial="<?php echo htmlspecialchars($eq['front_differential_serial'] ?? ''); ?>"
													   data-middle-differential-serial="<?php echo htmlspecialchars($eq['middle_differential_serial'] ?? ''); ?>"
													   data-rear-differential-serial="<?php echo htmlspecialchars($eq['rear_differential_serial'] ?? ''); ?>"
													   data-dhcst-equipment-number="<?php echo htmlspecialchars($eq['dhcst_equipment_number'] ?? ''); ?>"
													   data-dhss-equipment-number="<?php echo htmlspecialchars($eq['dhss_equipment_number'] ?? ''); ?>"
													   data-original-index="<?php echo (int)$eqIndex; ?>"
													   data-sort-equipment-number="<?php echo htmlspecialchars($eqNumSort); ?>"
													   data-sort-operating-condition="<?php echo htmlspecialchars($opState); ?>"
													   data-sort-oil-status="<?php echo htmlspecialchars($oilState); ?>"
													   data-sort-air-filters="<?php echo htmlspecialchars($filterState); ?>"
													   data-sort-current-hours="<?php echo htmlspecialchars((string)$hoursSort); ?>"
													   data-warranty-href="<?php echo htmlspecialchars('sections/warranty.php?id=' . (int)$eq['equipment_id'], ENT_QUOTES); ?>"
													>
														<td>
															<div class="equipment-number-cell">
																<?php if (!empty($canEditEquipments)): ?>
																	<button type="button" class="equipment-number equipment-open-edit" title="Edit equipment">
																		<?php echo htmlspecialchars((string)($eq['dhss_equipment_number'] ?? '')); ?>
																	</button>
																<?php else: ?>
																	<span class="equipment-number">
																		<?php echo htmlspecialchars((string)($eq['dhss_equipment_number'] ?? '')); ?>
																	</span>
																<?php endif; ?>
																<span class="equipment-edit-icon admin-only" title="Edit equipment">Edit</span>
															</div>
														</td>
														<td>
															<div class="equipment-inline-cell">
																<span><?php echo htmlspecialchars((string)($eq['type'] ?? '')); ?></span>
																<span class="cell-edit-icon cell-edit-type admin-only" title="Edit type">Edit</span>
															</div>
														</td>
														<td>
															<div class="equipment-inline-cell">
																<span><?php echo htmlspecialchars((string)($eq['location'] ?? '')); ?></span>
																<span class="cell-edit-icon cell-edit-location admin-only" title="Edit location">Edit</span>
															</div>
														</td>
														<td>
															<div class="equipment-hours-cell">
																<span class="equipment-hours"><?php echo htmlspecialchars((string)($eq['current_hours'] ?? '0')); ?></span>
																<span class="hours-edit-icon admin-only" title="Edit hours">Edit</span>
															</div>
														</td>
														<td class="engine-cell">
															<?php $val = trim((string)($eq['operating_condition'] ?? '')); ?>
															<?php
															$svgMap = [
																'green' => 'greenengine.svg',
																'yellow' => 'yellowengine.svg',
																'red' => 'redengine.svg'
															];
															?>
															<?php if ($val === '' || !isset($svgMap[$val])): ?>
																<a href="sections/equipment.php?id=<?php echo (int)$eq['equipment_id']; ?>" title="No engine status">
																	<?php echo_svg_inline('noengine.svg', 28); ?>
																</a>
															<?php else: ?>
																<a href="sections/equipment.php?id=<?php echo (int)$eq['equipment_id']; ?>">
																	<img src="assets/images/<?php echo htmlspecialchars($svgMap[$val]); ?>" alt="<?php echo htmlspecialchars($val); ?> engine" style="height:28px;vertical-align:middle;" />
																</a>
															<?php endif; ?>
														</td>
														<?php $val = trim((string)($eq['oil_status'] ?? ''));
															$oilHref = 'sections/oil_status.php?id=' . (int)$eq['equipment_id']; ?>
														<td class="oil-cell" <?php if ($val !== '' ) { echo 'onclick="window.location=\'' . htmlspecialchars($oilHref, ENT_QUOTES) . '\';" style="cursor:pointer;"'; } ?>>
															<?php
															$oilSvgMap = [
																'green' => 'greenoil.svg',
																'yellow' => 'yellowoil.svg',
																'red' => 'redoil.svg'
															];
															?>
															<?php if ($val === '' || !isset($oilSvgMap[$val])): ?>
																<div class="oil-placeholder">
																	<?php echo_svg_inline('nooil.svg', 28); ?>
																	<button class="add-oil-btn" title="Add oil" onclick="window.location.href='sections/oil_status.php?id=<?php echo (int)$eq['equipment_id']; ?>'">Add</button>
																</div>
															<?php else: ?>
																<a class="oil-status-link" href="sections/oil_status.php?id=<?php echo (int)$eq['equipment_id']; ?>">
																	<img src="assets/images/<?php echo htmlspecialchars($oilSvgMap[$val]); ?>" alt="<?php echo htmlspecialchars($val); ?> oil" style="height:28px;vertical-align:middle;" />
																</a>
															<?php endif; ?>
														</td>
														<?php
														$filterCondition = isset($eq['air_filters_condition_pct']) ? (float)$eq['air_filters_condition_pct'] : null;
														$filterStatus = $eq['air_filters_status'] ?? ($eq['air_filters'] ?? null);
														$filterHref = 'sections/airfilters.php?id=' . (int)$eq['equipment_id'];
														$filterSvgMap = [
															'green' => 'greenfilter.svg',
															'yellow' => 'yellowfilter.svg',
															'red' => 'redfilter.svg'
														];
														?>
														<td class="airfilters-cell" <?php if ($filterStatus !== null && isset($filterSvgMap[$filterStatus])) { echo 'onclick="window.location=\'' . htmlspecialchars($filterHref, ENT_QUOTES) . '\';" style="cursor:pointer;"'; } ?>>
															<?php if ($filterStatus === null || !isset($filterSvgMap[$filterStatus])): ?>
																<div class="filter-placeholder">
																	<?php echo_svg_inline('nofilter.svg', 28); ?>
																	<button class="add-filter-btn" title="Add filter" onclick="window.location.href='sections/airfilters.php?id=<?php echo (int)$eq['equipment_id']; ?>'">Add</button>
																</div>
															<?php else: ?>
																<a class="airfilters-status-link" href="sections/airfilters.php?id=<?php echo (int)$eq['equipment_id']; ?>" title="Air filters condition: <?php echo htmlspecialchars((string)$filterCondition); ?>%">
																	<img src="assets/images/<?php echo htmlspecialchars($filterSvgMap[$filterStatus]); ?>" alt="<?php echo htmlspecialchars($filterStatus); ?> air filter" style="height:28px;vertical-align:middle;" />
																</a>
															<?php endif; ?>
														</td>
														<td class="tires-cell">
															<?php $tiresHref = 'sections/tires.php?id=' . (int)$eq['equipment_id']; ?>
															<a href="<?php echo htmlspecialchars($tiresHref, ENT_QUOTES); ?>" title="View tires" style="display:inline-block;">
																<img src="assets/images/tires.svg" alt="Tires" style="height:28px;vertical-align:middle;" />
															</a>
														</td>
														<td class="warranty-col">
															<div class="warranty-cell">
																<?php
																$warrantyFiles = 0;
																$stmtWarranty = $conn->prepare("SELECT COUNT(*) as cnt FROM uploads WHERE equipment_id = ? AND field = 'warranty'");
																$stmtWarranty->bind_param('i', $eq['equipment_id']);
																$stmtWarranty->execute();
																$resWarranty = $stmtWarranty->get_result();
																if ($rowWarranty = $resWarranty->fetch_assoc()) {
																	$warrantyFiles = (int)$rowWarranty['cnt'];
																}
																$stmtWarranty->close();
																?>
																<span class="warranty-display">
																	<?php if ($warrantyFiles > 0): ?>
																		<a href="sections/warranty.php?id=<?php echo (int)$eq['equipment_id']; ?>" title="View warranty" style="display:inline-block;">
																			<img src="assets/images/warranty.svg" alt="Warranty" style="height:28px;vertical-align:middle;" />
																		</a>
																	<?php else: ?>
																		<img src="assets/images/no_warranty.svg" alt="No warranty" title="No warranty uploaded" style="height:28px;vertical-align:middle;opacity:0.7;" />
																	<?php endif; ?>
																</span>
																<?php if (!empty($canEditEquipments) && $warrantyFiles === 0): ?>
																	<button type="button" class="warranty-add-btn" title="Upload warranty">Add</button>
																<?php endif; ?>
															</div>
														</td>
													</tr>
													<?php $eqIndex++; ?>
												<?php endforeach; ?>
											<?php endif; ?>
										</tbody>
									</table>
									<div id="equipSortMenu" class="equip-sort-menu" aria-hidden="true"></div>
								</div>
							</div>
						</div>
					</section>

	<!-- Add Equipment Modal -->
	<div id="newEquipmentModal" class="equipment-modal" aria-hidden="true">
		<div class="equipment-modal__dialog" role="dialog" aria-modal="true" aria-label="Add equipment">
			<div class="equipment-modal__header">
				<h3 class="equipment-modal__title">Add Equipment</h3>
				<button id="closeNewEquipmentModal" class="equipment-icon-btn" type="button" aria-label="Close">×</button>
			</div>
			<form id="newEquipmentForm" class="equipment-form" enctype="multipart/form-data">
				<div class="equipment-form__grid">
					<div class="equipment-form__field">
						<label for="eq_dhss_equipment_number">Equipment # (DHSS)</label>
						<input id="eq_dhss_equipment_number" name="dhss_equipment_number" type="text" required />
					</div>
					<div class="equipment-form__field">
						<label for="eq_type">Type</label>
						<input id="eq_type" name="type" type="text" required list="equipment-type-list" autocomplete="off" />
						<datalist id="equipment-type-list">
							<?php
							// Collect unique types for datalist
							$uniqueTypes = [];
							foreach ($equipments as $eq) {
								$type = trim($eq['type'] ?? '');
								if ($type !== '' && !in_array($type, $uniqueTypes, true)) {
									$uniqueTypes[] = $type;
								}
							}
							foreach ($uniqueTypes as $type) {
								echo '<option value="' . htmlspecialchars($type) . '"></option>';
							}
						?>
						</datalist>
					</div>
					<div class="equipment-form__field">
						<label for="eq_operating_condition">Operating Condition</label>
						<select id="eq_operating_condition" name="operating_condition">
							<option value="">Select...</option>
							<option value="green">Green</option>
							<option value="yellow">Yellow</option>
							<option value="red">Red</option>
						</select>
					</div>
					<div class="equipment-form__field">
						<label for="eq_location">Location</label>
						<input id="eq_location" name="location" type="text" />
					</div>
					<div class="equipment-form__field">
						<label for="eq_current_hours">Current Hours</label>
						<input id="eq_current_hours" name="current_hours" type="number" step="0.1" min="0" value="" placeholder="" />
					</div>
					<div class="equipment-form__field">
						<label for="eq_oil_status">Oil Status</label>
						<select id="eq_oil_status" name="oil_status">
							<option value="">Select...</option>
							<option value="green">Green</option>
							<option value="yellow">Yellow</option>
							<option value="red">Red</option>
						</select>
					</div>
					<div class="equipment-form__field">
						<label for="eq_air_filters_status">Air Filter Status</label>
						<select id="eq_air_filters_status" name="air_filters">
							<option value="">Select...</option>
							<option value="green">Green</option>
							<option value="yellow">Yellow</option>
							<option value="red">Red</option>
						</select>
					</div>
					<div class="equipment-form__field">
						<label for="eq_warranty">Warranty</label>
						<input id="eq_warranty" name="warranty" type="file" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" />
					</div>
					<!-- DHCST and DHSS Equipment # moved to Additional Details -->
					<hr style="grid-column:1/-1;margin:18px 0 8px 0;border:0;border-top:1.5px solid #e5e7eb;background:none;">
					<div style="display:flex;justify-content:flex-end;align-items:center;grid-column:1/-1;margin-bottom:8px;">
						<button type="button" id="showAdditionalDetailsBtn" style="height:38px;display:flex;align-items:center;gap:4px;padding:0 14px;border-radius:8px;border:1px solid #e5e7eb;background:#f3f4f6;font-weight:600;cursor:pointer;">
							<span>Additional Details</span>
							<span id="additionalDetailsIcon" style="font-size:18px;transition:transform 0.2s;">▼</span>
						</button>
					</div>
					<div id="additionalDetailsFields" style="display:none;grid-column:1/-1;gap:24px;">
						<div class="equipment-form__field">
							<label for="eq_dhcst_equipment_number">DHCST Equipment #</label>
							<input id="eq_dhcst_equipment_number" name="dhcst_equipment_number" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_dhss_equipment_number_display">DHSS Equipment #</label>
							<input id="eq_dhss_equipment_number_display" type="text" readonly disabled style="background:#f3f4f6;" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_vin">VIN Number</label>
							<input id="eq_vin" name="vin" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_vehicle_year">Year</label>
							<input id="eq_vehicle_year" name="vehicle_year" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_make">Make</label>
							<input id="eq_make" name="make" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_model">Model</label>
							<input id="eq_model" name="model" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_engine">Engine</label>
							<input id="eq_engine" name="engine" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_engine_serial_number">Engine Serial Number</label>
							<input id="eq_engine_serial_number" name="engine_serial_number" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_transmission">Transmission</label>
							<input id="eq_transmission" name="transmission" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_trans_serial_number">Transmission Serial Number</label>
							<input id="eq_trans_serial_number" name="trans_serial_number" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_transfer_case_serial">TRANSFER CASE SERIAL</label>
							<input id="eq_transfer_case_serial" name="transfer_case_serial" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_front_differential_serial">FRONT DIFFERENTIAL SERIAL</label>
							<input id="eq_front_differential_serial" name="front_differential_serial" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_middle_differential_serial">MIDDLE DIFFERENTIAL SERIAL</label>
							<input id="eq_middle_differential_serial" name="middle_differential_serial" type="text" />
						</div>
						<div class="equipment-form__field">
							<label for="eq_rear_differential_serial">REAR DIFFERENTIAL SERIAL</label>
							<input id="eq_rear_differential_serial" name="rear_differential_serial" type="text" />
						</div>
					</div>
				</div>
				<div class="equipment-form__actions">
					<button id="cancelNewEquipment" class="equipment-btn equipment-btn--secondary" type="button">Cancel</button>
					<button id="saveNewEquipment" class="equipment-btn" type="submit">Save</button>
				</div>
				<div id="newEquipmentError" class="equipment-form__error" role="alert" style="display:none;"></div>
			</form>
		</div>
	</div>

	<!-- Edit Equipment Modal -->
	<div id="editEquipmentModal" class="equipment-modal" aria-hidden="true">
		<div class="equipment-modal__dialog" role="dialog" aria-modal="true" aria-label="Edit equipment">
			<div class="equipment-modal__header equipment-modal__header--edit">
				<h3 class="equipment-modal__title">Edit Equipment</h3>
				<button id="closeEditEquipmentModal" class="equipment-icon-btn" type="button" aria-label="Close">×</button>
			</div>
			   <form id="editEquipmentForm" class="equipment-form" enctype="multipart/form-data">
				   <input type="hidden" id="edit_equipment_id" name="equipment_id" />
				   <?php
				   // Prepare to show previews of uploaded files for the selected equipment in the edit modal
				   $editUploads = [
				   	   'warranty' => []
				   	];
				   if (isset($_GET['edit_id']) && is_numeric($_GET['edit_id'])) {
					   $eid = (int)$_GET['edit_id'];
					   $stmt = $conn->prepare("SELECT field, file_url, filename, id FROM uploads WHERE equipment_id = ?");
					   $stmt->bind_param('i', $eid);
					   $stmt->execute();
					   $res = $stmt->get_result();
					   while ($row = $res->fetch_assoc()) {
						   $f = $row['field'];
						   if (isset($editUploads[$f])) $editUploads[$f][] = $row;
					   }
					   $stmt->close();
				   }
				   ?>
				   <div class="equipment-form__grid">
				   	   <div class="equipment-form__field">
					<label for="edit_dhss_equipment_number">Equipment # (DHSS)</label>
					<input id="edit_dhss_equipment_number" name="dhss_equipment_number" type="text" required />
				   	   </div>
				   	   <div class="equipment-form__field">
				   	   	   <label for="edit_type">Type</label>
				   	   	   <input id="edit_type" name="type" type="text" required />
				   	   </div>
				   	   <div class="equipment-form__field">
				   	   	   <label for="edit_current_hours">Current Hours</label>
				   	   	   <input id="edit_current_hours" name="current_hours" type="number" step="0.1" min="0" />
				   	   </div>
				   	   <div class="equipment-form__field">
				   	   	   <label for="edit_location">Location</label>
				   	   	   <input id="edit_location" name="location" type="text" />
				   	   </div>
				   	   <!-- Operating Condition and Oil Status removed from Edit modal per request -->
				   	   <div class="equipment-form__field">
				   	   	   <label for="edit_warranty">Warranty</label>
				   	   	   <label class="equipment-file-label add-more-btn" id="warranty_file_label" for="edit_warranty">
				   	   	   	   Add More
				   	   	   	   <input id="edit_warranty" type="file" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" multiple style="display:none;" />
				   	   	   </label>
				   	   	   <div class="equipment-upload-preview" data-field="warranty"></div>
				   	   </div>
					   <!-- DHCST and DHSS Equipment # moved to Additional Details -->
					   <hr style="grid-column:1/-1;margin:18px 0 8px 0;border:0;border-top:1.5px solid #e5e7eb;background:none;">
					   <div style="display:flex;justify-content:flex-end;align-items:center;grid-column:1/-1;margin-bottom:8px;">
						   <button type="button" id="showEditAdditionalDetailsBtn" style="height:38px;display:flex;align-items:center;gap:4px;padding:0 14px;border-radius:8px;border:1px solid #e5e7eb;background:#f3f4f6;font-weight:600;cursor:pointer;">
							   <span>Additional Details</span>
							   <span id="editAdditionalDetailsIcon" style="font-size:18px;transition:transform 0.2s;">▼</span>
						   </button>
					   </div>
					   <div id="editAdditionalDetailsFields" style="display:none;grid-column:1/-1;gap:24px;">
						   <div class="equipment-form__field">
							   <label for="edit_dhcst_equipment_number">DHCST Equipment #</label>
							   <input id="edit_dhcst_equipment_number" name="dhcst_equipment_number" type="text" />
						   </div>
						   <!-- DHSS Equipment # field is shown above; avoid duplicate input here -->
						   <div class="equipment-form__field">
							   <label for="edit_vin">VIN Number</label>
							   <input id="edit_vin" name="vin" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_vehicle_year">Year</label>
							   <input id="edit_vehicle_year" name="vehicle_year" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_make">Make</label>
							   <input id="edit_make" name="make" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_model">Model</label>
							   <input id="edit_model" name="model" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_engine">Engine</label>
							   <input id="edit_engine" name="engine" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_engine_serial_number">Engine Serial Number</label>
							   <input id="edit_engine_serial_number" name="engine_serial_number" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_transmission">Transmission</label>
							   <input id="edit_transmission" name="transmission" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_trans_serial_number">Transmission Serial Number</label>
							   <input id="edit_trans_serial_number" name="trans_serial_number" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_transfer_case_serial">TRANSFER CASE SERIAL</label>
							   <input id="edit_transfer_case_serial" name="transfer_case_serial" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_front_differential_serial">FRONT DIFFERENTIAL SERIAL</label>
							   <input id="edit_front_differential_serial" name="front_differential_serial" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_middle_differential_serial">MIDDLE DIFFERENTIAL SERIAL</label>
							   <input id="edit_middle_differential_serial" name="middle_differential_serial" type="text" />
						   </div>
						   <div class="equipment-form__field">
							   <label for="edit_rear_differential_serial">REAR DIFFERENTIAL SERIAL</label>
							   <input id="edit_rear_differential_serial" name="rear_differential_serial" type="text" />
						   </div>
					   </div>
				   </div>
				   <div class="equipment-form__actions">
					   <button id="cancelEditEquipment" class="equipment-btn equipment-btn--secondary" type="button">Cancel</button>
					   <button id="deleteEditEquipment" class="equipment-btn equipment-btn--danger" type="button" style="margin-right:auto;background:#dc2626;color:#fff;">Delete</button>
					   <button id="saveEditEquipment" class="equipment-btn" type="submit">Update Equipment</button>
				   </div>
				<div id="editEquipmentError" class="equipment-form__error" role="alert" style="display:none;"></div>
			</form>
		</div>
	</div>

	<!-- Edit Hours Modal -->
	<div id="hoursModal" class="equipment-modal" aria-hidden="true">
		<div class="equipment-modal__dialog hours-modal__dialog" role="dialog" aria-modal="true" aria-label="Edit equipment hours">
			<div class="equipment-modal__header hours-modal__header">
				<h3 class="equipment-modal__title">Edit Current Hours</h3>
				<button id="closeHoursModal" class="equipment-icon-btn" type="button" aria-label="Close">×</button>
			</div>
			<form id="hoursForm" class="equipment-form hours-modal__form">
				<input type="hidden" id="hours_equipment_id" name="equipment_id" />
				<div class="hours-modal__grid">
					<label class="equipment-form__field">
						<span style="font-weight:700;color:#374151;margin-bottom:6px;">Current Hours</span>
						<input id="hours_value" name="current_hours" type="number" step="0.1" min="0" required />
					</label>
				</div>
				<div class="equipment-form__actions" style="padding-top:8px;">
					<button id="cancelHoursEdit" class="equipment-btn equipment-btn--secondary" type="button">Cancel</button>
					<button id="saveHoursBtn" class="equipment-btn" type="submit">Save</button>
				</div>
				<div id="hoursError" class="equipment-form__error" role="alert" style="display:none;"></div>
			</form>
		</div>
	</div>

	<!-- Edit Type Modal -->
	<div id="typeModal" class="equipment-modal" aria-hidden="true">
		<div class="equipment-modal__dialog type-modal__dialog" role="dialog" aria-modal="true" aria-label="Edit equipment type">
			<div class="equipment-modal__header type-modal__header">
				<h3 class="equipment-modal__title">Edit Type</h3>
				<button id="closeTypeModal" class="equipment-icon-btn" type="button" aria-label="Close">×</button>
			</div>
			<form id="typeForm" class="equipment-form inline-modal__form">
				<input type="hidden" id="type_equipment_id" name="equipment_id" />
				<div class="inline-modal__grid">
					<label class="equipment-form__field">
						<span style="font-weight:700;color:#374151;margin-bottom:6px;">Type</span>
						<input id="type_value" name="type" type="text" required />
					</label>
				</div>
				<div class="equipment-form__actions" style="padding-top:8px;">
					<button id="cancelTypeEdit" class="equipment-btn equipment-btn--secondary" type="button">Cancel</button>
					<button id="saveTypeBtn" class="equipment-btn" type="submit">Save</button>
				</div>
				<div id="typeError" class="equipment-form__error" role="alert" style="display:none;"></div>
			</form>
		</div>
	</div>

	<!-- Edit Location Modal -->
	<div id="locationModal" class="equipment-modal" aria-hidden="true">
		<div class="equipment-modal__dialog location-modal__dialog" role="dialog" aria-modal="true" aria-label="Edit equipment location">
			<div class="equipment-modal__header location-modal__header">
				<h3 class="equipment-modal__title">Edit Location</h3>
				<button id="closeLocationModal" class="equipment-icon-btn" type="button" aria-label="Close">×</button>
			</div>
			<form id="locationForm" class="equipment-form inline-modal__form">
				<input type="hidden" id="location_equipment_id" name="equipment_id" />
				<div class="inline-modal__grid">
					<label class="equipment-form__field">
						<span style="font-weight:700;color:#374151;margin-bottom:6px;">Location</span>
						<input id="location_value" name="location" type="text" required />
					</label>
				</div>
				<div class="equipment-form__actions" style="padding-top:8px;">
					<button id="cancelLocationEdit" class="equipment-btn equipment-btn--secondary" type="button">Cancel</button>
					<button id="saveLocationBtn" class="equipment-btn" type="submit">Save</button>
				</div>
				<div id="locationError" class="equipment-form__error" role="alert" style="display:none;"></div>
			</form>
		</div>
	</div>

	<!-- Add Warranty Modal -->
	<div id="warrantyModal" class="equipment-modal" aria-hidden="true">
		<div class="equipment-modal__dialog" role="dialog" aria-modal="true" aria-label="Add warranty">
			<div class="equipment-modal__header" style="background:#0ea5e9;">
				<h3 class="equipment-modal__title">Add Warranty</h3>
				<button id="closeWarrantyModal" class="equipment-icon-btn" type="button" aria-label="Close">×</button>
			</div>
			<form id="warrantyForm" class="equipment-form" enctype="multipart/form-data">
				<input type="hidden" id="warranty_equipment_id" name="equipment_id" />
				<div class="equipment-form__grid" style="grid-template-columns:1fr;">
					<div class="equipment-form__field">
						<label for="warranty_files">Upload Files</label>
						<input id="warranty_files" name="files[]" type="file" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" />
					</div>
				</div>
				<div class="equipment-form__actions">
					<button id="cancelWarranty" class="equipment-btn equipment-btn--secondary" type="button">Cancel</button>
					<button id="saveWarranty" class="equipment-btn" type="submit">Upload</button>
				</div>
				<div id="warrantyError" class="equipment-form__error" role="alert" style="display:none;"></div>
			</form>
		</div>
	</div>

<?php
portal_end();