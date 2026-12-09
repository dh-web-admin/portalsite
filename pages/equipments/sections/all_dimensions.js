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
    // Image panel logic
    // ---------------------------------
    var tableBody = document.getElementById('dimensionTableBody');
    var imageList = document.getElementById('dimensionImageList');
    var addImageBtn = document.getElementById('addImageBtn');
    var uploadImagesBtn = document.getElementById('uploadImagesBtn');
    var uploadBtnContainer = document.getElementById('uploadBtnContainer');
    var imageInput = document.getElementById('dimensionImageInput');
    var countMsg = document.getElementById('dimensionImageCountMsg');
    var selectedRow = null;
    var selectedEquipmentId = null;
    var selectedFiles = [];

    function isValidEquipmentId(eid) { return eid && eid !== '0' && !/^temp_/.test(eid); }

    // The API returns canonical `file_url` values (e.g. /uploads/equipment/...).
    // Use the value directly in the UI; do not attempt to rewrite or guess prefixes.

    function clearSelectedPreviews() {
        var previewDiv = document.getElementById('dimensionImagePreviewList');
        if (previewDiv) previewDiv.remove();
        uploadBtnContainer.classList.remove('visible');
        uploadImagesBtn.disabled = true;
        imageInput.value = '';
    }

    function fetchAndShowImages(equipmentId) {
        imageList.innerHTML = '<span class="no-image">Loading...</span>';
        countMsg.textContent = '';
        clearSelectedPreviews();
        selectedFiles = [];
        uploadImagesBtn.disabled = true;
        uploadBtnContainer.classList.remove('visible');
        imageInput.value = '';

        var apiUrl = '/pages/equipments/api/get_equipment_uploads.php';

        fetch(apiUrl + '?equipment_id=' + encodeURIComponent(equipmentId))
            .then(function(res){
                return res.text().then(function(text){
                    try { return JSON.parse(text); }
                    catch(err){ console.error('get_equipment_uploads invalid JSON:', text); return { success:false }; }
                });
            })
            .then(function(data){
                imageList.innerHTML = '';
                if (data && data.success && data.uploads && data.uploads.dimension && data.uploads.dimension.length > 0) {
                    var n = data.uploads.dimension.length;
                    countMsg.textContent = n + ' image' + (n > 1 ? 's' : '') + ' added';
                    addImageBtn.textContent = 'Add More';
                    data.uploads.dimension.forEach(function(upload) {
                        var card = document.createElement('div');
                        card.className = 'uploaded-image-card';
                        card.setAttribute('data-upload-id', upload.id || '');

                        var delBtn = document.createElement('button');
                        delBtn.className = 'delete-image-btn';
                        delBtn.setAttribute('title', 'Delete image');
                        delBtn.innerHTML = '<span class="icon">&#x2716;</span><span class="label">Delete</span>';
                        delBtn.addEventListener('click', function(ev) {
                            ev.stopPropagation();
                            if (!confirm('Delete this image?')) return;
                            var uploadId = upload.id || card.getAttribute('data-upload-id');
                            if (!uploadId) return alert('Missing upload id');
                            fetch('/pages/equipments/api/delete_equipment_upload.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                body: 'id=' + encodeURIComponent(uploadId)
                            }).then(function(res){ return res.json().catch(function(){ return { success:false }; }); })
                            .then(function(j){
                                if (j && j.success) {
                                    card.remove();
                                    // update count message
                                    var cards = imageList.querySelectorAll('.uploaded-image-card');
                                    var n = cards.length;
                                    if (n > 0) countMsg.textContent = n + ' image' + (n>1?'s':'') + ' added';
                                    else {
                                        countMsg.textContent = 'No image uploaded for this equipment.';
                                        var msg = document.createElement('span'); msg.className = 'no-image'; msg.textContent = 'No image uploaded for this equipment.'; imageList.appendChild(msg);
                                    }
                                } else {
                                    alert('Delete failed');
                                }
                            }).catch(function(){ alert('Network error'); });
                        });

                        var img = document.createElement('img');
                        img.src = upload.file_url || '';
                        img.alt = 'Equipment Photo';
                        img.onerror = function(){
                            var errSpan = document.createElement('span');
                            errSpan.className = 'no-image';
                            errSpan.textContent = 'Error loading image: ' + (upload.file_url || '');
                            img.replaceWith(errSpan);
                        };

                        card.appendChild(delBtn);
                        card.appendChild(img);
                        imageList.appendChild(card);
                    });
                } else {
                    addImageBtn.textContent = 'Add Image';
                    var msg = document.createElement('span');
                    msg.className = 'no-image';
                    msg.textContent = 'No image uploaded for this equipment.';
                    imageList.appendChild(msg);
                }
            })
            .catch(function(err){
                console.error(err);
                imageList.innerHTML = '<span class="no-image">Error loading images</span>';
            });
    }

    function showSelectedPreviews(files) {
        clearSelectedPreviews();
        if (!files || files.length === 0) return;

        var previewDiv = document.createElement('div');
        previewDiv.id = 'dimensionImagePreviewList';

        Array.from(files).forEach(function(file) {
            var reader = new FileReader();
            var img = document.createElement('img');
            reader.onload = function(e) { img.src = e.target.result; };
            reader.readAsDataURL(file);
            previewDiv.appendChild(img);
        });

        imageList.insertBefore(previewDiv, imageList.firstChild);
        uploadBtnContainer.classList.add('visible');
        uploadImagesBtn.disabled = false;
    }

    tableBody.addEventListener('click', function(e) {
        var tr = e.target.closest('tr');
        if (!tr || tr.classList.contains('disabled-row')) return;

        if (selectedRow) selectedRow.classList.remove('selected');
        tr.classList.add('selected');
        selectedRow = tr;

        var equipmentId = tr.getAttribute('data-equipment-id');
        if (isValidEquipmentId(equipmentId)) {
            selectedEquipmentId = equipmentId;
            addImageBtn.disabled = false;
            addImageBtn.style.opacity = 1;
            addImageBtn.style.cursor = 'pointer';
            fetchAndShowImages(equipmentId);
        } else {
            selectedEquipmentId = null;
            addImageBtn.disabled = true;
            addImageBtn.style.opacity = 0.5;
            addImageBtn.style.cursor = 'not-allowed';
            imageList.innerHTML = '<span class="no-image">No valid equipment ID</span>';
            clearSelectedPreviews();
        }
    });

    addImageBtn.addEventListener('click', function() {
        if (!isValidEquipmentId(selectedEquipmentId)) {
            alert('Please select a valid equipment row first.');
            return;
        }
        imageInput.value = '';
        imageInput.click();
    });

    imageInput.addEventListener('change', function() {
        if (!isValidEquipmentId(selectedEquipmentId)) {
            alert('Please select a valid equipment row first.');
            imageInput.value = '';
            return;
        }
        selectedFiles = imageInput.files ? Array.from(imageInput.files) : [];
        showSelectedPreviews(selectedFiles);
    });

    uploadImagesBtn.addEventListener('click', function(e) {
        e.preventDefault();
        if (!isValidEquipmentId(selectedEquipmentId)) return alert('Select a valid equipment row first.');
        if (!selectedFiles || selectedFiles.length === 0) return alert('Select images first.');

        uploadImagesBtn.disabled = true;
        addImageBtn.disabled = true;
        addImageBtn.style.opacity = 0.5;

        countMsg.textContent = 'Uploading ' + selectedFiles.length + ' image(s)...';
        countMsg.style.color = '#667eea';

        var apiUrl = '/pages/equipments/api/add_equipment_upload.php';

        var uploads = selectedFiles.map(function(file) {
            var fd = new FormData();
            fd.append('equipment_id', selectedEquipmentId);
            fd.append('file', file);
            fd.append('field', 'dimension');

            return fetch(apiUrl, { method:'POST', body:fd })
                .then(function(res){ return res.json().catch(function(){ return { success:false }; }); })
                .catch(function(){ return { success:false }; });
        });

        Promise.all(uploads).then(function(results) {
            var success = results.filter(r => r && r.success).length;
            var fail = results.length - success;

            if (success > 0 && fail === 0) { countMsg.textContent = success + ' image(s) uploaded successfully!'; countMsg.style.color = '#22c55e'; }
            else if (success > 0) { countMsg.textContent = success + ' uploaded, ' + fail + ' failed.'; countMsg.style.color = '#eab308'; }
            else { countMsg.textContent = 'Upload failed. Check console.'; countMsg.style.color = '#dc2626'; }

            imageInput.value = '';
            setTimeout(function(){
                fetchAndShowImages(selectedEquipmentId);
                clearSelectedPreviews();
                addImageBtn.disabled = false;
                addImageBtn.style.opacity = 1;
                addImageBtn.style.cursor = 'pointer';
            }, 1200);
        });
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
