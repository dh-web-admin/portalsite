<?php
/**
 * The chrome-free shell — closing half.
 *
 * Included by portal_end() when the page opened with layouts/blank.php.
 * Skips every script the header/sidebar chrome need (idle-timeout,
 * logout-confirm, mobile-menu, sidebar collapse) since none of that markup
 * exists on this page — only the page's own script.js, if it has one.
 *
 * @var string[] $js  the page's own scripts, already cache-busted
 */

if (!defined('PORTAL_BOOTSTRAP')) {
    http_response_code(403);
    exit;
}
?>
<?php foreach ($js as $src): ?>
  <script src="<?= htmlspecialchars($src, ENT_QUOTES, 'UTF-8') ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
