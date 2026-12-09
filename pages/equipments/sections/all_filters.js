/**
 * All Filters — per-equipment filter cards, add/edit filter modals, and the
 * whole-fleet print/CSV export.
 */
// Saved values are shown as text, never as markup.
function esc(v) {
    return v == null ? '' : String(v).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

// Print and Download CSV for ALL filters (all equipment)
document.addEventListener('DOMContentLoaded', function() {
    var printBtn = document.getElementById('printTableBtn');
    var downloadBtn = document.getElementById('downloadCsvBtn');
    var equipmentList = document.querySelectorAll('.equipment-list-btn');

    function fetchAllEquipmentFilters(callback) {
        var allData = [];
        var pending = equipmentList.length;
        if (pending === 0) return callback([]);
        equipmentList.forEach(function(btn) {
            var eqid = btn.getAttribute('data-eqid');
            var label = btn.getAttribute('data-label');
            fetch('../api/fetch_equipment_filters.php?equipment_id=' + encodeURIComponent(eqid))
                .then(response => response.json())
                .then(data => {
                    allData.push({ label: label, filters: data });
                })
                .finally(function() {
                    pending--;
                    if (pending === 0) callback(allData);
                });
        });
    }

    if (printBtn) {
        printBtn.addEventListener('click', function() {
            fetchAllEquipmentFilters(function(allData) {
                var printWindow = window.open('', '', 'height=700,width=1000');
                printWindow.document.write('<html><head><title>Print Filters Cheat Sheet</title>');
                printWindow.document.write('<link rel="stylesheet" href="../../../assets/css/base.css" />');
                printWindow.document.write('<style>body{font-family:sans-serif;} table{border-collapse:collapse;width:100%;margin-bottom:32px;} th,td{border:1px solid #eee;padding:8px 12px;text-align:left;} th{background:#f3f4f6;} .equip-header{font-weight:bold;background:#e0e7ff;font-size:1.1em;}</style>');
                printWindow.document.write('</head><body >');
                printWindow.document.write('<h2>All Filters Cheat Sheet</h2>');
                printWindow.document.write('<table>');
                printWindow.document.write('<thead><tr><th>Equipment</th><th>Filter Name</th><th>Date</th><th>Hours</th><th>Part Number</th><th>Make</th></tr></thead><tbody>');
                allData.forEach(function(equip) {
                    // Equipment header row
                    printWindow.document.write('<tr class="equip-header"><td colspan="6">' + esc(equip.label) + '</td></tr>');
                    if (equip.filters && equip.filters.length > 0) {
                        equip.filters.forEach(function(row) {
                            printWindow.document.write('<tr>');
                            printWindow.document.write('<td></td>');
                            printWindow.document.write('<td>' + (esc(row.filter_name) || '') + '</td>');
                            printWindow.document.write('<td>' + (esc(row.filter_date) || '') + '</td>');
                            printWindow.document.write('<td>' + (esc(row.hours) || '') + '</td>');
                            printWindow.document.write('<td>' + (esc(row.part_number) || '') + '</td>');
                            printWindow.document.write('<td>' + (esc(row.make) || '') + '</td>');
                            printWindow.document.write('</tr>');
                        });
                    } else {
                        printWindow.document.write('<tr><td colspan="6" style="color:#888;font-style:italic;">No filters available for this equipment.</td></tr>');
                    }
                });
                printWindow.document.write('</tbody></table>');
                printWindow.document.write('</body></html>');
                printWindow.document.close();
                printWindow.focus();
                setTimeout(function(){ printWindow.print(); printWindow.close(); }, 400);
            });
        });
    }
    if (downloadBtn) {
        downloadBtn.addEventListener('click', function() {
            fetchAllEquipmentFilters(function(allData) {
                var csvRows = [];
                csvRows.push(['Equipment','Filter Name','Date','Hours','Part Number','Make']);
                allData.forEach(function(equip) {
                    // Equipment header row
                    csvRows.push([equip.label, '', '', '', '', '']);
                    if (equip.filters && equip.filters.length > 0) {
                        equip.filters.forEach(function(row) {
                            csvRows.push([
                                '',
                                row.filter_name || '',
                                row.filter_date || '',
                                row.hours || '',
                                row.part_number || '',
                                row.make || ''
                            ]);
                        });
                    } else {
                        csvRows.push(['', '', '', '', '', '']);
                    }
                });
                var csvContent = csvRows.map(e => e.map(v => '"'+String(v).replace(/"/g,'""')+'"').join(",")).join("\n");
                var blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                var link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = 'filters_cheat_sheet.csv';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            });
        });
    }
});

// Add Filter Modal logic
document.addEventListener('DOMContentLoaded', function() {
    var addBtn = document.getElementById('addFilterBtn');
    var modal = document.getElementById('addFilterModal');
    var cancelBtn = document.getElementById('cancelAddFilterBtn');
    var form = document.getElementById('addFilterForm');
    if (addBtn && modal && cancelBtn && form) {
        addBtn.addEventListener('click', function() {
            modal.style.display = 'flex';
        });
        cancelBtn.addEventListener('click', function() {
            modal.style.display = 'none';
            form.reset();
        });
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                modal.style.display = 'none';
                form.reset();
            }
        });
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var selectedBtn = document.querySelector('.equipment-list-btn.selected');
            var equipment_id = selectedBtn ? selectedBtn.getAttribute('data-eqid') : null;
            if (!equipment_id) {
                alert('Please select an equipment first.');
                return;
            }
            var formData = new FormData(form);
            formData.append('equipment_id', equipment_id);
            fetch('../api/add_filter_info.php', {
                method: 'POST',
                body: formData
            })
            .then(resp => resp.json())
            .then(data => {
                if (data.success) {
                    alert('Filter saved successfully!');
                    modal.style.display = 'none';
                    form.reset();
                    // Refresh the current equipment view
                    if (selectedBtn) {
                        selectedBtn.click();
                    }
                } else {
                    alert('Error saving filter: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(() => {
                alert('Network error.');
            });
        });
    }
});

// Edit Filter Modal logic
document.addEventListener('DOMContentLoaded', function() {
    var editModal = document.getElementById('editFilterModal');
    var cancelEditBtn = document.getElementById('cancelEditFilterBtn');
    var editForm = document.getElementById('editFilterForm');
    var editFilterNameBtn = document.getElementById('editFilterNameBtn');
    var filterNameEditDiv = document.getElementById('filterNameEditDiv');
    var editModalFilterName = document.getElementById('editModalFilterName');

    if (editFilterNameBtn && filterNameEditDiv) {
        editFilterNameBtn.addEventListener('click', function() {
            if (filterNameEditDiv.style.display === 'none') {
                filterNameEditDiv.style.display = 'block';
            } else {
                filterNameEditDiv.style.display = 'none';
            }
        });
    }

    if (editModal && cancelEditBtn && editForm) {
        cancelEditBtn.addEventListener('click', function() {
            editModal.style.display = 'none';
            editForm.reset();
            filterNameEditDiv.style.display = 'none';
        });
        editModal.addEventListener('click', function(e) {
            if (e.target === editModal) {
                editModal.style.display = 'none';
                editForm.reset();
                filterNameEditDiv.style.display = 'none';
            }
        });
        editForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var formData = new FormData(editForm);
            fetch('../api/update_filter_info.php', {
                method: 'POST',
                body: formData
            })
            .then(resp => resp.json())
            .then(data => {
                if (data.success) {
                    alert('Filter updated successfully!');
                    editModal.style.display = 'none';
                    editForm.reset();
                    filterNameEditDiv.style.display = 'none';
                    // Refresh filter list for selected equipment
                    var selectedBtn = document.querySelector('.equipment-list-btn.selected');
                    if (selectedBtn) {
                        selectedBtn.click();
                    }
                } else {
                    alert('Error updating filter: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(() => {
                alert('Network error.');
            });
        });
    }
});

// Highlight selected equipment and load details
document.querySelectorAll('.equipment-list-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.equipment-list-btn').forEach(function(b) {
            b.classList.remove('selected');
            b.style.background = '#fff';
            b.style.color = '#374151';
            b.style.fontWeight = '500';
        });
        btn.classList.add('selected');
        btn.style.background = '#e5e7eb';
        btn.style.color = '#374151';
        btn.style.fontWeight = '700';

        var eqid = btn.getAttribute('data-eqid');
        var label = btn.getAttribute('data-label');

        document.getElementById('equipmentDetailsPlaceholder').style.display = 'none';

        // AJAX fetch filters info for this equipment
        fetch('../api/fetch_equipment_filters.php?equipment_id=' + encodeURIComponent(eqid))
            .then(response => response.json())
            .then(data => {
                let tableHtml = '<div style="font-size:1.1rem;color:#374151;margin-bottom:18px;font-weight:600;">' + esc(label) + '</div>';
                tableHtml += '<div style="max-height:70vh;overflow-y:auto;padding-right:8px;">';
                // Always show 4 per row, compact cards
                if (data && data.length > 0) {
                    tableHtml += '<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:14px;">';
                    data.forEach(row => {
                        tableHtml += '<div class="filter-card" ' +
                            'data-filter_id="' + (esc(row.filter_id) || '') + '" ' +
                            'data-filter_name="' + (esc(row.filter_name) || 'Filter') + '" ' +
                            'data-filter_date="' + (esc(row.filter_date) || '') + '" ' +
                            'data-hours="' + (esc(row.hours) || '') + '" ' +
                            'data-part_number="' + (esc(row.part_number) || '') + '" ' +
                            'data-make="' + (esc(row.make) || '') + '" ' +
                            'style="min-width:0;max-width:100%;height:auto;padding:0 0 2px 0;">';
                        // Edit button (hidden by default, shown on hover)
                        tableHtml += '<button class="edit-filter-btn" title="Edit Filter">Edit</button>';
                        tableHtml += '<div style="background:#f3f4f6;font-weight:600;padding:8px 10px 7px 14px;border-bottom:1px solid #e5e7eb;text-align:left;font-size:1.05rem;">' + (esc(row.filter_name) || 'Filter') + '</div>';
                        tableHtml += '<table style="width:100%;border-collapse:collapse;font-size:13px;">';
                        tableHtml += '<tbody>';
                        tableHtml += '<tr>' +
                            '<th style="padding:7px 10px 7px 16px;text-align:left;width:52%;color:#374151;font-weight:600;">Date</th>' +
                            '<td style="padding:7px 8px;">' + (esc(row.filter_date) || '<span style="color:#999;font-style:italic;">N/A</span>') + '</td>' +
                        '</tr>';
                        tableHtml += '<tr>' +
                            '<th style="padding:7px 10px 7px 16px;text-align:left;color:#374151;font-weight:600;">Hours</th>' +
                            '<td style="padding:7px 8px;">' + (esc(row.hours) || '<span style="color:#999;font-style:italic;">N/A</span>') + '</td>' +
                        '</tr>';
                        tableHtml += '<tr>' +
                            '<th style="padding:7px 10px 7px 16px;text-align:left;color:#374151;font-weight:600;">Part Number</th>' +
                            '<td style="padding:7px 8px;">' + (esc(row.part_number) || '<span style="color:#999;font-style:italic;">N/A</span>') + '</td>' +
                        '</tr>';
                        tableHtml += '<tr>' +
                            '<th style="padding:7px 10px 7px 16px;text-align:left;color:#374151;font-weight:600;">Make</th>' +
                            '<td style="padding:7px 8px;">' + (esc(row.make) || '<span style="color:#999;font-style:italic;">N/A</span>') + '</td>' +
                        '</tr>';
                        tableHtml += '</tbody></table>';
                        tableHtml += '</div>'; // filter-card end
                    });
                    tableHtml += '</div>';
                } else {
                    tableHtml += '<div style="text-align:center;color:#888;font-size:1.1rem;padding:18px 0;">No filters available for this equipment.</div>';
                }
                tableHtml += '</div>';
                document.getElementById('equipmentTables').innerHTML = tableHtml;

                // Attach Edit button event listeners after rendering
                document.querySelectorAll('.filter-card .edit-filter-btn').forEach(function(editBtn) {
                    editBtn.addEventListener('click', function(e) {
                        e.stopPropagation();
                        var card = editBtn.closest('.filter-card');
                        if (!card) return;

                        // Update modal title with filter name
                        var filterName = card.getAttribute('data-filter_name') || 'Filter';
                        document.getElementById('editModalFilterName').textContent = filterName;

                        // Prefill modal fields
                        document.getElementById('edit_filter_id').value = card.getAttribute('data-filter_id') || '';
                        document.getElementById('edit_filter_name').value = filterName;
                        document.getElementById('edit_filter_date').value = card.getAttribute('data-filter_date') || '';
                        document.getElementById('edit_hours').value = card.getAttribute('data-hours') || '';
                        document.getElementById('edit_part_number').value = card.getAttribute('data-part_number') || '';
                        document.getElementById('edit_make').value = card.getAttribute('data-make') || '';

                        // Hide filter name edit div by default
                        document.getElementById('filterNameEditDiv').style.display = 'none';

                        document.getElementById('editFilterModal').style.display = 'flex';
                    });
                });
            });
    });
});

// On page load, show filters for the first equipment (if any)
document.addEventListener('DOMContentLoaded', function() {
    var firstBtn = document.querySelector('.equipment-list-btn');
    if (firstBtn) {
        firstBtn.click();
    }
});
