<?php
/**
 * Scaffold for a new page — copy this directory to pages/<key>/, rename it,
 * and replace this comment and the markup below.
 *
 * Steps to wire up a new page:
 *   1. Copy pages/_new_page/ to pages/<key>/.
 *   2. Add an entry for <key> to config/pages.php (label, icon, tile, roles).
 *      That's the only place a new page needs to declare itself — the
 *      dashboard tile, the sidebar nav, and the permissions screen all read
 *      it from there. partials/access_gate.php also self-registers the key
 *      the first time anyone requests it, denied for every role until you
 *      grant access in config/pages.php or the admin permissions screen.
 *   3. Delete style.css / script.js below if the page doesn't need them —
 *      portal_start() only links what actually exists in this directory.
 *   4. If the page needs its own endpoints, add a pages/<key>/api/ folder;
 *      see any existing page's api/ folder for the require_edit_api() /
 *      require_once bootstrap pattern each endpoint follows.
 */

require_once __DIR__ . '/../../src/bootstrap.php';

// Do data work here — queries, form handling, redirects. Nothing has been
// sent yet, so a redirect is still safe at this point.

portal_start(__DIR__, ['title' => 'New Page']);
?>
          <h1>New Page</h1>
          <p>Replace this with the page's real markup.</p>
<?php
portal_end();
