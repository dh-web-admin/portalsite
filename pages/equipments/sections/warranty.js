/**
 * Equipment documents (Warranty, Manuals) — file list selection/delete,
 * preview panel, upload, and download/print of the selected file.
 *
 * Reads { canEdit, equipmentId, field } from the page-data JSON island (set by
 * portal_start()'s page_data option) in place of PHP-interpolated
 * <script> variables.
 */
document.addEventListener('DOMContentLoaded', function() {
    var pageDataEl = document.getElementById('page-data');
    var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
    var IS_ADMIN = !!pageData.canEdit;
    var equipmentId = pageData.equipmentId;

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

    var fileList = document.getElementById('filterFileList');
    var previewWindow = document.getElementById('filterPreviewWindow');
    var previewCountMsg = document.getElementById('filterPreviewCountMsg');
    var uploadBtn = document.getElementById('uploadFilterBtn');
    var fileInput = document.getElementById('filterFileInput');
    var selectedFileUrl = null;
    var selectedFileName = null;
    function showPreview(url, name) {
        previewWindow.innerHTML = '';
        if (!url) {
            previewWindow.innerHTML = '<span class="no-image">No file selected</span>';
            previewCountMsg.textContent = '';
            return;
        }
        var ext = url.split('.').pop().toLowerCase();
        var isImage = ['jpg','jpeg','png','gif','bmp','webp','svg'].includes(ext);
        previewCountMsg.textContent = name;
        if (isImage) {
            var img = document.createElement('img');
            img.src = url;
            img.alt = name;
            img.style.width = '100%';
            img.style.height = '100%';
            img.style.objectFit = 'contain';
            img.style.borderRadius = '12px';
            img.style.display = 'block';
            img.onerror = function() { previewWindow.innerHTML += '<span style="color:#b91c1c;">Image could not be loaded.</span>'; };
            previewWindow.appendChild(img);
        } else {
            var link = document.createElement('a');
            link.href = url;
            link.textContent = 'Download/View File';
            link.target = '_blank';
            previewWindow.appendChild(link);
        }
    }
    fileList.addEventListener('click', function(e) {
        var item = e.target.closest('.filter-file-item');
        if (!item) return;
        // Handle delete button
        if (e.target.classList.contains('delete-upload-btn')) {
            if (!IS_ADMIN) return;
            var fileId = item.getAttribute('data-file-id');
            var fileName = item.querySelector('.file-name').textContent;
            if (confirm('Are you sure you want to delete "' + fileName + '"? This cannot be undone.')) {
                fetch('../api/delete_equipment_upload.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + encodeURIComponent(fileId)
                })
                .then(r => r.json())
                .then(res => {
                    var msgBox = document.getElementById('uploadStatusMsg');
                    if (res.success) {
                        item.remove();
                        previewWindow.innerHTML = '<span class="no-image">No file selected</span>';
                        previewCountMsg.textContent = '';
                        if (msgBox) {
                            msgBox.style.display = 'block';
                            msgBox.textContent = 'File deleted.';
                            msgBox.style.color = '#22c55e';
                        }
                    } else {
                        if (msgBox) {
                            msgBox.style.display = 'block';
                            msgBox.textContent = 'Delete failed: ' + (res.error || 'Unknown error');
                            msgBox.style.color = '#dc2626';
                        } else {
                            alert('Delete failed: ' + (res.error || 'Unknown error'));
                        }
                    }
                }).catch(function(err){
                    var msgBox = document.getElementById('uploadStatusMsg');
                    if (msgBox) {
                        msgBox.style.display = 'block';
                        msgBox.textContent = 'Delete failed: ' + (err && err.message ? err.message : 'Network error');
                        msgBox.style.color = '#dc2626';
                    }
                });
            }
            return;
        }
        // Preview logic
        fileList.querySelectorAll('.filter-file-item').forEach(i => i.classList.remove('selected'));
        item.classList.add('selected');
        selectedFileUrl = item.getAttribute('data-file-url');
        selectedFileName = item.querySelector('.file-name').textContent;
        showPreview(selectedFileUrl, selectedFileName);
    });
    if (IS_ADMIN) {
        if (uploadBtn) {
            uploadBtn.addEventListener('click', function() { fileInput.click(); });
        }
    }
    fileInput.addEventListener('change', function() {
        if (!IS_ADMIN) return;
        if (!equipmentId || !fileInput.files.length) return;
        var files = Array.from(fileInput.files);
        var uploads = files.map(file => {
            var formData = new FormData();
            formData.append('equipment_id', equipmentId);
            formData.append('file', file);
            formData.append('field', pageData.field || 'warranty');
            // Use relative path for API endpoint
            return fetch('../api/add_equipment_upload.php', { method:'POST', body:formData }).then(r => r.json());
        });
        Promise.all(uploads).then(results => {
            var success = results.filter(r => r && r.success).length;
            var fail = results.length - success;
            var msgBox = document.getElementById('uploadStatusMsg');
            // Always clear file input after upload
            fileInput.value = '';
            if (msgBox) {
                msgBox.style.display = 'block';
                if (success > 0 && fail === 0) {
                    msgBox.textContent = success + ' file(s) uploaded successfully!';
                    msgBox.style.color = '#22c55e';
                } else if (success > 0 && fail > 0) {
                    msgBox.textContent = success + ' uploaded, ' + fail + ' failed.';
                    msgBox.style.color = '#eab308';
                } else {
                    msgBox.textContent = 'Upload failed.';
                    msgBox.style.color = '#dc2626';
                }
            }
            setTimeout(function(){ location.reload(); }, 1200);
        }).catch(function(err){
            fileInput.value = '';
            var msgBox = document.getElementById('uploadStatusMsg');
            if (msgBox) {
                msgBox.style.display = 'block';
                msgBox.textContent = 'Upload failed: ' + (err && err.message ? err.message : 'Network error');
                msgBox.style.color = '#dc2626';
            }
        });
    });
    document.getElementById('downloadFilterBtn').addEventListener('click', function() {
        if (!selectedFileUrl) return;
        var a = document.createElement('a');
        a.href = selectedFileUrl;
        a.download = selectedFileName || 'file';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    });
    document.getElementById('printFilterBtn').addEventListener('click', function() {
        if (!selectedFileUrl) return;
        var ext = selectedFileUrl.split('.').pop().toLowerCase();
        var isImage = ['jpg','jpeg','png','gif','bmp','webp','svg'].includes(ext);
        var isDoc = ['pdf','txt','doc','docx','xls','xlsx','csv'].includes(ext);
        var printWindow = window.open('', '', 'width=900,height=700');
        if (isImage) {
            printWindow.document.write('<html><head><title>Print</title></head><body style="margin:0;padding:0;"><img src="' + selectedFileUrl + '" style="max-width:100vw;max-height:100vh;display:block;margin:auto;" /></body></html>');
        } else if (isDoc) {
            if (ext === 'pdf') {
                printWindow.document.write('<html><head><title>Print</title></head><body style="margin:0;padding:0;"><embed src="' + selectedFileUrl + '" type="application/pdf" width="100%" height="100%"></embed></body></html>');
            } else {
                printWindow.document.write('<html><head><title>Print</title></head><body style="margin:0;padding:0;"><iframe src="' + selectedFileUrl + '" style="width:100vw;height:100vh;border:none;"></iframe></body></html>');
            }
        } else {
            printWindow.document.write('<html><head><title>Print</title></head><body><p>Cannot print this file type.</p></body></html>');
        }
        printWindow.document.close();
        printWindow.focus();
        setTimeout(function(){ printWindow.print(); printWindow.close(); }, 600);
    });
});
