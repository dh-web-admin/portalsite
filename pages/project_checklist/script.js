/**
 * Project Checklist — the editable project grid, field-assignment modal,
 * sticky header/scroll-proxy sync, and live updates.
 *
 * Reads { appBase, canEditProjectChecklist } from the page-data JSON
 * island (set by portal_start()'s page_data option) in place of
 * PHP-interpolated <script> variables that used to live in <head>.
 */
(function(){
  var pageDataEl = document.getElementById('page-data');
  var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
  window.APP_BASE = pageData.appBase;
  window.CAN_EDIT_PROJECT_CHECKLIST = !!pageData.canEditProjectChecklist;
  window.INITIAL_STATUS_FILTER = "";
})();

  (function(){
    document.addEventListener('DOMContentLoaded', function(){
      var btn = document.getElementById('fieldAssignBtn');
      var modal = document.getElementById('fieldAssignModal');
      if (!btn || !modal) return;
      var closeBtn = document.getElementById('closeFieldAssign');
      var cancelBtn = document.getElementById('cancelFieldAssign');
      var saveBtn = document.getElementById('saveFieldAssign');

      btn.addEventListener('click', openFieldAssign);
      if (closeBtn) closeBtn.addEventListener('click', closeFieldAssign);
      if (cancelBtn) cancelBtn.addEventListener('click', closeFieldAssign);
      var unassignBtn = document.getElementById('unassignAll');
      if (unassignBtn) unassignBtn.addEventListener('click', function(){
        try {
          var sels = Array.from(document.querySelectorAll('#fieldAssignTable tbody select')) || [];
          sels.forEach(function(s){ s.value = ''; var evt = new Event('change', { bubbles:true }); s.dispatchEvent(evt); });
          try { if (typeof showToast === 'function') showToast('All selections cleared', 'info'); } catch(e){}
        } catch(e) { console.warn('unassignAll failed', e); }
      });

      function openFieldAssign(){ modal.style.display = 'flex'; loadFieldAssign(); }
      function closeFieldAssign(){ modal.style.display = 'none'; }

      async function loadFieldAssign(){
        try {
          var ths = Array.from(document.querySelectorAll('.project-table thead th')) || [];
          var fields = ths.map(function(t){ return (t.textContent || '').toString().trim(); }).filter(function(x){ return x; });

          // fetch users (admin/developer only)
          var users = [];
          try {
            var uresp = await fetch('api/get_assignable_users.php', { credentials: 'same-origin' });
            var uj = await uresp.json(); if (uj && uj.success && Array.isArray(uj.users)) users = uj.users;
          } catch(e) { console.warn('fetch users failed', e); }

          // fetch existing assignments
          var assignments = {};
          try {
            var aresp = await fetch('api/get_field_assignments.php?ts=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' });
            var aj = await aresp.json(); if (aj && aj.success && aj.assignments) assignments = aj.assignments;
          } catch(e) { console.warn('fetch assignments failed', e); }

          var tbody = document.querySelector('#fieldAssignTable tbody'); if (!tbody) return; tbody.innerHTML = '';
          fields.forEach(function(f){
            var keyCheck = (f || '').toString().trim().toLowerCase();
            // Do not allow assigning the project name or status columns
            if (keyCheck === 'project name' || keyCheck === 'project_name' || keyCheck === 'status') return;
            var tr = document.createElement('tr');
            var td1 = document.createElement('td'); td1.style.padding = '8px'; td1.textContent = f;
            var td2 = document.createElement('td'); td2.style.padding = '8px';
            var sel = document.createElement('select'); sel.className = 'select-assignee'; sel.dataset.field = f;
            var opt0 = document.createElement('option'); opt0.value = ''; opt0.textContent = '-- unassigned --'; sel.appendChild(opt0);
            users.forEach(function(u){ var o = document.createElement('option'); o.value = u.id; o.textContent = (u.name || u.email || u.id); sel.appendChild(o); });
            // match by lowercased field key
            var key = (f || '').toString().trim().toLowerCase();
            if (assignments && typeof assignments[key] !== 'undefined' && assignments[key]) {
              try { sel.value = String(assignments[key]); } catch(e){}
            }
            td2.appendChild(sel); tr.appendChild(td1); tr.appendChild(td2); tbody.appendChild(tr);
          });
        } catch(e) { console.warn('loadFieldAssign error', e); }
      }

      if (saveBtn) saveBtn.addEventListener('click', async function(){
        try {
          var rows = Array.from(document.querySelectorAll('#fieldAssignTable tbody select')) || [];
          var payload = {};
          rows.forEach(function(s){ var f = (s.dataset.field||'').toString().trim(); var v = s.value || ''; payload[f.toLowerCase()] = v ? parseInt(v,10) : null; });
          var fd = new FormData(); fd.append('assignments', JSON.stringify(payload));
          var resp = await fetch('api/save_field_assignments.php', { method: 'POST', credentials: 'same-origin', body: fd });
          var j = await resp.json();
          if (j && j.success) {
            try { if (typeof showToast === 'function') showToast('Field assignments saved', 'success'); } catch(e){}
            closeFieldAssign();
            if (typeof window.refreshFieldAssignments === 'function') {
              window.refreshFieldAssignments();
            }
          } else { try { if (typeof showToast === 'function') showToast((j && j.message) ? j.message : 'Failed to save', 'error'); } catch(e){} }
        } catch(e) { console.warn('save failed', e); try { if (typeof showToast === 'function') showToast('Failed to save', 'error'); } catch(ignore){} }
      });
    });
  })();

    (function(){
    // Project actions: clone, rename, delete
    (function(){
      var table = document.querySelector('.project-table');
      if (!table) return;

      // Floating project summary logic
      var summary = document.getElementById('projectSummaryTab');
  var summaryCounts = document.getElementById('summaryCounts');
  var summaryPct = document.getElementById('summaryPct');
  var summaryProjectName = document.getElementById('summaryProjectName');
  var summaryBar = document.getElementById('summaryBar');
  // no close button by design — summary remains visible when a selection exists

      var hasStatusAttr = table && table.getAttribute('data-has-status') === '1';

      function computeProjectStats(tr){
        // Count total checklist items for this row (all columns except first)
        var cells = Array.prototype.slice.call(tr.querySelectorAll('td'));
        // Remove first sticky project-name cell
        if (cells.length > 0) cells.shift();
        // Exclude hidden/non-checklist columns (e.g., Status is hidden via CSS when present)
        cells = cells.filter(function(td){
          var col = td.getAttribute('data-col');
          if (hasStatusAttr && col === 'Status') return false;
          return true;
        });
        var total = cells.length;
        var remaining = 0;
        cells.forEach(function(td){
          var val = (td.textContent || '').trim();
          if (val === '') remaining += 1;
        });
        var completed = total - remaining;
        var pct = total > 0 ? Math.round((completed / total) * 100) : 0;
        return { remaining: remaining, total: total, pct: pct };
      }

      function showSummaryForRow(tr){
        if (!summary || !tr) return;
        var stats = computeProjectStats(tr);
        if (summaryCounts) summaryCounts.textContent = stats.remaining + '/' + stats.total;
        if (summaryPct) {
          summaryPct.textContent = stats.pct + '%';
        }
        if (summaryBar) {
          summaryBar.style.width = stats.pct + '%';
          summaryBar.parentElement && summaryBar.parentElement.setAttribute('aria-valuenow', stats.pct);
        }
        // Extract project name
        var nameEl = tr.querySelector('.project-title');
        var projectName = nameEl ? nameEl.textContent.trim() : '—';
        if (summaryProjectName) summaryProjectName.textContent = projectName || '—';
        // Row selection highlight
        table.querySelectorAll('tbody tr.is-selected').forEach(function(r){ r.classList.remove('is-selected'); });
        tr.classList.add('is-selected');
        // Persist selection across reloads
        if (tr.dataset && tr.dataset.projectId) {
          try { sessionStorage.setItem('pc_selected_project_id', tr.dataset.projectId); } catch(_){}
        }
        summary.style.display = 'block';
      }

      // Expose a small API so other scripts can refresh the summary live while typing
      try {
        window.ProjectSummary = {
          showForRow: showSummaryForRow,
          refreshForRow: function(tr){
            var selected = tr || (table && table.querySelector('tbody tr.is-selected'));
            if (!selected || !summary) return;
            var stats = computeProjectStats(selected);
            if (summaryCounts) summaryCounts.textContent = stats.remaining + '/' + stats.total;
            if (summaryPct) summaryPct.textContent = stats.pct + '%';
            if (summaryBar) {
              summaryBar.style.width = stats.pct + '%';
              summaryBar.parentElement && summaryBar.parentElement.setAttribute('aria-valuenow', stats.pct);
            }
            var nameEl = selected.querySelector('.project-title');
            var projectName = nameEl ? nameEl.textContent.trim() : '—';
            if (summaryProjectName) summaryProjectName.textContent = projectName || '—';
            summary.style.display = 'block';
          }
        };
      } catch(e) { /* noop */ }

      // Clicking a row opens floating summary
      table.addEventListener('click', function(e){
        var tr = e.target.closest('tr');
        if (!tr) return;
        // Avoid triggering when clicking action buttons
        if (e.target.closest('.project-actions')) return;
        showSummaryForRow(tr);
      });

      // On load, restore a previously selected project if available
      (function restoreSelection(){
        var storedId = null;
        try { storedId = sessionStorage.getItem('pc_selected_project_id'); } catch(_){}
        if (!storedId) return;
        var tr = table.querySelector('tbody tr[data-project-id="' + storedId + '"]');
        if (tr) {
          showSummaryForRow(tr);
          try { tr.scrollIntoView({ block: 'center' }); } catch(_){}
        } else {
          try { sessionStorage.removeItem('pc_selected_project_id'); } catch(_){}
        }
      })();

      // clone
      table.addEventListener('click', function(e){
        var btn = e.target.closest('.clone-btn');
        if (!btn) return;
        e.preventDefault();
        var pid = btn.getAttribute('data-project-id');
        if (!pid) return;
        if (!confirm('Create a copy of this project?')) return;
        var fd = new FormData(); fd.append('project_id', pid);
        fetch('api/clone_project.php', { method:'POST', body: fd, credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(json){
            if (json && json.success) {
              try { if (window && typeof window.showStatusToast === 'function') window.showStatusToast('Project cloned', 'success'); } catch(e){}
              setTimeout(function(){ window.location.reload(); }, 900);
            } else {
              alert((json && json.message) ? json.message : 'Failed to clone project');
            }
          }).catch(function(err){ console.error(err); alert('Failed to clone project: ' + (err && err.message ? err.message : err)); });
      });

      // NOTE: rename is handled by the edit-menu (see separate script)
      // delete action moved into the edit-menu; click handled there
      // --- Edit menu handling (open, rename, delete, status changes)
      (function(){
        var editMenu = document.getElementById('editMenu');
        if (!editMenu) return;
        var input = editMenu.querySelector('input[name="edit_name"]');
        var btnRename = document.getElementById('editMenuRename');
        var btnDelete = document.getElementById('editMenuDelete');
        var btnCancelProject = document.getElementById('editMenuCancelProject');
        var btnComplete = document.getElementById('editMenuCompleteProject');
        var btnContinue = document.getElementById('editMenuContinueProject');
        var table = document.querySelector('.project-table');

        function openMenuFor(btn, projectId){
          if (!projectId) return;
          var tr = table.querySelector('tbody tr[data-project-id="' + projectId + '"]');
          editMenu.dataset.projectId = projectId;
          input.value = tr ? (tr.querySelector('.project-title') ? tr.querySelector('.project-title').textContent.trim() : '') : '';

          // Show "Continue Project" instead of "Cancel Project"/"Mark Completed"
          // once a project is already Completed or Cancelled.
          var status = tr ? (tr.getAttribute('data-status') || '') : '';
          var isFinished = (status === 'Completed' || status === 'Cancelled');
          if (btnCancelProject) btnCancelProject.style.display = isFinished ? 'none' : '';
          if (btnComplete) btnComplete.style.display = isFinished ? 'none' : '';
          if (btnContinue) btnContinue.style.display = isFinished ? '' : 'none';

          editMenu.style.display = 'block';
          editMenu.setAttribute('aria-hidden','false');
          // Position next to button if possible
          try{
            var rect = btn.getBoundingClientRect();
            editMenu.style.position = 'absolute';
            editMenu.style.left = (rect.right + window.pageXOffset + 8) + 'px';
            editMenu.style.top = (rect.top + window.pageYOffset) + 'px';
          }catch(e){ /* ignore positioning errors */ }
        }

        // Open when clicking the edit icon
        table.addEventListener('click', function(e){
          var btn = e.target.closest('.edit-btn');
          if (!btn) return;
          e.preventDefault();
          var pid = btn.getAttribute('data-project-id');
          openMenuFor(btn, pid);
        });

        // Close when clicking outside
        document.addEventListener('click', function(e){
          if (!editMenu) return;
          if (editMenu.contains(e.target)) return;
          if (e.target.closest && e.target.closest('.edit-btn')) return;
          editMenu.style.display = 'none';
          editMenu.setAttribute('aria-hidden','true');
        });

        // Rename action
        if (btnRename) btnRename.addEventListener('click', function(){
          var pid = editMenu.dataset.projectId;
          var newName = (input.value || '').trim();
          if (!pid || newName === '') { alert('Please enter a project name'); return; }
          var fd = new FormData(); fd.append('project_id', pid); fd.append('new_name', newName);
          fetch('api/rename_project.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(json){ if (json && json.success) { window.location.reload(); } else { alert((json && json.message) ? json.message : 'Rename failed'); } })
            .catch(function(err){ console.error('Rename error', err); alert('Rename failed: ' + (err && err.message ? err.message : err)); });
        });

        // Delete action
        if (btnDelete) btnDelete.addEventListener('click', function(){
          var pid = editMenu.dataset.projectId;
          if (!pid) return;
          if (!confirm('Delete this project? This action cannot be undone.')) return;
          var fd = new FormData(); fd.append('project_id', pid);
          fetch('api/delete_project.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){ return r.text(); })
            .then(function(text){
              var json = null;
              try {
                json = text ? JSON.parse(text) : null;
              } catch (e) {
                console.error('Delete response not JSON:', text);
                alert('Delete failed: ' + (text ? text.substring(0, 200) : 'Unexpected response'));
                return;
              }
              if (json && json.success) {
                window.location.reload();
              } else {
                alert((json && json.message) ? json.message : 'Delete failed');
              }
            })
            .catch(function(err){ console.error('Delete error', err); alert('Delete failed: ' + (err && err.message ? err.message : err)); });
        });

        // Helper to set status via update_project_cell.php
        function setStatus(pid, statusValue){
          if (!pid) return;
          var fd = new FormData(); fd.append('project_id', pid); fd.append('column', 'Status'); fd.append('value', statusValue);
          fetch('api/update_project_cell.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(json){ if (json && json.success) { window.location.reload(); } else { alert((json && json.message) ? json.message : 'Failed to update status'); } })
            .catch(function(err){ console.error('Status update error', err); alert('Failed to update status: ' + (err && err.message ? err.message : err)); });
        }

        if (btnCancelProject) btnCancelProject.addEventListener('click', function(){ var pid = editMenu.dataset.projectId; if (!pid) return; if (!confirm('Mark project as Cancelled?')) return; setStatus(pid, 'Cancelled'); });
        if (btnComplete) btnComplete.addEventListener('click', function(){ var pid = editMenu.dataset.projectId; if (!pid) return; setStatus(pid, 'Completed'); });
        if (btnContinue) btnContinue.addEventListener('click', function(){ var pid = editMenu.dataset.projectId; if (!pid) return; setStatus(pid, 'Ongoing'); });
      })();

      // ============================================================
// PROJECT DRAG-AND-DROP REORDERING
// Pointer-based implementation for smooth, reliable dragging.
// ============================================================
(function () {
    var table = document.querySelector('.project-table');
    if (!table) return;

    var tbody = table.tBodies[0];
    if (!tbody) return;

    var dragRow = null;
    var placeholder = null;
    var startY = 0;
    var dragging = false;
    var originalOrder = null;
    var pointerId = null;

    function getRows() {
        return Array.prototype.slice.call(
            tbody.querySelectorAll('tr[data-project-id]')
        );
    }

    function getVisibleIds() {
        return getRows()
            .map(function (row) {
                return parseInt(row.getAttribute('data-project-id'), 10);
            })
            .filter(function (id) {
                return !isNaN(id);
            });
    }

    function createPlaceholder(row) {
        var tr = document.createElement('tr');
        tr.className = 'drag-placeholder';

        var td = document.createElement('td');

        var columnCount = table.tHead && table.tHead.rows.length
            ? table.tHead.rows[table.tHead.rows.length - 1].cells.length
            : row.cells.length;

        td.colSpan = columnCount;

        var height = row.getBoundingClientRect().height || 45;

        tr.style.height = height + 'px';
        td.style.height = height + 'px';
        td.innerHTML = '<div class="placeholder-inner">Drop project here</div>';

        tr.appendChild(td);

        return tr;
    }

    function cleanup() {
        if (dragRow) {
            dragRow.classList.remove('dragging');
            dragRow.style.visibility = '';
            dragRow.style.opacity = '';
            dragRow.style.pointerEvents = '';
        }

        if (placeholder && placeholder.parentNode) {
            placeholder.parentNode.removeChild(placeholder);
        }

        dragRow = null;
        placeholder = null;
        dragging = false;
        pointerId = null;
    }

    function restoreOriginalOrder() {
        if (!Array.isArray(originalOrder)) return;

        var rows = {};
        getRows().forEach(function (row) {
            rows[row.getAttribute('data-project-id')] = row;
        });

        var spacer = tbody.querySelector('.project-bottom-spacer');

        originalOrder.forEach(function (id) {
            var row = rows[String(id)];
            if (row) {
                tbody.insertBefore(row, spacer || null);
            }
        });
    }

    function saveOrder(ids) {
        var payload = {
            order: ids.map(function (id, index) {
                return {
                    project_id: id,
                    position: index
                };
            })
        };

        table.classList.add('saving-project-order');

        return fetch('api/save_project_order.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        })
        .then(function (response) {
            return response.text().then(function (text) {
                var json;

                try {
                    json = JSON.parse(text);
                } catch (err) {
                    throw new Error(
                        'Invalid server response: ' + text.substring(0, 200)
                    );
                }

                if (!response.ok || !json.success) {
                    throw new Error(
                        json.message || 'Failed to save project order'
                    );
                }

                return json;
            });
        })
        .finally(function () {
            table.classList.remove('saving-project-order');
        });
    }

    function movePlaceholder(clientY) {
        if (!placeholder || !dragRow) return;

        var rows = getRows().filter(function (row) {
            return row !== dragRow;
        });

        var target = null;

        for (var i = 0; i < rows.length; i++) {
            var rect = rows[i].getBoundingClientRect();

            if (clientY < rect.top + rect.height / 2) {
                target = rows[i];
                break;
            }
        }

        var spacer = tbody.querySelector('.project-bottom-spacer');

        if (target) {
            if (placeholder.nextElementSibling !== target) {
                tbody.insertBefore(placeholder, target);
            }
        } else {
            if (spacer) {
                if (placeholder.previousElementSibling !== spacer) {
                    tbody.insertBefore(placeholder, spacer);
                }
            } else {
                tbody.appendChild(placeholder);
            }
        }
    }

    function startDrag(e, handle) {
        if (!window.CAN_EDIT_PROJECT_CHECKLIST) {
            return;
        }

        var row = handle.closest('tr[data-project-id]');
        if (!row) return;

        if (e.button !== undefined && e.button !== 0) {
            return;
        }

        dragRow = row;
        pointerId = e.pointerId;
        startY = e.clientY;
        originalOrder = getVisibleIds();

        placeholder = createPlaceholder(row);

        // Put placeholder where the row currently is.
        tbody.insertBefore(placeholder, row);

        row.classList.add('dragging');

        // Hide original row while keeping its dimensions.
        row.style.visibility = 'hidden';

        dragging = true;

        try {
            handle.setPointerCapture(pointerId);
        } catch (err) {
            // Pointer capture isn't supported everywhere.
        }

        e.preventDefault();
    }

    function onPointerMove(e) {
        if (!dragging || !dragRow) return;

        if (pointerId !== null && e.pointerId !== pointerId) {
            return;
        }

        var distance = Math.abs(e.clientY - startY);

        // Prevent tiny accidental movements from starting a drag.
        if (distance < 3) return;

        movePlaceholder(e.clientY);

        e.preventDefault();
    }

    function finishDrag() {
        if (!dragging || !dragRow || !placeholder) {
            cleanup();
            return;
        }

        // Put the actual row where the placeholder is.
        if (placeholder.parentNode) {
            placeholder.parentNode.insertBefore(
                dragRow,
                placeholder
            );
        }

        // Remove placeholder.
        if (placeholder.parentNode) {
            placeholder.parentNode.removeChild(placeholder);
        }

        // Restore row visibility.
        dragRow.style.visibility = '';
        dragRow.classList.remove('dragging');

        var newOrder = getVisibleIds();

        var changed = JSON.stringify(originalOrder) !== JSON.stringify(newOrder);

        if (!changed) {
            cleanup();
            return;
        }

        // Keep references before cleanup.
        var previousOrder = originalOrder.slice();

        table.classList.add('saving-project-order');

        saveOrder(newOrder)
            .then(function () {
                if (
                    typeof window.showStatusToast === 'function'
                ) {
                    window.showStatusToast(
                        'Project order saved',
                        'success'
                    );
                }
            })
            .catch(function (error) {
                console.error(
                    'Project order save failed:',
                    error
                );

                restoreOriginalOrderFromArray(previousOrder);

                if (
                    typeof window.showStatusToast === 'function'
                ) {
                    window.showStatusToast(
                        'Failed to save project order',
                        'error'
                    );
                } else {
                    alert(
                        'Failed to save project order.\n\n' +
                        (error.message || '')
                    );
                }
            })
            .finally(function () {
                table.classList.remove('saving-project-order');
                cleanup();
            });
    }

    function restoreOriginalOrderFromArray(order) {
        if (!Array.isArray(order)) return;

        var rows = {};

        getRows().forEach(function (row) {
            rows[row.getAttribute('data-project-id')] = row;
        });

        var spacer = tbody.querySelector('.project-bottom-spacer');

        order.forEach(function (id) {
            var row = rows[String(id)];

            if (row) {
                tbody.insertBefore(row, spacer || null);
            }
        });
    }

    // ------------------------------------------------------------
    // Pointer events
    // ------------------------------------------------------------

    tbody.addEventListener('pointerdown', function (e) {
        var handle = e.target.closest('.drag-handle');

        if (!handle) return;

        // Don't start dragging from the project action buttons.
        if (e.target.closest('.project-actions')) {
            return;
        }

        startDrag(e, handle);
    });

    document.addEventListener('pointermove', onPointerMove, {
        passive: false
    });

    document.addEventListener('pointerup', function (e) {
        if (!dragging) return;

        if (pointerId !== null && e.pointerId !== pointerId) {
            return;
        }

        finishDrag();
    });

    document.addEventListener('pointercancel', function () {
        if (!dragging) return;

        cleanup();
    });

    // Prevent the browser's native HTML5 drag system from taking over.
    tbody.addEventListener('dragstart', function (e) {
        if (e.target.closest('.drag-handle')) {
            e.preventDefault();
        }
    });

})();

    })();
      var usersToggle = document.getElementById('usersToggle');
      var usersGroup = document.getElementById('usersGroup');
      if (usersToggle && usersGroup) {
        usersToggle.addEventListener('click', function(){
          usersGroup.classList.toggle('open');
        });
      }
    })();

    // New Project modal and creation flow
    (function(){
      var addBtn = document.getElementById('addProjectBtn');
      var modal = document.getElementById('newProjectModal');
      var cancelBtn = document.getElementById('cancelNewProject');
      var createBtn = document.getElementById('createNewProject');
      var nameInput = document.getElementById('newProjectName');

      function openModal(){ if(modal) modal.style.display = 'flex'; if(nameInput) { nameInput.value=''; nameInput.focus(); } }
      function closeModal(){ if(modal) modal.style.display = 'none'; }

      if (addBtn) addBtn.addEventListener('click', function(e){ e.preventDefault(); openModal(); });
      if (cancelBtn) cancelBtn.addEventListener('click', function(e){ e.preventDefault(); closeModal(); });

      // Create action with duplicate-name check
      if (createBtn) createBtn.addEventListener('click', function(e){
        e.preventDefault();
        var name = nameInput ? nameInput.value.trim() : '';
        if (!name) { alert('Please enter a project name'); if(nameInput) nameInput.focus(); return; }

        createBtn.disabled = true;
        createBtn.textContent = 'Checking...';

        // Check for existing project name
        fetch('api/check_project_name.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'project_name=' + encodeURIComponent(name) })
          .then(function(r){ return r.json(); })
          .then(function(j){
            try {
              if (j && j.success && j.exists) {
                // show confirm modal offering to open existing project or create new
                showDuplicateConfirm(name, j.project_id, function(choice){
                  if (choice === 'open') {
                    // navigate to existing project
                    try { sessionStorage.setItem('pc_selected_project_id', String(j.project_id)); } catch(_){}
                    window.location.href = 'view.php?status=';
                  } else {
                    // proceed to create new project with same name
                    actuallyCreate(name);
                  }
                });
              } else {
                actuallyCreate(name);
              }
            } catch(e) { actuallyCreate(name); }
          })
          .catch(function(){ actuallyCreate(name); })
          .finally(function(){ createBtn.disabled = false; createBtn.textContent = 'Create'; });
      });

      function actuallyCreate(name) {
        createBtn.disabled = true; createBtn.textContent = 'Creating...';
        var fd = new FormData(); fd.append('project_name', name);
        fetch('api/create_project_checklist.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function(resp){ return resp.json(); })
          .then(function(json){
            if (json && json.success) {
              try { if (window && typeof window.showStatusToast === 'function') window.showStatusToast('Project created', 'success'); } catch(e){}
              try { if (window.UnsavedGuard) window.UnsavedGuard.markClean(); } catch(_){ }
              setTimeout(function(){ window.location.reload(); }, 900);
            } else {
              let msg = 'Failed to create project';
              if (json && json.message) msg = 'Error: ' + json.message;
              alert(msg);
            }
          })
          .catch(function(err){ console.error('Create project error', err); alert('Failed to create project'); })
          .finally(function(){ createBtn.disabled = false; createBtn.textContent = 'Create'; });
      }

      function showDuplicateConfirm(name, projectId, cb) {
        if (!document.getElementById('duplicateProjectModal')) {
          var m = document.createElement('div'); m.id = 'duplicateProjectModal'; m.style = 'position:fixed;inset:0;display:none;align-items:center;justify-content:center;background:rgba(2,6,23,0.45);z-index:16000;padding:20px;';
          m.innerHTML = "<div style='background:#fff;border-radius:10px;padding:18px;max-width:520px;width:100%;box-shadow:0 12px 40px rgba(2,6,23,0.18);'>" +
            "<h3 style=\"margin:0 0 8px 0;font-size:18px\">This project already exists</h3>" +
            "<p style=\"margin:0 0 12px\">A project with this name already exists. Open it, or create another one with the same name?</p>" +
            "<div style=\"display:flex;justify-content:flex-end;gap:8px\">" +
              "<button id=\"dupCancel\" style=\"background:#fff;border:1px solid #e6edf0;padding:8px 12px;border-radius:8px;cursor:pointer;font-weight:700;\">Cancel</button>" +
              "<button id=\"dupOpen\" style=\"background:#fff;border:1px solid #cbd5e1;padding:8px 12px;border-radius:8px;cursor:pointer;font-weight:700;\">Open existing</button>" +
              "<button id=\"dupCreate\" style=\"background:#10b981;color:#fff;padding:8px 12px;border-radius:8px;border:0;font-weight:700;\">Create new</button>" +
            "</div></div>";
          document.body.appendChild(m);
          document.getElementById('dupCancel').addEventListener('click', function(){ m.style.display = 'none'; });
          document.getElementById('dupOpen').addEventListener('click', function(){ m.style.display = 'none'; if (typeof m._cb === 'function') m._cb('open'); });
          document.getElementById('dupCreate').addEventListener('click', function(){ m.style.display = 'none'; if (typeof m._cb === 'function') m._cb('create'); });
        }
        var modalEl = document.getElementById('duplicateProjectModal');
        modalEl._cb = function(choice){ if (cb) { if (choice === 'open') cb('open'); else cb('create'); } };
        modalEl.style.display = 'flex';
      }

      // Close modal on outside click or Escape
      if (modal) {
        modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
        document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeModal(); });
      }
    })();

    // Filter dropdown behavior — render the menu as a top-level element so sticky table
    // headers and other stacking contexts don't clip it. We compute coordinates when
    // opening so the menu visually anchors to the filter button.
    (function(){
      var filterBtn = document.getElementById('filterBtn');
      var filterMenu = document.getElementById('filterMenu');
      if(!filterBtn || !filterMenu) return;

      // Build mapping of status -> label for display on the button
      var statusLabelMap = {};
      Array.prototype.slice.call(filterMenu.querySelectorAll('.filter-option')).forEach(function(opt){
        var s = opt.getAttribute('data-status') || '';
        statusLabelMap[s] = opt.textContent.trim();
      });

      // On load, reflect the server-resolved filter (URL param OR saved
      // user preference — see window.INITIAL_STATUS_FILTER) in the button label
      (function reflectSelected(){
        try{
          // Prefer the server-resolved filter (saved preference or URL param at server-time).
          var curr = (window.INITIAL_STATUS_FILTER || '').trim();
          // If server didn't provide a resolved filter, fall back to the live URL param.
          if (!curr) {
            try { curr = new URLSearchParams(window.location.search).get('status') || ''; } catch(e) { curr = ''; }
          }
          curr = (curr || '').trim();
          if (statusLabelMap.hasOwnProperty(curr) && curr !== ''){
            filterBtn.textContent = statusLabelMap[curr] + ' ▾';
          } else if (statusLabelMap.hasOwnProperty('')){
            filterBtn.textContent = statusLabelMap[''] + ' ▾';
          }
        }catch(err){ /* ignore */ }
      })();

      var isOpen = false;

      function openMenu(){
        // ensure the menu is a child of body so it's not clipped by ancestor stacking contexts
        if (filterMenu.parentElement !== document.body) document.body.appendChild(filterMenu);
        filterMenu.style.position = 'absolute';
        filterMenu.style.zIndex = 11000;
        // ensure we don't keep right set from original CSS when moved to body
        filterMenu.style.right = 'auto';
        filterMenu.style.width = 'auto';
        filterMenu.style.minWidth = filterMenu.style.minWidth || '180px';
        filterMenu.style.display = 'block';
        filterMenu.setAttribute('aria-hidden','false');
        // hide while we compute size to avoid flicker
        filterMenu.style.visibility = 'hidden';
        // compute anchored position: align right edge of menu with button's right edge
        var rect = filterBtn.getBoundingClientRect();
        // allow layout to compute width (force reflow by reading offsetWidth)
        var mw = filterMenu.offsetWidth || 220;
        if (!mw || mw < 1) {
          // try getBoundingClientRect as a fallback
          mw = Math.max(Math.round(filterMenu.getBoundingClientRect().width || 0), 180);
        }
        var left = rect.right + window.pageXOffset - mw;
        if (left < 8) left = rect.left + window.pageXOffset;
        var top = rect.bottom + window.pageYOffset + 8;
        filterMenu.style.left = left + 'px';
        filterMenu.style.top = top + 'px';
        filterMenu.style.visibility = 'visible';
        isOpen = true;
      }

      function closeMenu(){
        filterMenu.style.display = 'none';
        filterMenu.setAttribute('aria-hidden','true');
        isOpen = false;
      }

      // Toggle menu
      filterBtn.addEventListener('click', function(e){
        e.stopPropagation();
        if (isOpen) closeMenu(); else openMenu();
      });

      // option clicks - persist preference server-side, then navigate
      Array.prototype.slice.call(filterMenu.querySelectorAll('.filter-option')).forEach(function(opt){
        opt.addEventListener('click', function(){
          var status = this.getAttribute('data-status') || '';
          var label = this.textContent.trim() || 'Filter';
          // set button label immediately (page will navigate)
          filterBtn.textContent = label + ' ▾';

          fetch('api/save_checklist_filter.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'status=' + encodeURIComponent(status)
          }).catch(function(err){
            console.warn('Failed to save filter preference', err);
          }).finally(function(){
            // Navigate with status query regardless of save success/failure
            var url = window.location.pathname + (status ? ('?status='+encodeURIComponent(status)) : '');
            window.location.href = url;
          });
        });
      });

      // close on outside click
      document.addEventListener('click', function(e){ if (!filterMenu.contains(e.target) && !filterBtn.contains(e.target)) closeMenu(); });
      // close on escape
      document.addEventListener('keydown', function(e){ if(e.key === 'Escape') closeMenu(); });

      // reposition on scroll/resize so it stays anchored
      function reposition(){
        if (!isOpen) return;
        var rect = filterBtn.getBoundingClientRect();
        // ensure right is not applied (we position via left)
        filterMenu.style.right = 'auto';
        filterMenu.style.width = 'auto';
        var mw = filterMenu.offsetWidth || 220;
        if (!mw || mw < 1) mw = Math.max(Math.round(filterMenu.getBoundingClientRect().width || 0), 180);
        var left = rect.right + window.pageXOffset - mw;
        if (left < 8) left = rect.left + window.pageXOffset;
        filterMenu.style.left = left + 'px';
        filterMenu.style.top = (rect.bottom + window.pageYOffset + 8) + 'px';
      }
      window.addEventListener('resize', reposition);
      window.addEventListener('scroll', reposition, true);
    })();

    // Inline editing for project table (all cells except Project Name)
    (function(){
  var table = document.querySelector('.project-table');
  var cancelBtn = document.getElementById('cancelChangesBtn');
  var editBtn = document.getElementById('toggleEditBtn');
  if (!table || !cancelBtn || !editBtn) return;
      // Track unsaved navigation intent
  // (Global UnsavedGuard handles navigation intercept; this page only supplies save logic)

      // Track pending changes in a map: key = projectId + '|' + column
      var pending = {};
      var editingEnabled = false;
      var refreshTimer = null; // debounce timer for summary refresh during typing

        // Reusable exitEditMode function per requirements
        function exitEditMode() {
          editingEnabled = false;
          pending = {};
          table.querySelectorAll('td.editable').forEach(td => {
            td.contentEditable = 'false';
            td.classList.remove('dirty', 'save-error');
          });
          editBtn.textContent = 'Edit';
          editBtn.title = 'Enable editing';
          cancelBtn.disabled = true;
          window.hasUnsavedChanges = false;
          window.onbeforeunload = null;
          if (window.UnsavedGuard) {
            UnsavedGuard.markClean();
            UnsavedGuard.syncSnapshot();
          }
          updateControlsVisibility();
        }

      function refreshSummaryIfNeeded(targetCell){
        if (!window.ProjectSummary) return;
        var selected = table.querySelector('tbody tr.is-selected');
        if (!selected) return;
        if (targetCell && !selected.contains(targetCell)) return; // only refresh when editing selected row
        try { window.ProjectSummary.refreshForRow(selected); } catch(_){}
      }

      // Initialize original values for each editable cell
      table.querySelectorAll('td.editable').forEach(function(td){
        td.dataset.original = td.textContent.trim();
        // ensure not editable by default
        td.contentEditable = 'false';
        // ensure empty cells have the empty-cell class set correctly on client side too
        if ((td.textContent || '').trim() === '') td.classList.add('empty-cell');
      });

      // When editing, toggle empty-cell on input so yellow disappears as user types
      table.addEventListener('input', function(e){
        var td = e.target;
        if (!td || !td.classList) return;
        if (!td.classList.contains('editable')) return;
        if ((td.textContent || '').trim() === '') td.classList.add('empty-cell'); else td.classList.remove('empty-cell');
        // Debounced live summary refresh while typing in the selected row
        if (refreshTimer) clearTimeout(refreshTimer);
        refreshTimer = setTimeout(function(){ refreshSummaryIfNeeded(td); }, 150);
      });

      function setControlsEnabled(enabled){
        // When editing is enabled, the Edit button becomes the Save action and should
        // be enabled/disabled based on whether there are pending edits. When editing
        // is disabled, the Edit button should remain enabled so the user can enter edit mode.
        if (editingEnabled) {
          // While editing is active, the primary button acts as Save — keep it enabled so
          // the user can either save pending edits or click to lock editing when no edits.
          editBtn.disabled = false;
          // Cancel is enabled only when there are pending changes
          cancelBtn.disabled = !enabled;
          if (!cancelBtn.disabled){
            cancelBtn.style.opacity = '1'; cancelBtn.style.cursor = 'pointer';
          } else {
            cancelBtn.style.opacity = '0.6'; cancelBtn.style.cursor = 'default';
          }
        } else {
          // not editing: Edit button stays active so users can toggle edit mode; cancel is inactive
          editBtn.disabled = false;
          editBtn.style.opacity = '1'; editBtn.style.cursor = 'pointer';
          cancelBtn.disabled = true;
          cancelBtn.style.opacity = '0.6'; cancelBtn.style.cursor = 'default';
        }
      }

      function updateControlsVisibility(){
        setControlsEnabled(Object.keys(pending).length > 0);
      }

      // Toggle edit mode: enabling will allow inline edits; disabling will revert pending edits
      function setEditing(enabled){
        editingEnabled = !!enabled;
        table.querySelectorAll('td.editable').forEach(function(td){
          td.contentEditable = editingEnabled ? 'true' : 'false';
          if (editingEnabled) {
            td.dataset.original = td.textContent.trim();
            if (window.UnsavedGuard) { window.UnsavedGuard.registerElement(td); }
          } else {
            var key = td.closest('tr') && td.closest('tr').dataset.projectId ? (td.closest('tr').dataset.projectId + '|' + (td.dataset.col || '')) : null;
            if (key && pending[key]) {
              pending[key].td.textContent = pending[key].td.dataset.original || '';
              pending[key].td.classList.remove('dirty');
              delete pending[key];
            }
          }
        });
        if (!editingEnabled) {
          pending = {};
          updateControlsVisibility();
        }
        editBtn.textContent = editingEnabled ? 'Save' : 'Edit';
        editBtn.title = editingEnabled ? 'Save changes (or click to save and lock)' : 'Enable editing';
        updateControlsVisibility();
      }

      // Enter commits (blur) to avoid inserting newlines (only relevant when editing enabled)
      // Arrow keys navigate between cells
      table.addEventListener('keydown', function(e){
        var td = e.target;
        if (!td || !td.classList) return;

        if (!td.classList.contains('editable')) return;
        
        // Enter commits the cell
        if (e.key === 'Enter' && editingEnabled){
          e.preventDefault();
          td.blur();
          return;
        }
        
        // Arrow key navigation
        if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].indexOf(e.key) !== -1) {
          e.preventDefault();
          
          var tr = td.closest('tr');
          if (!tr) return;
          
          var cells = Array.from(tr.querySelectorAll('td.editable'));
          var currentIndex = cells.indexOf(td);
          
          var targetCell = null;
          
          if (e.key === 'ArrowRight') {
            // Move to next cell in same row
            if (currentIndex < cells.length - 1) {
              targetCell = cells[currentIndex + 1];
            }
          } else if (e.key === 'ArrowLeft') {
            // Move to previous cell in same row
            if (currentIndex > 0) {
              targetCell = cells[currentIndex - 1];
            }
          } else if (e.key === 'ArrowUp') {
            // Move to same column in previous row
            var prevRow = tr.previousElementSibling;
            if (prevRow) {
              var prevCells = Array.from(prevRow.querySelectorAll('td.editable'));
              if (prevCells[currentIndex]) {
                targetCell = prevCells[currentIndex];
              }
            }
          } else if (e.key === 'ArrowDown') {
            // Move to same column in next row
            var nextRow = tr.nextElementSibling;
            if (nextRow) {
              var nextCells = Array.from(nextRow.querySelectorAll('td.editable'));
              if (nextCells[currentIndex]) {
                targetCell = nextCells[currentIndex];
              }
            }
          }
          
          if (targetCell) {
            targetCell.focus();
            // Select all text in the cell for easy editing
            if (window.getSelection && document.createRange) {
              var range = document.createRange();
              range.selectNodeContents(targetCell);
              var sel = window.getSelection();
              sel.removeAllRanges();
              sel.addRange(range);
            }
          }
        }
      });

      // On focusout, record change if different from original (do not auto-save)
      table.addEventListener('focusout', function(e){
        var td = e.target;
        if (!td || !td.classList) return;
        if (!td.classList.contains('editable')) return;
        if (!editingEnabled) return; // ignore focus changes when editing is locked
        var tr = td.closest('tr');
        if (!tr || !tr.dataset.projectId) return; // placeholder rows have no project id
        var projectId = tr.dataset.projectId;
        var column = td.dataset.col;
        var value = td.textContent.trim();
        var original = (typeof td.dataset.original !== 'undefined') ? td.dataset.original : '';
        var key = projectId + '|' + column;
        if (value === original) {
          // If previously pending, remove it
          if (pending[key]) {
            delete pending[key];
            td.classList.remove('dirty');
          }
        } else {
          // record pending change
          pending[key] = { project_id: projectId, column: column, value: value, td: td };
          td.classList.add('dirty');
        }
        updateControlsVisibility();
        // Immediate refresh on blur (ensures counts stable even if user leaves cell quickly)
        refreshSummaryIfNeeded(td);
      });

      // Cancel: revert all pending changes
      cancelBtn.addEventListener('click', function(e){
        e.preventDefault();
        Object.keys(pending).forEach(function(k){
          var item = pending[k];
          if (item && item.td) {
            item.td.textContent = item.td.dataset.original || '';
            item.td.classList.remove('dirty');
            // restore empty-cell class based on original
            if ((item.td.dataset.original || '').trim() === '') item.td.classList.add('empty-cell'); else item.td.classList.remove('empty-cell');
          }
        });
        exitEditMode();
      });

      // Toggle edit / Save behavior on the primary toggle button.
editBtn.addEventListener('click', function(e){
  e.preventDefault();
  if (!editingEnabled) {
    setEditing(true);
    return;
  }
  var keys = Object.keys(pending);
  if (keys.length === 0) {
    exitEditMode();
    return;
  }
  // Mark page as clean BEFORE starting fetch
  if (window.UnsavedGuard && typeof window.UnsavedGuard.markClean === 'function') {
    window.UnsavedGuard.markClean();
  }
  window.hasUnsavedChanges = false;
  window.onbeforeunload = null;
  editBtn.disabled = true; cancelBtn.disabled = true;
  var payload = { changes: keys.map(function(k){
    var it = pending[k];
    return { project_id: it.project_id, column: it.column, value: it.value };
  }) };
  fetch('api/update_project_cells.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify(payload)
  }).then(function(r){ return r.json(); })
  .then(function(json){
    if (json && json.success) {
      // Show what was stored (e.g. 5/1/2026 is saved as 2026-05-01).
      var saved = {};
      (json.results || []).forEach(function(r){ saved[r.project_id + '|' + r.column] = r.value == null ? '' : String(r.value); });
      keys.forEach(function(k){
        var it = pending[k];
        if (!it || !it.td) return;
        var key = it.project_id + '|' + it.column;
        var val = Object.prototype.hasOwnProperty.call(saved, key) ? saved[key] : String(it.value);
        it.td.textContent = val;
        it.td.dataset.original = val;
        it.td.classList.toggle('empty-cell', val.trim() === '');
        it.td.classList.remove('dirty', 'save-error');
      });
      // THIS is the critical line
      exitEditMode();
      // optional toast
      if (window.showStatusToast) {
        showStatusToast('Changes saved', 'success');
      }
    } else if (json && json.invalid && json.invalid.length) {
      // Nothing was saved: mark just the cells that need fixing and stay in edit mode.
      keys.forEach(function(k){ var it = pending[k]; if (it && it.td) it.td.classList.remove('save-error'); });
      json.invalid.forEach(function(bad){
        keys.forEach(function(k){
          var it = pending[k];
          if (it && it.td && String(it.project_id) === String(bad.project_id) && it.column === bad.column) it.td.classList.add('save-error');
        });
      });
      window.hasUnsavedChanges = true;
      editBtn.disabled = false;
      cancelBtn.disabled = false;
      alert('Nothing was saved. Please fix the cells marked in red:\n\n' + json.message);
    } else {
      throw new Error((json && json.message) || 'Save failed');
    }
  }).catch(function(err){
    console.error('Save error', err);
    // Show error state on all pending cells
    keys.forEach(function(k){
      var it = pending[k];
      if (it && it.td) {
        it.td.classList.add('save-error');
      }
    });
    // Re-enable buttons
    editBtn.disabled = false;
    cancelBtn.disabled = false;
    var msg = 'Failed to save changes';
    if (err && err.message) msg += ': ' + err.message;
    alert(msg);
  });
});
    })();

/**
 * SSE: Real-time project checklist updates
 * Other users see changes instantly without refresh
 */
(function () {
  var table = document.querySelector('.project-table');
  if (!table) return;

  // Track cells currently being edited locally
  var editingCells = new Set();
  table.addEventListener('focusin', function (e) {
    var td = e.target.closest('td.editable');
    if (td) editingCells.add(td);
  });
  table.addEventListener('focusout', function (e) {
    var td = e.target.closest('td.editable');
    if (td) editingCells.delete(td);
  });

  // SSE logic: single EventSource for all projects
  var since = Math.floor(Date.now() / 1000) - 60; // start with last 60s
  var es;
  function getSelectedProjectId() {
    var selected = table.querySelector('tbody tr.is-selected');
    if (selected && selected.dataset.projectId) return selected.dataset.projectId;
    // fallback: first row
    var first = table.querySelector('tbody tr[data-project-id]');
    return first ? first.dataset.projectId : '';
  }
  function connectSSE() {
    var projectId = getSelectedProjectId();
    if (!projectId) return;
    var url = window.APP_BASE + '/pages/project_checklist/events.php?project_id=' + encodeURIComponent(projectId) + '&since=' + encodeURIComponent(since);
    if (es) es.close();
    es = new EventSource(url);

    es.addEventListener('projectUpdate', function (ev) {
      try {
        var payload = JSON.parse(ev.data || '{}');
        if (!payload.project_id || !payload.row) return;
        var row = table.querySelector('tr[data-project-id="' + payload.project_id + '"]');
        if (!row) return;
        var rowData = payload.row;
        // Update only cells not being edited
        row.querySelectorAll('td[data-col]').forEach(function (td) {
          if (editingCells.has(td)) return;
          var col = td.dataset.col;
          if (typeof rowData[col] === 'undefined') return;
          var newVal = String(rowData[col] ?? '');
          if (td.textContent.trim() !== newVal) {
            td.textContent = newVal;
            td.dataset.original = newVal;
            td.classList.add('sse-updated');
            setTimeout(function () {
              td.classList.remove('sse-updated');
            }, 1200);
          }
        });
        // Update since timestamp for next poll
        if (payload.updated_at && payload.updated_at > since) {
          since = payload.updated_at;
        }
      } catch (e) {
        console.warn('[SSE] parse error', e);
      }
    });

    es.addEventListener('heartbeat', function () {
      // no-op, just to keep connection alive
    });

    // On network/connection error, silently reconnect after a short delay.
    // The backend endpoint is intentionally short-lived, so frequent
    // reconnects are expected and shouldn't spam the console.
    es.onerror = function () {
      es.close();
      setTimeout(connectSSE, 3000);
    };
  }
  connectSSE();

  // highlight effect
  var style = document.createElement('style');
  style.textContent =
    '.sse-updated{background:#fff8b3!important;transition:background 1.2s;}';
  document.head.appendChild(style);
})();

          // Sync top and bottom horizontal scrollbars
          (function(){
            var topScroll = document.getElementById('topScrollbar');
            var tableContainer = document.querySelector('.table-container');
            var table = document.querySelector('.project-table');
            if (!topScroll || !tableContainer || !table) return;

            var topScrollInner = topScroll.querySelector('div');

            function updateTopScrollWidth(){
              // Set the inner div width to match the table width so scrollbar appears
              topScrollInner.style.width = table.scrollWidth + 'px';
            }

            // Two-way sync between top and bottom scrollbars
            topScroll.addEventListener('scroll', function(){ 
              tableContainer.scrollLeft = topScroll.scrollLeft; 
            });
            tableContainer.addEventListener('scroll', function(){ 
              topScroll.scrollLeft = tableContainer.scrollLeft; 
            });

            // Update on load and resize
            window.addEventListener('resize', updateTopScrollWidth);
            updateTopScrollWidth();

            // Use ResizeObserver if available to detect table width changes
            if (window.ResizeObserver) {
              var ro = new ResizeObserver(updateTopScrollWidth);
              ro.observe(table);
            }
            // Populate and sync assignments row
            var assignmentsWrapper = document.getElementById('assignmentsRowWrapper');
            function updateAssignmentsWidth(){ /* legacy wrapper only */ }
            if (assignmentsWrapper) {
              assignmentsWrapper.addEventListener('scroll', function(){ tableContainer.scrollLeft = assignmentsWrapper.scrollLeft; topScroll.scrollLeft = assignmentsWrapper.scrollLeft; });
              tableContainer.addEventListener('scroll', function(){ if(assignmentsWrapper) assignmentsWrapper.scrollLeft = tableContainer.scrollLeft; });
            }
            window.addEventListener('resize', updateAssignmentsWidth);
            updateAssignmentsWidth();
            if (window.ResizeObserver) {
              var ro2 = new ResizeObserver(updateAssignmentsWidth);
              ro2.observe(table);
            }

            async function renderAssignments(){
              try {
                var thead = table.querySelector('thead');
                if (!thead) return;
                var headerRow = thead.querySelector('tr.assignments-row');
                var titleRow = thead.querySelector('tr:last-child');
                if (!titleRow) return;
                if (!headerRow) {
                  headerRow = document.createElement('tr');
                  headerRow.className = 'assignments-row';
                  Array.from(titleRow.children).forEach(function(){
                    var th = document.createElement('th');
                    th.innerHTML = '<span class="assignment-chip empty">&nbsp;</span>';
                    headerRow.appendChild(th);
                  });
                  thead.insertBefore(headerRow, titleRow);
                  // create a thin separator row between assignments and header titles
                  var sepRow = thead.querySelector('tr.assignments-separator');
                  if (!sepRow) {
                    sepRow = document.createElement('tr');
                    sepRow.className = 'assignments-separator';
                    var sepTh = document.createElement('th');
                    try { sepTh.setAttribute('colspan', titleRow.children.length); } catch(e) {}
                    sepTh.innerHTML = '<div class="header-separator" aria-hidden="true"></div>';
                    sepRow.appendChild(sepTh);
                    thead.insertBefore(sepRow, titleRow);
                  }
                } else {
                  // ensure separator exists when headerRow already present
                  var existingSep = thead.querySelector('tr.assignments-separator');
                  if (!existingSep) {
                    var sepRow2 = document.createElement('tr');
                    sepRow2.className = 'assignments-separator';
                    var sepTh2 = document.createElement('th');
                    try { sepTh2.setAttribute('colspan', titleRow.children.length); } catch(e) {}
                    sepTh2.innerHTML = '<div class="header-separator" aria-hidden="true"></div>';
                    sepRow2.appendChild(sepTh2);
                    thead.insertBefore(sepRow2, titleRow);
                  }
                }
                // mark the title header so it can be offset when assignments are visible
                try {
                  if (headerRow) {
                    titleRow.classList.add('header-with-assignments');
                  } else {
                    titleRow.classList.remove('header-with-assignments');
                  }
                } catch(e) {}

                var aresp = await fetch('api/get_field_assignments.php?ts=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' });
                var aj = await aresp.json();
                var assignments = {}; var usersMap = {};
                if (aj && aj.success) { assignments = aj.assignments || {}; if (aj.user_map) usersMap = aj.user_map; }

                var headerCells = Array.from(titleRow.children);
                var assignCells = Array.from(headerRow.children);
                assignCells.forEach(function(cell, idx){
                  var headerText = (headerCells[idx] && headerCells[idx].textContent) ? headerCells[idx].textContent.trim() : '';
                  var key = headerText.toLowerCase();
                  var display = '';
                  if (key === 'project name') {
                    display = 'Field Assignment >>>';
                  } else if (key !== 'status') {
                    var uid = (assignments && assignments[key]) ? assignments[key] : null;
                    if (uid) {
                      var full = (usersMap && usersMap[uid]) ? usersMap[uid] : ('User #' + uid);
                      display = (full || '').toString().trim().split(/\s+/)[0] || full;
                    }
                  }
                  var pill = cell.querySelector('.assignment-chip');
                  if (!pill) {
                    pill = document.createElement('span');
                    pill.className = 'assignment-chip';
                    cell.innerHTML = ''; cell.appendChild(pill);
                  }
                  if (display) {
                    pill.textContent = display;
                    pill.classList.remove('empty');
                    var palette = ['#0f172a','#0369a1','#10b981','#7c3aed','#ef4444','#f59e0b','#db2777','#059669','#1e40af','#065f46'];
                    var idx = 0;
                    try { idx = Math.abs(parseInt(assignments[key],10)) % palette.length; } catch(e) { idx = (display.length || 1) % palette.length; }
                    pill.style.color = palette[idx];
                    pill.style.fontSize = '14px';
                    pill.style.fontWeight = '700';
                  } else {
                    pill.textContent = '';
                    pill.classList.add('empty');
                    pill.style.color = 'transparent';
                  }
                });
              } catch(e) { console.warn('renderAssignments error', e); }
            }
            window.refreshFieldAssignments = renderAssignments;
            renderAssignments();
          })();

