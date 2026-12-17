/**
 * Equipment documents (Manuals, Warranty): the files as large tiles with
 * Preview and Delete, upload by button or drag and drop (in pieces, with
 * progress), "Use existing" (a file another truck has), and the ribbon to
 * switch trucks. Tiles, the preview window and the upload queue are shared:
 * assets/js/file-tiles.js.
 *
 * Reads { canEdit, equipmentId, field, title, noun, shareable, files, others,
 * machines, page, pdfjs } from the page-data JSON island. After a change the
 * list is fetched again from ../api/list_equipment_documents.php: no reload.
 */
(function () {
  'use strict';
  var pageDataEl = document.getElementById('page-data');
  var D = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
  var CAN_EDIT = !!D.canEdit;
  var files = D.files || [];
  var others = D.others || [];

  var listEl = document.getElementById('docsList');
  var countEl = document.getElementById('docsCount');
  var statusEl = document.getElementById('docsStatus');
  var attachBtn = document.getElementById('docsAttachBtn');
  if (!listEl || !window.FileTiles) return;
  var esc = FileTiles.esc;
  FilePreview.configure({ pdfjs: D.pdfjs });

  function setStatus(msg, kind) {
    if (!statusEl) return;
    statusEl.textContent = msg || '';
    statusEl.className = 'docs-status' + (kind ? ' is-' + kind : '');
    statusEl.hidden = !msg;
    clearTimeout(setStatus.t);
    if (msg && kind !== 'error') setStatus.t = setTimeout(function () { statusEl.hidden = true; }, 7000);
  }
  function trucksText(n) { return n === 1 ? 'the other truck' : 'the ' + n + ' other trucks'; }

  // ---------- the tiles ----------
  function renderList() {
    countEl.textContent = files.length ? String(files.length) : '';
    if (attachBtn) attachBtn.hidden = !others.length;
    var hint = CAN_EDIT
      ? 'Click Upload new or drop files here' + (others.length ? ', or pick one with Use existing.' : '.')
      : 'None have been added for this truck.';
    FileTiles.render(listEl, files, {
      canDelete: CAN_EDIT,
      onDelete: removeFile,
      empty: '<strong>No ' + esc(D.title.toLowerCase()) + ' yet</strong>' + esc(hint)
    });
  }

  // ---------- changes ----------
  // Fetch the list again; files that are new flash once.
  function refresh(flashNew) {
    var before = files.map(function (f) { return f.id; });
    var url = '../api/list_equipment_documents.php?equipment_id=' + encodeURIComponent(D.equipmentId) +
      '&field=' + encodeURIComponent(D.field) + (D.shareable && CAN_EDIT ? '&others=1' : '');
    return fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) throw new Error((res && res.error) || 'Could not load the list');
        files = res.files || [];
        others = res.others || [];
        renderList();
        if (flashNew) {
          FileTiles.flash(listEl, files.map(function (f) { return f.id; }).filter(function (id) { return before.indexOf(id) === -1; }));
        }
        renderAttachList();
      });
  }

  function removeFile(f) {
    if (!CAN_EDIT || !f) return;
    var shared = (f.also_on || []).length;
    var question = shared
      ? 'Remove "' + f.name + '" from this truck? It stays on ' + trucksText(shared) + ' that ' + (shared === 1 ? 'has' : 'have') + ' it (' + f.also_on.join(', ') + ').'
      : 'Delete "' + f.name + '"? This cannot be undone.';
    if (!confirm(question)) return;
    fetch('../api/delete_equipment_upload.php', { method: 'POST', body: new URLSearchParams({ id: String(f.id) }), credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) throw new Error((res && res.error) || 'Delete failed');
        setStatus(shared ? 'Removed "' + f.name + '" from this truck.' : 'Deleted "' + f.name + '".');
        return refresh(false);
      })
      .catch(function (err) { setStatus(err.message || 'Delete failed', 'error'); });
  }

  // ---------- upload: one file at a time, in pieces, with progress ----------
  var progressEl = document.getElementById('docsProgress');
  var uploads = CAN_EDIT && progressEl ? UploadQueue.create(progressEl, {
    url: '../api/add_equipment_upload.php',
    fields: { equipment_id: D.equipmentId, field: D.field },
    onFileDone: function () { return refresh(true); }
  }) : null;
  function upload(list) {
    if (!uploads || !list || !list.length) return;
    if (statusEl) statusEl.hidden = true;
    uploads.add(list);
  }

  var fileInput = document.getElementById('docsFileInput');
  var uploadBtn = document.getElementById('docsUploadBtn');
  if (uploads && uploadBtn && fileInput) {
    uploadBtn.addEventListener('click', function () { fileInput.click(); });
    fileInput.addEventListener('change', function () { upload(fileInput.files); fileInput.value = ''; });
    var card = document.getElementById('docsFiles');
    var depth = 0;
    var hasFiles = function (e) { return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1; };
    card.addEventListener('dragenter', function (e) { if (!hasFiles(e)) return; e.preventDefault(); depth++; card.classList.add('is-dragging'); });
    card.addEventListener('dragover', function (e) { if (!hasFiles(e)) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
    card.addEventListener('dragleave', function () { depth = Math.max(0, depth - 1); if (!depth) card.classList.remove('is-dragging'); });
    card.addEventListener('drop', function (e) {
      if (!hasFiles(e)) return;
      e.preventDefault();
      depth = 0;
      card.classList.remove('is-dragging');
      upload(e.dataTransfer.files);
    });
  }

  // ---------- use a file another truck has ----------
  var modal = document.getElementById('docsAttachModal');
  var attachList = document.getElementById('docsAttachList');
  var attachFilter = document.getElementById('docsAttachFilter');
  function renderAttachList() {
    if (!attachList) return;
    var q = (attachFilter.value || '').trim().toLowerCase();
    var shown = others.filter(function (f) { return !q || (f.name + ' ' + f.machines.join(' ')).toLowerCase().indexOf(q) !== -1; });
    attachList.innerHTML = shown.length ? shown.map(function (f) {
      var t = FileTiles.typeOf(FileTiles.extOf(f));
      return '<li><span class="docs-type docs-type--' + t.cls + '" aria-hidden="true">' + esc(t.label) + '</span>' +
        '<span><span class="docs-name" title="' + esc(f.name) + '">' + esc(f.name) + '</span><span class="docs-meta">On ' + esc(f.machines.join(', ')) + '</span></span>' +
        '<button type="button" class="docs-btn docs-btn--primary" data-attach="' + f.id + '">Add</button></li>';
    }).join('') : '<li class="docs-empty">' + (others.length ? 'No files match.' : 'Every file other trucks have is already on this truck.') + '</li>';
  }
  function closeModal() { if (modal) { modal.hidden = true; if (attachBtn) attachBtn.focus(); } }
  if (modal && attachBtn) {
    attachBtn.addEventListener('click', function () { attachFilter.value = ''; renderAttachList(); modal.hidden = false; attachFilter.focus(); });
    attachFilter.addEventListener('input', renderAttachList);
    modal.addEventListener('click', function (e) {
      if (e.target === modal || e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-attach]');
      if (!b) return;
      b.disabled = true;
      b.textContent = 'Adding…';
      var fd = new FormData();
      fd.append('equipment_id', D.equipmentId);
      fd.append('upload_id', b.getAttribute('data-attach'));
      fd.append('field', D.field);
      fetch('../api/attach_equipment_upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.success) throw new Error((res && res.error) || 'Could not add the file');
          setStatus('Added "' + b.closest('li').querySelector('.docs-name').textContent + '" to this truck.');
          return refresh(true);
        })
        .catch(function (err) { b.disabled = false; b.textContent = 'Add'; alert(err.message || 'Could not add the file'); });
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) closeModal(); });
  }

  // ---------- back, and switching trucks ----------
  var backBtn = document.getElementById('backBtn');
  if (backBtn) {
    backBtn.addEventListener('click', function (e) {
      try {
        var ref = document.referrer || '';
        // Coming from this same page for another truck (the ribbon): go to the list instead.
        if (ref.indexOf(location.origin) !== 0 || ref.indexOf('/sections/' + D.page) !== -1) return;
        e.preventDefault();
        history.back();
      } catch (err) { /* follow the link */ }
    });
  }
  if (D.machines && D.machines.length) {
    var ribbon = document.createElement('nav');
    ribbon.className = 'docs-ribbon';
    ribbon.setAttribute('aria-label', 'Switch truck');
    ribbon.innerHTML = D.machines.map(function (m) {
      var on = m.id === D.equipmentId;
      return '<a class="equipment-chip' + (on ? ' is-selected' : '') + '" href="' + esc(D.page) + '?id=' + m.id + '"' + (on ? ' aria-current="page"' : '') + '>' + esc(m.label) + '</a>';
    }).join('');
    document.body.appendChild(ribbon);
    var cur = ribbon.querySelector('.is-selected');
    if (cur) ribbon.scrollLeft = Math.max(0, cur.offsetLeft - ribbon.clientWidth / 2);
  }

  renderList();

  // The card header sticks right under the sticky Back/heading bar.
  var page = document.querySelector('.docs-page');
  var bar = document.getElementById('docsSticky');
  if (page && bar) {
    var setBar = function () { page.style.setProperty('--docs-sticky-h', bar.offsetHeight + 'px'); };
    setBar();
    if (window.ResizeObserver) new ResizeObserver(setBar).observe(bar);
    var scroller = page.closest('.content-area') || window;
    var onScroll = function () {
      var top = scroller === window ? window.scrollY : scroller.scrollTop;
      bar.classList.toggle('is-stuck', top > 4);
    };
    scroller.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }
})();
