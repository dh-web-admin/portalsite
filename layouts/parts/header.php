<?php
/**
 * Portal masthead: logo and greeting on the left; Home (and Dev Dashboard
 * for developers), the account card (photo, name, link to Account Settings)
 * and Log out on the right.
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
// The page being shown, to mark Home or the account card as current.
$hdrScript = (string)($_SERVER['SCRIPT_NAME'] ?? '');
$hdrOnHome = str_ends_with($hdrScript, '/pages/dashboard/view.php');
$hdrOnAccount = str_ends_with($hdrScript, '/pages/account_settings/view.php');
$hdrE = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

// A developer using "Login as" on a dummy account: who they really are
require_once PORTAL_ROOT . '/src/dummy_accounts.php';
$hdrImpersonator = impersonation_active();
?>
    <div class="welcome-section">
      <a class="hdr-brand" href="<?= $hdrE(base_url('/pages/dashboard/view.php')) ?>">
        <img src="<?= $hdrE(base_url('/assets/images/eportal.svg')) ?>" alt="Portal logo" class="welcome-logo" />
        <div class="welcome-left">
          <h1>Welcome, <?= $hdrE($hdrName) ?></h1>
          <h2><?= $hdrE($hdrTitle) ?></h2>
        </div>
      </a>
      <nav class="header-actions" aria-label="Account">
<?php if ($hdrImpersonator !== null): ?>
        <form class="hdr-impersonating" method="post" action="<?= $hdrE(base_url('/auth/stop_impersonating.php')) ?>">
          <span class="hdr-impersonating-text">Viewing as <strong><?= $hdrE($hdrName) ?></strong> · <?= $hdrE(dummy_role_label($hdrRole)) ?></span>
          <button type="submit" class="hdr-impersonating-btn">Back to my account</button>
        </form>
<?php endif; ?>
        <a href="<?= $hdrE(base_url('/pages/dashboard/view.php')) ?>" class="hdr-btn<?= $hdrOnHome ? ' is-current' : '' ?>"<?= $hdrOnHome ? ' aria-current="page"' : '' ?> title="Home"><?= portal_icon('house', 'hdr-btn-icon') ?><span class="hdr-btn-label">Home</span></a>
<?php if ($hdrRole === 'developer'): ?>
        <a href="<?= $hdrE(base_url('/dev/php/index.php')) ?>" class="hdr-btn" title="Dev Dashboard"><?= portal_icon('code-xml', 'hdr-btn-icon') ?><span class="hdr-btn-label">Dev Dashboard</span></a>
<?php endif; ?>
        <span class="hdr-divider" aria-hidden="true"></span>
        <a href="<?= $hdrE(base_url('/pages/account_settings/view.php')) ?>" class="hdr-account<?= $hdrOnAccount ? ' is-current' : '' ?>"<?= $hdrOnAccount ? ' aria-current="page"' : '' ?> title="Account settings">
          <span class="hdr-avatar">
<?php if ($hdrAvatar !== null): ?>
            <img src="<?= $hdrE($hdrAvatar) ?>" alt="" class="header-action-avatar" />
<?php else: ?>
            <?= portal_icon('user-round', 'hdr-avatar-icon') ?>
<?php endif; ?>
          </span>
          <span class="hdr-account-text">
            <span class="hdr-account-name"><?= $hdrE($hdrName) ?></span>
            <span class="hdr-account-sub">Account settings</span>
          </span>
        </a>
        <a href="<?= $hdrE(base_url('/auth/logout/view.php')) ?>" class="hdr-btn hdr-logout logout-btn" title="Log out"><?= portal_icon('log-out', 'hdr-btn-icon') ?><span class="hdr-btn-label">Log out</span></a>
      </nav>
    </div>
