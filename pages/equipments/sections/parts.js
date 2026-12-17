/**
 * Parts — the ribbon/selector built from the page-data island, and the
 * add/edit-part modal with supplier autocomplete against the client
 * directory.
 *
 * Reads { equipments, equipmentId, partItems } from the page-data JSON
 * island (set by portal_start()'s page_data option) in place of
 * PHP-interpolated <script> variables.
 *
 * Parts are kept in the shared catalog (../catalog-field.js): the form is a
 * catalog group, so typing a name, make or part number suggests parts other
 * trucks already have. Make #1 is this truck's part; the other makes are its
 * alternatives, the same on every truck with this part.
 */
var PAGE_DATA = (function(){
	var el = document.getElementById('page-data');
	return el ? JSON.parse(el.textContent || '{}') : {};
})();

(function(){
	var EQUIPMENTS = PAGE_DATA.equipments || [];
	var SELECTED_ID = PAGE_DATA.equipmentId;
	function buildRibbon(targetPage){
		var ribbon = document.getElementById('equipmentRibbon'); if(!ribbon) return; ribbon.innerHTML='';
		if(!EQUIPMENTS || !EQUIPMENTS.length){ var note=document.createElement('div'); note.style.color='#64748b'; note.textContent='No equipments found'; ribbon.appendChild(note); return; }
		EQUIPMENTS.forEach(function(eq){
			var chip=document.createElement('button'); chip.type='button'; chip.className='equipment-chip'; chip.dataset.eid=eq.equipment_id;
			chip.textContent = (eq.number && eq.number !== '') ? eq.number : ('#'+eq.equipment_id);
			chip.addEventListener('click', function(){ window.location.href = targetPage + '?id=' + eq.equipment_id; });
			if (Number(eq.equipment_id) === Number(SELECTED_ID)) chip.classList.add('is-selected');
			ribbon.appendChild(chip);
		});
	}
	function initSelector(){
		var sel=document.getElementById('equipmentSelect'); if(!sel) return; sel.innerHTML='';
		var opt=document.createElement('option'); opt.value=''; opt.textContent='Select equipment…'; sel.appendChild(opt);
		(EQUIPMENTS||[]).forEach(function(eq){ var o=document.createElement('option'); o.value=eq.equipment_id; o.textContent=(eq.number && eq.number!=='')? eq.number : ('#'+eq.equipment_id); if(Number(eq.equipment_id)===Number(SELECTED_ID)) o.selected=true; sel.appendChild(o); });
		sel.addEventListener('change', function(){ if(this.value){ window.location.href = 'parts.php?id=' + encodeURIComponent(this.value); } });
	}
	document.addEventListener('DOMContentLoaded', function(){ buildRibbon('parts.php'); initSelector(); });
})();

