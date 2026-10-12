/**
 * Equipment Details — new/edit issue modals, the edited-copy history chain
 * toggle, the full-viewport pictures viewer, and the equipment-switcher
 * ribbon.
 *
 * Reads { allEquipments, equipmentId } from the page-data JSON island (set
 * by portal_start()'s page_data option) in place of PHP-interpolated
 * <script> variables.
 */
// Modal open/close logic
const newIssueBtn = document.getElementById('new-issue-btn');
const newIssueModal = document.getElementById('newIssueModal');
const closeNewIssueModal = document.getElementById('closeNewIssueModal');
const cancelNewIssue = document.getElementById('cancelNewIssue');
const issueDateInput = document.getElementById('issue_date_reported');

// Edit modal elements
const editIssueModal = document.getElementById('editIssueModal');
const closeEditIssueModal = document.getElementById('closeEditIssueModal');
const cancelEditIssue = document.getElementById('cancelEditIssue');
const editIssueForm = document.getElementById('editIssueForm');
const saveEditIssueBtn = document.getElementById('saveEditIssue');
const editIssueError = document.getElementById('editIssueError');
const editTopFieldsBtn = document.getElementById('editTopFieldsBtn');

function openNewIssueModal() {
    if (newIssueModal) {
        newIssueModal.style.display = 'flex';
        newIssueModal.setAttribute('aria-hidden', 'false');
        if (issueDateInput) {
            const now = new Date();
            const pad = n => n.toString().padStart(2, '0');
            const local = now.getFullYear() + '-' + pad(now.getMonth()+1) + '-' + pad(now.getDate()) + 'T' + pad(now.getHours()) + ':' + pad(now.getMinutes());
            issueDateInput.value = local;
        }
        setTimeout(() => {
            const first = document.getElementById('issue_reported_issues');
            if (first) first.focus();
        }, 100);
    }
}

function closeNewIssueModalFn() {
    if (newIssueModal) {
        newIssueModal.style.display = 'none';
        newIssueModal.setAttribute('aria-hidden', 'true');
        document.getElementById('newIssueForm').reset();
        document.getElementById('newIssueError').style.display = 'none';
    }
}

function openEditIssueModal(rowData) {
    if (editIssueModal && rowData) {
        // Set issue ID
        document.getElementById('edit_issue_id').value = rowData.id || '';
        
        // Set field values
        document.getElementById('edit_date_reported').value = formatDateTimeLocal(rowData.date_reported);
        document.getElementById('edit_original_date_reported').value = rowData.date_reported;
        document.getElementById('edit_reported_by').value = rowData.reported_by || '';
        document.getElementById('edit_reported_issues').value = rowData.reported_issues || '';
        document.getElementById('edit_equipment_location').value = rowData.equipment_location || '';
        document.getElementById('edit_operating_condition').value = rowData.operating_condition || '';
        // store original operating condition so we can restore if user cancels edit
        var origOp = document.getElementById('edit_original_operating_condition');
        if (origOp) origOp.value = rowData.operating_condition || '';
        document.getElementById('edit_mechanic_diagnosis').value = rowData.mechanic_diagnosis || '';
        document.getElementById('edit_equipment_hours').value = (rowData.equipment_hours_at_repair !== undefined && rowData.equipment_hours_at_repair !== null) ? rowData.equipment_hours_at_repair : '';
        document.getElementById('edit_date_repaired').value = formatDateTimeLocal(rowData.date_repaired);
        document.getElementById('edit_repair_mechanic').value = rowData.repair_mechanic || '';
        document.getElementById('edit_parts_fixed').value = rowData.parts_fixed || '';
        // Populate existing pictures list (store raw value and render thumbnails/links)
        document.getElementById('edit_existing_pictures').value = rowData.pictures || '';
        const previewDiv = document.getElementById('edit_pictures_preview');
        if (previewDiv) {
            previewDiv.innerHTML = '';
            const pics = (rowData.pictures || '').toString();
            if (pics.trim() !== '') {
                // Assume comma-separated URLs
                pics.split(',').map(s=>s.trim()).filter(Boolean).forEach(function(url){
                    try {
                        const a = document.createElement('a');
                        a.href = url;
                        a.target = '_blank';
                        const img = document.createElement('img');
                        img.src = url;
                        img.style.width = '80px';
                        img.style.height = '60px';
                        img.style.objectFit = 'cover';
                        img.style.borderRadius = '6px';
                        img.alt = 'pic';
                        a.appendChild(img);
                        previewDiv.appendChild(a);
                    } catch (e) {
                        // ignore invalid urls
                    }
                });
            }
        }
        
        // Ensure top fields are disabled/readonly
        document.getElementById('edit_date_reported').readOnly = true;
        document.getElementById('edit_reported_by').readOnly = true;
        document.getElementById('edit_reported_issues').readOnly = true;
        document.getElementById('edit_equipment_location').readOnly = true;
        // Make operating condition display-only in the edit modal
        var opSel = document.getElementById('edit_operating_condition');
        if (opSel) opSel.disabled = true;
        
        // Reset Edit button text
        const editBtn = document.getElementById('editTopFieldsBtn');
        if (editBtn) editBtn.textContent = 'Edit';
        
        // Reset save button text
        const saveBtn = document.getElementById('saveEditIssue');
        if (saveBtn) saveBtn.textContent = 'Update Issue';
        
        editIssueModal.style.display = 'flex';
        editIssueModal.setAttribute('aria-hidden', 'false');
    }
}

