/**
 * Dimension Cheat Sheet — row selection, the edit-dimension modal, the
 * per-equipment image panel (upload/preview/delete), and CSV/print export.
 */
document.addEventListener('DOMContentLoaded', function() {

    // Back button behavior
    var backBtn = document.getElementById('backBtn');
    if (backBtn) {
        backBtn.addEventListener('click', function(e){
            try {
                var ref = document.referrer || '';
                if (ref && ref.indexOf(location.origin) === 0) { e.preventDefault(); history.back(); }
            } catch (err) {}
        });
    }

    // ---------------------------
    // Edit Modal Logic
    // ---------------------------
    var modal = document.getElementById('editDimensionModal');
    var form = document.getElementById('editDimensionForm');
    var cancelBtn = document.getElementById('cancelEditDimensionBtn');

    function closeModal() {
        modal.style.display = 'none';
        form.reset();
        // keep hidden fields but clear them
        document.getElementById('edit_dimension_id').value = '';
        document.getElementById('edit_equipment_id').value = '';
    }

    // open modal
    document.querySelectorAll('.edit-dimension-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();

            document.getElementById('edit_dimension_id').value = btn.getAttribute('data-dimension_id') || '';
            document.getElementById('edit_equipment_id').value = btn.getAttribute('data-equipment_id') || '';

            document.getElementById('edit_dhss_number').value = btn.getAttribute('data-dhss_number') || '';
            document.getElementById('edit_make').value = btn.getAttribute('data-make') || '';
            document.getElementById('edit_total_height').value = btn.getAttribute('data-total_height') || '';
            document.getElementById('edit_ground_clearance').value = btn.getAttribute('data-ground_clearance') || '';
            document.getElementById('edit_total_width').value = btn.getAttribute('data-total_width') || '';
            document.getElementById('edit_axle_width').value = btn.getAttribute('data-axle_width') || '';
            document.getElementById('edit_weight').value = btn.getAttribute('data-weight') || '';
            document.getElementById('edit_length_rear_tire').value = btn.getAttribute('data-length_rear_tire') || '';
            document.getElementById('edit_length_auger').value = btn.getAttribute('data-length_auger') || '';
            document.getElementById('edit_loa').value = btn.getAttribute('data-loa') || '';

            modal.style.display = 'flex';
        });
    });

    // Cancel closes modal
    cancelBtn.addEventListener('click', function(e) {
        e.preventDefault();
        closeModal();
    });

    // click outside closes modal
    modal.addEventListener('click', function(e) {
        if (e.target === modal) closeModal();
    });

    // Save updates DB (dimension_id + equipment_id sent)
    form.addEventListener('submit', function(e) {
        e.preventDefault();

        var equipmentId = document.getElementById('edit_equipment_id').value || '';
        if (!equipmentId || equipmentId === '0') {
            alert('Missing equipment_id.');
            return;
        }

        var fd = new FormData(form);

        fetch('../api/update_dimension.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
        .then(function(r){ return r.json().then(function(j){ return { ok:r.ok, json:j }; }); })
        .then(function(res){
            if (!res.ok || !res.json || !res.json.success) {
                alert((res.json && res.json.message) ? res.json.message : 'Error updating dimension info.');
                return;
            }
            closeModal();
            window.location.reload();
        })
        .catch(function(){
            alert('Network error while updating');
        });
    });

    // ---------------------------------
    // Image panel: the selected truck's images as tiles (Preview, Delete),
    // uploads in pieces with progress. Shared: /assets/js/file-tiles.js.
    // ---------------------------------
    var pageDataEl = document.getElementById('page-data');
    var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
    var canEdit = !!pageData.canEdit;
    if (window.FilePreview) FilePreview.configure({ pdfjs: pageData.pdfjs });
    var tableBody = document.getElementById('dimensionTableBody');
    var imageList = document.getElementById('dimensionImageList');
    var addImageBtn = document.getElementById('addImageBtn');
    var imageInput = document.getElementById('dimensionImageInput');
    var countMsg = document.getElementById('dimensionImageCountMsg');
    var progressEl = document.getElementById('dimensionUploadProgress');
    var selectedRow = null;
    var selectedEquipmentId = null;
    var images = [];
    if (!canEdit && addImageBtn) addImageBtn.hidden = true;

    function isValidEquipmentId(eid) { return eid && eid !== '0' && !/^temp_/.test(eid); }
    function setAddEnabled(on) { if (addImageBtn) addImageBtn.disabled = !on; }
    function showMessage(text) {
        images = [];
        FileTiles.render(imageList, [], { empty: FileTiles.esc(text) });
    }

    function renderImages(flashIds) {
        var n = images.length;
        countMsg.textContent = n ? n + ' image' + (n > 1 ? 's' : '') : '';
        FileTiles.render(imageList, images, {
            canDelete: canEdit,
            onDelete: deleteImage,
            empty: '<strong>No images yet</strong>' + (canEdit ? 'Click Upload images to add some.' : 'None have been added for this truck.')
        });
        if (flashIds && flashIds.length) FileTiles.flash(imageList, flashIds);
    }

    // The truck's dimension images (name, size, date), newest first.
    function fetchAndShowImages(equipmentId, flashNew) {
        var before = images.map(function (f) { return f.id; });
        if (!flashNew) { countMsg.textContent = ''; showMessage('Loading…'); }
        return fetch('../api/list_equipment_documents.php?equipment_id=' + encodeURIComponent(equipmentId) + '&field=dimension', { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (String(selectedEquipmentId) !== String(equipmentId)) return;   // another row was picked meanwhile
                if (!data || !data.success) throw new Error((data && data.error) || 'Could not load the images');
                images = data.files || [];
                renderImages(flashNew ? images.map(function (f) { return f.id; }).filter(function (id) { return before.indexOf(id) === -1; }) : null);
            })
            .catch(function (err) {
                console.error(err);
                showMessage('Error loading images');
            });
    }

    function deleteImage(f) {
        if (!canEdit || !f) return;
        if (!confirm('Delete "' + f.name + '"? This cannot be undone.')) return;
        fetch('../api/delete_equipment_upload.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'id=' + encodeURIComponent(f.id),
            credentials: 'same-origin'
        }).then(function (res) { return res.json().catch(function () { return { success: false }; }); })
        .then(function (j) {
            if (!j || !j.success) throw new Error((j && j.error) || 'Delete failed');
            return fetchAndShowImages(selectedEquipmentId, false);
        }).catch(function (err) { alert(err.message || 'Delete failed'); });
    }

    var uploads = canEdit && progressEl && window.UploadQueue ? UploadQueue.create(progressEl, {
        url: '../api/add_equipment_upload.php',
        fields: function () { return { equipment_id: selectedEquipmentId, field: 'dimension' }; },
        onFileDone: function () { return fetchAndShowImages(selectedEquipmentId, true); }
    }) : null;

    tableBody.addEventListener('click', function(e) {
        var tr = e.target.closest('tr');
        if (!tr || tr.classList.contains('disabled-row')) return;
        if (uploads && uploads.isRunning() && tr !== selectedRow) {
            alert('Images are still uploading for the selected truck. Wait for them to finish, or cancel, before picking another row.');
            return;
        }

        if (selectedRow) selectedRow.classList.remove('selected');
        tr.classList.add('selected');
        selectedRow = tr;

        var equipmentId = tr.getAttribute('data-equipment-id');
        if (isValidEquipmentId(equipmentId)) {
            selectedEquipmentId = equipmentId;
            setAddEnabled(true);
            fetchAndShowImages(equipmentId, false);
        } else {
            selectedEquipmentId = null;
            setAddEnabled(false);
            countMsg.textContent = '';
            showMessage('No valid equipment ID');
        }
    });

    if (addImageBtn) {
        addImageBtn.addEventListener('click', function() {
            if (!isValidEquipmentId(selectedEquipmentId)) {
                alert('Please select a valid equipment row first.');
                return;
            }
            imageInput.value = '';
            imageInput.click();
        });
    }

    imageInput.addEventListener('change', function() {
        if (!isValidEquipmentId(selectedEquipmentId)) {
            alert('Please select a valid equipment row first.');
            imageInput.value = '';
            return;
        }
        if (uploads) uploads.add(imageInput.files);
        imageInput.value = '';
    });

    // Print only the table
    document.getElementById('printTableBtn').addEventListener('click', function() {
        var table = document.querySelector('.dimension-table').outerHTML;
        var win = window.open('', '', 'width=900,height=700');
        win.document.write('<html><head><title>Print Table</title>');
        win.document.write('<link rel="stylesheet" href="../../../assets/css/base.css" />');
        win.document.write('<style>body{background:#fff!important;} .dimension-table{margin-top:24px;} th,td{font-size:13px;padding:4px 8px;} </style>');
        win.document.write('</head><body>');
        win.document.write(table);
        win.document.write('</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function(){ win.print(); win.close(); }, 400);
    });

    // Download as CSV
    document.getElementById('downloadTableBtn').addEventListener('click', function() {
        var table = document.querySelector('.dimension-table');
        var rows = Array.from(table.querySelectorAll('tr'));
        var csv = rows.map(function(row) {
            var cells = Array.from(row.querySelectorAll('th,td'));
            return cells.map(function(cell) {
                var text = (cell.innerHTML || '').replace(/<br\s*\/?>(\s*)?/gi, ' ');
                return '"' + text.replace(/"/g, '""').trim() + '"';
            }).join(',');
        }).join('\n');

        var blob = new Blob([csv], { type: 'text/csv' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = 'dimension_cheat_sheet.csv';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    });

    // Image scroller arrows removed — use native scrollbar inside the image panel

});
