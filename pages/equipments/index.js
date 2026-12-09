/**
 * Equipments — table sort/filter menu, the add/edit/hours/type/location/
 * warranty modals, and the inline warranty upload widget.
 */
(function(){
			'use strict';

			// Sort functionality
			var tbody = document.querySelector('.equipment-table tbody');
			var buttons = document.querySelectorAll('.equip-sort-btn');
			var sortMenu = document.getElementById('equipSortMenu');
			var menuOpen = false;
			var currentSortKey = null;

			function closeMenu(){
				if (!menuOpen) return;
				sortMenu.style.display = 'none';
				sortMenu.setAttribute('aria-hidden','true');
				sortMenu.innerHTML = '';
				menuOpen = false;
				currentSortKey = null;
			}

			function getRows(){
				return Array.prototype.slice.call(tbody.querySelectorAll('tr'))
					.filter(function(tr){ return tr.getAttribute('data-equipment-id'); });
			}

			function stableFallback(a, b){
				var ai = parseInt(a.getAttribute('data-original-index') || '0', 10);
				var bi = parseInt(b.getAttribute('data-original-index') || '0', 10);
				return ai - bi;
			}

			function replaceRows(rows){
				var emptyRow = tbody.querySelector('tr:not([data-equipment-id])');
				rows.forEach(function(tr){ tbody.appendChild(tr); });
				if (emptyRow) tbody.appendChild(emptyRow);
			}

			function applyTextSort(direction){
				var rows = getRows();
				rows.sort(function(a, b){
					var av = (a.getAttribute('data-sort-equipment-number') || '').toLowerCase();
					var bv = (b.getAttribute('data-sort-equipment-number') || '').toLowerCase();
					if (av < bv) return direction === 'asc' ? -1 : 1;
					if (av > bv) return direction === 'asc' ? 1 : -1;
					return stableFallback(a, b);
				});
				replaceRows(rows);
			}

			function applyHoursSort(direction){
				var rows = getRows();
				rows.sort(function(a, b){
					var av = parseFloat(a.getAttribute('data-sort-current-hours') || '0');
					var bv = parseFloat(b.getAttribute('data-sort-current-hours') || '0');
					if (av < bv) return direction === 'asc' ? -1 : 1;
					if (av > bv) return direction === 'asc' ? 1 : -1;
					return stableFallback(a, b);
				});
				replaceRows(rows);
			}

			function applyStatusSort(key, preferred){
				var order;
				if (preferred === 'good') order = ['good', 'warn', 'bad', 'neutral'];
				else if (preferred === 'warn') order = ['warn', 'good', 'bad', 'neutral'];
				else order = ['bad', 'warn', 'good', 'neutral'];

				var rows = getRows();
				rows.sort(function(a, b){
					var attr;
					if (key === 'operating_condition') attr = 'data-sort-operating-condition';
					else if (key === 'oil_status') attr = 'data-sort-oil-status';
					else attr = 'data-sort-air-filters';
					var av = a.getAttribute(attr) || 'neutral';
					var bv = b.getAttribute(attr) || 'neutral';
					var ai = order.indexOf(av); if (ai === -1) ai = order.length;
					var bi = order.indexOf(bv); if (bi === -1) bi = order.length;
					if (ai < bi) return -1;
					if (ai > bi) return 1;
					return stableFallback(a, b);
				});
				replaceRows(rows);
			}

			var currentTypeFilter = 'all';

			function applyTypeFilter(typeValue){
				currentTypeFilter = typeValue;
				var rows = getRows();
				rows.forEach(function(tr){
					if (typeValue === 'all') {
						tr.style.display = '';
					} else {
						var rowType = (tr.getAttribute('data-type') || '').trim();
						if (rowType.toLowerCase() === typeValue.toLowerCase()) {
							tr.style.display = '';
						} else {
							tr.style.display = 'none';
						}
					}
				});
			}

			function openMenuFor(btn, key){
				currentSortKey = key;
				sortMenu.innerHTML = '';
				sortMenu.setAttribute('aria-hidden','false');
				sortMenu.style.display = 'block';
				menuOpen = true;

				var rect = btn.getBoundingClientRect();
				var menuWidth = 190;
				var scrollX = window.pageXOffset || window.scrollX || 0;
				var scrollY = window.pageYOffset || window.scrollY || 0;
				var left = rect.left + scrollX;
				var top = rect.bottom + scrollY + 6;
				var maxLeft = (scrollX + window.innerWidth) - menuWidth - 10;
				if (left > maxLeft) left = Math.max(10, maxLeft);
				sortMenu.style.left = left + 'px';
				sortMenu.style.top = top + 'px';

				function addOption(label, action, isActive){
					var opt = document.createElement('button');
					opt.type = 'button';
					opt.className = 'equip-sort-option';
					if (isActive) {
						opt.style.background = 'rgba(15, 23, 42, 0.08)';
						opt.style.fontWeight = '900';
					}
					opt.textContent = label;
					opt.addEventListener('click', function(e){
						e.preventDefault();
						e.stopPropagation();
						action();
						closeMenu();
					});
					sortMenu.appendChild(opt);
				}

				if (key === 'type') {
					// Get all unique types from table rows
					var rows = getRows();
					var types = [];
					var typeMap = {};
					rows.forEach(function(tr){
						var rowType = (tr.getAttribute('data-type') || '').trim();
						if (rowType && !typeMap[rowType.toLowerCase()]) {
							typeMap[rowType.toLowerCase()] = rowType;
							types.push(rowType);
						}
					});
					types.sort(function(a, b){
						return a.localeCompare(b);
					});
					
					// Add "All" option as default
					addOption('All', function(){ applyTypeFilter('all'); }, currentTypeFilter === 'all');
					// Add each unique type
					types.forEach(function(type){
						addOption(type, function(){ applyTypeFilter(type); }, currentTypeFilter.toLowerCase() === type.toLowerCase());
					});
				} else if (key === 'operating_condition' || key === 'oil_status' || key === 'air_filters') {
					addOption('Green', function(){ applyStatusSort(key, 'good'); });
					addOption('Yellow', function(){ applyStatusSort(key, 'warn'); });
					addOption('Red', function(){ applyStatusSort(key, 'bad'); });
				} else if (key === 'current_hours') {
					addOption('Highest', function(){ applyHoursSort('desc'); });
					addOption('Lowest', function(){ applyHoursSort('asc'); });
				} else if (key === 'equipment_number') {
					addOption('A → Z', function(){ applyTextSort('asc'); });
					addOption('Z → A', function(){ applyTextSort('desc'); });
				}
			}

			buttons.forEach(function(btn){
				btn.addEventListener('click', function(e){
					e.preventDefault();
					e.stopPropagation();
					var key = btn.getAttribute('data-sort');
					if (menuOpen && currentSortKey === key) {
						closeMenu();
						return;
					}
					openMenuFor(btn, key);
				});
			});

			document.addEventListener('click', function(e){ 
				// Don't close if clicking inside the sort menu
				if (menuOpen && sortMenu && !sortMenu.contains(e.target)) {
					closeMenu();
				}
			});
			document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && menuOpen) closeMenu(); });
			window.addEventListener('resize', function(){ if (menuOpen) closeMenu(); });
			window.addEventListener('scroll', function(){ if (menuOpen) closeMenu(); }, true);

			// Add Equipment Modal functionality
			var newBtn = document.getElementById('newEquipmentBtn');
			var newModal = document.getElementById('newEquipmentModal');
			var closeNewBtn = document.getElementById('closeNewEquipmentModal');
			var cancelNewBtn = document.getElementById('cancelNewEquipment');
			var newForm = document.getElementById('newEquipmentForm');
			var newErrBox = document.getElementById('newEquipmentError');
			var saveNewBtn = document.getElementById('saveNewEquipment');

			function openNewModal(){
				if (!newModal) return;
				newModal.classList.add('is-open');
				newModal.setAttribute('aria-hidden','false');
				if (newErrBox) { newErrBox.style.display = 'none'; newErrBox.textContent = ''; }
				var first = document.getElementById('eq_equipment_number');
				if (first) first.focus();
			}

			function closeNewModal(){
				if (!newModal) return;
				newModal.classList.remove('is-open');
				newModal.setAttribute('aria-hidden','true');
				if (newForm) newForm.reset();
				if (newErrBox) { newErrBox.style.display = 'none'; newErrBox.textContent = ''; }
			}

			if (newBtn) newBtn.addEventListener('click', function(e){ 
				e.preventDefault();
				e.stopPropagation();
				openNewModal(); 
			});
			if (closeNewBtn) closeNewBtn.addEventListener('click', function(){ closeNewModal(); });
			if (cancelNewBtn) cancelNewBtn.addEventListener('click', function(){ closeNewModal(); });
			if (newModal) newModal.addEventListener('click', function(e){ if (e.target === newModal) closeNewModal(); });
			document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && newModal && newModal.classList.contains('is-open')) closeNewModal(); });

			var dhssPrimary = document.getElementById('eq_dhss_equipment_number');
			var dhssDisplay = document.getElementById('eq_dhss_equipment_number_display');
			function syncDhssDisplay(){
				if (!dhssPrimary || !dhssDisplay) return;
				dhssDisplay.value = dhssPrimary.value;
			}
			if (dhssPrimary && dhssDisplay) {
				dhssPrimary.addEventListener('input', syncDhssDisplay);
				dhssPrimary.addEventListener('change', syncDhssDisplay);
				syncDhssDisplay();
			}
			if (newForm && dhssDisplay) {
				newForm.addEventListener('reset', function(){ dhssDisplay.value = ''; });
			}

			if (newForm) newForm.addEventListener('submit', function(e){
				e.preventDefault();
				if (saveNewBtn) { saveNewBtn.disabled = true; saveNewBtn.textContent = 'Saving...'; }
				if (newErrBox) { newErrBox.style.display = 'none'; newErrBox.textContent = ''; }

				var fd = new FormData(newForm);
				var warrantyFiles = fd.getAll('warranty').filter(function(f){ return f && f.name; });
				fd.delete('warranty');
				fetch('api/add_equipment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
					.then(function(res){
						if (!res.ok || !res.json || !res.json.success) {
							var msg = (res.json && res.json.message) ? res.json.message : 'Failed to save equipment';
							if (newErrBox) { newErrBox.textContent = msg; newErrBox.style.display = 'block'; }
							return;
						}
						if (!warrantyFiles.length) { window.location.reload(); return; }
						// Saved; now attach the warranty file to it, the same way the Warranty button does.
						var up = new FormData();
						up.append('equipment_id', res.json.equipment_id);
						up.append('field', 'warranty');
						warrantyFiles.forEach(function(f){ up.append('files[]', f); });
						return fetch('api/add_equipment_upload.php', { method: 'POST', body: up, credentials: 'same-origin' })
							.then(function(r){ return r.json().catch(function(){ return {}; }); })
							.then(function(j){
								if (!j || !j.success) alert('The equipment was saved, but the warranty file could not be uploaded. Use the Warranty button to try again.');
								window.location.reload();
							});
					})
					.catch(function(){
						if (newErrBox) { newErrBox.textContent = 'Network error while saving'; newErrBox.style.display = 'block'; }
					})
					.finally(function(){
						if (saveNewBtn) { saveNewBtn.disabled = false; saveNewBtn.textContent = 'Save'; }
					});
			});

			// Edit Equipment Modal functionality
			var editModal = document.getElementById('editEquipmentModal');
			var closeEditBtn = document.getElementById('closeEditEquipmentModal');
			var cancelEditBtn = document.getElementById('cancelEditEquipment');
			var editForm = document.getElementById('editEquipmentForm');
			var editErrBox = document.getElementById('editEquipmentError');
			var saveEditBtn = document.getElementById('saveEditEquipment');


			function openEditModal(row){
				if (!editModal || !row) return;
				var equipmentId = row.getAttribute('data-equipment-id');
				var equipmentNumber = row.getAttribute('data-equipment-number');
				var type = row.getAttribute('data-type');
				var operatingCondition = row.getAttribute('data-operating-condition');
				var location = row.getAttribute('data-location');
				var currentHours = row.getAttribute('data-current-hours');
				var oilStatus = row.getAttribute('data-oil-status');


				document.getElementById('edit_equipment_id').value = equipmentId || '';
				document.getElementById('edit_dhss_equipment_number').value = equipmentNumber || '';
				document.getElementById('edit_type').value = type || '';
				document.getElementById('edit_location').value = location || '';
				document.getElementById('edit_current_hours').value = currentHours || '0';
				// Operating condition and oil status fields removed from edit modal
				// DHCST and DHSS Equipment Number
				var dhcst = row.getAttribute('data-dhcst-equipment-number') || '';
				var dhcstInput = document.getElementById('edit_dhcst_equipment_number');
				if (dhcstInput) dhcstInput.value = dhcst;

				// Additional Details fields (clear by default)
				var additionalFields = [
					'vin',
					'vehicle_year',
					'make',
					'model',
					'engine',
					'engine_serial_number',
					'transmission',
					'trans_serial_number',
					'transfer_case_serial',
					'front_differential_serial',
					'middle_differential_serial',
					'rear_differential_serial'
				];
				additionalFields.forEach(function(field) {
					var el = document.getElementById('edit_' + field);
					if (el) el.value = row.getAttribute('data-' + field.replace(/_/g, '-')) || '';
				});

				// Clear previous previews
				['warranty'].forEach(function(field){
					var preview = document.querySelector('.equipment-upload-preview[data-field="'+field+'"]');
					if (preview) preview.innerHTML = '';
				});

				// Fetch and show uploaded files for this equipment
				if (equipmentId) {
					fetch('api/get_equipment_uploads.php?equipment_id=' + encodeURIComponent(equipmentId))
					.then(function(r){ return r.json(); })
					.then(function(data){
						if (!data.success) return;
						   ['warranty'].forEach(function(field){
							   var preview = document.querySelector('.equipment-upload-preview[data-field="'+field+'"]');
							   var label = document.getElementById(field + '_file_label');
							   if (preview) {
								   preview.innerHTML = '';
								   var hasFiles = (data.uploads && data.uploads[field] && data.uploads[field].length > 0);
								   if (label) {
									   label.childNodes[0].nodeValue = hasFiles ? 'Add More' : 'Browse...';
								   }
								   if (hasFiles) {
									   data.uploads[field].forEach(function(file){
										   var a = document.createElement('a');
										   a.href = file.file_url;
										   a.target = '_blank';
										   a.textContent = file.file_url.split('/').pop();
										   a.style.display = 'block';
										   a.style.marginTop = '4px';
										   preview.appendChild(a);
									   });
								   }
							   }
						   });
					});
				}

				editModal.classList.add('is-open');
				editModal.setAttribute('aria-hidden','false');
				if (editErrBox) { editErrBox.style.display = 'none'; editErrBox.textContent = ''; }
				var first = document.getElementById('edit_dhss_equipment_number');
				if (first) first.focus();
			}

			function closeEditModal(){
				if (!editModal) return;
				editModal.classList.remove('is-open');
				editModal.setAttribute('aria-hidden','true');
				if (editForm) editForm.reset();
				if (editErrBox) { editErrBox.style.display = 'none'; editErrBox.textContent = ''; }
			}

			// Attach click handlers to first-column buttons and edit icons
			document.addEventListener('click', function(e){
				if (e.target.classList.contains('equipment-open-edit')) {
					var rowBtn = e.target.closest('tr');
					if (rowBtn && rowBtn.getAttribute('data-equipment-id')) {
						e.preventDefault();
						e.stopPropagation();
						openEditModal(rowBtn);
						return;
					}
				}
				if (e.target.classList.contains('equipment-edit-icon')) {
					var row = e.target.closest('tr');
					if (row && row.getAttribute('data-equipment-id')) {
						e.preventDefault();
						e.stopPropagation();
						openEditModal(row);
					}
				}
			});

			// Hours quick-edit
			var hoursModal = document.getElementById('hoursModal');
			var closeHoursBtn = document.getElementById('closeHoursModal');
			var cancelHoursBtn = document.getElementById('cancelHoursEdit');
			var hoursForm = document.getElementById('hoursForm');
			var hoursInput = document.getElementById('hours_value');
			var hoursEquipmentId = document.getElementById('hours_equipment_id');
			var hoursErrBox = document.getElementById('hoursError');
			var saveHoursBtn = document.getElementById('saveHoursBtn');

			var typeModal = document.getElementById('typeModal');
			var closeTypeBtn = document.getElementById('closeTypeModal');
			var cancelTypeBtn = document.getElementById('cancelTypeEdit');
			var typeForm = document.getElementById('typeForm');
			var typeInput = document.getElementById('type_value');
			var typeEquipmentId = document.getElementById('type_equipment_id');
			var typeErrBox = document.getElementById('typeError');
			var saveTypeBtn = document.getElementById('saveTypeBtn');

			var locationModal = document.getElementById('locationModal');
			var closeLocationBtn = document.getElementById('closeLocationModal');
			var cancelLocationBtn = document.getElementById('cancelLocationEdit');
			var locationForm = document.getElementById('locationForm');
			var locationInput = document.getElementById('location_value');
			var locationEquipmentId = document.getElementById('location_equipment_id');
			var locationErrBox = document.getElementById('locationError');
			var saveLocationBtn = document.getElementById('saveLocationBtn');

			var warrantyModal = document.getElementById('warrantyModal');
			var closeWarrantyBtn = document.getElementById('closeWarrantyModal');
			var cancelWarrantyBtn = document.getElementById('cancelWarranty');
			var warrantyForm = document.getElementById('warrantyForm');
			var warrantyEquipmentId = document.getElementById('warranty_equipment_id');
			var warrantyFilesInput = document.getElementById('warranty_files');
			var warrantyErrBox = document.getElementById('warrantyError');
			var saveWarrantyBtn = document.getElementById('saveWarranty');
			var activeWarrantyDisplay = null;

			function openHoursModal(row){
				if (!hoursModal || !row) return;
				hoursModal.classList.add('is-open');
				hoursModal.setAttribute('aria-hidden','false');
				var eqId = row.getAttribute('data-equipment-id') || '';
				var currentHours = row.getAttribute('data-current-hours') || '0';
				hoursEquipmentId.value = eqId;
				hoursInput.value = currentHours;
				if (hoursErrBox) { hoursErrBox.style.display = 'none'; hoursErrBox.textContent = ''; }
				if (hoursInput) hoursInput.focus();
			}

			function closeHoursModal(){
				if (!hoursModal) return;
				hoursModal.classList.remove('is-open');
				hoursModal.setAttribute('aria-hidden','true');
				if (hoursForm) hoursForm.reset();
				if (hoursErrBox) { hoursErrBox.style.display = 'none'; hoursErrBox.textContent = ''; }
			}

			function openTypeModal(row){
				if (!typeModal || !row) return;
				typeModal.classList.add('is-open');
				typeModal.setAttribute('aria-hidden','false');
				var eqId = row.getAttribute('data-equipment-id') || '';
				var typeVal = row.getAttribute('data-type') || '';
				typeEquipmentId.value = eqId;
				typeInput.value = typeVal;
				if (typeErrBox) { typeErrBox.style.display = 'none'; typeErrBox.textContent = ''; }
				if (typeInput) typeInput.focus();
			}

			function closeTypeModal(){
				if (!typeModal) return;
				typeModal.classList.remove('is-open');
				typeModal.setAttribute('aria-hidden','true');
				if (typeForm) typeForm.reset();
				if (typeErrBox) { typeErrBox.style.display = 'none'; typeErrBox.textContent = ''; }
			}

			function openLocationModal(row){
				if (!locationModal || !row) return;
				locationModal.classList.add('is-open');
				locationModal.setAttribute('aria-hidden','false');
				var eqId = row.getAttribute('data-equipment-id') || '';
				var locVal = row.getAttribute('data-location') || '';
				locationEquipmentId.value = eqId;
				locationInput.value = locVal;
				if (locationErrBox) { locationErrBox.style.display = 'none'; locationErrBox.textContent = ''; }
				if (locationInput) locationInput.focus();
			}

			function openWarrantyModal(row, displayEl){
				if (!warrantyModal || !row) return;
				warrantyModal.classList.add('is-open');
				warrantyModal.setAttribute('aria-hidden','false');
				var eqId = row.getAttribute('data-equipment-id') || '';
				warrantyEquipmentId.value = eqId;
				activeWarrantyDisplay = displayEl || null;
				if (warrantyErrBox) { warrantyErrBox.style.display = 'none'; warrantyErrBox.textContent = ''; }
				if (warrantyFilesInput) warrantyFilesInput.value = '';
			}

			function closeWarrantyModal(){
				if (!warrantyModal) return;
				warrantyModal.classList.remove('is-open');
				warrantyModal.setAttribute('aria-hidden','true');
				if (warrantyForm) warrantyForm.reset();
				if (warrantyErrBox) { warrantyErrBox.style.display = 'none'; warrantyErrBox.textContent = ''; }
				activeWarrantyDisplay = null;
			}

			function closeLocationModal(){
				if (!locationModal) return;
				locationModal.classList.remove('is-open');
				locationModal.setAttribute('aria-hidden','true');
				if (locationForm) locationForm.reset();
				if (locationErrBox) { locationErrBox.style.display = 'none'; locationErrBox.textContent = ''; }
			}

			document.addEventListener('click', function(e){
				var hoursEl = e.target.closest('.equipment-hours');
				if (hoursEl) {
					var row = hoursEl.closest('tr[data-equipment-id]');
					if (row) {
						e.preventDefault();
						e.stopPropagation();
						openHoursModal(row);
					}
				}
				if (e.target.classList.contains('hours-edit-icon')) {
					var hRow = e.target.closest('tr[data-equipment-id]');
					if (hRow) {
						e.preventDefault();
						e.stopPropagation();
						openHoursModal(hRow);
					}
				}
				if (e.target.classList.contains('cell-edit-type')) {
					var tRow = e.target.closest('tr[data-equipment-id]');
					if (tRow) {
						e.preventDefault();
						e.stopPropagation();
						openTypeModal(tRow);
					}
				}
				if (e.target.classList.contains('cell-edit-location')) {
					var lRow = e.target.closest('tr[data-equipment-id]');
					if (lRow) {
						e.preventDefault();
						e.stopPropagation();
						openLocationModal(lRow);
					}
				}
				if (e.target.classList.contains('warranty-add-btn')) {
					var wRow = e.target.closest('tr[data-equipment-id]');
					if (wRow) {
						e.preventDefault();
						e.stopPropagation();
						var displayEl = e.target.closest('.warranty-cell') ? e.target.closest('.warranty-cell').querySelector('.warranty-display') : null;
						openWarrantyModal(wRow, displayEl);
					}
				}
			});

			if (closeHoursBtn) closeHoursBtn.addEventListener('click', function(){ closeHoursModal(); });
			if (cancelHoursBtn) cancelHoursBtn.addEventListener('click', function(){ closeHoursModal(); });
			if (hoursModal) hoursModal.addEventListener('click', function(e){ if (e.target === hoursModal) closeHoursModal(); });
			document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && hoursModal && hoursModal.classList.contains('is-open')) closeHoursModal(); });

			if (closeTypeBtn) closeTypeBtn.addEventListener('click', function(){ closeTypeModal(); });
			if (cancelTypeBtn) cancelTypeBtn.addEventListener('click', function(){ closeTypeModal(); });
			if (typeModal) typeModal.addEventListener('click', function(e){ if (e.target === typeModal) closeTypeModal(); });
			document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && typeModal && typeModal.classList.contains('is-open')) closeTypeModal(); });

			if (closeLocationBtn) closeLocationBtn.addEventListener('click', function(){ closeLocationModal(); });
			if (cancelLocationBtn) cancelLocationBtn.addEventListener('click', function(){ closeLocationModal(); });
			if (locationModal) locationModal.addEventListener('click', function(e){ if (e.target === locationModal) closeLocationModal(); });
			document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && locationModal && locationModal.classList.contains('is-open')) closeLocationModal(); });

			if (closeWarrantyBtn) closeWarrantyBtn.addEventListener('click', function(){ closeWarrantyModal(); });
			if (cancelWarrantyBtn) cancelWarrantyBtn.addEventListener('click', function(){ closeWarrantyModal(); });
			if (warrantyModal) warrantyModal.addEventListener('click', function(e){ if (e.target === warrantyModal) closeWarrantyModal(); });
			document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && warrantyModal && warrantyModal.classList.contains('is-open')) closeWarrantyModal(); });

			if (hoursForm) hoursForm.addEventListener('submit', function(e){
				e.preventDefault();
				if (!hoursEquipmentId || !hoursEquipmentId.value) return;
				if (saveHoursBtn) { saveHoursBtn.disabled = true; saveHoursBtn.textContent = 'Saving...'; }
				if (hoursErrBox) { hoursErrBox.style.display = 'none'; hoursErrBox.textContent = ''; }

				var fd = new FormData();
				fd.append('equipment_id', hoursEquipmentId.value);
				fd.append('current_hours', hoursInput.value);

				fetch('api/update_equipment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
					.then(function(res){
						if (!res.ok || !res.json || !res.json.success) {
							var msg = (res.json && res.json.message) ? res.json.message : 'Failed to update hours';
							if (hoursErrBox) { hoursErrBox.textContent = msg; hoursErrBox.style.display = 'block'; }
							return;
						}
						var row = document.querySelector('tr[data-equipment-id="' + hoursEquipmentId.value + '"]');
						if (row) {
							row.setAttribute('data-current-hours', hoursInput.value);
							row.setAttribute('data-sort-current-hours', hoursInput.value);
							var cell = row.querySelector('.equipment-hours');
							if (cell) cell.textContent = hoursInput.value;
						}
						showSiteNotification('Hours updated successfully!', 'success');
						closeHoursModal();
					})
					.catch(function(){
						if (hoursErrBox) { hoursErrBox.textContent = 'Network error while updating hours'; hoursErrBox.style.display = 'block'; }
					})
					.finally(function(){
						if (saveHoursBtn) { saveHoursBtn.disabled = false; saveHoursBtn.textContent = 'Save'; }
					});
			});

			if (typeForm) typeForm.addEventListener('submit', function(e){
				e.preventDefault();
				if (!typeEquipmentId || !typeEquipmentId.value) return;
				if (saveTypeBtn) { saveTypeBtn.disabled = true; saveTypeBtn.textContent = 'Saving...'; }
				if (typeErrBox) { typeErrBox.style.display = 'none'; typeErrBox.textContent = ''; }

				var fd = new FormData();
				fd.append('equipment_id', typeEquipmentId.value);
				fd.append('type', typeInput.value);

				fetch('api/update_equipment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
					.then(function(res){
						if (!res.ok || !res.json || !res.json.success) {
							var msg = (res.json && res.json.message) ? res.json.message : 'Failed to update type';
							if (typeErrBox) { typeErrBox.textContent = msg; typeErrBox.style.display = 'block'; }
							return;
						}
						var row = document.querySelector('tr[data-equipment-id="' + typeEquipmentId.value + '"]');
						if (row) {
							row.setAttribute('data-type', typeInput.value);
							var cell = row.querySelector('.equipment-inline-cell span');
							if (cell) cell.textContent = typeInput.value;
						}
						showSiteNotification('Type updated successfully!', 'success');
						closeTypeModal();
					})
					.catch(function(){
						if (typeErrBox) { typeErrBox.textContent = 'Network error while updating type'; typeErrBox.style.display = 'block'; }
					})
					.finally(function(){
						if (saveTypeBtn) { saveTypeBtn.disabled = false; saveTypeBtn.textContent = 'Save'; }
					});
			});

			if (locationForm) locationForm.addEventListener('submit', function(e){
				e.preventDefault();
				if (!locationEquipmentId || !locationEquipmentId.value) return;
				if (saveLocationBtn) { saveLocationBtn.disabled = true; saveLocationBtn.textContent = 'Saving...'; }
				if (locationErrBox) { locationErrBox.style.display = 'none'; locationErrBox.textContent = ''; }

				var fd = new FormData();
				fd.append('equipment_id', locationEquipmentId.value);
				fd.append('location', locationInput.value);

				fetch('api/update_equipment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
					.then(function(res){
						if (!res.ok || !res.json || !res.json.success) {
							var msg = (res.json && res.json.message) ? res.json.message : 'Failed to update location';
							if (locationErrBox) { locationErrBox.textContent = msg; locationErrBox.style.display = 'block'; }
							return;
						}
						var row = document.querySelector('tr[data-equipment-id="' + locationEquipmentId.value + '"]');
						if (row) {
							row.setAttribute('data-location', locationInput.value);
							var cell = row.querySelector('td:nth-child(4) .equipment-inline-cell span');
							if (cell) cell.textContent = locationInput.value;
						}
						showSiteNotification('Location updated successfully!', 'success');
						closeLocationModal();
					})
					.catch(function(){
						if (locationErrBox) { locationErrBox.textContent = 'Network error while updating location'; locationErrBox.style.display = 'block'; }
					})
					.finally(function(){
						if (saveLocationBtn) { saveLocationBtn.disabled = false; saveLocationBtn.textContent = 'Save'; }
					});
			});

			if (warrantyForm) warrantyForm.addEventListener('submit', function(e){
				e.preventDefault();
				if (!warrantyEquipmentId || !warrantyEquipmentId.value) return;
				if (!warrantyFilesInput || warrantyFilesInput.files.length === 0) {
					if (warrantyErrBox) { warrantyErrBox.textContent = 'Please select at least one file.'; warrantyErrBox.style.display = 'block'; }
					return;
				}
				if (saveWarrantyBtn) { saveWarrantyBtn.disabled = true; saveWarrantyBtn.textContent = 'Uploading...'; }
				if (warrantyErrBox) { warrantyErrBox.style.display = 'none'; warrantyErrBox.textContent = ''; }

				var fd = new FormData();
				fd.append('equipment_id', warrantyEquipmentId.value);
				fd.append('field', 'warranty');
				Array.prototype.forEach.call(warrantyFilesInput.files, function(file){ fd.append('files[]', file); });

				fetch('api/add_equipment_upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
					.then(function(res){
						if (!res.ok || !res.json || !res.json.success) {
							var msg = (res.json && (res.json.error || res.json.errors && res.json.errors.join('; '))) ? (res.json.error || res.json.errors.join('; ')) : 'Failed to upload warranty';
							if (warrantyErrBox) { warrantyErrBox.textContent = msg; warrantyErrBox.style.display = 'block'; }
							return;
						}
						if (activeWarrantyDisplay) {
							var row = activeWarrantyDisplay.closest('tr[data-equipment-id]');
							var href = row ? (row.getAttribute('data-warranty-href') || '#') : '#';
								activeWarrantyDisplay.innerHTML = '<a href="' + href + '" title="View warranty" style="display:inline-block;"><img src="assets/images/warranty.svg" alt="Warranty" style="height:28px;vertical-align:middle;" /></a>';
						}
						showSiteNotification('Warranty uploaded successfully!', 'success');
						closeWarrantyModal();
					})
					.catch(function(){
						if (warrantyErrBox) { warrantyErrBox.textContent = 'Network error while uploading warranty'; warrantyErrBox.style.display = 'block'; }
					})
					.finally(function(){
						if (saveWarrantyBtn) { saveWarrantyBtn.disabled = false; saveWarrantyBtn.textContent = 'Upload'; }
					});
			});

			if (closeEditBtn) closeEditBtn.addEventListener('click', function(){ closeEditModal(); });
			if (cancelEditBtn) cancelEditBtn.addEventListener('click', function(){ closeEditModal(); });
			if (editModal) editModal.addEventListener('click', function(e){ if (e.target === editModal) closeEditModal(); });
			document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && editModal && editModal.classList.contains('is-open')) closeEditModal(); });

			if (editForm) editForm.addEventListener('submit', function(e){
				e.preventDefault();
				if (saveEditBtn) { saveEditBtn.disabled = true; saveEditBtn.textContent = 'Updating...'; }
				if (editErrBox) { editErrBox.style.display = 'none'; editErrBox.textContent = ''; }

				var fd = new FormData(editForm);
				fetch('api/update_equipment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
					.then(function(res){
						if (!res.ok || !res.json || !res.json.success) {
							var msg = (res.json && res.json.message) ? res.json.message : 'Failed to update equipment';
							if (editErrBox) { editErrBox.textContent = msg; editErrBox.style.display = 'block'; }
							return;
						}
						showSiteNotification('Equipment updated successfully!', 'success');
						setTimeout(function(){ window.location.reload(); }, 1200);
					})
					.catch(function(){
						if (editErrBox) { editErrBox.textContent = 'Network error while updating'; editErrBox.style.display = 'block'; }
					})
					.finally(function(){
						if (saveEditBtn) { saveEditBtn.disabled = false; saveEditBtn.textContent = 'Update Equipment'; }
					});
			});

			// Site-level notification bar
			function showSiteNotification(message, type) {
				var existing = document.getElementById('siteNotificationBar');
				if (existing) existing.remove();
				var bar = document.createElement('div');
				bar.id = 'siteNotificationBar';
				bar.textContent = message;
				bar.style.position = 'fixed';
				bar.style.top = '0';
				bar.style.left = '0';
				bar.style.width = '100%';
				bar.style.zIndex = '10001';
				bar.style.padding = '18px 0';
				bar.style.textAlign = 'center';
				bar.style.fontSize = '18px';
				bar.style.fontWeight = 'bold';
				bar.style.background = (type === 'success') ? '#22c55e' : '#dc2626';
				bar.style.color = '#fff';
				bar.style.boxShadow = '0 2px 8px #0002';
				document.body.appendChild(bar);
				setTimeout(function(){
					if (bar.parentNode) bar.parentNode.removeChild(bar);
				}, 2000);
			}

			// Delete Equipment logic for Edit Modal
			var deleteBtn = document.getElementById('deleteEditEquipment');
			if (deleteBtn) {
				deleteBtn.addEventListener('click', function() {
					var eqid = document.getElementById('edit_equipment_id').value;
					if (!eqid || !confirm('Are you sure you want to delete this equipment? This cannot be undone.')) return;
					deleteBtn.disabled = true;
					fetch('api/delete_equipment.php', {
						method: 'POST',
						body: new URLSearchParams({ equipment_id: eqid }),
						credentials: 'same-origin'
					})
					.then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
					.then(function(res){
						if (!res.ok || !res.json || !res.json.success) {
							var msg = (res.json && res.json.message) ? res.json.message : 'Failed to delete equipment';
							if (editErrBox) { editErrBox.textContent = msg; editErrBox.style.display = 'block'; }
							deleteBtn.disabled = false;
							return;
						}
						window.location.reload();
					})
					.catch(function(){
						if (editErrBox) { editErrBox.textContent = 'Network error while deleting'; editErrBox.style.display = 'block'; }
						deleteBtn.disabled = false;
					});
				});
			}

			// Users toggle
			var usersToggle = document.getElementById('usersToggle');
			var usersGroup = document.getElementById('usersGroup');
			if (usersToggle && usersGroup) {
				usersToggle.addEventListener('click', function(){
					usersGroup.classList.toggle('open');
				});
			}
		// Equipment Uploads: Warranty (Edit Modal)
		['warranty'].forEach(function(field){
			var input = document.getElementById('edit_' + field);
			var label = document.getElementById(field + '_file_label');
			var preview = document.querySelector('.equipment-upload-preview[data-field="'+field+'"]');
			if (!input || !label || !preview) return;

			input.addEventListener('change', function(e){
				var files = Array.from(input.files);
				var equipmentId = document.getElementById('edit_equipment_id').value;
				if (!equipmentId || files.length === 0) return;
				label.childNodes[0].nodeValue = 'Uploading...';
				var fd = new FormData();
				fd.append('equipment_id', equipmentId);
				fd.append('field', field);
				files.forEach(function(file){
					fd.append('files[]', file);
				});
				fetch('api/add_equipment_upload.php', {
					method: 'POST',
					body: fd,
					credentials: 'same-origin'
				})
				.then(function(r){ return r.json(); })
				.then(function(data){
					label.childNodes[0].nodeValue = 'Add More';
					if (!data.success) {
						showSiteNotification('Upload failed: ' + (data.message || 'Unknown error'), 'error');
						return;
					}
					// Refresh preview for this field
					fetch('api/get_equipment_uploads.php?equipment_id=' + encodeURIComponent(equipmentId))
						.then(function(r){ return r.json(); })
						.then(function(data){
							if (!data.success) return;
							if (preview) {
								preview.innerHTML = '';
								var hasFiles = (data.uploads && data.uploads[field] && data.uploads[field].length > 0);
								if (label) {
									label.childNodes[0].nodeValue = hasFiles ? 'Add More' : 'Browse...';
								}
								if (hasFiles) {
									data.uploads[field].forEach(function(file){
										var a = document.createElement('a');
										a.href = file.file_url;
										a.target = '_blank';
										a.textContent = file.file_url.split('/').pop();
										a.style.display = 'block';
										a.style.marginTop = '4px';
										preview.appendChild(a);
									});
								} else {
									preview.innerHTML = '<span style="color:#888;">No file uploaded for this equipment.</span>';
								}
							}
						});
				})
				.catch(function(){
					label.childNodes[0].nodeValue = 'Add More';
					showSiteNotification('Network error while uploading', 'error');
				});
			});
		});
		// End Equipment Uploads logic
	})();
