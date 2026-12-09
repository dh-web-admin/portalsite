/**
 * Employee Information — pick an employee on the left, see and edit their
 * details on the right. Each section is edited and saved on its own.
 */
(function () {
  'use strict';

  var pageData = JSON.parse(document.getElementById('page-data').textContent || '{}');
  var canEdit = !!pageData.canEdit;
  var sectionTitles = pageData.sections || {};

  var list = document.getElementById('empList');
  var container = document.getElementById('employeeFields');
  var label = document.getElementById('selectedEmployee');
  var loadError = document.getElementById('empLoadError');
  if (!list || !container) return;

  // Whose details are on screen, and whether they finished loading. Saves
  // always go to this person, never to whoever is highlighted in the list.
  var shownUserId = null;
  var loaded = false;
  var loadFailed = false;
  var loadCounter = 0;
  var sections = {};

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text != null) node.textContent = text;
    return node;
  }

  function toast(msg, isError) {
    var t = el('div', 'emp-toast' + (isError ? ' is-error' : ''), msg);
    document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, 2500);
  }

  /* ---------- Sections ---------- */

  function Section(key, title) {
    var self = this;
    this.key = key;
    this.items = [];
    this.editing = false;
    this.saving = false;

    this.root = el('div', 'emp-section');
    this.root.setAttribute('data-key', key);
    var head = el('div', 'emp-section-head');
    head.appendChild(el('div', 'emp-section-title', title));
    this.root.appendChild(head);

    if (canEdit) {
      this.editBtn = el('button', 'emp-edit-btn');
      this.editBtn.type = 'button';
      this.editBtn.title = 'Edit ' + title;
      var pencil = el('img'); pencil.src = pageData.pencil; pencil.alt = 'Edit';
      this.editBtn.appendChild(pencil);

      this.addBtn = el('button', 'emp-add-btn', '+ Add');
      this.addBtn.type = 'button';
      this.saveBtn = el('button', 'emp-save-btn', 'Save');
      this.saveBtn.type = 'button';
      this.cancelBtn = el('button', 'emp-cancel-btn', 'Cancel');
      this.cancelBtn.type = 'button';

      [this.editBtn, this.addBtn, this.saveBtn, this.cancelBtn].forEach(function (b) { head.appendChild(b); });

      this.editBtn.addEventListener('click', function () { self.setEditing(true); });
      this.cancelBtn.addEventListener('click', function () { self.setEditing(false); });
      this.addBtn.addEventListener('click', function () { self.addRow('').focus(); });
      this.saveBtn.addEventListener('click', function () { self.save(); });
    }

    this.body = el('div', 'emp-section-list');
    this.root.appendChild(this.body);

    this.datalist = el('datalist');
    this.datalist.id = 'emp-suggest-' + key;
    this.root.appendChild(this.datalist);

    container.appendChild(this.root);
    this.render();
  }

  Section.prototype.addRow = function (value) {
    var row = el('div', 'emp-row');
    var input = el('input', 'emp-input');
    input.type = 'text';
    input.maxLength = 255;
    input.placeholder = 'Add...';
    input.value = value;
    input.setAttribute('list', this.datalist.id);
    var remove = el('button', 'emp-remove-btn', '✕');
    remove.type = 'button';
    remove.title = 'Remove';
    remove.addEventListener('click', function () { row.remove(); });
    row.appendChild(input);
    row.appendChild(remove);
    this.body.appendChild(row);
    return input;
  };

  Section.prototype.values = function () {
    var out = [];
    this.body.querySelectorAll('.emp-input').forEach(function (i) {
      var v = i.value.trim();
      if (v && out.indexOf(v) === -1) out.push(v);
    });
    return out;
  };

  /** True when this section is being edited and differs from what is saved. */
  Section.prototype.isDirty = function () {
    return this.editing && this.values().join('\n') !== this.items.join('\n');
  };

  Section.prototype.render = function () {
    var self = this;
    this.body.textContent = '';
    if (this.editing) {
      this.items.forEach(function (v) { self.addRow(v); });
      if (!this.items.length) this.addRow('');
    } else if (!loaded) {
      this.body.appendChild(el('div', 'emp-none', shownUserId && !loadFailed ? 'Loading…' : ''));
    } else if (!this.items.length) {
      this.body.appendChild(el('div', 'emp-none', 'None listed'));
    } else {
      this.items.forEach(function (v) { self.body.appendChild(el('div', 'emp-item', v)); });
    }
    this.renderButtons();
  };

  Section.prototype.renderButtons = function () {
    if (canEdit) {
      this.editBtn.hidden = this.editing;
      this.editBtn.disabled = !loaded;
      this.addBtn.hidden = this.saveBtn.hidden = this.cancelBtn.hidden = !this.editing;
      this.saveBtn.disabled = this.cancelBtn.disabled = this.addBtn.disabled = this.saving;
      this.saveBtn.textContent = this.saving ? 'Saving…' : 'Save';
    }
  };

  Section.prototype.setEditing = function (on) {
    if (on && !loaded) return;
    this.editing = on;
    this.render();
  };

  Section.prototype.save = function () {
    var self = this;
    var userId = shownUserId;
    if (!userId || !loaded) return;
    var items = this.values();
    this.saving = true;
    this.renderButtons(); // not render(): that would replace what was typed

    fetch('api/save_employee_details.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ user_id: Number(userId), section: this.key, items: items })
    })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (res) {
        self.saving = false;
        if (!res.success) throw new Error(res.message || 'Save failed');
        if (userId !== shownUserId) return;
        self.items = (res.data && res.data[self.key]) || [];
        self.editing = false;
        self.render();
        toast('Saved');
      })
      .catch(function (err) {
        self.saving = false;
        self.renderButtons();
        toast(err && err.message && err.message !== 'Failed to fetch' ? err.message : 'Save failed', true);
      });
  };

  Object.keys(sectionTitles).forEach(function (key) {
    sections[key] = new Section(key, sectionTitles[key]);
  });

  /* ---------- Choosing an employee ---------- */

  function anyDirty() {
    return Object.keys(sections).some(function (k) { return sections[k].isDirty() || sections[k].saving; });
  }

  function select(card) {
    var id = card.getAttribute('data-user-id');
    if (id === shownUserId) return;
    if (anyDirty() && !confirm('You have unsaved changes. Discard them?')) return;

    var prev = list.querySelector('.emp-card.active');
    if (prev) prev.classList.remove('active');
    card.classList.add('active');

    var name = card.querySelector('.emp-name').textContent.trim();
    var role = card.querySelector('.emp-role').textContent.trim();
    label.textContent = name + (role ? ' — ' + role : '');

    var url = new URL(window.location.href);
    url.searchParams.set('user_id', id);
    history.replaceState(null, '', url);

    load(id);
  }

  function load(id) {
    var mine = ++loadCounter;
    shownUserId = id;
    loaded = false;
    loadFailed = false;
    loadError.hidden = true;
    Object.keys(sections).forEach(function (k) {
      var s = sections[k];
      s.items = []; s.editing = false; s.saving = false; s.render();
    });

    fetch('api/get_employee_details.php?user_id=' + encodeURIComponent(id), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (mine !== loadCounter) return; // someone else was picked meanwhile
        if (!res || !res.success) throw new Error('load');
        loaded = true;
        Object.keys(sections).forEach(function (k) {
          sections[k].items = (res.data && res.data[k]) || [];
          sections[k].render();
        });
      })
      .catch(function () {
        if (mine !== loadCounter) return;
        loadFailed = true;
        loadError.textContent = "Couldn't load this person's details. Refresh the page to try again.";
        loadError.hidden = false;
        Object.keys(sections).forEach(function (k) { sections[k].render(); });
      });
  }

  list.addEventListener('click', function (ev) {
    var card = ev.target.closest('.emp-card');
    if (card) select(card);
  });
  list.addEventListener('keydown', function (ev) {
    var card = ev.target.closest('.emp-card');
    if (card && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); select(card); }
  });

  window.addEventListener('beforeunload', function (ev) {
    if (anyDirty()) { ev.preventDefault(); ev.returnValue = ''; }
  });

  /* ---------- Suggestions (optional) ---------- */

  if (canEdit) {
    fetch('api/get_employee_field_suggestions.php', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        Object.keys(sections).forEach(function (k) {
          (json && Array.isArray(json[k]) ? json[k] : []).forEach(function (v) {
            var o = el('option'); o.value = v; sections[k].datalist.appendChild(o);
          });
        });
      })
      .catch(function () {});
  }

  /* ---------- Start: the person in the URL, else the first ---------- */

  var wanted = new URLSearchParams(window.location.search).get('user_id');
  var start = (wanted && list.querySelector('.emp-card[data-user-id="' + CSS.escape(wanted) + '"]'))
    || list.querySelector('.emp-card');
  if (start) select(start);
})();
