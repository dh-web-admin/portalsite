<?php
/**
 * Parts — per-equipment parts catalog with make/supplier details.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

// Selected equipment (optional)
$equipmentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$selectedEquipment = null;

// Fetch list for selector ribbon and dropdown
$equipments = db_rows("SELECT equipment_id, COALESCE(dhss_equipment_number,'') AS number, COALESCE(type,'') AS type, COALESCE(current_hours,0) AS current_hours FROM equipments ORDER BY equipment_id ASC");
foreach ($equipments as $row) {
	if (!$selectedEquipment && $equipmentId > 0 && (int)$row['equipment_id'] === $equipmentId) $selectedEquipment = $row;
}

// If no equipment selected and equipments exist, select first one
if ($equipmentId === 0 && !empty($equipments)) {
	$equipmentId = (int)$equipments[0]['equipment_id'];
	$selectedEquipment = $equipments[0];
}

// Fetch parts for selected equipment (grouped by part name with makes)
$partsList = [];
if ($equipmentId > 0) {
	try {
		$optionalPartSpecFields = [
			'make_lnk',
			'supplier',
			'supplier_name',
			'supplier_number',
			'supplier_email',
			'supplier_address',
			'supplier_part_number',
			'supplier_price',
			'supplier_lnk'
		];
		$partSpecSelects = [
			'ep.part_name',
			'ep.nsn_number',
			'ps.make',
			'ps.model',
			'ps.other_numbers',
			'ep.quantity',
			'ep.notes'
		];
		foreach ($optionalPartSpecFields as $fieldName) {
			if (db_column_exists('part_specifications', $fieldName)) {
				$partSpecSelects[] = 'ps.' . $fieldName;
			} else {
				$partSpecSelects[] = "'' AS " . $fieldName;
			}
		}

		$rows = db_rows("
			SELECT " . implode(", ", $partSpecSelects) . "
			FROM equipment_parts ep
			LEFT JOIN part_specifications ps ON ep.part_name = ps.part_name
			WHERE ep.equipment_id = ?
			ORDER BY ep.part_name, ps.make
		", [$equipmentId], 'i');
		foreach ($rows as $row) {
			$partName = $row['part_name'];
			if (!isset($partsList[$partName])) {
				$partsList[$partName] = [
					'part_name' => $partName,
					'nsn_number' => isset($row['nsn_number']) ? $row['nsn_number'] : '',
					'quantity' => $row['quantity'],
					'notes' => $row['notes'],
					'makes' => []
				];
			}
			if ($row['make']) {
				$partsList[$partName]['makes'][] = [
					'make' => $row['make'],
					'model' => $row['model'],
					'other_numbers' => $row['other_numbers'],
					'make_lnk' => isset($row['make_lnk']) ? $row['make_lnk'] : '',
					'supplier' => $row['supplier'],
					'supplier_name' => $row['supplier_name'],
					'supplier_number' => $row['supplier_number'],
					'supplier_email' => $row['supplier_email'],
					'supplier_address' => $row['supplier_address'],
					'supplier_part_number' => isset($row['supplier_part_number']) ? $row['supplier_part_number'] : '',
					'supplier_price' => $row['supplier_price'],
					'supplier_lnk' => isset($row['supplier_lnk']) ? $row['supplier_lnk'] : ''
				];
			}
		}
	} catch (Throwable $e) { /* ignore */ }
}

function equipment_label($row) {
	if (!$row) return '';
	$label = !empty($row['number']) ? $row['number'] : ('#' . $row['equipment_id']);
	if (!empty($row['type'])) $label .= ' | ' . $row['type'];
	return $label;
}

