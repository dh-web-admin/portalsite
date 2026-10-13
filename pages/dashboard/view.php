<?php
/**
 * Dashboard — role-based tile grid, the page everyone lands on after login.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

$role = current_role() ?? 'laborer';

// Tiles come from the shared manifest (config/pages.php) — the same
// key/label/default-roles declaration partials/permissions.php seeds the
// DB from. can_access() (DB-backed, per-role + per-user overrides) is
// authoritative; $hiddenPages (built from the manifest's 'roles') only
// covers the function_exists() fallback below, which in practice never
// happens since bootstrap.php always loads partials/permissions.php.
$pagesManifest = require PORTAL_ROOT . '/config/pages.php';

$allPages = [];
$hiddenPages = [];
foreach ($pagesManifest as $key => $def) {
    if (empty($def['tile'])) continue;
    $allPages[$key] = $def['label'];
    if (!in_array($role, $def['roles'] ?? [], true)) {
        $hiddenPages[] = $key;
    }
}

portal_start(__DIR__, ['title' => 'Dark horse Dashboard']);
?>
                    <div class="tiles">
                    <?php foreach ($allPages as $page => $title): ?>
                        <?php
                            // Centralized access logic:
                            // - If per-user override exists, it applies.
                            // - If no override exists, it falls back to role-based access.
                            if (function_exists('can_access')) {
                                if (!can_access((string)$role, (string)$page)) {
                                    continue;
                                }
                            } else {
                                if (in_array($page, $hiddenPages, true)) {
                                    continue;
                                }
                            }
                        ?>
                        <?php
                            // Every page is view.php except for_sale, a pure
                            // redirect stub with no view of its own. Linking
                            // the real filename directly, rather than the
                            // bare directory, doesn't depend on .htaccess's
                            // DirectoryIndex override.
                            $entryFile = $page === 'for_sale' ? 'index.php' : 'view.php';
                        ?>
                        <a href="<?= htmlspecialchars(base_url('/pages/' . $page . '/' . $entryFile), ENT_QUOTES, 'UTF-8') ?>" class="tile">
                            <h2><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h2>
                        </a>
                    <?php endforeach; ?>
                    </div>
                    <!-- Fun scroll easter egg placed far below the main tiles -->
                    <div style="margin-top: 2000px; text-align: center; color: #9ca3af; font-size: 12px;">
                        easter egg
                    </div>
<?php
// script.js (same directory) is auto-linked by portal_end().
portal_end();
