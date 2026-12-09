/**
 * All Engine — top/bottom scrollbar sync, CSV download, print, and the
 * edit-engine modal.
 */
// Sync top scroll bar with table scroll
(function() {
  var topScroll = document.querySelector('.engine-table-scroll-x');
  var tableArea = document.querySelector('.engine-table-area');
  if (topScroll && tableArea) {
    var table = tableArea.querySelector('table');
    if (table) {
      // Set the width of the top scroll bar to match the table
      topScroll.firstElementChild.style.width = table.scrollWidth + 'px';
      // Sync scroll positions
      topScroll.onscroll = function() {
        tableArea.scrollLeft = topScroll.scrollLeft;
      };
      tableArea.onscroll = function() {
        topScroll.scrollLeft = tableArea.scrollLeft;
      };
    }
  }
})();
document.getElementById('downloadCsvBtn').addEventListener('click', function() {
    var table = document.querySelector('.engine-table');
    var rows = Array.from(table.querySelectorAll('tr'));
    var csv = rows.map(function(row) {
        return Array.from(row.querySelectorAll('th,td')).map(function(cell) {
            var text = cell.innerText.replace(/\n/g, ' ').replace(/"/g, '""');
            return '"' + text + '"';
        }).join(',');
    }).join('\n');
    var blob = new Blob([csv], { type: 'text/csv' });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = 'all_engine_cheat_sheet.csv';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
});
// Edit Engine button logic
document.querySelectorAll('.edit-engine-btn').forEach(function(btn){
    btn.addEventListener('click', function(){
        document.getElementById('edit_engine_equipment_id').value = btn.getAttribute('data-equipment_id') || '';
        document.getElementById('edit_engine_engine').value = btn.getAttribute('data-engine') || '';
        document.getElementById('edit_engine_serial').value = btn.getAttribute('data-engine_serial_number') || '';
        document.getElementById('edit_transmission').value = btn.getAttribute('data-transmission') || '';
        document.getElementById('edit_trans_serial').value = btn.getAttribute('data-trans_serial_number') || '';
        document.getElementById('edit_transfer_case').value = btn.getAttribute('data-transfer_case_serial') || '';
        document.getElementById('edit_front_diff').value = btn.getAttribute('data-front_diff') || '';
        document.getElementById('edit_middle_diff').value = btn.getAttribute('data-middle_diff') || '';
        document.getElementById('edit_rear_diff').value = btn.getAttribute('data-rear_diff') || '';
        document.getElementById('editEngineModal').style.display = 'flex';
    });
});

document.getElementById('cancelEditEngineBtn').addEventListener('click', function(){
    document.getElementById('editEngineModal').style.display = 'none';
    document.getElementById('editEngineForm').reset();
});

document.getElementById('editEngineModal').addEventListener('click', function(e){
    if (e.target === this) {
        document.getElementById('editEngineModal').style.display = 'none';
        document.getElementById('editEngineForm').reset();
    }
});

document.getElementById('editEngineForm').addEventListener('submit', function(e){
    e.preventDefault();
    var fd = new FormData(this);
    fetch('../api/update_equipment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function(r){ return r.json().then(function(j){ return { ok: r.ok, json: j }; }); })
    .then(function(res){
        if (!res.ok || !res.json || !res.json.success) {
            alert('Failed to update equipment');
            return;
        }
        alert('Equipment updated');
        document.getElementById('editEngineModal').style.display = 'none';
        document.getElementById('editEngineForm').reset();
        window.location.reload();
    })
    .catch(function(){ alert('Network error while updating'); });
});
document.getElementById('printTableBtn').addEventListener('click', function() {
    var table = document.querySelector('.engine-table-area');
    var printWindow = window.open('', '', 'height=600,width=1200');
    printWindow.document.write('<html><head><title>Print Table</title>');
    printWindow.document.write('<link rel="stylesheet" href="../../../assets/css/base.css">');
    printWindow.document.write('<link rel="stylesheet" href="../../../assets/css/admin-layout.css">');
    printWindow.document.write('<link rel="stylesheet" href="../../../assets/css/dashboard.css">');
    printWindow.document.write('<link rel="stylesheet" href="all_engine.css">');
    printWindow.document.write('</head><body >');
    printWindow.document.write(table.innerHTML);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.focus();
    printWindow.print();
    printWindow.close();
});
document.getElementById('downloadCsvBtn').classList.add('download-print-btn');
document.getElementById('printTableBtn').classList.add('download-print-btn');
