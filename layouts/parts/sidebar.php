<?php
/**
 * Control panel navigation — the shell. The nav content itself lives in
 * admin_panel.php, included below.
 *
 * The new home of partials/sidebar.php. Three differences from that file:
 *
 *   1. No role lookup of its own — the old file ran a third copy of the role
 *      query whenever $role happened not to be set in the caller's scope.
 *   2. No <link> to admin-layout.css. The layout's <head> already loads it;
 *      the old file re-linked it here because a page might not have.
 *   3. No inline <script>. The collapse behaviour, and the dropdown toggles
 *      that 29 pages each carried their own copy of, now live in
 *      assets/js/sidebar.js.
 *
 * Renders nothing at all for users without Admin Panel access, so the layout
 * can include it unconditionally.
 */

if (!defined('PORTAL_BOOTSTRAP')) {
    http_response_code(403);
    exit;
}

$navRole = current_role();
if ($navRole === null || !can_access((string)$navRole, 'admin_panel')) {
    return;
}
?>
      <aside class="side-nav" id="adminSideNav" role="navigation" aria-label="Control panel">
        <button type="button" class="side-nav-collapse-btn" id="sideNavCollapseBtn" aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar">
          <span class="chevron" aria-hidden="true">&#10094;</span>
        </button>
<?php require __DIR__ . '/admin_panel.php'; ?>
      </aside>
