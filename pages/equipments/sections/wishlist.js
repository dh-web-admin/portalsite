/**
 * Equipment Wishlist — add/edit/delete item UI and the fixed
 * equipment-switcher ribbon.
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
                var url = 'wishlist.php?id=' + eq.equipment_id;
                window.location.href = url;
            });
            ribbon.appendChild(chip);
        });

        var currentChip = ribbon.querySelector('.equipment-chip[data-eid="' + CURRENT_EQUIPMENT_ID + '"]');
        if (currentChip) {
            currentChip.classList.add('is-selected');
        }
    }

    document.addEventListener('DOMContentLoaded', buildRibbon);

    (function(){
        var backBtn = document.getElementById('backBtn');
        if (backBtn) {
            backBtn.addEventListener('click', function(e){
                try {
                    var ref = document.referrer || '';
                    var isPrevWishlist = ref && ref.indexOf(location.origin) === 0 && ref.indexOf('/pages/equipments/sections/wishlist.php') !== -1;
                    if (isPrevWishlist) {
                        return;
                    }
                    if (ref && ref.indexOf(location.origin) === 0) {
                        e.preventDefault();
                        history.back();
                    }
                } catch (err) {}
            });
        }
    })();

    // Wishlist add form logic
    var addBtn = document.getElementById('addWishlistBtn');
    var form = document.getElementById('wishlistForm');
    var cancelBtn = document.getElementById('cancelWishlistBtn');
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
        });
    }

    // Edit item logic
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.btn-edit-pencil').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = btn.dataset.id;
                var editForm = document.getElementById('editForm_' + id);
                var wishlistItem = btn.closest('.wishlist-item');
                var itemText = wishlistItem ? wishlistItem.querySelector('.item-text') : null;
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
                var wishlistItem = btn.closest('.wishlist-item');
                var itemText = wishlistItem ? wishlistItem.querySelector('.item-text') : null;
                var pencilBtn = wishlistItem ? wishlistItem.querySelector('.btn-edit-pencil') : null;
                if (editForm) editForm.style.display = 'none';
                if (itemText) itemText.style.display = '';
                if (pencilBtn) pencilBtn.style.display = '';
            });
        });
    });
})();
