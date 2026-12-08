<?php
/**
 * Scaffold for a new page — copy this directory to pages/<key>/, rename it,
 * and replace this comment and the markup below.
 *
 * Steps to wire up a new page:
 *   1. Copy pages/new_page_template/ to pages/<key>/.
 *   2. Add an entry for <key> to config/pages.php (label, icon, tile, roles).
 *      That's the only place a new page needs to declare itself — the
 *      dashboard tile and the admin permissions screen both read it from
 *      there. (There's no separate page-nav sidebar to update: the sidebar
 *      layouts/parts/sidebar.php renders is the admin-only Control Panel.)
 *      partials/access_gate.php also self-registers the key the first time
 *      anyone requests it, denied for every role until you grant access in
 *      config/pages.php or the admin permissions screen.
 *   3. Delete style.css / script.js below if the page doesn't need them —
 *      portal_start() only links what actually exists in this directory.
 *   4. Need an endpoint? Copy api/example.php, rename it, replace its body
 *      (and the 'new_page_template' key inside it with this page's real key).
 *      Nothing to register anywhere: a file under api/ IS the endpoint,
 *      reachable the moment it exists. Delete api/example.php once you've
 *      copied it, or the whole api/ folder if this page has no endpoints.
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