function closeEditIssueModalFn() {
    if (editIssueModal) {
        editIssueModal.style.display = 'none';
        editIssueModal.setAttribute('aria-hidden', 'true');
        editIssueForm.reset();
        editIssueError.style.display = 'none';
    }
}

// Handle Edit button for top fields
if (editTopFieldsBtn) {
    editTopFieldsBtn.addEventListener('click', function() {
        const dateReported = document.getElementById('edit_date_reported');
        const reportedBy = document.getElementById('edit_reported_by');
        const reportedIssues = document.getElementById('edit_reported_issues');
        const equipmentLocation = document.getElementById('edit_equipment_location');
        
        var opSel = document.getElementById('edit_operating_condition');
        if (dateReported.readOnly) {
            // Enable editing
            dateReported.readOnly = false;
            reportedBy.readOnly = false;
            reportedIssues.readOnly = false;
            equipmentLocation.readOnly = false;
            if (opSel) opSel.disabled = false;
            editTopFieldsBtn.textContent = 'Cancel Edit';
            
            // Update button text to indicate it will create a copy
            if (saveEditIssueBtn) {
                saveEditIssueBtn.textContent = 'Save edited copy';
            }
        } else {
            // Disable editing and restore original values
            dateReported.readOnly = true;
            reportedBy.readOnly = true;
            reportedIssues.readOnly = true;
            equipmentLocation.readOnly = true;
            if (opSel) {
                opSel.disabled = true;
                var orig = document.getElementById('edit_original_operating_condition');
                if (orig && orig.value !== undefined) opSel.value = orig.value;
            }
            editTopFieldsBtn.textContent = 'Edit';
            
            // Restore original values from the form data
            const originalDate = document.getElementById('edit_original_date_reported').value;
            if (originalDate) {
                dateReported.value = formatDateTimeLocal(originalDate);
            }
            // Note: We'd need to store original values if we want to restore them fully
            // For now, just disable the fields
            
            // Reset button text
            if (saveEditIssueBtn) {
                saveEditIssueBtn.textContent = 'Update Issue';
            }
        }
    });
}

function formatDateTimeLocal(dateStr) {
    // Return date-only string YYYY-MM-DD for date inputs (no time)
    if (!dateStr) return '';
    try {
        const date = new Date(dateStr);
        const pad = n => n.toString().padStart(2, '0');
        return date.getFullYear() + '-' + pad(date.getMonth()+1) + '-' + pad(date.getDate());
    } catch (e) {
        return '';
    }
}

