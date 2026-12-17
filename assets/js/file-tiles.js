/**
 * Files shown as large tiles (like File Explorer), a preview window, and an
 * upload queue with progress. For every page that lists or uploads files.
 * Styles: assets/css/file-tiles.css. Needs assets/js/chunked-upload.js for
 * uploads, and PDF.js (assets/vendor/pdfjs) for PDF previews.
 *
 * A file is { id, name, url, ext?, size?, added?, also_on?: [labels] }.
 *
 *   FileTiles.render(listEl, files, {
 *     canDelete: true,
 *     onPreview: function (file, index) {},     // default: FilePreview.open
 *     onDelete:  function (file) {},
 *     empty: 'HTML shown when there are no files',
 *     sharedLabel: function (file) { return 'Also on …' }   // optional
 *   })
 *   Each tile has the name, size and date, Delete in its top corner and a
 *   Preview button along the bottom (never side by side). Double-click or Enter previews, the
 *   Delete key deletes, arrow keys move between tiles.
 *
 *   FilePreview.configure({ pdfjs: '/assets/vendor/pdfjs/' })
 *   FilePreview.open(files, index)   one large window; PDFs show their pages
 *     only (no toolbar), drawn as they scroll into view. Left/right arrows
 *     go to the previous/next file, Escape closes.
 *
 *   var q = UploadQueue.create(panelEl, {
 *     url: '../api/add_x.php',
 *     fields: function () { return { equipment_id: 5 }; },   // sent with every piece
 *     outcome: function (res, file) { return { ok: true, note: 'Uploaded' }; },  // optional
 *     onFileDone: function (res, file) { return promise },  // e.g. refresh the list
 *     onAllDone: function (summary) {}
 *   });
 *   q.add(fileList); q.isRunning();
 *   One file at a time, in pieces (Cloudflare's 100 MB request limit), with
 *   an overall bar, a bar per file, Cancel, and the reason a file failed.
 */
