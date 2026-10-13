var PAGE_DATA = JSON.parse(document.getElementById('page-data').textContent || '{}');

(function(){
    var modal = document.getElementById('permModal');
    var closeBtn = document.getElementById('permCloseBtn');
    var cancelBtn = document.getElementById('permCancelBtn');
    var saveBtn = document.getElementById('permSaveBtn');
    var titleEl = document.getElementById('permModalTitle');
    var employeeNameEl = document.getElementById('permEmployeeName');
    var userIdInput = document.getElementById('permUserId');
    var statusEl = document.getElementById('permStatus');
    var pagesBody = document.getElementById('permPagesBody');
    var selectAllAccess = null;
    var selectAllEdit = null;

    var adminConfirm = document.getElementById('permAdminPanelConfirm');
    var adminAllowBtn = document.getElementById('permAdminPanelAllowBtn');
    var adminRemoveBtn = document.getElementById('permAdminPanelRemoveBtn');
    var pendingAdminDecision = null;

    function requestAdminPanelConfirm(cb) {
        pendingAdminDecision = cb;
        if (!adminConfirm) {
            // Safety fallback
            cb(false);
            return;
        }
        adminConfirm.classList.add('is-open');
        adminConfirm.setAttribute('aria-hidden', 'false');
    }

    function resolveAdminPanelConfirm(allow) {
        if (adminConfirm) {
            adminConfirm.classList.remove('is-open');
            adminConfirm.setAttribute('aria-hidden', 'true');
        }
        var cb = pendingAdminDecision;
        pendingAdminDecision = null;
        if (typeof cb === 'function') cb(!!allow);
    }

    if (adminAllowBtn) adminAllowBtn.addEventListener('click', function(){ resolveAdminPanelConfirm(true); });
    if (adminRemoveBtn) adminRemoveBtn.addEventListener('click', function(){ resolveAdminPanelConfirm(false); });
    if (adminConfirm) adminConfirm.addEventListener('click', function(e){ if (e.target === adminConfirm) resolveAdminPanelConfirm(false); });

    var pageKeys = PAGE_DATA.pageKeys;
    var pageLabels = PAGE_DATA.pageLabels;

    function prettyLabel(key) {
        if (!key) return '';
        if (pageLabels && Object.prototype.hasOwnProperty.call(pageLabels, key)) return pageLabels[key];
        // Unknown key (registered by access_gate.php but never added to
        // config/pages.php): guess the same way portal_page_label() does.
        return String(key).replace(/_/g, ' ').replace(/\b\w/g, function(c){ return c.toUpperCase(); });
    }

    // 'user' edits one employee's overrides; 'role' edits the defaults for a
    // whole role. Both drive the same grid, so only the endpoints differ.
    var permMode = 'user';
    var permRole = '';

    function openModal(userId, name) {
        if (!modal) return;
        permMode = 'user';
        permRole = '';
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        userIdInput.value = userId;
        employeeNameEl.textContent = name;
        var labelEl = document.querySelector('.perm-employee-label');
        if (labelEl) labelEl.textContent = 'Employee:';
        titleEl.textContent = 'Manage Access Permissions';
        if (statusEl) statusEl.textContent = 'Loading...';
        if (pagesBody) pagesBody.innerHTML = '';
        if (selectAllAccess) { selectAllAccess.checked = false; selectAllAccess.indeterminate = false; }
        if (selectAllEdit) { selectAllEdit.checked = false; selectAllEdit.indeterminate = false; }

        var url = '../api/get_user_permissions.php?user_id=' + encodeURIComponent(userId);
        fetch(url, { credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(json){
                if (!json || !json.success) {
                    throw new Error((json && (json.error || json.message)) || 'Failed to load permissions');
                }
                if (statusEl) statusEl.textContent = '';
                renderRows(json.pages || []);
                syncSelectAllStates();
            })
            .catch(function(err){
                if (statusEl) statusEl.textContent = err.message || 'Failed to load permissions';
            });
    }

    function openRoleModal(role, label) {
        if (!modal) return;
        permMode = 'role';
        permRole = role;
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        userIdInput.value = '';
        employeeNameEl.textContent = label;
        var labelEl = document.querySelector('.perm-employee-label');
        if (labelEl) labelEl.textContent = 'Role:';
        titleEl.textContent = 'Role Default Permissions';
        if (statusEl) statusEl.textContent = 'Loading...';
        if (pagesBody) pagesBody.innerHTML = '';
        if (selectAllAccess) { selectAllAccess.checked = false; selectAllAccess.indeterminate = false; }
        if (selectAllEdit) { selectAllEdit.checked = false; selectAllEdit.indeterminate = false; }

        fetch('../api/get_role_permissions.php?role=' + encodeURIComponent(role), { credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(json){
                if (!json || !json.success) {
                    throw new Error((json && (json.error || json.message)) || 'Failed to load role permissions');
                }
                if (statusEl) statusEl.textContent = '';
                renderRows(json.pages || []);
                syncSelectAllStates();
            })
            .catch(function(err){
                if (statusEl) statusEl.textContent = err.message || 'Failed to load role permissions';
            });
    }

    function closeModal() {
        if (!modal) return;
        permMode = 'user';
        permRole = '';
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        if (statusEl) statusEl.textContent = '';
        if (pagesBody) pagesBody.innerHTML = '';
        userIdInput.value = '';
        selectAllAccess = null;
        selectAllEdit = null;
        pendingAdminDecision = null;
        if (adminConfirm) {
            adminConfirm.classList.remove('is-open');
            adminConfirm.setAttribute('aria-hidden', 'true');
        }
    }

    function syncSelectAllStates(){
        if (!pagesBody) return;
        if (!selectAllAccess) selectAllAccess = document.getElementById('permSelectAllAccess');
        if (!selectAllEdit) selectAllEdit = document.getElementById('permSelectAllEdit');
        var accessBoxes = Array.prototype.slice.call(pagesBody.querySelectorAll('input.perm-access'))
            .filter(function(b){
                var row = b.closest && b.closest('.perm-grid-row');
                return !(row && row.getAttribute('data-page-key') === 'admin_panel');
            });
        var editBoxes = Array.prototype.slice.call(pagesBody.querySelectorAll('input.perm-edit'));

        if (selectAllAccess) {
            var totalA = accessBoxes.length;
            var checkedA = accessBoxes.filter(function(b){ return b.checked; }).length;
            selectAllAccess.checked = totalA > 0 && checkedA === totalA;
            selectAllAccess.indeterminate = checkedA > 0 && checkedA < totalA;
        }

        if (selectAllEdit) {
            var totalE = editBoxes.length;
            var checkedE = editBoxes.filter(function(b){ return b.checked && !b.disabled; }).length;
            var eligibleE = editBoxes.filter(function(b){ return !b.disabled; }).length;
            selectAllEdit.checked = eligibleE > 0 && checkedE === eligibleE;
            selectAllEdit.indeterminate = checkedE > 0 && checkedE < eligibleE;
        }
    }

    function renderRows(pages) {
        if (!pagesBody) return;
        pagesBody.innerHTML = '';

        var byKey = {};
        pages.forEach(function(p){ byKey[p.page_key] = p; });

        // Admin Panel first (if present)
        function renderOne(key) {
            var p = byKey[key] || { page_key: key, can_access: false, can_edit: false };
            
            var row = document.createElement('div');
            row.className = 'perm-grid-row';
            row.setAttribute('data-page-key', key);
            if (key === 'admin_panel') {
                row.classList.add('is-admin-panel');
            }

            var labelDiv = document.createElement('div');
            var label = document.createElement('span');
            label.className = 'perm-page-label';
            label.textContent = prettyLabel(key);
            labelDiv.appendChild(label);

            if (key === 'admin_panel') {
                var badge = document.createElement('span');
                badge.className = 'perm-badge';
                badge.textContent = 'Admin';
                labelDiv.appendChild(badge);
            }

            var accessDiv = document.createElement('div');
            var accessCb = document.createElement('input');
            accessCb.type = 'checkbox';
            accessCb.className = 'perm-checkbox perm-access';
            accessCb.checked = !!p.can_access;
            accessDiv.appendChild(accessCb);

            // Confirmation when enabling Admin Panel access
            if (key === 'admin_panel') {
                accessCb.addEventListener('change', function(){
                    if (accessCb.checked) {
                        // Immediately revert and ask
                        accessCb.checked = false;
                        requestAdminPanelConfirm(function(allow){
                            if (allow) {
                                accessCb.checked = true;
                            }
                            syncSelectAllStates();
                        });
                    } else {
                        syncSelectAllStates();
                    }
                });
            }

            var editDiv = document.createElement('div');
            // Admin Panel is an access-only flag (no Edit checkbox).
            var editCb = null;
            if (key !== 'admin_panel') {
                editCb = document.createElement('input');
                editCb.type = 'checkbox';
                editCb.className = 'perm-checkbox perm-edit';
                editCb.checked = !!p.can_edit;

                if (!accessCb.checked) {
                    editCb.checked = false;
                    editCb.disabled = true;
                }

                accessCb.addEventListener('change', function(){
                    if (!accessCb.checked) {
                        editCb.checked = false;
                        editCb.disabled = true;
                    } else {
                        editCb.disabled = false;
                        // Do not auto-check Edit
                        editCb.checked = false;
                    }
                    syncSelectAllStates();
                });

                editCb.addEventListener('change', function(){
                    syncSelectAllStates();
                });

                editDiv.appendChild(editCb);
            } else {
                // keep the grid aligned
                editDiv.innerHTML = '';
            }

            row.appendChild(labelDiv);
            row.appendChild(accessDiv);
            row.appendChild(editDiv);
            pagesBody.appendChild(row);

            return { accessCb: accessCb, editCb: editCb };
        }

        if (pageKeys.indexOf('admin_panel') !== -1) {
            renderOne('admin_panel');

            var spacer = document.createElement('div');
            spacer.className = 'perm-grid-spacer';
            pagesBody.appendChild(spacer);
        }

        // Insert Select All row under Admin Panel
        var selectRow = document.createElement('div');
        selectRow.className = 'perm-grid-row select-all-row';

        var saLabel = document.createElement('div');
        saLabel.textContent = 'Select All';
        selectRow.appendChild(saLabel);

        var saAccessDiv = document.createElement('div');
        var saAccess = document.createElement('input');
        saAccess.type = 'checkbox';
        saAccess.className = 'perm-checkbox';
        saAccess.id = 'permSelectAllAccess';
        saAccess.setAttribute('aria-label', 'Select all access');
        saAccessDiv.appendChild(saAccess);
        selectRow.appendChild(saAccessDiv);

        var saEditDiv = document.createElement('div');
        var saEdit = document.createElement('input');
        saEdit.type = 'checkbox';
        saEdit.className = 'perm-checkbox';
        saEdit.id = 'permSelectAllEdit';
        saEdit.setAttribute('aria-label', 'Select all edit');
        saEditDiv.appendChild(saEdit);
        selectRow.appendChild(saEditDiv);

        pagesBody.appendChild(selectRow);

        // Wire select-all handlers (per render to avoid duplicate listeners)
        selectAllAccess = saAccess;
        selectAllEdit = saEdit;

        selectAllAccess.addEventListener('change', function(){
            if (!pagesBody) return;
            var accessBoxes = pagesBody.querySelectorAll('input.perm-access');
            var editBoxes = pagesBody.querySelectorAll('input.perm-edit');

            // Select All must never toggle Admin Panel.
            accessBoxes.forEach(function(b){
                var row = b.closest && b.closest('.perm-grid-row');
                var pageKey = row ? row.getAttribute('data-page-key') : '';
                if (pageKey === 'admin_panel') return;
                b.checked = !!selectAllAccess.checked;
            });

            editBoxes.forEach(function(eb){
                var pageKey = (eb.closest && eb.closest('.perm-grid-row') && eb.closest('.perm-grid-row').getAttribute('data-page-key')) || '';
                if (!selectAllAccess.checked) {
                    eb.checked = false;
                    eb.disabled = true;
                } else {
                    if (pageKey !== 'admin_panel') eb.disabled = false;
                }
            });
            syncSelectAllStates();
        });

        selectAllEdit.addEventListener('change', function(){
            if (!pagesBody) return;
            var accessBoxes = pagesBody.querySelectorAll('input.perm-access');
            var editBoxes = pagesBody.querySelectorAll('input.perm-edit');

            if (selectAllEdit.checked) {
                accessBoxes.forEach(function(ab){
                    var row = ab.closest && ab.closest('.perm-grid-row');
                    var pageKey = row ? row.getAttribute('data-page-key') : '';
                    if (pageKey === 'admin_panel') return;
                    ab.checked = true;
                });
                editBoxes.forEach(function(eb){
                    var row = eb.closest && eb.closest('.perm-grid-row');
                    var pageKey = row ? row.getAttribute('data-page-key') : '';
                    if (pageKey === 'admin_panel') return;
                    eb.disabled = false;
                    eb.checked = true;
                });
            } else {
                editBoxes.forEach(function(eb){ if (!eb.disabled) eb.checked = false; });
            }

            syncSelectAllStates();
        });

        // Render remaining pages (excluding admin_panel)
        pageKeys.forEach(function(key){
            if (key === 'admin_panel') return;
            renderOne(key);
        });
    }

    var userTable = document.getElementById('permUserTable');
    if (userTable) userTable.addEventListener('click', function(e){
        var btn = e.target.closest('.btn-manage-access');
        if (!btn) return;
        var row = btn.closest('tr[data-user-id]');
        if (!row) return;
        openModal(row.getAttribute('data-user-id'), row.getAttribute('data-user-name') || '');
    });

    var roleTable = document.getElementById('permRoleTable');
    if (roleTable) roleTable.addEventListener('click', function(e){
        var btn = e.target.closest('.btn-manage-role');
        if (!btn) return;
        var row = btn.closest('tr[data-role]');
        if (!row) return;
        var roleKey = row.getAttribute('data-role');
        var cell = row.querySelector('td');
        openRoleModal(roleKey, cell ? cell.textContent.trim() : roleKey);
    });

    // Select-all handlers are attached when rows are rendered.

    function gatherPayload() {
        var rows = pagesBody ? pagesBody.querySelectorAll('.perm-grid-row[data-page-key]') : [];
        var out = [];
        rows.forEach(function(r){
            var key = r.getAttribute('data-page-key');
            var access = r.querySelector('input.perm-access');
            var edit = r.querySelector('input.perm-edit');
            out.push({
                page_key: key,
                can_access: access ? !!access.checked : false,
                can_edit: edit ? (!!edit.checked && !edit.disabled) : false
            });
        });
        return out;
    }

    if (saveBtn) saveBtn.addEventListener('click', function(){
        var fd = new FormData();
        var url;

        if (permMode === 'role') {
            if (!permRole) return;
            url = '../api/save_role_permissions.php';
            fd.append('role', permRole);
        } else {
            var userId = userIdInput.value;
            if (!userId) return;
            url = '../api/save_user_permissions.php';
            fd.append('user_id', userId);
        }

        if (statusEl) statusEl.textContent = 'Saving...';
        saveBtn.disabled = true;
        fd.append('permissions', JSON.stringify(gatherPayload()));

        fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(json){
                if (!json || !json.success) {
                    throw new Error((json && (json.error || json.message)) || 'Save failed');
                }
                if (statusEl) statusEl.textContent = 'Saved successfully';
                // Role changes alter the counts in the table behind the modal.
                var wasRole = permMode === 'role';
                setTimeout(function(){
                    closeModal();
                    if (wasRole) window.location.reload();
                }, 500);
            })
            .catch(function(err){
                if (statusEl) statusEl.textContent = err.message || 'Save failed';
            })
            .finally(function(){
                saveBtn.disabled = false;
            });
    });

    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    if (modal) modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && modal && modal.classList.contains('is-open')) closeModal(); });
})();
