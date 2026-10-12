<?php
// Inventory — reachable via the "View Inventory" button on hydraulic_systems.php.
// Not a hub-level section (not in _sections.php); builds its own chrome like
// its sibling hydraulic_components_list.php.
// This is a live rollup, not its own data set: every row here is derived
// from hydraulic_component_specs (the "All Components" list) by collapsing
// rows that are the SAME physical part — identical part_no, manufacturer
// description, and description — into one line and summing their `qty`,
// since the same fitting is often reused across several components (e.g.
// "6400-10-10" appears on 3c/3d/4e/4f/6a/6b). That sum is the constant
// "total needed" baked into the Needed column's "x | y" (see below).
// Two things are actually stored here, both keyed by that same rollup hash
// (part_key) so they stay matched to the rollup as components change:
//   - hydraulic_inventory_stock  — one row per part: how many are on hand.
//   - hydraulic_inventory_suppliers — MANY rows per part: each supplier's
//     name + unit price, so several can be compared side by side. Total
//     price is never stored — it's always unit_price * (currently still
//     needed), recalculated live as the Inventory count changes.
require_once __DIR__ . '/../../../src/bootstrap.php';

$hasEditPermission = can_edit_page('engineering');

function hc_inv_fmt($v)
{
    return $v === null ? '' : htmlspecialchars((string) $v);
}

function hc_inv_part_key($partNo, $mfrDesc, $desc)
{
    return sha1(
        mb_strtolower(trim((string) $partNo)) . '|' .
        mb_strtolower(trim((string) $mfrDesc)) . '|' .
        mb_strtolower(trim((string) $desc))
    );
}

function hc_inv_money($v)
{
    return $v === null || $v === '' ? null : number_format((float) $v, 2, '.', '');
}

$parts = [];       // part_key => ['part_no'=>, 'display_desc'=>, 'needed'=>, 'on_hand'=>]
$tableMissing = !db_table_exists('hydraulic_component_specs');

if (!$tableMissing) {
    foreach (db_rows('SELECT part_no, description, manufacturer_description, qty FROM hydraulic_component_specs') as $row) {
        $partNo   = trim((string) $row['part_no']);
        $mfrDesc  = trim((string) $row['manufacturer_description']);
        $desc     = trim((string) $row['description']);
        $key      = hc_inv_part_key($partNo, $mfrDesc, $desc);
        $qty      = (int) $row['qty'];

        if (!isset($parts[$key])) {
            $parts[$key] = [
                'part_key'     => $key,
                'part_no'      => $partNo,
                // Description and Manufacturer's Description are their
                // own columns here now, same as the All Components
                // page — no more falling one back into the other.
                'description'  => $desc,
                'display_desc' => $mfrDesc,
                'needed'       => 0,
                'on_hand'      => 0,
            ];
        }
        $parts[$key]['needed'] += $qty;
    }
}

if ($parts && db_table_exists('hydraulic_inventory_stock')) {
    foreach (db_rows('SELECT part_key, on_hand FROM hydraulic_inventory_stock') as $row) {
        if (isset($parts[$row['part_key']])) {
            $parts[$row['part_key']]['on_hand'] = (int) $row['on_hand'];
        }
    }
}

$suppliersByPart = []; // part_key => [ ['id'=>, 'supplier_name'=>, 'unit_price'=>], ... ]
$knownSupplierNames = []; // distinct names across every part, for the "Supplier" field's autosuggest
if ($parts && db_table_exists('hydraulic_inventory_suppliers')) {
    foreach (db_rows('SELECT id, part_key, supplier_name, unit_price FROM hydraulic_inventory_suppliers ORDER BY part_key, id ASC') as $row) {
        $suppliersByPart[$row['part_key']][] = $row;
        $name = trim((string) $row['supplier_name']);
        if ($name !== '') { $knownSupplierNames[$name] = true; }
    }
    $knownSupplierNames = array_keys($knownSupplierNames);
    sort($knownSupplierNames, SORT_NATURAL | SORT_FLAG_CASE);
}

$parts = array_values($parts);
usort($parts, function ($a, $b) {
    $aBlank = ($a['part_no'] === '' || $a['part_no'] === '-');
    $bBlank = ($b['part_no'] === '' || $b['part_no'] === '-');
    if ($aBlank !== $bBlank) { return $aBlank <=> $bBlank; }
    if ($aBlank) {
        $aKey = $a['display_desc'] !== '' ? $a['display_desc'] : $a['description'];
        $bKey = $b['display_desc'] !== '' ? $b['display_desc'] : $b['description'];
        return strnatcasecmp($aKey, $bKey);
    }
    return strnatcasecmp($a['part_no'], $b['part_no']);
});

