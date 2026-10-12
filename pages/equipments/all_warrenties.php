<?php
/**
 * All Warranties — placeholder page.
 *
 * The manual admin-UI-hiding block the original had here is gone: it was an
 * exact duplicate of the automatic one partials/permissions.php already
 * emits for every non-API page (keyed off the same get_current_page_key()),
 * minus one "save" word-pattern the automatic version doesn't match. This
 * page has no interactive controls yet, so that gap is a no-op today.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

portal_start(__DIR__, ['title' => 'All Warranties']);
?>
                    <h1>All Warranties</h1>
                    <p>Content for all warranties will go here.</p>
                    <a href="index.php">Back ← </a>
<?php
portal_end();
