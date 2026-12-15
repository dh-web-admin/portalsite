<?php
/**
 * "Back to my account": ends a developer's "Login as" and returns them to
 * their own account and the dummy accounts page. Not under dev/, because
 * while logged in as a dummy the session isn't a developer's.
 */
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/url.php';
require_once __DIR__ . '/../src/dummy_accounts.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !impersonation_active()) {
    header('Location: ' . base_url('/pages/dashboard/view.php'));
    exit;
}

$ok = impersonation_stop($conn);
@session_write_close();
header('Location: ' . base_url($ok ? '/dev/php/dummyaccounts.php' : '/auth/login/view.php'));
exit;
