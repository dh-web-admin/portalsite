/**
 * Employee Information — sidebar employee selection, the per-section
 * add/edit skill lists, and autosave of employee detail fields.
 */
    // Employee list selection.
    // The sidebar dropdown toggles that used to sit here now live in
    // assets/js/sidebar.js, which the layout loads on every page.
    (function(){
      var empList = document.getElementById('empList');
      if (!empList) return;

      empList.addEventListener('click', function(ev){
        var btn = ev.target.closest('.resource-card');
        if (!btn) return;
        var prev = empList.querySelector('.resource-card.active');
        if (prev) prev.classList.remove('active');
        btn.classList.add('active');
        var id = btn.getAttribute('data-user-id');
        window.selectedEmployeeId = id;
        var sel = document.getElementById('selectedEmployee');
        var name = btn.querySelector('.resource-name') ? btn.querySelector('.resource-name').textContent.trim() : '';
        var role = btn.querySelector('.resource-sub') ? btn.querySelector('.resource-sub').textContent.trim() : '';
        if (sel) sel.textContent = name ? (name + (role ? ' — ' + role : '')) : ('ID: ' + id);
      });
    })();

    // Employee fields UI
    (function(){
      var sections = [
        { key: 'operating', title: 'Operating Skills', listId: 'datalist-operating-skills' },
        { key: 'life', title: 'Life Skills', listId: 'datalist-life-skills' },
        { key: 'certs', title: 'Certifications', listId: 'datalist-certifications' },
        { key: 'background', title: 'Background', listId: 'datalist-background' }
      ];

      var container = document.getElementById('employeeFields');
      if (!container) return;

      // readonly: whether the input starts locked and its remove button hidden
      function createRow(list, val, datalistId, readonly){
        if (typeof readonly === 'undefined') readonly = true;
        var row = document.createElement('div');
        row.style.display = 'flex';
        row.style.gap = '8px';
        row.style.alignItems = 'center';
        row.style.justifyContent = 'flex-start';

        var inp = document.createElement('input');
        inp.type = 'text';
        inp.placeholder = 'Add...';
        inp.style.flex = '1 1 auto';
        inp.style.maxWidth = '760px';
        inp.style.width = '100%';
        inp.style.padding = '8px';
        inp.style.border = '1px solid #cbd5e1';
        inp.style.borderRadius = '6px';
        if (datalistId) inp.setAttribute('list', datalistId);
        if (val) inp.value = val;
        inp.readOnly = !!readonly;

        var rem = document.createElement('button');
        rem.type = 'button';
        rem.textContent = '✕';
        rem.title = 'Remove';
        rem.style.padding = '6px 10px';
        rem.style.borderRadius = '8px';
        rem.style.border = '1px solid #fee2e2';
        rem.style.background = '#fff5f5';
        rem.style.cursor = 'pointer';
        rem.style.flex = '0 0 36px';
        rem.style.width = '36px';
        rem.style.marginLeft = '8px';
        rem.addEventListener('click', function(){ try{ list.removeChild(row); }catch(e){} });
        rem.style.display = readonly ? 'none' : 'inline-block';

        row.appendChild(inp);
        row.appendChild(rem);
        list.appendChild(row);
        return { input: inp, removeBtn: rem, row: row };
      }

      function createSection(s){
        var wrap = document.createElement('div');
        wrap.className = 'emp-section';
        wrap.style.border = '1px solid #e6edf0';
        wrap.style.padding = '10px';
        wrap.style.borderRadius = '8px';
        var header = document.createElement('div');
        header.style.display = 'flex';
        header.style.alignItems = 'center';
        header.style.gap = '8px';
        var h = document.createElement('div'); h.textContent = s.title; h.style.fontWeight = '700'; h.style.color = '#334155';
        var addBtn = document.createElement('button'); addBtn.type = 'button'; addBtn.textContent = '+'; addBtn.title = 'Add';
        addBtn.style.marginLeft = '8px'; addBtn.style.padding = '6px 10px'; addBtn.style.borderRadius = '8px'; addBtn.style.border = '1px solid #e6edf0'; addBtn.style.background = '#fff'; addBtn.style.cursor = 'pointer';

        var editBtn = document.createElement('button'); editBtn.type = 'button'; editBtn.title = 'Edit';
        editBtn.style.marginLeft = '8px'; editBtn.style.padding = '6px 8px'; editBtn.style.borderRadius = '8px'; editBtn.style.border = '1px solid transparent'; editBtn.style.background = 'transparent'; editBtn.style.cursor = 'pointer';
        var img = document.createElement('img'); img.src = '../../assets/images/pencil.svg'; img.alt = 'edit'; img.style.height = '16px'; img.style.width = '16px'; img.style.verticalAlign = 'middle';
        editBtn.appendChild(img);

        header.appendChild(h); header.appendChild(addBtn); header.appendChild(editBtn);
        wrap.appendChild(header);

        var list = document.createElement('div'); list.className = 'emp-section-list'; list.style.display = 'grid'; list.style.gap = '8px'; list.style.marginTop = '10px';
        list.setAttribute('data-title', s.title);

        addBtn.disabled = true;
        var editMode = false;

        function setEditMode(enabled){
          editMode = !!enabled;
          addBtn.disabled = !editMode;
          list.querySelectorAll('input').forEach(function(i){ i.readOnly = !editMode; });
          list.querySelectorAll('button').forEach(function(b){ if (b !== addBtn && b !== editBtn) b.style.display = editMode ? 'inline-block' : 'none'; });
          if (editMode) {
            editBtn.textContent = 'Save';
            editBtn.style.background = '#10b981';
            editBtn.style.color = '#fff';
            editBtn.title = 'Save';
          } else {
            editBtn.innerHTML = '';
            var im2 = document.createElement('img'); im2.src = '../../assets/images/pencil.svg'; im2.alt = 'edit'; im2.style.height = '16px'; im2.style.width = '16px'; im2.style.verticalAlign = 'middle';
            editBtn.appendChild(im2);
            editBtn.style.background = 'transparent';
            editBtn.style.color = '';
            editBtn.title = 'Edit';
          }
        }

        addBtn.addEventListener('click', function(){ if (!editMode) return; createRow(list, '', s.listId, false); });

        createRow(list, '', s.listId, true);

        editBtn.addEventListener('click', function(){
          if (!editMode) {
            setEditMode(true);
            return;
          }

          // Saving sends every section, not just this one, so a section-level
          // save cannot drop what the others hold.
          var payload = {};
          document.querySelectorAll('.emp-section').forEach(function(sec){
            var titleEl = sec.querySelector('div:first-child div');
            var title = titleEl ? titleEl.textContent.trim() : '';
            var arr = [];
            sec.querySelectorAll('input').forEach(function(i){ if (i.value && i.value.toString().trim()) arr.push(i.value.toString().trim()); });
            payload[title] = arr;
          });

          var userId = window.selectedEmployeeId || (document.querySelector('.resource-card') ? document.querySelector('.resource-card').getAttribute('data-user-id') : null);
          if (!userId) {
            alert('Please select an employee on the left before saving.');
            return;
          }

          fetch('../../api/save_employee_details.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ user_id: userId, payload: payload })
          }).then(function(r){ return r.json(); }).then(function(res){
            if (res && res.success) {
              showToast('Saved');
              loadDetailsForUser(userId);
              setEditMode(false);
            } else {
              showToast('Save failed', true);
            }
          }).catch(function(){ showToast('Save failed', true); });
        });

        wrap.appendChild(list);
        container.appendChild(wrap);
      }

      sections.forEach(createSection);

      function clearAndPopulate(data){
        document.querySelectorAll('.emp-section-list').forEach(function(list){
          while (list.firstChild) list.removeChild(list.firstChild);
          var title = list.getAttribute('data-title');
          var arr = (data && data[title]) ? data[title] : [];
          var section = sections.find(function(s){ return s.title === title; });
          var datalistId = section ? section.listId : null;
          if (arr.length === 0) {
            createRow(list, '', datalistId);
          } else {
            arr.forEach(function(v){ createRow(list, v, datalistId); });
          }
        });
      }

      function setSelectedLabel(userId){
        var card = document.querySelector('.resource-card[data-user-id="' + userId + '"]');
        var sel = document.getElementById('selectedEmployee');
        if (!card || !sel) return;
        var name = card.querySelector('.resource-name') ? card.querySelector('.resource-name').textContent.trim() : '';
        var role = card.querySelector('.resource-sub') ? card.querySelector('.resource-sub').textContent.trim() : '';
        sel.textContent = name ? (name + (role ? ' — ' + role : '')) : ('ID: ' + userId);
      }

      function loadDetailsForUser(userId){
        if (!userId) return;
        fetch('../../api/get_employee_details.php?user_id=' + encodeURIComponent(userId), { credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(json){
            clearAndPopulate((json && json.success) ? (json.data || {}) : null);
            setSelectedLabel(userId);
          }).catch(function(){ clearAndPopulate(null); });
      }

      function showToast(msg, isError){
        var t = document.createElement('div'); t.textContent = msg;
        t.style.position = 'fixed'; t.style.right = '20px'; t.style.bottom = '20px';
        t.style.background = isError ? '#ef4444' : '#10b981'; t.style.color = '#fff'; t.style.padding = '10px 14px'; t.style.borderRadius = '8px'; t.style.boxShadow = '0 8px 20px rgba(2,6,23,0.12)';
        document.body.appendChild(t);
        setTimeout(function(){ try{ document.body.removeChild(t);}catch(e){} }, 2200);
      }

      // Suggestions are optional: the page works without the endpoint.
      try {
        fetch('../../api/get_employee_field_suggestions.php', { credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(json){
            if (!json) return;
            var map = {
              operating: 'datalist-operating-skills',
              life: 'datalist-life-skills',
              certs: 'datalist-certifications',
              background: 'datalist-background'
            };
            Object.keys(map).forEach(function(key){
              if (!Array.isArray(json[key])) return;
              var dl = document.getElementById(map[key]);
              if (!dl) return;
              json[key].forEach(function(v){ var o = document.createElement('option'); o.value = v; dl.appendChild(o); });
            });
          }).catch(function(){});
      } catch(e){}

      document.querySelectorAll('.resource-card').forEach(function(card){
        card.addEventListener('click', function(){
          var id = card.getAttribute('data-user-id');
          if (id) loadDetailsForUser(id);
        });
      });

      // The name is a real link so it can be opened in a new tab, but clicking
      // it must not also trigger the card's select handler.
      document.querySelectorAll('.emp-open-link').forEach(function(link){
        link.addEventListener('click', function(ev){
          ev.stopPropagation();
          ev.preventDefault();
          try { window.open(link.href, '_blank', 'noopener'); } catch(e) { window.location.href = link.href; }
        });
      });

      // Open on the user_id in the URL, else the active card, else the first.
      (function autoSelectFirst(){
        try {
          var uid = new URLSearchParams(window.location.search).get('user_id');
          if (uid) {
            var card = document.querySelector('.resource-card[data-user-id="' + uid + '"]');
            if (card) {
              try { card.click(); } catch(e) { card.classList.add('active'); loadDetailsForUser(uid); }
              return;
            }
          }
        } catch(e) {}

        var active = document.querySelector('.resource-card.active');
        if (active) {
          var id = active.getAttribute('data-user-id');
          if (id) loadDetailsForUser(id);
          return;
        }

        var first = document.querySelector('.resource-card');
        if (first) { try { first.click(); } catch(e) {} }
      })();
    })();
