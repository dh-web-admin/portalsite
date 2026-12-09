/**
 * All Engine Reports — equipment selection, CSV download/print and
 * top/bottom scrollbar sync for the history table.
 */
(function(){
    // equipment selection
    document.querySelectorAll('.select-equipment-btn').forEach(function(b){
        b.addEventListener('click', function(){
            var id = b.getAttribute('data-eid');
            if (!id) return;
            var url = new URL(window.location.href);
            url.searchParams.set('selected', id);
            window.location.href = url.toString();
        });
    });

    // Download CSV for history table
    var dl = document.getElementById('downloadCsvBtn');
    if (dl) dl.addEventListener('click', function(){
        var table = document.getElementById('historyTable');
        if (!table) return alert('No table to download');
        // Build CSV: include header from THEAD (if present), then visible TBODY rows
        var csvRows = [];
        var thead = table.querySelectorAll('thead th');
        if (thead && thead.length > 0) {
            var header = Array.from(thead).map(function(th){ return '"' + th.innerText.replace(/\n/g,' ').trim().replace(/"/g,'""') + '"'; }).join(',');
            csvRows.push(header);
        }
        var bodyRows = Array.from(table.querySelectorAll('tbody tr'));
        bodyRows.forEach(function(row){
            // only include rows that are visible
            if (row.offsetParent === null) return;
            var cells = Array.from(row.querySelectorAll('th,td'));
            var line = cells.map(function(cell){
                var text = cell.innerText.replace(/\n/g,' ').trim();
                return '"' + text.replace(/"/g,'""') + '"';
            }).join(',');
            csvRows.push(line);
        });
        var csv = csvRows.join('\n');
        var blob = new Blob([csv], { type: 'text/csv' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url; a.download = 'equipment_history.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
        URL.revokeObjectURL(url);
    });

    // Print table
    var pr = document.getElementById('printTableBtn');
    if (pr) pr.addEventListener('click', function(){
        var table = document.getElementById('historyTable');
        if (!table) return alert('No table to print');
        var win = window.open('', '_blank');
        win.document.write('<html><head><title>Print Equipment History</title>');
        win.document.write('<link rel="stylesheet" href="../../../assets/css/base.css"/>');
        win.document.write('<style>table{width:100%; border-collapse:collapse;} th,td{padding:8px; border:1px solid #ddd;}</style>');
        win.document.write('</head><body>');
        win.document.write(table.outerHTML);
        win.document.write('</body></html>');
        win.document.close();
        setTimeout(function(){ win.print(); win.close(); }, 400);
    });

    // View pictures: open first image in new tab (normalize relative paths)
    document.querySelectorAll('.view-pictures-btn').forEach(function(b){
        b.addEventListener('click', function(){
            var data = b.getAttribute('data-pictures') || '[]';
            try { var list = JSON.parse(data); } catch(e){ return; }
            if (!Array.isArray(list) || list.length === 0) return;
            var u = String(list[0] || '').trim();
            if (!/^https?:\/\//i.test(u) && !u.startsWith('/')) u = '/' + u.replace(/^\/+/, '');
            window.open(u, '_blank');
        });
    });

    // Sync top scrollbar with table horizontal scroll for history table
    (function(){
        var topScroll = document.querySelector('.history-table-scroll-x');
        var tableWrap = document.querySelector('.history-table-wrap');
        if (!topScroll || !tableWrap) return;
        var table = tableWrap.querySelector('table');
        if (!table) return;
        var adjust = function(){
            try {
                var desired = Math.max(table.scrollWidth, tableWrap.clientWidth + 1);
                topScroll.firstElementChild.style.width = desired + 'px';
                // sync initial positions
                topScroll.scrollLeft = tableWrap.scrollLeft;
            } catch(e){}
        };
        // Run immediately and slightly after to allow layout to settle
        adjust();
        setTimeout(adjust, 100);
        window.addEventListener('load', function(){ setTimeout(adjust, 50); });
        topScroll.onscroll = function(){ tableWrap.scrollLeft = topScroll.scrollLeft; };
        tableWrap.onscroll = function(){ topScroll.scrollLeft = tableWrap.scrollLeft; };
        window.addEventListener('resize', function(){ setTimeout(adjust, 50); });
    })();
})();
