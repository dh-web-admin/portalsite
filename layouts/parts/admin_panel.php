<?php
/**
 * Control panel nav content — split out of sidebar.php, which is just the
 * <aside> shell, the collapse button, and the admin_panel access check.
 * This file is the links themselves, so adding a new admin section means
 * editing here, not the shell around it.
 *
 * Included by layouts/parts/sidebar.php, which already checked
 * can_access($role, 'admin_panel') before requiring this.
 */

if (!defined('PORTAL_BOOTSTRAP')) {
    http_response_code(403);
    exit;
}
?>
        <p class="adminnav">Control Panel</p>
        <div class="nav-group" id="usersGroup">
          <div class="nav-toggle">
            <button class="nav-btn" id="usersToggle" type="button">Users &#9662;</button>
          </div>
          <div class="sub-nav">
            <a href="<?= htmlspecialchars(base_url('/admin/register_new/view.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-btn">Add User</a>
            <a href="<?= htmlspecialchars(base_url('/admin/user_list/view.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-btn">List Users</a>
            <?php include __DIR__ . '/../../partials/permissions_nav.php'; ?>
          </div>
        </div>

        <div class="nav-group" id="maintenanceGroup">
          <a href="<?= htmlspecialchars(base_url('/admin/backup/view.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-btn">Backups</a>
        </div>
