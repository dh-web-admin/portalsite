/**
 * All Oil Change Reports — top/bottom scrollbar sync for the history table,
 * equipment selection, CSV download and print.
 */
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
                topScroll.scrollLeft = tableWrap.scrollLeft;
            } catch(e){}
        };
    adjust();
    setTimeout(adjust, 100);
    window.addEventListener('load', function(){ setTimeout(adjust, 50); });
    topScroll.onscroll = function(){ tableWrap.scrollLeft = topScroll.scrollLeft; };
    tableWrap.onscroll = function(){ topScroll.scrollLeft = tableWrap.scrollLeft; };
    window.addEventListener('resize', function(){ setTimeout(adjust, 50); });
})();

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
        var rows = Array.from(table.querySelectorAll('tr'));
        var csv = rows.map(function(row){
            var cells = Array.from(row.querySelectorAll('th,td'));
            return cells.map(function(cell){
                var text = cell.innerText.replace(/\n/g,' ').trim();
                return '"' + text.replace(/"/g,'""') + '"';
            }).join(',');
        }).join('\n');
        var blob = new Blob([csv], { type: 'text/csv' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url; a.download = 'oil_change_reports.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
        URL.revokeObjectURL(url);
    });

    // Print table
    var pr = document.getElementById('printTableBtn');
    if (pr) pr.addEventListener('click', function(){
        var table = document.getElementById('historyTable');
        if (!table) return alert('No table to print');
        var win = window.open('', '_blank');
        win.document.write('<html><head><title>Print Oil Change Reports</title>');
        win.document.write('<link rel="stylesheet" href="../../../assets/css/base.css"/>' );
        win.document.write('<style>table{width:100%; border-collapse:collapse;} th,td{padding:8px; border:1px solid #ddd;}</style>');
        win.document.write('</head><body>');
        win.document.write(table.outerHTML);
        win.document.write('</body></html>');
        win.document.close();
        setTimeout(function(){ win.print(); win.close(); }, 400);
    });
})();
