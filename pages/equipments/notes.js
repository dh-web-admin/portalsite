/**
 * Equipment Notes — add/edit/delete note UI, attachment preview, and the
 * fixed equipment-switcher ribbon.
 *
 * Reads { allEquipments, equipmentId } from the page-data JSON island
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
