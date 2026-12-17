/**
 * The shared catalog field for the Equipment pages (filters, fluids, tires,
 * parts). Typing a part number, make or name suggests items already in the
 * catalog (api/catalog_search.php), with how many trucks use each; picking
 * one fills the form, so the same item is never entered twice.
 *
 * Markup (any form; this binds itself once):
 *
 *   <div data-catalog-group data-catalog-kind="filter">
 *     <input data-catalog="brand">         item fields: brand, part_number,
 *     <input data-catalog="part_number">   name, model, size, fluid_type,
 *                                          weight, nsn
 *     <input data-catalog="alt_brand">     optional: filled from the item's
 *     <input data-catalog="alt_part_number">  first equivalent
 *   </div>
 *
 * A hidden data-catalog="item_id" input is added; post it as catalog_item_id.
 *
 * When a form opens on a truck's existing row, the page calls
 *   EqCatalog.load(group, item, self)   item: the row's catalog item (or null),
 *                                       self: true when this truck is one of item.trucks
 * which shows "used on N trucks" when it is shared. Before saving, the page calls
 *   EqCatalog.confirm(group).then(function (mode) { ... })
 * mode is 'all' (change the item on every truck), 'this' (this truck only:
 * the row is linked to another item), or null (cancelled). Post it as
 * catalog_mode.
 */
