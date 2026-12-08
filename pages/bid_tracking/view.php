
<?php
/**
 * Bid Tracking — the bids table, with per-column config and GC management.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

// Determine if current user can edit this page (used to show add button)
$canEditBidTracking = function_exists('can_edit_page') ? can_edit_page('bid_tracking') : false;

// Load bids table
$bidColumns = [];
$bidRows = [];
$bidTableExists = false;

// Project Address lives in the DB and in the Add/Edit modals, but is intentionally
// NOT shown as a main-table column. This flag drives the modal field.
$hasProjectAddress = false;

try {
  $tres = $conn->query("SHOW TABLES LIKE 'bids'");
  if ($tres && $tres->num_rows) {
    $bidTableExists = true;

    // Ensure the project_address column exists (add it once if missing).
    try {
      $paCheck = $conn->query("SHOW COLUMNS FROM bids LIKE 'project_address'");
      if ($paCheck && $paCheck->num_rows === 0) {
        $conn->query("ALTER TABLE bids ADD COLUMN `project_address` VARCHAR(255) NULL");
      }
      $hasProjectAddress = true;
    } catch (Throwable $e) {
      $hasProjectAddress = false;
    }

    $colResult = $conn->query("SHOW COLUMNS FROM bids");
    if ($colResult) {
      while ($c = $colResult->fetch_assoc()) {
        // Exclude timestamp metadata and primary id columns from the UI
        if (in_array($c['Field'], ['created_at','updated_at','bid_id'], true)) continue;
        // Project Address is modal-only: keep it out of the table/column config.
        if (strtolower($c['Field']) === 'project_address') { $hasProjectAddress = true; continue; }
        $bidColumns[] = $c['Field'];
      }
    }

    $rowResult = $conn->query("SELECT * FROM bids ORDER BY bid_id DESC");
    if ($rowResult) {
      while ($r = $rowResult->fetch_assoc()) $bidRows[] = $r;
    }
  }
} catch (Throwable $ex) {
  $bidTableExists = false;
}

// Ensure project_coordinates appears in $bidColumns if the DB returned it in rows
if ($bidTableExists && !empty($bidRows)) {
  $first = $bidRows[0];
  if (!in_array('project_coordinates', $bidColumns, true) && array_key_exists('project_coordinates', $first)) {
    // attempt to insert after project_state if present
    $insertAt = null;
    foreach ($bidColumns as $i => $c) { if (strtolower($c) === 'project_state') { $insertAt = $i + 1; break; } }
    if ($insertAt === null) $insertAt = count($bidColumns);
    array_splice($bidColumns, $insertAt, 0, ['project_coordinates']);
  }
}

// Dynamically load columns from general_contractor table
$gcBlock = [];
try {
  $gcTableCheck = $conn->query("SHOW TABLES LIKE 'general_contractor'");
  if ($gcTableCheck && $gcTableCheck->num_rows) {
    $gcColResult = $conn->query("SHOW COLUMNS FROM general_contractor");
    if ($gcColResult) {
      while ($gc = $gcColResult->fetch_assoc()) {
        $gcField = $gc['Field'];
        // Exclude metadata, id, and join key columns
        if (in_array($gcField, ['id','created_at','updated_at','dhss_project_number'], true)) continue;
        $gcBlock[] = $gcField;
      }
    }
  }
} catch (Throwable $ex) {
  // Fallback to hardcoded GC columns if query fails
  $gcBlock = ['general_contractor','general_contractor_name','general_contractor_number','general_contractor_email','general_contractor_address','client_win_price'];
}

// Ensure GC columns are treated as first-class UI columns and enforce desired ordering
if ($bidTableExists && !empty($gcBlock)) {
  // normalize existing column keys
  $existing = $bidColumns;
  // desired placement: keep existing order but inject GC block after project_state
  // find insertion index: after project_state if present, otherwise first GC/client_winner, else end
  $insertAt = null;
  foreach ($existing as $i => $c) {
    $lc = strtolower($c);
    if ($lc === 'project_state') { $insertAt = $i + 1; break; }
  }
  if ($insertAt === null) {
    foreach ($existing as $i => $c) {
      $lc = strtolower($c);
      if ($lc === 'general_contractor' || $lc === 'client_winner' || strpos($lc,'gc') === 0 || strpos($lc,'gc_') === 0 || strpos($lc,'general_contractor') !== false) { $insertAt = $i; break; }
    }
  }
  if ($insertAt === null) $insertAt = count($existing); // append at end

  $newCols = [];
  // append before insertAt
  for ($i=0;$i<$insertAt;$i++) { $newCols[] = $existing[$i]; }
  // inject canonical GC block (avoid duplicates)
  foreach ($gcBlock as $gcol) {
    // if canonical name already exists in existing, use existing variant (preserve original key)
    $found = false;
    foreach ($existing as $ec) { if (strtolower($ec) === strtolower($gcol) || strtolower($ec) === 'gc_name' && $gcol==='general_contractor_name' || strtolower($ec) === 'gc_number' && $gcol==='general_contractor_number') { $found = $ec; break; } }
    if ($found === false) {
      $newCols[] = $gcol;
    } else {
      $newCols[] = $found;
    }
  }
  // append remaining original columns after insertAt
  for ($i=$insertAt;$i<count($existing);$i++) {
    // skip any that are already included in newCols (avoid dupes)
    if (!in_array($existing[$i], $newCols, true)) $newCols[] = $existing[$i];
  }
  $bidColumns = array_values(array_unique($newCols));
  // Force Project Coordinates to always render immediately after Project State,
  // regardless of where it naturally sits in the DB column order or GC block merge.
  if ($bidTableExists) {
    $pcIdx = null;
    foreach ($bidColumns as $i => $c) {
      if (strtolower($c) === 'project_coordinates') { $pcIdx = $i; break; }
    }
    if ($pcIdx !== null) {
      array_splice($bidColumns, $pcIdx, 1);
      $stateIdx = null;
      foreach ($bidColumns as $i => $c) { if (strtolower($c) === 'project_state') { $stateIdx = $i; break; } }
      $insertAt = ($stateIdx !== null) ? $stateIdx + 1 : count($bidColumns);
      array_splice($bidColumns, $insertAt, 0, ['project_coordinates']);
    }
  }
}

// Build a dynamic lookup for GC fields (including any new columns added to general_contractor table)
$gcCanonical = [
  'general_contractor' => ['general_contractor','client_winner'],
  'general_contractor_name' => ['general_contractor_name','gc_name','gcname'],
  'general_contractor_number' => ['general_contractor_number','gc_number','gcnumber'],
  'general_contractor_email' => ['general_contractor_email','gc_email','gcemail'],
  'general_contractor_address' => ['general_contractor_address','gc_address','gcaddress'],
  'client_win_price' => ['client_win_price'],
];

// Add any dynamically discovered GC columns to the canonical map
foreach ($gcBlock as $gcCol) {
  if (!isset($gcCanonical[$gcCol])) {
    $gcCanonical[$gcCol] = [$gcCol];
  }
}

$gcColMap = [];
foreach ($gcCanonical as $canon => $alts) {
  $found = null;
  foreach ($bidColumns as $bc) {
    $lc = strtolower($bc);
    foreach ($alts as $a) { if ($lc === strtolower($a)) { $found = $bc; break 2; } }
  }
  $gcColMap[$canon] = $found !== null ? $found : $canon;
}

// Build a unique, ordered list of columns for the Manage Columns modal (status first)
$allTableColumns = ['status'];
foreach ($bidColumns as $c) {
  if ($c === 'status') continue;
  if (!in_array($c, $allTableColumns, true)) $allTableColumns[] = $c;
}

portal_start(__DIR__, [
    'title' => 'Bid tracking',
    // dashboard.css is auto-linked globally and style.css/script.js are
    // auto-linked from this page's own directory; neither needs an
    // explicit link here.
    'page_data' => [
        'bidColumns'          => $bidColumns,
        'allTableColumns'     => $allTableColumns,
        'gcColumns'           => array_values($gcBlock),
        'canEditBidTracking'  => !empty($canEditBidTracking),
    ],
]);
?>

            <div class="toolbar" style="display:flex;align-items:center;justify-content:flex-start;gap:12px;flex-wrap:nowrap;min-height:48px;padding:16px 0 8px 40px;">
              <?php if (!empty($canEditBidTracking)) { ?>
                <button id="addProjectBtn" class="btn btn-primary">add Project +</button>
              <?php } ?>
              <button id="manageColumnsBtn" class="btn" style="padding:8px 12px;border:1px solid #e6edf0;border-radius:8px;font-weight:700;">Manage Columns</button>
              <!-- Compact top filters placed inline in toolbar between Manage Columns and Email Notifications (visible to all roles) -->
              <div id="compactFilters" style="display:flex;align-items:center;gap:10px;padding:6px 12px;border-radius:10px;background:#f3f4f6;border:1px solid rgba(15,23,42,0.06);margin-left:8px;flex:1 1 auto;">
                <div style="display:flex;align-items:center;gap:8px;padding:4px 8px;border-right:1px solid rgba(15,23,42,0.06);">
                  <label for="statusFilterTop" style="font-weight:700;color:#0f172a;margin-right:6px;font-size:13px;">Status</label>
                  <select id="statusFilterTop" multiple size="6" style="font-weight:700;color:#334155;padding:6px 10px;border-radius:8px;border:1px solid rgba(15,23,42,0.08);background:#fff;font-size:13px;min-width:110px;"> 
                    <option value="all">All</option>
                    <option value="won">Won</option>
                    <option value="lost">Lost</option>
                    <option value="bidding">Bidding</option>
                    <option value="pending">Pending</option>
                    <option value="completed">Completed</option>
                    <option value="didntbid">Didn't Bid</option>
                  </select> 
                </div>
                <div style="display:flex;align-items:center;gap:8px;padding:4px 8px;border-right:1px solid rgba(15,23,42,0.06);">
                  <label for="yearFilterTop" style="font-weight:700;color:#0f172a;margin-right:6px;font-size:13px;">DHSS Project#</label>
                  <select id="yearFilterTop" multiple size="6" style="font-weight:700;color:#334155;padding:6px 10px;border-radius:8px;border:1px solid rgba(15,23,42,0.08);background:#fff;font-size:13px;min-width:120px;"></select>
                </div>
                <div style="display:flex;align-items:center;gap:8px;padding:4px 8px;flex:1 1 240px;position:relative;min-width:180px;max-width:400px;">
                  <input id="globalProjectSearch" type="text" placeholder="Search projects..." style="width:100%;padding:8px 12px;border-radius:8px;border:1px solid #cbd5e1;font-size:13px;flex:1 1 auto;min-width:120px;max-width:400px;" autocomplete="off" />
                  <div id="globalProjectSearchSuggestions" style="position:absolute;top:38px;left:0;width:100%;z-index:3000;"></div>
                </div>
                <div style="display:flex;align-items:center;gap:8px;padding:4px 8px;margin-left:auto;">
                  <label for="orderBySelect" style="font-weight:700;color:#0f172a;margin-right:6px;font-size:13px;">order by:</label>
                  <select id="orderBySelect" style="font-weight:700;color:#334155;padding:6px 10px;border-radius:8px;border:1px solid rgba(15,23,42,0.08);background:#fff;appearance:none;height:34px;font-size:13px;min-width:140px;">
                    <option value="grouped">Default</option>
                    <option value="date_asc">Bid Date: Low → High</option>
                    <option value="projectnum_asc">Project #: Low → High</option>
                    <option value="projectname_asc">Project Name: A → Z</option>
                  </select>
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                  <button id="clearFiltersBtn" type="button" style="background:#fff;border:1px solid rgba(15,23,42,0.06);color:#0f172a;padding:6px 12px;border-radius:8px;font-weight:700;cursor:pointer;height:34px;font-size:13px;">Clear</button>
                </div>
              </div>
            <?php $imgBase = ($_SERVER['HTTP_HOST'] === 'localhost') ? '/PortalSite/assets/images' : '/assets/images'; ?>
            <button id="enableEmailBtn" class="btn" style="margin-left:auto;padding:8px;border:1px solid #c7d5e8;border-radius:50%;background:#eef3fb;display:flex;align-items:center;justify-content:center;width:40px;height:40px;min-width:40px;min-height:40px;box-shadow:0 2px 8px rgba(91,127,163,0.10);">
              <img src="<?php echo $imgBase; ?>/bell.svg" alt="" style="width:20px;height:20px;display:inline-block;vertical-align:middle;" />
            </button>
            <button id="printBtn" class="btn" style="padding:8px;border:1px solid #c7d5e8;border-radius:50%;background:#eef3fb;display:flex;align-items:center;justify-content:center;width:40px;height:40px;min-width:40px;min-height:40px;box-shadow:0 2px 8px rgba(91,127,163,0.10);margin-left:8px;">
              <img src="<?php echo $imgBase; ?>/print.svg" alt="" style="width:20px;height:20px;display:inline-block;vertical-align:middle;" />
            </button>
            </div>

          <div id="paginationBar">
            <span class="pg-label">Page</span>
            <span id="pgCurrent" class="pg-current">1</span>
            <span class="pg-sep">of</span>
            <span id="pgTotal" class="pg-total">1</span>
            <span id="pgCount" class="pg-count">0 projects loaded</span>
            <button id="paginationPrev" type="button" disabled>← Prev</button>
            <button id="paginationNext" type="button" disabled>Next →</button>
          </div>

          <div id="pageBody" style="padding:16px 40px;">

            

            <div id="tableTopScroller" style="position:relative;height:26px;overflow-x:auto;overflow-y:hidden;margin-bottom:14px;border-radius:6px;width:100%;z-index:30;background:#fff;border:1px solid rgba(15,23,42,0.04);">
              <div id="tableTopScrollerInner" style="height:100%;display:block;"></div>
            </div>

            <div id="tableContainer" style="overflow:auto;border:1px solid #e6edf0;border-radius:8px;padding:8px;background:#fff;">
              <div id="filterIndicator" style="display:none;padding:10px 14px;background:#f0f9ff;border:1px solid #bfdbfe;border-radius:6px;margin-bottom:12px;font-size:13px;color:#1e40af;font-weight:500;"></div>
              <?php
                // Prefetch General Contractor names for any client_winner ids to display friendly names in the table
                $gcMap = [];
                $cwIds = [];
                foreach ($bidRows as $br) {
                  if (!empty($br['client_winner']) && is_numeric($br['client_winner'])) $cwIds[] = (int)$br['client_winner'];
                }
                $cwIds = array_values(array_unique($cwIds));
                if (!empty($cwIds)) {
                  $in = implode(',', array_map('intval', $cwIds));
                  try {
                    $gres = $conn->query("SELECT id, COALESCE(general_contractor, general_contractor_name, '') AS name FROM general_contractor WHERE id IN (" . $in . ")");
                    if ($gres) {
                      while ($g = $gres->fetch_assoc()) {
                        $gcMap[(int)$g['id']] = $g['name'];
                      }
                    }
                  } catch (Throwable $e) { /* ignore lookup failures */ }
                }
                // Also prefetch contractors grouped by project so we can render contractor details under each bid row
                $gcByProject = [];
                $projKeys = [];
                foreach ($bidRows as $br) {
                  $pk = isset($br['dhss_project_number']) ? trim((string)$br['dhss_project_number']) : '';
                  if ($pk !== '') {
                    $projKeys[] = $pk;
                    $pkTrim = ltrim($pk, '0');
                    if ($pkTrim === '') $pkTrim = '0';
                    $projKeys[] = $pkTrim;
                  }
                }
                $projKeys = array_values(array_unique($projKeys));
                if (!empty($projKeys)) {
                  // Build a safe IN list
                  $inList = implode(',', array_map(function($v){ return "'".addslashes($v)."'"; }, $projKeys));
                  try {
                    // Fetch all columns from general_contractor table (including dynamic columns like client_win_price, is_union, etc.)
                    // Normalize dhss_project_number to avoid whitespace mismatches
                    $gres2 = $conn->query("SELECT * FROM general_contractor WHERE TRIM(dhss_project_number) IN (" . $inList . ") OR TRIM(LEADING '0' FROM dhss_project_number) IN (" . $inList . ") ORDER BY IFNULL(winner,0) DESC, id ASC");
                    if ($gres2) {
                      // keep per-project seen set to dedupe contractors by id or normalized name+number
                      $seenPerProject = [];
                      while ($g = $gres2->fetch_assoc()) {
                        $key = isset($g['dhss_project_number']) ? trim((string)$g['dhss_project_number']) : '';
                        if ($key === '') continue;
                        $keyTrim = ltrim($key, '0');
                        if ($keyTrim === '') $keyTrim = '0';
                        if (!isset($gcByProject[$key])) $gcByProject[$key] = [];
                        if (!isset($gcByProject[$keyTrim])) $gcByProject[$keyTrim] = [];
                        if (!isset($seenPerProject[$key])) $seenPerProject[$key] = [];
                        if (!isset($seenPerProject[$keyTrim])) $seenPerProject[$keyTrim] = [];

                        // create a dedupe key: prefer id when present, otherwise normalized name|number
                        $duKey = '';
                        if (!empty($g['id'])) {
                          $duKey = 'id:' . (string)$g['id'];
                        } else {
                          $nm = strtolower(trim((string)($g['general_contractor_name'] ?? $g['general_contractor'] ?? '')));
                          $nn = strtolower(trim((string)($g['general_contractor_number'] ?? '')));
                          $duKey = 'nm:' . $nm . '|num:' . $nn;
                        }
                        if (in_array($duKey, $seenPerProject[$key], true)) continue;
                        $seenPerProject[$key][] = $duKey;
                        $gcByProject[$key][] = $g;
                        if (!in_array($duKey, $seenPerProject[$keyTrim], true)) {
                          $seenPerProject[$keyTrim][] = $duKey;
                          $gcByProject[$keyTrim][] = $g;
                        }
                      }
                    }
                  } catch (Throwable $e) { /* ignore */ }
                }
                // Decide which column should show GC info (prefer explicit general_contractor column or gc_name)
                $gcDisplayCol = null;
                foreach ($bidColumns as $c) {
                  $lc = strtolower($c);
                  if (strpos($lc, 'general_contractor') !== false || $lc === 'gc_name' || strpos($lc, 'gc_') === 0 || strpos($lc, 'gc') !== false) { $gcDisplayCol = $c; break; }
                }
                if ($gcDisplayCol === null && in_array('client_winner', $bidColumns, true)) $gcDisplayCol = 'client_winner';
              ?>
              <?php
                if (!function_exists('fetch_gcs_for_project')) {
                  function fetch_gcs_for_project($conn, $projKey) {
                    $projKey = trim((string)$projKey);
                    if ($projKey === '') return [];
                    $projKeyEsc = $conn->real_escape_string($projKey);
                    $projKeyNum = ctype_digit($projKey) ? (int)$projKey : null;
                    $sql = "SELECT * FROM general_contractor WHERE TRIM(dhss_project_number) = '" . $projKeyEsc . "' OR TRIM(LEADING '0' FROM dhss_project_number) = '" . $projKeyEsc . "' OR dhss_project_number = '" . $projKeyEsc . "'";
                    if ($projKeyNum !== null) {
                      $sql .= " OR CAST(dhss_project_number AS UNSIGNED) = " . $projKeyNum;
                    }
                    $sql .= " ORDER BY IFNULL(winner,0) DESC, id ASC";

                    $res = $conn->query($sql);
                    if (!$res) return [];

                    $list = [];
                    $seen = [];
                    while ($g = $res->fetch_assoc()) {
                      $duKey = '';
                      if (!empty($g['id'])) {
                        $duKey = 'id:' . (string)$g['id'];
                      } else {
                        $nm = strtolower(trim((string)($g['general_contractor_name'] ?? $g['general_contractor'] ?? '')));
                        $nn = strtolower(trim((string)($g['general_contractor_number'] ?? '')));
                        $duKey = 'nm:' . $nm . '|num:' . $nn;
                      }
                      if (in_array($duKey, $seen, true)) continue;
                      $seen[] = $duKey;
                      $list[] = $g;
                    }
                    return $list;
                  }
                }
              ?>
              <?php if (!$bidTableExists) { ?>
                <div style="padding:12px;color:#7f1d1d;background:#fff5f5;border:1px solid rgba(127,29,29,0.06);border-radius:6px;margin-bottom:8px;">Bids table not found in the database.</div>
              <?php } ?>

              <table id="bidsTable" style="width:auto;border-collapse:collapse;font-size:13px;text-align:left;table-layout:auto;">
                <thead>
                  <tr>
                    <?php
                      if ($bidTableExists && !empty($bidColumns)) {
                        foreach ($bidColumns as $col) {
                          // Skip the native status column from the regular headers (we render status separately)
                          if ($col === 'status') continue;

                          // Insert status header cell before DHSS project # (NEW: status filter dropdown)
                          if ($col === 'dhss_project_number') {
                            echo '<th class="col-status" data-col="status">
                                      <select id="statusFilter" class="th-filter" title="Filter status" multiple size="6" hidden style="margin-top:2px;display:none;">
                                        <option value="all">All</option>
                                        <option value="won">Won</option>
                                        <option value="lost">Lost</option>
                                        <option value="bidding">Bidding</option>
                                        <option value="pending">Pending</option>
                                        <option value="completed">Completed</option>
                                        <option value="didntbid">Didn\'t Bid</option>
                                      </select>
                                  </th>';
                          }

                          // Build a human-friendly, title-cased label.
                          if ($col === 'dhss_project_number') {
                            $label = 'DHSS Project #';
                          } elseif ($col === 'project_coordinates') {
                            $label = 'Project Coordinates';
                          } elseif ($col === 'dh_stabilizer_price') {
                            $label = 'DH Stabilizer Price';
                          } elseif ($col === 'gc_name' || $col === 'general_contractor_name') {
                            $label = 'General Contractor Name';
                          } elseif ($col === 'gc_number' || $col === 'general_contractor_number') {
                            $label = 'General Contractor Number';
                          } elseif ($col === 'general_contractor_email' || $col === 'gc_email') {
                            $label = 'General Contractor Email';
                          } elseif ($col === 'general_contractor_address' || $col === 'gc_address') {
                            $label = 'General Contractor Address';
                          } elseif ($col === 'client_winner') {
                            $label = 'Client Winner';
                          } elseif (strpos(strtolower($col), 'gc') !== false || $col === 'general_contractor') {
                            $label = 'General Contractor';
                          } else {
                            $label = ucwords(str_replace('_',' ',$col));
                          }

                          // NEW: year filter dropdown embedded in DHSS Project # header
                          if ($col === 'dhss_project_number') {
                            echo '<th class="col-dhss" data-col="' . htmlspecialchars($col) . '">
                                    <div class="th-with-filter" style="flex-direction:column;align-items:flex-start;gap:2px;">
                                      <span class="th-label">' . htmlspecialchars($label) . '</span>
                                      <select id="yearFilter" class="th-filter" title="Filter by year" multiple size="6" hidden style="margin-top:2px;display:none;"></select>
                                    </div>
                                  </th>';
                          } else {
                            echo '<th data-col="' . htmlspecialchars($col) . '">' . htmlspecialchars($label) . '</th>';
                          }
                          // If this column represents the GC number, also render email + address headers (if not already present)
                          if ($col === 'gc_number' || $col === 'general_contractor_number') {
                            if (!in_array('general_contractor_email', $bidColumns, true) && !in_array('gc_email', $bidColumns, true)) {
                              echo '<th data-col="general_contractor_email">General Contractor Email</th>';
                            }
                            if (!in_array('general_contractor_address', $bidColumns, true) && !in_array('gc_address', $bidColumns, true)) {
                              echo '<th data-col="general_contractor_address">General Contractor Address</th>';
                            }
                          }
                        }
                      } else {
                        echo '<th>No columns</th>';
                      }
                    ?>
                  </tr>
                </thead>

                <tbody>
                  <?php if (!$bidTableExists) { ?>
                    <tr><td class="notes-col" colspan="1">Table not available.</td></tr>
                  <?php } else if (empty($bidRows)) { ?>
                    <tr><td colspan="<?php echo max(1, count($bidColumns)+1); ?>">No bids found.</td></tr>
                  <?php } else { ?>
                    <?php
                      // NOTE: We render rows normally; JS will do filtering + grouping on load.
                      foreach ($bidRows as $r) {
                    ?>
                      <tr class="primary-row" data-bid='<?php echo htmlspecialchars(json_encode($r), ENT_QUOTES, "UTF-8"); ?>' style="cursor:pointer;">
                      <?php
                        // Determine project key and contractors for this bid
                        $projKey = isset($r['dhss_project_number']) ? trim((string)$r['dhss_project_number']) : '';
                        $projKeyTrim = ltrim($projKey, '0');
                        if ($projKeyTrim === '') $projKeyTrim = '0';
                        $gcs = [];
                        if ($projKey !== '' && isset($gcByProject[$projKey])) $gcs = $gcByProject[$projKey];
                        else if ($projKeyTrim !== '' && isset($gcByProject[$projKeyTrim])) $gcs = $gcByProject[$projKeyTrim];
                        if (empty($gcs)) {
                          $gcs = fetch_gcs_for_project($conn, $projKey);
                        }
                        // pick the primary contractor per rules: winner if present, otherwise the first-added contractor (if any)
                        $primaryGc = null;
                        if (!empty($gcs)) {
                          // prefer explicit winner flag
                          foreach ($gcs as $g) { if (!empty($g['winner']) && (int)$g['winner'] === 1) { $primaryGc = $g; break; } }
                          // if no winner, choose the first contractor in the list as primary
                          if ($primaryGc === null && count($gcs) > 0) {
                            $primaryGc = $gcs[0];
                          }
                        }
                        // Determine normalized display values for the chosen primary GC (used for skipping duplicates)
                        $primaryDisplayName = '';
                        $primaryDisplayNumber = '';
                        if ($primaryGc !== null) {
                          $primaryDisplayName = strtolower(trim((string)($primaryGc['general_contractor_name'] ?? $primaryGc['general_contractor'] ?? '')));
                          $primaryDisplayNumber = strtolower(trim((string)($primaryGc['general_contractor_number'] ?? '')));
                        } else {
                          // fallback to values from the bid row if no primary GC found
                          $primaryDisplayName = strtolower(trim((string)($r['general_contractor_name'] ?? $r['gc_name'] ?? $r['general_contractor'] ?? '')));
                          $primaryDisplayNumber = strtolower(trim((string)($r['general_contractor_number'] ?? $r['gc_number'] ?? '')));
                        }

                        foreach ($bidColumns as $col) {
                          if ($col === 'status') continue;
                          if ($col === 'dhss_project_number') {
                            $statusRaw = isset($r['status']) ? $r['status'] : '';
                            $statusKey = strtolower(trim((string)$statusRaw));
                            $normalized = preg_replace('/[^a-z0-9]/', '', $statusKey);
                            if ($normalized === '') $normalized = 'pending';

                            $label = $statusRaw;
                            if ($normalized === 'won') { $label = 'won'; }
                            else if ($normalized === 'completed') { $label = 'completed'; }
                            else if ($normalized === 'lost') { $label = 'lost'; }
                            else if ($normalized === 'didntbid' || $normalized === 'didnt') { $label = "didn't bid"; }
                            else { $label = $statusRaw ? $statusRaw : 'pending'; }
                            echo '<td class="col-status" data-col="status"><span class="status-pill status-' . htmlspecialchars($normalized) . '">' . htmlspecialchars($label) . '</span></td>';
                            echo '<td class="col-dhss" data-col="' . htmlspecialchars($col) . '">' . htmlspecialchars(isset($r[$col]) ? $r[$col] : '') . '</td>';
                            continue;
                          }

                          // Check if this column is from the general_contractor table
                          $isGcCol = false;
                          foreach ($gcBlock as $gcField) {
                            if (strtolower($col) === strtolower($gcField)) {
                              $isGcCol = true;
                              break;
                            }
                          }
                          
                          if ($isGcCol) {
                            // Get value from primary GC record (case-insensitive keys)
                            $val = '';
                            $lcCol = strtolower($col);
                            if ($primaryGc !== null && is_array($primaryGc)) {
                              $gLower = array_change_key_case($primaryGc, CASE_LOWER);
                              if (isset($gLower[$lcCol])) {
                                $val = $gLower[$lcCol];
                              } else {
                                // alternate key fallbacks
                                if ($lcCol === 'general_contractor_name' && isset($gLower['gc_name'])) $val = $gLower['gc_name'];
                                elseif ($lcCol === 'general_contractor_number' && isset($gLower['gc_number'])) $val = $gLower['gc_number'];
                                elseif ($lcCol === 'general_contractor_email' && isset($gLower['gc_email'])) $val = $gLower['gc_email'];
                                elseif ($lcCol === 'general_contractor_address' && isset($gLower['gc_address'])) $val = $gLower['gc_address'];
                                elseif ($lcCol === 'general_contractor' && isset($gLower['general_contractor_name'])) $val = $gLower['general_contractor_name'];
                              }
                            }

                            // Transform winner 0/1 to No/Yes
                            if ($lcCol === 'winner' && $val !== '') {
                              $val = ($val == '1') ? 'Yes' : 'No';
                            }
                            
                            // Fallback: if no primary GC value, try to use values from the bid row itself
                            if ($val === '' || $val === null) {
                              $rLower = array_change_key_case($r, CASE_LOWER);
                              if ($lcCol === 'general_contractor' || $lcCol === 'general_contractor_name') {
                                if (!empty($rLower['general_contractor_name'])) $val = $rLower['general_contractor_name'];
                                elseif (!empty($rLower['gc_name'])) $val = $rLower['gc_name'];
                                elseif (!empty($rLower['general_contractor'])) $val = $rLower['general_contractor'];
                                elseif (!empty($r['client_winner']) && is_numeric($r['client_winner']) && isset($gcMap[(int)$r['client_winner']])) $val = $gcMap[(int)$r['client_winner']];
                              } elseif ($lcCol === 'general_contractor_number' || $lcCol === 'gc_number') {
                                if (!empty($rLower['general_contractor_number'])) $val = $rLower['general_contractor_number'];
                                elseif (!empty($rLower['gc_number'])) $val = $rLower['gc_number'];
                              } elseif ($lcCol === 'general_contractor_email' || $lcCol === 'gc_email') {
                                if (!empty($rLower['general_contractor_email'])) $val = $rLower['general_contractor_email'];
                                elseif (!empty($rLower['gc_email'])) $val = $rLower['gc_email'];
                              } elseif ($lcCol === 'general_contractor_address' || $lcCol === 'gc_address') {
                                if (!empty($rLower['general_contractor_address'])) $val = $rLower['general_contractor_address'];
                                elseif (!empty($rLower['gc_address'])) $val = $rLower['gc_address'];
                              } elseif (isset($rLower[$lcCol])) {
                                $val = $rLower[$lcCol];
                              }
                            }
                            
                            // style winner values green only when the primary contractor is actually marked winner
                            $hasWinnerFlag = false;
                            if ($primaryGc !== null && isset($primaryGc['winner']) && (int)$primaryGc['winner'] === 1) {
                              $hasWinnerFlag = true;
                            } elseif (!empty($r['client_winner']) && $primaryGc !== null && isset($primaryGc['id']) && is_numeric($r['client_winner']) && (int)$r['client_winner'] === (int)$primaryGc['id']) {
                              // also treat as winner when bid row explicitly references this contractor as client_winner
                              $hasWinnerFlag = true;
                            }
                            // Only style the compact/general_contractor column as the winner (keep name/number/email/address black)
                            $style = '';
                            if ($lcCol === 'general_contractor' && $val !== '' && $hasWinnerFlag) {
                              $style = 'style="color:#10b981;font-weight:700;"';
                            }
                            echo '<td data-col="' . htmlspecialchars($col) . '" ' . $style . '>' . htmlspecialchars($val) . '</td>';
                          } else {
                            // regular non-GC column: show value from bids table
                            $cellVal = isset($r[$col]) ? $r[$col] : '';
                            // Transform 0/1 to No/Yes for winner column
                            if ($col === 'winner') {
                              $cellVal = ($cellVal == '1') ? 'Yes' : 'No';
                            }
                            // Special formatting for coordinates: make clickable link to Google Maps
                            if ($col === 'project_coordinates' && trim((string)$cellVal) !== '') {
                              $coords = trim((string)$cellVal);
                              $link = 'https://maps.google.com/?q=' . rawurlencode($coords);
                              echo '<td data-col="' . htmlspecialchars($col) . '"><a href="' . htmlspecialchars($link) . '" target="_blank" rel="noopener noreferrer">' . htmlspecialchars($coords) . '</a></td>';
                            } else {
                              echo '<td data-col="' . htmlspecialchars($col) . '">' . htmlspecialchars($cellVal) . '</td>';
                            }
                          }
                        }
                      ?>
                      </tr>
                      <?php
                        // Render a contractor details row directly beneath the bid row.
                        $projKey = isset($r['dhss_project_number']) ? trim((string)$r['dhss_project_number']) : '';
                        $projKeyTrim = ltrim($projKey, '0');
                        if ($projKeyTrim === '') $projKeyTrim = '0';
                        $gcs = [];
                        if ($projKey !== '' && isset($gcByProject[$projKey])) $gcs = $gcByProject[$projKey];
                        else if ($projKeyTrim !== '' && isset($gcByProject[$projKeyTrim])) $gcs = $gcByProject[$projKeyTrim];
                        if (empty($gcs)) {
                          $gcs = fetch_gcs_for_project($conn, $projKey);
                        }
                        // Fallback: if no contractors found via project lookup, attempt to build details from the bid row itself
                        if (empty($gcs)) {
                          $fallback = [];
                          $name = '';
                          if (!empty($r['general_contractor_name'])) $name = $r['general_contractor_name'];
                          elseif (!empty($r['gc_name'])) $name = $r['gc_name'];
                          elseif (!empty($r['general_contractor'])) $name = $r['general_contractor'];
                          elseif (!empty($r['client_winner']) && is_numeric($r['client_winner']) && isset($gcMap[(int)$r['client_winner']])) $name = $gcMap[(int)$r['client_winner']];

                          $num = '';
                          if (!empty($r['general_contractor_number'])) $num = $r['general_contractor_number'];
                          elseif (!empty($r['gc_number'])) $num = $r['gc_number'];

                          $em = '';
                          if (!empty($r['general_contractor_email'])) $em = $r['general_contractor_email'];
                          elseif (!empty($r['gc_email'])) $em = $r['gc_email'];

                          $addr = '';
                          if (!empty($r['general_contractor_address'])) $addr = $r['general_contractor_address'];
                          elseif (!empty($r['gc_address'])) $addr = $r['gc_address'];

                          if ($name !== '' || $num !== '' || $em !== '' || $addr !== '') {
                            $fallback[] = [
                              'general_contractor_name' => $name,
                              'general_contractor_number' => $num,
                              'general_contractor_email' => $em,
                              'general_contractor_address' => $addr,
                            ];
                          }
                          if (!empty($fallback)) $gcs = $fallback;
                        }
                      ?>
                      <?php
                        // Render one contractor-detail row per contractor for this project
                        $parentId = isset($r['bid_id']) ? $r['bid_id'] : '';
                        foreach ($gcs as $g) {
                          // skip rendering the primary contractor in the details to avoid duplicate display
                          $skip = false;
                          if ($primaryGc !== null) {
                            if (isset($primaryGc['id']) && isset($g['id']) && (int)$primaryGc['id'] === (int)$g['id']) {
                              $skip = true;
                            } else {
                              // fallback comparison by normalized, case-insensitive name+number when IDs are not available
                              $gname = strtolower(trim((string)($g['general_contractor_name'] ?? $g['general_contractor'] ?? '')));
                              $gnum = strtolower(trim((string)($g['general_contractor_number'] ?? '')));
                              if ($primaryDisplayName !== '' && $gname !== '' && $primaryDisplayName === $gname) $skip = true;
                              if (!$skip && $primaryDisplayNumber !== '' && $gnum !== '' && $primaryDisplayNumber === $gnum) $skip = true;
                            }
                          }
                          if ($skip) continue;

                          echo '<tr class="gc-detail-row" data-parent-bid-id="' . htmlspecialchars($parentId) . '" style="background:rgba(249,250,251,0.6);font-size:12px;">';
                          foreach ($bidColumns as $col) {
                            if ($col === 'status') continue;
                            if ($col === 'dhss_project_number') {
                              // keep status and dhss cells empty for detail rows
                              echo '<td class="col-status" data-col="status"></td>';
                              echo '<td class="col-dhss" data-col="' . htmlspecialchars($col) . '"></td>';
                              continue;
                            }
                            // Determine if this is a GC cell - check if column exists in the $g array
                            $isGcCol = false;
                            foreach ($gcBlock as $gcField) {
                              if (strtolower($col) === strtolower($gcField)) {
                                $isGcCol = true;
                                break;
                              }
                            }
                            
                            if ($isGcCol) {
                              // Get value directly from the GC record (case-insensitive)
                              $lcCol = strtolower($col);
                              $gLower = array_change_key_case($g, CASE_LOWER);
                              $out = isset($gLower[$lcCol]) ? $gLower[$lcCol] : '';
                              if ($out === '') {
                                if ($lcCol === 'general_contractor_name' && isset($gLower['gc_name'])) $out = $gLower['gc_name'];
                                elseif ($lcCol === 'general_contractor_number' && isset($gLower['gc_number'])) $out = $gLower['gc_number'];
                                elseif ($lcCol === 'general_contractor_email' && isset($gLower['gc_email'])) $out = $gLower['gc_email'];
                                elseif ($lcCol === 'general_contractor_address' && isset($gLower['gc_address'])) $out = $gLower['gc_address'];
                                elseif ($lcCol === 'general_contractor' && isset($gLower['general_contractor_name'])) $out = $gLower['general_contractor_name'];
                              }
                              // Transform winner 0/1 to No/Yes
                              if ($lcCol === 'winner' && $out !== '') {
                                $out = ($out == '1') ? 'Yes' : 'No';
                              }
                              echo '<td data-col="' . htmlspecialchars($col) . '">' . htmlspecialchars($out) . '</td>';
                            } else {
                              echo '<td data-col="' . htmlspecialchars($col) . '"></td>';
                            }
                          }
                          echo '</tr>';
                        }
                      ?>
                    <?php } ?>
                  <?php } ?>
                </tbody>
              </table>
            </div>
            <div id="dhStabilizerTotalBar">
              <span id="dhStabilizerTotalLabel">Total</span>
              <span id="dhStabilizerTotalValue">$0</span>
            </div>

          </div>

          <!-- Manage Columns Modal -->
          <div id="manageColumnsModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);align-items:center;justify-content:center;z-index:5000;padding:20px;">
            <div style="background:#fff;border-radius:12px;padding:16px;max-width:640px;width:100%;box-shadow:0 8px 30px rgba(2,6,23,0.12);max-height:80vh;overflow:auto;">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                <div style="font-weight:800;color:#0f172a;font-size:16px;">Manage Columns</div>
                <button id="closeManageColumns" style="background:transparent;border:0;font-weight:700;cursor:pointer;">✕</button>
              </div>
              
              <div style="border:1px solid #e6edf0;border-radius:8px;padding:12px;background:#fbfdfe;">
                <ul id="manageColumnsList" style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px;">
                  <!-- items populated by JS -->
                </ul>
              </div>
              <div class="manage-columns-actions">
                <button type="button" id="resetColumnsBtn" class="mc-btn mc-btn-ghost">Reset</button>
                <button type="button" id="cancelColumnsBtn" class="mc-btn mc-btn-ghost">Cancel</button>
                <button type="button" id="saveColumnsBtn" class="mc-btn mc-btn-primary">Save</button>
              </div>
            </div>
          </div>

          <!-- Edit Bid Modal -->
          <div id="editBidModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);align-items:center;justify-content:center;z-index:10000;padding:0;overflow-y:auto;">
            <div style="background:#fff;border-radius:12px;padding:16px;max-width:95vw;width:95vw;max-height:92vh;height:92vh;box-shadow:0 8px 30px rgba(2,6,23,0.12);overflow-y:auto;margin:16px;">
              <form id="editBidForm" style="display:block;">
                <input type="hidden" id="editBidId" name="bid_id" />
                <!-- general_contractor_id removed: GC info stored in general_contractor table only -->
                <div style="margin-bottom:12px;text-align:center;">
                  <select id="editStatus" name="status" style="min-width:90px;padding:6px 36px 6px 6px;border:0;background:transparent;appearance:none;-webkit-appearance:none;-moz-appearance:none;color:#374151;font-weight:600;background-image:url('data:image/svg+xml;utf8,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' width=\'16\' height=\'16\'%3E%3Cpath fill=\'currentColor\' d=\'M7 10l5 5 5-5z\'/%3E%3C/svg%3E');background-repeat:no-repeat;background-position:right 10px center;background-size:16px;">
                    <option value="won" style="color:#10b981;">won</option>
                    <option value="lost" style="color:#ef4444;">lost</option>
                    <option value="bidding" style="color:#1e40af;">bidding</option>
                    <option value="pending" selected style="color:#334155;">pending</option>
                    <option value="didn't bid" style="color:#f97316;">didn't bid</option>
                    <option value="completed" style="color:#0f172a;">completed</option>
                  </select>
                </div>


                <div class="modal-top" style="grid-template-columns:1fr 2fr 1fr;">
                  <div style="display:flex;flex-direction:column;">
                    <label style="font-weight:600;color:#475569;margin-bottom:6px;">DHSS Project #</label>
                    <input type="text" id="editDhssProjectNumber" name="dhss_project_number" data-col="dhss_project_number" style="padding:10px;border:1px solid #cbd5e1;border-radius:6px;" />
                  </div>
                  <div style="display:flex;flex-direction:column;">
                    <label style="font-weight:600;color:#475569;margin-bottom:6px;">Project Name</label>
                    <input type="text" id="editProjectName" name="project_name" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:6px;" />
                  </div>
                  <div style="display:flex;flex-direction:column;">
                    <label style="font-weight:600;color:#475569;margin-bottom:6px;">Bid Date</label>
                    <input type="date" id="editBidDate" name="bid_date" data-col="bid_date" style="padding:10px;border:1px solid #cbd5e1;border-radius:6px;" />
                  </div>
                </div>

                <?php
                  // Partition columns into logical modal subsections
                  $locFields = [];
                  $gcFields = [];
                  $specFields = [];
                  $otherFields = [];
                  foreach ($bidColumns as $col) {
                    if ($col === 'project_name' || $col === 'status') continue;
                    if ($col === 'dhss_project_number' || $col === 'bid_date') continue;
                    $lc = strtolower($col);

                    if (strpos($lc, 'project_city') !== false || strpos($lc, 'project_county') !== false || strpos($lc, 'project_state') !== false) {
                      $locFields[] = $col;
                      continue;
                    }
                    if (strpos($lc, 'gc') !== false || strpos($lc, 'general_contractor') !== false) {
                      $gcFields[] = $col;
                      continue;
                    }
                    // Exclude explicit "total price" fields from Project Specifications
                    if (preg_match('/total.*price|total_price/i', $lc)) {
                      // put total price into other fields instead of specs
                      $otherFields[] = $col;
                      continue;
                    }
                    // Move Client Win Price into Additional Information (not Project Specifications)
                    if ($lc === 'client_win_price') {
                      $otherFields[] = $col;
                      continue;
                    }
                    if (preg_match('/material|material_type|price/i', $lc)) {
                      $specFields[] = $col;
                      continue;
                    }
                    if (strpos($lc, 'dhss_project_number') !== false || strpos($lc, 'project_') === 0 || strpos($lc, 'bid_date') !== false || preg_match('/square|ton|dimension|area|spec/i', $lc)) {
                      $specFields[] = $col;
                      continue;
                    }
                    $otherFields[] = $col;
                  }
                ?>


                <div class="modal-section collapsed" id="section-location">
                  <div class="header" role="button" aria-expanded="false">
                    <h4>Project Location</h4>
                    <div style="display:flex;align-items:center;gap:10px;">
                      <div class="toggle"><span class="chev">▾</span><span>collapse</span></div>
                    </div>
                  </div>
                  <div class="section-content">
                    <?php if (!empty($hasProjectAddress)) { ?>
                      <div class="field" style="grid-column:1/-1;">
                        <label>Project Address</label>
                        <input type="text" data-col="project_address" name="project_address" id="edit_project_address" />
                      </div>
                    <?php } ?>
                    <?php foreach ($locFields as $col) {
                      if ($col === 'project_city') { $label = 'Project City'; }
                      elseif ($col === 'project_county') { $label = 'Project County'; }
                      elseif ($col === 'project_state') { $label = 'Project State'; }
                      elseif ($col === 'dh_stabilizer_price') { $label = 'DH Stabilizer Price'; }
                      elseif ($col === 'dhss_project_number') { $label = 'DHSS Project #'; }
                      else { $label = ucwords(str_replace('_',' ',$col)); }
                    ?>
                      <div class="field">
                        <label><?php echo htmlspecialchars($label); ?></label>
                        <input type="text" data-col="<?php echo htmlspecialchars($col); ?>" name="<?php echo htmlspecialchars($col); ?>" />
                      </div>
                    <?php } ?>
                      <div class="field">
                        <label>Project Coordinates</label>
                        <input type="text" data-col="project_coordinates" name="project_coordinates" id="edit_project_coordinates" />
                      </div>
                  </div>
                </div>

                <div class="modal-section collapsed" id="section-gc">
                  <div class="header" role="button" aria-expanded="false">
                    <h4>General Contractor</h4>
                    <div style="display:flex;align-items:center;gap:10px;">
                      <button type="button" id="editGcToggleBtn" class="add-gc-btn" style="background:#fff;border:1px solid #cbd5e1;">Edit contractor info</button>
                      <button type="button" id="addGcBtn" class="add-gc-btn">+ Add contractor</button>
                      <div class="toggle"><span class="chev">▾</span><span>collapse</span></div>
                    </div>
                  </div>
                  <div class="section-content">
                    <!-- existing contractor selector removed per request -->
                    <div style="margin-bottom:8px;">
                      <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Client Winner</label>
                      <select id="editClientWinner" data-col="client_winner" name="client_winner" style="padding:8px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;width:100%;max-width:360px;">
                        <option value="">--</option>
                      </select>
                    </div>
                    <!-- Top GC quick-edit inputs removed; use the list below and the modal Save button instead -->
                    <div id="newGcContainer" style="grid-column:1/-1;display:flex;flex-direction:column;gap:8px;margin-top:8px;"></div>
                    <div id="gcTableList" style="grid-column:1/-1;margin-top:12px;max-height:220px;overflow:auto;border-top:1px solid #e6edf0;padding-top:8px;">
                      <!-- populated dynamically with contractors for this project -->
                    </div>
                  </div>
                </div>

                <div class="modal-section collapsed" id="section-specs">
                  <div class="header" role="button" aria-expanded="false">
                    <h4>Project Specifications</h4>
                    <div class="toggle"><span class="chev">▾</span><span>collapse</span></div>
                  </div>
                  <div class="section-content">
                    <?php foreach ($specFields as $col) {
                      if ($col === 'gc_name') { $label = 'General Contractor Name'; }
                      elseif ($col === 'gc_number') { $label = 'General Contractor Number'; }
                      elseif ($col === 'dh_stabilizer_price') { $label = 'DH Stabilizer Price'; }
                      elseif (strpos(strtolower($col),'gc') !== false || $col === 'general_contractor') { $label = 'General Contractor'; }
                      elseif ($col === 'dhss_project_number') { $label = 'DHSS Project #'; }
                      else { $label = ucwords(str_replace('_',' ',$col)); }
                      $isDate = preg_match('/date/i', $col);
                    ?>
                      <div class="field">
                        <label><?php echo htmlspecialchars($label); ?></label>
                        <input type="<?php echo ($isDate ? 'date' : 'text'); ?>" data-col="<?php echo htmlspecialchars($col); ?>" name="<?php echo htmlspecialchars($col); ?>" />
                      </div>
                    <?php } ?>
                  </div>
                </div>

                <div class="modal-section collapsed" id="section-addl">
                  <div class="header" role="button" aria-expanded="false">
                    <h4>Additional Information</h4>
                    <div class="toggle"><span class="chev">▾</span><span>collapse</span></div>
                  </div>
                  <div class="section-content">
                    <?php foreach ($otherFields as $col) {
                      if ($col === 'notes') continue;
                      // avoid duplicate Client Winner select in Additional Information (it lives under General Contractor section)
                      if ($col === 'client_winner') continue;
                      // hide fields duplicated in the General Contractor section
                      $lcOther = strtolower($col);
                      if (in_array($lcOther, ['client_win_price', 'is_union', 'winner'], true)) continue;
                      if ($col === 'gc_name') { $label = 'General Contractor Name'; }
                      elseif ($col === 'gc_number') { $label = 'General Contractor Number'; }
                      elseif ($col === 'dh_stabilizer_price') { $label = 'DH Stabilizer Price'; }
                      elseif (strpos(strtolower($col),'gc') !== false || $col === 'general_contractor') { $label = 'General Contractor'; }
                      elseif ($col === 'dhss_project_number') { $label = 'DHSS Project #'; }
                      else { $label = ucwords(str_replace('_',' ',$col)); }

                      // Render a custom UI for some specific columns
                      if ($col === 'reason') {
                        // Use static list of reasons provided by user
                        $reasonOpts = [
                          'CANCELLED STABILIZATION',
                          'CONTRACTOR WAS HIGH',
                          "DON'T KNOW GC",
                          'HIGH',
                          'DID NOT BID',
                          'DID NOT BID (UNION)',
                          'PROJECT DIDNOT GO',
                          'DID IT THEMSELVES',
                          'GOING TO REBID',
                          'NOTHING TO BID'
                        ];
                        ?>
                        <div class="field">
                          <label><?php echo htmlspecialchars($label); ?></label>
                          <select class="reason-select" data-col="reason" name="reason" id="editReasonSelect" style="padding:8px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;width:100%;box-sizing:border-box;">
                            <option value=""></option>
                            <?php foreach ($reasonOpts as $rOpt): ?>
                              <option value="<?php echo htmlspecialchars($rOpt); ?>"><?php echo htmlspecialchars($rOpt); ?></option>
                            <?php endforeach; ?>
                            <option value="Other">Other</option>
                          </select>
                          <input type="text" data-col="reason_other" name="reason_other" id="editReasonOther" placeholder="Specify other reason" style="display:none;margin-top:8px;padding:8px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;width:100%;box-sizing:border-box;" autocomplete="off" />
                        </div>
                        <?php
                      } else {
                        // Make award_date a date selector
                        $inputType = ($col === 'award_date') ? 'date' : 'text';
                        ?>
                        <div class="field">
                          <label><?php echo htmlspecialchars($label); ?></label>
                          <input type="<?php echo $inputType; ?>" data-col="<?php echo htmlspecialchars($col); ?>" name="<?php echo htmlspecialchars($col); ?>" />
                        </div>
                        <?php
                      }
                    } ?>
                  </div>
                </div>


                <?php if (in_array('notes', $bidColumns, true)) { ?>
                  <div style="margin-top:12px;">
                    <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Notes</label>
                    <textarea id="editNotes" name="notes" data-col="notes" style="width:100%;min-height:120px;padding:10px;border:1px solid #cbd5e1;border-radius:6px;"></textarea>
                  </div>
                <?php } ?>



                <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:12px;">
                  <button type="button" id="closeEditBid" style="background:#fff;border:1px solid #e6edf0;color:#0f172a;padding:10px 14px;border-radius:8px;font-weight:600;cursor:pointer;">Close</button>
                  <button type="button" id="deleteBidBtn" style="background:#fee2e2;border:1px solid rgba(239,68,68,0.12);color:#7f1d1d;padding:10px 14px;border-radius:8px;font-weight:700;cursor:pointer;">Delete</button>
                  <button type="submit" id="saveEditBid" style="background:#10b981;border:none;color:#fff;padding:10px 16px;border-radius:8px;font-weight:700;cursor:pointer;">Save</button>
                </div>
              </form>
            </div>
          </div>

          <!-- Add Project Modal -->
          <div id="addProjectModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);align-items:center;justify-content:center;z-index:4000;padding:20px;overflow-y:auto;">
            <div style="background:#fff;border-radius:12px;padding:20px;max-width:520px;width:100%;box-shadow:0 8px 30px rgba(2,6,23,0.12);max-height:90vh;overflow-y:auto;">
              <form id="addProjectForm" style="display:grid;gap:12px;">
                <div style="display:flex;justify-content:flex-start;align-items:center;">
                  <div style="font-size:18px;font-weight:700;color:#0f172a;">Add new Project</div>
                </div>
                <div>
                  <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">DHSS Project Number</label>
                  <input type="text" id="dhssProjectNumber" name="dhss_project_number" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:6px;" />
                </div>
                <div>
                  <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Project Name</label>
                  <input type="text" id="projectName" name="project_name" required style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:6px;" />
                </div>
                <div>
                  <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Bid Date</label>
                  <input type="date" id="bidDate" name="bid_date" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:6px;" />
                </div>
                <hr />
                <?php if (!empty($hasProjectAddress)) { ?>
                <div>
                  <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Project Address</label>
                  <input type="text" id="projectAddress" name="project_address" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;" />
                </div>
                <?php } ?>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-top:10px;">
                  <div>
                    <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Project City</label>
                    <input type="text" id="projectCity" name="project_city" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;" />
                  </div>
                  <div>
                    <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Project County</label>
                    <input type="text" id="projectCounty" name="project_county" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;" />
                  </div>
                  <div>
                    <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Project State</label>
                    <input type="text" id="projectState" name="project_state" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;" />
                  </div>
                </div>
                <div style="margin-top:10px;">
                  <label style="font-weight:600;color:#475569;display:block;margin-bottom:6px;">Project Coordinates</label>
                  <input type="text" id="projectCoordinates" name="project_coordinates" placeholder="e.g. 41.0998,-80.6495" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;" />
                </div>
                <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:6px;">
                  <button type="button" id="cancelAddProject" class="btn">Cancel</button>
                  <button type="submit" id="confirmAddProject" class="btn btn-primary">Create Project</button>
                </div>
              </form>
            </div>
          </div>

          <!-- Email Settings Modal -->
          <div id="emailSettingsModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);align-items:center;justify-content:center;z-index:4600;padding:20px;">
            <div style="background:#fff;border-radius:12px;padding:16px;max-width:520px;width:100%;box-shadow:0 8px 30px rgba(2,6,23,0.12);max-height:90vh;overflow-y:auto;">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                <div style="font-weight:800;color:#0f172a;font-size:16px;">Email Notifications</div>
                <button id="closeEmailSettings" style="background:transparent;border:0;font-weight:700;cursor:pointer;">✕</button>
              </div>
              <div id="emailToggleRow" style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px;padding:8px 10px;border:1px solid #e6edf0;border-radius:8px;background:#f8fafc;">
                <div id="emailToggleText" style="font-weight:700;color:#0f172a;">Turn on</div>
                <button type="button" id="emailToggleBtn" style="background:#10b981;border:none;color:#fff;padding:6px 12px;border-radius:999px;font-weight:700;cursor:pointer;">Turn On</button>
              </div>
              <div id="emailSettingsContent" style="padding:8px;border:1px solid #e6edf0;border-radius:8px;background:#fbfdfe;">
                <p style="margin:0 0 8px 0;color:#475569;">Enable daily bid updates: receive a compact 6-day summary email every day.</p>
                <div style="display:flex;flex-direction:column;gap:10px;padding-top:6px;">
                  <label style="display:flex;align-items:center;gap:8px;color:#0f172a;">
                    <input id="dailyNotificationCheckbox" type="checkbox" checked style="width:16px;height:16px;" />
                    <span style="font-weight:400;color:#0f172a;">Enable daily bid updates and reminders</span>
                  </label>
                  <label style="display:flex;align-items:center;gap:8px;color:#0f172a;">
                    <input id="winNotificationCheckbox" type="checkbox" checked style="width:16px;height:16px;" />
                    <span style="font-weight:400;color:#0f172a;">Enable project win notification (send when a bid is marked won)</span>
                  </label>
                </div>
              </div>
              <div id="emailSettingsActions" style="display:flex;justify-content:flex-end;gap:10px;margin-top:12px;">
                <button type="button" id="cancelEmailSettings" style="background:#fff;border:1px solid #e6edf0;color:#0f172a;padding:8px 12px;border-radius:8px;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="button" id="saveEmailSettings" style="background:#10b981;border:none;color:#fff;padding:8px 12px;border-radius:8px;font-weight:700;cursor:pointer;">Save</button>
              </div>
            </div>
          </div>

          <!-- Print Modal (full viewport) -->
          <div id="printModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);align-items:stretch;justify-content:stretch;z-index:4700;padding:0;">
            <div style="position:fixed;inset:0;background:#fff;border-radius:0;padding:12px;box-shadow:none;overflow:hidden;display:flex;gap:12px;font-size:70%;box-sizing:border-box;width:100vw;height:100vh;">
              <div style="flex:0 0 320px;overflow:auto;padding:16px;max-width:360px;">
                <div style="font-weight:800;color:#0f172a;font-size:16px;margin-bottom:8px;">Print Options</div>
                <div style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">
                  <label style="font-weight:700;color:#0f172a;">Status</label>
                  <select id="printStatus" style="padding:6px;border-radius:8px;border:1px solid #e6edf0;">
                    <option value="all">All</option>
                    <option value="won">Won</option>
                    <option value="lost">Lost</option>
                    <option value="bidding">Bidding</option>
                    <option value="pending">Pending</option>
                    <option value="completed">Completed</option>
                    <option value="didntbid">Didn't Bid</option>
                  </select>
                </div>
                <div style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">
                  <label style="font-weight:700;color:#0f172a;">DHSS Project#</label>
                  <select id="printYear" style="padding:6px;border-radius:8px;border:1px solid #e6edf0;"></select>
                </div>
                <div style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">
                  <label style="font-weight:700;color:#0f172a;">Order By</label>
                  <select id="printOrder" style="padding:6px;border-radius:8px;border:1px solid #e6edf0;min-width:160px;">
                    <option value="grouped">Default</option>
                    <option value="date_asc">Bid Date: Low → High</option>
                    <option value="projectnum_asc">Project #: Low → High</option>
                  </select>
                </div>

                <div style="margin-top:12px;font-weight:800;color:#0f172a;margin-bottom:8px;">Columns</div>
                <div id="printColumnsList" style="display:grid;grid-template-columns:1fr;gap:6px;max-height:360px;overflow:auto;padding-right:6px;border:1px solid #eef2f7;border-radius:6px;padding:8px;background:#fbfdfe;"></div>
                <div style="display:flex;justify-content:space-between;gap:8px;margin-top:12px;">
                  <button id="printCancel" class="btn" style="background:#fff;border:1px solid #e6edf0;padding:8px 12px;border-radius:8px;font-weight:700;">Cancel</button>
                  <button id="printConfirm" class="btn" style="background:#10b981;border:none;color:#fff;padding:8px 12px;border-radius:8px;font-weight:700;">Print</button>
                </div>
              </div>
              <div style="flex:1 1 auto;overflow:auto;border-left:1px solid #e6edf0;padding-left:12px;padding-right:12px;">
                <div style="font-weight:800;color:#0f172a;margin-bottom:8px;">Preview</div>
                <div id="printPreview" style="border:1px solid #e6edf0;border-radius:6px;overflow:auto;padding:8px;min-height:320px;background:#fff;"></div>
              </div>
            </div>
          </div>

          <!-- Toast notification -->
          <div id="projectToast" role="status" aria-live="polite">
            <div class="msg"></div>
            <button class="close" aria-label="Dismiss">×</button>
          </div>


<?php
portal_end();
 
