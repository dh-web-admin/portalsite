/**
 * The shared contact field: wherever a page asks for a person and/or their
 * company, typing suggests people and companies already in the client
 * directory (api/_shared/directory_search.php), and picking one fills the
 * form. Nothing is saved here: the page saves its own row as before, and the
 * server adds the person to the directory (src/directory.php). The picked
 * person's id goes along with the save, so the row is linked to that person
 * and no duplicate is made.
 *
 * Markup, on any page (no page script needed; this binds itself once):
 *
 *   <div data-contact-group data-contact-role="General Contractor">
 *     <input data-contact="company">         the company
 *     <input data-contact="name">            the person's full name
 *     <input data-contact="phone">           optional: email, phone, mobile, address,
 *     <input data-contact="email">             job_title, city, state, website
 *     <input type="checkbox" data-contact="union">   optional (or a text/select)
 *     <input type="hidden" data-contact="contact_id" name="directory_contact_id">
 *   </div>
 *
 * The role puts people and companies of that kind first. The hidden
 * contact_id input is added when missing; post it as directory_contact_id.
 * Filling a field fires input and change events, so page code that listens
 * for typing sees the new values.
 *
 * window.PortalContact.clear(group) forgets a pick (e.g. when a form resets).
 */
(function () {
  'use strict';
  if (window.PortalContact) return;

  var SCRIPT = document.currentScript;
  var URL_SEARCH = (SCRIPT && SCRIPT.src ? SCRIPT.src : '/assets/js/contact-field.js')
    .replace(/\/assets\/js\/contact-field\.js.*$/, '/api/_shared/directory_search.php');
  var LIMIT = 8;
  var DELAY = 160;

  var menu = null;          // the one suggestion list, shown under the active field
  var active = null;        // { input, group, kind: 'name'|'company', items, index }
  var timer = null;
  var aborter = null;
  var cache = {};
  var filling = false;      // true while a pick fills the form (its events are ours)
  var seq = 0;

  // ---------- helpers ----------
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  /** The same comparison the server uses for names. */
  function key(s) {
    return String(s || '').toLowerCase().replace(/&/g, ' and ').replace(/[^a-z0-9]+/g, ' ').trim();
  }
  function companyKey(s) {
    return key(s).replace(/^the /, '').replace(/ (inc|incorporated|llc|l l c|ltd|limited|co|corp|corporation|company)$/, '').trim();
  }
  function groupOf(el) { return el && el.closest ? el.closest('[data-contact-group]') : null; }
  function field(group, name) { return group.querySelector('[data-contact="' + name + '"]'); }
  function val(group, name) { var el = field(group, name); return el ? String(el.value || '').trim() : ''; }
  function hidden(group) {
    var el = field(group, 'contact_id');
    if (!el) {
      el = document.createElement('input');
      el.type = 'hidden';
      el.setAttribute('data-contact', 'contact_id');
      el.name = 'directory_contact_id';
      group.appendChild(el);
    }
    return el;
  }
  function fire(el) {
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }
  function set(group, name, value) {
    var el = field(group, name);
    if (!el || value == null || String(value).trim() === '') return;
    if (el.type === 'checkbox') {
      var on = /^union/i.test(String(value).trim());
      if (el.checked !== on) { el.checked = on; fire(el); }
      return;
    }
    if (el.tagName === 'SELECT') {
      var want = String(value).toLowerCase();
      var opt = Array.prototype.find.call(el.options, function (o) { return o.value.toLowerCase() === want || o.text.toLowerCase() === want; });
      if (opt && el.value !== opt.value) { el.value = opt.value; fire(el); }
      return;
    }
    if (el.value !== String(value)) { el.value = String(value); fire(el); }
  }

  // ---------- the hint under the group ----------
  function hint(group, html, cls) {
    var el = group.querySelector('[data-contact-hint]');
    if (!el) {
      el = document.createElement('p');
      el.className = 'pcf-hint';
      el.setAttribute('data-contact-hint', '');
      el.setAttribute('aria-live', 'polite');
      group.appendChild(el);
    }
    el.className = 'pcf-hint' + (cls ? ' ' + cls : '');
    el.innerHTML = html || '';
    el.hidden = !html;
  }
  function showPicked(group) {
    var name = group.getAttribute('data-contact-picked') || '';
    var co = group.getAttribute('data-contact-picked-company') || '';
    hint(group, '<span class="pcf-dot" aria-hidden="true"></span>From the client directory: <strong>' + esc(name) + '</strong>' +
      (co ? ', ' + esc(co) : '') + ' <button type="button" class="pcf-link" data-contact-unpick>Not them?</button>', 'is-picked');
  }
  function clear(group, quiet) {
    var h = field(group, 'contact_id');
    if (h && h.value !== '') { h.value = ''; if (!quiet) fire(h); }
    group.removeAttribute('data-contact-picked');
    group.removeAttribute('data-contact-picked-company');
    hint(group, '');
  }

  // ---------- picking ----------
  function pick(group, item) {
    filling = true;
    try {
      if (item.type === 'company') {
        set(group, 'company', item.name);
        set(group, 'union', item.union_status);
        // The company's own details only go into empty fields, and only when no person is named.
        if (!val(group, 'name')) {
          ['phone', 'email', 'address', 'city', 'state', 'website'].forEach(function (f) { if (!val(group, f)) set(group, f, item[f]); });
        }
        var picked = group.getAttribute('data-contact-picked-company');
        if (picked && companyKey(picked) !== companyKey(item.name)) clear(group);
        else if (!val(group, 'name')) hint(group, '');
      } else {
        set(group, 'name', item.name);
        if (item.company) set(group, 'company', item.company);
        set(group, 'email', item.email || (field(group, 'name') ? '' : item.company_email));
        if (field(group, 'mobile')) { set(group, 'phone', item.phone || item.company_phone); set(group, 'mobile', item.mobile); }
        else set(group, 'phone', item.phone || item.mobile || item.company_phone);
        set(group, 'address', item.address || item.company_address);
        ['job_title', 'city', 'state', 'website'].forEach(function (f) { set(group, f, item[f]); });
        set(group, 'union', item.union_status);
        var h = hidden(group);
        if (h.value !== String(item.contact_id)) { h.value = String(item.contact_id); fire(h); }
        group.setAttribute('data-contact-picked', item.name);
        group.setAttribute('data-contact-picked-company', item.company || '');
        showPicked(group);
      }
    } finally {
      filling = false;
    }
  }

  // ---------- the list ----------
  function ensureMenu() {
    if (menu) return menu;
    menu = document.createElement('div');
    menu.className = 'pcf-menu';
    menu.id = 'pcf-menu';
    menu.setAttribute('role', 'listbox');
    menu.hidden = true;
    // Keep focus in the field while clicking the list.
    menu.addEventListener('mousedown', function (e) { e.preventDefault(); });
    menu.addEventListener('click', function (e) {
      var opt = e.target.closest('[data-i]');
      if (opt && active) choose(+opt.getAttribute('data-i'));
    });
    document.body.appendChild(menu);
    return menu;
  }
  function close() {
    if (menu) menu.hidden = true;
    if (active) {
      active.input.setAttribute('aria-expanded', 'false');
      active.input.removeAttribute('aria-activedescendant');
    }
  }
  function place() {
    if (!menu || menu.hidden || !active) return;
    var r = active.input.getBoundingClientRect();
    if (r.bottom < 0 || r.top > window.innerHeight || (r.width === 0 && r.height === 0)) { close(); return; }
    var width = Math.min(Math.max(r.width, 340), window.innerWidth - 16);
    var left = Math.min(r.left, window.innerWidth - width - 8);
    menu.style.width = width + 'px';
    menu.style.left = Math.max(8, left) + 'px';
    var below = window.innerHeight - r.bottom;
    var h = menu.offsetHeight;
    if (below < h + 12 && r.top > below) { menu.style.top = Math.max(8, r.top - h - 4) + 'px'; }
    else { menu.style.top = (r.bottom + 4) + 'px'; }
  }
  /** Roles other than the form's own (a GC form needn't say "General Contractor" on every line). */
  function roleText(roles, want) {
    var list = (roles || []).filter(function (r) { return r !== want; });
    if (!list.length) return '';
    var more = list.length > 2 ? '+' + (list.length - 2) : '';
    return list.slice(0, 2).map(function (r) { return '<span class="pcf-role">' + esc(r) + '</span>'; }).join('') + (more ? '<span class="pcf-role">' + more + '</span>' : '');
  }
  function draw(items, title) {
    ensureMenu();
    var want = active.group.getAttribute('data-contact-role') || '';
    var html = title ? '<div class="pcf-head" role="presentation">' + esc(title) + '</div>' : '';
    html += items.map(function (it, i) {
      var sub = it.type === 'company'
        ? ['Company', it.people ? it.people + (it.people === 1 ? ' person' : ' people') : '', it.phone].filter(Boolean)
        : [it.company, it.email, it.phone || it.mobile].filter(Boolean);
      return '<div class="pcf-opt' + (it.type === 'company' ? ' is-company' : '') + '" role="option" id="pcf-opt-' + i + '" data-i="' + i + '" aria-selected="false">' +
        '<span class="pcf-ico" aria-hidden="true">' + (it.type === 'company' ? '&#9638;' : esc((it.name || '?').charAt(0).toUpperCase())) + '</span>' +
        '<span class="pcf-text"><span class="pcf-name">' + esc(it.name) + (it.job_title ? ' <span class="pcf-title">' + esc(it.job_title) + '</span>' : '') + '</span>' +
        '<span class="pcf-sub">' + sub.map(esc).join(' &middot; ') + '</span></span>' +
        '<span class="pcf-roles">' + roleText(it.roles, want) + '</span></div>';
    }).join('');
    menu.innerHTML = html;
    menu.hidden = false;
    active.items = items;
    active.index = -1;
    active.input.setAttribute('aria-expanded', 'true');
    place();
  }
  function highlight(i) {
    if (!active || !menu || menu.hidden) return;
    var opts = menu.querySelectorAll('[data-i]');
    if (!opts.length) return;
    i = (i + opts.length) % opts.length;
    active.index = i;
    opts.forEach(function (o, n) { o.classList.toggle('is-active', n === i); o.setAttribute('aria-selected', n === i ? 'true' : 'false'); });
    active.input.setAttribute('aria-activedescendant', 'pcf-opt-' + i);
    opts[i].scrollIntoView({ block: 'nearest' });
  }
  function choose(i) {
    if (!active || !active.items || !active.items[i]) return;
    var group = active.group, input = active.input;
    pick(group, active.items[i]);
    close();
    input.focus();
  }

  // ---------- searching ----------
  function search(input) {
    var group = groupOf(input);
    var kind = input.getAttribute('data-contact');
    var q = String(input.value || '').trim();
    var company = kind === 'name' ? val(group, 'company') : '';
    var role = group.getAttribute('data-contact-role') || '';
    active = { input: input, group: group, kind: kind, items: [], index: -1 };

    // An empty name field with a company chosen lists that company's people.
    if (q.length < 2 && !(kind === 'name' && q === '' && company)) { close(); if (kind === 'name') nameHint(group, q, null); return; }
    var url = URL_SEARCH + '?limit=' + (kind === 'company' ? LIMIT + 4 : LIMIT) + '&q=' + encodeURIComponent(q) +
      '&role=' + encodeURIComponent(role) + (company ? '&company=' + encodeURIComponent(company) : '');
    var mine = ++seq;
    var done = function (results) {
      if (mine !== seq || document.activeElement !== input) return;
      var items = results;
      var title = '';
      if (kind === 'name') {
        items = results.filter(function (r) { return r.type === 'contact'; });
        if (q === '') title = 'People at ' + company;
      } else {
        // Company field: companies first, then a few people (picking one fills the person too).
        var cos = results.filter(function (r) { return r.type === 'company'; });
        var ppl = results.filter(function (r) { return r.type === 'contact'; }).slice(0, 3);
        items = cos.slice(0, LIMIT - Math.min(ppl.length, 3)).concat(ppl);
      }
      items = items.slice(0, LIMIT);
      if (kind === 'name') nameHint(group, q, results);
      if (!items.length) { close(); return; }
      draw(items, title);
    };
    // Recent answers are reused (people saved a moment ago show up after 20 s at most).
    var hit = cache[url];
    if (hit && Date.now() - hit.t < 20000) { done(hit.res); return; }
    if (aborter) aborter.abort();
    aborter = window.AbortController ? new AbortController() : null;
    fetch(url, { credentials: 'same-origin', signal: aborter ? aborter.signal : undefined })
      .then(function (r) { return r.ok ? r.json() : { results: [] }; })
      .then(function (j) { var res = (j && j.results) || []; cache[url] = { t: Date.now(), res: res }; done(res); })
      .catch(function () { /* offline or aborted: the field still works as a plain text box */ });
  }
  /** Under the name: new person, or "already in the directory". */
  function nameHint(group, q, results) {
    if (group.getAttribute('data-contact-picked')) return;
    if (!q || !results) { hint(group, ''); return; }
    var k = key(q);
    var same = results.filter(function (r) { return r.type === 'contact' && key(r.name) === k; });
    if (same.length) {
      hint(group, esc(same[0].name) + (same.length > 1 ? ' (' + same.length + ' people)' : '') + ' is already in the client directory. Choose them from the list to use their details.', 'is-match');
    } else if (!results.some(function (r) { return r.type === 'contact'; })) {
      hint(group, 'New person: added to the client directory when saved.', 'is-new');
    } else {
      hint(group, '');   // suggestions are showing: no verdict while they choose
    }
  }

  // ---------- events (delegated, so forms drawn later work too) ----------
  function contactInput(el) {
    if (!el || !el.getAttribute) return null;
    var k = el.getAttribute('data-contact');
    return (k === 'name' || k === 'company') && groupOf(el) && !el.readOnly && !el.disabled ? el : null;
  }
  document.addEventListener('focusin', function (e) {
    var input = contactInput(e.target);
    if (!input) return;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', 'pcf-menu');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('autocomplete', 'off');
    var group = groupOf(input);
    hidden(group);
    if (group.getAttribute('data-contact-picked') && !group.querySelector('[data-contact-hint]:not([hidden])')) showPicked(group);
    // Empty person field after a company: offer its people.
    if (input.getAttribute('data-contact') === 'name' && !input.value.trim() && val(group, 'company')) search(input);
  });
  document.addEventListener('input', function (e) {
    if (filling) return;
    var input = contactInput(e.target);
    if (!input) return;
    var group = groupOf(input);
    // Typing a different name drops the pick: it is somebody else now.
    var picked = group.getAttribute('data-contact-picked');
    if (picked && input.getAttribute('data-contact') === 'name' && key(input.value) !== key(picked)) clear(group);
    clearTimeout(timer);
    timer = setTimeout(function () { search(input); }, DELAY);
  });
  document.addEventListener('focusout', function (e) {
    if (active && e.target === active.input) { clearTimeout(timer); seq++; close(); }
  });
  // Capture phase: while the list is open, its keys don't reach the page (Escape closes the list, not the panel).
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
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-contact-unpick]');
    if (!b) return;
    var group = groupOf(b);
    if (group) { clear(group); var n = field(group, 'name'); if (n) n.focus(); }
  });
  window.addEventListener('resize', place);
  document.addEventListener('scroll', place, true);

  window.PortalContact = {
    clear: function (group) { if (group) clear(group, true); },
    /** For tests and pages: fill a group as if this directory entry was picked. */
    pick: pick
  };
})();
