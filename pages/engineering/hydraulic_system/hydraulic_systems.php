<?php
/**
 * Engineering section page — Hydraulic Systems.
 *
 * Single unified diagram — no tab sub-navigation. _hc_diagram.php renders
 * every layer in images/hydraulic components.svg at once.
 *
 * This page needs two extra action buttons ("View all components" / "View
 * Inventory") in its topbar, so — unlike the other engineering sub-pages —
 * it builds its own portal_start() call with an explicit head instead of
 * going through the shared _section_top.php/_section_bottom.php pair, which
 * assumes a page living directly in pages/engineering/.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

portal_start(__DIR__, [
    'title' => 'Hydraulic Systems — Engineering',
    // pages/engineering/style.css is the parent section's shared stylesheet;
    // portal_start() auto-links this folder's own style.css after it.
    'css'   => ['../style.css'],
]);
?>
          <div class="eng-topbar">
            <a href="<?= htmlspecialchars(base_url('/pages/engineering/'), ENT_QUOTES, 'UTF-8') ?>" class="eng-back-btn">&larr; Back</a>
            <nav class="eng-breadcrumb">
              <a href="<?= htmlspecialchars(base_url('/pages/engineering/'), ENT_QUOTES, 'UTF-8') ?>">Engineering</a>
              <span aria-hidden="true">/</span>
              <span class="current">Hydraulic Systems</span>
            </nav>
            <div class="eng-topbar-actions">
              <a href="hydraulic_components_list.php" class="eng-action-btn eng-action-btn--components">View all components</a>
              <a href="hydraulic_inventory.php" class="eng-action-btn eng-action-btn--inventory">View Inventory</a>
            </div>
          </div>

          <?php include __DIR__ . '/_hc_diagram.php'; ?>
<?php
portal_end();
