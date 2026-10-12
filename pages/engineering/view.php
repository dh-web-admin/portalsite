<?php
/**
 * Engineering hub — grid of tiles linking to each section's sub-page.
 */
require_once __DIR__ . '/../../src/bootstrap.php';
require_once __DIR__ . '/sections/_sections.php';

portal_start(__DIR__, ['title' => 'Engineering']);
?>
          <div class="tiles eng-tiles">
            <?php foreach ($ENGINEERING_SECTIONS as $slug => $label): ?>
              <?php
                // hydraulic_systems lives in its own subfolder alongside its
                // sibling pages, diagram partial, images, and style.css —
                // everything else lives in sections/<slug>.php.
                $href = $slug === 'hydraulic_systems'
                    ? 'hydraulic_system/view.php'
                    : 'sections/' . htmlspecialchars($slug) . '.php';
              ?>
              <a href="<?= $href ?>" class="tile">
                <span class="tile-label"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
              </a>
            <?php endforeach; ?>
          </div>
<?php
portal_end();
