<?php
/**
 * Air Filters — per-equipment filter reference sheet with life-remaining
 * indicators and a change-filter workflow.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../catalog_lib.php';

$equipments = [];
$equipErr = null;
try {
    $eq = $conn->query("SELECT equipment_id, COALESCE(dhss_equipment_number, '') AS number, COALESCE(type, '') AS type, COALESCE(current_hours,0) AS current_hours FROM equipments ORDER BY equipment_id ASC");
    if ($eq) {
        while ($row = $eq->fetch_assoc()) {
            $equipments[] = $row;
        }
        $eq->free();
    } else {
        $equipErr = $conn->error;
    }
} catch (Throwable $th) {
    $equipErr = $th->getMessage();
}

function ensure_filter_life_column($conn) {
    static $ensured = false;
    if ($ensured) {
        return;
    }
    try {
        $check = $conn->query("SHOW COLUMNS FROM filter_info LIKE 'filter_life'");
        $hasColumn = $check && $check->num_rows > 0;
        if ($check) {
            $check->close();
        }
        if (!$hasColumn) {
            $conn->query("ALTER TABLE filter_info ADD COLUMN filter_life DECIMAL(10,1) NULL AFTER hours");
        }
        $ensured = true;
    } catch (Throwable $e) {
        error_log('[airfilters] Unable to ensure filter_life column: ' . $e->getMessage());
    }
}

function ensure_filter_hours_column($conn) {
    static $ensuredHours = false;
    if ($ensuredHours) {
        return;
    }
    try {
        $check = $conn->query("SHOW COLUMNS FROM filter_info LIKE 'filter_hours'");
        $hasColumn = $check && $check->num_rows > 0;
        if ($check) {
            $check->close();
        }
        if (!$hasColumn) {
            $conn->query("ALTER TABLE filter_info ADD COLUMN filter_hours DECIMAL(10,1) NULL AFTER filter_life");
        }
        $ensuredHours = true;
    } catch (Throwable $e) {
        error_log('[airfilters] Unable to ensure filter_hours column: ' . $e->getMessage());
    }
}

function ensure_make_and_part_columns($conn) {
    static $ensured = false;
    if ($ensured) return;
    try {
        // check existing columns
        $cols = [];
        $res = $conn->query("SHOW COLUMNS FROM filter_info");
        if ($res) {
            while ($r = $res->fetch_assoc()) { $cols[$r['Field']] = true; }
            $res->free();
        }

        // If legacy `make` exists but `make_1` does not, rename it to `make_1`.
        if (empty($cols['make_1'])) {
            if (!empty($cols['make'])) {
                $conn->query("ALTER TABLE filter_info CHANGE `make` `make_1` VARCHAR(255) NULL");
                $cols['make_1'] = true;
                unset($cols['make']);
            } else {
                // add make_1 if missing
                $conn->query("ALTER TABLE filter_info ADD COLUMN make_1 VARCHAR(255) NULL AFTER part_number");
                $cols['make_1'] = true;
            }
        }

        // If legacy `part_number` exists but `part_number_1` does not, rename it to `part_number_1`.
        if (empty($cols['part_number_1'])) {
            if (!empty($cols['part_number'])) {
                $conn->query("ALTER TABLE filter_info CHANGE `part_number` `part_number_1` VARCHAR(255) NULL");
                $cols['part_number_1'] = true;
                unset($cols['part_number']);
            } else {
                $conn->query("ALTER TABLE filter_info ADD COLUMN part_number_1 VARCHAR(255) NULL AFTER make_1");
                $cols['part_number_1'] = true;
            }
        }

        // Ensure second set of columns exist
        if (empty($cols['make_2'])) {
            $conn->query("ALTER TABLE filter_info ADD COLUMN make_2 VARCHAR(255) NULL AFTER make_1");
            $cols['make_2'] = true;
        }
        if (empty($cols['part_number_2'])) {
            $conn->query("ALTER TABLE filter_info ADD COLUMN part_number_2 VARCHAR(255) NULL AFTER part_number_1");
            $cols['part_number_2'] = true;
        }
    } catch (Throwable $e) {
        error_log('[airfilters] Unable to ensure make/part columns: ' . $e->getMessage());
    }
    $ensured = true;
}

ensure_make_and_part_columns(db());

ensure_filter_life_column(db());
ensure_filter_hours_column(db());
// The shared catalog (catalog_lib.php): filters are saved once and linked to trucks.
$catalogReady = false;
try { $catalogReady = eqc_ensure($conn) && eqc_has_column($conn, 'filter_info', 'item_id'); } catch (Throwable $e) { error_log('[airfilters] catalog: ' . $e->getMessage()); }
$catalogItemIds = [];

$filtersByEquip = [];
$filterNames = [];
try {
    $sql = "SELECT filter_id, equipment_id, filter_name, filter_date, hours, filter_life,
                COALESCE(part_number_1, '') AS part_number_1,
                COALESCE(make_1, '') AS make_1,
                COALESCE(make_2, '') AS make_2,
                COALESCE(part_number_2, '') AS part_number_2,
                filter_hours" . ($catalogReady ? ', item_id' : ', NULL AS item_id') . "
            FROM filter_info ORDER BY equipment_id ASC, filter_name ASC";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $eid = (int)($row['equipment_id'] ?? 0);
            if (!isset($filtersByEquip[$eid])) {
                $filtersByEquip[$eid] = [];
            }
            $filtersByEquip[$eid][] = [
                'filter_id' => (int)($row['filter_id'] ?? 0),
                'equipment_id' => $eid,
                'filter_name' => $row['filter_name'] ?? '',
                'filter_date' => $row['filter_date'] ?? null,
                'hours' => $row['hours'],
                'filter_life' => $row['filter_life'],
                'part_number_1' => $row['part_number_1'] ?? '',
                'make_1' => $row['make_1'] ?? '',
                'make_2' => $row['make_2'] ?? '',
                'part_number_2' => $row['part_number_2'] ?? '',
                'filter_hours' => $row['filter_hours'] ?? null,
                'item_id' => $row['item_id'] !== null ? (int)$row['item_id'] : null,
            ];
            if ($row['item_id'] !== null) $catalogItemIds[] = (int)$row['item_id'];
            if (!empty($row['filter_name'])) {
                $filterNames[] = $row['filter_name'];
            }
        }
        $res->free();
    }
} catch (Throwable $th) {
    error_log('[airfilters] Unable to fetch filters: ' . $th->getMessage());
}

$filterNames = array_values(array_unique($filterNames));

portal_start(__DIR__, [
    'title' => 'Air Filters',
    'css'   => ['airfilters.css', '../catalog-field.css'],
    'js'    => ['../catalog-field.js', 'airfilters.js'],
    'page_data' => [
        'equipments'      => $equipments,
        'filtersByEquip'  => $filtersByEquip,
        'filterNames'     => $filterNames,
        'catalogItems'    => (object)($catalogReady ? eqc_items_for_page($conn, $catalogItemIds) : []),
        'isAdmin'         => can_edit_page('equipments'),
        'currentUserName' => $_SESSION['name'] ?? '',
    ],
]);
?>
                    <div class="panel-wrapper">
                        <div class="equipment-back-btn-wrapper equipment-back-btn-wrapper--top-left" style="text-align:left;">
                            <a id="backBtn" href="../view.php" class="equipment-back-btn"><span>Back ← </span></a>
                        </div>
                    </div>
                    <div class="oil-page-heading" aria-hidden="true">
                        <h1 id="equipmentHeading"></h1>
                        <div class="subtitle" id="equipmentSubtitle">Air Filter Reference Sheet</div>
                    </div>
                    <div class="panel-wrapper">
                        <div class="oil-status-panel" id="filtersPanel">
                            <div id="filterAlerts" style="margin-bottom:10px;"></div>
                            <div style="display:flex;justify-content:flex-end;align-items:center;margin-bottom:8px;gap:8px;">
                                <button id="showAddFilterBtn" type="button" class="admin-only">Add Filter</button>
                                <button id="changeFilterBtn" type="button" class="admin-only">Change Air Filter</button>
                            </div>
                            <div id="filtersContainer">
                                <table id="filtersTable">
                                    <thead>
                                        <tr>
                                            <th>Filter</th>
                                            <th>Make-1</th>
                                            <th>Part Number -1</th>
                                            <th>Make-2</th>
                                            <th>Part Number -2</th>
                                            <th>Last Changed</th>
                                            <th>Last reset hour</th>
                                            <th>Current Hours</th>
                                            <th>Filter Life</th>
                                            <th>Condition</th>
                                        </tr>
                                    </thead>
                                    <tbody id="filtersTbody">
                                        <tr><td colspan="8" style="color:#64748b">Select an equipment below to view filters.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div id="selectedInfo" class="selected-info outside-info" aria-live="polite"></div>
                        <div id="addFilterModal" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1200;">
                            <div class="airfilters-dialog">
                                <h3 class="airfilters-title">Add Filter</h3>
                                <div class="airfilters-row-2">
                                    <input list="existingFiltersList" id="filterNameInput" name="filter_name" placeholder="Filter name" class="airfilters-field-3">
                                    <datalist id="existingFiltersList"></datalist>
                                    <div class="airfilters-row-3" id="addFilterCatalog" data-catalog-group data-catalog-kind="filter">
                                        <input id="makeInput1" name="make_1" placeholder="Make-1" class="airfilters-field" data-catalog="brand">
                                        <input id="partNumberInput1" name="part_number_1" placeholder="Part Number -1" class="airfilters-field" data-catalog="part_number">
                                        <input id="makeInput2" name="make_2" placeholder="Make-2" class="airfilters-field" data-catalog="alt_brand">
                                        <input id="partNumberInput2" name="part_number_2" placeholder="Part Number -2" class="airfilters-field" data-catalog="alt_part_number">
                                        <input id="filterLifeInput" name="filter_life" placeholder="Filter Life (hours)" class="airfilters-field">
                                    </div>
                                    <div class="airfilters-row-4">
                                        <button id="submitAddFilter" type="button" class="btn" style="padding:8px 12px;border-radius:8px;background:#2563eb;color:#fff;border:none;">Save</button>
                                        <button id="cancelAddFilter" type="button" class="btn btn-ghost airfilters-btn">Cancel</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="editFilterModal" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1200;">
                            <div class="airfilters-dialog">
                                <h3 class="airfilters-title">Edit Filter</h3>
                                <input type="hidden" id="editFilterId">
                                <div class="airfilters-row-2">
                                    <input id="editFilterName" placeholder="Filter name" list="existingFiltersList" class="airfilters-field-3">
                                        <div class="airfilters-row-3" id="editFilterCatalog" data-catalog-group data-catalog-kind="filter">
                                        <input id="editMake1" placeholder="Make-1" class="airfilters-field" data-catalog="brand">
                                        <input id="editPartNumber1" placeholder="Part Number -1" class="airfilters-field" data-catalog="part_number">
                                        <input id="editMake2" placeholder="Make-2" class="airfilters-field" data-catalog="alt_brand">
                                        <input id="editPartNumber2" placeholder="Part Number -2" class="airfilters-field" data-catalog="alt_part_number">
                                        <input id="editFilterLife" placeholder="Filter Life (hours)" class="airfilters-field">
                                    </div>
                                    <div class="airfilters-row-4">
                                        <button id="submitEditFilter" type="button" class="btn" style="padding:8px 12px;border-radius:8px;background:#2563eb;color:#fff;border:none;">Save</button>
                                        <button id="deleteFilterBtn" type="button" class="parts-delete-btn" style="background:#ef4444;color:#fff;border:none;padding:8px 12px;border-radius:8px;">Delete</button>
                                        <button id="cancelEditFilter" type="button" class="btn btn-ghost airfilters-btn">Cancel</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Change Air Filter Modal -->
                        <div id="changeFilterModal" class="admin-only" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:1300;">
                            <div class="airfilters-dialog">
                                <h3 id="changeFilterTitle" class="airfilters-title">Change Air Filter</h3>
                                <div style="margin-bottom:10px;font-size:13px;color:#4b5563;">
                                    Equipment #: <span id="changeFilterEquipmentLabel" style="font-weight:700;color:#0f172a;"></span>
                                </div>
                                <div style="display:flex;flex-direction:column;gap:10px;">
                                    <div class="airfilters-row">
                                        <div class="airfilters-box">
                                            <label for="changeFilterSelect" class="airfilters-label">Filter</label>
                                            <select id="changeFilterSelect" style="width:100%;padding:8px 10px;border-radius:6px;border:1px solid #e5e7eb;background:#f9fafb;"></select>
                                        </div>
                                        <div class="airfilters-box">
                                            <label for="changeFilterMakeInput" class="airfilters-label">Make</label>
                                            <input id="changeFilterMakeInput" type="text" class="airfilters-field-2" />
                                        </div>
                                        <div class="airfilters-box">
                                            <label for="changeFilterPartInput" class="airfilters-label">Part Number</label>
                                            <input id="changeFilterPartInput" type="text" class="airfilters-field-2" />
                                        </div>
                                    </div>
                                    <div class="airfilters-row">
                                        <div class="airfilters-box">
                                            <label for="changeFilterDateInput" class="airfilters-label">Change Date</label>
                                            <input id="changeFilterDateInput" type="date" class="airfilters-field-2" />
                                        </div>
                                        <div class="airfilters-box">
                                            <label for="changeFilterHoursInput" class="airfilters-label">Equipment hour</label>
                                            <input id="changeFilterHoursInput" type="number" step="0.1" class="airfilters-field-2" />
                                        </div>
                                    </div>
                                    <div class="airfilters-row">
                                        <div style="flex:1 1 260px;">
                                            <label for="changeFilterByInput" class="airfilters-label">Changed by</label>
                                            <input id="changeFilterByInput" type="text" class="airfilters-field-2" />
                                        </div>
                                    </div>
                                    <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:8px;">
                                        <button id="changeFilterSaveBtn" type="button" class="btn admin-only" style="padding:8px 14px;border-radius:8px;background:#2563eb;color:#fff;border:none;">Save</button>
                                        <button id="changeFilterCancelBtn" type="button" class="btn btn-ghost" style="padding:8px 14px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;">Cancel</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div id="equipmentRibbon" style="position:fixed;left:50%;transform:translateX(-50%);bottom:18px;z-index:999;background:rgba(255,255,255,0.96);padding:8px 12px;border-radius:999px;box-shadow:0 6px 20px rgba(2,6,23,0.08);display:flex;gap:8px;align-items:center;max-width:95%;overflow:auto;"></div>
<?php
portal_end();