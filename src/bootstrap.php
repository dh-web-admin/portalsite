<?php
/**
 * Single entry point for every page and endpoint in the portal.
 *
 * A page or endpoint requires this one file instead of hand-counting its way
 * back to session_init.php, config/config.php, partials/url.php and
 * partials/permissions.php. Those four are still where they were; this just
 * stops every caller from needing to know how deep it is nested.
 *
 *   require_once __DIR__ . '/../../src/bootstrap.php';
 *
 * MUST be required from file scope, never from inside a function: config.php
 * creates $conn in its caller's scope, and a require inside a function would
 * trap it there.
 *
 * Deliberately does NOT depend on Composer. vendor/ is gitignored, no build
 * step creates it, and the codebase has no classes to autoload — so requiring
 * vendor/autoload.php would risk a site-wide 500 in exchange for nothing. If
 * packages are added later, `composer install` makes the block below pick the
 * autoloader up with no further change here.
 */

if (defined('PORTAL_BOOTSTRAP')) return;
define('PORTAL_BOOTSTRAP', true);

/** Absolute path to the project root, with no trailing slash. */
define('PORTAL_ROOT', dirname(__DIR__));

/*
 * Redirects in this codebase fire from the middle of pages, after markup has
 * already been emitted. Buffering keeps header() working rather than failing
 * with "headers already sent". Only opened if nothing else already did.
 */
if (ob_get_level() === 0) {
    ob_start();
}

// Composer packages, if anyone has run `composer install`. Optional by design.
$__portalVendor = PORTAL_ROOT . '/vendor/autoload.php';
if (is_file($__portalVendor)) {
    require_once $__portalVendor;
}
unset($__portalVendor);

/*
 * session_init.php boots the session and, at its end, runs
 * partials/access_gate.php — which performs the login check, the account-lock
 * check and the per-page permission check, and may redirect and exit before
 * anything below runs. That is intended: no page needs its own auth block.
 */
require_once PORTAL_ROOT . '/session_init.php';

// $conn. access_gate.php may already have loaded this; require_once then
// returns true without re-running it, so read the connection back out of
// globals rather than assuming a local $conn was just created.
require_once PORTAL_ROOT . '/config/config.php';
if (isset($conn) && $conn instanceof mysqli) {
    $GLOBALS['conn'] = $conn;
}

require_once PORTAL_ROOT . '/partials/url.php';          // base_url(), redirect guards
require_once PORTAL_ROOT . '/partials/permissions.php';  // can_access(), can_edit_page()

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/page.php';   // function definitions only; emits nothing
