// Page-specific script for <key>. Linked automatically by portal_start()
// (deferred) because it lives in this directory — delete this file if unneeded.
//
// To read PHP-origin data without inline <?php ?> interpolation, pass
// 'page_data' => $someArray to portal_start()'s opts, then read it here via:
//   var PAGE_DATA = JSON.parse(document.getElementById('page-data').textContent || '{}');
//
// Calling an endpoint from api/: fetch('api/whatever.php', ...) — a plain
// relative path, resolved against this page's own URL. No base path, no
// registration, nothing to wire up; the file existing under api/ is what
// makes it reachable at all. See api/example.php for the endpoint side.
//
// fetch('api/example.php', { method: 'POST', body: new URLSearchParams({ value: 'x' }), credentials: 'same-origin' })
//   .then(function (r) { return r.json(); })
//   .then(function (json) {
//     if (!json.success) { /* show json.message */ return; }
//     // ...
//   });
