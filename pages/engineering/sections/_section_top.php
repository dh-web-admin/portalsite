<?php
/**
 * Shared top half of every engineering sub-page.
 *
 * A sub-page does:
 *     <?php $SECTION_SLUG = 'catwalk'; require __DIR__ . '/_section_top.php'; ?>
 *     ...its content...
 *     <?php require __DIR__ . '/_section_bottom.php'; ?>
 *
 * Provides in scope for the content: $SECTION_SLUG, $SECTION_TITLE, $role,
 * $hasEditPermission.
 *
 * No auth block here: partials/access_gate.php already checked login and
 * can_access($role, 'engineering') before any of this ran — it keys off the
 * first /pages/<key> segment, so it covers every sub-page in this folder the
 * same way it covers the hub.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/_sections.php';

$SECTION_SLUG  = $SECTION_SLUG ?? '';
$SECTION_TITLE = $ENGINEERING_SECTIONS[$SECTION_SLUG] ?? null;

// Unknown / missing slug -> send back to the hub.
if ($SECTION_TITLE === null) {
    header('Location: ' . base_url('/pages/engineering/view.php'));
    exit();
}

$role = current_role() ?? 'laborer';
$hasEditPermission = can_edit_page('engineering');

portal_start(__DIR__, [
    'title' => $SECTION_TITLE . ' — Engineering',
]);
?>
          <div class="eng-topbar">
            <a href="<?= htmlspecialchars(base_url('/pages/engineering/view.php'), ENT_QUOTES, 'UTF-8') ?>" class="eng-back-btn">&larr; Back</a>
            <nav class="eng-breadcrumb">
              <a href="<?= htmlspecialchars(base_url('/pages/engineering/view.php'), ENT_QUOTES, 'UTF-8') ?>">Engineering</a>
              <span aria-hidden="true">/</span>
              <span class="current"><?= htmlspecialchars($SECTION_TITLE, ENT_QUOTES, 'UTF-8') ?></span>
            </nav>
          </div>