(function () {
  'use strict';

  // ---------- helpers ----------
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  var IMG = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
  function extOf(f) {
    if (f.ext) return String(f.ext).toLowerCase();
    var m = /\.([A-Za-z0-9]{1,8})$/.exec(f.name || f.url || '');
    return m ? m[1].toLowerCase() : '';
  }
  function typeOf(ext) {
    if (ext === 'pdf') return { cls: 'pdf', label: 'PDF' };
    if (IMG.indexOf(ext) !== -1) return { cls: 'img', label: ext.toUpperCase().slice(0, 4) };
    if (['doc', 'docx', 'rtf', 'odt', 'txt'].indexOf(ext) !== -1) return { cls: 'doc', label: ext.toUpperCase().slice(0, 4) };
    if (['xls', 'xlsx', 'csv', 'ods'].indexOf(ext) !== -1) return { cls: 'sheet', label: ext.toUpperCase().slice(0, 4) };
    if (['dwg', 'dxf', 'step', 'stp', 'sldprt', 'sldasm', 'slddrw'].indexOf(ext) !== -1) return { cls: 'cad', label: ext.toUpperCase().slice(0, 4) };
    return { cls: 'other', label: (ext || 'FILE').toUpperCase().slice(0, 4) };
  }
  function sizeText(n) {
    if (!n) return '';
    if (n < 1024) return n + ' B';
    if (n < 1048576) return Math.round(n / 1024) + ' KB';
    if (n < 1073741824) return (n / 1048576).toFixed(n < 10485760 ? 1 : 0) + ' MB';
    return (n / 1073741824).toFixed(2) + ' GB';
  }
  function svg(path, size) {
    return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
  }
  var ICON = {
    eye: svg('<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>'),
    trash: svg('<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>'),
    doc: svg('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>', 44),
    left: svg('<polyline points="15 18 9 12 15 6"/>', 20),
    right: svg('<polyline points="9 18 15 12 9 6"/>', 20),
    close: svg('<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>', 20)
  };
  // A big file icon with the type written on a coloured band (like Explorer's).
  function bigIcon(t) {
    return '<svg class="ft-icon ft-icon--' + t.cls + '" viewBox="0 0 96 112" aria-hidden="true">' +
      '<path class="ft-icon-page" d="M8 6a6 6 0 0 1 6-6h46l28 28v78a6 6 0 0 1-6 6H14a6 6 0 0 1-6-6z"/>' +
      '<path class="ft-icon-fold" d="M60 0v22a6 6 0 0 0 6 6h22z"/>' +
      '<rect class="ft-icon-band" x="0" y="56" width="78" height="30" rx="5"/>' +
      '<text x="39" y="77" text-anchor="middle">' + esc(t.label) + '</text></svg>';
  }

  // ---------- tiles ----------
  var FileTiles = {
    render: function (listEl, files, opts) {
      opts = opts || {};
      listEl._ftFiles = files;
      listEl._ftOpts = opts;
      listEl.classList.add('ft-grid');
      listEl.setAttribute('role', 'list');
      if (!files.length) {
        listEl.innerHTML = opts.empty ? '<li class="ft-empty">' + opts.empty + '</li>' : '';
        return;
      }
      listEl.innerHTML = files.map(function (f, i) {
        var ext = extOf(f);
        var t = typeOf(ext);
        var meta = [sizeText(f.size), f.added ? f.added : ''].filter(Boolean).join(' · ');
        var shared = opts.sharedLabel ? opts.sharedLabel(f) : (f.also_on && f.also_on.length ? 'Also on ' + f.also_on.join(', ') : '');
        var thumb = IMG.indexOf(ext) !== -1
          ? '<img class="ft-photo" src="' + esc(f.url) + '" alt="" loading="lazy" decoding="async">'
          : bigIcon(t);
        // Delete sits in the top corner and Preview along the bottom: never side by side.
        return '<li class="ft-tile" role="listitem" tabindex="' + (i === 0 ? 0 : -1) + '" data-index="' + i + '" title="' + esc(f.name) + '">' +
          (opts.canDelete ? '<button type="button" class="ft-btn ft-btn--delete" data-ft-delete aria-label="Delete ' + esc(f.name) + '" title="Delete">' + ICON.trash + '<span>Delete</span></button>' : '') +
          '<div class="ft-thumb">' + thumb + '</div>' +
          '<div class="ft-name">' + esc(f.name) + '</div>' +
          (meta ? '<div class="ft-meta">' + esc(meta) + '</div>' : '') +
          (shared ? '<div class="ft-shared">' + esc(shared) + '</div>' : '') +
          '<div class="ft-actions">' +
            '<button type="button" class="ft-btn ft-btn--preview" data-ft-preview>' + ICON.eye + '<span>Preview</span></button>' +
          '</div></li>';
      }).join('');
      // A broken image link shows the file icon instead.
      listEl.querySelectorAll('img.ft-photo').forEach(function (img) {
        img.addEventListener('error', function () {
          var f = files[Number(img.closest('.ft-tile').getAttribute('data-index'))];
          img.outerHTML = bigIcon(typeOf(extOf(f)));
        }, { once: true });
      });
      if (!listEl._ftBound) {
        listEl._ftBound = true;
        var fileOf = function (tile) {
          var i = Number(tile.getAttribute('data-index'));
          return { file: listEl._ftFiles[i], index: i };
        };
        var preview = function (tile) {
          var x = fileOf(tile);
          if (!x.file) return;
          var o = listEl._ftOpts;
          if (o.onPreview) o.onPreview(x.file, x.index);
          else FilePreview.open(listEl._ftFiles, x.index);
        };
        listEl.addEventListener('click', function (e) {
          var tile = e.target.closest('.ft-tile');
          if (!tile) return;
          if (e.target.closest('[data-ft-delete]')) { var x = fileOf(tile); if (listEl._ftOpts.onDelete) listEl._ftOpts.onDelete(x.file); return; }
          if (e.target.closest('[data-ft-preview]')) { preview(tile); return; }
          tile.focus();
        });
        listEl.addEventListener('dblclick', function (e) {
          var tile = e.target.closest('.ft-tile');
          if (tile && !e.target.closest('button')) preview(tile);
        });
        listEl.addEventListener('keydown', function (e) {
          var tile = e.target.closest('.ft-tile');
          if (!tile || e.target !== tile) return;
          var tiles = Array.prototype.slice.call(listEl.querySelectorAll('.ft-tile'));
          var i = tiles.indexOf(tile);
          var next = null;
          if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); preview(tile); return; }
          if (e.key === 'Delete' && listEl._ftOpts.canDelete && listEl._ftOpts.onDelete) { e.preventDefault(); listEl._ftOpts.onDelete(fileOf(tile).file); return; }
          if (e.key === 'ArrowRight') next = tiles[i + 1];
          else if (e.key === 'ArrowLeft') next = tiles[i - 1];
          else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            // The tile straight below or above.
            var r = tile.getBoundingClientRect();
            var down = e.key === 'ArrowDown';
            var best = null, bestD = Infinity;
            tiles.forEach(function (t) {
              var q = t.getBoundingClientRect();
              if (down ? q.top <= r.top + 4 : q.top >= r.top - 4) return;
              var d = Math.abs(q.top - r.top) * 1000 + Math.abs(q.left - r.left);
              if (d < bestD) { bestD = d; best = t; }
            });
            next = best;
          }
          else if (e.key === 'Home') next = tiles[0];
          else if (e.key === 'End') next = tiles[tiles.length - 1];
          if (next) {
            e.preventDefault();
            tiles.forEach(function (t) { t.tabIndex = -1; });
            next.tabIndex = 0;
            next.focus();
          }
        });
      }
    },
    // Briefly highlight tiles for files that were just added.
    flash: function (listEl, ids) {
      var files = listEl._ftFiles || [];
      var first = null;
      files.forEach(function (f, i) {
        if (ids.indexOf(f.id) === -1) return;
        var tile = listEl.querySelector('.ft-tile[data-index="' + i + '"]');
        if (!tile) return;
        tile.classList.add('is-new');
        if (!first) first = tile;
      });
      if (first) first.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    },
    typeOf: typeOf, extOf: extOf, sizeText: sizeText, esc: esc
  };

  // ---------- preview window ----------
  var P = { pdfjs: '', lib: null, el: null, files: [], index: 0, open: null, returnFocus: null };

  function loadPdfLib() {
    if (!P.lib) {
      var base = P.pdfjs || '/assets/vendor/pdfjs/';
      P.lib = import(base + 'pdf.min.js').then(function (lib) {
        lib.GlobalWorkerOptions.workerSrc = base + 'pdf.worker.min.js';
        return lib;
      });
      P.lib.catch(function () { P.lib = null; });
    }
    return P.lib;
  }
  function build() {
    if (P.el) return P.el;
    var el = document.createElement('div');
    el.className = 'fp';
    el.hidden = true;
    el.innerHTML =
      '<div class="fp-dialog" role="dialog" aria-modal="true" aria-labelledby="fpTitle">' +
        '<div class="fp-head">' +
          '<div class="fp-nav">' +
            '<button type="button" class="fp-icon-btn" data-fp-prev aria-label="Previous file" title="Previous (←)">' + ICON.left + '</button>' +
            '<span class="fp-count" data-fp-count></span>' +
            '<button type="button" class="fp-icon-btn" data-fp-next aria-label="Next file" title="Next (→)">' + ICON.right + '</button>' +
          '</div>' +
          '<h3 class="fp-title" id="fpTitle"></h3>' +
          '<div class="fp-actions">' +
            '<a class="fp-btn" data-fp-open target="_blank" rel="noopener">Open</a>' +
            '<a class="fp-btn" data-fp-download>Download</a>' +
            '<button type="button" class="fp-btn" data-fp-print>Print</button>' +
            '<button type="button" class="fp-icon-btn fp-close" data-fp-close aria-label="Close" title="Close (Esc)">' + ICON.close + '</button>' +
          '</div>' +
        '</div>' +
        '<div class="fp-viewer" data-fp-viewer></div>' +
      '</div>';
    document.body.appendChild(el);
    el.addEventListener('click', function (e) {
      if (e.target === el || e.target.closest('[data-fp-close]')) { FilePreview.close(); return; }
      if (e.target.closest('[data-fp-prev]')) { go(-1); return; }
      if (e.target.closest('[data-fp-next]')) { go(1); return; }
      if (e.target.closest('[data-fp-print]')) printFile(P.files[P.index]);
    });
    document.addEventListener('keydown', function (e) {
      if (el.hidden) return;
      if (e.key === 'Escape') { e.preventDefault(); FilePreview.close(); }
      else if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && !inField(e.target)) { e.preventDefault(); go(e.key === 'ArrowLeft' ? -1 : 1); }
      else if (e.key === 'Tab') {
        // Keep the keyboard inside the window.
        var items = Array.prototype.filter.call(el.querySelectorAll('button:not([disabled]),a[href]'), function (x) { return x.offsetParent !== null; });
        if (!items.length) return;
        var first = items[0], last = items[items.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    });
    P.el = el;
    return el;
  }
  function inField(t) { return !!(t && t.closest && t.closest('input,textarea,select')); }
  function go(step) {
    var n = P.index + step;
    if (n < 0 || n >= P.files.length) return;
    P.index = n;
    show();
  }
  function closePdf() {
    if (!P.open) return;
    P.open.closed = true;
    if (P.open.seen) P.open.seen.disconnect();
    if (P.open.sized) P.open.sized.disconnect();
    if (P.open.task) P.open.task.destroy();
    P.open = null;
  }
  function message(viewer, f, text, withDownload) {
    viewer.innerHTML = '<div class="fp-empty">' + ICON.doc + '<strong>' + esc(f.name) + '</strong>' + esc(text) +
      (withDownload ? '<br><a class="fp-btn fp-btn--primary" href="' + esc(f.url) + '" download="' + esc(f.name) + '">Download</a>' : '') + '</div>';
  }
  function show() {
    var el = build();
    var f = P.files[P.index];
    var viewer = el.querySelector('[data-fp-viewer]');
    closePdf();
    viewer.className = 'fp-viewer';
    viewer.innerHTML = '';
    viewer.scrollTop = 0;
    var title = el.querySelector('.fp-title');
    title.textContent = f.name;
    title.title = f.name;
    var many = P.files.length > 1;
    el.querySelector('.fp-nav').hidden = !many;
    el.querySelector('[data-fp-count]').textContent = (P.index + 1) + ' of ' + P.files.length;
    el.querySelector('[data-fp-prev]').disabled = P.index === 0;
    el.querySelector('[data-fp-next]').disabled = P.index === P.files.length - 1;
    el.querySelector('[data-fp-open]').href = f.url;
    var dl = el.querySelector('[data-fp-download]');
    dl.href = f.url;
    dl.setAttribute('download', f.name);
    var ext = extOf(f);
    el.querySelector('[data-fp-print]').disabled = !(ext === 'pdf' || IMG.indexOf(ext) !== -1);
    if (ext === 'pdf') showPdf(viewer, f);
    else if (IMG.indexOf(ext) !== -1) {
      viewer.classList.add('is-image');
      var img = document.createElement('img');
      img.src = f.url;
      img.alt = f.name;
      img.onerror = function () { message(viewer, f, 'The image could not be loaded.', true); };
      viewer.appendChild(img);
    } else {
      message(viewer, f, (ext ? '.' + ext.toUpperCase() + ' files' : 'This file') + ' cannot be shown here.', true);
    }
  }
  function showPdf(viewer, f) {
    var state = P.open = { closed: false };
    viewer.classList.add('is-pdf');
    var box = document.createElement('div');
    box.className = 'fp-pdf';
    box.innerHTML = '<div class="fp-loading">Loading…</div>';
    viewer.appendChild(box);
    var base = P.pdfjs || '/assets/vendor/pdfjs/';
    loadPdfLib().then(function (lib) {
      if (state.closed) return null;
      state.task = lib.getDocument({
        url: f.url,
        cMapUrl: base + 'cmaps/', cMapPacked: true,
        standardFontDataUrl: base + 'standard_fonts/',
        wasmUrl: base + 'wasm/', iccUrl: base + 'iccs/',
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
          sheet.className = 'fp-page';
          sheet.setAttribute('data-page', n);
          sheet.setAttribute('aria-label', 'Page ' + n + ' of ' + doc.numPages);
          fitSheet(viewer, sheet, v);
          box.appendChild(sheet);
        }
        // Draw a page when it comes near the view, clear it when it is far away.
        state.seen = new IntersectionObserver(function (entries) {
          entries.forEach(function (e) {
            if (e.isIntersecting) drawPage(viewer, state, e.target);
            else clearPage(e.target);
          });
        }, { root: viewer, rootMargin: '150% 0px' });
        box.querySelectorAll('.fp-page').forEach(function (el) { state.seen.observe(el); });
        state.width = box.clientWidth;
        state.height = viewer.clientHeight;
        state.sized = new ResizeObserver(function () {
          if (Math.abs(box.clientWidth - state.width) < 8 && Math.abs(viewer.clientHeight - state.height) < 8) return;
          state.width = box.clientWidth;
          state.height = viewer.clientHeight;
          clearTimeout(state.redraw);
          state.redraw = setTimeout(function () {
            box.querySelectorAll('.fp-page').forEach(function (el) {
              if (el._size) fitSheet(viewer, el, el._size);
              if (el.getAttribute('data-drawn')) { clearPage(el); state.seen.unobserve(el); state.seen.observe(el); }
            });
          }, 150);
        });
        state.sized.observe(viewer);
      });
    }).catch(function (err) {
      if (state.closed) return;
      var locked = err && err.name === 'PasswordException';
      message(viewer, f, locked ? 'This PDF is password protected.' : 'This PDF could not be shown here.', true);
    });
  }
  // Pages fit the width; a wide page (a drawing) also fits the height, so it shows whole.
  function fitSheet(viewer, el, v) {
    el._size = { width: v.width, height: v.height };
    el.style.aspectRatio = v.width + ' / ' + v.height;
    el.style.maxWidth = v.width > v.height
      ? Math.max(200, Math.floor((viewer.clientHeight - 26) * v.width / v.height)) + 'px'
      : '';
  }
  function drawPage(viewer, state, el) {
    if (state.closed || el.getAttribute('data-drawn')) return;
    el.setAttribute('data-drawn', '1');
    state.doc.getPage(Number(el.getAttribute('data-page'))).then(function (page) {
      if (state.closed || !el.getAttribute('data-drawn')) return;
      var base = page.getViewport({ scale: 1 });
      fitSheet(viewer, el, base);
      var ratio = Math.min(window.devicePixelRatio || 1, 2);
      var vp = page.getViewport({ scale: ((el.clientWidth || base.width) / base.width) * ratio });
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
    }).catch(function () { /* cancelled, or closed */ });
  }
  function clearPage(el) {
    if (!el.getAttribute('data-drawn')) return;
    el.removeAttribute('data-drawn');
    if (el._task) { el._task.cancel(); el._task = null; }
    var c = el.querySelector('canvas');
    if (c) { c.width = 0; c.height = 0; }
    el.innerHTML = '';
  }
  function printFile(f) {
    if (!f) return;
    var ext = extOf(f);
    var old = document.getElementById('fpPrintFrame');
    if (old) old.remove();
    var pf = document.createElement('iframe');
    pf.id = 'fpPrintFrame';
    pf.style.cssText = 'position:fixed;width:1px;height:1px;border:0;right:0;bottom:0;opacity:0';
    if (ext === 'pdf') {
      // The browser prints the PDF itself from a hidden frame.
      pf.onload = function () {
        try { pf.contentWindow.focus(); pf.contentWindow.print(); } catch (err) { window.open(f.url, '_blank'); }
      };
      pf.src = f.url;
    } else {
      pf.srcdoc = '<!DOCTYPE html><html><head><title>' + esc(f.name) + '</title><style>@page{margin:12mm}html,body{margin:0;height:100%}img{max-width:100%;max-height:100%;display:block;margin:auto}</style></head>' +
        '<body><img src="' + esc(new URL(f.url, location.href).href) + '" alt=""></body></html>';
      pf.onload = function () {
        var im = pf.contentDocument.querySelector('img');
        var go2 = function () { pf.contentWindow.focus(); pf.contentWindow.print(); };
        if (im.complete) go2(); else im.onload = go2;
      };
    }
    document.body.appendChild(pf);
  }

  var FilePreview = {
    configure: function (o) { if (o && o.pdfjs) P.pdfjs = o.pdfjs; },
    open: function (files, index) {
      if (!files || !files.length) return;
      var el = build();
      P.files = files.slice();
      P.index = Math.max(0, Math.min(index || 0, files.length - 1));
      P.returnFocus = document.activeElement;
      el.hidden = false;
      document.documentElement.classList.add('fp-open');
      show();
      el.querySelector('[data-fp-close]').focus();
    },
    close: function () {
      if (!P.el || P.el.hidden) return;
      closePdf();
      P.el.hidden = true;
      P.el.querySelector('[data-fp-viewer]').innerHTML = '';
      document.documentElement.classList.remove('fp-open');
      if (P.returnFocus && P.returnFocus !== document.body && document.contains(P.returnFocus) && P.returnFocus.focus) P.returnFocus.focus();
      else if (document.activeElement && P.el.contains(document.activeElement)) document.activeElement.blur();
    },
    isOpen: function () { return !!P.el && !P.el.hidden; }
  };

  // ---------- upload queue with progress ----------
  var UploadQueue = {
    create: function (panelEl, opts) {
      opts = opts || {};
      var queue = [];
      var running = false;
      var ctl = null;
      var hideTimer = null;
      var fmt = function (n) { return window.ChunkedUpload ? ChunkedUpload.formatBytes(n) : sizeText(n); };
      var outcome = opts.outcome || function (res) {
        if (res && res.success) return { ok: true, note: 'Uploaded' };
        return { ok: false, note: (res && ((res.errors && res.errors.join(' ')) || res.error)) || 'Not added' };
      };

      // One small card: what is happening, the file being sent, one bar.
      // Only files that did not make it are listed, each with the reason.
      function render() {
        clearTimeout(hideTimer);
        var total = 0, sent = 0, done = 0, failed = 0, cancelled = 0, cur = null;
        queue.forEach(function (q) {
          total += q.file.size;
          sent += q.state === 'waiting' ? 0 : (q.state === 'sending' ? q.sent : q.file.size);
          if (q.state === 'done') done++;
          if (q.state === 'error') failed++;
          if (q.state === 'cancelled') cancelled++;
          if (q.state === 'sending') cur = q;
        });
        var finished = !running;
        var n = queue.length;
        var pct = total ? Math.floor(sent / total * 100) : 0;
        var bad = failed + cancelled;
        var state = !finished ? 'busy' : (bad ? 'warn' : 'done');
        var title, sub;
        if (!finished) {
          title = n > 1 ? 'Uploading ' + Math.min(done + bad + 1, n) + ' of ' + n : 'Uploading';
          sub = cur ? (cur.sent >= cur.file.size ? 'Saving ' : '') + cur.file.name : '';
        } else if (!bad) {
          title = n === 1 ? 'File uploaded' : n + ' files uploaded';
          sub = n === 1 ? queue[0].file.name : '';
        } else {
          title = cancelled && !failed && !done ? 'Upload cancelled'
            : done + ' of ' + n + ' uploaded';
          sub = '';
        }
        var icon = state === 'busy' ? '<span class="up-spin" aria-hidden="true"></span>'
          : state === 'done' ? '<svg class="up-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>'
          : '<svg class="up-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 7v6M12 16.5v.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>';
        var problems = queue.filter(function (q) { return q.state === 'error' || (q.state === 'cancelled' && done + failed > 0); });
        panelEl.hidden = false;
        panelEl.className = 'up-panel is-' + state;
        panelEl.innerHTML =
          '<div class="up-head">' +
            '<span class="up-badge">' + icon + '</span>' +
            '<span class="up-text"><span class="up-title" role="status">' + esc(title) + '</span>' +
              (sub ? '<span class="up-sub" title="' + esc(sub) + '">' + esc(sub) + '</span>' : '') + '</span>' +
            (state === 'busy' ? '<span class="up-pct">' + pct + '%</span>' : '') +
            '<button type="button" class="up-btn" data-up-' + (finished ? 'close' : 'cancel') + '>' + (finished ? 'Close' : 'Cancel') + '</button>' +
          '</div>' +
          '<div class="up-bar"><span style="width:' + (finished ? 100 : pct) + '%"></span></div>' +
          (finished && problems.length ? '<ul class="up-list">' + problems.map(function (q) {
            return '<li class="up-item"><span class="up-name" title="' + esc(q.file.name) + '">' + esc(q.file.name) + '</span>' +
              '<span class="up-state">' + esc(q.note || 'Not uploaded') + '</span></li>';
          }).join('') + '</ul>' : '');
        if (finished && !bad && !opts.keepOpen) hideTimer = setTimeout(close, 4000);
      }
      function close() {
        if (running) return;
        queue = [];
        panelEl.hidden = true;
        panelEl.innerHTML = '';
      }
      panelEl.addEventListener('click', function (e) {
        if (e.target.closest('[data-up-cancel]') && ctl) ctl.abort();
        if (e.target.closest('[data-up-close]')) close();
      });
      window.addEventListener('beforeunload', function (e) {
        if (running) { e.preventDefault(); e.returnValue = ''; }
      });

      function next() {
        if (running) return;
        var q = queue.filter(function (x) { return x.state === 'waiting'; })[0];
        if (!q) {
          render();
          if (opts.onAllDone) opts.onAllDone({
            added: queue.filter(function (x) { return x.state === 'done'; }).length,
            failed: queue.filter(function (x) { return x.state === 'error' || x.state === 'cancelled'; }).length
          });
          return;
        }
        running = true;
        if (!ctl || ctl.signal.aborted) ctl = new AbortController();
        q.state = 'sending';
        q.sent = 0;
        render();
        var last = 0;
        var fields = typeof opts.fields === 'function' ? opts.fields(q.file) : (opts.fields || {});
        ChunkedUpload.send(opts.url, q.file, fields, {
          signal: ctl.signal,
          onProgress: function (s) {
            q.sent = s;
            var now = Date.now();
            if (now - last > 120 || s >= q.file.size) { last = now; render(); }
          }
        }).then(function (res) {
          var o = outcome(res, q.file);
          q.state = o.ok ? 'done' : 'error';
          q.note = o.note;
          if (o.ok && opts.onFileDone) return Promise.resolve(opts.onFileDone(res, q.file)).catch(function () { /* the list catches up later */ });
        }, function (err) {
          if (err && err.name === 'AbortError') {
            queue.forEach(function (x) { if (x.state === 'waiting' || x.state === 'sending') { x.state = 'cancelled'; x.note = 'Cancelled'; } });
          } else {
            q.state = 'error';
            q.note = (err && err.message) || 'Upload failed';
          }
        }).then(function () {
          running = false;
          next();
        });
      }

      return {
        add: function (list) {
          if (!list || !list.length) return;
          if (!window.ChunkedUpload) { alert('The uploader did not load. Reload the page and try again.'); return; }
          if (!running) queue = queue.filter(function (q) { return q.state === 'waiting'; });
          Array.prototype.forEach.call(list, function (f) {
            if (!f.size) queue.push({ file: f, state: 'error', note: 'This file is empty', sent: 0 });
            else queue.push({ file: f, state: 'waiting', sent: 0, note: '' });
          });
          render();
          next();
        },
        isRunning: function () { return running; },
        close: close
      };
    }
  };

  window.FileTiles = FileTiles;
  window.FilePreview = FilePreview;
  window.UploadQueue = UploadQueue;
})();
