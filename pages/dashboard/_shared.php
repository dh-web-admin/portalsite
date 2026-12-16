<?php
/**
 * Dashboard: what both versions need. Included by view.php (Original) and
 * laminar/view.php (Laminar); both have already loaded bootstrap.php.
 */
if (!defined('PORTAL_BOOTSTRAP')) { http_response_code(404); exit; } // not a page of its own

$role = current_role() ?? 'laborer';

// Tiles come from the shared manifest (config/pages.php); can_access() decides
// which of them this user sees.
$pagesManifest = require PORTAL_ROOT . '/config/pages.php';

// access_gate.php sends people here when they open a page they can't use.
// Read once, so a refresh doesn't repeat the message.
$deniedKey = $_SESSION['access_denied_page'] ?? null;
unset($_SESSION['access_denied_page']);
$deniedLabel = $deniedKey !== null ? ($pagesManifest[$deniedKey]['label'] ?? 'that page') : null;
