/**
 * Air Filters — per-equipment filter table, life/condition alerts, add/edit
 * filter modals, the change-air-filter workflow, and the equipment-switcher
 * ribbon.
 *
 * Reads { equipments, filtersByEquip, filterNames, isAdmin, currentUserName }
 * from the page-data JSON island (set by portal_start()'s page_data option)
 * in place of PHP-interpolated <script> variables.
 *
 * openEditFilterModal() is called from onclick="" attributes built into
 * generated row HTML (see renderFiltersFor below), so it stays a global
 * function — same as it was as a top-level <script> declaration.
 */
var INITIAL_EQUIPMENTS, INITIAL_FILTERS, EXISTING_FILTER_NAMES, IS_ADMIN, CURRENT_USER_NAME, CURRENT_EQUIPMENT_ID, CATALOG_ITEMS;
(function(){
    var pageDataEl = document.getElementById('page-data');
    var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
    INITIAL_EQUIPMENTS = pageData.equipments || [];
    INITIAL_FILTERS = pageData.filtersByEquip || {};
    EXISTING_FILTER_NAMES = pageData.filterNames || [];
    IS_ADMIN = !!pageData.isAdmin;
    CURRENT_USER_NAME = pageData.currentUserName || '';
    CURRENT_EQUIPMENT_ID = null;
    CATALOG_ITEMS = pageData.catalogItems || {};
})();

        // The shared catalog (../catalog-field.js): after a save, remember the
        // filter's catalog entry; when it was changed for every truck, show the
        // new make/part number on the other trucks' rows too.
        function applyCatalogResult(cat) {
            if (!cat || !cat.item) return;
            CATALOG_ITEMS[cat.item.item_id] = cat.item;
            if (cat.changed_all) {
                for (var key in INITIAL_FILTERS) {
                    if (!INITIAL_FILTERS.hasOwnProperty(key)) continue;
                    INITIAL_FILTERS[key].forEach(function(f){
                        if (Number(f.item_id) === Number(cat.item.item_id)) { f.make_1 = cat.item.brand || ''; f.part_number_1 = cat.item.part_number || ''; }
                    });
                }
            }
            var msg = window.EqCatalog ? EqCatalog.savedMessage(cat, 'filter') : '';
            if (msg) EqCatalog.toast(msg);
        }
        /** Asks about a shared filter before saving; resolves to the catalog fields to send, or null to stop. */
        function catalogFields(groupId) {
            var group = document.getElementById(groupId);
            if (!window.EqCatalog || !group) return Promise.resolve({});
            return EqCatalog.confirm(group).then(function(mode){
                if (!mode) return null;
                var idEl = group.querySelector('[data-catalog="item_id"]');
                return { catalog_item_id: idEl ? idEl.value : '', catalog_mode: mode };
            });
        }


        function formatCell(value) {
            return value === null || value === undefined || value === '' ? '—' : String(value);
        }

        var API_BASE = (function(){
            try {
                var path = location.pathname || '/';
                var idx = path.indexOf('/pages/');
                if (idx !== -1) { return location.origin + path.slice(0, idx) + '/'; }
                return location.origin + '/';
            } catch (e) { return location.origin + '/'; }
        })();

        function getEquipmentById(id) {
            return INITIAL_EQUIPMENTS.find(function(eq){ return Number(eq.equipment_id) === Number(id); }) || null;
        }

        function computeFilterMetrics(filter, equipment) {
            var eqHours = equipment ? parseFloat(equipment.current_hours) || 0 : 0;
            var lastReset = parseFloat(filter.hours) || 0;
            var life = parseFloat(filter.filter_life) || 0;
            // Always derive current filter hours as equipment current hours minus last reset hour
            var hoursSince = eqHours - lastReset;
            if (isNaN(hoursSince) || hoursSince < 0) { hoursSince = 0; }
            var condition = null;
            if (life > 0) {
                var usedPct = (hoursSince / life) * 100;
                condition = Math.max(0, Math.min(100, Math.round(100 - usedPct)));
            }
            return { hoursSince: hoursSince, life: life, condition: condition };
        }

        function renderFiltersFor(equipmentId) {
            var tbody = document.getElementById('filtersTbody');
            if (!tbody) return;
            tbody.innerHTML = '';
            var filters = INITIAL_FILTERS && INITIAL_FILTERS[equipmentId] ? INITIAL_FILTERS[equipmentId] : [];
            CURRENT_EQUIPMENT_ID = equipmentId;
            var equipment = getEquipmentById(equipmentId);
            var currentHours = equipment ? formatCell(equipment.current_hours) : '—';
            var warnAlerts = [];
            var urgentAlerts = [];
                if (!filters.length) {
                tbody.innerHTML = '<tr><td colspan="10" style="color:#64748b">No filters for this equipment yet.</td></tr>';
                updateHeading(equipment, equipmentId);
                setSelectedInfo(currentHours);
                updateFilterAlerts([], []);
                return;
            }
            filters.forEach(function(filter){
                var metrics = computeFilterMetrics(filter, equipment);
                var resetHours = parseFloat(filter.hours);
                var resetHoursDisplay = (!isNaN(resetHours) && resetHours >= 0) ? resetHours.toFixed(1) : '—';
                var conditionText = metrics.condition === null ? '—' : metrics.condition + '%';
                if (metrics.condition !== null) {
                    if (metrics.condition <= 0) {
                        urgentAlerts.push(filter.filter_name || 'Filter');
                    } else if (metrics.condition < 20) {
                        warnAlerts.push(filter.filter_name || 'Filter');
                    }
                }
                var tr = document.createElement('tr');
                var editBtn = IS_ADMIN ? '<button type="button" class="parts-action-btn" onclick="openEditFilterModal(' + (filter.filter_id || 0) + ',' + equipmentId + ')">Edit</button>' : '';
                tr.innerHTML = '<td><div class="filter-name-cell"><span>' + formatCell(filter.filter_name) + '</span>' + editBtn + '</div></td>' +
                    '<td>' + formatCell(filter.make_1) + '</td>' +
                    '<td>' + formatCell(filter.part_number_1) + '</td>' +
                    '<td>' + formatCell(filter.make_2) + '</td>' +
                    '<td>' + formatCell(filter.part_number_2) + '</td>' +
                    '<td>' + formatCell(filter.filter_date) + '</td>' +
                    '<td>' + resetHoursDisplay + '</td>' +
                    '<td>' + (metrics.hoursSince ? metrics.hoursSince.toFixed(1) : '0.0') + '</td>' +
                    '<td>' + (metrics.life ? metrics.life : '—') + '</td>' +
                    '<td>' + conditionText + '</td>';
                tbody.appendChild(tr);
            });
            updateHeading(equipment, equipmentId);
            setSelectedInfo(currentHours);
            updateFilterAlerts(warnAlerts, urgentAlerts);
        }

        function setSelectedInfo(hours) {
            var info = document.getElementById('selectedInfo');
            if (!info) return;
            info.innerHTML = '<div class="hours-bubble">Current equipment hours: ' + formatCell(hours) + '</div>';
        }

        function updateFilterAlerts(warnList, urgentList) {
            var container = document.getElementById('filterAlerts');
            if (!container) return;
            container.innerHTML = '';
            if (urgentList && urgentList.length) {
                urgentList.forEach(function(name){
                    var alert = document.createElement('div');
                    alert.className = 'filter-alert urgent';
                    alert.textContent = 'Change ' + name + ' now.';
                    container.appendChild(alert);
                });
            } else if (warnList && warnList.length) {
                warnList.forEach(function(name){
                    var alert = document.createElement('div');
                    alert.className = 'filter-alert warn';
                    alert.textContent = 'Change ' + name + ' soon.';
                    container.appendChild(alert);
                });
            }
        }

        function buildRibbon() {
            var ribbon = document.getElementById('equipmentRibbon');
            if (!ribbon) return;
            ribbon.innerHTML = '';
            if (!INITIAL_EQUIPMENTS || !INITIAL_EQUIPMENTS.length) {
                ribbon.innerHTML = '<span style="color:#94a3b8;">No equipment found.</span>';
                return;
            }
            INITIAL_EQUIPMENTS.forEach(function(eq){
                var chip = document.createElement('button');
                chip.className = 'equipment-chip';
                chip.type = 'button';
                chip.dataset.eid = eq.equipment_id;
                chip.textContent = eq.number && eq.number !== '' ? eq.number : ('#' + eq.equipment_id);
                chip.addEventListener('click', function(){
                    var prev = document.querySelector('.equipment-chip.is-selected');
                    if (prev) { prev.classList.remove('is-selected'); }
                    chip.classList.add('is-selected');
                    renderFiltersFor(eq.equipment_id);
                });
                ribbon.appendChild(chip);
            });
            var first = ribbon.querySelector('.equipment-chip');
            var params = new URLSearchParams(location.search || '');
            var requested = params.get('id') || params.get('equipment_id');
            var initialChip = requested ? ribbon.querySelector('.equipment-chip[data-eid="' + requested + '"]') : null;
            if (initialChip) {
                initialChip.click();
            } else if (first) {
                first.click();
            }
        }

        function updateHeading(equip, equipmentId) {
            var heading = document.getElementById('equipmentHeading');
            var subtitle = document.getElementById('equipmentSubtitle');
            if (!heading) return;
            var label = '';
            if (equip) {
                label = (equip.number && equip.number !== '') ? equip.number : ('#' + equip.equipment_id);
                if (equip.type) { label += ' | ' + equip.type; }
            } else if (equipmentId) {
                label = '#' + equipmentId;
            }
            heading.textContent = label;
            if (subtitle) { subtitle.textContent = 'Air Filter Reference Sheet'; }
        }

        function renderExistingFiltersDatalist() {
            var dl = document.getElementById('existingFiltersList');
            if (!dl) return;
            dl.innerHTML = '';
            (EXISTING_FILTER_NAMES || []).forEach(function(name){
                var opt = document.createElement('option');
                opt.value = name;
                dl.appendChild(opt);
            });
        }

        function openAddFilterModal() {
            if (!CURRENT_EQUIPMENT_ID) {
                alert('Select an equipment before adding filters.');
                return;
            }
            renderExistingFiltersDatalist();
            if (window.EqCatalog) EqCatalog.load(document.getElementById('addFilterCatalog'), null);
            var modal = document.getElementById('addFilterModal');
            if (modal) {
                modal.style.display = 'flex';
                setTimeout(function(){ document.getElementById('filterNameInput').focus(); }, 50);
            }
        }

        function closeAddFilterModal() {
            var modal = document.getElementById('addFilterModal');
            if (modal) { modal.style.display = 'none'; }
            ['filterNameInput','makeInput1','partNumberInput1','makeInput2','partNumberInput2','filterLifeInput'].forEach(function(id){ var el = document.getElementById(id); if (el) el.value = ''; });
        }

        function closeEditFilterModal() {
            var modal = document.getElementById('editFilterModal');
            if (modal) { modal.style.display = 'none'; }
        }

        function submitAddFilter() {
            if (!CURRENT_EQUIPMENT_ID) {
                alert('Select an equipment before adding filters.');
                return;
            }
            var btn = document.getElementById('submitAddFilter');
            if (!btn) return;
            btn.disabled = true;
            var orig = btn.textContent;
            btn.textContent = 'Saving...';
            var nameVal = document.getElementById('filterNameInput').value.trim();
            if (!nameVal) {
                alert('Filter name is required.');
                btn.disabled = false;
                btn.textContent = orig;
                return;
            }
            var data = new FormData();
            data.append('equipment_id', CURRENT_EQUIPMENT_ID);
            data.append('filter_name', nameVal);
            data.append('make_1', document.getElementById('makeInput1').value);
            data.append('part_number_1', document.getElementById('partNumberInput1').value);
            data.append('make_2', document.getElementById('makeInput2').value);
            data.append('part_number_2', document.getElementById('partNumberInput2').value);
            data.append('filter_life', document.getElementById('filterLifeInput').value);
            catalogFields('addFilterCatalog').then(function(extra){
                if (!extra) { btn.disabled = false; btn.textContent = orig; return; }
                Object.keys(extra).forEach(function(k){ data.append(k, extra[k]); });
                return fetch(API_BASE + 'pages/equipments/api/add_filter_info.php', { method:'POST', body:data, credentials:'same-origin' })
                .then(function(resp){ return resp.text().then(function(text){ try { return JSON.parse(text); } catch(e){ throw { type:'parse', text:text }; } }); })
                .then(function(json){
                    if (!json || !json.success) { throw new Error((json && json.error) ? json.error : 'Unable to save'); }
                    if (json.row) {
                        INITIAL_FILTERS[CURRENT_EQUIPMENT_ID] = INITIAL_FILTERS[CURRENT_EQUIPMENT_ID] || [];
                        INITIAL_FILTERS[CURRENT_EQUIPMENT_ID].push(json.row);
                        if (json.row.filter_name && EXISTING_FILTER_NAMES.indexOf(json.row.filter_name) === -1) {
                            EXISTING_FILTER_NAMES.push(json.row.filter_name);
                        }
                    }
                    applyCatalogResult(json.catalog);
                    renderFiltersFor(CURRENT_EQUIPMENT_ID);
                    closeAddFilterModal();
                })
                .catch(function(err){
                    console.error('Add filter error', err);
                    if (err && err.type === 'parse') {
                        alert('Error adding filter: invalid server response.');
                        console.error('Raw response:', err.text);
                    } else {
                        alert('Error adding filter: ' + (err && err.message ? err.message : 'Unknown error'));
                    }
                })
                .finally(function(){ btn.disabled = false; btn.textContent = orig; });
            });
        }

        function openEditFilterModal(filterId, equipmentId) {
            var filters = INITIAL_FILTERS && INITIAL_FILTERS[equipmentId] ? INITIAL_FILTERS[equipmentId] : [];
            var filter = filters.find(function(item){ return Number(item.filter_id) === Number(filterId); });
            if (!filter) { alert('Filter not found'); return; }
            CURRENT_EQUIPMENT_ID = equipmentId;
            renderExistingFiltersDatalist();
            document.getElementById('editFilterId').value = filter.filter_id;
            document.getElementById('editFilterName').value = filter.filter_name || '';
            document.getElementById('editMake1').value = filter.make_1 || '';
            document.getElementById('editPartNumber1').value = filter.part_number_1 || '';
            document.getElementById('editMake2').value = filter.make_2 || '';
            document.getElementById('editPartNumber2').value = filter.part_number_2 || '';
            document.getElementById('editFilterLife').value = filter.filter_life || '';
            if (window.EqCatalog) EqCatalog.load(document.getElementById('editFilterCatalog'), filter.item_id ? (CATALOG_ITEMS[filter.item_id] || null) : null, true);
            var modal = document.getElementById('editFilterModal');
            if (modal) { modal.style.display = 'flex'; }
        }

        function submitEditFilter() {
            var id = document.getElementById('editFilterId').value;
            if (!id) { alert('Invalid filter id'); return; }
            var nameVal = document.getElementById('editFilterName').value.trim();
            if (!nameVal) { alert('Filter name is required.'); return; }
            var data = new FormData();
            data.append('filter_id', id);
            data.append('filter_name', nameVal);
            data.append('make_1', document.getElementById('editMake1').value);
            data.append('part_number_1', document.getElementById('editPartNumber1').value);
            data.append('make_2', document.getElementById('editMake2').value);
            data.append('part_number_2', document.getElementById('editPartNumber2').value);
            data.append('filter_life', document.getElementById('editFilterLife').value);
            catalogFields('editFilterCatalog').then(function(extra){
                if (!extra) return;
                Object.keys(extra).forEach(function(k){ data.append(k, extra[k]); });
                return fetch(API_BASE + 'pages/equipments/api/update_filter_info.php', { method:'POST', body:data, credentials:'same-origin' })
                .then(function(resp){ return resp.text().then(function(text){ try { return JSON.parse(text); } catch(e){ throw { type:'parse', text:text }; } }); })
                .then(function(json){
                    if (!json || !json.success) { throw new Error((json && json.error) ? json.error : 'Update failed'); }
                    if (json.row) {
                        for (var key in INITIAL_FILTERS) {
                            if (!INITIAL_FILTERS.hasOwnProperty(key)) continue;
                            INITIAL_FILTERS[key] = INITIAL_FILTERS[key].map(function(item){ return Number(item.filter_id) === Number(json.row.filter_id) ? json.row : item; });
                        }
                    }
                    applyCatalogResult(json.catalog);
                    closeEditFilterModal();
                    if (CURRENT_EQUIPMENT_ID) { renderFiltersFor(CURRENT_EQUIPMENT_ID); }
                })
                .catch(function(err){
                    console.error('Update filter error', err);
                    if (err && err.type === 'parse') {
                        alert('Error updating filter: invalid server response.');
                        console.error('Raw response:', err.text);
                    } else {
                        alert('Error updating filter: ' + (err && err.message ? err.message : 'Unknown error'));
                    }
                });
            });
        }

        function submitDeleteFilter() {
            var id = document.getElementById('editFilterId').value;
            if (!id) { alert('Invalid filter id'); return; }
            if (!confirm('Delete this filter? This action cannot be undone.')) return;
            var data = new FormData();
            data.append('id', id);
            fetch(API_BASE + 'pages/equipments/api/delete_filter_info.php', { method:'POST', body:data, credentials:'same-origin' })
                .then(function(resp){ return resp.text().then(function(text){ try { return JSON.parse(text); } catch(e){ throw { type:'parse', text:text }; } }); })
                .then(function(json){
                    if (!json || !json.success) { throw new Error((json && json.error) ? json.error : 'Delete failed'); }
                    for (var key in INITIAL_FILTERS) {
                        if (!INITIAL_FILTERS.hasOwnProperty(key)) continue;
                        INITIAL_FILTERS[key] = INITIAL_FILTERS[key].filter(function(item){ return Number(item.filter_id) !== Number(id); });
                    }
                    closeEditFilterModal();
                    if (CURRENT_EQUIPMENT_ID) { renderFiltersFor(CURRENT_EQUIPMENT_ID); }
                })
                .catch(function(err){
                    console.error('Delete filter error', err);
                    if (err && err.type === 'parse') {
                        alert('Error deleting filter: invalid server response.');
                        console.error('Raw response:', err.text);
                    } else {
                        alert('Error deleting filter: ' + (err && err.message ? err.message : 'Unknown error'));
                    }
                });
        }

        // Change Air Filter modal logic
        function openChangeFilterModal() {
            if (!IS_ADMIN) return;
            if (!CURRENT_EQUIPMENT_ID) {
                alert('Select an equipment first.');
                return;
            }
            var modal = document.getElementById('changeFilterModal');
            if (!modal) return;

            var equip = getEquipmentById(CURRENT_EQUIPMENT_ID);
            var label = '';
            if (equip) {
                label = (equip.number && equip.number !== '') ? equip.number : ('#' + equip.equipment_id);
                if (equip.type) { label += ' | ' + equip.type; }
            } else {
                label = '#' + CURRENT_EQUIPMENT_ID;
            }
            var equipLabelEl = document.getElementById('changeFilterEquipmentLabel');
            if (equipLabelEl) equipLabelEl.textContent = label;

            var filters = (INITIAL_FILTERS && INITIAL_FILTERS[CURRENT_EQUIPMENT_ID]) ? INITIAL_FILTERS[CURRENT_EQUIPMENT_ID] : [];
            var sel = document.getElementById('changeFilterSelect');
            var makeInput = document.getElementById('changeFilterMakeInput');
            var partInput = document.getElementById('changeFilterPartInput');

            if (sel) {
                sel.innerHTML = '';
                var ph = document.createElement('option');
                ph.value = '';
                ph.textContent = 'Select filter...';
                sel.appendChild(ph);
                filters.forEach(function(f) {
                    var opt = document.createElement('option');
                    opt.value = f.filter_id || '';
                    opt.textContent = f.filter_name || '(Unnamed filter)';
                    opt.setAttribute('data-make', f.make_1 || '');
                    opt.setAttribute('data-part-number', f.part_number_1 || '');
                    sel.appendChild(opt);
                });
            }

            if (sel && makeInput && partInput) {
                sel.onchange = function() {
                    var o = sel.options[sel.selectedIndex];
                    if (!o) return;
                    makeInput.value = o.getAttribute('data-make') || '';
                    partInput.value = o.getAttribute('data-part-number') || '';
                };
            }

            var dateInput = document.getElementById('changeFilterDateInput');
            if (dateInput) {
                var today = new Date();
                dateInput.value = today.toISOString().slice(0, 10);
            }

            var hoursInput = document.getElementById('changeFilterHoursInput');
            if (hoursInput) {
                var h = equip && equip.current_hours != null ? equip.current_hours : '';
                hoursInput.value = h;
            }

            var byInput = document.getElementById('changeFilterByInput');
            if (byInput) {
                byInput.value = CURRENT_USER_NAME || '';
            }

            modal.style.display = 'flex';
        }

        function closeChangeFilterModal() {
            var modal = document.getElementById('changeFilterModal');
            if (modal) modal.style.display = 'none';
        }

        function submitChangeFilter() {
            if (!IS_ADMIN) return;
            if (!CURRENT_EQUIPMENT_ID) {
                alert('Select an equipment first.');
                return;
            }
            var filterSel = document.getElementById('changeFilterSelect');
            var makeInput = document.getElementById('changeFilterMakeInput');
            var partInput = document.getElementById('changeFilterPartInput');
            var dateInput = document.getElementById('changeFilterDateInput');
            var hoursInput = document.getElementById('changeFilterHoursInput');
            var byInput = document.getElementById('changeFilterByInput');

            if (!filterSel || !dateInput || !hoursInput) {
                alert('Form is not ready.');
                return;
            }

            var filterId = filterSel.value;
            var filterLabel = filterSel.options[filterSel.selectedIndex] ? filterSel.options[filterSel.selectedIndex].textContent : '';
            var makeVal = makeInput ? makeInput.value.trim() : '';
            var partVal = partInput ? partInput.value.trim() : '';
            var changeDate = dateInput.value;
            var hoursVal = hoursInput.value;
            var changedByVal = byInput ? byInput.value.trim() : '';

            if (!filterId) { alert('Please choose a filter.'); return; }
            if (!changeDate) { alert('Please choose a change date.'); return; }
            if (!hoursVal) { alert('Please enter equipment hours.'); return; }

            var btn = document.getElementById('changeFilterSaveBtn');
            if (!btn) return;
            btn.disabled = true; var orig = btn.textContent; btn.textContent = 'Saving...';

            var fd = new FormData();
            fd.append('equipment_id', CURRENT_EQUIPMENT_ID);
            fd.append('filter_id', filterId);
            fd.append('filter_name', filterLabel);
            fd.append('make', makeVal);
            fd.append('part_number', partVal);
            fd.append('change_date', changeDate);
            fd.append('equipment_hours', hoursVal);
            fd.append('changed_by', changedByVal);

            fetch(API_BASE + 'pages/equipments/api/add_filter_report.php', { method:'POST', body:fd, credentials:'same-origin' })
                .then(function(r){ return r.text().then(function(text){ try { return JSON.parse(text); } catch(e){ throw { type:'parse', text:text, status:r.status }; } }); })
                .then(function(json){
                    if (!json || !json.success) throw new Error((json && (json.error || json.message)) || 'Save failed');
                    var updated = json.row;
                    if (updated && updated.filter_id) {
                        for (var key in INITIAL_FILTERS) {
                            if (!INITIAL_FILTERS.hasOwnProperty(key)) continue;
                            INITIAL_FILTERS[key] = INITIAL_FILTERS[key].map(function(item){
                                return Number(item.filter_id) === Number(updated.filter_id) ? updated : item;
                            });
                        }
                    }
                    closeChangeFilterModal();
                    if (CURRENT_EQUIPMENT_ID) {
                        renderFiltersFor(CURRENT_EQUIPMENT_ID);
                    }
                })
                .catch(function(err){
                    if (err && err.type === 'parse') {
                        alert('Error saving filter change: invalid server response from server.');
                        console.error('Raw response:', err.text);
                    } else {
                        alert('Error saving filter change: ' + (err && err.message ? err.message : 'unknown'));
                    }
                })
                .finally(function(){ btn.disabled = false; btn.textContent = orig; });
        }

        document.addEventListener('DOMContentLoaded', function(){
            buildRibbon();
            var backBtn = document.getElementById('backBtn');
            if (backBtn) {
                backBtn.addEventListener('click', function(e){
                    try {
                        var ref = document.referrer || '';
                        if (ref && ref.indexOf(location.origin) === 0) {
                            e.preventDefault();
                            history.back();
                        }
                    } catch (err) {}
                });
            }
            var addBtn = document.getElementById('showAddFilterBtn');
            if (addBtn) { addBtn.addEventListener('click', openAddFilterModal); }
            var cancelAdd = document.getElementById('cancelAddFilter');
            if (cancelAdd) { cancelAdd.addEventListener('click', function(){ closeAddFilterModal(); }); }
            var submitAdd = document.getElementById('submitAddFilter');
            if (submitAdd) { submitAdd.addEventListener('click', submitAddFilter); }
            var cancelEdit = document.getElementById('cancelEditFilter');
            if (cancelEdit) { cancelEdit.addEventListener('click', closeEditFilterModal); }
            var submitEdit = document.getElementById('submitEditFilter');
            if (submitEdit) { submitEdit.addEventListener('click', submitEditFilter); }
            var deleteBtn = document.getElementById('deleteFilterBtn');
            if (deleteBtn) { deleteBtn.addEventListener('click', submitDeleteFilter); }
            var changeBtn = document.getElementById('changeFilterBtn');
            if (IS_ADMIN && changeBtn) { changeBtn.addEventListener('click', openChangeFilterModal); }
            var changeCancel = document.getElementById('changeFilterCancelBtn');
            if (changeCancel) { changeCancel.addEventListener('click', closeChangeFilterModal); }
            var changeSave = document.getElementById('changeFilterSaveBtn');
            if (IS_ADMIN && changeSave) { changeSave.addEventListener('click', submitChangeFilter); }
            var addModal = document.getElementById('addFilterModal');
            if (addModal) {
                addModal.addEventListener('click', function(evt){ if (evt.target === addModal) { closeAddFilterModal(); } });
            }
            var editModal = document.getElementById('editFilterModal');
            if (editModal) {
                editModal.addEventListener('click', function(evt){ if (evt.target === editModal) { closeEditFilterModal(); } });
            }
            var changeModal = document.getElementById('changeFilterModal');
            if (changeModal) {
                changeModal.addEventListener('click', function(evt){ if (evt.target === changeModal) { closeChangeFilterModal(); } });
            }
            document.addEventListener('keydown', function(evt){
                if (evt.key === 'Escape') {
                    closeAddFilterModal();
                    closeEditFilterModal();
                    closeChangeFilterModal();
                }
            });
            renderExistingFiltersDatalist();
        });