portal_start(__DIR__, [
    'title' => 'Parts',
    'css'   => ['parts.css'],
    'js'    => ['parts.js'],
    'page_data' => [
        'equipments'  => $equipments,
        'equipmentId' => $equipmentId,
    ],
]);
?>
				<div class="panel-wrapper">
					<div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left" style="text-align:left;">
						<a id="backBtn" href="../index.php" class="equipment-back-btn"><span>Back ← </span></a>
					</div>
				</div>
				
				<?php if ($selectedEquipment): ?>
				<div class="page-heading">
					<h1>Part List for <?php echo htmlspecialchars(equipment_label($selectedEquipment)); ?></h1>
				</div>
				
				<div class="panel-wrapper" style="margin-top:12px;">
					<div style="display:flex;justify-content:flex-end;margin-bottom:12px;">
						<button type="button" id="addPartBtn" class="btn" style="padding:10px 18px;background:#2563eb;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;transition:background 0.2s ease;">+ Add Part</button>
					</div>				
				<?php if (empty($partsList)): ?>
				<div class="no-parts">
					No parts added yet. Click "Add Part" to get started.
				</div>
				<?php else: ?>
				<div class="parts-grid">
					<?php foreach ($partsList as $part): ?>
					<?php
						$cardMakes = [];
						if (!empty($part['makes'])) {
							foreach ($part['makes'] as $mk) {
								$cardMakes[] = [
									'make' => $mk['make'],
									'partNumber' => $mk['model'],
									'otherNumbers' => $mk['other_numbers'],
									'makeLnk' => isset($mk['make_lnk']) ? $mk['make_lnk'] : '',
									'supplier' => isset($mk['supplier']) ? $mk['supplier'] : '',
									'supplierName' => isset($mk['supplier_name']) ? $mk['supplier_name'] : '',
									'supplierNumber' => isset($mk['supplier_number']) ? $mk['supplier_number'] : '',
									'supplierEmail' => isset($mk['supplier_email']) ? $mk['supplier_email'] : '',
									'supplierAddress' => isset($mk['supplier_address']) ? $mk['supplier_address'] : '',
									'supplierPartNumber' => isset($mk['supplier_part_number']) ? $mk['supplier_part_number'] : '',
									'supplierPrice' => isset($mk['supplier_price']) ? $mk['supplier_price'] : '',
									'supplierLnk' => isset($mk['supplier_lnk']) ? $mk['supplier_lnk'] : '',
								];
							}
						}
					?>
					<div class="part-card" data-part-name="<?php echo htmlspecialchars($part['part_name']); ?>" data-part-nsn="<?php echo htmlspecialchars($part['nsn_number']); ?>" data-part-notes="<?php echo htmlspecialchars($part['notes']); ?>" data-part-makes='<?php echo json_encode($cardMakes); ?>'>
						<div class="part-header">
							<div class="part-name"><?php echo htmlspecialchars($part['part_name']); ?></div>
							<?php if (!empty($part['quantity']) && $part['quantity'] > 1): ?>
							<span class="part-quantity">Qty: <?php echo (int)$part['quantity']; ?></span>
							<?php endif; ?>
						</div>
					
						<?php if (!empty($part['makes'])): ?>
						<div class="makes-section">
							<table class="makes-table">
								<thead>
									<tr class="makes-table-header">
										<th class="makes-table-cell make-col" style="text-align:left;">Make</th>
										<th class="makes-table-cell part-col">Part Number</th>
									</tr>
								</thead>
								<tbody>
								<?php foreach ($part['makes'] as $make): ?>
									<tr class="makes-table-row">
										<td class="makes-table-cell make-col"><?php echo htmlspecialchars($make['make']); ?></td>
										<td class="makes-table-cell part-col"><?php echo !empty($make['model']) ? htmlspecialchars($make['model']) : ''; ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<?php endif; ?>
					
						<?php if (!empty($part['notes'])): ?>
						<div class="part-notes">
							💡 <?php echo htmlspecialchars($part['notes']); ?>
						</div>
						<?php endif; ?>
					</div>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>				</div>
			<?php else: ?>
			<div style="text-align:center;padding:80px 20px;color:#64748b;">
				<div style="font-size:48px;margin-bottom:16px;opacity:0.5;">🔧</div>
				<div style="font-size:18px;font-weight:600;margin-bottom:8px;color:#1e293b;">Select an Equipment</div>
				<div style="font-size:14px;">Choose an equipment from the list below to view and manage its parts</div>
			</div>
			<?php endif; ?>

