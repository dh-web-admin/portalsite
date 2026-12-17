/**
 * Tires — back-button history handling, the per-field notes widget, the
 * equipment/steer/drive edit modal, and the fixed equipment-switcher ribbon.
 *
 * Reads { canEdit, equipmentId, tireId, tireItems, allEquipments } from the page-data
 * JSON island (set by portal_start()'s page_data option) in place of
 * PHP-interpolated <script> variables.
 */
(function(){
    var pageDataEl = document.getElementById('page-data');
    var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};

    var backBtn = document.getElementById('backBtn');
    if (backBtn) {
        backBtn.addEventListener('click', function(e){
            try {
                var ref = document.referrer || '';
                // If the referrer is another Tires page on this site (internal equipment switch),
                // prefer going to the list page (the anchor's href) instead of history.back(),
                // which would otherwise navigate to the previously-selected equipment.
                var isPrevTires = ref && ref.indexOf(location.origin) === 0 && ref.indexOf('/pages/equipments/sections/tires.php') !== -1;
                if (isPrevTires) {
                    // allow the anchor's default navigation (href="../view.php")
                    return;
                }
                if (ref && ref.indexOf(location.origin) === 0) {
                    e.preventDefault();
                    history.back();
                }
            } catch (err) {}
        });
    }
    var CAN_EDIT = !!pageData.canEdit;

    // Notes UI: persist to server notes table via API. data-equipment-id attribute supplies equipment id
    (function(){
        var notesContainer = document.getElementById('notesContainer');
        if (!notesContainer) return;
        var equipmentIdFromDom = parseInt(notesContainer.dataset.equipmentId || '0', 10) || 0;
        var fieldName = 'tires';
        var actionBtn = document.getElementById('notesActionBtn');
        var displayEl = document.getElementById('notesDisplay');
        var editor = document.getElementById('notesEditor');
        var actions = document.getElementById('notesActions');
        var saveBtn = document.getElementById('notesSave');
        var cancelBtn = document.getElementById('notesCancel');

        if (!CAN_EDIT && actionBtn) actionBtn.style.display = 'none';

        function renderEmpty(){
            displayEl.textContent = 'No notes yet.';
            if (actionBtn) actionBtn.textContent = 'Add Note';
            displayEl.style.display = '';
            editor.style.display = 'none';
            if (actions) actions.style.display = 'none';
        }

        function fetchNote(){
            fetch('../api/get_note.php?equipment_id=' + encodeURIComponent(equipmentIdFromDom) + '&field=' + encodeURIComponent(fieldName), { credentials: 'same-origin' })
                .then(function(r){ return r.json(); })
                .then(function(j){
                    if (!j || !j.success) { renderEmpty(); return; }
                    var note = j.note || '';
                    if (note && note.trim() !== ''){
                        displayEl.textContent = note;
                        if (actionBtn) actionBtn.textContent = 'Edit Note';
                    } else {
                        renderEmpty();
                    }
                }).catch(function(){ renderEmpty(); });
        }

        function enterEdit(current){
            editor.value = current || '';
            displayEl.style.display = 'none';
            editor.style.display = '';
            if (actions) actions.style.display = '';
            editor.focus();
        }

        if (actionBtn) actionBtn.addEventListener('click', function(){
            // fetch current and enter edit
            fetch('../api/get_note.php?equipment_id=' + encodeURIComponent(equipmentIdFromDom) + '&field=' + encodeURIComponent(fieldName), { credentials: 'same-origin' })
                .then(function(r){ return r.json(); })
                .then(function(j){ enterEdit((j && j.note) ? j.note : ''); })
                .catch(function(){ enterEdit(''); });
        });

        if (saveBtn) saveBtn.addEventListener('click', function(){
            var v = editor.value || '';
            var fd = new FormData();
            fd.append('equipment_id', equipmentIdFromDom);
            fd.append('field', fieldName);
            fd.append('note', v);
            fetch('../api/save_note.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r){ return r.json(); })
                .then(function(j){
                    if (j && j.success) {
                        fetchNote();
                        editor.style.display = 'none';
                        if (actions) actions.style.display = 'none';
                        displayEl.style.display = '';
                    } else {
                        alert((j && j.error) ? j.error : 'Save failed');
                    }
                }).catch(function(){ alert('Save failed'); });
        });

        if (cancelBtn) cancelBtn.addEventListener('click', function(){
            editor.style.display = 'none';
            if (actions) actions.style.display = 'none';
            displayEl.style.display = '';
        });

        // initial load
        fetchNote();
    })();
    if (!CAN_EDIT) return;

    var modal = document.getElementById('tireEditModal');
    var btns = document.querySelectorAll('.info-card .edit-btn');
    var closeBtn = document.getElementById('tireModalClose');
    var cancelBtn = document.getElementById('tireModalCancel');
    var form = document.getElementById('tireModalForm');
    var saveBtn = document.getElementById('tireModalSave');
    var errBox = document.getElementById('tireModalError');
    var titleEl = document.querySelector('.tire-modal__title');
    var sections = document.querySelectorAll('.tire-modal__section');
    var activeScope = 'equipment';

    var equipmentId = pageData.equipmentId;
    var tireId = pageData.tireId;
    // The shared catalog (../catalog-field.js): the tire each side is linked to.
    var tireItems = pageData.tireItems || { steer: null, drive: null };
    var catalogGroups = { steer: document.getElementById('steerTireCatalog'), drive: document.getElementById('driveTireCatalog') };

    var inputs = {
        type: document.getElementById('modal_type'),
        year: document.getElementById('modal_year'),
        make: document.getElementById('modal_make'),
        model: document.getElementById('modal_model'),
        steer_make: document.getElementById('modal_steer_make'),
        steer_model: document.getElementById('modal_steer_model'),
        steer_size: document.getElementById('modal_steer_size'),
        drive_make: document.getElementById('modal_drive_make'),
        drive_model: document.getElementById('modal_drive_model'),
        drive_size: document.getElementById('modal_drive_size')
    };

    // The cards show an em dash for an empty value; it is not a value.
    function shown(id){
        var t = document.getElementById(id).textContent.trim();
        return t === '\u2014' ? '' : t;
    }
    function show(id, value){
        var t = String(value == null ? '' : value).trim();
        document.getElementById(id).textContent = t === '' ? '\u2014' : t;
    }

    function fillFormFromPage(){
        inputs.type.value = shown('eq-type-value');
        inputs.year.value = shown('eq-year-value');
        inputs.make.value = shown('eq-make-value');
        inputs.model.value = shown('eq-model-value');
        inputs.steer_make.value = shown('steer-make-value');
        inputs.steer_model.value = shown('steer-model-value');
        inputs.steer_size.value = shown('steer-size-value');
        inputs.drive_make.value = shown('drive-make-value');
        inputs.drive_model.value = shown('drive-model-value');
        inputs.drive_size.value = shown('drive-size-value');
        if (window.EqCatalog) {
            EqCatalog.load(catalogGroups.steer, tireItems.steer, true);
            EqCatalog.load(catalogGroups.drive, tireItems.drive, true);
        }
    }

    /** Asks about a shared tire before saving the active side; resolves to the catalog fields to send, or null to stop. */
    function catalogFields(){
        var fields = {};
        ['steer', 'drive'].forEach(function(side){
            var idEl = catalogGroups[side] && catalogGroups[side].querySelector('[data-catalog="item_id"]');
            fields[side + '_catalog_item_id'] = idEl ? idEl.value : '';
            fields[side + '_catalog_mode'] = 'this';
        });
        if (activeScope !== 'steer' && activeScope !== 'drive') return Promise.resolve(fields);
        var group = catalogGroups[activeScope];
        if (!window.EqCatalog || !group) return Promise.resolve(fields);
        return EqCatalog.confirm(group).then(function(mode){
            if (!mode) return null;
            var idEl = group.querySelector('[data-catalog="item_id"]');
            fields[activeScope + '_catalog_item_id'] = idEl ? idEl.value : '';
            fields[activeScope + '_catalog_mode'] = mode;
            return fields;
        });
    }

    function setActiveScope(scope){
        activeScope = scope || 'equipment';
        sections.forEach(function(s){
            var sScope = s.getAttribute('data-scope');
            if (sScope === activeScope) s.classList.add('is-active');
            else s.classList.remove('is-active');
        });
        if (titleEl) {
            if (activeScope === 'steer') titleEl.textContent = 'Edit Steer Tires';
            else if (activeScope === 'drive') titleEl.textContent = 'Edit Drive Tires';
            else titleEl.textContent = 'Edit Equipment Details';
        }
    }

    function openModal(scope){
        if (!modal) return;
        fillFormFromPage();
        setActiveScope(scope);
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden','false');
        if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }
        if (activeScope === 'steer' && inputs.steer_make) inputs.steer_make.focus();
        else if (activeScope === 'drive' && inputs.drive_make) inputs.drive_make.focus();
        else if (inputs.type) inputs.type.focus();
    }

    function closeModal(){
        if (!modal) return;
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden','true');
        if (form) form.reset();
        if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }
    }

    btns.forEach(function(b){
        b.addEventListener('click', function(){
            openModal(b.getAttribute('data-scope') || 'equipment');
        });
    });
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    if (modal) modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && modal && modal.classList.contains('is-open')) closeModal(); });

    function setError(msg){
        if (!errBox) return;
        errBox.textContent = msg;
        errBox.style.display = msg ? 'block' : 'none';
    }

    if (form) form.addEventListener('submit', function(e){
        e.preventDefault();
        setError('');
        catalogFields().then(function(cat){
            if (cat) save(cat);
        });
    });

    function save(cat){
        if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

        var equipFd = new FormData();
        equipFd.append('equipment_id', equipmentId);
        equipFd.append('type', inputs.type.value);
        equipFd.append('vehicle_year', inputs.year.value);
        equipFd.append('make', inputs.make.value);
        equipFd.append('model', inputs.model.value);

        var tireFd = new FormData();
        tireFd.append('tire_id', tireId);
        tireFd.append('equipment_id', equipmentId);
        tireFd.append('steer_tire_make', inputs.steer_make.value);
        tireFd.append('steer_tire_model', inputs.steer_model.value);
        tireFd.append('steer_tire_size', inputs.steer_size.value);
        tireFd.append('drive_tire_make', inputs.drive_make.value);
        tireFd.append('drive_tire_model', inputs.drive_model.value);
        tireFd.append('drive_tire_size', inputs.drive_size.value);
        Object.keys(cat).forEach(function(k){ tireFd.append(k, cat[k]); });

        var requests = [];
        if (activeScope === 'equipment') {
            requests.push(
                fetch('../api/update_equipment.php', { method: 'POST', body: equipFd, credentials: 'same-origin' })
                    .then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
            );
        } else {
            // update_tire_info.php expects all tire fields; keep the non-edited side intact
            requests.push(
                fetch('../api/update_tire_info.php', { method: 'POST', body: tireFd, credentials: 'same-origin' })
                    .then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
            );
        }

        Promise.all(requests).then(function(resArray){
            var res = resArray[0];
            if (!res.ok || !res.json || !res.json.success) {
                throw new Error((res.json && (res.json.message || res.json.error)) ? (res.json.message || res.json.error) : 'Update failed');
            }

            if (res.json && typeof res.json.tire_id !== 'undefined') {
                var newId = parseInt(res.json.tire_id, 10);
                if (!isNaN(newId) && newId > 0) tireId = newId;
            }

            // Reflect updates in UI
            if (activeScope === 'equipment') {
                show('eq-type-value', inputs.type.value);
                show('eq-year-value', inputs.year.value);
                show('eq-make-value', inputs.make.value);
                show('eq-model-value', inputs.model.value);
            } else {
                var catalog = res.json.catalog || {};
                ['steer', 'drive'].forEach(function(side){
                    var c = catalog[side];
                    if (c) tireItems[side] = c.item || null;
                    // The truck's copy follows its catalog tire (spelling included).
                    var it = c && c.item;
                    show(side + '-make-value', it ? it.brand : inputs[side + '_make'].value);
                    show(side + '-model-value', it ? it.model : inputs[side + '_model'].value);
                    show(side + '-size-value', it ? it.size : inputs[side + '_size'].value);
                });
                var done = catalog[activeScope];
                var msg = done && window.EqCatalog ? EqCatalog.savedMessage(done, 'tire') : '';
                if (msg) EqCatalog.toast(msg);
            }
            closeModal();
        }).catch(function(err){
            setError(err.message || 'Update failed');
        }).finally(function(){
            if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save'; }
        });
    }
})();
// Bottom centered equipment selector ribbon (same pattern used in other equipment pages)
(function(){
    var pageDataEl = document.getElementById('page-data');
    var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
    var allEquip = pageData.allEquipments || [];
    var currentId = pageData.equipmentId;
    var container = document.createElement('div');
    container.id = 'equipmentRibbon';
    // Keep the ribbon pinned to the bottom of the viewport
    container.style.position = 'fixed';
    container.style.left = '50%';
    container.style.transform = 'translateX(-50%)';
    container.style.bottom = '18px';
    container.style.zIndex = '999';
    container.style.background = 'rgba(255,255,255,0.96)';
    container.style.padding = '8px 12px';
    container.style.borderRadius = '999px';
    container.style.boxShadow = '0 6px 20px rgba(2,6,23,0.08)';
    container.style.display = 'flex';
    container.style.gap = '8px';
    container.style.alignItems = 'center';
    container.style.maxWidth = '95%';
    container.style.overflow = 'auto';
    document.body.appendChild(container);
    // ribbon stays at bottom by default; no special responsive override needed

    function buildRibbon(){
        var ribbon = document.getElementById('equipmentRibbon');
        if (!ribbon) return;
        ribbon.innerHTML = '';
        if (!allEquip || !allEquip.length) { var note = document.createElement('div'); note.style.color='#64748b'; note.textContent='No equipments found'; ribbon.appendChild(note); return; }
        allEquip.forEach(function(eq){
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
                var url = 'tires.php?id=' + eq.equipment_id;
                window.location.href = url;
            });
            ribbon.appendChild(chip);
        });
        var currentChip = ribbon.querySelector('.equipment-chip[data-eid="' + currentId + '"]');
        if (currentChip) currentChip.classList.add('is-selected');
    }

    // Inject minimal CSS for chips (matches other pages)
    var style = document.createElement('style');
    style.textContent = '.equipment-chip { padding:10px 14px; border-radius:999px; border:1px solid rgba(226,232,240,0.9); background:#f8fafc; cursor:pointer; font-size:14px; box-shadow:0 6px 18px rgba(2,6,23,0.05); color:#0f172a; transition:all .15s ease; } .equipment-chip:hover { transform:translateY(-2px); box-shadow:0 10px 26px rgba(2,6,23,0.08); } .equipment-chip.is-selected { background:#2563eb; color:#fff; border-color:#1e40af; transform:translateY(-6px); box-shadow:0 14px 34px rgba(37,99,235,0.22); }';
    document.head.appendChild(style);

    document.addEventListener('DOMContentLoaded', buildRibbon);
})();
