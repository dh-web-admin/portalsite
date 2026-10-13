<?php
/**
 * Developer-only dashboard extension.
 *
 * access_gate.php keys its check off the first /pages/<key> segment, so this
 * URL is gated as part of 'dashboard' — which is in access_gate's baseline,
 * reachable by anyone signed in. The role check below is what actually
 * restricts this page to developers; it is NOT redundant with access_gate
 * and has to stay, unlike the auth blocks removed from other pages.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

if ((current_role() ?? 'laborer') !== 'developer') {
    http_response_code(403);
    echo '<h1>403 Forbidden</h1><p>You do not have access to the Dev Dashboard.</p>';
    exit();
}

portal_start(__DIR__, ['title' => 'Dev Dashboard']);
?>
        <h1>Dev Dashboard</h1>
        <p>This is a developer-only area. Add your developer tools here.</p>
        <ul>
          <li><a href="<?= htmlspecialchars(base_url('/pages/dashboard/view.php'), ENT_QUOTES, 'UTF-8') ?>">Back to Dashboard</a></li>
        </ul>
<?php
portal_end();
