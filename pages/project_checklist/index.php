<?php
/**
 * Project Checklist — project tracker grid with per-cell editing.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

// Get saved checklist filter
$savedFilterRow = db_row('SELECT checklist_status_filter FROM users WHERE email = ? LIMIT 1', [current_email()]);
$savedFilter = $savedFilterRow['checklist_status_filter'] ?? null;

$canEditProjectChecklist = can_edit_page('project_checklist');

// Detect whether Projects table has a Status column (avoid fatal if not)
$has_status = db_column_exists('Projects', 'Status');

// Base path for client-side API calls, derived the same way the original did.
$appBase = rtrim(str_replace('/pages/project_checklist/', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');

portal_start(__DIR__, [
    'title' => 'Project Checklist',
    'css'   => ['/assets/css/project-checklist.css'],
    'page_data' => [
        'appBase'                => $appBase,
        'canEditProjectChecklist' => !empty($canEditProjectChecklist),
    ],
]);
?>
            <div class="toolbar" style="display:flex;align-items:center;margin-bottom:0px;gap:12px;position:sticky;top:0;z-index:100;background:#ffffff;padding:10px;box-shadow:0 2px 8px rgba(2,6,23,0.04);">
            <div class="toolbar-left" style="flex:0 0 auto;display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
              <?php if ($canEditProjectChecklist) { ?>
                <button id="addProjectBtn" class="btn btn-primary">New Project</button>
              <?php } ?>
              <div id="projectSummaryTab" class="project-summary-tab" aria-live="polite">
                <div class="summary-header-line">Project: <span id="summaryProjectName" class="project-name-text">—</span></div>
                <div class="summary-divider" role="presentation"></div>
                <div class="summary-stats-line"><span id="summaryCounts">0/0</span> remaining | <span id="summaryPct">0%</span> completed</div>
                <div class="summary-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="Completion progress">
                  <span id="summaryBar"></span>
                </div>
              </div>
            </div>
            <!-- Centered controls (Save/Cancel + Filter inside a controlled centered area) -->
            <div style="position:absolute;left:50%;transform:translateX(-50%);display:flex;gap:12px;align-items:center;">
              <?php if ($canEditProjectChecklist) { ?>
                <button id="toggleEditBtn" class="btn btn-success" title="Enable editing" style="margin-left:8px;opacity:1">Edit</button>
                <button id="cancelChangesBtn" class="btn btn-secondary" disabled style="margin-left:6px;opacity:0.6">Cancel</button>
              <?php } ?>
              <div class="filter-dropdown" style="margin-left:12px;">
                <button id="filterBtn" class="filter-btn">Filter ▾</button>
                <div id="filterMenu" class="filter-menu" aria-hidden="true">
                  <div class="filter-option" data-status="">All Projects</div>
                  <div class="filter-option" data-status="Completed">Completed Projects</div>
                  <div class="filter-option" data-status="Cancelled">Cancelled Projects</div>
                  <div class="filter-option" data-status="Ongoing">On going Projects</div>
                </div>
              </div>
            </div>
            <div style="margin-left:auto;display:flex;align-items:center;gap:8px;">
              <?php if ($role === 'admin' || $role === 'developer') { ?>
                <button id="fieldAssignBtn" class="btn btn-secondary">Field Assignment</button>
              <?php } ?>
            </div>
          </div>

          <!-- Table area placed below the toolbar -->
          <div class="table-area" style="width:100%;margin:0;padding:0;">
            <div class="table-wrap" style="width:100%;padding:8px 0;">
              <!-- Inline styles removed; consolidated into external project-checklist.css -->

              <!-- Top horizontal scrollbar synced with table -->
              <div id="topScrollbar" style="height:20px;overflow-x:scroll;overflow-y:hidden;"><div></div></div>

              <div class="table-container" role="region" aria-label="Project checklist table">
                <table class="project-table" role="table" aria-label="Projects checklist" data-has-status="<?php echo !empty($has_status) ? '1' : '0'; ?>">
                  <thead>
                    <tr>
                      <th>Project Name</th>
                      <?php if (!empty($has_status)) { echo "<th>Status</th>\n"; } ?>
                      <th>City</th>
                      <th>County</th>
                      <th>State</th>
                      <th>Coordinates</th>
                      <th>Client</th>
                      <th>Anticipated Start Date</th>
                      <th>State License</th>
                      <th>City License</th>
                      <th>Get Contract</th>
                      <th>Review and sign Contract</th>
                      <th>Get Tax Exempt Form</th>
                      <th>Complete Vendor Form</th>
                      <th>Send W9</th>
                      <th>Send BWC</th>
                      <th>Request Certificate of INS</th>
                      <th>Send Certificate of INS</th>
                      <th>Send to Lawyer</th>
                      <th>Request NOC</th>
                      <th>Send NOF</th>
                      <th>Get signed Quote</th>
                      <th>Complete Win Packet</th>
                      <th>Create Foreman Field Folder</th>
                      <th>Add to Project Calendar</th>
                      <th>Soil Testing</th>
                      <th>Soil Sampling</th>
                      <th>Lab</th>
                      <th>Mix Design Sent</th>
                      <th>Results</th>
                      <th>Mix Design Approval</th>
                      <th>Call OUPS</th>
                      <th>Schedule Mobilization</th>
                      <th>Schedule Field Testing</th>
                      <th>Get Field Testing Results</th>
                      <th>Send Submittals</th>
                      <th>Schedule Fuel</th>
                      <th>Fuel Supplier</th>
                      <th>Selected Material Supplier</th>
                      <th>Schedule Material</th>
                      <th>Selected Trucking Company</th>
                      <th>Schedule Trucker</th>
                      <th>Hotel</th>
                      <th>Find Water</th>
                      <th>Water Semi</th>
                      <th>Schedule Men</th>
                      <th>Grade File</th>
                      <th>Cure Type</th>
                      <th>Schedule Cure</th>
                      <th>Cure Provider</th>
                      <th>Turn in Paperwork</th>
                      <th>Process Field Paperwork</th>
                      <th>Review Processed Paperwork</th>
                      <th>Sign Change Order</th>
                      <th>Send Signed Change Order</th>
                      <th>Invoice</th>
                      <th>AIA</th>
                      <th>Supplier Lein Waiver</th>
                      <th>Send Supplier Lein Waiver</th>
                      <th>DHSS Lein Waiver</th>
                      <th>Updated BWC</th>
                      <th>File NOC/NOF</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    // Fetch projects from database and render rows
                    // Build columns array dynamically: include Status only when table actually has it
                    $columns = array(
                      'Project_Name'
                    );
                    if (!empty($has_status)) {
                      $columns[] = 'Status';
                    }

                    // (INITIAL_STATUS_FILTER will be set after server computes $status_filter)
                    $columns = array_merge($columns, array('City','County','State','Coordinates','Client','Anticipated_Start_Date','State_License','City_License','Get_Contract','Review_and_Sign_Contract','Get_Tax_Exempt_Form','Complete_Vendor_Form','Send_W9','Send_BWC','Request_Certificate_of_INS','Send_Certificate_of_INS','Send_to_Lawyer','Request_NOC','Send_NOF','Get_Signed_Quote','Complete_Win_Packet','Create_Foreman_Field_Folder','Add_to_Project_Calendar','Soil_Testing','Soil_Sampling','Lab','Mix_Design_Sent','Results','Mix_Design_Approval','Call_OUPS','Schedule_Mobilization','Schedule_Field_Testing','Get_Field_Testing_Results','Send_Submittals','Schedule_Fuel','Fuel_Supplier','Selected_Material_Supplier','Schedule_Material','Selected_Trucking_Company','Schedule_Trucker','Hotel','Find_Water','Water_Semi','Schedule_Men','Grade_File','Cure_Type','Schedule_Cure','Cure_Provider','Turn_in_Paperwork','Process_Field_Paperwork','Review_Processed_Paperwork','Sign_Change_Order','Send_Signed_Change_Order','Invoice','AIA','Supplier_Lein_Waiver','Send_Supplier_Lein_Waiver','DHSS_Lein_Waiver','Updated_BWC','File_NOC_NOF'));

                    // Server-side filtering by status.
                    // Priority: explicit ?status= URL param (e.g. shared link) > saved user preference > All.
                    $allowed_statuses = ['Ongoing','Completed','Cancelled'];
                    $status_filter = '';
                    if (!empty($has_status)) {
                      if (isset($_GET['status'])) {
                        $candidate = trim($_GET['status']);
                        if (in_array($candidate, $allowed_statuses, true)) {
                          $status_filter = $candidate;
                        }
                        // if candidate is '' or invalid, status_filter stays '' (All) -- this also
                        // covers the explicit "All Projects" click, which passes no ?status param.
                      } elseif ($savedFilter !== null && ($savedFilter === '' || in_array($savedFilter, $allowed_statuses, true))) {
                        // No ?status in URL at all -> fall back to the user's saved preference.
                        $status_filter = $savedFilter;
                      }
                    }

                    if ($status_filter !== '') {
                      $projects_stmt = $conn->prepare('SELECT * FROM Projects WHERE Status = ? ORDER BY Display_Order ASC, Project_ID DESC LIMIT 500');
                      if ($projects_stmt) {
                        $projects_stmt->bind_param('s', $status_filter);
                        $projects_stmt->execute();
                        $projects_res = $projects_stmt->get_result();
                      } else {
                        $projects_res = false;
                      }
                    } else {
                      $projects_stmt = $conn->prepare('SELECT * FROM Projects ORDER BY Display_Order ASC, Project_ID DESC LIMIT 500');
                      if ($projects_stmt) {
                        $projects_stmt->execute();
                        $projects_res = $projects_stmt->get_result();
                      } else {
                        $projects_res = false;
                      }
                    }
                    if ($projects_stmt) {
                      $allRows = array();
                      if ($projects_res && $projects_res->num_rows > 0) {
                        while ($p = $projects_res->fetch_assoc()) {
                          $allRows[] = $p;
                        }
                      }

                      // Ensure at least 10 visible rows (placeholders) when table is empty or has few rows
                      $minVisible = 10;
                      $totalToRender = max($minVisible, count($allRows));

                      for ($r = 0; $r < $totalToRender; $r++) {
                        if (isset($allRows[$r])) {
                          $p = $allRows[$r];
                          $pid = intval($p['Project_ID']);
                          $name = htmlspecialchars($p['Project_Name'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                          // Get status for color coding
                          $status = '';
                          $statusClass = '';
                          if (!empty($has_status) && isset($p['Status'])) {
                            $status = trim($p['Status']);
                            if ($status === 'Cancelled') {
                              $statusClass = ' status-cancelled';
                            } elseif ($status === 'Completed') {
                              $statusClass = ' status-completed';
                            } elseif ($status === 'Ongoing') {
                              $statusClass = ' status-ongoing';
                            }
                          }
                          $statusAttr = htmlspecialchars($status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                          echo "<tr data-project-id=\"{$pid}\" data-status=\"{$statusAttr}\">\n";

                          // Minimal action icons: clone (copy), rename (pencil), delete (trash)
                          $actions = '';
                          if ($canEditProjectChecklist) {
                            $actions = "<span class=\"project-actions\" style=\"margin-left:auto\">" .
                                       "<button draggable=\"false\" class=\"icon-btn clone-btn\" data-project-id=\"{$pid}\" title=\"Clone project\">" .
                                      "<svg width=\"14\" height=\"14\" viewBox=\"0 0 24 24\" fill=\"none\" xmlns=\"http://www.w3.org/2000/svg\"><path d=\"M16 1H4a2 2 0 0 0-2 2v12\" stroke=\"currentColor\" stroke-width=\"1.6\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/><rect x=\"8\" y=\"7\" width=\"13\" height=\"13\" rx=\"2\" stroke=\"currentColor\" stroke-width=\"1.6\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/></svg>" .
                                       "</button>" .
                                       "<button draggable=\"false\" class=\"icon-btn edit-btn\" data-project-id=\"{$pid}\" title=\"Edit project\">" .
                                      "<svg width=\"14\" height=\"14\" viewBox=\"0 0 24 24\" fill=\"none\" xmlns=\"http://www.w3.org/2000/svg\"><path d=\"M3 21l3-1 11-11 1-3-3 1L4 20z\" stroke=\"currentColor\" stroke-width=\"1.6\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/></svg>" .
                                       "</button>" .
                                       "</span>";
                          }
                          // wrap the project name in a draggable handle so we can drag the row
                          // CRITICAL: Wrap everything in a div to use flex layout without breaking sticky positioning
                          echo "<td class=\"project-name{$statusClass}\"><div class=\"drag-handle\"><span class=\"project-title\">{$name}</span>{$actions}</div></td>\n";
                          foreach (array_slice($columns,1) as $col) {
                            $rawVal = $p[$col] ?? '';
                            $val = htmlspecialchars($rawVal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                            // editable cells (all except project name)
                            $colEsc = htmlspecialchars($col, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                            // mark empty cells with a class so they show a yellow background by default
                            $emptyClass = ($rawVal === '' || $rawVal === null) ? ' empty-cell' : '';
                            // contentEditable is toggled by the Edit button to avoid accidental changes
                            echo "<td class=\"editable{$emptyClass}\" data-col=\"{$colEsc}\">{$val}</td>\n";
                          }
                          echo "</tr>\n";
                        }
                        // Skip rendering empty placeholder rows - only render actual data rows
                      }
                      // Add a spacer row at the very bottom so the last
                      // real project row is never visually cut off by the
                      // scroll container's bottom edge.
                      echo '<tr class="project-bottom-spacer"><td colspan="'.count($columns).'"></td></tr>';
                      $projects_stmt->close();
                    } else {
                      // In case prepare fails, show a friendly message but keep page usable
                      echo '<tr><td colspan="'.count($columns).'" style="text-align:center;padding:40px 16px;color:#64748b">Unable to load projects</td></tr>';
                    }
                    ?>
                  </tbody>
                </table>
              </div>
              <!-- Persistent, larger horizontal scrollbar proxy for cross-browser consistency -->
              <div id="tableScrollProxy" style="height:20px;overflow-x:scroll;overflow-y:hidden;">
                <div id="tableScrollProxyInner" style="height:1px"></div>
              </div>
            </div>

  <!-- Field Assignment Modal (admin/developer only) -->

  <div id="fieldAssignModal">
    <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="fieldAssignTitle">
      <div class="modal-header">
        <div id="fieldAssignTitle" class="modal-title">Field Assignment</div>
        <button id="closeFieldAssign" class="modal-close" aria-label="Close">✕</button>
      </div>
      <div class="modal-body">
        <div style="margin-bottom:8px;color:#475569;font-size:14px;">Assign a user to each project checklist column. Changes affect global assignments.</div>
        <div id="fieldAssignContainer">
          <table id="fieldAssignTable">
            <thead><tr><th>Field</th><th>Assigned User</th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
      <div class="modal-actions">
        <button id="unassignAll" class="btn" type="button">Unassign All</button>
        <button id="cancelFieldAssign" class="btn" type="button">Cancel</button>
        <button id="saveFieldAssign" class="btn" type="button">Save</button>
      </div>
    </div>
  </div>

  <?php if ($canEditProjectChecklist) { ?>
    <!-- New Project Modal -->
    <div id="newProjectModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.6);align-items:center;justify-content:center;z-index:60"> 
      <div style="background:#fff;border-radius:8px;padding:18px;max-width:520px;width:100%;box-shadow:0 8px 30px rgba(2,6,23,0.2)">
        <h3 style="margin:0 0 8px 0;font-size:18px">Create new project</h3>
        <div style="margin-bottom:12px">
          <label style="display:block;font-size:13px;margin-bottom:6px">Project name</label>
          <input id="newProjectName" type="text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:6px" placeholder="Enter project name" />
        </div>
        <div style="text-align:right;display:flex;gap:8px;justify-content:flex-end">
          <button id="cancelNewProject" class="btn">Cancel</button>
          <button id="createNewProject" class="btn btn-primary">Create</button>
        </div>
      </div>
    </div>
  <?php } ?>
  </div>
  <?php if ($canEditProjectChecklist) { ?>
    <!-- Inline edit menu (rename / delete / mark status) -->
    <div id="editMenu" class="edit-menu" role="dialog" aria-hidden="true">
      <div class="row">
        <input type="text" name="edit_name" placeholder="Project name" aria-label="Project name" />
        <button class="btn" id="editMenuRename">Rename</button>
      </div>
      <div class="row actions">
        <button class="btn danger" id="editMenuDelete">Delete</button>
        <button class="btn muted" id="editMenuCancelProject">Cancel Project</button>
        <button class="btn muted" id="editMenuCompleteProject">Mark Completed</button>
        <button class="btn muted" id="editMenuContinueProject" style="display:none;">Continue Project</button>
    <!-- visible action buttons now handle status changes directly -->
      </div>
    </div>
  <?php } ?>

  <!-- Status change toast -->
  <div id="statusToast" role="status" aria-live="polite">
    <button id="statusToastUndo" class="btn" style="display:none;margin-left:8px;padding:6px 8px;border-radius:6px;font-size:12px">Undo</button>
  </div>

  <!-- Page-specific unsaved modal removed: using global modal from unsaved-guard.js -->

<?php
portal_end();