if (newIssueBtn) newIssueBtn.addEventListener('click', openNewIssueModal);
if (closeNewIssueModal) closeNewIssueModal.addEventListener('click', closeNewIssueModalFn);
if (cancelNewIssue) cancelNewIssue.addEventListener('click', closeNewIssueModalFn);
if (newIssueModal) newIssueModal.addEventListener('click', function(e){ if (e.target === newIssueModal) closeNewIssueModalFn(); });

if (closeEditIssueModal) closeEditIssueModal.addEventListener('click', closeEditIssueModalFn);
if (cancelEditIssue) cancelEditIssue.addEventListener('click', closeEditIssueModalFn);
if (editIssueModal) editIssueModal.addEventListener('click', function(e){ if (e.target === editIssueModal) closeEditIssueModalFn(); });

// Handle delete issue button
const deleteEditIssueBtn = document.getElementById('deleteEditIssue');
if (deleteEditIssueBtn) {
    deleteEditIssueBtn.addEventListener('click', function() {
        const issueId = document.getElementById('edit_issue_id').value;
        if (!issueId) {
            alert('Invalid issue ID.');
            return;
        }
        
        // Show confirmation dialog
        if (confirm('Are you sure you want to delete this issue? This action cannot be undone.')) {
            // Disable the button and show loading state
            deleteEditIssueBtn.disabled = true;
            deleteEditIssueBtn.textContent = 'Deleting...';
            
            // Send delete request
            const fd = new FormData();
            fd.append('issue_id', issueId);
            
            fetch('../../api/delete_equipment_issue.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(async r => {
                    const text = await r.text();
                    try {
                        return JSON.parse(text);
                    } catch (err) {
                        console.error('Delete issue API returned non-JSON:', text);
                        alert('Server error while deleting issue: ' + (text || 'empty response'));
                        throw new Error('InvalidJSON');
                    }
                })
                .then(res => {
                    if (!res.success) {
                        alert(res.message || 'Failed to delete issue.');
                        deleteEditIssueBtn.disabled = false;
                        deleteEditIssueBtn.textContent = 'Delete Issue';
                        return;
                    }
                    // Close modal and reload page
                    closeEditIssueModalFn();
                    window.location.href = window.location.pathname + window.location.search;
                })
                .catch(() => {
                    // If we errored after showing server text, keep UX consistent
                    deleteEditIssueBtn.disabled = false;
                    deleteEditIssueBtn.textContent = 'Delete Issue';
                });
        }
    });
}

document.querySelectorAll('.equipment-history-edit-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const row = this.closest('.equipment-history-row');
        if (row) {
            const rowDataStr = row.getAttribute('data-row');
            if (rowDataStr) {
                try {
                    const rowData = JSON.parse(rowDataStr);
                    openEditIssueModal(rowData);
                } catch (e) {
                    console.error('Error parsing row data:', e);
                }
            }
        }
    });
});

// Handle clicking on edited copy badge to show/hide all previous versions
document.addEventListener('click', function(e) {
    if (e.target && e.target.classList.contains('equipment-copy-toggle')) {
        e.preventDefault();
        e.stopPropagation();
        const currentRow = e.target.closest('.equipment-history-row');
        if (currentRow) {
            const originalId = currentRow.getAttribute('data-original-id');
            if (originalId) {
                // Build the chain of all previous versions by following original_issue_id
                const allPreviousRows = [];
                let currentId = originalId;
                const processedIds = new Set();
                
                while (currentId && !processedIds.has(currentId)) {
                    processedIds.add(currentId);
                    const row = document.querySelector('.equipment-history-row[data-issue-id="' + currentId + '"]');
                    if (row) {
                        allPreviousRows.push(row);
                        // Check if this row also has a previous version
                        const rowOriginalId = row.getAttribute('data-original-id');
                        if (rowOriginalId) {
                            currentId = rowOriginalId;
                        } else {
                            break; // Reached the original
                        }
                    } else {
                        break;
                    }
                }
                
                if (allPreviousRows.length > 0) {
                    // Check if any previous rows are currently visible
                    const anyVisible = allPreviousRows.some(row => !row.classList.contains('equipment-history-original-hidden'));
                    
                    if (anyVisible) {
                        // Hide all previous versions
                        allPreviousRows.forEach(row => {
                            row.classList.add('equipment-history-original-hidden');
                        });
                    } else {
                        // Show all previous versions in order
                        let insertAfter = currentRow;
                        allPreviousRows.forEach(row => {
                            row.classList.remove('equipment-history-original-hidden');
                            insertAfter.insertAdjacentElement('afterend', row);
                            insertAfter = row;
                        });
                    }
                }
            }
        }
    }
});

