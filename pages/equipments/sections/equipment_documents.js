/**
 * Equipment documents (Manuals, Warranty): the file list, the preview of the
 * selected file (PDFs and images inline), upload by button or drag and drop,
 * delete, "from another truck", and the ribbon to switch trucks.
 *
 * Reads { canEdit, equipmentId, field, title, noun, shareable, files, others,
 * machines, page } from the page-data JSON island. After a change the list is
 * fetched again from ../api/list_equipment_documents.php: no page reload.
 */
(function () {
  'use strict';
  var pageDataEl = document.getElementById('page-data');
  var D = pageDataEl ? JSON.parse(pageDataEl.textContent || '{}') : {};
  var CAN_EDIT = !!D.canEdit;
  var files = D.files || [];
  var others = D.others || [];
  var selectedId = null;

  var listEl = document.getElementById('docsList');
  var countEl = document.getElementById('docsCount');
  var statusEl = document.getElementById('docsStatus');
  var viewer = document.getElementById('docsViewer');
  var previewTitle = document.getElementById('docsPreviewTitle');
  var openBtn = document.getElementById('docsOpen');
  var downloadBtn = document.getElementById('docsDownload');
  var printBtn = document.getElementById('docsPrint');
  var attachBtn = document.getElementById('docsAttachBtn');
  if (!listEl) return;

  // ---------- helpers ----------
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  var IMG = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
  function typeOf(ext) {
    if (ext === 'pdf') return { cls: 'pdf', label: 'PDF' };
    if (IMG.indexOf(ext) !== -1) return { cls: 'img', label: 'IMG' };
    if (['doc', 'docx', 'rtf', 'odt', 'txt'].indexOf(ext) !== -1) return { cls: 'doc', label: ext.toUpperCase().slice(0, 4) };
    if (['xls', 'xlsx', 'csv', 'ods'].indexOf(ext) !== -1) return { cls: 'sheet', label: ext.toUpperCase().slice(0, 4) };
    return { cls: '', label: (ext || 'FILE').toUpperCase().slice(0, 4) };
  }
  function sizeText(n) {
    if (!n) return '';
    if (n < 1024) return n + ' B';
    if (n < 1048576) return Math.round(n / 1024) + ' KB';
    return (n / 1048576).toFixed(n < 10485760 ? 1 : 0) + ' MB';
  }
  function trucksText(n) { return n === 1 ? 'the other truck' : 'the ' + n + ' other trucks'; }
  function plural(n, word) { return n + ' ' + word + (n === 1 ? '' : 's'); }
  function fileById(id) { for (var i = 0; i < files.length; i++) if (files[i].id === id) return files[i]; return null; }
  function setStatus(msg, kind) {
    if (!statusEl) return;
    statusEl.textContent = msg || '';
    statusEl.className = 'docs-status' + (kind ? ' is-' + kind : '');
    statusEl.hidden = !msg;
    clearTimeout(setStatus.t);
    if (msg && kind !== 'busy' && kind !== 'error') setStatus.t = setTimeout(function () { statusEl.hidden = true; }, 7000);
  }
  var DOC_ICON = '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>';
  var TRASH = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>';

  // ---------- the list ----------
  function renderList() {
    countEl.textContent = files.length ? String(files.length) : '';
    if (attachBtn) attachBtn.hidden = !others.length;
    if (!files.length) {
      var hint = CAN_EDIT
        ? 'Click Upload new or drop files here' + (others.length ? ', or pick one with Use existing.' : '.')
        : 'None have been added for this truck.';
      listEl.innerHTML = '<li class="docs-empty"><strong>No ' + esc(D.title.toLowerCase()) + ' yet</strong>' + esc(hint) + '</li>';
      return;
    }
    listEl.innerHTML = files.map(function (f) {
      var t = typeOf(f.ext);
      var meta = [sizeText(f.size), f.added ? 'added ' + f.added : ''].filter(Boolean).join(' · ');
      return '<li class="docs-file" role="option" tabindex="-1" data-id="' + f.id + '" aria-selected="' + (f.id === selectedId) + '">' +
        '<span class="docs-type docs-type--' + t.cls + '" aria-hidden="true">' + esc(t.label) + '</span>' +
        '<span><span class="docs-name" title="' + esc(f.name) + '">' + esc(f.name) + '</span>' +
        (meta ? '<span class="docs-meta">' + esc(meta) + '</span>' : '') +
        (f.also_on.length ? '<span class="docs-shared" title="The same file is on these trucks too">Also on ' + esc(f.also_on.join(', ')) + '</span>' : '') +
        '</span>' +
        (CAN_EDIT ? '<button type="button" class="docs-delete" data-delete="' + f.id + '" aria-label="Delete ' + esc(f.name) + '" title="Delete">' + TRASH + '</button>' : '<span></span>') +
        '</li>';
    }).join('');
    var sel = listEl.querySelector('[aria-selected="true"]') || listEl.querySelector('.docs-file');
    if (sel) sel.tabIndex = 0;
  }

  // ---------- the preview ----------
  function setAction(a, href, on) {
    if (on) { a.href = href; a.removeAttribute('aria-disabled'); } else { a.removeAttribute('href'); a.setAttribute('aria-disabled', 'true'); }
  }
  // ---------- PDF pages (PDF.js: the pages only, no toolbar) ----------
  var pdfLib = null;
  var pdfOpen = null;
  function loadPdfLib() {
    if (!pdfLib) {
      pdfLib = import(D.pdfjs + 'pdf.min.js').then(function (lib) {
        lib.GlobalWorkerOptions.workerSrc = D.pdfjs + 'pdf.worker.min.js';
        return lib;
      });
      pdfLib.catch(function () { pdfLib = null; });
    }
    return pdfLib;
  }
  function closePdf() {
    if (!pdfOpen) return;
    pdfOpen.closed = true;
    if (pdfOpen.seen) pdfOpen.seen.disconnect();
    if (pdfOpen.sized) pdfOpen.sized.disconnect();
    if (pdfOpen.task) pdfOpen.task.destroy();
    pdfOpen = null;
  }
  function pdfMessage(box, f, text) {
    box.innerHTML = '<div class="docs-viewer-empty">' + DOC_ICON + '<strong>' + esc(f.name) + '</strong>' + esc(text) +
      '<br><a class="docs-btn docs-btn--primary" href="' + esc(f.url) + '" target="_blank" rel="noopener">Open</a></div>';
  }
  function showPdf(f) {
    var state = pdfOpen = { closed: false, width: 0 };
    viewer.classList.add('is-pdf');
    var box = document.createElement('div');
    box.className = 'docs-pdf';
    box.innerHTML = '<div class="docs-pdf-loading">Loading…</div>';
    viewer.appendChild(box);
    loadPdfLib().then(function (lib) {
      if (state.closed) return null;
      state.task = lib.getDocument({
        url: f.url,
        cMapUrl: D.pdfjs + 'cmaps/', cMapPacked: true,
        standardFontDataUrl: D.pdfjs + 'standard_fonts/',
        wasmUrl: D.pdfjs + 'wasm/', iccUrl: D.pdfjs + 'iccs/',
        isEvalSupported: false, enableXfa: false
      });
      return state.task.promise;
    }).then(function (doc) {
      if (!doc || state.closed) return null;
      state.doc = doc;
      return doc.getPage(1).then(function (first) {
        if (state.closed) return;
        var v = first.getViewport({ scale: 1 });
        box.innerHTML = '';
        // One sheet per page, sized like page 1 until it is drawn.
        for (var n = 1; n <= doc.numPages; n++) {
          var sheet = document.createElement('div');
          sheet.className = 'docs-pdf-page';
          sheet.setAttribute('data-page', n);
          sheet.setAttribute('aria-label', 'Page ' + n + ' of ' + doc.numPages);
          fitSheet(sheet, v);
          box.appendChild(sheet);
        }
        // Draw a page when it comes near the view, clear it when it is far away.
        state.seen = new IntersectionObserver(function (entries) {
          entries.forEach(function (e) {
            if (e.isIntersecting) drawPage(state, e.target);
            else clearPage(e.target);
          });
        }, { root: viewer, rootMargin: '150% 0px' });
        box.querySelectorAll('.docs-pdf-page').forEach(function (el) { state.seen.observe(el); });
        // Redraw sharp when the preview changes width.
        state.width = box.clientWidth;
        state.height = viewer.clientHeight;
        state.sized = new ResizeObserver(function () {
          if (Math.abs(box.clientWidth - state.width) < 8 && Math.abs(viewer.clientHeight - state.height) < 8) return;
          state.width = box.clientWidth;
          state.height = viewer.clientHeight;
          clearTimeout(state.redraw);
          state.redraw = setTimeout(function () {
            box.querySelectorAll('.docs-pdf-page').forEach(function (el) {
              if (el._size) fitSheet(el, el._size);
              if (el.getAttribute('data-drawn')) { clearPage(el); state.seen.unobserve(el); state.seen.observe(el); }
            });
          }, 150);
        });
        state.sized.observe(viewer);
      });
    }).catch(function (err) {
      if (state.closed) return;
      var locked = err && err.name === 'PasswordException';
      pdfMessage(box, f, locked ? 'This PDF is password protected.' : 'This PDF could not be shown here.');
    });
  }
  function drawPage(state, el) {
    if (state.closed || el.getAttribute('data-drawn')) return;
    el.setAttribute('data-drawn', '1');
    var n = Number(el.getAttribute('data-page'));
    state.doc.getPage(n).then(function (page) {
      if (state.closed || !el.getAttribute('data-drawn')) return;
      var base = page.getViewport({ scale: 1 });
      fitSheet(el, base);
      var cssWidth = el.clientWidth || base.width;
      var ratio = Math.min(window.devicePixelRatio || 1, 2);
      var vp = page.getViewport({ scale: (cssWidth / base.width) * ratio });
      var canvas = document.createElement('canvas');
      canvas.width = Math.floor(vp.width);
      canvas.height = Math.floor(vp.height);
      var task = page.render({ canvas: canvas, viewport: vp });
      el._task = task;
      return task.promise.then(function () {
        el._task = null;
        if (state.closed || !el.getAttribute('data-drawn')) return;
        el.innerHTML = '';
        el.appendChild(canvas);
      });
    }).catch(function () { /* cancelled, or the document was closed */ });
  }
  // Pages fit the width; a wide page (a drawing) also fits the height, so it
  // shows whole without scrolling.
  function fitSheet(el, v) {
    el._size = { width: v.width, height: v.height };
    el.style.aspectRatio = v.width + ' / ' + v.height;
    el.style.maxWidth = v.width > v.height ? Math.max(200, Math.floor((viewer.clientHeight - 26) * v.width / v.height)) + 'px' : '';
  }
  function clearPage(el) {
    if (!el.getAttribute('data-drawn')) return;
    el.removeAttribute('data-drawn');
    if (el._task) { el._task.cancel(); el._task = null; }
    var c = el.querySelector('canvas');
    if (c) { c.width = 0; c.height = 0; }
    el.innerHTML = '';
  }

  function renderPreview() {
    var f = fileById(selectedId);
    closePdf();
    viewer.classList.remove('is-pdf');
    viewer.innerHTML = '';
    setAction(openBtn, f && f.url, !!f);
    setAction(downloadBtn, f && f.url, !!f);
    if (f) downloadBtn.setAttribute('download', f.name); else downloadBtn.removeAttribute('download');
    var printable = !!f && (f.ext === 'pdf' || IMG.indexOf(f.ext) !== -1);
    printBtn.disabled = !printable;
    previewTitle.textContent = f ? f.name : 'Preview';
    previewTitle.title = f ? f.name : '';
    if (!f) {
      viewer.innerHTML = '<div class="docs-viewer-empty">' + DOC_ICON + (files.length ? 'Select a file to preview it.' : 'Files you add show here.') + '</div>';
      return;
    }
    if (f.ext === 'pdf') {
      showPdf(f);
    } else if (IMG.indexOf(f.ext) !== -1) {
      var img = document.createElement('img');
      img.src = f.url;
      img.alt = f.name;
      img.onerror = function () { viewer.innerHTML = '<div class="docs-viewer-empty">' + DOC_ICON + '<strong>' + esc(f.name) + '</strong>The image could not be loaded.</div>'; };
      viewer.appendChild(img);
    } else {
      viewer.innerHTML = '<div class="docs-viewer-empty">' + DOC_ICON + '<strong>' + esc(f.name) + '</strong>' +
        (f.ext ? '.' + esc(f.ext.toUpperCase()) + ' files' : 'This file') + ' cannot be shown here.' +
        '<br><a class="docs-btn docs-btn--primary" href="' + esc(f.url) + '" download="' + esc(f.name) + '">Download</a></div>';
    }
  }
  // Nothing is opened until a file is picked: the preview (a PDF can be large)
  // loads only on a click or the keyboard, and reloads only when the pick changes.
  function select(id, focus) {
    var next = fileById(id) ? id : null;
    var changed = next !== selectedId;
    selectedId = next;
    var rows = listEl.querySelectorAll('.docs-file');
    rows.forEach(function (li, i) {
      var on = Number(li.getAttribute('data-id')) === selectedId;
      li.setAttribute('aria-selected', on ? 'true' : 'false');
      li.tabIndex = on || (selectedId === null && i === 0) ? 0 : -1;
      if (on && focus) li.focus();
    });
    if (changed) renderPreview();
  }

  listEl.addEventListener('click', function (e) {
    var del = e.target.closest('[data-delete]');
    if (del) { removeFile(Number(del.getAttribute('data-delete'))); return; }
    var li = e.target.closest('.docs-file');
    if (li && Number(li.getAttribute('data-id')) !== selectedId) select(Number(li.getAttribute('data-id')));
  });
  listEl.addEventListener('keydown', function (e) {
    var li = e.target.closest('.docs-file');
    if (!li) return;
    var items = Array.prototype.slice.call(listEl.querySelectorAll('.docs-file'));
    var i = items.indexOf(li);
    var next = null;
    var picked = li.getAttribute('aria-selected') === 'true';
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(Number(li.getAttribute('data-id')), true); return; }
    if (!picked && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) next = li;
    else if (e.key === 'ArrowDown') next = items[i + 1];
    else if (e.key === 'ArrowUp') next = items[i - 1];
    else if (e.key === 'Home') next = items[0];
    else if (e.key === 'End') next = items[items.length - 1];
    else if (e.key === 'Delete' && CAN_EDIT) { e.preventDefault(); removeFile(Number(li.getAttribute('data-id'))); return; }
    if (next) { e.preventDefault(); select(Number(next.getAttribute('data-id')), true); }
  });

  printBtn.addEventListener('click', function () {
    var f = fileById(selectedId);
    if (!f) return;
    if (f.ext === 'pdf') {
      // The browser prints the PDF itself from a hidden frame.
      var old = document.getElementById('docsPrintFrame');
      if (old) old.remove();
      var pf = document.createElement('iframe');
      pf.id = 'docsPrintFrame';
      pf.style.cssText = 'position:fixed;width:1px;height:1px;border:0;right:0;bottom:0;opacity:0';
      pf.onload = function () {
        try { pf.contentWindow.focus(); pf.contentWindow.print(); } catch (err) { window.open(f.url, '_blank'); }
      };
      pf.src = f.url;
      document.body.appendChild(pf);
      return;
    }
    // An image: print it alone, fitted to the page.
    var p = document.createElement('iframe');
    p.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0';
    p.srcdoc = '<!DOCTYPE html><html><head><title>' + esc(f.name) + '</title><style>@page{margin:12mm}html,body{margin:0;height:100%}img{max-width:100%;max-height:100%;display:block;margin:auto}</style></head>' +
      '<body><img src="' + esc(new URL(f.url, location.href).href) + '" alt=""></body></html>';
    p.onload = function () {
      var im = p.contentDocument.querySelector('img');
      var go = function () { p.contentWindow.focus(); p.contentWindow.print(); setTimeout(function () { p.remove(); }, 1000); };
      if (im.complete) go(); else im.onload = go;
    };
    document.body.appendChild(p);
  });

  // ---------- changes ----------
  // Fetch the list again. The open file stays open; rows that are new flash
  // once (flashNew) but are not opened.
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
        select(selectedId);
        if (flashNew) {
          files.forEach(function (f) {
            if (before.indexOf(f.id) !== -1) return;
            var li = listEl.querySelector('.docs-file[data-id="' + f.id + '"]');
            if (li) { li.classList.add('is-new'); if (li === listEl.querySelector('.is-new')) li.scrollIntoView({ block: 'nearest' }); }
          });
        }
        renderAttachList();
      });
  }

  // ---------- upload: one file at a time, in pieces, with progress ----------
  // Pieces keep every request far under Cloudflare's 100 MB limit
  // (assets/js/chunked-upload.js, src/upload_chunks.php).
  var progressEl = document.getElementById('docsProgress');
  var queue = [];
  var running = false;
  var cancelCtl = null;
  var hideTimer = null;
  var fmt = function (n) { return window.ChunkedUpload ? ChunkedUpload.formatBytes(n) : sizeText(n); };

  function renderProgress() {
    if (!progressEl) return;
    clearTimeout(hideTimer);
    var total = 0, sent = 0, done = 0, failed = 0;
    queue.forEach(function (q) {
      total += q.file.size;
      sent += q.state === 'waiting' ? 0 : (q.state === 'sending' ? q.sent : q.file.size);
      if (q.state === 'done') done++;
      if (q.state === 'error' || q.state === 'cancelled') failed++;
    });
    var finished = !running;
    var pct = total ? Math.floor(sent / total * 100) : 0;
    var head = finished
      ? (failed ? done + ' of ' + queue.length + ' added · ' + failed + ' not added' : (queue.length === 1 ? 'Upload complete' : 'All ' + queue.length + ' files added'))
      : 'Uploading ' + Math.min(done + failed + 1, queue.length) + ' of ' + queue.length + ' · ' + pct + '%';
    progressEl.hidden = false;
    progressEl.className = 'docs-progress' + (finished ? (failed ? ' is-warn' : ' is-done') : '');
    progressEl.innerHTML =
      '<div class="docs-progress-head"><span class="docs-progress-title" role="status">' + esc(head) + '</span>' +
      '<button type="button" class="docs-progress-btn" data-upload-' + (finished ? 'close' : 'cancel') + '>' + (finished ? 'Close' : 'Cancel') + '</button></div>' +
      (queue.length > 1 ? '<div class="docs-bar docs-bar--total"><span style="width:' + pct + '%"></span></div>' : '') +
      '<ul class="docs-up-list">' + queue.map(function (q) {
        var p = q.file.size ? Math.floor((q.state === 'sending' ? q.sent : (q.state === 'waiting' ? 0 : q.file.size)) / q.file.size * 100) : 0;
        var text = q.state === 'waiting' ? 'Waiting · ' + fmt(q.file.size)
          : q.state === 'sending' ? (q.sent >= q.file.size ? 'Saving…' : p + '% · ' + fmt(q.sent) + ' of ' + fmt(q.file.size))
          : q.note;
        return '<li class="docs-up is-' + q.state + '"><span class="docs-up-name" title="' + esc(q.file.name) + '">' + esc(q.file.name) + '</span>' +
          '<span class="docs-up-state">' + esc(text) + '</span>' +
          '<span class="docs-bar"><span style="width:' + (q.state === 'error' || q.state === 'cancelled' ? 100 : p) + '%"></span></span></li>';
      }).join('') + '</ul>';
    if (finished && !failed) hideTimer = setTimeout(closeProgress, 5000);
  }
  function closeProgress() {
    if (running || !progressEl) return;
    queue = [];
    progressEl.hidden = true;
    progressEl.innerHTML = '';
  }
  if (progressEl) {
    progressEl.addEventListener('click', function (e) {
      if (e.target.closest('[data-upload-cancel]') && cancelCtl) cancelCtl.abort();
      if (e.target.closest('[data-upload-close]')) closeProgress();
    });
  }
  window.addEventListener('beforeunload', function (e) {
    if (running) { e.preventDefault(); e.returnValue = ''; }
  });

  // What the server did with one finished file.
  function outcome(q, res) {
    var errors = (res && res.errors) || [];
    if (res && res.success && (res.already || []).length) { q.state = 'done'; q.note = 'Already on this truck'; }
    else if (res && res.success && (res.reused || []).length) { q.state = 'done'; q.note = 'Added · the same file was already stored, so it is shared'; }
    else if (res && res.success) { q.state = 'done'; q.note = 'Uploaded · ' + fmt(q.file.size); }
    else { q.state = 'error'; q.note = errors.join(' ') || (res && res.error) || 'Not added'; }
  }

  function runQueue() {
    if (running) return;
    var q = queue.filter(function (x) { return x.state === 'waiting'; })[0];
    if (!q) { renderProgress(); return; }
    running = true;
    if (!cancelCtl || cancelCtl.signal.aborted) cancelCtl = new AbortController();
    q.state = 'sending';
    q.sent = 0;
    renderProgress();
    var last = 0;
    ChunkedUpload.send('../api/add_equipment_upload.php', q.file, { equipment_id: D.equipmentId, field: D.field }, {
      signal: cancelCtl.signal,
      onProgress: function (sent) {
        q.sent = sent;
        var now = Date.now();
        if (now - last > 120 || sent >= q.file.size) { last = now; renderProgress(); }
      }
    }).then(function (res) {
      outcome(q, res);
      if (q.state === 'done') return refresh(true).catch(function () { /* the list catches up next time */ });
    }, function (err) {
      if (err && err.name === 'AbortError') {
        queue.forEach(function (x) { if (x.state === 'waiting' || x.state === 'sending') { x.state = 'cancelled'; x.note = 'Cancelled'; } });
      } else {
        q.state = 'error';
        q.note = (err && err.message) || 'Upload failed';
      }
    }).then(function () {
      running = false;
      runQueue();
    });
  }

  function upload(list) {
    if (!CAN_EDIT || !list || !list.length) return;
    if (!window.ChunkedUpload) { setStatus('The uploader did not load. Reload the page and try again.', 'error'); return; }
    if (!running) queue = queue.filter(function (q) { return q.state === 'waiting'; });
    Array.prototype.forEach.call(list, function (f) {
      if (!f.size) queue.push({ file: f, state: 'error', note: 'This file is empty', sent: 0 });
      else queue.push({ file: f, state: 'waiting', sent: 0, note: '' });
    });
    if (statusEl) statusEl.hidden = true;
    renderProgress();
    runQueue();
  }

  function removeFile(id) {
    var f = fileById(id);
    if (!CAN_EDIT || !f) return;
    var shared = f.also_on.length;
    var question = shared
      ? 'Remove "' + f.name + '" from this truck? It stays on ' + trucksText(shared) + ' that ' + (shared === 1 ? 'has' : 'have') + ' it (' + f.also_on.join(', ') + ').'
      : 'Delete "' + f.name + '"? This cannot be undone.';
    if (!confirm(question)) return;
    var body = new URLSearchParams({ id: String(id) });
    fetch('../api/delete_equipment_upload.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) throw new Error((res && res.error) || 'Delete failed');
        setStatus(shared ? 'Removed "' + f.name + '" from this truck.' : 'Deleted "' + f.name + '".');
        return refresh(false);
      })
      .catch(function (err) { setStatus(err.message || 'Delete failed', 'error'); });
  }

  // Upload: the button, or files dropped on the list.
  var fileInput = document.getElementById('docsFileInput');
  var uploadBtn = document.getElementById('docsUploadBtn');
  if (CAN_EDIT && uploadBtn && fileInput) {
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

  // ---------- from another truck ----------
  var modal = document.getElementById('docsAttachModal');
  var attachList = document.getElementById('docsAttachList');
  var attachFilter = document.getElementById('docsAttachFilter');
  function renderAttachList() {
    if (!attachList) return;
    var q = (attachFilter.value || '').trim().toLowerCase();
    var shown = others.filter(function (f) { return !q || (f.name + ' ' + f.machines.join(' ')).toLowerCase().indexOf(q) !== -1; });
    attachList.innerHTML = shown.length ? shown.map(function (f) {
      var t = typeOf((f.name.split('.').pop() || '').toLowerCase());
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
  select(null);
  renderPreview();

  // The card headers stick right under the sticky Back/heading bar.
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
