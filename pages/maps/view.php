<?php
/**
 * Maps — supplier map with Leaflet markers, clustering, and detail modals.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

$canEditMaps = can_edit_page('maps');

portal_start(__DIR__, [
    'title' => 'Maps',
    'head'  => <<<'HTML'
  <!-- Leaflet CSS -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
        crossorigin="" />
  <!-- MarkerCluster CSS -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
  <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />
HTML,
]);
?>
          <!-- Map Selection Ribbon -->
          <div class="map-ribbon" id="mapRibbon">
            <!-- Buttons will be dynamically loaded -->
          </div>
           <!-- Add Supplier Button, Details Box, Filters, and Supplier Dropdown -->
          <div style="margin-bottom: 12px; margin-top: 12px; display: flex; gap: 14px; align-items: flex-start; flex-shrink: 0;">
            <?php if ($canEditMaps): ?>
            <button id="addSupplierBtn" class="btn btn-primary btn-slim">+ Add Supplier</button>
            <?php endif; ?>
            <div class="supplier-details-stack">
              <div id="supplierDetailsBox" class="supplier-details-container">
                <div class="supplier-details-placeholder">Supplier Details</div>
              </div>
              <div id="supplierActionsBar" class="supplier-actions-bar" style="display:flex; justify-content:flex-start; gap:8px; padding:8px 0; width:100%;">
              </div>
            </div>
            
            <!-- Supplier Count -->
            <div class="map-wrap">
              <div id="supplierCount" style="display:flex; align-items:center; padding:6px 12px; border:1px solid #e2e8f0; border-radius:6px; background:#667eea; color:#fff; box-shadow:0 1px 2px rgba(0,0,0,0.05); font-size:11px; font-weight:600; white-space:nowrap; cursor:pointer;">
                <span id="supplierCountNumber">0</span>
                <span style="margin-left:4px;">Suppliers</span>
              </div>
              <div id="supplierCountList" style="display:none; position:absolute; right:0; top:calc(100% + 6px); width:360px; max-height:360px; overflow:auto; background:#fff; border:1px solid #e2e8f0; border-radius:6px; box-shadow:0 8px 24px rgba(2,6,23,0.12); z-index:1200; padding:8px; font-size:13px;">
                <!-- populated dynamically -->
                <div style="color:#64748b; font-size:12px;">Loading...</div>
              </div>
            </div>
            
            <!-- Filters Bar -->
            <div id="filtersBar" style="display:flex; align-items:center; gap:8px; padding:6px; border:1px solid #e2e8f0; border-radius:6px; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,0.05);">
              <span style="font-size:11px; color:#64748b; font-weight:600;">Filter:</span>
              <input id="filterName" type="text" placeholder="Supplier Name" class="map-field-2" />
              <input id="filterMaterial" type="text" placeholder="Material" class="map-field-2" />
              <input id="filterCity" type="text" placeholder="City" style="width:110px; padding:5px 8px; border:1px solid #cbd5e1; border-radius:4px; font-size:11px; color:#334155;" />
              <input id="filterState" type="text" placeholder="State" style="width:80px; padding:5px 8px; border:1px solid #cbd5e1; border-radius:4px; font-size:11px; color:#334155;" />
              <div style="display:flex; flex-direction:column; gap:4px; min-width:260px; padding:4px 8px; border:1px solid #e2e8f0; border-radius:6px; background:#f8fafc;">
                <input id="locationSearchInput" type="text" placeholder="Find suppliers near your job site" style="width:100%; padding:5px 8px; border:1px solid #cbd5e1; border-radius:4px; font-size:11px; color:#334155;" />
                <div style="display:flex; align-items:center; gap:8px;">
                  <input id="locationRadius" type="range" min="1" max="100" value="25" style="flex:1;" />
                  <span id="locationRadiusValue" style="font-size:11px; color:#64748b; white-space:nowrap;">25 mi</span>
                </div>
              </div>
              <button id="clearFiltersBtn" class="btn" title="Clear filters" style="padding:5px 8px; font-size:11px;">Clear</button>
            </div>

            <?php if ($canEditMaps): ?>
            <div style="margin-left:auto; display:flex; gap:8px; align-items:center;">
              <button id="topAddServiceBtn" class="btn btn-primary btn-slim">+ Add Service</button>
              <button id="topEditServiceBtn" class="btn btn-slim" style="background:#3b82f6;color:#fff;border:none;box-shadow:0 2px 6px rgba(59,130,246,0.18);">Edit Service</button>
            </div>
            <?php endif; ?>

          </div>
          
          <!-- Map and Legend Wrapper -->
          <div style="display: flex; gap: 12px; flex: 1; min-height: 0; margin-bottom: 20px;">
            <!-- Map Container -->
            <div id="map" style="flex: 1; min-height: 0; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); border-bottom: 2px solid #cbd5e1;"></div>
            
            <!-- Legend Box -->
            <div id="supplierLegend" style="width: 280px; background: #e8e8e8; border-radius: 8px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.12);">
              <div style="padding: 14px 16px; font-weight: 600; color: #1e293b; font-size: 13px;">
                Supplier Legend
              </div>
              <div id="supplierLegendContent" style="flex: 1; overflow-y: auto; padding: 10px 14px; font-size: 12px; color: #334155;">
                <div style="padding: 8px; color: #94a3b8; text-align: center;">No suppliers loaded</div>
              </div>
            </div>
          </div>

  <!-- Modern Color Picker Styles -->
  
  <!-- Add Supplier Modal -->
  <div id="addSupplierModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);backdrop-filter: blur(6px);-webkit-backdrop-filter: blur(6px);align-items:center;justify-content:center;z-index:4000;padding:20px;overflow-y:auto;">
    <div class="map-dialog">
      <div style="display:flex;justify-content:space-between;align-items:center;margin:0 0 20px 0;">
        <div style="font-size:20px;color:#1e293b;font-weight:700;">Add New Supplier</div>
        <div style="display:flex;align-items:center;gap:12px;">
          <div style="font-size:13px;color:#475569;font-weight:600;">Service: <span id="addSupplierServiceName" style="font-weight:700;color:#0f172a;">—</span></div>
          <div id="addLinkedBadge" style="display:none;margin-left:12px; background:#eef2ff;color:#0f172a;padding:6px 10px;border-radius:8px;font-weight:600;font-size:13px;">
            Linked: <span id="addLinkedClientName"></span>
            <button id="clearAddLinked" type="button" style="margin-left:10px;background:transparent;border:none;color:#2563eb;cursor:pointer;font-weight:700;">×</button>
          </div>
          <div class="map-row-2">
            <button type="button" id="addSupplierColorBtn" title="Set color for all suppliers with this name" class="map-btn-2" style="display:inline-flex;">
              <span id="addSupplierColorSwatch" class="map-swatch" style="display:block;"></span>
            </button>
            <input type="color" id="addSupplierColorInput" style="display:none;" />
            <!-- Modern color popover (Add) -->
            <div id="addColorPopover" class="color-popover">
              <div class="swatches" id="addPickerSwatches"></div>
              <div class="row"><div class="preview" id="addPickerPreview"></div><input type="text" id="addPickerHex" placeholder="#RRGGBB" /></div>
              <div class="row" style="flex-direction:column; align-items:stretch; gap:8px;">
                <input type="range" min="0" max="360" value="210" id="addPickerHue" />
                <input class="sat" type="range" min="0" max="100" value="100" id="addPickerSat" />
                <input class="light" type="range" min="0" max="100" value="50" id="addPickerLight" />
              </div>
              <div class="actions">
                <button type="button" class="btn" data-role="close">Cancel</button>
                <button type="button" class="btn primary" data-role="apply">Apply</button>
              </div>
            </div>
          </div>
        </div>
      </div>
      <form id="addSupplierForm" class="map-grid-2" style="display:grid;">
        <div class="map-wrap">
          <div class="map-grid">
            <div class="map-wrap">
              <label class="map-label">Name *</label>
              <input type="text" name="name" id="addSupplierName" required autocomplete="off" class="autocomplete-input map-field" data-field="name" />
              <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
            </div>
            <div class="map-wrap">
              <label class="map-label">Location Name</label>
              <input type="text" name="location_name" id="addSupplierLocationName" autocomplete="off" class="autocomplete-input map-field" data-field="location_name" />
              <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
            </div>
          </div>
          <input type="hidden" name="color" id="addSupplierColor" />
          <input type="hidden" name="linked_client_id" id="addLinkedClientId" />
        </div>
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">Material</label>
            <input type="text" name="material" autocomplete="off" class="autocomplete-input map-field" data-field="material" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">Location Type</label>
            <input type="text" name="location_type" autocomplete="off" class="autocomplete-input map-field" data-field="location_type" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>
        <!-- Third row: Supply Method + Location Phone Number -->
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">Supply Method</label>
            <input type="text" name="supply_method" autocomplete="off" class="autocomplete-input map-field" data-field="supply_method" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">Location Phone Number</label>
            <input type="tel" name="location_phone" autocomplete="off" class="autocomplete-input map-field" data-field="location_phone" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>

        <!-- Fourth row: Sales Contact Name (full width) -->
        <div class="map-wrap">
          <label class="map-label">Sales Contact Name</label>
          <input type="text" name="sales_contact" autocomplete="off" class="autocomplete-input map-field" data-field="sales_contact" />
          <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
        </div>

        <!-- Next row: Sales Contact Number + Email -->
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">Sales Contact Number</label>
            <input type="tel" name="contact_number" autocomplete="off" class="autocomplete-input map-field" data-field="contact_number" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">Email</label>
            <input type="email" name="email" autocomplete="off" class="autocomplete-input map-field" data-field="email" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>
        <div class="map-wrap">
          <label class="map-label">Address</label>
          <input type="text" name="address" autocomplete="off" class="autocomplete-input map-field" data-field="address" />
          <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
        </div>
        <div>
          <label class="map-label">Coordinates * <span class="map-text">(format: lat, lng)</span></label>
          <input type="text" id="addSupplierCoordinates" placeholder="e.g. 41.0998, -80.6495" class="map-field" />
          <div id="addSupplierCoordError" class="coord-error" aria-live="polite" style="display:none;margin-top:6px;color:#ef4444;font-size:12px;"></div>
          <!-- Hidden fields populated from combined coordinates before submit -->
          <input type="hidden" name="latitude" id="addSupplierLatitude" />
          <input type="hidden" name="longitude" id="addSupplierLongitude" />
        </div>
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">City</label>
            <input type="text" name="city" autocomplete="off" class="autocomplete-input map-field" data-field="city" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">State</label>
            <input type="text" name="state" autocomplete="off" class="autocomplete-input map-field" data-field="state" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>
        <div>
          <label class="map-label">Notes</label>
          <textarea name="notes" rows="3" class="map-field-3"></textarea>
        </div>
        <div class="map-row">
          <button type="button" id="cancelSupplierBtn" class="btn map-btn">Cancel</button>
          <button type="submit" class="btn btn-primary map-btn">Add Supplier</button>
        </div>
      </form>
    </div>
  </div>
  
  <!-- Edit Supplier Modal -->
  <div id="editSupplierModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);backdrop-filter: blur(6px);-webkit-backdrop-filter: blur(6px);align-items:center;justify-content:center;z-index:4000;padding:20px;overflow-y:auto;">
    <div class="map-dialog">
      <div style="display:flex;align-items:center;justify-content:space-between;margin:0 0 20px 0;">
        <h3 style="margin:0;font-size:20px;color:#1e293b;">Edit Supplier</h3>
        <div class="map-row-2">
          <!-- Color picker icon: clicking the swatch will open the native color picker -->
          <button type="button" id="editSupplierColorBtn" title="Set color for all suppliers with this name" class="map-btn-2" style="display:inline-flex;">
            <span id="editSupplierColorSwatch" class="map-swatch" style="display:block;"></span>
          </button>
          <input type="color" id="editSupplierColorInput" style="display:none;" />
          <!-- Modern color popover (Edit) -->
          <div id="editColorPopover" class="color-popover">
            <div class="swatches" id="editPickerSwatches"></div>
            <div class="row"><div class="preview" id="editPickerPreview"></div><input type="text" id="editPickerHex" placeholder="#RRGGBB" /></div>
            <div class="row" style="flex-direction:column; align-items:stretch; gap:8px;">
              <input type="range" min="0" max="360" value="210" id="editPickerHue" />
              <input class="sat" type="range" min="0" max="100" value="100" id="editPickerSat" />
              <input class="light" type="range" min="0" max="100" value="50" id="editPickerLight" />
            </div>
            <div class="actions">
              <button type="button" class="btn" data-role="close">Cancel</button>
              <button type="button" class="btn primary" data-role="apply">Apply</button>
            </div>
          </div>
        </div>
      </div>
      <form id="editSupplierForm" class="map-grid-2" style="display:grid;">
        <input type="hidden" name="id" id="editSupplierId" />
        <input type="hidden" name="color" id="editSupplierColor" />
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">Name *</label>
            <input type="text" name="name" id="editSupplierName" required autocomplete="off" class="autocomplete-input map-field" data-field="name" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">Location Name</label>
            <input type="text" name="location_name" id="editSupplierLocationName" autocomplete="off" class="autocomplete-input map-field" data-field="location_name" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">Material</label>
            <input type="text" name="material" id="editSupplierMaterial" autocomplete="off" class="autocomplete-input map-field" data-field="material" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">Location Type</label>
            <input type="text" name="location_type" id="editSupplierLocationType" autocomplete="off" class="autocomplete-input map-field" data-field="location_type" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>
        <!-- Third row: Supply Method + Location Phone Number -->
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">Supply Method</label>
            <input type="text" name="supply_method" id="editSupplierSupplyMethod" autocomplete="off" class="autocomplete-input map-field" data-field="supply_method" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">Location Phone Number</label>
            <input type="tel" name="location_phone" id="editSupplierLocationPhone" autocomplete="off" class="autocomplete-input map-field" data-field="location_phone" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>

        <!-- Fourth row: Sales Contact Name (full width) -->
        <div class="map-wrap">
          <label class="map-label">Sales Contact Name</label>
          <input type="text" name="sales_contact" id="editSupplierSalesContact" autocomplete="off" class="autocomplete-input map-field" data-field="sales_contact" />
          <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
        </div>

        <!-- Next row: Sales Contact Number + Email -->
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">Sales Contact Number</label>
            <input type="tel" name="contact_number" id="editSupplierContactNumber" autocomplete="off" class="autocomplete-input map-field" data-field="contact_number" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">Email</label>
            <input type="email" name="email" id="editSupplierEmail" autocomplete="off" class="autocomplete-input map-field" data-field="email" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>
        <div class="map-wrap">
          <label class="map-label">Address</label>
          <input type="text" name="address" id="editSupplierAddress" autocomplete="off" class="autocomplete-input map-field" data-field="address" />
          <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
        </div>
        <div>
          <label class="map-label">Coordinates * <span class="map-text">(format: lat, lng)</span></label>
          <input type="text" id="editSupplierCoordinates" placeholder="e.g. 41.0998, -80.6495" class="map-field" />
          <div id="editSupplierCoordError" class="coord-error" aria-live="polite" style="display:none;margin-top:6px;color:#ef4444;font-size:12px;"></div>
          <input type="hidden" name="latitude" id="editSupplierLatitude" />
          <input type="hidden" name="longitude" id="editSupplierLongitude" />
        </div>
        <div class="map-grid">
          <div class="map-wrap">
            <label class="map-label">City</label>
            <input type="text" name="city" id="editSupplierCity" autocomplete="off" class="autocomplete-input map-field" data-field="city" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
          <div class="map-wrap">
            <label class="map-label">State</label>
            <input type="text" name="state" id="editSupplierState" autocomplete="off" class="autocomplete-input map-field" data-field="state" />
            <div class="autocomplete-dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #cbd5e1;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);z-index:1000;"></div>
          </div>
        </div>
        <input type="hidden" name="service" id="editSupplierService" />
        <div>
          <label class="map-label">Notes</label>
          <textarea name="notes" id="editSupplierNotes" rows="3" class="map-field-3"></textarea>
        </div>
        <div class="map-row">
          <button type="button" id="cancelEditBtn" class="btn map-btn">Cancel</button>
          <button type="submit" class="btn btn-primary map-btn">Save Changes</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Add Service Modal -->
  <div id="addServiceModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);backdrop-filter: blur(6px);-webkit-backdrop-filter: blur(6px);align-items:center;justify-content:center;z-index:4000;padding:20px;overflow-y:auto;">
    <div class="map-dialog-2">
      <h3 class="map-title">Add Service</h3>
      <form id="addServiceForm" class="map-grid-3" style="display:grid;">
        <div>
          <label class="map-label">Service Name *</label>
          <input type="text" id="addServiceName" required class="map-field" />
        </div>
        <div class="map-row">
          <button type="button" id="cancelAddServiceBtn" class="btn map-btn">Cancel</button>
          <button type="submit" id="confirmAddServiceBtn" class="btn btn-primary map-btn">Add</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Edit Service Modal -->
  <div id="editServiceModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,0.35);backdrop-filter: blur(6px);-webkit-backdrop-filter: blur(6px);align-items:center;justify-content:center;z-index:4000;padding:20px;overflow-y:auto;">
    <div class="map-dialog-2">
      <h3 class="map-title">Edit Service</h3>
      <form id="editServiceForm" class="map-grid-3" style="display:grid;">
        <input type="hidden" id="editServiceOldName" />
        <div>
          <label class="map-label">Service Name *</label>
          <input type="text" id="editServiceNewName" required class="map-field" />
        </div>
        <div class="map-row">
          <button type="button" id="deleteServiceBtn" class="btn btn-danger" style="padding:10px 20px;background:#ef4444;border-color:#ef4444;color:#fff;">Delete</button>
          <button type="button" id="cancelEditServiceBtn" class="btn map-btn">Cancel</button>
          <button type="submit" id="confirmEditServiceBtn" class="btn btn-primary map-btn">Save</button>
        </div>
      </form>
    </div>
  </div>
  
  <!-- Leaflet JavaScript -->
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
          integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
          crossorigin=""></script>
  <!-- MarkerCluster JS -->
  <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<?php
portal_end();