document.addEventListener('keydown', function(e){ 
    if (e.key === 'Escape') {
        if (newIssueModal && newIssueModal.style.display === 'flex') closeNewIssueModalFn();
        if (editIssueModal && editIssueModal.style.display === 'flex') closeEditIssueModalFn();
    }
});

// AJAX submit for new issue form
const newIssueForm = document.getElementById('newIssueForm');
const saveNewIssueBtn = document.getElementById('saveNewIssue');
const newIssueError = document.getElementById('newIssueError');
if (newIssueForm) {
    newIssueForm.addEventListener('submit', function(e) {
        e.preventDefault();
        if (saveNewIssueBtn) { saveNewIssueBtn.disabled = true; saveNewIssueBtn.textContent = 'Saving...'; }
        if (newIssueError) { newIssueError.style.display = 'none'; newIssueError.textContent = ''; }
        const fd = new FormData(newIssueForm);
        fetch('../../api/add_equipment_issue.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(async r => {
                const text = await r.text();
                try {
                    return JSON.parse(text);
                } catch (err) {
                    console.error('Add issue API returned non-JSON:', text);
                    if (newIssueError) { newIssueError.textContent = 'Server error: ' + (text || 'empty response'); newIssueError.style.display = 'block'; }
                    throw new Error('InvalidJSON');
                }
            })
            .then(res => {
                if (!res.success) {
                    if (newIssueError) { newIssueError.textContent = res.message || 'Failed to save issue.'; newIssueError.style.display = 'block'; }
                    return;
                }
                closeNewIssueModalFn();
                window.location.href = window.location.pathname + window.location.search;
            })
            .catch(() => {
                if (newIssueError) { newIssueError.textContent = 'Network error while saving.'; newIssueError.style.display = 'block'; }
            })
            .finally(() => {
                if (saveNewIssueBtn) { saveNewIssueBtn.disabled = false; saveNewIssueBtn.textContent = 'Save'; }
            });
    });
}