<!-- Add Part Modal -->
<div id="addPartModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.45);z-index:1200;align-items:center;justify-content:center;padding:20px;">
	<div style="background:#fff;border-radius:12px;padding:24px;max-width:600px;width:100%;box-shadow:0 16px 48px rgba(2,6,23,0.3);max-height:90vh;overflow-y:auto;">
		<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
			<h3 style="margin:0;font-size:20px;color:#1e293b;font-weight:700;">Add Part</h3>
			<button type="button" id="closeModalBtn" style="background:transparent;border:none;font-size:24px;color:#64748b;cursor:pointer;line-height:1;">&times;</button>
		</div>
		<form id="addPartForm" style="display:flex;flex-direction:column;gap:16px;">
			<input type="hidden" id="partEditMode" value="0" />
			<input type="hidden" id="originalPartName" value="" />
			<div style="display:flex;gap:12px;flex-wrap:wrap;">
				<div style="flex:1;min-width:220px;">
					<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Part Name *</label>
					<input type="text" id="partNumber" required style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
				</div>
				<div style="flex:1;min-width:220px;">
					<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">NSN Number</label>
					<input type="text" id="partNsn" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
				</div>
			</div>
			
			<div id="makesList" style="display:flex;flex-direction:column;gap:12px;">
				<div class="make-item" style="padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
						<span style="font-size:13px;font-weight:700;color:#0f172a;">Make #1</span>
						<button type="button" class="remove-make-btn" aria-label="Remove make" style="background:transparent;color:#ef4444;border:none;padding:0;font-size:16px;cursor:pointer;line-height:1;">&times;</button>
					</div>
					<div style="display:flex;gap:10px;">
						<div style="flex:1;">
							<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Make *</label>
							<input type="text" class="make-input" required style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
						</div>
						<div style="flex:1;">
							<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Part Number for this Make *</label>
							<input type="text" class="make-part-number" required style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
						</div>
					</div>
					<div style="margin-top:10px;">
						<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Other Numbers</label>
						<input type="text" class="make-other-numbers" placeholder="12345, 45657, 76876876" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
					</div>
					<div style="margin-top:10px;">
						<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Lnk</label>
						<input type="text" class="make-lnk" placeholder="https://..." style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
					</div>
					<div style="margin-top:10px;padding-top:10px;border-top:1px solid #cbd5e1;">
						<div style="display:flex;justify-content:space-between;align-items:center;cursor:pointer;margin-bottom:8px;" class="supplier-details-toggle">
							<div style="font-size:12px;font-weight:600;color:#0f172a;">Supplier Details:</div>
							<span style="font-size:14px;color:#475569;transition:transform 0.2s ease;transform:rotate(-90deg);" class="toggle-icon">▾</span>
						</div>
						<div style="display:none;" class="supplier-details-content">
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Supplier</label>
									<input type="text" class="make-supplier" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Price</label>
									<div style="display:flex;align-items:center;gap:8px;border:1px solid #cbd5e1;border-radius:6px;padding:4px 8px;background:#fff;">
										<span style="color:#374151;font-weight:700;margin-right:4px;flex:0 0 auto;">$</span>
										<input type="text" class="make-supplier-price" placeholder="0.00" style="border:0;padding:6px 0;margin:0;background:transparent;flex:1 1 auto;font-size:14px;" />
									</div>
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Name</label>
									<input type="text" class="make-supplier-name" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Number</label>
									<input type="text" class="make-supplier-number" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Email</label>
									<input type="text" class="make-supplier-email" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Address</label>
									<input type="text" class="make-supplier-address" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Supplier Part Number</label>
									<input type="text" class="make-supplier-part-number" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Lnk</label>
									<input type="text" class="make-supplier-lnk" placeholder="https://..." style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
			
			<div style="text-align:center;">
				<button type="button" id="addAnotherMakeBtn" style="padding:8px 16px;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:8px;color:#374151;font-weight:600;cursor:pointer;font-size:13px;transition:background 0.2s ease;">+ Add Another Make</button>
			</div>
			<div>
				<label for="partNotes" style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Notes</label>
				<textarea id="partNotes" rows="3" placeholder="Add optional notes" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;resize:vertical;"></textarea>
			</div>
			
			<div style="display:flex;justify-content:flex-end;gap:10px;margin-top:8px;align-items:center;">
				<button type="button" id="deletePartBtn" style="display:none;padding:10px 16px;background:#ef4444;border:none;border-radius:8px;color:#fff;font-weight:600;cursor:pointer;">Delete</button>
				<button type="button" id="cancelModalBtn" style="padding:10px 18px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;color:#374151;font-weight:600;cursor:pointer;">Cancel</button>
				<button type="submit" style="padding:10px 18px;background:#2563eb;border:none;border-radius:8px;color:#fff;font-weight:600;cursor:pointer;">Save Part</button>
			</div>
		</form>
	</div>
</div>
<?php
portal_end();
