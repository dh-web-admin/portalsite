/**
 * Parts Catalog — the list of shared items with the trucks using each, and
 * the item dialog: edit (for every truck that has it), merge a duplicate,
 * link or unlink equivalents, mark a part checked, delete an unused entry.
 *
 * Reads { canEdit, items } from the page-data JSON island; changes go to
 * ../api/catalog_item.php, which answers with the changed items.
 */
(function () {
  'use strict';
  var pageDataEl = document.getElementById('page-data');
  var pageData = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
  var CAN_EDIT = !!pageData.canEdit;
  var items = {};
  (pageData.items || []).forEach(function (it) { items[it.item_id] = it; });

  var KIND_LABEL = { filter: 'Filter', fluid: 'Fluid', tire: 'Tire', part: 'Part' };
  var KIND_PAGE = { filter: 'airfilters.php', fluid: 'oil_status.php', tire: 'tires.php', part: 'parts.php' };
  // The item's fields, per kind, in form order.
  var FIELDS = {
    filter: [['brand', 'Make'], ['part_number', 'Part number'], ['name', 'What it is (e.g. Fuel Filter)'], ['notes', 'Notes', 'wide']],
    fluid: [['fluid_type', 'Fluid type'], ['weight', 'Weight'], ['brand', 'Make'], ['notes', 'Notes', 'wide']],
    tire: [['brand', 'Make'], ['model', 'Model'], ['size', 'Size'], ['notes', 'Notes', 'wide']],
    part: [['name', 'Part name'], ['nsn', 'NSN'], ['brand', 'Make'], ['part_number', 'Part number'],
      ['other_numbers', 'Other numbers'], ['link', 'Link'], ['supplier', 'Supplier'], ['supplier_contact', 'Supplier contact'],
      ['supplier_phone', 'Supplier phone'], ['supplier_email', 'Supplier email'], ['supplier_address', 'Supplier address'],
      ['supplier_price', 'Price'], ['supplier_link', 'Supplier link'], ['notes', 'Notes', 'wide']]
  };

  var rowsEl = document.getElementById('catalogRows');
  if (!rowsEl) return;
  var noneEl = document.getElementById('catalogNone');
  var searchEl = document.getElementById('catalogSearch');
  var reviewEl = document.getElementById('catalogReview');
  var unusedEl = document.getElementById('catalogUnused');
  var tabs = document.querySelectorAll('.catalog-tabs [data-kind]');
  var kind = '';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function label(it) { return window.EqCatalog ? EqCatalog.label(it) : (it.brand || '') + ' ' + (it.part_number || ''); }
  function trucksText(n) { return n === 1 ? '1 truck' : n + ' trucks'; }
  function equivLabel(e) { return [e.brand, e.part_number].filter(Boolean).join(' ') || e.name || ''; }

  // ---------- the list ----------
  function matches(it, q) {
    if (!q) return true;
    var hay = [label(it), it.name, it.brand, it.part_number, it.model, it.size, it.fluid_type, it.weight, it.nsn, it.other_numbers, it.supplier]
      .concat(it.truck_list.map(function (t) { return t.label; }))
      .concat(it.equivalents.map(equivLabel)).join(' ').toLowerCase();
    var flat = hay.replace(/[^a-z0-9]+/g, '');
    return q.split(/\s+/).every(function (w) { return hay.indexOf(w) !== -1 || flat.indexOf(w.replace(/[^a-z0-9]+/g, '')) !== -1; });
  }
  function render() {
    var q = (searchEl.value || '').trim().toLowerCase();
    var all = Object.keys(items).map(function (k) { return items[k]; });
    var counts = { '': 0, filter: 0, fluid: 0, tire: 0, part: 0, review: 0, unused: 0 };
    all.forEach(function (it) {
      counts[''] += 1; counts[it.kind] += 1;
      if (it.needs_review) counts.review += 1;
      if (!it.trucks) counts.unused += 1;
    });
    document.querySelectorAll('[data-count]').forEach(function (el) {
      var n = counts[el.getAttribute('data-count')];
      el.textContent = n ? '(' + n + ')' : '';
    });
    var shown = all.filter(function (it) {
      return (!kind || it.kind === kind) && (!reviewEl.checked || it.needs_review) && (!unusedEl.checked || !it.trucks) && matches(it, q);
    }).sort(function (a, b) { return a.kind.localeCompare(b.kind) || label(a).localeCompare(label(b), undefined, { numeric: true, sensitivity: 'base' }); });
    rowsEl.innerHTML = shown.map(function (it) {
      var trucks = it.truck_list.length
        ? it.truck_list.map(function (t) { return '<a class="catalog-truck" href="' + KIND_PAGE[it.kind] + '?id=' + t.id + '">' + esc(t.label) + '</a>'; }).join('')
        : '<span class="catalog-muted">Not on any truck</span>';
      var equivs = it.equivalents.length ? it.equivalents.map(function (e) { return esc(equivLabel(e)); }).join(', ') : '<span class="catalog-muted">—</span>';
      return '<tr data-id="' + it.item_id + '" tabindex="0">' +
        '<td><span class="catalog-item">' + esc(label(it)) + '</span>' + (it.needs_review ? ' <span class="catalog-flag">Check</span>' : '') + '</td>' +
        '<td>' + KIND_LABEL[it.kind] + '</td><td class="catalog-trucks">' + trucks + '</td><td>' + equivs + '</td></tr>';
    }).join('');
    noneEl.hidden = shown.length > 0;
  }
  tabs.forEach(function (t) {
    t.addEventListener('click', function () {
      kind = t.getAttribute('data-kind');
      tabs.forEach(function (o) { o.setAttribute('aria-selected', o === t ? 'true' : 'false'); });
      render();
    });
  });
  searchEl.addEventListener('input', render);
  reviewEl.addEventListener('change', render);
  unusedEl.addEventListener('change', render);
  rowsEl.addEventListener('click', function (e) {
    if (e.target.closest('a')) return;
    var tr = e.target.closest('tr[data-id]');
    if (tr) openItem(Number(tr.getAttribute('data-id')));
  });
  rowsEl.addEventListener('keydown', function (e) {
    var tr = e.target.closest('tr[data-id]');
    if (tr && e.key === 'Enter') openItem(Number(tr.getAttribute('data-id')));
  });

  // ---------- the item dialog ----------
  var scrim = document.getElementById('catalogDialog');
  var form = scrim.querySelector('form');
  var current = null;
  var q = function (sel) { return form.querySelector(sel); };

  function apply(res) {
    if (res.removed) delete items[res.removed];
    (res.items || []).forEach(function (it) { items[it.item_id] = it; });
    render();
  }
  function post(data) {
    var fd = new FormData();
    Object.keys(data).forEach(function (k) { fd.append(k, data[k] == null ? '' : data[k]); });
    return fetch('../api/catalog_item.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }
  function showError(msg) { var el = q('[data-error]'); el.textContent = msg || ''; el.hidden = !msg; }

  function fillDialog(it) {
    current = it;
    q('#catalogDialogTitle').textContent = KIND_LABEL[it.kind] + ': ' + label(it);
    var used = q('[data-used]');
    if (it.trucks) {
      used.className = 'catalog-used is-shared';
      used.innerHTML = '<strong>Used on ' + trucksText(it.trucks) + ':</strong> ' +
        it.truck_list.map(function (t) { return '<a href="' + KIND_PAGE[it.kind] + '?id=' + t.id + '">' + esc(t.label) + '</a>'; }).join(', ') +
        (CAN_EDIT ? '. <strong>Saving changes it on ' + (it.trucks === 1 ? 'that truck' : 'all of them') + '.</strong>' : '.');
    } else {
      used.className = 'catalog-used';
      used.textContent = 'Not on any truck.' + (CAN_EDIT ? ' It is still offered when a truck needs one; delete it if it is not needed.' : '');
    }
    q('[data-review]').hidden = !it.needs_review;
    q('[data-reviewed]').hidden = !CAN_EDIT;
    q('[data-same]').hidden = true;
    q('[data-fields]').innerHTML = FIELDS[it.kind].map(function (f) {
      return '<label class="catalog-field' + (f[2] === 'wide' ? ' is-wide' : '') + '"><span>' + esc(f[1]) + '</span>' +
        (f[0] === 'notes'
          ? '<textarea name="' + f[0] + '" rows="2"' + (CAN_EDIT ? '' : ' readonly') + '>' + esc(it[f[0]]) + '</textarea>'
          : '<input name="' + f[0] + '" value="' + esc(it[f[0]]) + '" autocomplete="off"' + (CAN_EDIT ? '' : ' readonly') + '>') +
        '</label>';
    }).join('');
    q('[data-equivs]').innerHTML = it.equivalents.length ? it.equivalents.map(function (e) {
      return '<li><span>' + esc(equivLabel(e)) + '</span>' + (CAN_EDIT ? '<button type="button" class="catalog-link-btn" data-unlink="' + e.item_id + '">Unlink</button>' : '') + '</li>';
    }).join('') : '<li class="catalog-muted">None</li>';
    q('.catalog-equiv-add').hidden = !CAN_EDIT;
    q('[data-equiv-search]').value = '';
    q('[data-equiv-results]').hidden = true;
    q('[data-delete]').hidden = !CAN_EDIT || it.trucks > 0;
    q('[data-save]').hidden = !CAN_EDIT;
    showError('');
  }
  function openItem(id) {
    var it = items[id];
    if (!it) return;
    fillDialog(it);
    scrim.hidden = false;
    var first = q('[data-fields] input');
    if (first) first.focus();
  }
  function close() { scrim.hidden = true; current = null; }

  scrim.addEventListener('click', function (e) {
    if (e.target === scrim || e.target.closest('[data-close]')) close();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !scrim.hidden && !document.querySelector('.eqc-dialog')) close();
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!CAN_EDIT || !current) return;
    var data = { action: 'update', item_id: current.item_id };
    FIELDS[current.kind].forEach(function (f) { data[f[0]] = (form.elements[f[0]].value || '').trim(); });
    var changed = FIELDS[current.kind].some(function (f) { return String(current[f[0]] == null ? '' : current[f[0]]) !== data[f[0]]; });
    if (!changed) { close(); return; }
    var btn = q('[data-save]');
    btn.disabled = true;
    showError('');
    post(data).then(function (res) {
      if (res.same_as) {
        // Already in the catalog under that make/part number: offer to merge this entry into it.
        var other = res.same_as;
        var box = q('[data-same]');
        box.innerHTML = '<strong>' + esc(label(other)) + '</strong> is already in the catalog' +
          (other.trucks ? ' (on ' + trucksText(other.trucks) + ')' : '') + '. These are the same item: merge this entry into it? ' +
          (current.trucks ? 'Its ' + trucksText(current.trucks) + ' will use ' + esc(label(other)) + '.' : '') +
          ' <button type="button" class="catalog-link-btn" data-merge="' + other.item_id + '">Merge</button>';
        box.hidden = false;
        return;
      }
      if (!res.success) throw new Error(res.error || 'Could not save');
      apply(res);
      if (window.EqCatalog && current.trucks > 1) EqCatalog.toast('Changed on all ' + trucksText(current.trucks) + ' with this ' + current.kind + '.');
      close();
    }).catch(function (err) { showError(err.message); })
      .finally(function () { btn.disabled = false; });
  });

  form.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-merge]'))) {
      var into = Number(b.getAttribute('data-merge'));
      post({ action: 'merge', item_id: current.item_id, into_id: into }).then(function (res) {
        if (!res.success) throw new Error(res.error || 'Could not merge');
        apply(res);
        if (window.EqCatalog) EqCatalog.toast('Merged: the trucks now share one entry.');
        openItem(into);
      }).catch(function (err) { showError(err.message); });
    } else if ((b = e.target.closest('[data-unlink]'))) {
      post({ action: 'leave', item_id: b.getAttribute('data-unlink') }).then(function (res) {
        if (!res.success) throw new Error(res.error || 'Could not unlink');
        apply(res);
        fillDialog(items[current.item_id]);
      }).catch(function (err) { showError(err.message); });
    } else if (e.target.closest('[data-reviewed]')) {
      post({ action: 'reviewed', item_id: current.item_id }).then(function (res) {
        if (!res.success) throw new Error(res.error || 'Could not save');
        apply(res);
        fillDialog(items[current.item_id]);
      }).catch(function (err) { showError(err.message); });
    } else if (e.target.closest('[data-delete]')) {
      if (!confirm('Delete ' + label(current) + ' from the catalog? No truck uses it.')) return;
      post({ action: 'delete', item_id: current.item_id }).then(function (res) {
        if (!res.success) throw new Error(res.error || 'Could not delete');
        apply(res);
        close();
      }).catch(function (err) { showError(err.message); });
    } else if ((b = e.target.closest('[data-join]'))) {
      post({ action: 'join', item_id: current.item_id, other_id: b.getAttribute('data-join') }).then(function (res) {
        if (!res.success) throw new Error(res.error || 'Could not link');
        apply(res);
        fillDialog(items[current.item_id]);
      }).catch(function (err) { showError(err.message); });
    }
  });

  // Finding an equivalent: the catalog search, same kind, not this item or its group.
  var timer = null;
  q('[data-equiv-search]').addEventListener('input', function (e) {
    clearTimeout(timer);
    var text = e.target.value.trim();
    var list = q('[data-equiv-results]');
    if (text.length < 2) { list.hidden = true; return; }
    timer = setTimeout(function () {
      fetch('../api/catalog_search.php?kind=' + encodeURIComponent(current.kind) + '&q=' + encodeURIComponent(text) + '&limit=8', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          var mine = [current.item_id].concat(current.equivalents.map(function (x) { return x.item_id; }));
          var found = (res.results || []).filter(function (r) { return mine.indexOf(r.item_id) === -1; });
          list.innerHTML = found.length ? found.map(function (r) {
            return '<li><button type="button" data-join="' + r.item_id + '">' + esc(label(r)) + ' <small>' + (r.trucks ? 'on ' + trucksText(r.trucks) : 'not on a truck') + '</small></button></li>';
          }).join('') : '<li class="catalog-muted">Nothing found.</li>';
          list.hidden = false;
        });
    }, 200);
  });

  render();
})();
