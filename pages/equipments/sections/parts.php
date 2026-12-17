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

// The shared catalog (../catalog_lib.php): each truck's part is a catalog
// item (make, part number, NSN, supplier) shared with the other trucks that
// have it; its alternatives are the item's equivalents.
require_once __DIR__ . '/../catalog_lib.php';
$catalogReady = false;
try { $catalogReady = eqc_ensure($conn) && eqc_has_column($conn, 'equipment_parts', 'item_id'); } catch (Throwable $e) { error_log('[parts] catalog: ' . $e->getMessage()); }

/** A catalog item as one make block of the card and the form. */
function part_make_for_card(array $it, bool $alternative): array
{
	return [
		'make' => $it['brand'] ?? '', 'partNumber' => $it['part_number'] ?? '', 'otherNumbers' => $it['other_numbers'] ?? '',
		'makeLnk' => $it['link'] ?? '', 'supplier' => $it['supplier'] ?? '', 'supplierName' => $it['supplier_contact'] ?? '',
		'supplierNumber' => $it['supplier_phone'] ?? '', 'supplierEmail' => $it['supplier_email'] ?? '',
		'supplierAddress' => $it['supplier_address'] ?? '', 'supplierPartNumber' => '',
		'supplierPrice' => $it['supplier_price'] ?? '', 'supplierLnk' => $it['supplier_link'] ?? '',
		'itemId' => (int)$it['item_id'], 'alternative' => $alternative,
	];
}

