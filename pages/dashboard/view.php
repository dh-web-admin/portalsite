<?php
/**
 * Dashboard, Original version: the grid of tiles on the wallpaper. People on
 * the Laminar theme get laminar/view.php instead (served by bootstrap.php, see
 * src/theme.php); ?view=classic shows this one for a visit.
 */
require_once __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/_shared.php';

portal_start(__DIR__, ['title' => 'Dark horse Dashboard', 'main_class' => 'dash-view-original']);
if ($deniedLabel !== null) {
    echo '<div class="access-denied" role="alert">You don\'t have access to ' . htmlspecialchars($deniedLabel, ENT_QUOTES, 'UTF-8') . '. Ask an admin if you need it.</div>';
}
echo '<div class="tiles">';
foreach ($pagesManifest as $page => $def) {
    if (empty($def['tile']) || !can_access((string)$role, (string)$page)) continue;
    // for_sale is a redirect stub with no view.php of its own.
    $entryFile = $page === 'for_sale' ? 'index.php' : 'view.php';
    echo '<a href="' . htmlspecialchars(base_url('/pages/' . $page . '/' . $entryFile), ENT_QUOTES, 'UTF-8') . '" class="tile">'
       . '<h2>' . htmlspecialchars($def['label'], ENT_QUOTES, 'UTF-8') . '</h2></a>';
}
echo '</div>';
portal_end();
