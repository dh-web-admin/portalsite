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
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">Client Type</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">Client Name</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">Client Number</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">Union Status</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">Client Phone</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">Client Email</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">Address</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">City</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">State</th>
									<th style="padding:12px 14px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;border-bottom:1px solid #e2e8f0;">Website</th>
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
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['client_type'] ?? ''); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['client_name']); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['client_number'] ?? ''); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['union_status'] ?? ''); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['contact_phone'] ?? ''); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['client_email'] ?? ''); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['client_address'] ?? ''); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['city'] ?? ''); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['state'] ?? ''); ?></td>
										<td style="padding:12px 14px;color:#0f172a;"><?php echo htmlspecialchars($client['website'] ?? ''); ?></td>
									</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
					<!-- Client Profile content will go here -->
	<div id="clientToast" role="status" aria-live="polite">
		<span class="msg"></span>
		<button type="button" class="close" aria-label="Close">Close</button>
	</div>

	<div id="addClientModal" aria-hidden="true">
		<div class="modal-shell">
			<div class="modal-header">
				<h2 style="margin:0;font-size:18px;color:#0f172a;">Add Client</h2>
				<div class="modal-actions">
					<button type="button" id="cancelAddClientModal" style="padding:8px 14px;background:#fff;color:#374151;border:1px solid #e5e7eb;border-radius:8px;font-weight:600;cursor:pointer;">Cancel</button>
					<button type="button" id="saveAddClientModal" style="padding:8px 14px;background:#2563eb;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;">Save</button>
				</div>
			</div>
			<div class="modal-body">
				<div style="max-width:100%;display:grid;grid-template-columns:1fr 1px 1fr;gap:24px;">
					<div>
						<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;padding-bottom:8px;border-bottom:2px solid #e2e8f0;">Personal Detail</h3>
						<form id="addClientForm" style="display:contents;">
							<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:16px;">
								<div class="type-suggestions">
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Name</label>
									<input type="text" id="clientNameInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" autocomplete="off" required />
									<div id="clientNameSuggestions" class="type-suggestions-list"></div>
								</div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Number</label>
									<input type="text" id="clientNumberInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div></div>
							</div>
							<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:16px;">
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Union Status</label>
									<select id="unionStatusInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;background:#fff;">
										<option value="">Select Status</option>
										<option value="Union">Union</option>
										<option value="Non-Union">Non-Union</option>
									</select>
								</div>
								<div></div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Phone</label>
									<input type="text" id="contactPhoneInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
							</div>
							<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:16px;">
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Email</label>
									<input type="email" id="clientEmailInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Website</label>
									<input type="text" id="websiteInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div></div>
							</div>
							<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:16px;">
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Address</label>
									<input type="text" id="clientAddressInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">City</label>
									<input type="text" id="clientCityInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">State</label>
									<select id="clientStateInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;background:#fff;">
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
							<div style="margin-top:16px;">
								<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Notes</label>
								<textarea id="clientNotesInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;resize:vertical;min-height:100px;" placeholder="Add any additional notes..."></textarea>
							</div>						<div style="margin-top:24px;padding-top:16px;border-top:2px solid #e2e8f0;">
							<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;">Family Details</h3>
							<div style="margin-bottom:16px;">
								<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Details</label>
								<textarea id="familyDetailsInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;resize:vertical;min-height:100px;" placeholder="Add family details..."></textarea>
							</div>
						</div>						</form>
					</div>
					<div style="background:#e2e8f0;width:1px;height:100%;"></div>
					<div>
						<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;padding-bottom:8px;border-bottom:2px solid #e2e8f0;">Employment Details</h3>
						<div style="margin-bottom:16px;" class="type-suggestions">
							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Client Type</h4>
							<input type="text" id="clientTypeInput" list="clientTypeOptions" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" autocomplete="off" />
							<div id="clientTypeSuggestions" class="type-suggestions-list"></div>
						</div>
						<div style="margin-bottom:16px;" class="type-suggestions">
							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Current Employer</h4>
							<input type="text" id="currentRoleInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" placeholder="Enter current employer" autocomplete="off" />
							<div id="currentEmployerSuggestions" class="type-suggestions-list"></div>
						</div>
				<div style="margin-bottom:16px;">							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Previous Employment</h4>
					<textarea id="previousEmploymentInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;resize:vertical;min-height:100px;" placeholder="Add previous employment details..."></textarea>
						</div>
						<div style="margin-top:24px;padding-top:16px;border-top:2px solid #e2e8f0;">
							<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;">Past Projects/Interactions</h3>
							<div id="pastProjectsContainer" style="display:flex;flex-direction:column;gap:8px;margin-bottom:12px;"></div>
							<button type="button" id="addPastProjectBtn" style="align-self:flex-start;padding:8px 12px;background:#fff;border:1px solid #cbd5e1;border-radius:8px;font-weight:600;cursor:pointer;">+ Add More</button>
						</div>
				</div>
			</div>
		</div>
	</div>

	<div id="editClientModal" aria-hidden="true">
		<div class="modal-shell">
			<div class="modal-header">
				<h2 style="margin:0;font-size:18px;color:#0f172a;">Client Detail</h2>
				<div class="modal-actions">
					<button type="button" id="cancelEditClientModal" style="padding:8px 14px;background:#fff;color:#374151;border:1px solid #e5e7eb;border-radius:8px;font-weight:600;cursor:pointer;">Cancel</button>
					<button type="button" id="saveEditClientModal" style="padding:8px 14px;background:#2563eb;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;">Save</button>
				</div>
			</div>
			<div class="modal-body">
				<div style="max-width:100%;display:grid;grid-template-columns:1fr 1px 1fr;gap:24px;">
					<div>
						<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;padding-bottom:8px;border-bottom:2px solid #e2e8f0;">Personal Detail</h3>
						<form id="editClientForm" style="display:contents;">
							<input type="hidden" id="editClientId" />
							<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:16px;">
								<div class="type-suggestions">
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Name</label>
									<input type="text" id="editClientNameInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" autocomplete="off" required />
									<div id="editClientNameSuggestions" class="type-suggestions-list"></div>
								</div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Number</label>
									<input type="text" id="editClientNumberInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div></div>
							</div>
							<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:16px;">
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Union Status</label>
									<select id="editUnionStatusInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;background:#fff;">
										<option value="">Select Status</option>
										<option value="Union">Union</option>
										<option value="Non-Union">Non-Union</option>
									</select>
								</div>
								<div></div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Phone</label>
									<input type="text" id="editContactPhoneInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
							</div>
							<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:16px;">
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Email</label>
									<input type="email" id="editClientEmailInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Website</label>
									<input type="text" id="editWebsiteInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div></div>
							</div>
							<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:16px;">
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Client Address</label>
									<input type="text" id="editClientAddressInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">City</label>
									<input type="text" id="editClientCityInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" />
								</div>
								<div>
									<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">State</label>
									<select id="editClientStateInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;background:#fff;">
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
							<div style="margin-top:16px;">
								<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Notes</label>
								<textarea id="editClientNotesInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;resize:vertical;min-height:100px;" placeholder="Add any additional notes..."></textarea>
							</div>						<div style="margin-top:24px;padding-top:16px;border-top:2px solid #e2e8f0;">
							<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;">Family Details</h3>
							<div style="margin-bottom:16px;">
								<label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;">Details</label>
								<textarea id="editFamilyDetailsInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;resize:vertical;min-height:100px;" placeholder="Add family details..."></textarea>
							</div>
						</div>						</form>
					</div>
					<div style="background:#e2e8f0;width:1px;height:100%;"></div>
					<div>
						<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;padding-bottom:8px;border-bottom:2px solid #e2e8f0;">Employment Details</h3>
						<div style="margin-bottom:16px;" class="type-suggestions">
							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Client Type</h4>
							<input type="text" id="editClientTypeInput" list="clientTypeOptions" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" autocomplete="off" />
							<div id="editClientTypeSuggestions" class="type-suggestions-list"></div>
						</div>
						<div style="margin-bottom:16px;" class="type-suggestions">
							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Current Employer</h4>
							<input type="text" id="editCurrentRoleInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" placeholder="Enter current employer" autocomplete="off" />
							<div id="editCurrentEmployerSuggestions" class="type-suggestions-list"></div>
						</div>
				<div style="margin-bottom:16px;">							<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 12px 0;">Previous Employment</h4>
					<textarea id="editPreviousEmploymentInput" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;resize:vertical;min-height:100px;" placeholder="Add previous employment details..."></textarea>
						</div>
						<div style="margin-top:24px;padding-top:16px;border-top:2px solid #e2e8f0;">
							<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;">Past Projects/Interactions</h3>
							<div id="editPastProjectsContainer" style="display:flex;flex-direction:column;gap:8px;margin-bottom:12px;"></div>
							<button type="button" id="editAddPastProjectBtn" style="align-self:flex-start;padding:8px 12px;background:#fff;border:1px solid #cbd5e1;border-radius:8px;font-weight:600;cursor:pointer;">+ Add More</button>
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
				<h2 style="margin:0;font-size:18px;color:#0f172a;" id="viewClientTitle">Client Details</h2>
				<div class="modal-actions">
					<button type="button" id="editViewClientModal" style="padding:8px 14px;background:#2563eb;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;">Edit</button>
					<button type="button" id="deleteViewClientModal" style="padding:8px 14px;background:#ef4444;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;">Delete</button>
					<button type="button" id="closeViewClientModal" style="padding:8px 14px;background:#fff;color:#374151;border:1px solid #e5e7eb;border-radius:8px;font-weight:600;cursor:pointer;">Close</button>
				</div>
			</div>
			<div class="modal-body">
				<div style="max-width:1200px;margin:0 auto;">
					<div style="display:grid;grid-template-columns:1fr 1px 1fr;gap:24px;">
						<div>
							<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;padding-bottom:8px;border-bottom:2px solid #e2e8f0;">Personal Detail</h3>
							<div style="margin-bottom:16px;">
								<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Client Name</label>
								<p style="margin:0;color:#0f172a;font-size:14px;" id="viewClientName">-</p>
							</div>
							<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:16px;">
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Client Type</label>
									<p style="margin:0;color:#0f172a;font-size:14px;" id="viewClientType">-</p>
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Union Status</label>
									<p style="margin:0;color:#0f172a;font-size:14px;" id="viewUnionStatus">-</p>
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Client Number</label>
									<p style="margin:0;color:#0f172a;font-size:14px;" id="viewClientNumber">-</p>
								</div>
							</div>
							<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:16px;">
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Client Phone</label>
									<p style="margin:0;color:#0f172a;font-size:14px;" id="viewContactPhone">-</p>
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Client Email</label>
									<p style="margin:0;color:#0f172a;font-size:14px;" id="viewClientEmail">-</p>
								</div>
								<div></div>
							</div>
							<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:16px;margin-bottom:16px;">
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Client Address</label>
									<p style="margin:0;color:#0f172a;font-size:14px;" id="viewClientAddress">-</p>
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">City</label>
									<p style="margin:0;color:#0f172a;font-size:14px;" id="viewClientCity">-</p>
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">State</label>
									<p style="margin:0;color:#0f172a;font-size:14px;" id="viewClientState">-</p>
								</div>
							</div>
							<div style="margin-bottom:16px;">
								<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Website</label>
								<p style="margin:0;color:#0f172a;font-size:14px;" id="viewWebsite">-</p>
							</div>
							<div style="margin-bottom:16px;">
								<label style="display:block;font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;">Notes</label>
								<p style="margin:0;color:#0f172a;font-size:14px;white-space:pre-wrap;" id="viewClientNotes">-</p>
							</div>
							<div style="margin-top:24px;padding-top:16px;border-top:2px solid #e2e8f0;">
								<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;">Family Details</h3>
								<p style="margin:0;color:#0f172a;font-size:14px;white-space:pre-wrap;" id="viewFamilyDetails">-</p>
							</div>
						</div>
						<div style="background:#e2e8f0;width:1px;height:100%;"></div>
						<div>
							<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;padding-bottom:8px;border-bottom:2px solid #e2e8f0;">Employment Details</h3>
							<div style="margin-bottom:16px;">
								<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 8px 0;">Current Employer</h4>
								<p style="margin:0;color:#0f172a;font-size:14px;" id="viewCurrentRole">-</p>
							</div>
							<div style="margin-bottom:16px;">
								<h4 style="font-size:14px;font-weight:600;color:#64748b;margin:0 0 8px 0;">Previous Employment</h4>
								<p style="margin:0;color:#0f172a;font-size:14px;white-space:pre-wrap;" id="viewPreviousEmployment">-</p>
							</div>
							<div style="margin-top:24px;padding-top:16px;border-top:2px solid #e2e8f0;">
								<h3 style="font-size:16px;font-weight:600;color:#0f172a;margin:0 0 16px 0;">Past Projects/Interactions</h3>
								<p style="margin:0;color:#0f172a;font-size:14px;white-space:pre-wrap;" id="viewPastProjects">-</p>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

<?php
portal_end();
