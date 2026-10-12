<?php
/**
 * Coordinate Entry — legacy URL kept alive as a redirect to the maps table.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

$mapsUrl = base_url('/pages/maps/table.php');

portal_start(__DIR__, [
    'title'   => 'Coordinate Entry — Redirecting',
    'sidebar' => false,
    // Scoped to .note only: the original also set body{...}, but body is now
    // the shared shell's, not this page's to restyle.
    'head'    => '<style>.note{margin:18px;padding:12px;background:#fff;border:1px solid #e6eef4;border-radius:8px;max-width:760px}</style>',
]);
?>
        <div class="note">
          <h2>Coordinate Entry</h2>
          <p>Redirecting you to the Coordinate Entry table — if you are not redirected automatically, <a href="<?= htmlspecialchars($mapsUrl, ENT_QUOTES, 'UTF-8') ?>">click here</a>.</p>
        </div>
        <script>
          setTimeout(function(){ window.location.href = <?= json_encode($mapsUrl) ?>; }, 400);
        </script>
<?php
portal_end();