// AJAX submit for edit issue form
if (editIssueForm) {
    editIssueForm.addEventListener('submit', function(e) {
        e.preventDefault();
        if (saveEditIssueBtn) { saveEditIssueBtn.disabled = true; saveEditIssueBtn.textContent = 'Saving...'; }
        if (editIssueError) { editIssueError.style.display = 'none'; editIssueError.textContent = ''; }
        
        const dateReported = document.getElementById('edit_date_reported');
        const issueId = document.getElementById('edit_issue_id').value;
        const isTopFieldsEditable = !dateReported.readOnly;
        
            if (isTopFieldsEditable) {
            // Top fields are editable, so create a new copy
            const fd = new FormData(editIssueForm);
            // Ensure equipment hours (edit-only field) are NOT sent when creating a new copy
            if (fd.delete) try { fd.delete('equipment_hours_at_repair'); } catch(e){}
            else if (fd.set) fd.set('equipment_hours_at_repair','');
            fd.append('is_edited_copy', '1');
            fd.append('original_issue_id', issueId); // Track the original issue ID
            fetch('../../api/add_equipment_issue.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(r => r.json())
                .then(res => {
                    if (!res.success) {
                        if (editIssueError) { editIssueError.textContent = res.message || 'Failed to save edited copy.'; editIssueError.style.display = 'block'; }
                        return;
                    }
                    closeEditIssueModalFn();
                    window.location.href = window.location.pathname + window.location.search;
                })
                .catch(() => {
                    if (editIssueError) { editIssueError.textContent = 'Network error while saving.'; editIssueError.style.display = 'block'; }
                })
                .finally(() => {
                    if (saveEditIssueBtn) { saveEditIssueBtn.disabled = false; saveEditIssueBtn.textContent = 'Save edited copy'; }
                });
        } else {
            // Top fields are readonly, so update existing issue
            const updateFd = new FormData();
            updateFd.append('issue_id', issueId);
            updateFd.append('equipment_id', document.getElementById('edit_equipment_id').value || '');
            updateFd.append('operating_condition', document.getElementById('edit_operating_condition').value || '');
            updateFd.append('mechanic_diagnosis', document.getElementById('edit_mechanic_diagnosis').value || '');
            updateFd.append('date_repaired', document.getElementById('edit_date_repaired').value || '');
            updateFd.append('equipment_hours_at_repair', document.getElementById('edit_equipment_hours').value || '');
            updateFd.append('repair_mechanic', document.getElementById('edit_repair_mechanic').value || '');
            updateFd.append('parts_fixed', document.getElementById('edit_parts_fixed').value || '');
            // Optional: condition after repair — if provided, send separately so it can update equipment condition without overwriting original issue condition
            var afterCondEl = document.getElementById('edit_condition_after');
            if (afterCondEl && afterCondEl.value) {
                updateFd.append('condition_after_repair', afterCondEl.value);
            }

            // First, update the issue record (robustly parse response and show server text on failure)
            fetch('../../api/update_equipment_issue.php', { method: 'POST', body: updateFd, credentials: 'same-origin' })
                .then(async r => {
                    const text = await r.text();
                    try {
                        return JSON.parse(text);
                    } catch (err) {
                        console.error('Update issue API returned non-JSON:', text);
                        if (editIssueError) { editIssueError.textContent = 'Server error: ' + (text || 'empty response'); editIssueError.style.display = 'block'; }
                        throw new Error('InvalidJSON');
                    }
                })
                .then(async res => {
                    if (!res.success) {
                        if (editIssueError) { editIssueError.textContent = res.message || 'Failed to update issue.'; editIssueError.style.display = 'block'; }
                        return;
                    }

                    // After update, check for selected files to upload
                    const fileInput = document.getElementById('edit_pictures_input');
                    if (fileInput && fileInput.files && fileInput.files.length > 0) {
                        const files = Array.from(fileInput.files);
                        const fdUpload = new FormData();
                        fdUpload.append('equipment_id', document.getElementById('edit_equipment_id').value || '');
                        fdUpload.append('field', 'issue');
                        // append as files[] so server handles multiple
                        files.forEach(function(f){ fdUpload.append('files[]', f); });

                        try {
                            const uplResp = await fetch('../../api/add_equipment_upload.php', { method: 'POST', body: fdUpload, credentials: 'same-origin' });
                            const uplJson = await uplResp.json();
                            if (uplJson && uplJson.success && Array.isArray(uplJson.uploaded) && uplJson.uploaded.length > 0) {
                                // Append uploaded URLs to pictures column for this issue
                                const existing = document.getElementById('edit_existing_pictures').value || '';
                                const combined = existing ? (existing + ',' + uplJson.uploaded.join(',')) : uplJson.uploaded.join(',');
                                const fdFinal = new FormData();
                                fdFinal.append('issue_id', issueId);
                                fdFinal.append('pictures', combined);
                                // send a quick update to add pictures to the issue
                                await fetch('../../api/update_equipment_issue.php', { method: 'POST', body: fdFinal, credentials: 'same-origin' });
                            }
                        } catch (e) {
                            console.error('Upload error', e);
                        }
                    }

                    closeEditIssueModalFn();
                    window.location.href = window.location.pathname + window.location.search;
                })
                .catch(() => {
                    if (editIssueError) { editIssueError.textContent = 'Network error while saving.'; editIssueError.style.display = 'block'; }
                })
                .finally(() => {
                    if (saveEditIssueBtn) { saveEditIssueBtn.disabled = false; saveEditIssueBtn.textContent = 'Update Issue'; }
                });
        }
    });
}

// Sidebar toggle handlers
(function(){
    // Toggle users sub-nav
    var usersToggle = document.getElementById('usersToggle');
    var usersGroup = document.getElementById('usersGroup');
    if (usersToggle && usersGroup) {
        usersToggle.addEventListener('click', function(){
            usersGroup.classList.toggle('open');
        });
    }
})();

(function(){
    var modal = document.getElementById('picturesModal');
    var imgEl = document.getElementById('picturesModalImg');
    var prevBtn = document.getElementById('picturesPrev');
    var nextBtn = document.getElementById('picturesNext');
    var closeBtn = document.getElementById('picturesClose');
    var currentList = [];
    var currentIndex = 0;

    function showIndex(i) {
        if (!currentList || currentList.length === 0) return;
        if (i < 0) i = 0;
        if (i >= currentList.length) i = currentList.length - 1;
        currentIndex = i;
        imgEl.src = currentList[currentIndex];
    }

    document.querySelectorAll('.view-pictures-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            var picsData = btn.getAttribute('data-pictures') || '[]';
            try { currentList = JSON.parse(picsData); } catch(e){ currentList = []; }
            if (!Array.isArray(currentList) || currentList.length === 0) return;
            // Normalize possible relative URLs stored in DB — ensure they are absolute paths or full URLs
            currentList = currentList.map(function(u){
                if (!u) return null;
                u = String(u).trim();
                if (/^https?:\/\//i.test(u) || u.startsWith('/')) return u;
                // Ensure leading slash but do not add /PortalSite prefix
                return '/' + u.replace(/^\/+/, '');
            }).filter(function(x){ return !!x; });
            showIndex(0);
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        });
    });

    prevBtn.addEventListener('click', function(){ showIndex(currentIndex - 1); });
    nextBtn.addEventListener('click', function(){ showIndex(currentIndex + 1); });
    closeBtn.addEventListener('click', function(){ modal.style.display='none'; document.body.style.overflow=''; imgEl.src=''; currentList=[]; });
    modal.addEventListener('click', function(e){ if (e.target === modal) { modal.style.display='none'; document.body.style.overflow=''; imgEl.src=''; currentList=[]; } });
    document.addEventListener('keydown', function(e){ if (modal.style.display === 'flex') { if (e.key === 'ArrowLeft') showIndex(currentIndex - 1); if (e.key === 'ArrowRight') showIndex(currentIndex + 1); if (e.key === 'Escape') { modal.style.display='none'; document.body.style.overflow=''; imgEl.src=''; currentList=[]; } } });
})();

