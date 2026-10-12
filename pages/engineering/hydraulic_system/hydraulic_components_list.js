/**
 * All Components — the add-component inline row, the component-detail
 * modal, and deep-link highlighting from the diagram's side panel.
 */
(function () {
    var toggleBtn = document.getElementById('hcAddToggleBtn');
    var inputRow  = document.getElementById('hcAddInputRow');
    var errorRow  = document.getElementById('hcAddErrorRow');
    var errorCell = document.getElementById('hcAddError');
    var saveBtn   = document.getElementById('hcAddSaveBtn');
    var cancelBtn = document.getElementById('hcAddCancelBtn');
    if (!toggleBtn || !inputRow) { return; }

    var fields = [
        'number', 'part_no', 'description', 'manufacturer_description', 'material',
        'qty', 'length', 'id_inches', 'od_inches', 'wall_thickness',
        'pressure_rating_psi', 'burst_pressure_psi', 'manufacturer'
    ];

    function showError(msg) {
        errorCell.textContent = msg;
        errorRow.hidden = false;
    }
    function clearError() {
        errorRow.hidden = true;
        errorCell.textContent = '';
    }
    function resetFields() {
        fields.forEach(function (f) {
            var el = document.getElementById('hcf_' + f);
            if (el) { el.value = (f === 'qty') ? '1' : ''; }
        });
    }
    function open() {
        inputRow.hidden = false;
        toggleBtn.setAttribute('aria-expanded', 'true');
        var first = document.getElementById('hcf_number');
        if (first) { first.focus(); }
    }
    function close() {
        inputRow.hidden = true;
        clearError();
        resetFields();
        toggleBtn.setAttribute('aria-expanded', 'false');
    }

    toggleBtn.addEventListener('click', function () {
        if (inputRow.hidden) { open(); } else { close(); }
    });
    if (cancelBtn) { cancelBtn.addEventListener('click', close); }

    if (saveBtn) {
        saveBtn.addEventListener('click', function () {
            var numberEl = document.getElementById('hcf_number');
            if (!numberEl.value.trim()) {
                showError('Number is required.');
                numberEl.focus();
                return;
            }
            clearError();
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving…';

            var body = new URLSearchParams();
            fields.forEach(function (f) {
                var el = document.getElementById('hcf_' + f);
                if (el) { body.append(f, el.value); }
            });

            fetch('../../../api/add_hydraulic_component_spec.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            })
                .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                .then(function (res) {
                    if (res.ok && res.data && res.data.success) {
                        window.location.reload();
                    } else {
                        showError((res.data && res.data.message) || 'Failed to add component.');
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save';
                    }
                })
                .catch(function () {
                    showError('Network error — please try again.');
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save';
                });
        });
    }
})();

(function () {
    var overlay      = document.getElementById('hcModalOverlay');
    var closeBtn      = document.getElementById('hcModalCloseBtn');
    var cancelBtn     = document.getElementById('hcModalCancelBtn');
    var saveBtn       = document.getElementById('hcModalSaveBtn');
    var errorEl       = document.getElementById('hcModalError');
    var titleNumberEl = document.getElementById('hcModalNumber');
    if (!overlay) { return; }

    var fields = [
        'number', 'part_no', 'description', 'manufacturer_description', 'material',
        'qty', 'length', 'id_inches', 'od_inches', 'wall_thickness',
        'pressure_rating_psi', 'burst_pressure_psi', 'manufacturer'
    ];
    var currentId = null;

    function openModal(spec) {
        currentId = spec.id;
        titleNumberEl.textContent = spec.number || '';
        fields.forEach(function (f) {
            var el = document.getElementById('hcm_' + f);
            if (el) { el.value = (spec[f] === null || spec[f] === undefined) ? '' : spec[f]; }
        });
        errorEl.hidden = true;
        errorEl.textContent = '';
        overlay.hidden = false;
    }
    function closeModal() {
        overlay.hidden = true;
        currentId = null;
        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save'; }
    }

    document.querySelectorAll('.hc-data-row').forEach(function (row) {
        function trigger() {
            var raw = row.getAttribute('data-spec');
            if (!raw) { return; }
            try { openModal(JSON.parse(raw)); } catch (e) { /* malformed data, ignore */ }
        }
        row.addEventListener('click', trigger);
        row.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); trigger(); }
        });
    });

    if (closeBtn)  { closeBtn.addEventListener('click', closeModal); }
    if (cancelBtn) { cancelBtn.addEventListener('click', closeModal); }
    overlay.addEventListener('click', function (e) {
        if (e.target === overlay) { closeModal(); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !overlay.hidden) { closeModal(); }
    });

    if (saveBtn) {
        saveBtn.addEventListener('click', function () {
            var numberEl = document.getElementById('hcm_number');
            if (!numberEl.value.trim()) {
                errorEl.textContent = 'Number is required.';
                errorEl.hidden = false;
                numberEl.focus();
                return;
            }
            errorEl.hidden = true;
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving…';

            var body = new URLSearchParams();
            body.append('id', currentId);
            fields.forEach(function (f) {
                var el = document.getElementById('hcm_' + f);
                if (el) { body.append(f, el.value); }
            });

            fetch('../../../api/update_hydraulic_component_spec.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            })
                .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                .then(function (res) {
                    if (res.ok && res.data && res.data.success) {
                        window.location.reload();
                    } else {
                        errorEl.textContent = (res.data && res.data.message) || 'Failed to save changes.';
                        errorEl.hidden = false;
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save';
                    }
                })
                .catch(function () {
                    errorEl.textContent = 'Network error — please try again.';
                    errorEl.hidden = false;
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save';
                });
        });
    }
})();

// Deep link from the diagram's side panel (?highlight=<number>) —
// scroll straight to that part's row(s) and flash them briefly so
// there's no hunting through the full list.
(function () {
    var number = new URLSearchParams(window.location.search).get('highlight');
    if (!number) { return; }
    var rows = Array.prototype.slice.call(document.querySelectorAll('.hc-data-row[data-number="' + CSS.escape(number) + '"]'));
    if (!rows.length) { return; }
    rows[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    rows.forEach(function (row) { row.classList.add('hc-row-highlight'); });
    setTimeout(function () {
        rows.forEach(function (row) { row.classList.remove('hc-row-highlight'); });
    }, 2600);
})();
