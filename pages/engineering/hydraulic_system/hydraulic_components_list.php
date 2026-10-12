<?php
/**
 * All Components — parts/spec list for the Hydraulic Systems diagram.
 * Reachable via the "View all components" button on hydraulic_systems.php;
 * not a hub-level section (not in _sections.php), and lives alongside its
 * sibling hydraulic-system pages in this subfolder, so it builds its own
 * portal_start() call instead of going through _section_top.php/_bottom.php.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

$hasEditPermission = can_edit_page('engineering');

$components = [];
$tableMissing = !db_table_exists('hydraulic_component_specs');
if (!$tableMissing) {
    // Natural hierarchy on `number`: whole number, then its letter-suffixed
    // callouts, then its decimal sub-parts, before moving to the next whole
    // number — e.g. 1, 1a, 1b, 1.1, 1.2, 2, 2a, 2b, ...
    $components = db_rows(
        "SELECT * FROM hydraulic_component_specs
         ORDER BY
             CAST(REGEXP_SUBSTR(number, '^[0-9]+') AS UNSIGNED) ASC,
             CASE
                 WHEN number REGEXP '^[0-9]+$'   THEN 0
                 WHEN number REGEXP '^[0-9]+[.]' THEN 2
                 ELSE 1
             END ASC,
             CASE
                 WHEN number REGEXP '^[0-9]+[.]'
                     THEN CAST(REGEXP_SUBSTR(number, '[0-9]+$') AS UNSIGNED)
                 ELSE 0
             END ASC,
             number ASC"
    );
}

function hc_fmt($v)
{
    return $v === null ? '' : htmlspecialchars((string) $v);
}

portal_start(__DIR__, [
    'title' => 'All Components — Hydraulic Systems',
    'css'   => ['../style.css'],
    'js'    => ['hydraulic_components_list.js'],
]);
?>
          <div class="eng-topbar">
            <a href="hydraulic_systems.php" class="eng-back-btn">&larr; Back</a>
            <nav class="eng-breadcrumb">
              <a href="<?= htmlspecialchars(base_url('/pages/engineering/'), ENT_QUOTES, 'UTF-8') ?>">Engineering</a>
              <span aria-hidden="true">/</span>
              <a href="hydraulic_systems.php">Hydraulic Systems</a>
              <span aria-hidden="true">/</span>
              <span class="current">All Components</span>
            </nav>
          </div>

          <?php if ($tableMissing): ?>
            <p class="eng-panel-placeholder">
              The <code>hydraulic_component_specs</code> table doesn't exist yet — run
              <code>migrations/20260910_hydraulic_component_specs.sql</code>, then add rows.
            </p>
          <?php endif; ?>

          <div class="hc-list-wrap">
            <table class="hc-list-table">
              <thead>
                <tr>
                  <th>Number</th>
                  <th>Part No</th>
                  <th>Description</th>
                  <th class="hc-col-mfrdesc">Manufacturer Description</th>
                  <th>Material</th>
                  <th>QTY</th>
                  <th>Length</th>
                  <th>ID (inches)</th>
                  <th>OD (inches)</th>
                  <th>Wall Thickness</th>
                  <th>Pressure rating (PSI)</th>
                  <th>Burst Pressure (PSI)</th>
                  <th>Manufacturer</th>
                </tr>
              </thead>
              <tbody>
                <?php if ($hasEditPermission): ?>
                  <tr class="hc-add-trigger-row">
                    <td colspan="13">
                      <button type="button" id="hcAddToggleBtn" class="hc-add-toggle-btn" aria-expanded="false">+ Add Component</button>
                    </td>
                  </tr>
                  <tr class="hc-add-input-row" id="hcAddInputRow" hidden>
                    <td><input type="text" id="hcf_number" placeholder="e.g. 1a" required></td>
                    <td><input type="text" id="hcf_part_no"></td>
                    <td><input type="text" id="hcf_description"></td>
                    <td><input type="text" id="hcf_manufacturer_description"></td>
                    <td><input type="text" id="hcf_material"></td>
                    <td><input type="number" id="hcf_qty" step="1" min="0" value="1"></td>
                    <td><input type="number" id="hcf_length" step="any"></td>
                    <td><input type="number" id="hcf_id_inches" step="any"></td>
                    <td><input type="number" id="hcf_od_inches" step="any"></td>
                    <td><input type="number" id="hcf_wall_thickness" step="any"></td>
                    <td><input type="number" id="hcf_pressure_rating_psi" step="1"></td>
                    <td><input type="number" id="hcf_burst_pressure_psi" step="1"></td>
                    <td>
                      <input type="text" id="hcf_manufacturer">
                      <div class="hc-add-actions">
                        <button type="button" id="hcAddSaveBtn" class="hc-add-save-btn">Save</button>
                        <button type="button" id="hcAddCancelBtn" class="hc-add-cancel-btn">Cancel</button>
                      </div>
                    </td>
                  </tr>
                  <tr class="hc-add-error-row" id="hcAddErrorRow" hidden>
                    <td colspan="13" class="hc-add-error" id="hcAddError"></td>
                  </tr>
                <?php endif; ?>
                <?php if (empty($components)): ?>
                  <tr id="hcEmptyRow"><td colspan="13" class="hc-list-empty">No components added yet.</td></tr>
                <?php else: foreach ($components as $c): ?>
                  <tr class="hc-data-row" data-spec="<?php echo htmlspecialchars(json_encode($c), ENT_QUOTES); ?>" data-number="<?php echo hc_fmt($c['number']); ?>" tabindex="0" role="button" aria-label="Open details for component <?php echo hc_fmt($c['number']); ?>">
                    <td><?php echo hc_fmt($c['number']); ?></td>
                    <td><?php echo hc_fmt($c['part_no']); ?></td>
                    <td><?php echo hc_fmt($c['description']); ?></td>
                    <td class="hc-col-mfrdesc"><span class="hc-clamp-2"><?php echo hc_fmt($c['manufacturer_description']); ?></span></td>
                    <td><?php echo hc_fmt($c['material']); ?></td>
                    <td><?php echo hc_fmt($c['qty']); ?></td>
                    <td><?php echo hc_fmt($c['length']); ?></td>
                    <td><?php echo hc_fmt($c['id_inches']); ?></td>
                    <td><?php echo hc_fmt($c['od_inches']); ?></td>
                    <td><?php echo hc_fmt($c['wall_thickness']); ?></td>
                    <td><?php echo hc_fmt($c['pressure_rating_psi']); ?></td>
                    <td><?php echo hc_fmt($c['burst_pressure_psi']); ?></td>
                    <td><?php echo hc_fmt($c['manufacturer']); ?></td>
                  </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>

          <div class="hc-modal-overlay" id="hcModalOverlay" hidden>
            <div class="hc-modal" role="dialog" aria-modal="true" aria-labelledby="hcModalTitle">
              <div class="hc-modal-header">
                <h2 class="hc-modal-title" id="hcModalTitle">Component <span id="hcModalNumber"></span></h2>
                <button type="button" class="hc-modal-close" id="hcModalCloseBtn" aria-label="Close">&times;</button>
              </div>
              <div class="hc-modal-body">
                <div class="hc-modal-grid">
                  <label>Number
                    <input type="text" id="hcm_number" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>Part No
                    <input type="text" id="hcm_part_no" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>Material
                    <input type="text" id="hcm_material" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>Manufacturer
                    <input type="text" id="hcm_manufacturer" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>QTY
                    <input type="number" step="1" min="0" id="hcm_qty" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>Length
                    <input type="number" step="any" id="hcm_length" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>ID (inches)
                    <input type="number" step="any" id="hcm_id_inches" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>OD (inches)
                    <input type="number" step="any" id="hcm_od_inches" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>Wall Thickness
                    <input type="number" step="any" id="hcm_wall_thickness" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>Pressure Rating (PSI)
                    <input type="number" step="1" id="hcm_pressure_rating_psi" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label>Burst Pressure (PSI)
                    <input type="number" step="1" id="hcm_burst_pressure_psi" <?php echo $hasEditPermission ? '' : 'readonly'; ?>>
                  </label>
                  <label class="hc-modal-full">Description
                    <textarea id="hcm_description" rows="2" <?php echo $hasEditPermission ? '' : 'readonly'; ?>></textarea>
                  </label>
                  <label class="hc-modal-full">Manufacturer Description
                    <textarea id="hcm_manufacturer_description" rows="4" <?php echo $hasEditPermission ? '' : 'readonly'; ?>></textarea>
                  </label>
                </div>
                <p class="hc-add-error" id="hcModalError" hidden></p>
              </div>
              <div class="hc-modal-footer">
                <?php if ($hasEditPermission): ?>
                  <button type="button" class="hc-add-save-btn" id="hcModalSaveBtn">Save</button>
                <?php endif; ?>
                <button type="button" class="hc-add-cancel-btn" id="hcModalCancelBtn">Close</button>
              </div>
            </div>
          </div>
<?php
portal_end();
