/**
 * Chunked file upload, for every upload form.
 *
 * Production sits behind Cloudflare, which turns away any request over 100 MB
 * (and PHP takes at most 20 files per request), so each file is sent on its
 * own, in 16 MB pieces, and the server puts it back together
 * (src/upload_chunks.php). Upload progress is reported as it goes.
 *
 *   ChunkedUpload.send(url, file, fields, {
 *     onProgress: function (sentBytes, totalBytes) {},
 *     signal: abortController.signal          // optional: cancel
 *   }) -> Promise of the server's answer to the last piece (its JSON)
 *
 * fields are the handler's own form fields (e.g. equipment_id), sent with
 * every piece. A piece that fails on a network blip or a busy server is sent
 * again (3 tries). Failures reject with an Error whose message can be shown
 * as is; a cancel rejects with err.name === 'AbortError'.
 *
 *   ChunkedUpload.formatBytes(n) -> "12.4 MB"
 */
(function () {
  'use strict';
  var PIECE = 16 * 1024 * 1024;
  var TRIES = 3;

  function newId() {
    var a = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }
  function aborted() { var e = new Error('Upload cancelled'); e.name = 'AbortError'; return e; }
  function wait(ms, signal) {
    return new Promise(function (resolve, reject) {
      var t = setTimeout(resolve, ms);
      if (signal) signal.addEventListener('abort', function () { clearTimeout(t); reject(aborted()); }, { once: true });
    });
  }

  // One request, with upload progress (fetch cannot report it).
  function post(url, form, onUp, signal) {
    return new Promise(function (resolve, reject) {
      if (signal && signal.aborted) { reject(aborted()); return; }
      var xhr = new XMLHttpRequest();
      xhr.open('POST', url);
      xhr.withCredentials = true;
      xhr.upload.onprogress = function (e) { if (e.lengthComputable && onUp) onUp(e.loaded, e.total); };
      xhr.onload = function () {
        var json = null;
        try { json = JSON.parse(xhr.responseText); } catch (err) { /* an error page, not our answer */ }
        resolve({ status: xhr.status, json: json });
      };
      xhr.onerror = function () { resolve({ status: 0, json: null }); };
      xhr.ontimeout = xhr.onerror;
      xhr.onabort = function () { reject(aborted()); };
      if (signal) signal.addEventListener('abort', function () { xhr.abort(); }, { once: true });
      xhr.send(form);
    });
  }

  function message(res, file) {
    var j = res.json;
    if (j && (j.error || (j.errors && j.errors.length))) return j.error || j.errors.join(' ');
    if (res.status === 413) return file.name + ' is too large for the server.';
    if (res.status === 401 || res.status === 403) return 'Your session has ended. Sign in again and retry.';
    if (res.status === 0) return 'The connection dropped while sending ' + file.name + '.';
    return 'The server could not take ' + file.name + ' (error ' + res.status + ').';
  }
  // Worth sending again: no answer, a busy or restarting server, a gateway hiccup.
  function retriable(res) {
    return res.status === 0 || res.status === 408 || res.status === 429 || (res.status >= 500 && !res.json);
  }

  function send(url, file, fields, opts) {
    opts = opts || {};
    var signal = opts.signal;
    var total = file.size;
    var id = newId();
    var offset = 0;
    var report = function (sent) { if (opts.onProgress) opts.onProgress(Math.min(sent, total), total); };

    if (!total) return Promise.reject(new Error(file.name + ' is empty.'));

    function piece(tries) {
      var end = Math.min(offset + PIECE, total);
      var form = new FormData();
      Object.keys(fields || {}).forEach(function (k) { form.append(k, fields[k]); });
      form.append('upload_id', id);
      form.append('offset', String(offset));
      form.append('total_size', String(total));
      form.append('file_name', file.name);
      form.append('file_type', file.type || '');
      form.append('chunk', file.slice(offset, end), file.name);
      var start = offset;
      return post(url, form, function (loaded, size) {
        // The request is a little bigger than the piece (the form fields).
        report(start + Math.round((end - start) * (size ? loaded / size : 0)));
      }, signal).then(function (res) {
        var last = end >= total;
        if (res.status === 200 && res.json && res.json.success !== false) {
          offset = end;
          report(offset);
          return last ? res.json : piece(0);
        }
        // The server's own answer to the whole file (e.g. "File type not allowed").
        if (last && res.json && res.json.errors) return res.json;
        if (retriable(res) && tries + 1 < TRIES) {
          report(start);
          return wait(1500 * (tries + 1), signal).then(function () { return piece(tries + 1); });
        }
        throw new Error(message(res, file));
      });
    }
    report(0);
    return piece(0);
  }

  function formatBytes(n) {
    if (!n) return '0 B';
    if (n < 1024) return n + ' B';
    if (n < 1048576) return Math.round(n / 1024) + ' KB';
    if (n < 1073741824) return (n / 1048576).toFixed(n < 10485760 ? 1 : 0) + ' MB';
    return (n / 1073741824).toFixed(2) + ' GB';
  }

  window.ChunkedUpload = { send: send, formatBytes: formatBytes, PIECE: PIECE };
})();
