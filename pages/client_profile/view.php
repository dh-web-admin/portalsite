<?php
/**
 * Client Profile — client directory with add/edit/view modals.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

// Fetch all clients
$clients = db_rows('SELECT client_id, client_name, client_number, client_type, union_status, contact_phone, client_email, client_address, city, state, website, notes, family_details, current_employer, previous_employment, past_projects FROM clients ORDER BY client_name ASC');

// Fetch distinct values for autocomplete/select lists
$clientTypes = array_column(db_rows("SELECT DISTINCT client_type FROM clients WHERE client_type IS NOT NULL AND client_type <> '' ORDER BY client_type ASC"), 'client_type');
$currentEmployers = array_column(db_rows("SELECT DISTINCT current_employer FROM clients WHERE current_employer IS NOT NULL AND current_employer <> '' ORDER BY current_employer ASC"), 'current_employer');
$clientNames = array_column(db_rows("SELECT DISTINCT client_name FROM clients WHERE client_name IS NOT NULL AND client_name <> '' ORDER BY client_name ASC"), 'client_name');

portal_start(__DIR__, [
    'title' => 'Client Profile',
    'page_data' => [
        'clientTypeOptions'      => array_values(array_unique($clientTypes)),
        'currentEmployerOptions' => array_values(array_unique($currentEmployers)),
        'clientNameOptions'      => array_values(array_unique($clientNames)),
    ],
]);
?>
					<div style="margin-top:12px;margin-bottom:6px;display:flex;gap:10px;align-items:center;justify-content:flex-start;width:100%;">
						<div class="search-container">
							<input type="text" id="clientSearch" placeholder="Search clients..." style="width:100%;padding:10px 14px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;box-shadow:0 2px 6px rgba(2,6,23,0.04);" />
							<div id="clientSearchSuggestions"></div>
						</div>
						<button type="button" id="openAddClientModal" style="padding:10px 16px;background:#2563eb;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;font-size:14px;transition:background 0.2s ease;white-space:nowrap;">+ Add</button>
					</div>
					<div style="margin-top:16px;border-radius:12px;overflow:hidden;box-shadow:0 6px 18px rgba(2,6,23,0.04);">
						<table style="width:100%;border-collapse:collapse;background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
							<thead>
								<tr style="background:#f8fafc;text-align:left;">
									<th class="cp-cell">Client Type</th>
									<th class="cp-cell">Client Name</th>
									<th class="cp-cell">Client Number</th>
									<th class="cp-cell">Union Status</th>
									<th class="cp-cell">Client Phone</th>
									<th class="cp-cell">Client Email</th>
									<th class="cp-cell">Address</th>
									<th class="cp-cell">City</th>
									<th class="cp-cell">State</th>
									<th class="cp-cell">Website</th>
								</tr>
							</thead>
							<tbody>
								<?php if (empty($clients)): ?>
								<tr>
									<td colspan="10" style="padding:12px 14px;text-align:center;color:#64748b;">No clients found</td>
								</tr>
								<?php else: ?>
									<?php foreach ($clients as $client): ?>
									<tr class="client-row" data-client-id="<?php echo htmlspecialchars($client['client_id']); ?>" data-client-name="<?php echo htmlspecialchars($client['client_name']); ?>" data-client-number="<?php echo htmlspecialchars($client['client_number'] ?? ''); ?>" data-client-type="<?php echo htmlspecialchars($client['client_type'] ?? ''); ?>" data-union-status="<?php echo htmlspecialchars($client['union_status'] ?? ''); ?>" data-contact-phone="<?php echo htmlspecialchars($client['contact_phone'] ?? ''); ?>" data-client-email="<?php echo htmlspecialchars($client['client_email'] ?? ''); ?>" data-client-address="<?php echo htmlspecialchars($client['client_address'] ?? ''); ?>" data-city="<?php echo htmlspecialchars($client['city'] ?? ''); ?>" data-state="<?php echo htmlspecialchars($client['state'] ?? ''); ?>" data-website="<?php echo htmlspecialchars($client['website'] ?? ''); ?>" data-notes="<?php echo htmlspecialchars($client['notes'] ?? ''); ?>" data-family-details="<?php echo htmlspecialchars($client['family_details'] ?? ''); ?>" data-current-employer="<?php echo htmlspecialchars($client['current_employer'] ?? ''); ?>" data-previous-employment="<?php echo htmlspecialchars($client['previous_employment'] ?? ''); ?>" data-past-projects="<?php echo htmlspecialchars($client['past_projects'] ?? ''); ?>" style="border-bottom:1px solid #e2e8f0;cursor:pointer;transition:background 0.2s ease;" onmouseover="this.style.background='#f8fafc';" onmouseout="this.style.background='';">
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['client_type'] ?? ''); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['client_name']); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['client_number'] ?? ''); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['union_status'] ?? ''); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['contact_phone'] ?? ''); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['client_email'] ?? ''); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['client_address'] ?? ''); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['city'] ?? ''); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['state'] ?? ''); ?></td>
										<td class="cp-cell-2"><?php echo htmlspecialchars($client['website'] ?? ''); ?></td>
									</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
	<div id="clientToast" role="status" aria-live="polite">
		<span class="msg"></span>
		<button type="button" class="close" aria-label="Close">Close</button>
	</div>

	<div id="addClientModal" aria-hidden="true">
		<div class="modal-shell">
			<div class="modal-header">
				<h2 class="cp-title-3">Add Client</h2>
				<div class="modal-actions">
					<button type="button" id="cancelAddClientModal" class="cp-btn">Cancel</button>
					<button type="button" id="saveAddClientModal" class="cp-btn-2">Save</button>
				</div>
			</div>
			<div class="modal-body">
				<div class="cp-grid-2">
					<div>
						<h3 class="cp-title">Personal Detail</h3>
						<form id="addClientForm" class="cp-box-4" style="display:contents;">
							<div class="cp-grid">
								<div class="type-suggestions">
									<label class="cp-label">Client Name</label>
									<input type="text" id="clientNameInput" class="cp-field" autocomplete="off" required />
									<div id="clientNameSuggestions" class="type-suggestions-list"></div>
								</div>
								<div>
									<label class="cp-label">Client Number</label>
									<input type="text" id="clientNumberInput" class="cp-field" />
								</div>
								<div></div>
							</div>
							<div class="cp-grid">
								<div>
									<label class="cp-label">Union Status</label>
									<select id="unionStatusInput" class="cp-field-3">
										<option value="">Select Status</option>
										<option value="Union">Union</option>
										<option value="Non-Union">Non-Union</option>
									</select>
								</div>
								<div></div>
								<div>
									<label class="cp-label">Client Phone</label>
									<input type="text" id="contactPhoneInput" class="cp-field" />
								</div>
							</div>
							<div class="cp-grid">
								<div>
									<label class="cp-label">Client Email</label>
									<input type="email" id="clientEmailInput" class="cp-field" />
								</div>
								<div>
									<label class="cp-label">Website</label>
									<input type="text" id="websiteInput" class="cp-field" />
								</div>
								<div></div>
							</div>
							<div class="cp-grid-3">
								<div>
									<label class="cp-label">Client Address</label>
									<input type="text" id="clientAddressInput" class="cp-field" />
								</div>
								<div>
									<label class="cp-label">City</label>
									<input type="text" id="clientCityInput" class="cp-field" />
								</div>
								<div>
									<label class="cp-label">State</label>
									<select id="clientStateInput" class="cp-field-3">
										<option value="">Select State</option>
										<option value="AL">Alabama</option>
										<option value="AK">Alaska</option>
										<option value="AZ">Arizona</option>
										<option value="AR">Arkansas</option>
										<option value="CA">California</option>
										<option value="CO">Colorado</option>
										<option value="CT">Connecticut</option>
										<option value="DE">Delaware</option>
										<option value="FL">Florida</option>
										<option value="GA">Georgia</option>
										<option value="HI">Hawaii</option>
										<option value="ID">Idaho</option>
										<option value="IL">Illinois</option>
										<option value="IN">Indiana</option>
										<option value="IA">Iowa</option>
										<option value="KS">Kansas</option>
										<option value="KY">Kentucky</option>
										<option value="LA">Louisiana</option>
										<option value="ME">Maine</option>
										<option value="MD">Maryland</option>
										<option value="MA">Massachusetts</option>
										<option value="MI">Michigan</option>
										<option value="MN">Minnesota</option>
										<option value="MS">Mississippi</option>
										<option value="MO">Missouri</option>
										<option value="MT">Montana</option>
										<option value="NE">Nebraska</option>
										<option value="NV">Nevada</option>
										<option value="NH">New Hampshire</option>
										<option value="NJ">New Jersey</option>
										<option value="NM">New Mexico</option>
										<option value="NY">New York</option>
										<option value="NC">North Carolina</option>
										<option value="ND">North Dakota</option>
										<option value="OH">Ohio</option>
										<option value="OK">Oklahoma</option>
										<option value="OR">Oregon</option>
										<option value="PA">Pennsylvania</option>
										<option value="RI">Rhode Island</option>
										<option value="SC">South Carolina</option>
										<option value="SD">South Dakota</option>
										<option value="TN">Tennessee</option>
										<option value="TX">Texas</option>
										<option value="UT">Utah</option>
										<option value="VT">Vermont</option>
										<option value="VA">Virginia</option>
										<option value="WA">Washington</option>
										<option value="WV">West Virginia</option>
										<option value="WI">Wisconsin</option>
										<option value="WY">Wyoming</option>
									</select>
								</div>
							</div>
							<div class="cp-box-5">
								<label class="cp-label">Notes</label>
								<textarea id="clientNotesInput" class="cp-field-2" placeholder="Add any additional notes..."></textarea>
							</div>						<div class="cp-box-2">
							<h3 class="cp-title-2">Family Details</h3>
							<div class="cp-box">
								<label class="cp-label">Details</label>
								<textarea id="familyDetailsInput" class="cp-field-2" placeholder="Add family details..."></textarea>
							</div>
						</div>						</form>
					</div>
					<div class="cp-box-3"></div>
					<div>
						<h3 class="cp-title">Employment Details</h3>
						<div class="type-suggestions cp-box">
							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Client Type</h4>
							<input type="text" id="clientTypeInput" list="clientTypeOptions" class="cp-field" autocomplete="off" />
							<div id="clientTypeSuggestions" class="type-suggestions-list"></div>
						</div>
						<div class="type-suggestions cp-box">
							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Current Employer</h4>
							<input type="text" id="currentRoleInput" class="cp-field" placeholder="Enter current employer" autocomplete="off" />
							<div id="currentEmployerSuggestions" class="type-suggestions-list"></div>
						</div>
				<div class="cp-box">							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Previous Employment</h4>
					<textarea id="previousEmploymentInput" class="cp-field-2" placeholder="Add previous employment details..."></textarea>
						</div>
						<div class="cp-box-2">
							<h3 class="cp-title-2">Past Projects/Interactions</h3>
							<div id="pastProjectsContainer" class="cp-row" style="display:flex;"></div>
							<button type="button" id="addPastProjectBtn" class="cp-btn-3">+ Add More</button>
						</div>
				</div>
			</div>
		</div>
	</div>

	<div id="editClientModal" aria-hidden="true">
		<div class="modal-shell">
			<div class="modal-header">
				<h2 class="cp-title-3">Client Detail</h2>
				<div class="modal-actions">
					<button type="button" id="cancelEditClientModal" class="cp-btn">Cancel</button>
					<button type="button" id="saveEditClientModal" class="cp-btn-2">Save</button>
				</div>
			</div>
			<div class="modal-body">
				<div class="cp-grid-2">
					<div>
						<h3 class="cp-title">Personal Detail</h3>
						<form id="editClientForm" class="cp-box-4" style="display:contents;">
							<input type="hidden" id="editClientId" />
							<div class="cp-grid">
								<div class="type-suggestions">
									<label class="cp-label">Client Name</label>
									<input type="text" id="editClientNameInput" class="cp-field" autocomplete="off" required />
									<div id="editClientNameSuggestions" class="type-suggestions-list"></div>
								</div>
								<div>
									<label class="cp-label">Client Number</label>
									<input type="text" id="editClientNumberInput" class="cp-field" />
								</div>
								<div></div>
							</div>
							<div class="cp-grid">
								<div>
									<label class="cp-label">Union Status</label>
									<select id="editUnionStatusInput" class="cp-field-3">
										<option value="">Select Status</option>
										<option value="Union">Union</option>
										<option value="Non-Union">Non-Union</option>
									</select>
								</div>
								<div></div>
								<div>
									<label class="cp-label">Client Phone</label>
									<input type="text" id="editContactPhoneInput" class="cp-field" />
								</div>
							</div>
							<div class="cp-grid">
								<div>
									<label class="cp-label">Client Email</label>
									<input type="email" id="editClientEmailInput" class="cp-field" />
								</div>
								<div>
									<label class="cp-label">Website</label>
									<input type="text" id="editWebsiteInput" class="cp-field" />
								</div>
								<div></div>
							</div>
							<div class="cp-grid-3">
								<div>
									<label class="cp-label">Client Address</label>
									<input type="text" id="editClientAddressInput" class="cp-field" />
								</div>
								<div>
									<label class="cp-label">City</label>
									<input type="text" id="editClientCityInput" class="cp-field" />
								</div>
								<div>
									<label class="cp-label">State</label>
									<select id="editClientStateInput" class="cp-field-3">
										<option value="">Select State</option>
										<option value="AL">Alabama</option>
										<option value="AK">Alaska</option>
										<option value="AZ">Arizona</option>
										<option value="AR">Arkansas</option>
										<option value="CA">California</option>
										<option value="CO">Colorado</option>
										<option value="CT">Connecticut</option>
										<option value="DE">Delaware</option>
										<option value="FL">Florida</option>
										<option value="GA">Georgia</option>
										<option value="HI">Hawaii</option>
										<option value="ID">Idaho</option>
										<option value="IL">Illinois</option>
										<option value="IN">Indiana</option>
										<option value="IA">Iowa</option>
										<option value="KS">Kansas</option>
										<option value="KY">Kentucky</option>
										<option value="LA">Louisiana</option>
										<option value="ME">Maine</option>
										<option value="MD">Maryland</option>
										<option value="MA">Massachusetts</option>
										<option value="MI">Michigan</option>
										<option value="MN">Minnesota</option>
										<option value="MS">Mississippi</option>
										<option value="MO">Missouri</option>
										<option value="MT">Montana</option>
										<option value="NE">Nebraska</option>
										<option value="NV">Nevada</option>
										<option value="NH">New Hampshire</option>
										<option value="NJ">New Jersey</option>
										<option value="NM">New Mexico</option>
										<option value="NY">New York</option>
										<option value="NC">North Carolina</option>
										<option value="ND">North Dakota</option>
										<option value="OH">Ohio</option>
										<option value="OK">Oklahoma</option>
										<option value="OR">Oregon</option>
										<option value="PA">Pennsylvania</option>
										<option value="RI">Rhode Island</option>
										<option value="SC">South Carolina</option>
										<option value="SD">South Dakota</option>
										<option value="TN">Tennessee</option>
										<option value="TX">Texas</option>
										<option value="UT">Utah</option>
										<option value="VT">Vermont</option>
										<option value="VA">Virginia</option>
										<option value="WA">Washington</option>
										<option value="WV">West Virginia</option>
										<option value="WI">Wisconsin</option>
										<option value="WY">Wyoming</option>
									</select>
								</div>
							</div>
							<div class="cp-box-5">
								<label class="cp-label">Notes</label>
								<textarea id="editClientNotesInput" class="cp-field-2" placeholder="Add any additional notes..."></textarea>
							</div>						<div class="cp-box-2">
							<h3 class="cp-title-2">Family Details</h3>
							<div class="cp-box">
								<label class="cp-label">Details</label>
								<textarea id="editFamilyDetailsInput" class="cp-field-2" placeholder="Add family details..."></textarea>
							</div>
						</div>						</form>
					</div>
					<div class="cp-box-3"></div>
					<div>
						<h3 class="cp-title">Employment Details</h3>
						<div class="type-suggestions cp-box">
							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Client Type</h4>
							<input type="text" id="editClientTypeInput" list="clientTypeOptions" class="cp-field" autocomplete="off" />
							<div id="editClientTypeSuggestions" class="type-suggestions-list"></div>
						</div>
						<div class="type-suggestions cp-box">
							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Current Employer</h4>
							<input type="text" id="editCurrentRoleInput" class="cp-field" placeholder="Enter current employer" autocomplete="off" />
							<div id="editCurrentEmployerSuggestions" class="type-suggestions-list"></div>
						</div>
				<div class="cp-box">							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Previous Employment</h4>
					<textarea id="editPreviousEmploymentInput" class="cp-field-2" placeholder="Add previous employment details..."></textarea>
						</div>
						<div class="cp-box-2">
							<h3 class="cp-title-2">Past Projects/Interactions</h3>
							<div id="editPastProjectsContainer" class="cp-row" style="display:flex;"></div>
							<button type="button" id="editAddPastProjectBtn" class="cp-btn-3">+ Add More</button>
						</div>
				</div>
			</div>
		</div>
	</div>

	<datalist id="clientTypeOptions">
		<?php foreach ($clientTypes as $type): ?>
			<option value="<?php echo htmlspecialchars((string)$type); ?>"></option>
		<?php endforeach; ?>
	</datalist>

	<div id="viewClientModal" aria-hidden="true">
		<div class="modal-shell">
			<div class="modal-header">
				<h2 class="cp-title-3" id="viewClientTitle">Client Details</h2>
				<div class="modal-actions">
					<button type="button" id="editViewClientModal" class="cp-btn-2">Edit</button>
					<button type="button" id="deleteViewClientModal" style="padding:8px 14px;background:#ef4444;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;">Delete</button>
					<button type="button" id="closeViewClientModal" class="cp-btn">Close</button>
				</div>
			</div>
			<div class="modal-body">
				<div style="max-width:1200px;margin:0 auto;">
					<div style="display:grid;grid-template-columns:1fr 1px 1fr;gap:24px;">
						<div>
							<h3 class="cp-title">Personal Detail</h3>
							<div class="cp-box">
								<label class="cp-label-2">Client Name</label>
								<p class="cp-note" id="viewClientName">-</p>
							</div>
							<div class="cp-grid">
								<div>
									<label class="cp-label-2">Client Type</label>
									<p class="cp-note" id="viewClientType">-</p>
								</div>
								<div>
									<label class="cp-label-2">Union Status</label>
									<p class="cp-note" id="viewUnionStatus">-</p>
								</div>
								<div>
									<label class="cp-label-2">Client Number</label>
									<p class="cp-note" id="viewClientNumber">-</p>
								</div>
							</div>
							<div class="cp-grid">
								<div>
									<label class="cp-label-2">Client Phone</label>
									<p class="cp-note" id="viewContactPhone">-</p>
								</div>
								<div>
									<label class="cp-label-2">Client Email</label>
									<p class="cp-note" id="viewClientEmail">-</p>
								</div>
								<div></div>
							</div>
							<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:16px;margin-bottom:16px;">
								<div>
									<label class="cp-label-2">Client Address</label>
									<p class="cp-note" id="viewClientAddress">-</p>
								</div>
								<div>
									<label class="cp-label-2">City</label>
									<p class="cp-note" id="viewClientCity">-</p>
								</div>
								<div>
									<label class="cp-label-2">State</label>
									<p class="cp-note" id="viewClientState">-</p>
								</div>
							</div>
							<div class="cp-box">
								<label class="cp-label-2">Website</label>
								<p class="cp-note" id="viewWebsite">-</p>
							</div>
							<div class="cp-box">
								<label class="cp-label-2">Notes</label>
								<p class="cp-note-2" id="viewClientNotes">-</p>
							</div>
							<div class="cp-box-2">
								<h3 class="cp-title-2">Family Details</h3>
								<p class="cp-note-2" id="viewFamilyDetails">-</p>
							</div>
						</div>
						<div class="cp-box-3"></div>
						<div>
							<h3 class="cp-title">Employment Details</h3>
							<div class="cp-box">
								<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 8px 0;">Current Employer</h4>
								<p class="cp-note" id="viewCurrentRole">-</p>
							</div>
							<div class="cp-box">
								<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 8px 0;">Previous Employment</h4>
								<p class="cp-note-2" id="viewPreviousEmployment">-</p>
							</div>
							<div class="cp-box-2">
								<h3 class="cp-title-2">Past Projects/Interactions</h3>
								<p class="cp-note-2" id="viewPastProjects">-</p>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

<?php
portal_end();