(function () {
  'use strict';
  if (window.EqCatalog) return;

  var SCRIPT = document.currentScript;
  var URL_SEARCH = (SCRIPT && SCRIPT.src ? SCRIPT.src : '/pages/equipments/catalog-field.js')
    .replace(/\/pages\/equipments\/catalog-field\.js.*$/, '/pages/equipments/api/catalog_search.php');
  var IDENTITY = {
    filter: ['brand', 'part_number'],
    fluid: ['fluid_type', 'weight', 'brand'],
    tire: ['brand', 'model', 'size'],
    part: ['name', 'brand', 'part_number']
  };
  var NOUN = { filter: 'filter', fluid: 'fluid', tire: 'tire', part: 'part' };
  var LABEL = { brand: 'make', part_number: 'part number', name: 'name', model: 'model', size: 'size', fluid_type: 'fluid type', weight: 'weight', nsn: 'NSN' };

  var menu = null, active = null, timer = null, aborter = null, seq = 0, filling = false;
  var cache = {};

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  /** Compared as the server does: letters and digits only. */
  function k(s) { return String(s == null ? '' : s).toLowerCase().replace(/[^a-z0-9]+/g, ''); }
  function groupOf(el) { return el && el.closest ? el.closest('[data-catalog-group]') : null; }
  function kindOf(group) { return group.getAttribute('data-catalog-kind') || 'part'; }
  function field(group, name) { return group.querySelector('[data-catalog="' + name + '"]'); }
  function val(group, name) { var el = field(group, name); return el ? String(el.value || '').trim() : ''; }
  function hidden(group) {
    var el = field(group, 'item_id');
    if (!el) {
      el = document.createElement('input');
      el.type = 'hidden';
      el.setAttribute('data-catalog', 'item_id');
      el.name = 'catalog_item_id';
      group.appendChild(el);
    }
    return el;
  }
  function set(group, name, value) {
    var el = field(group, name);
    if (!el) return;
    var v = value == null ? '' : String(value);
    if (el.value !== v) {
      el.value = v;
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }
  /** Short text for an item: "Cat 1R-0749", "Michelin XZL 16.00R20", "Gear Oil 80W-90 (Delo)". */
  function label(it) {
    if (!it) return '';
    if (it.kind === 'fluid') return [it.fluid_type, it.weight].filter(Boolean).join(' ') + (it.brand ? ' (' + it.brand + ')' : '');
    if (it.kind === 'tire') return [it.brand, it.model, it.size].filter(Boolean).join(' ');
    var main = [it.brand, it.part_number].filter(Boolean).join(' ');
    if (it.kind === 'part') return it.name ? it.name + (main ? ' (' + main + ')' : '') : main;
    return main || it.name || '';
  }
  /** ['make', 'model', 'size'] -> 'make, model or size' */
  function orList(a) { return a.length < 2 ? a.join('') : a.slice(0, -1).join(', ') + ' or ' + a[a.length - 1]; }
  function trucksText(n) { return n === 1 ? '1 truck' : n + ' trucks'; }

  // ---------- state of a group ----------
  // data-catalog-item: the linked/picked item as JSON; data-catalog-self: '1' when this truck counts in its trucks.
  function itemOf(group) {
    try { return JSON.parse(group.getAttribute('data-catalog-item') || 'null'); } catch (e) { return null; }
  }
  function others(group) {
    var it = itemOf(group);
    if (!it) return 0;
    return Math.max(0, (it.trucks || 0) - (group.getAttribute('data-catalog-self') === '1' ? 1 : 0));
  }
  /** Which identity fields now differ from the linked item. */
  function changedFields(group) {
    var it = itemOf(group);
    if (!it) return [];
    return IDENTITY[kindOf(group)].filter(function (f) {
      return field(group, f) && k(val(group, f)) !== k(it[f]);
    });
  }

  function note(group, html, cls) {
    var el = group.querySelector('[data-catalog-note]');
    if (!el) {
      el = document.createElement('p');
      el.setAttribute('data-catalog-note', '');
      el.setAttribute('aria-live', 'polite');
      group.appendChild(el);
    }
    el.className = 'eqc-note' + (cls ? ' ' + cls : '');
    el.innerHTML = html || '';
    el.hidden = !html;
  }
  function refreshNote(group) {
    var it = itemOf(group);
    var kind = kindOf(group);
    if (!it) { note(group, ''); return; }
    var n = others(group);
    var changed = changedFields(group);
    if (changed.length && n > 0) {
      note(group, '<strong>Shared ' + NOUN[kind] + ':</strong> ' + esc(label(it)) + ' is also on ' + trucksText(n) +
        '. Saving asks whether to change it on all of them or only on this truck.', 'is-warn');
    } else if (n > 0) {
      note(group, '<span class="eqc-dot" aria-hidden="true"></span>' + esc(label(it)) + ' is in the parts catalog and also on ' + trucksText(n) +
        '. Changing its ' + orList(IDENTITY[kind].filter(function (f) { return field(group, f); }).map(function (f) { return LABEL[f]; })) +
        ' here changes it on every truck that has it.' + (kind === 'part' ? ' Its NSN and supplier details are shared too.' : ''), 'is-shared');
    } else {
      note(group, '<span class="eqc-dot" aria-hidden="true"></span>' + esc(label(it)) + ' is in the parts catalog.', 'is-shared');
    }
  }

  function load(group, item, self) {
    if (!group) return;
    hidden(group).value = item && item.item_id ? String(item.item_id) : '';
    if (item && item.item_id) {
      group.setAttribute('data-catalog-item', JSON.stringify(item));
      group.setAttribute('data-catalog-self', self ? '1' : '0');
    } else {
      group.removeAttribute('data-catalog-item');
      group.removeAttribute('data-catalog-self');
    }
    refreshNote(group);
  }

  function pick(group, it) {
    filling = true;
    try {
      IDENTITY[it.kind].concat(['nsn']).forEach(function (f) { if (field(group, f) && it[f] != null) set(group, f, it[f]); });
      if (it.kind === 'part' && it.name) set(group, 'name', it.name);
      var alt = (it.equivalents || [])[0];
      if (field(group, 'alt_part_number')) {
        set(group, 'alt_brand', alt ? alt.brand : '');
        set(group, 'alt_part_number', alt ? alt.part_number : '');
      }
    } finally { filling = false; }
    // A picked item is never this truck's own yet (unless it is the one the row already had).
    var before = itemOf(group);
    var self = before && before.item_id === it.item_id && group.getAttribute('data-catalog-self') === '1';
    load(group, it, self);
    group.dispatchEvent(new CustomEvent('eqcatalog:pick', { bubbles: true, detail: it }));
  }

  // ---------- the "change on all trucks?" question ----------
  function confirmShared(group) {
    return new Promise(function (resolve) {
      if (!group) { resolve('this'); return; }
      var it = itemOf(group);
      var changed = changedFields(group);
      if (!it || !changed.length) { resolve('this'); return; }
      var n = others(group);
      // Nobody else has it: the item itself is corrected.
      if (n === 0) { resolve('all'); return; }
      var kind = kindOf(group);
      var now = {};
      IDENTITY[kind].forEach(function (f) { now[f] = field(group, f) ? val(group, f) : it[f]; });
      now.kind = kind; now.name = field(group, 'name') ? val(group, 'name') : it.name;
      var changes = changed.map(function (f) {
        return '<li>' + esc(LABEL[f].charAt(0).toUpperCase() + LABEL[f].slice(1)) + ': <s>' + esc(it[f] || '(empty)') + '</s> &rarr; <strong>' + esc(val(group, f) || '(empty)') + '</strong></li>';
      }).join('');
      var total = n + (group.getAttribute('data-catalog-self') === '1' ? 1 : 0);
      // A part is known by its make and part number; its name is the same on
      // every truck, so renaming it alone cannot be for one truck only.
      var nameOnly = kind === 'part' && changed.every(function (f) { return f === 'name'; }) &&
        k(field(group, 'part_number') ? val(group, 'part_number') : it.part_number) !== '';
      var wrap = document.createElement('div');
      wrap.className = 'eqc-dialog-scrim';
      wrap.innerHTML =
        '<div class="eqc-dialog" role="dialog" aria-modal="true" aria-labelledby="eqcDlgTitle">' +
          '<h3 id="eqcDlgTitle">This ' + NOUN[kind] + ' is shared</h3>' +
          '<p><strong>' + esc(label(it)) + '</strong> is used on ' + trucksText(total) + '. You changed:</p>' +
          '<ul>' + changes + '</ul>' +
          '<div class="eqc-dialog-actions">' +
            '<button type="button" class="eqc-btn eqc-btn-primary" data-mode="all">Change it on all ' + trucksText(total) + '<small>Every truck with ' + esc(label(it)) + ' shows ' + esc(label(now)) + '.</small></button>' +
            (nameOnly
              ? '<p class="eqc-dialog-why">A part keeps one name on every truck with the same make and part number.</p>'
              : '<button type="button" class="eqc-btn" data-mode="this">Only this truck<small>This truck gets ' + esc(label(now)) + '; the others keep ' + esc(label(it)) + '.</small></button>') +
            '<button type="button" class="eqc-btn eqc-btn-ghost" data-mode="">Cancel</button>' +
          '</div>' +
        '</div>';
      document.body.appendChild(wrap);
      var done = function (mode) {
        document.removeEventListener('keydown', onKey, true);
        wrap.remove();
        resolve(mode || null);
      };
      var onKey = function (e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(null); } };
      document.addEventListener('keydown', onKey, true);
      wrap.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mode]');
        if (b) done(b.getAttribute('data-mode'));
        else if (e.target === wrap) done(null);
      });
      var first = wrap.querySelector('[data-mode="all"]');
      if (first) first.focus();
    });
  }

  // ---------- suggestion list ----------
  function ensureMenu() {
    if (menu) return menu;
    menu = document.createElement('div');
    menu.className = 'eqc-menu';
    menu.id = 'eqc-menu';
    menu.setAttribute('role', 'listbox');
    menu.hidden = true;
    menu.addEventListener('mousedown', function (e) { e.preventDefault(); });
    menu.addEventListener('click', function (e) {
      var o = e.target.closest('[data-i]');
      if (o && active) choose(+o.getAttribute('data-i'));
    });
    document.body.appendChild(menu);
    return menu;
  }
  function close() {
    if (menu) menu.hidden = true;
    if (active) { active.input.setAttribute('aria-expanded', 'false'); active.input.removeAttribute('aria-activedescendant'); }
  }
  function place() {
    if (!menu || menu.hidden || !active) return;
    var r = active.input.getBoundingClientRect();
    if (r.bottom < 0 || r.top > window.innerHeight || (!r.width && !r.height)) { close(); return; }
    var w = Math.min(Math.max(r.width, 360), window.innerWidth - 16);
    menu.style.width = w + 'px';
    menu.style.left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8)) + 'px';
    var h = menu.offsetHeight;
    var below = window.innerHeight - r.bottom;
    menu.style.top = (below < h + 12 && r.top > below ? Math.max(8, r.top - h - 4) : r.bottom + 4) + 'px';
  }
  function draw(items) {
    ensureMenu();
    menu.innerHTML = items.map(function (it, i) {
      var sub = [];
      if (it.kind === 'filter' || it.kind === 'part') { if (it.name && it.kind === 'filter') sub.push(it.name); }
      if (it.equivalents && it.equivalents.length) sub.push('= ' + it.equivalents.slice(0, 2).map(function (e) { return [e.brand, e.part_number].filter(Boolean).join(' '); }).join(', ') + (it.equivalents.length > 2 ? '…' : ''));
      if (it.supplier) sub.push(it.supplier);
      return '<div class="eqc-opt" role="option" id="eqc-opt-' + i + '" data-i="' + i + '" aria-selected="false">' +
        '<span class="eqc-text"><span class="eqc-name">' + esc(label(it)) + '</span>' +
        (sub.length ? '<span class="eqc-sub">' + sub.map(esc).join(' &middot; ') + '</span>' : '') + '</span>' +
        '<span class="eqc-count" title="Trucks that use it">' + (it.trucks ? 'on ' + trucksText(it.trucks) : 'not on a truck') + '</span></div>';
    }).join('');
    menu.hidden = false;
    active.items = items;
    active.index = -1;
    active.input.setAttribute('aria-expanded', 'true');
    place();
  }
  function highlight(i) {
    var opts = menu ? menu.querySelectorAll('[data-i]') : [];
    if (!opts.length) return;
    i = (i + opts.length) % opts.length;
    active.index = i;
    opts.forEach(function (o, n) { o.classList.toggle('is-active', n === i); o.setAttribute('aria-selected', n === i ? 'true' : 'false'); });
    active.input.setAttribute('aria-activedescendant', 'eqc-opt-' + i);
    opts[i].scrollIntoView({ block: 'nearest' });
  }
  function choose(i) {
    if (!active || !active.items[i]) return;
    var input = active.input;
    pick(active.group, active.items[i]);
    close();
    input.focus();
  }
  function search(input) {
    var group = groupOf(input);
    var q = String(input.value || '').trim();
    active = { input: input, group: group, items: [], index: -1 };
    if (k(q).length < 2) { close(); return; }
    var url = URL_SEARCH + '?kind=' + encodeURIComponent(kindOf(group)) + '&limit=10&q=' + encodeURIComponent(q);
    var mine = ++seq;
    var done = function (res) {
      if (mine !== seq || document.activeElement !== input) return;
      // The item the row already has is not worth suggesting.
      var cur = itemOf(group);
      var items = res.filter(function (it) { return !cur || it.item_id !== cur.item_id || changedFields(group).length; });
      if (!items.length) { close(); return; }
      draw(items);
    };
    var hit = cache[url];
    if (hit && Date.now() - hit.t < 20000) { done(hit.res); return; }
    if (aborter) aborter.abort();
    aborter = window.AbortController ? new AbortController() : null;
    fetch(url, { credentials: 'same-origin', signal: aborter ? aborter.signal : undefined })
      .then(function (r) { return r.ok ? r.json() : { results: [] }; })
      .then(function (j) { var res = (j && j.results) || []; cache[url] = { t: Date.now(), res: res }; done(res); })
      .catch(function () { /* the field still works as a plain text box */ });
  }

  // ---------- events ----------
  function catalogInput(el) {
    if (!el || !el.getAttribute) return null;
    var f = el.getAttribute('data-catalog');
    if (!f || f === 'item_id' || f.indexOf('alt_') === 0) return null;
    return groupOf(el) && !el.readOnly && !el.disabled && el.type !== 'hidden' ? el : null;
  }
  document.addEventListener('focusin', function (e) {
    var input = catalogInput(e.target);
    if (!input) return;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', 'eqc-menu');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('autocomplete', 'off');
    hidden(groupOf(input));
  });
  document.addEventListener('input', function (e) {
    if (filling) return;
    var input = catalogInput(e.target);
    if (!input) return;
    refreshNote(groupOf(input));
    clearTimeout(timer);
    timer = setTimeout(function () { search(input); }, 160);
  });
  document.addEventListener('focusout', function (e) {
    if (active && e.target === active.input) { clearTimeout(timer); seq++; close(); }
  });
  document.addEventListener('keydown', function (e) {
    if (!active || e.target !== active.input || !menu || menu.hidden) return;
    var handled = true;
    if (e.key === 'ArrowDown') highlight(active.index + 1);
    else if (e.key === 'ArrowUp') highlight(active.index - 1);
    else if (e.key === 'Enter' && active.index >= 0) choose(active.index);
    else if (e.key === 'Escape') close();
    else handled = false;
    if (handled) { e.preventDefault(); e.stopPropagation(); }
  }, true);
  window.addEventListener('resize', place);
  document.addEventListener('scroll', place, true);

  /** A short message at the bottom of the screen. */
  function toast(msg) {
    var t = document.getElementById('eqcToast');
    if (!t) { t = document.createElement('div'); t.id = 'eqcToast'; t.className = 'eqc-toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
    t.textContent = msg;
    t.hidden = false;
    clearTimeout(t._h);
    t._h = setTimeout(function () { t.hidden = true; }, 4000);
  }
  /** What to tell the person after a save, from the server's 'catalog' result. */
  function savedMessage(cat, kind) {
    if (!cat || !cat.item) return '';
    if (cat.changed_all) return 'Changed on all ' + trucksText(cat.trucks) + ' with this ' + NOUN[kind] + '.';
    if (cat.same_as) return label(cat.item) + ' was already in the catalog: this truck now uses it.';
    return '';
  }

  window.EqCatalog = { load: load, confirm: confirmShared, pick: pick, label: label, toast: toast, savedMessage: savedMessage };
})();
