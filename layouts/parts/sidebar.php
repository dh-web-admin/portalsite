<?php
/**
 * Control panel navigation.
 *
 * The new home of partials/sidebar.php. Three differences:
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
        <p class="adminnav">Control Panel</p>
        <div class="nav-group" id="usersGroup">
          <div class="nav-toggle">
            <button class="nav-btn" id="usersToggle" type="button">Users &#9662;</button>
          </div>
          <div class="sub-nav">
            <a href="<?= htmlspecialchars(base_url('/admin/register_new.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-btn">Add User</a>
            <a href="<?= htmlspecialchars(base_url('/admin/user_list.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-btn">List Users</a>
            <?php include __DIR__ . '/../../partials/permissions_nav.php'; ?>
          </div>
        </div>

        <div class="nav-group" id="maintenanceGroup">
          <a href="<?= htmlspecialchars(base_url('/admin/backup.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-btn">Backups</a>
        </div>
      </aside>