// Add Part Modal Logic
document.addEventListener('DOMContentLoaded', function(){
	var modal = document.getElementById('addPartModal');
	var openBtn = document.getElementById('addPartBtn');
	var closeBtn = document.getElementById('closeModalBtn');
	var cancelBtn = document.getElementById('cancelModalBtn');
	var form = document.getElementById('addPartForm');
	var makesList = document.getElementById('makesList');
	var addMakeBtn = document.getElementById('addAnotherMakeBtn');
	var makeCounter = 1;
	var partCards = document.querySelectorAll('.part-card');
	var deleteBtn = document.getElementById('deletePartBtn');
	var editModeInput = document.getElementById('partEditMode');
	var originalPartNameInput = document.getElementById('originalPartName');
	var isEditMode = false;
	var originalPartName = '';
	var supplierDirectoryCache = null;
	var supplierDirectoryPromise = null;
	var PART_ITEMS = PAGE_DATA.partItems || {};
	var currentPartId = 0;
	var reviewNote = document.getElementById('partReviewNote');

	// Which catalog item a make block shows, and whether its details came from that item.
	function setMakeMeta(makeItem, itemId, loaded) {
		if (!makeItem) return;
		makeItem.setAttribute('data-item-id', itemId ? String(itemId) : '');
		makeItem.setAttribute('data-loaded', loaded ? '1' : '0');
	}
	function showReview(item) {
		if (reviewNote) reviewNote.hidden = !(item && Number(item.needs_review));
	}
	
	if (openBtn && modal) {
		openBtn.addEventListener('click', function(){
			// Open in ADD mode
			isEditMode = false;
			originalPartName = '';
			if (editModeInput) editModeInput.value = '0';
			if (originalPartNameInput) originalPartNameInput.value = '';
			var titleEl = modal.querySelector('h3');
			if (titleEl) titleEl.textContent = 'Add Part';
			if (deleteBtn) deleteBtn.style.display = 'none';
			if (form) form.reset();
			currentPartId = 0;
			setMakeMeta(makesList.querySelector('.make-item'), null, false);
			if (window.EqCatalog) EqCatalog.load(form, null);
			showReview(null);
			modal.style.display = 'flex';
		});
	}
	
	function closeModal(){
		if (modal) modal.style.display = 'none';
		if (form) form.reset();
		// Reset to single make item
		var items = makesList.querySelectorAll('.make-item');
		for (var i = 1; i < items.length; i++) {
			items[i].remove();
		}
		makeCounter = 1;
		isEditMode = false;
		originalPartName = '';
		if (editModeInput) editModeInput.value = '0';
		if (originalPartNameInput) originalPartNameInput.value = '';
		if (deleteBtn) deleteBtn.style.display = 'none';
	}
	
	if (closeBtn) closeBtn.addEventListener('click', closeModal);
	if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

	function savePartsSuppliers(suppliers, partName, nsnNumber) {
		if (!suppliers || !suppliers.length) return;
		var payload = suppliers.map(function(s){
			return {
				supplier: s.supplier || '',
				supplier_name: s.supplierName || '',
				supplier_number: s.supplierNumber || '',
				supplier_email: s.supplierEmail || '',
				supplier_address: s.supplierAddress || '',
				part_name: partName || '',
				nsn_number: nsnNumber || ''
			};
		}).filter(function(s){
			return (s.supplier_name || s.supplier || s.supplier_email);
		});
		if (!payload.length) return;
		var fd = new FormData();
		fd.append('suppliers', JSON.stringify(payload));
		fetch('../api/save_parts_suppliers.php', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.catch(function(err){ console.warn('save_parts_suppliers failed', err); });
	}

	function normText(v) {
		return (v || '').toString().trim().toLowerCase();
	}

	function getBasePath() {
		try {
			var path = window.location.pathname || '';
			var idx = path.indexOf('/pages/');
			return (idx >= 0) ? path.slice(0, idx) : '';
		} catch (e) {
			return '';
		}
	}

	function fetchSupplierDirectory() {
		if (supplierDirectoryCache) return Promise.resolve(supplierDirectoryCache);
		if (supplierDirectoryPromise) return supplierDirectoryPromise;
		supplierDirectoryPromise = fetch('../api/get_parts_suppliers.php', { credentials: 'same-origin' })
			.then(function(r){
				return r.text().then(function(t){
					try { return JSON.parse(t); } catch (e) { return { success: false, message: t }; }
				});
			})
			.then(function(json){
				var list = (json && json.clients) ? json.clients : [];
				supplierDirectoryCache = list;
				return list;
			})
			.catch(function(){ return []; })
			.finally(function(){ supplierDirectoryPromise = null; });
		return supplierDirectoryPromise;
	}

	function findClientByNameOrCompany(clients, name, company) {
		var n = normText(name);
		var comp = normText(company);
		if (n) {
			for (var i = 0; i < (clients || []).length; i++) {
				var c = clients[i];
				if (normText(c.client_name) === n) return c;
			}
		}
		if (comp) {
			for (var j = 0; j < (clients || []).length; j++) {
				var c2 = clients[j];
				if (normText(c2.current_employer) === comp) return c2;
			}
		}
		return null;
	}

	function removeSuggest(input) {
		try {
			if (input && input._supplierSuggestEl) {
				input._supplierSuggestEl.remove();
				input._supplierSuggestEl = null;
			}
		} catch (e) {}
	}

	function showSuggest(input, items, renderLabel, onPick) {
		if (!input) return;
		removeSuggest(input);
		if (!items || !items.length) return;
		var box = document.createElement('div');
		box.className = 'supplier-suggest';
		items.slice(0, 8).forEach(function(item){
			var row = document.createElement('div');
			row.className = 'row';
			row.textContent = renderLabel(item);
			row.addEventListener('mousedown', function(e){
				e.preventDefault();
				onPick(item);
				removeSuggest(input);
			});
			box.appendChild(row);
		});
		var rect = input.getBoundingClientRect();
		box.style.left = (rect.left + window.scrollX) + 'px';
		box.style.top = (rect.bottom + window.scrollY + 4) + 'px';
		box.style.width = rect.width + 'px';
		document.body.appendChild(box);
		input._supplierSuggestEl = box;
	}

	function ensureSupplierLink(container) {
		if (!container) return null;
		var existing = container.querySelector('.supplier-profile-link');
		if (existing) return existing;
		var link = document.createElement('a');
		link.className = 'supplier-profile-link';
		link.href = '#';
		link.target = '_blank';
		link.rel = 'noopener';
		link.textContent = 'Open client profile';
		link.style.display = 'none';
		container.appendChild(link);
		return link;
	}

	function setSupplierProfileLink(container, client) {
		var link = ensureSupplierLink(container);
		if (!link) return;
		if (client && client.client_id) {
			link.href = getBasePath() + '/pages/client_profile/view.php?client_id=' + encodeURIComponent(client.client_id);
			link.style.display = 'inline-block';
		} else {
			link.href = '#';
			link.style.display = 'none';
		}
	}

	function applySupplierClient(makeItem, client) {
		if (!makeItem || !client) return;
		var companyInput = makeItem.querySelector('.make-supplier');
		var nameInput = makeItem.querySelector('.make-supplier-name');
		var numberInput = makeItem.querySelector('.make-supplier-number');
		var emailInput = makeItem.querySelector('.make-supplier-email');
		var addressInput = makeItem.querySelector('.make-supplier-address');
		if (companyInput) companyInput.value = client.current_employer || '';
		if (nameInput) nameInput.value = client.client_name || '';
		if (numberInput) numberInput.value = client.contact_phone || '';
		if (emailInput) emailInput.value = client.client_email || '';
		if (addressInput) addressInput.value = client.client_address || '';
		var supplierContainer = companyInput ? companyInput.parentElement : null;
		if (supplierContainer) setSupplierProfileLink(supplierContainer, client);
		if (companyInput) companyInput.dataset.clientId = client.client_id || '';
		if (nameInput) nameInput.dataset.clientId = client.client_id || '';
	}

	function applySupplierCompany(makeItem, companyName) {
		if (!makeItem) return;
		var companyInput = makeItem.querySelector('.make-supplier');
		var nameInput = makeItem.querySelector('.make-supplier-name');
		var numberInput = makeItem.querySelector('.make-supplier-number');
		var emailInput = makeItem.querySelector('.make-supplier-email');
		var addressInput = makeItem.querySelector('.make-supplier-address');
		if (companyInput) companyInput.value = companyName || '';
		if (nameInput) nameInput.value = '';
		if (numberInput) numberInput.value = '';
		if (emailInput) emailInput.value = '';
		if (addressInput) addressInput.value = '';
		var supplierContainer = companyInput ? companyInput.parentElement : null;
		if (supplierContainer) setSupplierProfileLink(supplierContainer, null);
		if (companyInput) companyInput.dataset.clientId = '';
		if (nameInput) nameInput.dataset.clientId = '';
	}

	function wireSupplierAutocomplete(makeItem) {
		if (!makeItem) return;
		var companyInput = makeItem.querySelector('.make-supplier');
		var nameInput = makeItem.querySelector('.make-supplier-name');
		var supplierContainer = companyInput ? companyInput.parentElement : null;
		if (supplierContainer) ensureSupplierLink(supplierContainer);

		function bindSuggest(input, mode) {
			if (!input || input.dataset.supplierSuggestWired === '1') return;
			input.dataset.supplierSuggestWired = '1';
			input.addEventListener('input', function(){
				var q = input.value || '';
				fetchSupplierDirectory().then(function(clients){
					if (mode === 'company') {
						var seen = {};
						var companies = [];
						(clients || []).forEach(function(c){
							var comp = (c.current_employer || '').toString().trim();
							if (!comp) return;
							var key = comp.toLowerCase();
							if (seen[key]) return;
							seen[key] = true;
							if (normText(comp).indexOf(normText(q)) === -1) return;
							companies.push({ company: comp });
						});
						showSuggest(input, companies, function(c){
							return c.company || '';
						}, function(c){
							applySupplierCompany(makeItem, c.company || '');
						});
						return;
					}

					var companySelected = companyInput ? companyInput.value : '';
					var list = (clients || []).filter(function(c){
						if (companySelected) {
							return normText(c.current_employer) === normText(companySelected);
						}
						return true;
					}).filter(function(c){
						var v = c.client_name;
						return normText(v).indexOf(normText(q)) !== -1;
					});
					if (!list.length && !companySelected) {
						list = (clients || []).filter(function(c){
							var v2 = c.client_name;
							return normText(v2).indexOf(normText(q)) !== -1;
						});
					}
					showSuggest(input, list, function(c){
						var comp2 = c.current_employer || '';
						var nm2 = c.client_name || '';
						return nm2 + (comp2 ? ' — ' + comp2 : '');
					}, function(c){
						applySupplierClient(makeItem, c);
					});
				});
			});
			input.addEventListener('blur', function(){ setTimeout(function(){ removeSuggest(input); }, 120); });
		}

		bindSuggest(companyInput, 'company');
		bindSuggest(nameInput, 'name');

		if (companyInput && !companyInput.dataset.supplierLinkWired) {
			companyInput.dataset.supplierLinkWired = '1';
			companyInput.addEventListener('dblclick', function(){
				fetchSupplierDirectory().then(function(clients){
					var c = findClientByNameOrCompany(clients, nameInput ? nameInput.value : '', companyInput.value);
					applySupplierClient(makeItem, c);
				});
			});
		}

		if (nameInput && !nameInput.dataset.supplierLinkWired) {
			nameInput.dataset.supplierLinkWired = '1';
			nameInput.addEventListener('dblclick', function(){
				fetchSupplierDirectory().then(function(clients){
					var c = findClientByNameOrCompany(clients, nameInput.value, companyInput ? companyInput.value : '');
					applySupplierClient(makeItem, c);
				});
			});
		}
	}
	
	// Removing a make block only changes the form; saving takes the
	// alternative off this part's list.
	if (makesList) {
		makesList.addEventListener('click', function(e){
			var btn = e.target.closest('.remove-make-btn');
			if (!btn) return;
			var makeItem = btn.closest('.make-item');
			if (makeItem) makeItem.remove();
		});
	}

	// Add collapse/expand functionality to supplier details
	function initSupplierDetailsToggle() {
		var toggles = document.querySelectorAll('.supplier-details-toggle');
		toggles.forEach(function(toggle) {
			if (toggle.getAttribute('data-bound') === '1') return;
			toggle.setAttribute('data-bound', '1');
			toggle.addEventListener('click', function() {
				var content = this.nextElementSibling;
				var icon = this.querySelector('.toggle-icon');
				if (content) {
					var isVisible = content.style.display !== 'none';
					content.style.display = isVisible ? 'none' : 'block';
					if (icon) {
						icon.style.transform = isVisible ? 'rotate(-90deg)' : 'rotate(0deg)';
					}
				}
			});
		});
	}
	
	// Initialize toggles on modal open
	var origOpenBtn = openBtn;
	if (openBtn) {
		openBtn.addEventListener('click', function() {
			setTimeout(function() { initSupplierDetailsToggle(); }, 100);
			try {
				var items = makesList ? makesList.querySelectorAll('.make-item') : [];
				items.forEach(function(it){ wireSupplierAutocomplete(it); });
			} catch (e) {}
		});
	}
	
	if (modal) {
		modal.addEventListener('click', function(e){
			if (e.target === modal) closeModal();
		});
	}
	
	if (addMakeBtn) {
		addMakeBtn.addEventListener('click', function(){
			makeCounter++;
			var makeItem = document.createElement('div');
			makeItem.className = 'make-item';
			makeItem.style.cssText = 'padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;position:relative;';
			makeItem.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">' +
				'<span style="font-size:13px;font-weight:700;color:#0f172a;">Make #' + makeCounter + ' <span style="font-weight:600;color:#64748b;">(alternative)</span></span>' +
				'<button type="button" class="remove-make-btn" aria-label="Remove make" style="background:transparent;color:#ef4444;border:none;padding:0;font-size:16px;cursor:pointer;line-height:1;">&times;</button>' +
			'</div>' +
			'<div style="display:flex;gap:10px;">' +
				'<div style="flex:1;"><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Make *</label>' +
				'<input type="text" class="make-input" required style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
				'<div style="flex:1;"><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Part Number for this Make *</label>' +
				'<input type="text" class="make-part-number" required style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
			'</div>' +
			'<div style="margin-top:10px;">' +
				'<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Other Numbers</label>' +
				'<input type="text" class="make-other-numbers" placeholder="12345, 45657, 76876876" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />' +
			'</div>' +
			'<div style="margin-top:10px;">' +
				'<label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Lnk</label>' +
				'<input type="text" class="make-lnk" placeholder="https://..." style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />' +
			'</div>' +
			'<div style="margin-top:10px;padding-top:10px;border-top:1px solid #cbd5e1;">' +
				'<div style="display:flex;justify-content:space-between;align-items:center;cursor:pointer;margin-bottom:8px;" class="supplier-details-toggle">' +
				'<div style="font-size:12px;font-weight:600;color:#0f172a;">Supplier Details:</div>' +
				'<span style="font-size:14px;color:#475569;transition:transform 0.2s ease;transform:rotate(-90deg);" class="toggle-icon">▾</span>' +
				'</div>' +
				'<div style="display:none;" class="supplier-details-content">' +
				'<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">' +
					'<div><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Supplier</label>' +
					'<input type="text" class="make-supplier" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
					'<div><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Price</label>' +
					'<div style="display:flex;align-items:center;gap:8px;border:1px solid #cbd5e1;border-radius:6px;padding:4px 8px;background:#fff;">' +
					'<span style="color:#374151;font-weight:700;margin-right:4px;flex:0 0 auto;">$</span>' +
					'<input type="text" class="make-supplier-price" placeholder="0.00" style="border:0;padding:6px 0;margin:0;background:transparent;flex:1 1 auto;font-size:14px;" /></div></div>' +
					'<div><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Name</label>' +
					'<input type="text" class="make-supplier-name" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
					'<div><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Number</label>' +
					'<input type="text" class="make-supplier-number" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
					'<div><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Email</label>' +
					'<input type="text" class="make-supplier-email" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
					'<div><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Address</label>' +
					'<input type="text" class="make-supplier-address" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
					'<div><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Supplier Part Number</label>' +
					'<input type="text" class="make-supplier-part-number" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
					'<div><label style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Lnk</label>' +
					'<input type="text" class="make-supplier-lnk" placeholder="https://..." style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" /></div>' +
			makesList.appendChild(makeItem);
			
			// Initialize toggle for the newly added make item
			initSupplierDetailsToggle();
			// Wire supplier autocomplete for new item
			wireSupplierAutocomplete(makeItem);
		});
	}

	try { wireSupplierAutocomplete(makesList ? makesList.querySelector('.make-item') : null); } catch (e) {}

	// Open modal in "edit" mode when clicking an existing part card
	if (partCards && partCards.length && modal) {
		partCards.forEach(function(card){
			card.addEventListener('click', function(){
				var partName = card.getAttribute('data-part-name') || '';
				var partNsn = card.getAttribute('data-part-nsn') || '';
				var partNotes = card.getAttribute('data-part-notes') || '';
				var makesJson = card.getAttribute('data-part-makes') || '[]';
				var parsedMakes = [];
				try { parsedMakes = JSON.parse(makesJson); } catch(e) { parsedMakes = []; }

				// Mark edit mode
				isEditMode = true;
				originalPartName = partName;
				if (editModeInput) editModeInput.value = '1';
				if (originalPartNameInput) originalPartNameInput.value = partName;

				// Open modal
				modal.style.display = 'flex';
				
				// Initialize toggle functionality
				setTimeout(function() { initSupplierDetailsToggle(); }, 100);

				// Set title to Edit Part
				var titleEl = modal.querySelector('h3');
				if (titleEl) titleEl.textContent = 'Edit Part';
				if (deleteBtn) deleteBtn.style.display = 'inline-flex';

				// Reset existing fields
				if (form) form.reset();
				var items = makesList.querySelectorAll('.make-item');
				for (var i = 1; i < items.length; i++) { items[i].remove(); }
				makeCounter = 1;

				// Fill in part name
				var partInput = document.getElementById('partNumber');
				if (partInput) partInput.value = partName;
				var nsnInput = document.getElementById('partNsn');
				if (nsnInput) nsnInput.value = partNsn;
				var notesInput = document.getElementById('partNotes');
				if (notesInput) notesInput.value = partNotes;

				// Fill in makes
				if (parsedMakes && parsedMakes.length) {
					// First make goes into the initial block
					var first = parsedMakes[0];
					var firstItem = makesList.querySelector('.make-item');
					if (firstItem) {
						var mi = firstItem.querySelector('.make-input');
						var pn = firstItem.querySelector('.make-part-number');
						var on = firstItem.querySelector('.make-other-numbers');
						var sup = firstItem.querySelector('.make-supplier');
						var sname = firstItem.querySelector('.make-supplier-name');
						var snum = firstItem.querySelector('.make-supplier-number');
						var semail = firstItem.querySelector('.make-supplier-email');
						var saddr = firstItem.querySelector('.make-supplier-address');
						var sspn = firstItem.querySelector('.make-supplier-part-number');
						var sprice = firstItem.querySelector('.make-supplier-price');
						var mlnk = firstItem.querySelector('.make-lnk');
						var slnk = firstItem.querySelector('.make-supplier-lnk');
						if (mi) mi.value = first.make || '';
						if (pn) pn.value = first.partNumber || '';
						if (on) on.value = first.otherNumbers || '';
						if (mlnk) mlnk.value = first.makeLnk || '';
						if (sup) sup.value = first.supplier || '';
						if (sname) sname.value = first.supplierName || '';
						if (snum) snum.value = first.supplierNumber || '';
						if (semail) semail.value = first.supplierEmail || '';
						if (saddr) saddr.value = first.supplierAddress || '';
						if (sspn) sspn.value = first.supplierPartNumber || '';
						if (sprice) sprice.value = first.supplierPrice || '';
						if (slnk) slnk.value = first.supplierLnk || '';
					}

					// Remaining makes: add extra blocks
					for (var j = 1; j < parsedMakes.length; j++) {
						addMakeBtn.click();
						var allItems = makesList.querySelectorAll('.make-item');
						var last = allItems[allItems.length - 1];
						var m2 = parsedMakes[j];
						if (last) {
							var mi2 = last.querySelector('.make-input');
							var pn2 = last.querySelector('.make-part-number');
							var on2 = last.querySelector('.make-other-numbers');
							var sup2 = last.querySelector('.make-supplier');
							var sname2 = last.querySelector('.make-supplier-name');
							var snum2 = last.querySelector('.make-supplier-number');
							var semail2 = last.querySelector('.make-supplier-email');
							var saddr2 = last.querySelector('.make-supplier-address');
							var sspn2 = last.querySelector('.make-supplier-part-number');
							var sprice2 = last.querySelector('.make-supplier-price');
							var mlnk2 = last.querySelector('.make-lnk');
							var slnk2 = last.querySelector('.make-supplier-lnk');
							if (mi2) mi2.value = m2.make || '';
							if (pn2) pn2.value = m2.partNumber || '';
							if (on2) on2.value = m2.otherNumbers || '';
							if (mlnk2) mlnk2.value = m2.makeLnk || '';
							if (sup2) sup2.value = m2.supplier || '';
							if (sname2) sname2.value = m2.supplierName || '';
							if (snum2) snum2.value = m2.supplierNumber || '';
							if (semail2) semail2.value = m2.supplierEmail || '';
							if (saddr2) saddr2.value = m2.supplierAddress || '';
							if (sspn2) sspn2.value = m2.supplierPartNumber || '';
							if (sprice2) sprice2.value = m2.supplierPrice || '';
							if (slnk2) slnk2.value = m2.supplierLnk || '';
						}
					}
				}
				
				// The catalog items behind the blocks, and the part's shared note.
				var blocks = makesList.querySelectorAll('.make-item');
				for (var b = 0; b < blocks.length; b++) setMakeMeta(blocks[b], parsedMakes[b] ? parsedMakes[b].itemId : null, !!parsedMakes[b]);
				currentPartId = Number(card.getAttribute('data-part-id')) || 0;
				var cardItem = PART_ITEMS[card.getAttribute('data-item-id')] || null;
				if (window.EqCatalog) EqCatalog.load(form, cardItem, true);
				showReview(cardItem);

				// Re-initialize toggles after all makes have been added and populated
				initSupplierDetailsToggle();
				// Wire supplier autocomplete for all items (edit mode)
				try {
					var allItems = makesList ? makesList.querySelectorAll('.make-item') : [];
					allItems.forEach(function(it){ wireSupplierAutocomplete(it); });
				} catch (e) {}
			});
		});
	}

	// Picking a part from the catalog list: its details, and its alternatives as the other makes.
	if (form) form.addEventListener('eqcatalog:pick', function(e){
		var it = e.detail || {};
		var first = makesList.querySelector('.make-item');
		var put = function(sel, v){ var el = first && first.querySelector(sel); if (el) el.value = v == null ? '' : String(v); };
		put('.make-other-numbers', it.other_numbers);
		put('.make-lnk', it.link);
		put('.make-supplier', it.supplier);
		put('.make-supplier-price', it.supplier_price);
		put('.make-supplier-name', it.supplier_contact);
		put('.make-supplier-number', it.supplier_phone);
		put('.make-supplier-email', it.supplier_email);
		put('.make-supplier-address', it.supplier_address);
		put('.make-supplier-lnk', it.supplier_link);
		setMakeMeta(first, it.item_id, true);
		var items = makesList.querySelectorAll('.make-item');
		for (var i = 1; i < items.length; i++) items[i].remove();
		makeCounter = 1;
		(it.equivalents || []).forEach(function(alt){
			addMakeBtn.click();
			var all = makesList.querySelectorAll('.make-item');
			var last = all[all.length - 1];
			last.querySelector('.make-input').value = alt.brand || '';
			last.querySelector('.make-part-number').value = alt.part_number || '';
			// Only its make and part number are known here: its details stay as the catalog has them.
			setMakeMeta(last, alt.item_id, false);
		});
		showReview(it);
	});

	// Delete button handler (only in edit mode)
	if (deleteBtn) {
		deleteBtn.addEventListener('click', function(){
			if (!isEditMode) return;
			var targetName = originalPartName || (document.getElementById('partNumber') ? document.getElementById('partNumber').value.trim() : '');
			if (!targetName) {
				alert('Missing part name to delete.');
				return;
			}
			if (!confirm('Delete this part for this equipment?')) return;
			deleteBtn.disabled = true;
			deleteBtn.textContent = 'Deleting...';
			var fd = new FormData();
			fd.append('equipment_id', PAGE_DATA.equipmentId || 0);
			fd.append('part_id', currentPartId || 0);
			fd.append('part_name', targetName);
			fetch('../api/delete_equipment_part.php', {
				method: 'POST',
				body: fd,
				credentials: 'same-origin'
			})
			.then(function(r){ return r.json(); })
			.then(function(data){
				if (data && data.success) {
					closeModal();
					window.location.reload();
				} else {
					alert('Failed to delete part: ' + (data && data.message ? data.message : 'Unknown error'));
				}
			})
			.catch(function(err){
				console.error(err);
				alert('Network error while deleting part.');
			})
			.finally(function(){
				deleteBtn.disabled = false;
				deleteBtn.textContent = 'Delete';
			});
		});
	}
	
	if (form) {
		form.addEventListener('submit', function(e){
			e.preventDefault();
			
			var partNumber = document.getElementById('partNumber').value.trim();
			var partNsn = (document.getElementById('partNsn') || {}).value?.trim() || '';
			var partNotes = (document.getElementById('partNotes') || {}).value?.trim() || '';
			var makes = [];
			
			var makeItems = makesList.querySelectorAll('.make-item');
			makeItems.forEach(function(item){
				var makeInput = item.querySelector('.make-input');
				var partInput = item.querySelector('.make-part-number');
				var otherInput = item.querySelector('.make-other-numbers');
				if (makeInput && partInput && makeInput.value.trim() && partInput.value.trim()) {
					var priceVal = (item.querySelector('.make-supplier-price') || {}).value?.trim() || '';
					// Sanitize price: remove commas but keep decimal
					priceVal = priceVal.replace(/,/g, '');
					if (priceVal === '') {
						priceVal = null;
					}
					var otherVal = otherInput ? otherInput.value.trim() : '';
					if (otherVal) {
						otherVal = otherVal
							.split(',')
							.map(function(v){ return v.trim(); })
							.filter(function(v){ return v.length > 0; })
							.join(', ');
					}
					makes.push({
						make: makeInput.value.trim(),
						partNumber: partInput.value.trim(),
						otherNumbers: otherVal,
						makeLnk: (item.querySelector('.make-lnk') || {}).value?.trim() || '',
						supplier: (item.querySelector('.make-supplier') || {}).value?.trim() || '',
						supplierName: (item.querySelector('.make-supplier-name') || {}).value?.trim() || '',
						supplierNumber: (item.querySelector('.make-supplier-number') || {}).value?.trim() || '',
						supplierEmail: (item.querySelector('.make-supplier-email') || {}).value?.trim() || '',
						supplierAddress: (item.querySelector('.make-supplier-address') || {}).value?.trim() || '',
						supplierPartNumber: (item.querySelector('.make-supplier-part-number') || {}).value?.trim() || '',
						supplierPrice: priceVal,
						supplierLnk: (item.querySelector('.make-supplier-lnk') || {}).value?.trim() || '',
						itemId: item.getAttribute('data-item-id') || '',
						loaded: item.getAttribute('data-loaded') === '1'
					});
				}
			});
			
			if (!partNumber || makes.length === 0) {
				alert('Please fill in all required fields');
				return;
			}
			
			// A part shared with other trucks: ask before changing it for all of them.
			var ask = window.EqCatalog ? EqCatalog.confirm(form) : Promise.resolve('this');
			ask.then(function(mode){
			if (!mode) return;
			var catalogId = (form.querySelector('[data-catalog="item_id"]') || {}).value || '';
			var submitBtn = form.querySelector('button[type="submit"]');
			if (submitBtn) {
				submitBtn.disabled = true;
				submitBtn.textContent = 'Saving...';
			}
			
			var formData = new FormData();
			formData.append('equipment_id', PAGE_DATA.equipmentId || 0);
			formData.append('part_number', partNumber);
			formData.append('nsn_number', partNsn);
			formData.append('quantity', 1);
			formData.append('notes', partNotes);
			formData.append('makes', JSON.stringify(makes));
			// Pass edit metadata so the API can avoid duplicates when updating
			formData.append('edit_mode', isEditMode ? '1' : '0');
			formData.append('original_part_name', originalPartName || '');
			formData.append('part_id', isEditMode ? (currentPartId || 0) : 0);
			formData.append('catalog_item_id', catalogId);
			formData.append('catalog_mode', mode);
			
			fetch('../api/add_equipment_part.php', {
				method: 'POST',
				body: formData,
				credentials: 'same-origin'
			})
			.then(function(response){ return response.json(); })
			.then(function(data){
				if (data.success) {
					try { savePartsSuppliers(makes, partNumber, partNsn); } catch (e) {}
					var shared = (window.EqCatalog && data.catalog) ? EqCatalog.savedMessage(data.catalog, 'part') : '';
					alert(shared || (isEditMode ? 'Part updated successfully!' : 'Part added successfully!'));
					closeModal();
					window.location.reload();
				} else {
					alert('Error: ' + (data.error || 'Failed to add part'));
				}
			})
			.catch(function(error){
				console.error('Error:', error);
				alert('Failed to add part. Please try again.');
			})
			.finally(function(){
				if (submitBtn) {
					submitBtn.disabled = false;
					submitBtn.textContent = 'Save Part';
				}
			});
			});
		});
	}
});

// Back button behavior like Tires page
(function(){
	var backBtn = document.getElementById('backBtn');
	if (!backBtn) return;
	backBtn.addEventListener('click', function(e){
		try {
			var ref = document.referrer || '';
			var isPrevSame = ref && ref.indexOf(location.origin) === 0 && /\/pages\/equipments\//.test(ref);
			if (isPrevSame) return; // let anchor navigate to index
			if (ref && ref.indexOf(location.origin) === 0) { e.preventDefault(); history.back(); }
		} catch(_){}
	});
})();

// Bottom equipment selector ribbon (same UX as Tires page)
(function(){
	var allEquip = PAGE_DATA.equipments || [];
	var currentId = PAGE_DATA.equipmentId;
	var container = document.createElement('div');
	container.id = 'equipmentRibbon';
	container.style.position='fixed';
	container.style.left='50%';
	container.style.transform='translateX(-50%)';
	container.style.bottom='18px';
	container.style.zIndex='999';
	container.style.background='rgba(255,255,255,0.96)';
	container.style.padding='8px 12px';
	container.style.borderRadius='999px';
	container.style.boxShadow='0 6px 20px rgba(2,6,23,0.08)';
	container.style.display='flex';
	container.style.gap='8px';
	container.style.alignItems='center';
	container.style.maxWidth='95%';
	container.style.overflow='auto';
	document.body.appendChild(container);

	var style = document.createElement('style');
	style.textContent = '.equipment-chip{padding:10px 14px;border-radius:999px;border:1px solid rgba(226,232,240,0.9);background:#f8fafc;cursor:pointer;font-size:14px;box-shadow:0 6px 18px rgba(2,6,23,0.05);color:#0f172a;transition:all .15s ease;} .equipment-chip:hover{transform:translateY(-2px);box-shadow:0 10px 26px rgba(2,6,23,0.08);} .equipment-chip.is-selected{background:#2563eb;color:#fff;border-color:#1e40af;transform:translateY(-6px);box-shadow:0 14px 34px rgba(37,99,235,0.22);}';
	document.head.appendChild(style);

	function buildRibbon(){
		var ribbon = document.getElementById('equipmentRibbon');
		if (!ribbon) return;
		ribbon.innerHTML='';
		if (!allEquip || !allEquip.length){ var note=document.createElement('div'); note.style.color='#64748b'; note.textContent='No equipments found'; ribbon.appendChild(note); return; }
		allEquip.forEach(function(eq){
			var chip=document.createElement('button');
			chip.type='button'; chip.className='equipment-chip'; chip.dataset.eid=eq.equipment_id; chip.style.whiteSpace='nowrap';
			chip.textContent=(eq.number && eq.number!=='') ? eq.number : ('#'+eq.equipment_id);
			chip.addEventListener('click', function(){ window.location.href = 'parts.php?id=' + eq.equipment_id; });
			if (Number(eq.equipment_id) === Number(currentId)) chip.classList.add('is-selected');
			ribbon.appendChild(chip);
		});
	}
	document.addEventListener('DOMContentLoaded', buildRibbon);
})();
