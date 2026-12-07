<?php
/**
 * Portal masthead: greeting, logo, and the account/logout actions.
 *
 * The new home of partials/portalheader.php. Two differences, both deliberate:
 *
 *   1. It does not run its own "SELECT role FROM users WHERE email = ?". The
 *      old file ran that query unconditionally on every page load, on top of
 *      the copy in each page's auth block. current_role() resolves it once per
 *      request and every later caller reuses the result.
 *   2. The four site-wide scripts it used to emit now live in
 *      layouts/portal_foot.php. They are deferred, so this changes only where
 *      they appear in the document, not when they run.
 *
 * Links point at each page's view.php directly rather than its bare
 * directory, so they don't depend on .htaccess's DirectoryIndex override
 * (unverified under Railway's AllowOverride) being honored.
 */

if (!defined('PORTAL_BOOTSTRAP')) {
    http_response_code(403);
    exit;
}

$hdrName = current_name();
$hdrRole = current_role() ?? 'laborer';
$hdrTitle = ($hdrRole === 'admin') ? 'Admin Dashboard' : 'Employee Dashboard';

/*
 * Avatar: the session copy wins when present, otherwise read it back from the
 * database. users.profile_image is a legacy column that does not exist on
 * every deployment, so the query is shaped around whether it is there.
 */
$hdrAvatar = null;
if (!empty($_SESSION['profile_image'])) {
    $hdrAvatar = (string)$_SESSION['profile_image'];
} elseif (($hdrEmail = current_email()) !== null) {
    $hdrSql = db_column_exists('users', 'profile_image')
        ? 'SELECT COALESCE(ud.profile_picture, u.profile_image) AS pic
             FROM users u LEFT JOIN user_details ud ON ud.user_id = u.id
            WHERE u.email = ? LIMIT 1'
        : 'SELECT ud.profile_picture AS pic
             FROM users u LEFT JOIN user_details ud ON ud.user_id = u.id
            WHERE u.email = ? LIMIT 1';

    $hdrRow = db_row($hdrSql, [$hdrEmail]);
    if (!empty($hdrRow['pic'])) $hdrAvatar = (string)$hdrRow['pic'];
}

// A stored path may be absolute, root-relative, or relative to the app root.
if ($hdrAvatar !== null && strpos($hdrAvatar, 'http') !== 0 && strpos($hdrAvatar, '/') !== 0) {
    $hdrAvatar = base_url($hdrAvatar);
}
?>
    <div class="welcome-section">
      <div class="welcome-left">
        <h1>Welcome, <?= htmlspecialchars($hdrName, ENT_QUOTES, 'UTF-8') ?></h1>
        <h2><?= htmlspecialchars($hdrTitle, ENT_QUOTES, 'UTF-8') ?></h2>
      </div>
      <img src="<?= htmlspecialchars(base_url('/assets/images/eportal.svg'), ENT_QUOTES, 'UTF-8') ?>" alt="Portal logo" class="welcome-logo" />
      <div class="header-actions">
        <a href="<?= htmlspecialchars(base_url('/pages/dashboard/view.php'), ENT_QUOTES, 'UTF-8') ?>" class="header-action-btn">Home</a>
<?php if ($hdrRole === 'developer'): ?>
        <a href="<?= htmlspecialchars(base_url('/dev/php/index.php'), ENT_QUOTES, 'UTF-8') ?>" class="header-action-btn">Dev Dashboard</a>
<?php endif; ?>
        <a href="<?= htmlspecialchars(base_url('/pages/account_settings/view.php'), ENT_QUOTES, 'UTF-8') ?>" class="header-action-btn" title="Account Settings">
<?php if ($hdrAvatar !== null): ?>
          <img src="<?= htmlspecialchars($hdrAvatar, ENT_QUOTES, 'UTF-8') ?>" alt="Account" class="header-action-avatar sm" />
<?php else: ?>
          <img src="<?= htmlspecialchars(base_url('/assets/images/user-icon.svg'), ENT_QUOTES, 'UTF-8') ?>" alt="Account Settings" style="width: 16px; height: 16px;" />
<?php endif; ?>
        </a>
        <a href="<?= htmlspecialchars(base_url('/auth/logout/view.php'), ENT_QUOTES, 'UTF-8') ?>" class="header-action-btn logout-btn">Logout</a>
      </div>
    </div>
