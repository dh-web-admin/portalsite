<?php
/**
 * The chrome-free shell — opening half.
 *
 * For pages with no header, no sidebar and no signed-in session to render
 * them for: login, logout, print views. Included by portal_start() when
 * called with ['layout' => 'blank'], which is the only supported way to
 * reach it; the variables below come from there. Never requested directly:
 * .htaccess returns 403 for anything under layouts/.
 *
 * @var string   $title
 * @var string   $bodyClass
 * @var string[] $css        already cache-busted URLs
 * @var mixed    $pageData   null when the page passed none
 * @var string   $headExtra  raw markup for <head>
 */

if (!defined('PORTAL_BOOTSTRAP')) {
    http_response_code(403);
    exit;
}
require PORTAL_ROOT . '/layouts/parts/head.php';
?>
<body class="<?= htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8') ?>">
<?php if ($pageData !== null): ?>
  <script id="page-data" type="application/json"><?= json_encode(
      $pageData,
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
  ) ?></script>
<?php endif; ?>