portal_start(__DIR__, [
    'title' => 'Inventory — Hydraulic Systems',
    'css'   => ['../style.css'],
    'js'    => ['hydraulic_inventory.js'],
]);
?>
          <div class="eng-topbar">
            <a href="hydraulic_systems.php" class="eng-back-btn">&larr; Back</a>
            <nav class="eng-breadcrumb">
              <a href="<?= htmlspecialchars(base_url('/pages/engineering/'), ENT_QUOTES, 'UTF-8') ?>">Engineering</a>
              <span aria-hidden="true">/</span>
              <a href="hydraulic_systems.php">Hydraulic Systems</a>
              <span aria-hidden="true">/</span>
              <span class="current">Inventory</span>
            </nav>
          </div>

          <?php if ($tableMissing): ?>
            <p class="eng-panel-placeholder">
              The <code>hydraulic_component_specs</code> table doesn't exist yet — add components on the
              All Components page first.
            </p>
          <?php endif; ?>

          <datalist id="hcSupplierNames">
            <?php foreach ($knownSupplierNames as $sn): ?>
              <option value="<?php echo hc_inv_fmt($sn); ?>"></option>
            <?php endforeach; ?>
          </datalist>

          <div class="hc-list-wrap hc-inv-wrap">
            <table class="hc-list-table hc-inv-table">
              <colgroup>
                <col style="width: 170px">
                <col style="width: 180px">
                <col style="width: 214px">
                <col style="width: 118px">
                <col style="width: 82px">
                <col style="width: 180px">
                <col style="width: 104px">
                <col style="width: 44px">
                <col style="width: 104px">
                <col style="width: 60px">
              </colgroup>
              <thead>
                <tr>
                  <th rowspan="2">Part Number</th>
                  <th rowspan="2" class="hc-col-desc">Description</th>
                  <th rowspan="2" class="hc-col-mfrdesc">Manufacturer's Description</th>
                  <th rowspan="2" class="hc-inv-cell">Inventory</th>
                  <th rowspan="2" class="hc-inv-needed">Needed</th>
                  <th colspan="5" class="hc-supplier-group-header">Suppliers</th>
                </tr>
                <tr>
                  <th class="hc-inv-subhead hc-supplier-divider">Supplier</th>
                  <th class="hc-inv-subhead">Unit Price</th>
                  <th class="hc-inv-subhead hc-supplier-qty-cell"></th>
                  <th class="hc-inv-subhead hc-supplier-total-cell">Total Price</th>
                  <th class="hc-inv-subhead"></th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($parts)): ?>
                  <tr><td colspan="10" class="hc-list-empty">No components added yet.</td></tr>
                <?php else: foreach ($parts as $p): ?>
                  <?php
                    $total         = (int) $p['needed'];
                    $remaining     = max(0, $total - (int) $p['on_hand']);
                    $short         = $remaining > 0;
                    $suppliers     = $suppliersByPart[$p['part_key']] ?? [];
                    // Cheapest first (nulls last) — it's the one row shown
                    // by default when there's more than one; see the
                    // "N more" chevron collapsing the rest, below.
                    usort($suppliers, function ($a, $b) {
                        $ap = $a['unit_price'];
                        $bp = $b['unit_price'];
                        if ($ap === null && $bp === null) { return 0; }
                        if ($ap === null) { return 1; }
                        if ($bp === null) { return -1; }
                        return ((float) $ap) <=> ((float) $bp);
                    });
                    $supplierCount = count($suppliers);
                    // One row per real supplier — no separate trailing
                    // "add" row anymore. The "+" to add another lives right
                    // on the first (cheapest) row, next to its "×"; a part
                    // with zero suppliers yet gets a single placeholder row
                    // whose "+" reveals fields in place.
                    $rowCount = max(1, $supplierCount);
                    $labelFor = $p['part_no'] !== '' ? $p['part_no'] : ($p['display_desc'] !== '' ? $p['display_desc'] : $p['description']);
                  ?>
                  <?php for ($i = 0; $i < $rowCount; $i++): ?>
                    <?php $supplier = $i < $supplierCount ? $suppliers[$i] : null; ?>
                    <tr class="hc-inv-row" data-part-key="<?php echo hc_inv_fmt($p['part_key']); ?>">
                      <?php if ($i === 0): ?>
                        <td rowspan="<?php echo $rowCount; ?>"><?php echo hc_inv_fmt($p['part_no']); ?></td>
                        <td rowspan="<?php echo $rowCount; ?>" class="hc-col-desc"><span class="hc-clamp-2"><?php echo hc_inv_fmt($p['description']); ?></span></td>
                        <td rowspan="<?php echo $rowCount; ?>" class="hc-col-mfrdesc"><span class="hc-clamp-2"><?php echo hc_inv_fmt($p['display_desc']); ?></span></td>
                        <td rowspan="<?php echo $rowCount; ?>" class="hc-inv-cell">
                          <?php if ($hasEditPermission): ?>
                            <div class="hc-inv-cell-inner">
                              <input type="number" class="hc-inv-input" min="0" step="1"
                                     value="<?php echo (int) $p['on_hand']; ?>"
                                     data-part-key="<?php echo hc_inv_fmt($p['part_key']); ?>"
                                     data-total="<?php echo $total; ?>"
                                     aria-label="Inventory on hand for <?php echo hc_inv_fmt($labelFor); ?>">
                              <span class="hc-inv-actions">
                                <button type="button" class="hc-inv-confirm-btn" title="Save" aria-label="Save">&check;</button>
                                <button type="button" class="hc-inv-cancel-btn" title="Cancel" aria-label="Cancel">&times;</button>
                              </span>
                            </div>
                          <?php else: ?>
                            <?php echo (int) $p['on_hand']; ?>
                          <?php endif; ?>
                        </td>
                        <td rowspan="<?php echo $rowCount; ?>" class="hc-inv-needed <?php echo $short ? 'hc-inv-short' : ''; ?>"><span class="hc-inv-remaining"><?php echo $remaining; ?></span> | <?php echo $total; ?></td>
                      <?php endif; ?>

                      <?php if ($supplier): ?>
                        <?php $unitPrice = hc_inv_money($supplier['unit_price']); ?>
                        <td class="hc-supplier-name-cell">
                          <?php if ($hasEditPermission): ?>
                            <input type="text" class="hc-supplier-name-input" value="<?php echo hc_inv_fmt($supplier['supplier_name']); ?>"
                                   data-supplier-id="<?php echo (int) $supplier['id']; ?>" placeholder="Supplier name" list="hcSupplierNames">
                          <?php else: ?>
                            <?php echo hc_inv_fmt($supplier['supplier_name']); ?>
                          <?php endif; ?>
                        </td>
                        <td class="hc-supplier-price-cell">
                          <?php if ($hasEditPermission): ?>
                            <input type="number" class="hc-supplier-price-input" min="0" step="0.01"
                                   value="<?php echo $unitPrice === null ? '' : $unitPrice; ?>"
                                   data-supplier-id="<?php echo (int) $supplier['id']; ?>"
                                   data-part-key="<?php echo hc_inv_fmt($p['part_key']); ?>"
                                   placeholder="0.00">
                          <?php else: ?>
                            <?php echo $unitPrice === null ? '—' : '$' . $unitPrice; ?>
                          <?php endif; ?>
                        </td>
                        <td class="hc-supplier-qty-cell" data-supplier-id="<?php echo (int) $supplier['id']; ?>">&times; <?php echo $remaining; ?></td>
                        <td class="hc-supplier-total-cell" data-supplier-id="<?php echo (int) $supplier['id']; ?>">
                          <?php echo $unitPrice === null ? '—' : '$' . number_format($unitPrice * $remaining, 2); ?>
                        </td>
                        <td class="hc-supplier-action-cell">
                          <?php if ($hasEditPermission): ?>
                            <button type="button" class="hc-supplier-remove-btn" data-supplier-id="<?php echo (int) $supplier['id']; ?>" title="Remove supplier" aria-label="Remove supplier">&times;</button>
                            <?php if ($i === 0): ?>
                              <button type="button" class="hc-supplier-add-btn" data-part-key="<?php echo hc_inv_fmt($p['part_key']); ?>" title="Add another supplier" aria-label="Add another supplier">+</button>
                            <?php endif; ?>
                          <?php endif; ?>
                        </td>
                      <?php elseif ($hasEditPermission): ?>
                        <?php /* supplierCount === 0: collapsed by default — no input fields
                                 until "+" is clicked, so a part with no suppliers yet doesn't
                                 show a permanent empty text box. */ ?>
                        <td class="hc-supplier-name-cell"></td>
                        <td class="hc-supplier-price-cell"></td>
                        <td class="hc-supplier-qty-cell hc-supplier-qty-placeholder">&times; <?php echo $remaining; ?></td>
                        <td class="hc-supplier-total-cell hc-supplier-total-placeholder">—</td>
                        <td class="hc-supplier-action-cell">
                          <button type="button" class="hc-supplier-add-btn" data-part-key="<?php echo hc_inv_fmt($p['part_key']); ?>" title="Add supplier" aria-label="Add supplier">+</button>
                        </td>
                      <?php else: ?>
                        <td colspan="5" class="hc-supplier-empty">No suppliers added yet.</td>
                      <?php endif; ?>
                    </tr>
                  <?php endfor; ?>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
<?php
portal_end();
