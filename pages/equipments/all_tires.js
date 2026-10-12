/**
 * All Tires — CSV download, print, and the edit-tire modal.
 */
// Download CSV functionality
document.getElementById('downloadCsvBtn').addEventListener('click', function() {
    var table = document.querySelector('.engine-table');
    var rows = Array.from(table.querySelectorAll('tr'));
    var csv = rows.map(row => Array.from(row.querySelectorAll('th,td')).map(cell => '"' + cell.innerText.replace(/"/g, '""') + '"').join(',')).join('\n');
    var blob = new Blob([csv], { type: 'text/csv' });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = 'tire_cheat_sheet.csv';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
});

// Print Table functionality
document.getElementById('printTableBtn').addEventListener('click', function() {
    var table = document.querySelector('.engine-table-area').innerHTML;
    var win = window.open('', '', 'width=1200,height=800');
    win.document.write('<html><head><title>Print Table</title>');
    win.document.write('<link rel="stylesheet" href="../../assets/css/base.css" />');
    win.document.write('<style>body{background:#fff;}table{width:100%;border-collapse:collapse;}th,td{padding:10px;border:1px solid #ccc;}th{background:#f3f4f6;}</style>');
    win.document.write('</head><body>');
    win.document.write(table);
    win.document.write('</body></html>');
    win.document.close();
    win.print();
});

// Edit Tire Modal logic
document.querySelectorAll('.edit-tire-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.getElementById('edit_tire_id').value = btn.getAttribute('data-tire_id') || '';
        document.getElementById('edit_equipment_id').value = btn.getAttribute('data-equipment_id') || '';
        document.getElementById('edit_steer_tire_make').value = btn.getAttribute('data-steer_tire_make') || '';
        document.getElementById('edit_steer_tire_model').value = btn.getAttribute('data-steer_tire_model') || '';
        document.getElementById('edit_steer_tire_size').value = btn.getAttribute('data-steer_tire_size') || '';
        document.getElementById('edit_drive_tire_make').value = btn.getAttribute('data-drive_tire_make') || '';
        document.getElementById('edit_drive_tire_model').value = btn.getAttribute('data-drive_tire_model') || '';
        document.getElementById('edit_drive_tire_size').value = btn.getAttribute('data-drive_tire_size') || '';
        // Defensive: always set both hidden fields before open
        var tid = document.getElementById('edit_tire_id').value;
        var eid = btn.getAttribute('data-equipment_id') || '';
        document.getElementById('edit_equipment_id').value = eid;
        document.getElementById('editTireModal').style.display = 'flex';
    });
});

document.getElementById('cancelEditTireBtn').addEventListener('click', function() {
    document.getElementById('editTireModal').style.display = 'none';
    document.getElementById('editTireForm').reset();
});

document.getElementById('editTireModal').addEventListener('click', function(e) {
    if (e.target === this) {
        document.getElementById('editTireModal').style.display = 'none';
        document.getElementById('editTireForm').reset();
    }
});

document.getElementById('editTireForm').addEventListener('submit', function(e) {
    e.preventDefault();
    // Defensive: always set both hidden fields before submit
    var tid = document.getElementById('edit_tire_id').value;
    var eid = document.getElementById('edit_equipment_id').value;
    if (!eid) {
        alert('Missing equipment_id.');
        return;
    }
    var formData = new FormData(this);
    formData.set('tire_id', tid || '');
    formData.set('equipment_id', eid);
    fetch('../../api/update_tire_info.php', {
        method: 'POST',
        body: formData
    })
    .then(resp => resp.json())
    .then(data => {
        if (data.success) {
            // If a new tire_id was created, update the hidden field for future saves
            if (data.tire_id) {
                document.getElementById('edit_tire_id').value = data.tire_id;
            }
            alert('Tire info updated successfully!');
            document.getElementById('editTireModal').style.display = 'none';
            document.getElementById('editTireForm').reset();
            window.location.reload();
        } else {
            alert('Error updating tire info: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(() => alert('Network error while updating'));
});