// Parts of the selected equipment: one per row, with its catalog item.
$partsList = [];
$partItems = [];
if ($equipmentId > 0) {
	try {
		$rows = db_rows('SELECT id, part_name, nsn_number, quantity, notes, ' . ($catalogReady ? 'item_id' : 'NULL AS item_id') . '
			FROM equipment_parts WHERE equipment_id = ? ORDER BY part_name, id', [$equipmentId], 'i');
		$partItems = $catalogReady ? eqc_parts_for_page($conn, array_column($rows, 'item_id')) : [];
		foreach ($rows as $row) {
			$item = $partItems[(int)$row['item_id']] ?? null;
			$makes = [];
			// Make #1 is this truck's part (kept first even when blank, so alternatives stay alternatives).
			if ($item && ($item['brand'] !== null || $item['part_number'] !== null || $item['equivalents'])) $makes[] = part_make_for_card($item, false);
			if ($item) foreach ($item['equivalents'] as $alt) $makes[] = part_make_for_card($alt, true);
			$partsList[] = [
				'id' => (int)$row['id'],
				'part_name' => $row['part_name'],
				'nsn_number' => $row['nsn_number'] ?? '',
				'quantity' => $row['quantity'],
				'notes' => $row['notes'] ?? '',
				'item' => $item,
				'makes' => $makes,
			];
		}
	} catch (Throwable $e) { error_log('[parts] ' . $e->getMessage()); }
}

function equipment_label($row) {
	if (!$row) return '';
	$label = !empty($row['number']) ? $row['number'] : ('#' . $row['equipment_id']);
	if (!empty($row['type'])) $label .= ' | ' . $row['type'];
	return $label;
}

portal_start(__DIR__, [
    'title' => 'Parts',
    'css'   => ['parts.css', '../catalog-field.css'],
    'js'    => ['../catalog-field.js', 'parts.js'],
    'page_data' => [
        'equipments'  => $equipments,
        'equipmentId' => $equipmentId,
        'partItems'   => (object)$partItems,
    ],
]);
?>
				<div class="panel-wrapper">
					<div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left parts-box">
						<a id="backBtn" href="../view.php" class="equipment-back-btn"><span>Back ← </span></a>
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
						$item = $part['item'];
						$otherTrucks = $item ? max(0, (int)$item['trucks'] - 1) : 0;
					?>
					<div class="part-card" data-part-id="<?php echo (int)$part['id']; ?>" data-item-id="<?php echo $item ? (int)$item['item_id'] : ''; ?>" data-part-name="<?php echo htmlspecialchars($part['part_name']); ?>" data-part-nsn="<?php echo htmlspecialchars((string)$part['nsn_number']); ?>" data-part-notes="<?php echo htmlspecialchars((string)$part['notes']); ?>" data-part-makes="<?php echo htmlspecialchars(json_encode($part['makes'])); ?>">
						<div class="part-header">
							<div class="part-name"><?php echo htmlspecialchars($part['part_name']); ?></div>
							<?php if (!empty($part['quantity']) && $part['quantity'] > 1): ?>
							<span class="part-quantity">Qty: <?php echo (int)$part['quantity']; ?></span>
							<?php endif; ?>
						</div>
						<?php if ($otherTrucks > 0 || ($item && !empty($item['needs_review']))): ?>
						<div class="part-tags">
							<?php if ($otherTrucks > 0): ?><span class="part-tag" title="The same part is on <?php echo $otherTrucks; ?> other truck<?php echo $otherTrucks === 1 ? '' : 's'; ?>: editing its make, part number, NSN or supplier changes it there too.">Also on <?php echo $otherTrucks; ?> other truck<?php echo $otherTrucks === 1 ? '' : 's'; ?></span><?php endif; ?>
							<?php if ($item && !empty($item['needs_review'])): ?><span class="part-tag part-tag--review" title="Before the parts catalog this part had several makes shown on every truck. Open it and check Make #1 is the one on this truck, then save.">Check makes</span><?php endif; ?>
						</div>
						<?php endif; ?>
						<?php if (!empty($part['makes'])): ?>
						<div class="makes-section">
							<table class="makes-table">
								<thead>
									<tr class="makes-table-header">
										<th class="makes-table-cell make-col parts-box">Make</th>
										<th class="makes-table-cell part-col">Part Number</th>
									</tr>
								</thead>
								<tbody>
								<?php foreach ($part['makes'] as $make): ?>
									<tr class="makes-table-row<?php echo $make['alternative'] ? ' is-alternative' : ''; ?>">
										<td class="makes-table-cell make-col"><?php echo htmlspecialchars((string)$make['make']); ?><?php if ($make['alternative']): ?> <span class="alt-tag">alt</span><?php endif; ?></td>
										<td class="makes-table-cell part-col"><?php echo htmlspecialchars((string)$make['partNumber']); ?></td>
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
		<form id="addPartForm" style="display:flex;flex-direction:column;gap:16px;" data-catalog-group data-catalog-kind="part" autocomplete="off">
			<input type="hidden" id="partEditMode" value="0" />
			<input type="hidden" id="originalPartName" value="" />
			<div style="display:flex;gap:12px;flex-wrap:wrap;">
				<div class="parts-box-2">
					<label class="parts-label-2">Part Name *</label>
					<input type="text" id="partNumber" required class="parts-field-2" data-catalog="name" />
				</div>
				<div class="parts-box-2">
					<label class="parts-label-2">NSN Number</label>
					<input type="text" id="partNsn" class="parts-field-2" data-catalog="nsn" />
				</div>
			</div>
			<p id="partReviewNote" class="eqc-note is-warn" hidden><strong>Check the makes:</strong> before the parts catalog, this part had several makes shown on every truck that has it. Make #1 should be the one on this truck; the others are alternatives. Saving marks it checked.</p>
			<p data-catalog-note hidden></p>
			
			<div id="makesList" style="display:flex;flex-direction:column;gap:12px;">
				<div class="make-item" style="padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
						<span style="font-size:13px;font-weight:700;color:#0f172a;">Make #1</span>
					</div>
					<div style="display:flex;gap:10px;">
						<div class="parts-box-3">
							<label class="parts-label">Make *</label>
							<input type="text" class="make-input parts-field" required data-catalog="brand" />
						</div>
						<div class="parts-box-3">
							<label class="parts-label">Part Number for this Make *</label>
							<input type="text" class="make-part-number parts-field" required data-catalog="part_number" />
						</div>
					</div>
					<div class="parts-box-4">
						<label class="parts-label">Other Numbers</label>
						<input type="text" class="make-other-numbers parts-field" placeholder="12345, 45657, 76876876" />
					</div>
					<div class="parts-box-4">
						<label class="parts-label">Lnk</label>
						<input type="text" class="make-lnk parts-field" placeholder="https://..." />
					</div>
					<div style="margin-top:10px;padding-top:10px;border-top:1px solid #cbd5e1;">
						<div style="display:flex;justify-content:space-between;align-items:center;cursor:pointer;margin-bottom:8px;" class="supplier-details-toggle">
							<div style="font-size:12px;font-weight:600;color:#0f172a;">Supplier Details:</div>
							<span style="font-size:14px;color:#475569;transition:transform 0.2s ease;transform:rotate(-90deg);" class="toggle-icon">▾</span>
						</div>
						<div style="display:none;" class="supplier-details-content">
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
								<div>
									<label class="parts-label">Supplier</label>
									<input type="text" class="make-supplier parts-field" />
								</div>
								<div>
									<label class="parts-label">Price</label>
									<div style="display:flex;align-items:center;gap:8px;border:1px solid #cbd5e1;border-radius:6px;padding:4px 8px;background:#fff;">
										<span style="color:#374151;font-weight:700;margin-right:4px;flex:0 0 auto;">$</span>
										<input type="text" class="make-supplier-price" placeholder="0.00" style="border:0;padding:6px 0;margin:0;background:transparent;flex:1 1 auto;font-size:14px;" />
									</div>
								</div>
								<div>
									<label class="parts-label">Name</label>
									<input type="text" class="make-supplier-name parts-field" />
								</div>
								<div>
									<label class="parts-label">Number</label>
									<input type="text" class="make-supplier-number parts-field" />
								</div>
								<div>
									<label class="parts-label">Email</label>
									<input type="text" class="make-supplier-email parts-field" />
								</div>
								<div>
									<label class="parts-label">Address</label>
									<input type="text" class="make-supplier-address parts-field" />
								</div>
								<div>
									<label class="parts-label">Supplier Part Number</label>
									<input type="text" class="make-supplier-part-number parts-field" />
								</div>
								<div>
									<label class="parts-label">Lnk</label>
									<input type="text" class="make-supplier-lnk parts-field" placeholder="https://..." />
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
			
			<div style="text-align:center;">
				<button type="button" id="addAnotherMakeBtn" title="Another make and part number that fits instead. Alternatives are shared by every truck with this part." style="padding:8px 16px;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:8px;color:#374151;font-weight:600;cursor:pointer;font-size:13px;transition:background 0.2s ease;">+ Add Another Make</button>
			</div>
			<div>
				<label for="partNotes" class="parts-label-2">Notes</label>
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