document.addEventListener('DOMContentLoaded', function() {
	// Add Equipment Modal Additional Details toggle
	var showAdditionalDetailsBtn = document.getElementById('showAdditionalDetailsBtn');
	var additionalDetailsFields = document.getElementById('additionalDetailsFields');
	var additionalDetailsIcon = document.getElementById('additionalDetailsIcon');
	if (showAdditionalDetailsBtn && additionalDetailsFields && additionalDetailsIcon) {
		showAdditionalDetailsBtn.addEventListener('click', function() {
			var isOpen = additionalDetailsFields.style.display === 'grid';
			if (isOpen) {
				additionalDetailsFields.style.display = 'none';
				additionalDetailsIcon.style.transform = '';
			} else {
				additionalDetailsFields.style.display = 'grid';
				additionalDetailsIcon.style.transform = 'rotate(180deg)';
			}
		});
	}

	// Edit Equipment Modal Additional Details toggle
	var showEditAdditionalDetailsBtn = document.getElementById('showEditAdditionalDetailsBtn');
	var editAdditionalDetailsFields = document.getElementById('editAdditionalDetailsFields');
	var editAdditionalDetailsIcon = document.getElementById('editAdditionalDetailsIcon');
	if (showEditAdditionalDetailsBtn && editAdditionalDetailsFields && editAdditionalDetailsIcon) {
		showEditAdditionalDetailsBtn.addEventListener('click', function() {
			var isOpen = editAdditionalDetailsFields.style.display === 'grid';
			if (isOpen) {
				editAdditionalDetailsFields.style.display = 'none';
				editAdditionalDetailsIcon.style.transform = '';
			} else {
				editAdditionalDetailsFields.style.display = 'grid';
				editAdditionalDetailsIcon.style.transform = 'rotate(180deg)';
			}
		});
	}
});