(function(){
    var pageDataEl = document.getElementById('page-data');
    var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
    var INITIAL_EQUIPMENTS = pageData.allEquipments || [];
    var CURRENT_EQUIPMENT_ID = pageData.equipmentId;

    function buildRibbon() {
        var ribbon = document.getElementById('equipmentRibbon');
        if (!ribbon) return;
        ribbon.innerHTML = '';
        if (!INITIAL_EQUIPMENTS || !INITIAL_EQUIPMENTS.length) {
            var note = document.createElement('div'); note.style.color='#64748b'; note.textContent='No equipments found'; ribbon.appendChild(note); return;
        }
        INITIAL_EQUIPMENTS.forEach(function(eq){
            var chip = document.createElement('button');
            chip.className = 'equipment-chip';
            chip.type = 'button';
            chip.style.whiteSpace = 'nowrap';
            chip.dataset.eid = eq.equipment_id;
            chip.textContent = (eq.number && eq.number !== '') ? eq.number : ('#' + eq.equipment_id);
            chip.addEventListener('click', function(){
                var prev = document.querySelector('.equipment-chip.is-selected');
                if (prev) { prev.classList.remove('is-selected'); }
                chip.classList.add('is-selected');
                var url = 'equipment.php?id=' + eq.equipment_id;
                window.location.href = url;
            });
            ribbon.appendChild(chip);
        });
        // Mark current equipment as selected
        var currentChip = ribbon.querySelector('.equipment-chip[data-eid="' + CURRENT_EQUIPMENT_ID + '"]');
        if (currentChip) { currentChip.classList.add('is-selected'); }
    }

    document.addEventListener('DOMContentLoaded', buildRibbon);
})();
