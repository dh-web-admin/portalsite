var PAGE_DATA = JSON.parse(document.getElementById('page-data').textContent || '{}');

document.addEventListener('DOMContentLoaded', function(){
    var toggles = document.querySelectorAll('.toggle-preview');
    toggles.forEach(function(btn){
        btn.addEventListener('click', function(){
            var id = 'preview-' + btn.getAttribute('data-table');
            var el = document.getElementById(id);
            if (!el) return;
            var opening = !el.classList.contains('open');
            el.classList.toggle('open');
            if (opening && !el.getAttribute('data-loaded')) {
                el.innerHTML = '<em>(loading...)</em>';
                var showHidden = PAGE_DATA.showHidden === true;
                var url = '?preview_table=' + encodeURIComponent(btn.getAttribute('data-table')) + (showHidden ? '&show_hidden=1' : '');
                fetch(url, { credentials: 'same-origin' })
                    .then(function(r){ return r.text(); })
                    .then(function(html){
                        el.innerHTML = html;
                        el.setAttribute('data-loaded', '1');
                    })
                    .catch(function(){
                        el.innerHTML = '<em>(failed to load)</em>';
                    });
            }
        });
    });
});
