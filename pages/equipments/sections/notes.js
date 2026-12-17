/**
 * Equipment Notes — add/edit/delete note UI, attachment preview, and the
 * fixed equipment-switcher ribbon.
 *
 * Reads { allEquipments, equipmentId, canEdit, noteFiles, pdfjs } from the page-data JSON island
 * (set by portal_start()'s page_data option) in place of PHP-interpolated
 * <script> variables.
 */
(function() {
    var pageDataEl = document.getElementById('page-data');
    var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
    var INITIAL_EQUIPMENTS = pageData.allEquipments || [];
    var CURRENT_EQUIPMENT_ID = pageData.equipmentId;

    function buildRibbon() {
        var ribbon = document.getElementById('equipmentRibbon');
        if (!ribbon) return;
        ribbon.innerHTML = '';

        if (!INITIAL_EQUIPMENTS || !INITIAL_EQUIPMENTS.length) {
            var note = document.createElement('div');
            note.style.color = '#64748b';
            note.textContent = 'No equipments found';
            ribbon.appendChild(note);
            return;
        }

        INITIAL_EQUIPMENTS.forEach(function(eq) {
            var chip = document.createElement('button');
            chip.className = 'equipment-chip';
            chip.type = 'button';
            chip.style.whiteSpace = 'nowrap';
            chip.dataset.eid = eq.equipment_id;
            chip.textContent = (eq.number && eq.number !== '') ? eq.number : ('#' + eq.equipment_id);
            chip.addEventListener('click', function() {
                window.location.href = 'notes.php?id=' + eq.equipment_id;
            });
            ribbon.appendChild(chip);
        });

        var currentChip = ribbon.querySelector('.equipment-chip[data-eid="' + CURRENT_EQUIPMENT_ID + '"]');
        if (currentChip) {
            currentChip.classList.add('is-selected');
        }
    }

    document.addEventListener('DOMContentLoaded', buildRibbon);

    // Add note form logic
    var addBtn = document.getElementById('addNoteBtn');
    var form = document.getElementById('notesForm');
    var cancelBtn = document.getElementById('cancelNoteBtn');
    var textarea = document.getElementById('item_text');

    if (addBtn && form) {
        addBtn.addEventListener('click', function() {
            form.style.display = 'block';
            addBtn.style.display = 'none';
            if (textarea) textarea.focus();
        });
    }

    if (cancelBtn && form && addBtn) {
        cancelBtn.addEventListener('click', function() {
            form.style.display = 'none';
            addBtn.style.display = 'inline-block';
            if (textarea) textarea.value = '';
            var preview = document.getElementById('selectedFilesPreview');
            if (preview) preview.innerHTML = '';
            var fileInput = document.getElementById('noteAttachments');
            if (fileInput) fileInput.value = '';
        });
    }

    // Show selected file names preview
    var fileInput = document.getElementById('noteAttachments');
    var preview = document.getElementById('selectedFilesPreview');
    if (fileInput && preview) {
        fileInput.addEventListener('change', function() {
            preview.innerHTML = '';
            Array.from(fileInput.files).forEach(function(f) {
                var chip = document.createElement('span');
                chip.className = 'selected-file-chip';
                chip.textContent = '📎 ' + f.name;
                preview.appendChild(chip);
            });
        });
    }

    // Attachments: large tiles (shared /assets/js/file-tiles.js), Delete in
    // the corner and Preview along the bottom of each.
    var CAN_EDIT = !!pageData.canEdit;
    var NOTE_FILES = pageData.noteFiles || {};
    if (window.FilePreview && pageData.pdfjs) FilePreview.configure({ pdfjs: pageData.pdfjs });

    function deleteAttachment(f) {
        if (!confirm('Delete "' + f.name + '" from this note?')) return;
        var post = document.createElement('form');
        post.method = 'POST';
        post.action = 'notes.php?id=' + encodeURIComponent(CURRENT_EQUIPMENT_ID);
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'delete_attachment_id';
        input.value = f.id;
        post.appendChild(input);
        document.body.appendChild(post);
        post.submit();
    }

    document.querySelectorAll('ul.note-files[data-note-id]').forEach(function(list) {
        FileTiles.render(list, NOTE_FILES[list.dataset.noteId] || [], {
            canDelete: CAN_EDIT,
            onDelete: deleteAttachment,
            empty: 'No attachments'
        });
    });

    // Saving a note with files: the note is saved first, then each file is
    // sent in pieces with progress (past Cloudflare's 100 MB request limit).
    var progressEl = document.getElementById('noteUploadProgress');
    var saveBtn = form ? form.querySelector('.btn-save') : null;
    var uploading = false;
    if (form && fileInput && progressEl && window.UploadQueue) {
        form.addEventListener('submit', function(e) {
            if (!fileInput.files.length) return;      // no files: the plain form post
            e.preventDefault();
            if (uploading) return;
            var files = Array.from(fileInput.files);
            var body = new FormData();
            body.append('item_text', textarea ? textarea.value : '');
            body.append('equipment_id', CURRENT_EQUIPMENT_ID);
            body.append('ajax', '1');
            uploading = true;
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving…'; }
            if (cancelBtn) cancelBtn.disabled = true;
            fetch('notes.php?id=' + encodeURIComponent(CURRENT_EQUIPMENT_ID), { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(res) {
                    if (!res || !res.success || !res.id) throw new Error('The note could not be saved.');
                    var done = 'notes.php?id=' + encodeURIComponent(CURRENT_EQUIPMENT_ID) + '&added=1';
                    if (textarea) textarea.readOnly = true;
                    fileInput.disabled = true;
                    if (preview) preview.innerHTML = '';
                    if (saveBtn) saveBtn.textContent = 'Uploading files…';
                    var queue = UploadQueue.create(progressEl, {
                        url: '../api/add_note_attachment.php',
                        fields: { note_id: res.id, equipment_id: CURRENT_EQUIPMENT_ID },
                        keepOpen: true,
                        onAllDone: function(summary) {
                            if (!summary.failed) { window.location.href = done; return; }
                            // The note is saved; say which files did not make it
                            // (the panel lists the reasons) and let them carry on.
                            uploading = false;
                            if (saveBtn) {
                                saveBtn.disabled = false;
                                saveBtn.textContent = 'Show the note';
                                saveBtn.type = 'button';
                                saveBtn.onclick = function() { window.location.href = done; };
                            }
                        }
                    });
                    queue.add(files);
                })
                .catch(function(err) {
                    uploading = false;
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Note'; }
                    if (cancelBtn) cancelBtn.disabled = false;
                    alert(err && err.message ? err.message : 'The note could not be saved.');
                });
        });
    }

    // Edit note logic
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.btn-edit-pencil').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = btn.dataset.id;
                var editForm = document.getElementById('editForm_' + id);
                var notesItem = btn.closest('.notes-item');
                var itemText = notesItem ? notesItem.querySelector('.item-text') : null;
                if (!editForm) return;
                if (itemText) itemText.style.display = 'none';
                editForm.style.display = 'block';
                btn.style.display = 'none';
                editForm.querySelector('.inline-edit-textarea').focus();
            });
        });
        document.querySelectorAll('.btn-edit-cancel').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var editForm = btn.closest('.inline-edit-form');
                var notesItem = btn.closest('.notes-item');
                var itemText = notesItem ? notesItem.querySelector('.item-text') : null;
                var pencilBtn = notesItem ? notesItem.querySelector('.btn-edit-pencil') : null;
                if (editForm) editForm.style.display = 'none';
                if (itemText) itemText.style.display = '';
                if (pencilBtn) pencilBtn.style.display = '';
            });
        });
    });
})();
