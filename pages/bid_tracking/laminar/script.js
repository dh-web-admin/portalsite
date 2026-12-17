/**
 * Bid Tracking, Laminar version.
 *
 * Same workflow as the real page: bids move Bidding → Pending → Won / Lost /
 * Didn't bid → Completed, each project has GCs with one winner, and saves go
 * through the real page's API endpoints. What changes is the layout:
 *   - status tabs with counts, year chips, one search box
 *   - a lean table (more columns from the Columns menu), grouped by status
 *   - one side panel per bid: everything editable in place, one Save
 */
(function () {
  'use strict';

  var D = (function () {
    var el = document.getElementById('page-data');
    try { return el ? JSON.parse(el.textContent || '{}') : {}; } catch (e) { return {}; }
  })();
  var API = D.api || 'api/';
  var CAN_EDIT = !!D.canEdit;
  var BIDS = (D.bids || []).slice();
  var GCS = D.gcs || {};
  var REASONS = D.reasons || [];
  var TODAY = parseYmd(D.today) || startOfDay(new Date());

  // ---------- Status ----------
  var STATUSES = [
    { key: 'bidding',   label: 'Bidding',     save: 'bidding' },
    { key: 'pending',   label: 'Pending',     save: 'pending' },
    { key: 'won',       label: 'Won',         save: 'won' },
    { key: 'lost',      label: 'Lost',        save: 'lost' },
    { key: 'didntbid',  label: "Didn't bid",  save: "didn't bid" },
    { key: 'completed', label: 'Completed',   save: 'completed' }
  ];
  var STATUS_BY_KEY = {};
  STATUSES.forEach(function (s) { STATUS_BY_KEY[s.key] = s; });

  function statusKey(raw) {
    var k = String(raw == null ? '' : raw).toLowerCase().replace(/[^a-z0-9]/g, '');
    if (k === '') return 'pending';               // the real page shows blank as pending
    if (k === 'win') return 'won';
    if (k === 'didnt') return 'didntbid';
    return STATUS_BY_KEY[k] ? k : 'other';
  }
  function statusLabel(b) {
    var k = statusKey(b.status);
    return k === 'other' ? String(b.status) : STATUS_BY_KEY[k].label;
  }

  // ---------- Small helpers ----------
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function startOfDay(d) { return new Date(d.getFullYear(), d.getMonth(), d.getDate()); }
  function parseYmd(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || ''));
    if (!m) return null;
    var d = new Date(+m[1], +m[2] - 1, +m[3]);
    return isNaN(d) ? null : d;
  }
  function daysFromToday(d) { return Math.round((startOfDay(d) - TODAY) / 86400000); }
  function fmtDate(d) {
    return d ? d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '';
  }
  function relDays(n) {
    if (n === 0) return 'today';
    if (n === 1) return 'tomorrow';
    if (n === -1) return 'yesterday';
    return n > 0 ? 'in ' + n + ' days' : Math.abs(n) + ' days ago';
  }
  function money(v) {
    if (v == null || v === '') return null;
    var n = parseFloat(String(v).replace(/[$,\s]/g, ''));
    return isNaN(n) ? null : n;
  }
  function fmtMoney(n) {
    return n == null ? '' : '$' + n.toLocaleString('en-US', { maximumFractionDigits: 0 });
  }
  function projKey(v) {
    var k = String(v == null ? '' : v).trim().toLowerCase();
    var t = k.replace(/^0+/, '');
    return t === '' ? (k === '' ? '' : '0') : t;
  }
  function yearOf(b) {
    var m = /^(\d{2})/.exec(String(b.dhss_project_number || '').trim());
    return m ? m[1] : '';
  }
  function gcsFor(b) { return GCS[projKey(b.dhss_project_number)] || []; }
  function isWinner(g) { return g && (g.winner == 1 || g.winner === true); }
  function primaryGc(b) {
    var list = gcsFor(b);
    for (var i = 0; i < list.length; i++) if (isWinner(list[i])) return list[i];
    return list[0] || null;
  }
  function bidById(id) {
    for (var i = 0; i < BIDS.length; i++) if (String(BIDS[i].bid_id) === String(id)) return BIDS[i];
    return null;
  }
  function has(b, k) { return Object.prototype.hasOwnProperty.call(b, k); }
  function store(key, val) { try { if (val === undefined) return JSON.parse(localStorage.getItem(key) || 'null'); localStorage.setItem(key, JSON.stringify(val)); } catch (e) { return null; } }

  var ICON = {
    star: '<svg class="bts-ico" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z"/></svg>',
    link: '<svg class="bts-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>',
    pin: '<svg class="bts-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/></svg>'
  };

  var toastTimer = null;
  function toast(msg, isError) {
    var t = document.getElementById('btsToast');
    t.textContent = msg;
    t.classList.toggle('is-error', !!isError);
    t.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.hidden = true; }, isError ? 5000 : 2800);
  }

  function postJson(file, body) {
    return fetch(API + file, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
    }).then(readJson);
  }
  function postForm(file, fields) {
    var fd = new FormData();
    Object.keys(fields).forEach(function (k) { if (fields[k] != null) fd.append(k, fields[k]); });
    return fetch(API + file, { method: 'POST', credentials: 'same-origin', body: fd }).then(readJson);
  }
  function readJson(r) {
    return r.text().then(function (t) {
      var j = null;
      try { j = JSON.parse(t); } catch (e) { /* not JSON */ }
      if (!r.ok || !j || j.success === false) {
        throw new Error((j && (j.message || j.error)) || (r.status === 401 || r.status === 403 ? 'You are signed out or not allowed to edit.' : 'The server did not save that.'));
      }
      return j;
    });
  }

  // ---------- Columns ----------
  function moneyCell(v) { var n = money(v); return n == null ? '<span class="bts-dash">—</span>' : '<span class="bts-money">' + esc(fmtMoney(n)) + '</span>'; }
  function textCell(v) { return v == null || v === '' ? '<span class="bts-dash">—</span>' : esc(v); }

  var COLUMNS = [
    { key: 'status', label: 'Status', fixed: true, html: function (b) { return '<span class="bts-pill" data-st="' + statusKey(b.status) + '">' + esc(statusLabel(b)) + '</span>'; } },
    { key: 'number', label: 'Project #', fixed: true, html: function (b) { return '<span class="bts-num">' + textCell(b.dhss_project_number) + '</span>'; } },
    { key: 'project', label: 'Project', fixed: true, html: function (b) {
        var place = [b.project_city, b.project_state].filter(Boolean).join(', ');
        return '<span class="bts-name" title="' + esc(b.project_name) + '">' + esc(b.project_name || 'Untitled bid') + '</span>' +
               (place ? '<span class="bts-sub">' + esc(place) + '</span>' : '');
      } },
    { key: 'bid_date', label: 'Bid date', html: function (b) {
        var d = parseYmd(b.bid_date);
        if (!d) return '<span class="bts-dash">—</span>';
        var n = daysFromToday(d), k = statusKey(b.status), cls = '';
        if (k === 'bidding') cls = n < 0 ? 'bts-when-past' : (n <= 7 ? 'bts-when-soon' : '');
        var rel = (k === 'bidding' || k === 'pending') && Math.abs(n) <= 60 ? '<span class="bts-sub ' + cls + '">' + esc(relDays(n)) + '</span>' : '';
        return '<span>' + esc(fmtDate(d)) + '</span>' + rel;
      } },
    { key: 'gc', label: 'GC', html: function (b) {
        var list = gcsFor(b), g = primaryGc(b);
        if (!g) return '<span class="bts-dash">—</span>';
        var more = list.length > 1 ? '<span class="bts-gc-more">+' + (list.length - 1) + '</span>' : '';
        return (isWinner(g) ? '<span class="bts-winner-ico" title="Winner">' + ICON.star + '</span>' : '') + esc(g.general_contractor || g.general_contractor_name || '') + more;
      } },
    { key: 'client_win_price', label: 'Client win price', num: true, html: function (b) { var g = primaryGc(b); return moneyCell(g && isWinner(g) ? g.client_win_price : null); } },
    { key: 'total_price', label: 'Total price', num: true, html: function (b) { return moneyCell(b.total_price); } },
    { key: 'dh_stabilizer_price', label: 'DH stabilizer price', num: true, html: function (b) { return moneyCell(b.dh_stabilizer_price); } },
    { key: 'estimator', label: 'Estimator', html: function (b) { return textCell(b.estimator); } },
    // Off by default; switch on from the Columns menu.
    { key: 'project_county', label: 'County', optional: true, html: function (b) { return textCell(b.project_county); } },
    { key: 'project_address', label: 'Address', optional: true, html: function (b) { return textCell(b.project_address); } },
    { key: 'award_date', label: 'Award date', optional: true, html: function (b) { var d = parseYmd(b.award_date); return d ? esc(fmtDate(d)) : '<span class="bts-dash">—</span>'; } },
    { key: 'material_type', label: 'Material', optional: true, html: function (b) { return textCell(b.material_type); } },
    { key: 'project_square_yards', label: 'Square yards', optional: true, num: true, html: function (b) { return textCell(b.project_square_yards); } },
    { key: 'project_tons', label: 'Tons', optional: true, num: true, html: function (b) { return textCell(b.project_tons); } },
    { key: 'stabilizer_winner', label: 'Stabilizer winner', optional: true, html: function (b) { return textCell(b.stabilizer_winner); } },
    { key: 'stabilizer_bid_win_price', label: 'Stabilizer win price', optional: true, num: true, html: function (b) { return moneyCell(b.stabilizer_bid_win_price); } },
    { key: 'reason', label: 'Reason', optional: true, html: function (b) { return textCell(b.reason); } },
    { key: 'notes', label: 'Notes', optional: true, html: function (b) { return textCell(b.notes); } }
  ];
  var hiddenCols = store('bts.hiddenColumns') || null;
  if (!Array.isArray(hiddenCols)) hiddenCols = COLUMNS.filter(function (c) { return c.optional; }).map(function (c) { return c.key; });
  function visibleColumns() { return COLUMNS.filter(function (c) { return hiddenCols.indexOf(c.key) === -1; }); }

  // ---------- State ----------
  var state = {
    tab: 'all',          // 'all' or a status key
    year: '',            // '' = all years, else 2-digit prefix
    q: '',
    sort: store('bts.sort') || 'grouped',
    shown: {},           // rows shown per group (Show more)
    collapsed: {},
    openId: null
  };
  var PAGE = 25;

  // ---------- Filtering ----------
  function searchText(b) {
    if (b._search != null) return b._search;
    var parts = [b.dhss_project_number, b.project_name, b.project_city, b.project_county, b.project_state, b.project_address,
      b.estimator, b.notes, b.stabilizer_winner, b.material_type, b.reason, b.status];
    gcsFor(b).forEach(function (g) { parts.push(g.general_contractor, g.general_contractor_name, g.general_contractor_email, g.general_contractor_number); });
    b._search = parts.filter(Boolean).join(' ').toLowerCase();
    return b._search;
  }
  function inYear(b) { return !state.year || yearOf(b) === state.year; }
  function matchesQuery(b) {
    if (!state.q) return true;
    var hay = searchText(b);
    return state.q.split(/\s+/).every(function (w) { return hay.indexOf(w) !== -1; });
  }
  function baseSet() { return BIDS.filter(function (b) { return inYear(b) && matchesQuery(b); }); }
  function filtered() {
    return baseSet().filter(function (b) {
      if (state.tab !== 'all' && statusKey(b.status) !== state.tab) return false;
      return true;
    });
  }

  function byDate(dir) {
    return function (a, b) {
      var da = parseYmd(a.bid_date), db = parseYmd(b.bid_date);
      if (!da && !db) return 0;
      if (!da) return 1;            // no date last
      if (!db) return -1;
      return dir * (da - db);
    };
  }
  function sortList(list, mode) {
    var l = list.slice();
    if (mode === 'date_asc') l.sort(byDate(1));
    else if (mode === 'date_desc') l.sort(byDate(-1));
    else if (mode === 'num_desc') l.sort(function (a, b) { return String(b.dhss_project_number || '').localeCompare(String(a.dhss_project_number || ''), undefined, { numeric: true }); });
    else if (mode === 'name_asc') l.sort(function (a, b) { return String(a.project_name || '').localeCompare(String(b.project_name || '')); });
    return l;
  }
  // Open work soonest first; decided bids most recent first.
  function groupSort(key) { return key === 'bidding' || key === 'pending' ? 'date_asc' : 'date_desc'; }

  // ---------- Render: tabs and years ----------
  function renderTabs() {
    var set = baseSet();
    var counts = { all: set.length };
    set.forEach(function (b) { var k = statusKey(b.status); counts[k] = (counts[k] || 0) + 1; });
    var tabs = [{ key: 'all', label: 'All' }].concat(STATUSES);
    document.getElementById('btsTabs').innerHTML = tabs.map(function (t) {
      var on = state.tab === t.key;
      return '<button type="button" class="bts-tab' + (on ? ' is-active' : '') + '" data-tab="' + t.key + '"' + (t.key !== 'all' ? ' data-st="' + t.key + '"' : '') + ' aria-pressed="' + on + '">' +
        esc(t.label) + '<span class="bts-tab-count">' + (counts[t.key] || 0) + '</span></button>';
    }).join('');
  }
  function renderYears() {
    var years = {};
    BIDS.forEach(function (b) { var y = yearOf(b); if (y) years[y] = 1; });
    var list = Object.keys(years).sort().reverse().slice(0, 5);
    document.getElementById('btsYears').innerHTML = [''].concat(list).map(function (y) {
      return '<button type="button" class="bts-chip' + (state.year === y ? ' is-active' : '') + '" data-year="' + y + '" aria-pressed="' + (state.year === y) + '">' + (y ? '20' + y : 'All years') + '</button>';
    }).join('');
  }

  // ---------- Render: table ----------
  function rowHtml(b, cols) {
    return '<tr class="bts-row' + (String(state.openId) === String(b.bid_id) ? ' is-open' : '') + '" tabindex="0" data-id="' + esc(b.bid_id) + '">' +
      cols.map(function (c) { return '<td class="' + (c.num ? 'num' : '') + '">' + c.html(b) + '</td>'; }).join('') + '</tr>';
  }
  function moreHtml(groupKey, left, colCount) {
    return '<tr class="bts-more"><td colspan="' + colCount + '"><button type="button" class="bts-btn bts-btn-sm" data-more="' + groupKey + '">Show ' + Math.min(left, PAGE * 4) + ' more (' + left + ' left)</button></td></tr>';
  }

  function renderTable() {
    var cols = visibleColumns();
    document.getElementById('btsHead').innerHTML = cols.map(function (c) { return '<th class="' + (c.num ? 'num' : '') + '">' + esc(c.label) + '</th>'; }).join('');
    var list = filtered();
    var html = '';
    var grouped = state.sort === 'grouped' && state.tab === 'all';

    if (grouped) {
      STATUSES.concat([{ key: 'other', label: 'Other' }]).forEach(function (s) {
        var rows = list.filter(function (b) { return statusKey(b.status) === s.key; });
        if (!rows.length) return;
        rows = sortList(rows, groupSort(s.key));
        var collapsed = !!state.collapsed[s.key];
        html += '<tr class="bts-group' + (collapsed ? ' is-collapsed' : '') + '" data-group="' + s.key + '"><td colspan="' + cols.length + '">' +
          '<span class="bts-group-caret" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></span><span class="bts-group-label" data-st="' + s.key + '">' + esc(s.label) + '<span class="bts-group-count">' + rows.length + '</span></span></td></tr>';
        if (collapsed) return;
        var n = state.shown[s.key] || PAGE;
        rows.slice(0, n).forEach(function (b) { html += rowHtml(b, cols); });
        if (rows.length > n) html += moreHtml(s.key, rows.length - n, cols.length);
      });
    } else {
      var mode = state.sort === 'grouped' ? groupSort(state.tab) : state.sort;
      var rows = sortList(list, mode);
      var n = state.shown._flat || PAGE * 4;
      rows.slice(0, n).forEach(function (b) { html += rowHtml(b, cols); });
      if (rows.length > n) html += moreHtml('_flat', rows.length - n, cols.length);
    }
    document.getElementById('btsBody').innerHTML = html;
    document.getElementById('btsEmpty').hidden = list.length > 0;

    var sum = function (k) { return list.reduce(function (s, b) { return s + (money(b[k]) || 0); }, 0); };
    document.getElementById('btsFoot').innerHTML =
      '<span>Showing <strong>' + list.length + '</strong> of ' + BIDS.length + ' bids</span>' +
      '<span>Total price <strong>' + esc(fmtMoney(sum('total_price'))) + '</strong></span>' +
      '<span>DH stabilizer price <strong>' + esc(fmtMoney(sum('dh_stabilizer_price'))) + '</strong></span>';
  }

  function renderAll() { renderTabs(); renderYears(); renderTable(); }

  // ---------- Columns menu ----------
  function renderColumnsMenu() {
    var pop = document.getElementById('btsColumnsPop');
    pop.innerHTML = '<h4>Columns</h4>' + COLUMNS.map(function (c) {
      return '<label><input type="checkbox" data-col="' + c.key + '"' + (hiddenCols.indexOf(c.key) === -1 ? ' checked' : '') + (c.fixed ? ' disabled' : '') + '> ' + esc(c.label) + '</label>';
    }).join('') + '<button type="button" class="bts-menu-reset" data-reset>Reset to default</button>';
  }

  // ---------- Side panel ----------
  var draft = null;      // edited copy of the open bid
  var original = null;   // bid as last saved

  var SECTIONS = [
    { title: 'Project', fields: [
      { k: 'project_name', label: 'Project name', span: 2 },
      { k: 'dhss_project_number', label: 'Project number' },
      { k: 'estimator', label: 'Estimator' },
      { k: 'bid_date', label: 'Bid date', type: 'date' },
      { k: 'award_date', label: 'Award date', type: 'date' },
      { k: 'bid_tabs', label: 'Bid tabs link', span: 2, link: true }
    ] },
    { title: 'Location', fields: [
      { k: 'project_address', label: 'Address', span: 2 },
      { k: 'project_city', label: 'City' },
      { k: 'project_county', label: 'County' },
      { k: 'project_state', label: 'State' },
      { k: 'project_coordinates', label: 'Coordinates', map: true }
    ] },
    { title: 'Price and scope', fields: [
      { k: 'total_price', label: 'Total price', money: true },
      { k: 'dh_stabilizer_price', label: 'DH stabilizer price', money: true },
      { k: 'stabilizer_winner', label: 'Stabilizer winner' },
      { k: 'stabilizer_bid_win_price', label: 'Stabilizer bid win price', money: true },
      { k: 'material_type', label: 'Material type' },
      { k: 'project_square_yards', label: 'Square yards' },
      { k: 'project_tons', label: 'Tons' }
    ] }
  ];

  function fieldHtml(f, b) {
    if (!has(b, f.k)) return '';
    var v = b[f.k] == null ? '' : String(b[f.k]);
    if (f.type === 'date') v = v.slice(0, 10);
    var ro = CAN_EDIT ? '' : ' readonly';
    var input = '<input type="' + (f.type || 'text') + '" data-f="' + f.k + '" value="' + esc(v) + '"' + ro + (f.money ? ' inputmode="decimal"' : '') + '>';
    if (f.link) input = '<div class="bts-input-link">' + input + (v ? '<a href="' + esc(v) + '" target="_blank" rel="noopener" title="Open link">' + ICON.link + '</a>' : '') + '</div>';
    if (f.map) input = '<div class="bts-input-link">' + input + (v ? '<a href="https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(v) + '" target="_blank" rel="noopener" title="Open in Google Maps">' + ICON.pin + '</a>' : '') + '</div>';
    return '<label class="bts-field' + (f.span === 2 ? ' span-2' : '') + '" data-field="' + f.k + '"><span>' + esc(f.label) + '</span>' + input + '</label>';
  }

  function statusCardHtml(b) {
    var k = statusKey(b.status);
    var btns = STATUSES.map(function (s) {
      return '<button type="button" data-status="' + s.key + '" data-st="' + s.key + '" class="' + (k === s.key ? 'is-active' : '') + '"' + (CAN_EDIT ? '' : ' disabled') + '>' + esc(s.label) + '</button>';
    }).join('');
    var needsReason = k === 'lost' || k === 'didntbid';
    var reason = String(b.reason || '');
    var known = REASONS.indexOf(reason) !== -1;
    var reasonHtml = has(b, 'reason') ? '<div class="bts-reason"' + (needsReason ? '' : ' hidden') + '>' +
      '<label class="bts-field"><span>Reason</span><select data-reason' + (CAN_EDIT ? '' : ' disabled') + '><option value="">Choose a reason…</option>' +
      REASONS.map(function (r) { return '<option' + (r === reason ? ' selected' : '') + '>' + esc(r) + '</option>'; }).join('') +
      '<option value="__other"' + (reason && !known ? ' selected' : '') + '>Other…</option></select></label>' +
      '<label class="bts-field" style="margin-top:8px"' + (reason && !known ? '' : ' hidden') + ' data-reason-other-wrap><span>Other reason</span><input data-reason-other value="' + esc(known ? '' : reason) + '"' + (CAN_EDIT ? '' : ' readonly') + '></label></div>' : '';
    var hint = k === 'won' && statusKey(original.status) !== 'won'
      ? 'Saving as Won adds this project to the Project Checklist and tells the team.'
      : (k === 'bidding' ? 'Bids move to Pending on their own the night after the bid date.' : '');
    // Won: which GC won? It goes into the win email, the Project Checklist and Scheduling.
    // Shown for every Won bid, even one with no GCs yet: "Add a new GC" adds
    // the winner right here.
    var gcs = gcsFor(original || b);
    var winnerHtml = '';
    if (k === 'won' || k === 'completed') {
      var chosen = chosenWinnerId();
      winnerHtml = '<div class="bts-reason"><label class="bts-field" data-field="winner_gc"><span>Which GC won?</span>' +
        '<select data-winner' + (CAN_EDIT ? '' : ' disabled') + '><option value="">' + (gcs.length ? 'Choose the winning GC…' : 'No GCs on this bid yet') + '</option>' +
        gcs.map(function (g) { return '<option value="' + esc(g.id) + '"' + (String(g.id) === chosen ? ' selected' : '') + '>' + esc(g.general_contractor || g.general_contractor_name || ('GC #' + g.id)) + '</option>'; }).join('') +
        (CAN_EDIT ? '<option value="__new"' + (chosen === '__new' ? ' selected' : '') + '>+ Add a new GC as the winner…</option>' : '') +
        '</select></label>' + (chosen === '__new' ? newWinnerFormHtml(b) : '') + '</div>';
    }
    return '<section class="bts-card"><h3>Status</h3><div class="bts-status">' + btns + '</div>' + reasonHtml + winnerHtml +
      (hint ? '<p class="bts-hint">' + esc(hint) + '</p>' : '') + '</section>';
  }

  function gcCardHtml(g) {
    var w = isWinner(g);
    var meta = [g.general_contractor_name, g.general_contractor_number,
      g.general_contractor_email ? '<a href="mailto:' + esc(g.general_contractor_email) + '">' + esc(g.general_contractor_email) + '</a>' : '',
      g.general_contractor_address].filter(Boolean).map(function (m) { return '<span>' + (String(m).indexOf('<a ') === 0 ? m : esc(m)) + '</span>'; }).join('');
    var price = money(g.client_win_price);
    var actions = CAN_EDIT ? '<div class="bts-gc-actions">' +
      (w ? '<button type="button" class="bts-btn bts-btn-sm" data-gc-unwin="' + esc(g.id) + '">' + ICON.star + 'Remove winner</button>'
         : '<button type="button" class="bts-btn bts-btn-sm" data-gc-win="' + esc(g.id) + '">' + ICON.star + 'Set as winner</button>') +
      '<button type="button" class="bts-btn bts-btn-sm" data-gc-edit="' + esc(g.id) + '">Edit</button>' +
      '<button type="button" class="bts-btn bts-btn-sm bts-btn-danger" data-gc-del="' + esc(g.id) + '">Remove</button></div>' : '';
    return '<div class="bts-gc' + (w ? ' is-winner' : '') + '" data-gc="' + esc(g.id) + '">' +
      '<div class="bts-gc-name">' + esc(g.general_contractor || '(no company)') +
        (w ? ' <span class="bts-tag bts-tag-win">Winner</span>' : '') + (g.is_union == 1 ? ' <span class="bts-tag">Union</span>' : '') + '</div>' +
      '<div class="bts-gc-price">' + (price != null ? esc(fmtMoney(price)) : '') + '</div>' +
      '<div class="bts-gc-meta">' + meta + '</div>' + actions + '</div>';
  }
  // The person and company fields are the shared contact field
  // (assets/js/contact-field.js): typing suggests people already in the client
  // directory, and the one picked is sent as directory_contact_id.
  var GC_ROLE = 'General Contractor';
  function gcFormHtml(g) {
    g = g || {};
    var f = function (k, label, span, contact) {
      return '<label class="bts-field' + (span ? ' span-2' : '') + '"><span>' + label + '</span><input data-g="' + k + '"' +
        (contact ? ' data-contact="' + contact + '"' : '') + ' value="' + esc(g[k] == null ? '' : g[k]) + '"></label>';
    };
    return '<div class="bts-gc-form" data-gc-form="' + esc(g.id || '') + '"><div class="bts-grid" data-contact-group data-contact-role="' + GC_ROLE + '">' +
      f('general_contractor', 'Company', false, 'company') + f('general_contractor_name', 'Contact name', false, 'name') +
      f('general_contractor_number', 'Phone', false, 'phone') + f('general_contractor_email', 'Email', false, 'email') +
      f('general_contractor_address', 'Address', true, 'address') + f('client_win_price', 'Client win price') +
      '<label class="bts-check"><input type="checkbox" data-g="is_union" data-contact="union"' + (g.is_union == 1 ? ' checked' : '') + '> Union</label>' +
      '<input type="hidden" data-g="directory_contact_id" data-contact="contact_id" value="">' +
      '</div><div class="bts-row-end"><button type="button" class="bts-btn bts-btn-sm" data-gc-cancel>Cancel</button>' +
      '<button type="button" class="bts-btn bts-btn-sm bts-btn-primary" data-gc-save>' + (g.id ? 'Save GC' : 'Add GC') + '</button></div></div>';
  }
  function gcSectionHtml(b) {
    var list = gcsFor(b).slice().sort(function (a, c) { return (isWinner(c) ? 1 : 0) - (isWinner(a) ? 1 : 0); });
    var body = list.length ? list.map(gcCardHtml).join('') : '<p class="bts-hint" style="margin:0">No GCs yet.</p>';
    var add = CAN_EDIT && String(b.dhss_project_number || '').trim() !== ''
      ? '<button type="button" class="bts-btn bts-btn-sm" data-gc-add>+ Add GC</button>'
      : '';
    var note = String(b.dhss_project_number || '').trim() === '' ? '<p class="bts-hint">GCs are linked by project number. Add one to this bid first.</p>' : '';
    return '<section class="bts-card"><h3><span>GC<span class="bts-nocase">s</span></span><span>' + add + '</span></h3><div class="bts-gcs" data-gcs>' + body + '</div>' + note + '</section>';
  }

  function openPanel(id) {
    var b = bidById(id);
    if (!b) return;
    if (!confirmDiscard()) return;
    original = b;
    draft = JSON.parse(JSON.stringify(b));
    state.openId = b.bid_id;
    drawPanel();
    showPanel(true);
    highlightOpenRow();
  }

  function drawPanel() {
    var b = draft;
    document.getElementById('btsPanelKicker').innerHTML =
      '<span class="bts-pill" data-st="' + statusKey(original.status) + '">' + esc(statusLabel(original)) + '</span>' +
      (b.dhss_project_number ? '<span>#' + esc(b.dhss_project_number) + '</span>' : '');
    document.getElementById('btsPanelTitle').textContent = original.project_name || 'Untitled bid';
    var html = statusCardHtml(b);
    SECTIONS.forEach(function (s) {
      var inner = s.fields.map(function (f) { return fieldHtml(f, b); }).join('');
      if (inner) html += '<section class="bts-card"><h3>' + esc(s.title) + '</h3><div class="bts-grid">' + inner + '</div></section>';
    });
    html += gcSectionHtml(b);
    if (has(b, 'notes')) {
      html += '<section class="bts-card"><h3>Notes</h3><label class="bts-field" data-field="notes"><textarea data-f="notes"' + (CAN_EDIT ? '' : ' readonly') + '>' + esc(b.notes || '') + '</textarea></label></section>';
    }
    document.getElementById('btsPanelBody').innerHTML = html;
    drawPanelFoot();
  }

  // Inline form for adding the winning GC from the status card.
  function newWinnerFormHtml(b) {
    var v = draft._newGc || {};
    var f = function (key, label, span, contact) {
      return '<label class="bts-field' + (span ? ' span-2' : '') + '"><span>' + label + '</span><input data-newgc="' + key + '"' +
        (contact ? ' data-contact="' + contact + '"' : '') + ' value="' + esc(v[key] || '') + '"></label>';
    };
    var noNumber = String(b.dhss_project_number || '').trim() === '';
    return '<div class="bts-grid" style="margin-top:10px" data-contact-group data-contact-role="' + GC_ROLE + '">' +
      f('general_contractor', 'Company *', false, 'company') + f('general_contractor_name', 'Contact name', false, 'name') +
      f('general_contractor_number', 'Phone', false, 'phone') + f('general_contractor_email', 'Email', false, 'email') +
      f('client_win_price', 'Client win price') +
      '<input type="hidden" data-newgc="directory_contact_id" data-contact="contact_id" value="' + esc(v.directory_contact_id || '') + '"></div>' +
      (noNumber ? '<p class="bts-hint bts-hint-warn">GCs are linked by project number, and this bid has none yet. ' +
        '<button type="button" class="bts-btn bts-btn-sm" data-use-next>Use the next number</button> or type one under Project.</p>' : '');
  }

  function currentWinnerId() {
    var g = original ? gcsFor(original).filter(isWinner)[0] : null;
    return g ? String(g.id) : '';
  }
  function chosenWinnerId() {
    return draft && draft._winner !== undefined ? draft._winner : currentWinnerId();
  }
  function changes() {
    var out = {};
    if (!draft || !original) return out;
    // The winning GC is saved separately (set_winner), but counts as a change.
    if (draft._winner !== undefined && draft._winner !== currentWinnerId()) out.winner_gc = draft._winner;
    if (draft._winner === '__new') out.winner_gc = '__new';
    Object.keys(draft).forEach(function (k) {
      if (k.charAt(0) === '_') return;
      var a = original[k] == null ? '' : String(original[k]);
      var c = draft[k] == null ? '' : String(draft[k]);
      if (k === 'bid_date' || k === 'award_date') { a = a.slice(0, 10); c = c.slice(0, 10); }
      if (a !== c) out[k] = draft[k];
    });
    return out;
  }
  function drawPanelFoot() {
    var n = Object.keys(changes()).length;
    var foot = document.getElementById('btsPanelFoot');
    if (!CAN_EDIT) { foot.innerHTML = '<span class="bts-hint" style="margin:0">You can view this bid. Ask an admin for edit access.</span>'; return; }
    foot.innerHTML =
      '<button type="button" class="bts-btn bts-btn-danger" data-delete>Delete bid</button><span class="bts-spacer"></span>' +
      (n ? '<span class="bts-dirty-note">' + n + ' unsaved change' + (n > 1 ? 's' : '') + '</span>' : '') +
      '<button type="button" class="bts-btn" data-discard' + (n ? '' : ' disabled') + '>Discard</button>' +
      '<button type="button" class="bts-btn bts-btn-primary" data-save' + (n ? '' : ' disabled') + '>Save changes</button>';
    document.querySelectorAll('#btsPanelBody [data-field]').forEach(function (el) {
      el.classList.toggle('is-changed', Object.prototype.hasOwnProperty.call(changes(), el.getAttribute('data-field')));
    });
  }

  function showPanel(on) {
    var p = document.getElementById('btsPanel');
    p.classList.toggle('is-open', on);
    p.setAttribute('aria-hidden', on ? 'false' : 'true');
    document.getElementById('btsScrim').hidden = !on;
    if (on) setTimeout(function () { var f = p.querySelector('input:not([readonly]), select, textarea'); if (f && !draft._new) document.getElementById('btsPanelClose').focus(); else if (f) f.focus(); }, 210);
  }
  function confirmDiscard() {
    if (!draft) return true;
    var n = Object.keys(draft._new ? newChanges() : changes()).length;
    return !n || window.confirm('Discard your unsaved changes?');
  }
  function closePanel() {
    if (!confirmDiscard()) return;
    draft = original = null;
    state.openId = null;
    showPanel(false);
    highlightOpenRow();
  }
  function highlightOpenRow() {
    document.querySelectorAll('#btsBody .bts-row').forEach(function (r) {
      r.classList.toggle('is-open', String(r.getAttribute('data-id')) === String(state.openId));
    });
  }

  function saveBid() {
    var diff = changes();
    if (!Object.keys(diff).length) return;
    var k = statusKey(draft.status);
    if ((k === 'lost' || k === 'didntbid') && has(draft, 'reason') && !String(draft.reason || '').trim()) {
      if (!window.confirm('No reason chosen for this ' + STATUS_BY_KEY[k].label.toLowerCase() + ' bid. Save anyway?')) return;
    }
    var focusWinner = function (sel) {
      var el = document.querySelector('#btsPanelBody ' + sel);
      if (el) { el.scrollIntoView({ block: 'center' }); el.focus(); }
    };
    var justWon = k === 'won' && statusKey(original.status) !== 'won';
    if (justWon && !chosenWinnerId()) {
      var msg = gcsFor(original).length
        ? 'Which GC won? Choose one under the status so the win email and Project Checklist show it.'
        : 'This bid has no GCs yet. Choose "+ Add a new GC as the winner" under the status so the win email and Project Checklist show who won.';
      if (!window.confirm(msg + '\n\nSave without a winner?')) { focusWinner('[data-winner]'); return; }
    }
    var winnerChange = Object.prototype.hasOwnProperty.call(diff, 'winner_gc') ? diff.winner_gc : null;
    delete diff.winner_gc;
    var newGc = null;
    if (winnerChange === '__new') {
      newGc = draft._newGc || {};
      if (!String(newGc.general_contractor || '').trim()) { toast('Enter the winning GC\'s company.', true); focusWinner('[data-newgc="general_contractor"]'); return; }
      if (!String(draft.dhss_project_number || '').trim()) { toast('Give this bid a project number first. GCs are linked by it.', true); focusWinner('[data-use-next], [data-f="dhss_project_number"]'); return; }
    }
    var body = { bid_id: original.bid_id };
    Object.keys(diff).forEach(function (f) { body[f] = diff[f]; });
    var btn = document.querySelector('#btsPanelFoot [data-save]');
    if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }
    var oldKey = projKey(original.dhss_project_number);
    // Order matters: a new project number first (the GC is linked by it), then
    // the winner, then the rest, so the win email and checklist can name the GC.
    var num = String(draft.dhss_project_number || '').trim();
    var numberStep = Promise.resolve();
    if (newGc && Object.prototype.hasOwnProperty.call(diff, 'dhss_project_number')) {
      numberStep = postJson('update_bid.php', { bid_id: original.bid_id, dhss_project_number: num }).then(function (j) {
        var t = bidById(original.bid_id);
        if (t && j.bid) t.dhss_project_number = j.bid.dhss_project_number;
        delete diff.dhss_project_number; delete body.dhss_project_number;
      });
    }
    var winnerStep = numberStep.then(function () {
      if (winnerChange === null) return;
      var req = newGc
        ? postForm('add_general_contractor.php', {
            dhss_project_number: num, general_contractor: String(newGc.general_contractor || '').trim(),
            general_contractor_name: newGc.general_contractor_name || '', general_contractor_number: newGc.general_contractor_number || '',
            general_contractor_email: newGc.general_contractor_email || '', client_win_price: newGc.client_win_price || '', winner: 1,
            directory_contact_id: newGc.directory_contact_id || '' })
        : postForm('set_winner_general_contractor.php', winnerChange ? { id: winnerChange } : { dhss_project_number: String(original.dhss_project_number || '').trim() });
      return req.then(function () { return refreshGcs({ dhss_project_number: newGc ? num : original.dhss_project_number }); });
    });
    winnerStep.then(function () {
      if (!Object.keys(diff).length) return { bid: null, winnerOnly: true };
      return postJson('update_bid.php', body);
    }).then(function (j) {
      var row = j.bid || null;
      var target = bidById(original.bid_id);
      if (row && target) {
        delete row.created_at; delete row.updated_at;
        Object.keys(target).forEach(function (key) { if (key.charAt(0) !== '_') delete target[key]; });
        Object.assign(target, row);
      } else if (target) {
        Object.assign(target, diff);
        if (winnerChange !== null && !newGc) target.client_winner = winnerChange || null;
      }
      delete target._search;
      // Project number changed: its GCs are looked up again under the new number.
      if (projKey(target.dhss_project_number) !== oldKey) refreshGcs(target);
      original = target;
      draft = JSON.parse(JSON.stringify(target));
      drawPanel();
      renderAll();
      toast(j.created_project ? 'Saved. Marked won and added to the Project Checklist.' : 'Saved.');
    }).catch(function (e) {
      toast(e.message || 'Could not save.', true);
      drawPanelFoot();
    });
  }

  // Same choice as the classic page: this bid only, or every bid and GC that
  // shares its project number (delete_project_by_dhss.php). The Project
  // Checklist is not touched by either.
  function sameNumber(a, num) { return String(a.dhss_project_number || '').trim().toLowerCase() === num.toLowerCase(); }
  function chooseDelete() {
    var num = String(original.dhss_project_number || '').trim();
    var bidCount = num ? BIDS.filter(function (b) { return sameNumber(b, num); }).length : 1;
    var gcCount = gcsFor(original).length;
    return new Promise(function (resolve) {
      var scrim = document.createElement('div');
      scrim.className = 'bts-dialog-scrim';
      scrim.innerHTML = '<div class="bts-dialog" role="alertdialog" aria-labelledby="btsDelTitle">' +
        '<h3 id="btsDelTitle">Delete "' + esc(original.project_name || 'this bid') + '"?</h3><p>This cannot be undone.</p>' +
        (bidCount > 1
          ? '<button type="button" class="bts-btn bts-btn-danger" data-choice="bid">Delete only this bid' +
              '<small>The project and its GCs stay: ' + (bidCount - 1) + ' other bid' + (bidCount > 2 ? 's use' : ' uses') + ' number ' + esc(num) + '.</small></button>' +
            '<button type="button" class="bts-btn bts-btn-danger" data-choice="project">Delete all ' + bidCount + ' bids of project ' + esc(num) +
              '<small>' + (gcCount ? 'Its ' + gcCount + (gcCount === 1 ? ' GC is' : ' GCs are') + ' removed too. ' : '') + 'Contacts stay in the client directory.</small></button>'
          : '<button type="button" class="bts-btn bts-btn-danger" data-choice="bid">Delete bid' +
              (gcCount ? '<small>Its ' + gcCount + (gcCount === 1 ? ' GC is' : ' GCs are') + ' removed from project ' + esc(num) + '. Their contacts stay in the client directory.</small>' : '') + '</button>') +
        '<button type="button" class="bts-btn bts-dialog-cancel" data-choice="">Cancel</button></div>';
      function done(choice) { document.removeEventListener('keydown', onKey, true); scrim.remove(); resolve(choice || null); }
      function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); done(null); } }
      scrim.addEventListener('click', function (e) {
        if (e.target === scrim) return done(null);
        var b = e.target.closest('[data-choice]');
        if (b) done(b.getAttribute('data-choice'));
      });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(scrim);
      scrim.querySelector('.bts-dialog-cancel').focus();
    });
  }

  function deleteBid() {
    chooseDelete().then(function (choice) {
      if (choice === 'project') deleteProject();
      else if (choice === 'bid') deleteOneBid();
    });
  }
  function deleteProject() {
    var num = String(original.dhss_project_number || '').trim();
    postForm('delete_project_by_dhss.php', { dhss_project_number: num }).then(function () {
      var n = BIDS.filter(function (b) { return sameNumber(b, num); }).length;
      BIDS = BIDS.filter(function (b) { return !sameNumber(b, num); });
      delete GCS[projKey(num)];
      draft = original = null; state.openId = null;
      showPanel(false);
      renderAll();
      toast('Project ' + num + ' deleted (' + n + ' bid' + (n === 1 ? '' : 's') + ').');
    }).catch(function (e) { toast(e.message || 'Could not delete the project.', true); });
  }
  function deleteOneBid() {
    postForm('delete_bid.php', { bid_id: original.bid_id }).then(function (j) {
      // The server removes the bid's GCs and unlinks the number from the client
      // directory, unless another bid shares the number.
      if (j && j.gcs_deleted) delete GCS[projKey(original.dhss_project_number)];
      BIDS = BIDS.filter(function (b) { return String(b.bid_id) !== String(original.bid_id); });
      draft = original = null; state.openId = null;
      showPanel(false);
      renderAll();
      toast(j && j.gcs_deleted ? 'Bid and its GCs deleted.' : 'Bid deleted.');
    }).catch(function (e) { toast(e.message || 'Could not delete.', true); });
  }

  // ---------- GCs (these save straight away, as on the current page) ----------
  function refreshGcs(b) {
    var num = String(b.dhss_project_number || '').trim();
    if (!num) return Promise.resolve();
    return fetch(API + 'get_general_contractors.php?dhss_project_number=' + encodeURIComponent(num), { credentials: 'same-origin' })
      .then(readJson).then(function (j) {
        var list = (j.contractors || []).slice().sort(function (a, c) { return (isWinner(c) ? 1 : 0) - (isWinner(a) ? 1 : 0) || (a.id - c.id); });
        GCS[projKey(num)] = list;
        BIDS.forEach(function (x) { if (projKey(x.dhss_project_number) === projKey(num)) delete x._search; });
      });
  }
  function redrawStatusCard() {
    var stCard = document.querySelector('#btsPanelBody .bts-status');
    if (stCard && draft) stCard.closest('.bts-card').outerHTML = statusCardHtml(draft);
    drawPanelFoot();
  }
  function useNextNumber() {
    fetch(API + 'get_next_project_number.php', { credentials: 'same-origin' }).then(readJson).then(function (j) {
      if (!j.suggested || !draft) return;
      draft.dhss_project_number = String(j.suggested);
      var el = document.querySelector('#btsPanelBody [data-f="dhss_project_number"]');
      if (el) el.value = draft.dhss_project_number;
      redrawStatusCard();
      toast('Project number ' + j.suggested + ' will be saved with this bid.');
    }).catch(function () { toast('Could not get the next number. Type one under Project.', true); });
  }

  function redrawGcs() {
    var sec = document.querySelector('#btsPanelBody [data-gcs]');
    if (sec) sec.closest('.bts-card').outerHTML = gcSectionHtml(draft);
    // The status card's "Which GC won?" list follows the GCs.
    if (draft && !draft._new) {
      if (draft._winner !== undefined && draft._winner === currentWinnerId()) delete draft._winner;
      var stCard = document.querySelector('#btsPanelBody .bts-status');
      if (stCard) stCard.closest('.bts-card').outerHTML = statusCardHtml(draft);
      drawPanelFoot();
    }
    renderTable();
    highlightOpenRow();
  }
  function gcById(id) {
    var list = gcsFor(original);
    for (var i = 0; i < list.length; i++) if (String(list[i].id) === String(id)) return list[i];
    return null;
  }
  function readGcForm(form) {
    var v = {};
    form.querySelectorAll('[data-g]').forEach(function (el) {
      v[el.getAttribute('data-g')] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value.trim();
    });
    return v;
  }
  function saveGcForm(form) {
    var id = form.getAttribute('data-gc-form');
    var v = readGcForm(form);
    if (!v.general_contractor) { toast('Enter the GC company.', true); return; }
    var num = String(original.dhss_project_number || '').trim();
    var fields = Object.assign({ dhss_project_number: num }, v);
    var req;
    if (id) {
      var g = gcById(id) || {};
      fields.id = id;
      fields.winner = isWinner(g) ? 1 : 0;   // the endpoint overwrites winner, so send the current value
      req = postForm('update_general_contractor.php', fields);
    } else {
      fields.winner = 0;
      req = postForm('add_general_contractor.php', fields);
    }
    req.then(function () { return refreshGcs(original); })
      .then(function () { redrawGcs(); toast(id ? 'GC saved.' : 'GC added.'); })
      .catch(function (e) { toast(e.message || 'Could not save the GC.', true); });
  }
  function setWinner(id) {
    postForm('set_winner_general_contractor.php', { id: id, dhss_project_number: String(original.dhss_project_number || '').trim() })
      .then(function () { return refreshGcs(original); })
      .then(function () { redrawGcs(); toast('Winner updated.'); })
      .catch(function (e) { toast(e.message || 'Could not set the winner.', true); });
  }
  // Undo "Set as winner": the project has one winner, so clearing the project
  // clears this GC (and the bid's client_winner).
  function unsetWinner() {
    postForm('set_winner_general_contractor.php', { dhss_project_number: String(original.dhss_project_number || '').trim() })
      .then(function () { return refreshGcs(original); })
      .then(function () { redrawGcs(); toast('Winner removed.'); })
      .catch(function (e) { toast(e.message || 'Could not remove the winner.', true); });
  }
  function removeGc(id) {
    var g = gcById(id);
    if (!window.confirm('Remove ' + ((g && g.general_contractor) || 'this GC') + ' from this project?')) return;
    postForm('delete_general_contractor.php', { id: id })
      .then(function () { return refreshGcs(original); })
      .then(function () { redrawGcs(); toast('GC removed.'); })
      .catch(function (e) { toast(e.message || 'Could not remove the GC.', true); });
  }

  // ---------- New bid ----------
  var NEW_FIELDS = [
    { k: 'project_name', label: 'Project name', span: 2, required: true },
    { k: 'dhss_project_number', label: 'Project number' },
    { k: 'bid_date', label: 'Bid date', type: 'date' },
    { k: 'project_address', label: 'Address', span: 2 },
    { k: 'project_city', label: 'City' },
    { k: 'project_county', label: 'County' },
    { k: 'project_state', label: 'State' },
    { k: 'project_coordinates', label: 'Coordinates' }
  ];
  function newChanges() {
    var out = {};
    NEW_FIELDS.forEach(function (f) { if (draft && draft[f.k] && f.k !== 'dhss_project_number') out[f.k] = draft[f.k]; });
    return out;
  }
  function openNew() {
    if (!CAN_EDIT || !confirmDiscard()) return;
    draft = { _new: true, status: 'bidding' };
    original = { status: 'bidding' };
    state.openId = null;
    highlightOpenRow();
    document.getElementById('btsPanelKicker').innerHTML = '<span class="bts-pill" data-st="bidding">Bidding</span>';
    document.getElementById('btsPanelTitle').textContent = 'New bid';
    var fields = NEW_FIELDS.map(function (f) {
      return '<label class="bts-field' + (f.span === 2 ? ' span-2' : '') + '"><span>' + esc(f.label) + (f.required ? ' *' : '') + '</span>' +
        '<input type="' + (f.type || 'text') + '" data-f="' + f.k + '"' + (f.required ? ' required' : '') + '></label>';
    }).join('');
    document.getElementById('btsPanelBody').innerHTML =
      '<section class="bts-card"><h3>New bid</h3><div class="bts-grid">' + fields + '</div>' +
      '<p class="bts-hint">After it is created you can add GCs, prices and notes.</p></section>';
    document.getElementById('btsPanelFoot').innerHTML = '<span class="bts-spacer"></span>' +
      '<button type="button" class="bts-btn" data-cancel-new>Cancel</button>' +
      '<button type="button" class="bts-btn bts-btn-primary" data-create>Create bid</button>';
    showPanel(true);
    fetch(API + 'get_next_project_number.php', { credentials: 'same-origin' }).then(readJson).then(function (j) {
      var el = document.querySelector('#btsPanelBody [data-f="dhss_project_number"]');
      if (el && !el.value && j.suggested) { el.value = j.suggested; draft.dhss_project_number = j.suggested; }
    }).catch(function () { /* the number can be typed */ });
  }
  function createBid() {
    if (!String(draft.project_name || '').trim()) { toast('Enter a project name.', true); return; }
    var body = { status: 'bidding' };
    NEW_FIELDS.forEach(function (f) { if (draft[f.k]) body[f.k] = String(draft[f.k]).trim(); });
    postJson('create_project.php', body).then(function (j) {
      var p = j.project || {};
      var row = Object.assign({}, body, p);
      // Use the row the server returned; fill any column it did not mention.
      if (BIDS[0]) Object.keys(BIDS[0]).forEach(function (k) { if (!has(row, k)) row[k] = null; });
      delete row.created_at; delete row.updated_at;
      BIDS.unshift(row);
      draft = null;
      renderAll();
      toast('Bid created.');
      openPanel(row.bid_id);
    }).catch(function (e) { toast(e.message || 'Could not create the bid.', true); });
  }

  // ---------- Events ----------
  function on(id, ev, fn) { var el = document.getElementById(id); if (el) el.addEventListener(ev, fn); }

  on('btsTabs', 'click', function (e) {
    var t = e.target.closest('[data-tab]'); if (!t) return;
    state.tab = t.getAttribute('data-tab'); state.shown = {};
    renderAll();
  });
  on('btsYears', 'click', function (e) {
    var t = e.target.closest('[data-year]'); if (!t) return;
    state.year = t.getAttribute('data-year'); state.shown = {};
    renderAll();
  });
  var qTimer = null;
  on('btsSearch', 'input', function (e) {
    clearTimeout(qTimer);
    var v = e.target.value;
    qTimer = setTimeout(function () { state.q = v.trim().toLowerCase(); state.shown = {}; renderAll(); }, 120);
  });
  on('btsSort', 'change', function (e) { state.sort = e.target.value; store('bts.sort', state.sort); state.shown = {}; renderTable(); });
  on('btsPrint', 'click', function () { window.print(); });
  on('btsNew', 'click', openNew);

  on('btsBody', 'click', function (e) {
    var more = e.target.closest('[data-more]');
    if (more) { var g = more.getAttribute('data-more'); state.shown[g] = (state.shown[g] || (g === '_flat' ? PAGE * 4 : PAGE)) + PAGE * 4; renderTable(); return; }
    var grp = e.target.closest('[data-group]');
    if (grp) { var k = grp.getAttribute('data-group'); state.collapsed[k] = !state.collapsed[k]; renderTable(); return; }
    var row = e.target.closest('.bts-row');
    if (row) openPanel(row.getAttribute('data-id'));
  });
  on('btsBody', 'keydown', function (e) {
    var row = e.target.closest('.bts-row'); if (!row) return;
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openPanel(row.getAttribute('data-id')); }
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      var rows = Array.prototype.slice.call(document.querySelectorAll('#btsBody .bts-row'));
      var i = rows.indexOf(row) + (e.key === 'ArrowDown' ? 1 : -1);
      if (rows[i]) rows[i].focus();
    }
  });

  // Columns menu
  on('btsColumnsBtn', 'click', function (e) {
    e.stopPropagation();
    var pop = document.getElementById('btsColumnsPop');
    var open = pop.hidden;
    document.getElementById('btsEmailPop').hidden = true;
    if (open) renderColumnsMenu();
    pop.hidden = !open;
    e.currentTarget.setAttribute('aria-expanded', String(open));
  });
  on('btsColumnsPop', 'click', function (e) { e.stopPropagation(); if (e.target.closest('[data-reset]')) { hiddenCols = COLUMNS.filter(function (c) { return c.optional; }).map(function (c) { return c.key; }); store('bts.hiddenColumns', hiddenCols); renderColumnsMenu(); renderTable(); } });
  on('btsColumnsPop', 'change', function (e) {
    var k = e.target.getAttribute('data-col'); if (!k) return;
    hiddenCols = hiddenCols.filter(function (x) { return x !== k; });
    if (!e.target.checked) hiddenCols.push(k);
    store('bts.hiddenColumns', hiddenCols);
    renderTable();
  });
  document.addEventListener('click', function () {
    [['btsColumnsPop', 'btsColumnsBtn'], ['btsEmailPop', 'btsEmailBtn']].forEach(function (p) {
      var pop = document.getElementById(p[0]);
      if (pop && !pop.hidden) { pop.hidden = true; document.getElementById(p[1]).setAttribute('aria-expanded', 'false'); }
    });
  });

  // Email settings: your own daily bid update and win emails (same API as the
  // classic page's bell). Both off = emails off.
  function emailNote(t) { document.getElementById('btsEmailNote').textContent = t || ''; }
  on('btsEmailBtn', 'click', function (e) {
    e.stopPropagation();
    var pop = document.getElementById('btsEmailPop');
    var opening = pop.hidden;
    document.getElementById('btsColumnsPop').hidden = true;
    pop.hidden = !opening;
    e.currentTarget.setAttribute('aria-expanded', String(opening));
    if (!opening) return;
    var daily = document.getElementById('btsEmailDaily'), win = document.getElementById('btsEmailWin');
    daily.disabled = win.disabled = true;
    emailNote('Loading your settings…');
    fetch(API + 'get_email_preferences.php', { credentials: 'same-origin' }).then(readJson).then(function (j) {
      var onAll = Number(j.opted_in) === 1;
      daily.checked = onAll && Number(j.daily_opted) === 1;
      win.checked = onAll && Number(j.win_opted) === 1;
      daily.disabled = win.disabled = false;
      emailNote('');
    }).catch(function (err) { emailNote(err.message || 'Could not load your settings.'); });
  });
  on('btsEmailPop', 'click', function (e) { e.stopPropagation(); });
  on('btsEmailCancel', 'click', function () { document.getElementById('btsEmailPop').hidden = true; document.getElementById('btsEmailBtn').setAttribute('aria-expanded', 'false'); });
  on('btsEmailSave', 'click', function () {
    var daily = document.getElementById('btsEmailDaily').checked ? 1 : 0;
    var win = document.getElementById('btsEmailWin').checked ? 1 : 0;
    var btn = document.getElementById('btsEmailSave');
    btn.disabled = true; btn.textContent = 'Saving…';
    postForm('save_email_preferences.php', { opted_in: (daily || win) ? 1 : 0, daily_opted: daily, win_opted: win }).then(function (j) {
      document.getElementById('btsEmailPop').hidden = true;
      document.getElementById('btsEmailBtn').setAttribute('aria-expanded', 'false');
      toast(j.email_sent ? 'Email settings saved. A confirmation email is on its way.' : 'Email settings saved.');
    }).catch(function (err) { emailNote(err.message || 'Could not save.'); })
      .then(function () { btn.disabled = false; btn.textContent = 'Save'; });
  });

  // Panel
  on('btsPanelClose', 'click', closePanel);
  on('btsScrim', 'click', closePanel);
  on('btsPanelBody', 'input', function (e) {
    var f = e.target.getAttribute('data-f');
    if (f && draft) {
      draft[f] = e.target.value;
      if (!draft._new) {
        // The "no project number" note in the new-GC form follows the number field.
        if (f === 'dhss_project_number' && draft._winner === '__new') redrawStatusCard();
        drawPanelFoot();
      }
      return;
    }
    var ng = e.target.getAttribute('data-newgc');
    if (ng && draft) { draft._newGc = draft._newGc || {}; draft._newGc[ng] = e.target.value; drawPanelFoot(); return; }
    if (e.target.hasAttribute('data-reason-other') && draft) { draft.reason = e.target.value; drawPanelFoot(); }
  });
  on('btsPanelBody', 'change', function (e) {
    if (e.target.hasAttribute('data-winner') && draft) {
      draft._winner = e.target.value;
      if (draft._winner === '__new' && !draft._newGc) draft._newGc = {};
      redrawStatusCard();
      if (draft._winner === '__new') { var c = document.querySelector('#btsPanelBody [data-newgc="general_contractor"]'); if (c) c.focus(); }
      return;
    }
    if (e.target.hasAttribute('data-reason') && draft) {
      var other = e.target.value === '__other';
      var wrap = document.querySelector('#btsPanelBody [data-reason-other-wrap]');
      if (wrap) wrap.hidden = !other;
      draft.reason = other ? ((document.querySelector('#btsPanelBody [data-reason-other]') || {}).value || '') : e.target.value;
      drawPanelFoot();
    }
  });
  on('btsPanelBody', 'click', function (e) {
    var st = e.target.closest('[data-status]');
    if (st && CAN_EDIT && draft && !draft._new) {
      var s = STATUS_BY_KEY[st.getAttribute('data-status')];
      draft.status = s.save;
      var keepScroll = document.getElementById('btsPanelBody').scrollTop;
      drawPanel();
      document.getElementById('btsPanelBody').scrollTop = keepScroll;
      return;
    }
    if (e.target.closest('[data-use-next]')) { useNextNumber(); return; }
    if (e.target.closest('[data-gc-add]')) {
      var box = document.querySelector('#btsPanelBody [data-gcs]');
      if (box && !box.querySelector('[data-gc-form=""]')) { box.insertAdjacentHTML('beforeend', gcFormHtml(null)); box.querySelector('[data-gc-form=""] input').focus(); }
      return;
    }
    var edit = e.target.closest('[data-gc-edit]');
    if (edit) { var card = edit.closest('.bts-gc'); card.outerHTML = gcFormHtml(gcById(edit.getAttribute('data-gc-edit'))); return; }
    if (e.target.closest('[data-gc-cancel]')) { redrawGcs(); return; }
    var save = e.target.closest('[data-gc-save]');
    if (save) { saveGcForm(save.closest('[data-gc-form]')); return; }
    if (e.target.closest('[data-gc-unwin]')) { unsetWinner(); return; }
    var win = e.target.closest('[data-gc-win]');
    if (win) { setWinner(win.getAttribute('data-gc-win')); return; }
    var del = e.target.closest('[data-gc-del]');
    if (del) { removeGc(del.getAttribute('data-gc-del')); return; }
  });
  on('btsPanelFoot', 'click', function (e) {
    if (e.target.closest('[data-save]')) saveBid();
    else if (e.target.closest('[data-discard]')) { draft = JSON.parse(JSON.stringify(original)); drawPanel(); }
    else if (e.target.closest('[data-delete]')) deleteBid();
    else if (e.target.closest('[data-create]')) createBid();
    else if (e.target.closest('[data-cancel-new]')) closePanel();
  });

  document.addEventListener('keydown', function (e) {
    var typing = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target.tagName || ''));
    if (e.key === '/' && !typing) { e.preventDefault(); document.getElementById('btsSearch').focus(); }
    if (e.key === 'Escape' && document.getElementById('btsPanel').classList.contains('is-open')) closePanel();
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && draft && !draft._new && document.getElementById('btsPanel').classList.contains('is-open')) { e.preventDefault(); saveBid(); }
  });
  window.addEventListener('beforeunload', function (e) {
    if (draft && Object.keys(draft._new ? newChanges() : changes()).length) { e.preventDefault(); e.returnValue = ''; }
  });

  // ---------- Start ----------
  document.getElementById('btsSort').value = state.sort;
  renderAll();
  // ?open_bid=ID (the dashboard's Bid Summary links) opens that bid.
  try {
    var openId = new URLSearchParams(location.search).get('open_bid');
    if (openId && bidById(openId)) openPanel(openId);
  } catch (e) { /* old browsers */ }
})();
