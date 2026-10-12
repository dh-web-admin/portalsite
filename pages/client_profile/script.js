/**
 * Client Profile — directory search/filter, toast notifications, and the
 * add/edit/view client modals.
 *
 * Reads { clientTypeOptions, currentEmployerOptions, clientNameOptions }
 * from the page-data JSON island (set by portal_start()'s page_data
 * option) in place of PHP-interpolated <script> variables.
 */
var PAGE_DATA = (function(){
	var el = document.getElementById('page-data');
	return el ? JSON.parse(el.textContent || '{}') : {};
})();

		(function(){
			function hideToast() {
				var t = document.getElementById('clientToast');
				if (!t) return;
				clearTimeout(t._hideTimer);
				t.style.display = 'none';
				t.classList.remove('warn');
			}

			function showToast(message, type, opts) {
				var t = document.getElementById('clientToast');
				if (!t) return;
				var msg = t.querySelector('.msg');
				var close = t.querySelector('.close');
				var persist = !!(opts && opts.persist);
				msg.textContent = message;
				t.classList.remove('warn');
				if (type === 'warn') t.classList.add('warn');
				t.style.display = 'flex';
				clearTimeout(t._hideTimer);
				if (!persist) {
					t._hideTimer = setTimeout(hideToast, 3000);
				}
				close.onclick = function(){ hideToast(); };
			}

			var clientTypeOptions = PAGE_DATA.clientTypeOptions || [];
			var currentEmployerOptions = PAGE_DATA.currentEmployerOptions || [];
			var clientNameOptions = PAGE_DATA.clientNameOptions || [];
			var addModal = document.getElementById('addClientModal');
			var openAddBtn = document.getElementById('openAddClientModal');
			var cancelAddBtn = document.getElementById('cancelAddClientModal');
			var saveAddBtn = document.getElementById('saveAddClientModal');
			var addForm = document.getElementById('addClientForm');
			
			var editModal = document.getElementById('editClientModal');
			var cancelEditBtn = document.getElementById('cancelEditClientModal');
			var saveEditBtn = document.getElementById('saveEditClientModal');
			var editForm = document.getElementById('editClientForm');
			var clientNameInput = document.getElementById('clientNameInput');
			var clientNameSuggestions = document.getElementById('clientNameSuggestions');
			var editClientNameInput = document.getElementById('editClientNameInput');
			var editClientNameSuggestions = document.getElementById('editClientNameSuggestions');
			var lastDuplicateName = '';
			var clientTypeInput = document.getElementById('clientTypeInput');
			var clientTypeSuggestions = document.getElementById('clientTypeSuggestions');
			var editClientTypeInput = document.getElementById('editClientTypeInput');
			var editClientTypeSuggestions = document.getElementById('editClientTypeSuggestions');
			var currentEmployerInput = document.getElementById('currentRoleInput');
			var currentEmployerSuggestions = document.getElementById('currentEmployerSuggestions');
			var editCurrentEmployerInput = document.getElementById('editCurrentRoleInput');
			var editCurrentEmployerSuggestions = document.getElementById('editCurrentEmployerSuggestions');
			var pastProjectsContainer = document.getElementById('pastProjectsContainer');
			var addPastProjectBtn = document.getElementById('addPastProjectBtn');
			var editPastProjectsContainer = document.getElementById('editPastProjectsContainer');
			var editAddPastProjectBtn = document.getElementById('editAddPastProjectBtn');
			
			var viewModal = document.getElementById('viewClientModal');
			var closeViewBtn = document.getElementById('closeViewClientModal');
			var editViewBtn = document.getElementById('editViewClientModal');
			var lastSelectedClientId = '';
			var lastSelectedData = null;
			
			// Search and autocomplete functionality
			var clientSearch = document.getElementById('clientSearch');
			var searchSuggestions = document.getElementById('clientSearchSuggestions');
			var clientRows = document.querySelectorAll('.client-row');
			var allClients = [];

			function normalizeType(val) {
				return (val || '').toString().trim();
			}

			function normalizeLower(val) {
				return normalizeType(val).toLowerCase();
			}

			function hasExactMatch(options, value) {
				var needle = normalizeLower(value);
				if (!needle) return false;
				return options.some(function(opt){ return normalizeLower(opt) === needle; });
			}

			function buildMatches(options, term) {
				var q = normalizeType(term).toLowerCase();
				if (!q) return options.slice(0, 8);
				var starts = [];
				var contains = [];
				options.forEach(function(t){
					var raw = normalizeType(t);
					var low = raw.toLowerCase();
					if (!low) return;
					if (low.indexOf(q) === 0) starts.push(raw);
					else if (low.indexOf(q) !== -1) contains.push(raw);
				});
				return starts.concat(contains).slice(0, 8);
			}

			function renderSuggestions(listEl, matches, emptyText) {
				if (!listEl) return;
				if (!matches || matches.length === 0) {
					listEl.innerHTML = '<div class="type-empty">' + escapeHtml(emptyText) + '</div>';
					listEl.style.display = 'block';
					return;
				}
				listEl.innerHTML = matches.map(function(t){
					return '<div class="type-item" data-value="' + escapeHtml(t) + '">' + escapeHtml(t) + '</div>';
				}).join('');
				listEl.style.display = 'block';
			}

			function attachAutocomplete(inputEl, listEl, options, emptyText, onSelect) {
				if (!inputEl || !listEl) return;
				var activeIndex = -1;
				var currentItems = [];

				function syncItems() {
					currentItems = Array.prototype.slice.call(listEl.querySelectorAll('.type-item'));
					if (activeIndex >= currentItems.length) activeIndex = -1;
					currentItems.forEach(function(item, idx){
						item.classList.toggle('is-active', idx === activeIndex);
					});
				}

				function openList() {
					if (listEl.style.display !== 'block') {
						listEl.style.display = 'block';
					}
					syncItems();
				}

				function closeList() {
					listEl.style.display = 'none';
					activeIndex = -1;
				}

				inputEl.addEventListener('input', function(){
					var matches = buildMatches(options, this.value);
					renderSuggestions(listEl, matches, emptyText);
					activeIndex = -1;
					openList();
				});
				inputEl.addEventListener('focus', function(){
					var matches = buildMatches(options, this.value);
					renderSuggestions(listEl, matches, emptyText);
					activeIndex = -1;
					openList();
				});
				inputEl.addEventListener('keydown', function(e){
					if (listEl.style.display !== 'block') return;
					if (e.key === 'ArrowDown') {
						e.preventDefault();
						syncItems();
						if (currentItems.length === 0) return;
						activeIndex = (activeIndex + 1) % currentItems.length;
						syncItems();
						currentItems[activeIndex].scrollIntoView({ block: 'nearest' });
					}
					if (e.key === 'ArrowUp') {
						e.preventDefault();
						syncItems();
						if (currentItems.length === 0) return;
						activeIndex = (activeIndex <= 0) ? currentItems.length - 1 : activeIndex - 1;
						syncItems();
						currentItems[activeIndex].scrollIntoView({ block: 'nearest' });
					}
					if (e.key === 'Enter') {
						if (activeIndex >= 0 && currentItems[activeIndex]) {
							e.preventDefault();
							var value = currentItems[activeIndex].getAttribute('data-value') || '';
							inputEl.value = value;
							closeList();
							if (typeof onSelect === 'function') onSelect(value);
						}
					}
					if (e.key === 'Escape') {
						closeList();
					}
				});
				listEl.addEventListener('click', function(e){
					var item = e.target.closest('.type-item');
					if (!item) return;
					var value = item.getAttribute('data-value') || '';
					inputEl.value = value;
					closeList();
					if (typeof onSelect === 'function') onSelect(value);
				});
				document.addEventListener('click', function(e){
					if (e.target === inputEl || listEl.contains(e.target)) return;
					closeList();
				});
			}

			function splitPastProjects(raw) {
				return (raw || '')
					.split(',')
					.map(function(x){ return x.trim(); })
					.filter(function(x){ return x.length > 0; });
			}

			function createPastProjectRow(value) {
				var row = document.createElement('div');
				row.style.cssText = 'display:flex;gap:8px;align-items:center;';
				var input = document.createElement('input');
				input.type = 'text';
				input.className = 'past-project-input';
				input.value = value || '';
				input.placeholder = 'Enter past project/interaction';
				input.style.cssText = 'flex:1;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;';
				var removeBtn = document.createElement('button');
				removeBtn.type = 'button';
				removeBtn.setAttribute('aria-label', 'Remove');
				removeBtn.textContent = 'X';
				removeBtn.style.cssText = 'border:none;background:transparent;color:#ef4444;font-size:16px;font-weight:700;cursor:pointer;line-height:1;';
				removeBtn.addEventListener('click', function(){
					row.remove();
				});
				row.appendChild(input);
				row.appendChild(removeBtn);
				return row;
			}

			function resetPastProjects(container, values) {
				if (!container) return;
				container.innerHTML = '';
				var items = Array.isArray(values) ? values : [];
				if (items.length === 0) items = [''];
				items.forEach(function(v){ container.appendChild(createPastProjectRow(v)); });
			}

			function readPastProjects(container) {
				if (!container) return '';
				var inputs = Array.prototype.slice.call(container.querySelectorAll('input.past-project-input'));
				var parts = inputs.map(function(i){ return i.value.trim(); }).filter(function(v){ return v.length > 0; });
				return parts.join(', ');
			}

			// Build client list for autocomplete
			clientRows.forEach(function(row) {
				allClients.push({
					id: row.getAttribute('data-client-id'),
					name: row.getAttribute('data-client-name'),
					number: row.getAttribute('data-client-number'),
					type: row.getAttribute('data-client-type'),
					unionStatus: row.getAttribute('data-union-status'),
					contactPhone: row.getAttribute('data-contact-phone'),
					email: row.getAttribute('data-client-email'),
					address: row.getAttribute('data-client-address'),
					city: row.getAttribute('data-city'),
					state: row.getAttribute('data-state'),
					website: row.getAttribute('data-website'),
					element: row
				});
			});

			function filterAndShowSuggestions(searchTerm) {
				if (!searchTerm.trim()) {
					searchSuggestions.style.display = 'none';
					return;
				}

				var term = searchTerm.toLowerCase();
				var matches = allClients.filter(function(client) {
					return client.name.toLowerCase().includes(term) ||
						client.number.toLowerCase().includes(term) ||
						client.email.toLowerCase().includes(term);
				}).slice(0, 8);

				if (matches.length === 0) {
					searchSuggestions.innerHTML = '<div class="suggestion-item" style="color: #94a3b8;">No clients found</div>';
					searchSuggestions.style.display = 'block';
					return;
				}

				searchSuggestions.innerHTML = matches.map(function(client) {
					return '<div class="suggestion-item" data-client-id="' + client.id + '">' +
						'<strong>' + escapeHtml(client.name) + '</strong>' +
						(client.number ? ' - ' + escapeHtml(client.number) : '') +
						'</div>';
				}).join('');

				searchSuggestions.style.display = 'block';

				// Add click handlers to suggestions
				document.querySelectorAll('#clientSearchSuggestions .suggestion-item').forEach(function(item) {
					item.addEventListener('click', function() {
						var clientId = this.getAttribute('data-client-id');
						selectClientFromSuggestion(clientId);
					});
				});
			}

			function selectClientFromSuggestion(clientId) {
				var client = allClients.find(function(c) { return c.id === clientId; });
				if (!client) return;

				// Set search input to client name
				clientSearch.value = client.name;
				searchSuggestions.style.display = 'none';

				// Filter table to show only this client
				filterTableByClientId(clientId);
			}

			function filterTableByClientId(clientId) {
				clientRows.forEach(function(row) {
					if (row.getAttribute('data-client-id') === clientId) {
						row.classList.remove('hidden-row');
					} else {
						row.classList.add('hidden-row');
					}
				});
			}

			function filterTableBySearchTerm(searchTerm) {
				if (!searchTerm.trim()) {
					// Show all rows
					clientRows.forEach(function(row) {
						row.classList.remove('hidden-row');
					});
					return;
				}

				var term = searchTerm.toLowerCase();
				clientRows.forEach(function(row) {
					var name = row.getAttribute('data-client-name').toLowerCase();
					var number = row.getAttribute('data-client-number').toLowerCase();
					var type = row.getAttribute('data-client-type').toLowerCase();
					var unionStatus = row.getAttribute('data-union-status').toLowerCase();
					var contactPhone = row.getAttribute('data-contact-phone').toLowerCase();
					var email = row.getAttribute('data-client-email').toLowerCase();
					var address = row.getAttribute('data-client-address').toLowerCase();
					var city = row.getAttribute('data-city').toLowerCase();
					var website = row.getAttribute('data-website').toLowerCase();

					if (name.includes(term) || number.includes(term) || type.includes(term) || unionStatus.includes(term) ||
						contactPhone.includes(term) || email.includes(term) ||
						address.includes(term) || city.includes(term) || website.includes(term)) {
						row.classList.remove('hidden-row');
					} else {
						row.classList.add('hidden-row');
					}
				});
			}

			function escapeHtml(text) {
				var map = {
					'&': '&amp;',
					'<': '&lt;',
					'>': '&gt;',
					'"': '&quot;',
					"'": '&#039;'
				};
				return text.replace(/[&<>"']/g, function(m) { return map[m]; });
			}

			function openEditForExistingClient(name) {
				var needle = normalizeLower(name);
				if (!needle) return;
				var match = allClients.find(function(c){ return normalizeLower(c.name) === needle; });
				if (!match || !match.element) return;
				closeAddModal();
				openEditModal(match.id, buildClientDataFromRow(match.element));
			}

			attachAutocomplete(clientNameInput, clientNameSuggestions, clientNameOptions, 'No matching client names', function(value){
				if (hasExactMatch(clientNameOptions, value)) openEditForExistingClient(value);
			});
			attachAutocomplete(editClientNameInput, editClientNameSuggestions, clientNameOptions, 'No matching client names');
						if (clientNameInput) {
							clientNameInput.addEventListener('input', function(){
								var name = this.value.trim();
								if (!name) { lastDuplicateName = ''; hideToast(); return; }
								if (hasExactMatch(clientNameOptions, name)) {
									if (normalizeLower(name) !== normalizeLower(lastDuplicateName)) {
										showToast('This name already exists.', 'warn', { persist: true });
										lastDuplicateName = name;
									}
								} else {
									lastDuplicateName = '';
									hideToast();
								}
							});
						}
			attachAutocomplete(clientTypeInput, clientTypeSuggestions, clientTypeOptions, 'No matching client types');
			attachAutocomplete(editClientTypeInput, editClientTypeSuggestions, clientTypeOptions, 'No matching client types');
			attachAutocomplete(currentEmployerInput, currentEmployerSuggestions, currentEmployerOptions, 'No matching employers');
			attachAutocomplete(editCurrentEmployerInput, editCurrentEmployerSuggestions, currentEmployerOptions, 'No matching employers');

			if (addPastProjectBtn) {
				addPastProjectBtn.addEventListener('click', function(){
					if (!pastProjectsContainer) return;
					pastProjectsContainer.appendChild(createPastProjectRow(''));
				});
			}
			if (editAddPastProjectBtn) {
				editAddPastProjectBtn.addEventListener('click', function(){
					if (!editPastProjectsContainer) return;
					editPastProjectsContainer.appendChild(createPastProjectRow(''));
				});
			}

			resetPastProjects(pastProjectsContainer, []);

			// Search input event listeners
			if (clientSearch) {
				clientSearch.addEventListener('input', function() {
					filterAndShowSuggestions(this.value);
					filterTableBySearchTerm(this.value);
				});

				clientSearch.addEventListener('keydown', function(e) {
					if (e.key === 'Enter') {
						e.preventDefault();
						searchSuggestions.style.display = 'none';
						filterTableBySearchTerm(this.value);
					}
				});

				clientSearch.addEventListener('blur', function() {
					setTimeout(function() {
						searchSuggestions.style.display = 'none';
					}, 200);
				});

				clientSearch.addEventListener('focus', function() {
					if (this.value.trim()) {
						filterAndShowSuggestions(this.value);
					}
				});
			}

			// Close suggestions when clicking outside
			document.addEventListener('click', function(e) {
				if (e.target !== clientSearch && !searchSuggestions.contains(e.target)) {
					searchSuggestions.style.display = 'none';
				}
			});
			
			function openAddModal(){ if (addModal) { addModal.style.display = 'block'; addModal.setAttribute('aria-hidden', 'false'); } }
			function closeAddModal(){ if (addModal) { addModal.style.display = 'none'; addModal.setAttribute('aria-hidden', 'true'); } if (addForm) addForm.reset(); resetPastProjects(pastProjectsContainer, []); lastDuplicateName = ''; hideToast(); }
			function openEditModal(clientId, data){ 
				document.getElementById('editClientId').value = clientId;
				document.getElementById('editClientNameInput').value = data.client_name || '';
				document.getElementById('editClientNumberInput').value = data.client_number || '';
				document.getElementById('editClientTypeInput').value = data.client_type || '';
				document.getElementById('editUnionStatusInput').value = data.union_status || '';
				document.getElementById('editContactPhoneInput').value = data.contact_phone || '';
				document.getElementById('editClientEmailInput').value = data.client_email || '';
				document.getElementById('editClientAddressInput').value = data.client_address || '';
				document.getElementById('editClientCityInput').value = data.city || '';
				document.getElementById('editClientStateInput').value = data.state || '';
				document.getElementById('editWebsiteInput').value = data.website || '';
				document.getElementById('editClientNotesInput').value = data.notes || '';
				document.getElementById('editFamilyDetailsInput').value = data.family_details || '';
				document.getElementById('editCurrentRoleInput').value = data.current_employer || '';
				document.getElementById('editPreviousEmploymentInput').value = data.previous_employment || '';
				resetPastProjects(editPastProjectsContainer, splitPastProjects(data.past_projects || ''));
				if (editModal) {
					// Move modal to body to avoid container constraints
					if (editModal.parentElement !== document.body) {
						document.body.appendChild(editModal);
					}
					editModal.style.setProperty('display', 'block', 'important');
					editModal.style.position = 'fixed';
					editModal.style.inset = '0';
					editModal.style.width = '100vw';
					editModal.style.height = '100vh';
					editModal.style.background = 'rgba(2,6,23,0.6)';
					editModal.style.zIndex = '2000';
					editModal.style.opacity = '1';
					editModal.style.visibility = 'visible';
					editModal.style.pointerEvents = 'auto';
					editModal.setAttribute('aria-hidden', 'false');
					var editShell = editModal.querySelector('.modal-shell');
					if (editShell) {
						editShell.style.position = 'fixed';
						editShell.style.inset = '0';
						editShell.style.width = '100vw';
						editShell.style.height = '100vh';
						editShell.style.background = '#f8fafc';
						editShell.style.setProperty('display', 'flex', 'important');
						editShell.style.flexDirection = 'column';
						editShell.style.opacity = '1';
						editShell.style.visibility = 'visible';
					}
					document.body.style.overflow = 'hidden';
				}
			}
			function closeEditModal(){
				if (editModal) {
					editModal.style.setProperty('display', 'none', 'important');
					editModal.style.opacity = '';
					editModal.style.visibility = '';
					editModal.style.pointerEvents = '';
					editModal.setAttribute('aria-hidden', 'true');
				}
				if (editForm) editForm.reset();
				document.body.style.overflow = '';
				closeViewModal();
			}
			
			function openViewModal(clientId, data){
				lastSelectedClientId = clientId || '';
				lastSelectedData = data || null;
				document.getElementById('viewClientTitle').textContent = data.client_name || 'Client Details';
				document.getElementById('viewClientName').textContent = data.client_name || '-';
				document.getElementById('viewClientType').textContent = data.client_type || '-';
				document.getElementById('viewUnionStatus').textContent = data.union_status || '-';
				document.getElementById('viewClientNumber').textContent = data.client_number || '-';
				document.getElementById('viewContactPhone').textContent = data.contact_phone || '-';
				document.getElementById('viewClientEmail').textContent = data.client_email || '-';
				document.getElementById('viewClientAddress').textContent = data.client_address || '-';
				document.getElementById('viewClientCity').textContent = data.city || '-';
				document.getElementById('viewClientState').textContent = data.state || '-';
				document.getElementById('viewWebsite').textContent = data.website || '-';
				document.getElementById('viewClientNotes').textContent = data.notes || '-';
				document.getElementById('viewFamilyDetails').textContent = data.family_details || '-';
				document.getElementById('viewCurrentRole').textContent = data.current_employer || '-';
				document.getElementById('viewPreviousEmployment').textContent = data.previous_employment || '-';
				document.getElementById('viewPastProjects').textContent = data.past_projects || '-';
				if (viewModal) {
					if (viewModal.parentElement !== document.body) {
						document.body.appendChild(viewModal);
					}
					viewModal.style.display = 'block';
					viewModal.setAttribute('aria-hidden', 'false');
					document.body.style.overflow = 'hidden';
				}
			}
			
			function closeViewModal(){
				if (viewModal) {
					viewModal.style.display = 'none';
					viewModal.setAttribute('aria-hidden', 'true');
				}
				document.body.style.overflow = '';
			}
			
			if (openAddBtn) openAddBtn.addEventListener('click', openAddModal);
			if (cancelAddBtn) cancelAddBtn.addEventListener('click', closeAddModal);
			if (cancelEditBtn) cancelEditBtn.addEventListener('click', closeEditModal);
			if (closeViewBtn) closeViewBtn.addEventListener('click', closeViewModal);
			if (editViewBtn) {
				editViewBtn.addEventListener('click', function(){
					if (!lastSelectedClientId || !lastSelectedData) {
						return;
					}
					openEditModal(lastSelectedClientId, lastSelectedData);
					closeViewModal();
				});
			}

			// Delete client functionality
			var deleteViewBtn = document.getElementById('deleteViewClientModal');
			if (deleteViewBtn) {
				deleteViewBtn.addEventListener('click', function(){
					if (!lastSelectedClientId) {
						alert('No client selected');
						return;
					}
					if (!confirm('Are you sure you want to delete this client? This action cannot be undone.')) {
						return;
					}
					
					var formData = new FormData();
					formData.append('client_id', lastSelectedClientId);
					
					deleteViewBtn.disabled = true;
					deleteViewBtn.textContent = 'Deleting...';
					
					fetch('../../api/delete_client.php', {
						method: 'POST',
						body: formData,
						credentials: 'same-origin'
					})
					.then(function(r){ return r.json(); })
					.then(function(data){
						if (data.success) {
							alert('Client deleted successfully!');
							closeViewModal();
							window.location.reload();
						} else {
							alert('Error: ' + (data.message || 'Failed to delete client'));
						}
					})
					.catch(function(err){
						console.error(err);
						alert('Network error while deleting client');
					})
					.finally(function(){
						deleteViewBtn.disabled = false;
						deleteViewBtn.textContent = 'Delete';
					});
				});
			}
			
			// Click handlers for client rows
			function buildClientDataFromRow(row) {
				return {
					client_name: row.getAttribute('data-client-name'),
					client_number: row.getAttribute('data-client-number'),
					client_type: row.getAttribute('data-client-type'),
					union_status: row.getAttribute('data-union-status'),
					contact_phone: row.getAttribute('data-contact-phone'),
					client_email: row.getAttribute('data-client-email'),
					client_address: row.getAttribute('data-client-address'),
					city: row.getAttribute('data-city'),
					state: row.getAttribute('data-state'),
					website: row.getAttribute('data-website'),
					notes: row.getAttribute('data-notes'),
					family_details: row.getAttribute('data-family-details') || '',
					current_employer: row.getAttribute('data-current-employer') || '',
					previous_employment: row.getAttribute('data-previous-employment') || '',
					past_projects: row.getAttribute('data-past-projects') || ''
				};
			}

			document.querySelectorAll('.client-row').forEach(function(row){
				row.addEventListener('click', function(){
					var clientId = this.getAttribute('data-client-id');
					var data = buildClientDataFromRow(this);
					openViewModal(clientId, data);
				});
			});

			try {
				var params = new URLSearchParams(window.location.search || '');
				var openId = params.get('client_id');
				if (openId) {
					var targetRow = document.querySelector('.client-row[data-client-id="' + openId + '"]');
					if (targetRow) {
						openViewModal(openId, buildClientDataFromRow(targetRow));
					}
				}
			} catch(e) {}
			
			if (saveAddBtn) {
				saveAddBtn.addEventListener('click', function(){
					var clientName = document.getElementById('clientNameInput').value.trim();
					if (!clientName) { alert('Client Name is required'); return; }
						if (hasExactMatch(clientNameOptions, clientName)) {
							showToast('This name already exists.', 'warn', { persist: true });
							return;
						}
					
					var formData = new FormData();
					formData.append('client_name', clientName);
					formData.append('client_number', document.getElementById('clientNumberInput').value.trim());
						formData.append('client_type', document.getElementById('clientTypeInput').value.trim());
						formData.append('union_status', document.getElementById('unionStatusInput').value.trim());
						formData.append('contact_phone', document.getElementById('contactPhoneInput').value.trim());
					formData.append('client_email', document.getElementById('clientEmailInput').value.trim());
					formData.append('client_address', document.getElementById('clientAddressInput').value.trim());
					formData.append('city', document.getElementById('clientCityInput').value.trim());
					formData.append('state', document.getElementById('clientStateInput').value.trim());
						formData.append('website', document.getElementById('websiteInput').value.trim());
					formData.append('notes', document.getElementById('clientNotesInput').value.trim());
					formData.append('family_details', document.getElementById('familyDetailsInput').value.trim());
					formData.append('current_employer', document.getElementById('currentRoleInput').value.trim());
					formData.append('previous_employment', document.getElementById('previousEmploymentInput').value.trim());
					formData.append('past_projects', readPastProjects(pastProjectsContainer));
					
					saveAddBtn.disabled = true;
					saveAddBtn.textContent = 'Saving...';
					
					fetch('../../api/add_client.php', {
						method: 'POST',
						body: formData,
						credentials: 'same-origin'
					})
					.then(function(r){ return r.json(); })
					.then(function(data){
						if (data.success) {
							alert('Client added successfully!');
							closeAddModal();
							window.location.reload();
						} else {
							alert('Error: ' + (data.message || 'Failed to add client'));
						}
					})
					.catch(function(err){
						console.error(err);
						alert('Network error while adding client');
					})
					.finally(function(){
						saveAddBtn.disabled = false;
						saveAddBtn.textContent = 'Save';
					});
				});
			}
			
			if (addModal) {
				addModal.addEventListener('click', function(e){ if (e.target === addModal) closeAddModal(); });
			}

			if (editModal) {
				editModal.addEventListener('click', function(e){ if (e.target === editModal) closeEditModal(); });
			}

			if (viewModal) {
				viewModal.addEventListener('click', function(e){ if (e.target === viewModal) closeViewModal(); });
			}

			if (saveEditBtn) {
				saveEditBtn.addEventListener('click', function(){
					var clientId = document.getElementById('editClientId').value;
					var clientName = document.getElementById('editClientNameInput').value.trim();
					if (!clientName) { alert('Client Name is required'); return; }
					
					var formData = new FormData();
					formData.append('client_id', clientId);
					formData.append('client_name', clientName);
					formData.append('client_number', document.getElementById('editClientNumberInput').value.trim());
					formData.append('client_type', document.getElementById('editClientTypeInput').value.trim());
					formData.append('union_status', document.getElementById('editUnionStatusInput').value.trim());
					formData.append('contact_phone', document.getElementById('editContactPhoneInput').value.trim());
					formData.append('client_email', document.getElementById('editClientEmailInput').value.trim());
					formData.append('client_address', document.getElementById('editClientAddressInput').value.trim());
					formData.append('city', document.getElementById('editClientCityInput').value.trim());
					formData.append('state', document.getElementById('editClientStateInput').value.trim());
					formData.append('website', document.getElementById('editWebsiteInput').value.trim());
					formData.append('notes', document.getElementById('editClientNotesInput').value.trim());
					formData.append('family_details', document.getElementById('editFamilyDetailsInput').value.trim());
					formData.append('current_employer', document.getElementById('editCurrentRoleInput').value.trim());
					formData.append('previous_employment', document.getElementById('editPreviousEmploymentInput').value.trim());
					formData.append('past_projects', readPastProjects(editPastProjectsContainer));
					
					saveEditBtn.disabled = true;
					saveEditBtn.textContent = 'Saving...';
					
					fetch('../../api/update_client.php', {
						method: 'POST',
						body: formData,
						credentials: 'same-origin'
					})
					.then(function(r){ return r.json(); })
					.then(function(data){
						if (data.success) {
							alert('Client updated successfully!');
							closeEditModal();
							window.location.reload();
						} else {
							alert('Error: ' + (data.message || 'Failed to update client'));
						}
					})
					.catch(function(err){
						console.error(err);
						alert('Network error while updating client');
					})
					.finally(function(){
						saveEditBtn.disabled = false;
						saveEditBtn.textContent = 'Save';
					});
				});
			}

			// Add More Previous Employment functionality for Add Modal
			var addMoreBtn = document.getElementById('addMorePrevEmployment');
			var prevEmploymentContainer = document.getElementById('previousEmploymentContainer');
			if (addMoreBtn && prevEmploymentContainer) {
				addMoreBtn.addEventListener('click', function(){
					var newInputDiv = document.createElement('div');
					newInputDiv.style.cssText = 'display:flex;gap:8px;align-items:flex-end;margin-bottom:8px;';
					newInputDiv.innerHTML = '<div style="flex:1;"><input type="text" class="previousEmploymentInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" placeholder="Enter previous employment" /></div><button type="button" class="removePrevEmployment" style="padding:10px;background:none;color:#ef4444;border:none;font-weight:700;cursor:pointer;font-size:20px;line-height:1;">&times;</button>';
					prevEmploymentContainer.appendChild(newInputDiv);
					var removeBtn = newInputDiv.querySelector('.removePrevEmployment');
					if (removeBtn) {
						removeBtn.addEventListener('click', function(){
							newInputDiv.remove();
						});
					}
				});
			}
			
			// Add More Previous Employment functionality for Edit Modal
			var editAddMoreBtn = document.getElementById('editAddMorePrevEmployment');
			var editPrevEmploymentContainer = document.getElementById('editPreviousEmploymentContainer');
			if (editAddMoreBtn && editPrevEmploymentContainer) {
				editAddMoreBtn.addEventListener('click', function(){
					var newInputDiv = document.createElement('div');
					newInputDiv.style.cssText = 'display:flex;gap:8px;align-items:flex-end;margin-bottom:8px;';
					newInputDiv.innerHTML = '<div style="flex:1;"><input type="text" class="editPreviousEmploymentInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" placeholder="Enter previous employment" /></div><button type="button" class="removeEditPrevEmployment" style="padding:10px;background:none;color:#ef4444;border:none;font-weight:700;cursor:pointer;font-size:20px;line-height:1;">&times;</button>';
					editPrevEmploymentContainer.appendChild(newInputDiv);
					var removeBtn = newInputDiv.querySelector('.removeEditPrevEmployment');
					if (removeBtn) {
						removeBtn.addEventListener('click', function(){
							newInputDiv.remove();
						});
					}
				});
			}
		})();
