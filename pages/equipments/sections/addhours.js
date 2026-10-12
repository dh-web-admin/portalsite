/**
 * Adjust Hours — equipment ribbon, inline cell editing for filter/fluid
 * dates and hours, and bulk save.
 *
 * Reads { equipments, filtersByEquip, fluidsByEquip } from the page-data
 * JSON island (set by portal_start()'s page_data option) in place of
 * PHP-interpolated <script> variables.
 */
(function(){
	var pageDataEl = document.getElementById('page-data');
	var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
	var INITIAL_EQUIPMENTS = pageData.equipments || [];
	var INITIAL_FILTERS = pageData.filtersByEquip || {};
	var INITIAL_FLUIDS = pageData.fluidsByEquip || {};

	var CURRENT_EQUIPMENT_ID = null;
	var pendingFilterEdits = {};
	var pendingFluidEdits = {};

	function formatCell(v) {
		return v === null || v === undefined || v === '' ? '—' : String(v);
	}

	var API_BASE = (function(){
		try {
			var p = location.pathname || '/';
			var idx = p.indexOf('/pages/');
			if (idx !== -1) return location.origin + p.slice(0, idx) + '/';
			return location.origin + '/';
		} catch (e) { return location.origin + '/'; }
	})();

	function getEquipmentById(id) {
		return INITIAL_EQUIPMENTS.find(function(eq){ return Number(eq.equipment_id) === Number(id); }) || null;
	}

	function updateSelectedMeta() {
		var meta = document.getElementById('selectedEquipmentMeta');
		if (!meta) return;
		if (!CURRENT_EQUIPMENT_ID) {
			meta.textContent = 'Select an equipment below to begin.';
			return;
		}
		var eq = getEquipmentById(CURRENT_EQUIPMENT_ID);
		if (!eq) {
			meta.textContent = 'Equipment #' + CURRENT_EQUIPMENT_ID;
			return;
		}
		var label = (eq.number && eq.number !== '') ? eq.number : ('#' + eq.equipment_id);
		if (eq.type) label += ' | ' + eq.type;
		meta.textContent = label + ' — Current hours: ' + formatCell(eq.current_hours);
	}

	function renderFiltersFor(equipmentId) {
		var tbody = document.getElementById('filtersTbody');
		if (!tbody) return;
		tbody.innerHTML = '';
		var list = INITIAL_FILTERS && INITIAL_FILTERS[equipmentId] ? INITIAL_FILTERS[equipmentId] : [];
		if (!list.length) {
			tbody.innerHTML = '<tr><td colspan="3" style="color:#64748b;">No filters found for this equipment.</td></tr>';
			return;
		}
		list.forEach(function(item){
			var tr = document.createElement('tr');
			tr.innerHTML =
				'<td>' + formatCell(item.filter_name) + '</td>' +
				'<td class="editable-cell" data-kind="filter" data-field="filter_date" data-type="date" data-id="' + (item.filter_id || '') + '" data-equip="' + equipmentId + '">' + formatCell(item.filter_date) + '</td>' +
				'<td class="editable-cell" data-kind="filter" data-field="hours" data-type="number" data-id="' + (item.filter_id || '') + '" data-equip="' + equipmentId + '">' + formatCell(item.hours) + '</td>';
			tbody.appendChild(tr);
		});
	}

	function renderFluidsFor(equipmentId) {
		var tbody = document.getElementById('fluidsTbody');
		if (!tbody) return;
		tbody.innerHTML = '';
		var list = INITIAL_FLUIDS && INITIAL_FLUIDS[equipmentId] ? INITIAL_FLUIDS[equipmentId] : [];
		if (!list.length) {
			tbody.innerHTML = '<tr><td colspan="4" style="color:#64748b;">No fluids found for this equipment.</td></tr>';
			return;
		}
		list.forEach(function(item){
			var tr = document.createElement('tr');
			var resetDate = item.reset_at ? String(item.reset_at).split(' ')[0] : '';
			tr.innerHTML =
				'<td>' + formatCell(item.part) + '</td>' +
				'<td>' + formatCell(item.fluid_type) + '</td>' +
				'<td class="editable-cell" data-kind="fluid" data-field="reset_at" data-type="date" data-id="' + (item.id || '') + '" data-equip="' + equipmentId + '">' + formatCell(resetDate) + '</td>' +
				'<td class="editable-cell" data-kind="fluid" data-field="current_hours" data-type="number" data-id="' + (item.id || '') + '" data-equip="' + equipmentId + '">' + formatCell(item.current_hours) + '</td>';
			tbody.appendChild(tr);
		});
	}

	function renderForEquipment(equipmentId) {
		CURRENT_EQUIPMENT_ID = equipmentId;
		updateSelectedMeta();
		renderFiltersFor(equipmentId);
		renderFluidsFor(equipmentId);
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
			chip.type = 'button';
			chip.className = 'equipment-chip';
			chip.dataset.eid = eq.equipment_id;
			chip.textContent = eq.number && eq.number !== '' ? eq.number : ('#' + eq.equipment_id);
			chip.addEventListener('click', function(){
				var prev = document.querySelector('.equipment-chip.is-selected');
				if (prev) prev.classList.remove('is-selected');
				chip.classList.add('is-selected');
				renderForEquipment(eq.equipment_id);
			});
			ribbon.appendChild(chip);
		});
		// Pre-select the first equipment on initial load
		var first = ribbon.querySelector('.equipment-chip');
		if (first) {
			first.click();
		}
	}

	function beginEditCell(td) {
		if (!td || td.classList.contains('editing')) return;
		var type = td.getAttribute('data-type') || 'text';
		var current = td.textContent.trim();
		if (current === '—') current = '';
		td.classList.add('editing');
		var input = document.createElement('input');
		input.className = 'editable-input';
		if (type === 'date') {
			input.type = 'date';
		} else if (type === 'number') {
			input.type = 'number';
			input.step = '0.1';
		} else {
			input.type = 'text';
		}
		input.value = current;
		td.innerHTML = '';
		td.appendChild(input);
		input.focus();
		input.addEventListener('blur', function(){
			finishEditCell(td, input, false);
		});
		input.addEventListener('keydown', function(evt){
			if (evt.key === 'Enter') {
				evt.preventDefault();
				finishEditCell(td, input, false);
			} else if (evt.key === 'Escape') {
				evt.preventDefault();
				finishEditCell(td, input, true);
			}
		});
	}

	function finishEditCell(td, input, cancel) {
		var original = input.defaultValue || '';
		var newVal = input.value.trim();
		var type = td.getAttribute('data-type') || 'text';
		if (cancel) {
			td.classList.remove('editing');
			td.innerHTML = formatCell(original);
			return;
		}
		if (type === 'number') {
			if (newVal === '') {
				alert('Hours value is required.');
				input.focus();
				return;
			}
			var num = parseFloat(newVal);
			if (isNaN(num)) {
				alert('Enter a valid number for hours.');
				input.focus();
				return;
			}
			newVal = String(num);
		}
		if (type === 'date' && newVal === '') {
			alert('Date is required.');
			input.focus();
			return;
		}

		td.classList.remove('editing');
		td.innerHTML = formatCell(newVal);

		var kind = td.getAttribute('data-kind');
		var field = td.getAttribute('data-field');
		var id = td.getAttribute('data-id');
		var equipId = td.getAttribute('data-equip');
		if (!id || !field || !kind || !equipId) return;

		if (kind === 'filter') {
			var list = INITIAL_FILTERS[equipId] || [];
			var found = null;
			list.forEach(function(item){ if (!found && Number(item.filter_id) === Number(id)) found = item; });
			if (found) {
				if (field === 'filter_date') found.filter_date = newVal;
				if (field === 'hours') found.hours = newVal;
			}
			if (!pendingFilterEdits[id]) {
				pendingFilterEdits[id] = {
					filter_id: Number(id),
					filter_date: found ? (found.filter_date || '') : '',
					hours: found ? String(found.hours) : ''
				};
			}
			if (field === 'filter_date') pendingFilterEdits[id].filter_date = newVal;
			if (field === 'hours') pendingFilterEdits[id].hours = newVal;
		} else if (kind === 'fluid') {
			var listF = INITIAL_FLUIDS[equipId] || [];
			var foundF = null;
			listF.forEach(function(item){ if (!foundF && Number(item.id) === Number(id)) foundF = item; });
			if (foundF) {
				if (field === 'reset_at') foundF.reset_at = newVal;
				if (field === 'current_hours') foundF.current_hours = newVal;
			}
			if (!pendingFluidEdits[id]) {
				pendingFluidEdits[id] = {
					id: Number(id),
					reset_at: foundF && foundF.reset_at ? String(foundF.reset_at).split(' ')[0] : '',
					current_hours: foundF ? String(foundF.current_hours) : ''
				};
			}
			if (field === 'reset_at') pendingFluidEdits[id].reset_at = newVal;
			if (field === 'current_hours') pendingFluidEdits[id].current_hours = newVal;
		}
	}

	function attachEditableHandlers() {
		document.addEventListener('click', function(evt){
			var td = evt.target.closest('td.editable-cell');
			if (!td) return;
			beginEditCell(td);
		});
	}

	function saveChanges() {
		var btn = document.getElementById('saveChangesBtn');
		if (!btn) return;
		var filters = Object.keys(pendingFilterEdits).map(function(k){ return pendingFilterEdits[k]; });
		var fluids = Object.keys(pendingFluidEdits).map(function(k){ return pendingFluidEdits[k]; });
		if (!filters.length && !fluids.length) {
			alert('No changes to save.');
			return;
		}
		btn.disabled = true;
		btn.textContent = 'Saving...';
		var payload = { filters: filters, fluids: fluids };
		var fd = new FormData();
		fd.append('payload', JSON.stringify(payload));
		fetch(API_BASE + 'pages/equipments/api/save_addhours_changes.php', { method:'POST', body:fd, credentials:'same-origin' })
			.then(function(resp){ return resp.text().then(function(text){ try { return JSON.parse(text); } catch (e){ throw { type:'parse', text:text }; } }); })
			.then(function(json){
				if (!json || !json.success) throw new Error((json && json.error) ? json.error : 'Save failed');
				pendingFilterEdits = {};
				pendingFluidEdits = {};
				alert('Changes saved.');
			})
			.catch(function(err){
				console.error('Save changes error', err);
				if (err && err.type === 'parse') {
					alert('Error saving changes: invalid server response.');
					console.error('Raw response:', err.text);
				} else {
					alert('Error saving changes: ' + (err && err.message ? err.message : 'Unknown error'));
				}
			})
			.finally(function(){
				btn.disabled = false;
				btn.textContent = 'Save Changes';
			});
	}

	document.addEventListener('DOMContentLoaded', function(){
		buildRibbon();
		updateSelectedMeta();
		attachEditableHandlers();
		var saveBtn = document.getElementById('saveChangesBtn');
		if (saveBtn) saveBtn.addEventListener('click', saveChanges);
	});
})();
