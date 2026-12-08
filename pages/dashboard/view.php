<?php
/**
 * Dashboard — role-based tile grid, the page everyone lands on after login.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

$role = current_role() ?? 'laborer';

// Tiles come from the shared manifest (config/pages.php); can_access() decides
// which of them this user sees.
$pagesManifest = require PORTAL_ROOT . '/config/pages.php';

// access_gate.php sends people here when they open a page they can't use.
// Read once, so a refresh doesn't repeat the message.
$deniedKey = $_SESSION['access_denied_page'] ?? null;
unset($_SESSION['access_denied_page']);
$deniedLabel = $deniedKey !== null ? ($pagesManifest[$deniedKey]['label'] ?? 'that page') : null;

portal_start(__DIR__, ['title' => 'Dark horse Dashboard']);
?>
<?php if ($deniedLabel !== null): ?>
                    <div class="access-denied" role="alert">You don't have access to <?= htmlspecialchars($deniedLabel, ENT_QUOTES, 'UTF-8') ?>. Ask an admin if you need it.</div>
<?php endif; ?>
                    <div class="tiles">
                    <?php foreach ($pagesManifest as $page => $def): ?>
                        <?php if (empty($def['tile']) || !can_access((string)$role, (string)$page)) continue; ?>
                        <?php
                            // Every page is view.php except for_sale, a pure
                            // redirect stub with no view of its own. Linking
                            // the real filename directly, rather than the
                            // bare directory, doesn't depend on .htaccess's
                            // DirectoryIndex override.
                            $entryFile = $page === 'for_sale' ? 'index.php' : 'view.php';
                        ?>
                        <a href="<?= htmlspecialchars(base_url('/pages/' . $page . '/' . $entryFile), ENT_QUOTES, 'UTF-8') ?>" class="tile">
                            <h2><?= htmlspecialchars($def['label'], ENT_QUOTES, 'UTF-8') ?></h2>
                        </a>
                    <?php endforeach; ?>
                    </div>
<?php
portal_end();
