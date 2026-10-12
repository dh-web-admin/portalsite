<?php
/**
 * The standard portal shell — opening half.
 *
 * Included by portal_start() in src/page.php, which is the only supported way
 * to reach it; the variables below come from there. Never requested directly:
 * .htaccess returns 403 for anything under layouts/.
 *
 * @var string      $title
 * @var string      $bodyClass
 * @var string      $mainClass
 * @var bool        $showSide
 * @var string[]    $css        already cache-busted URLs
 * @var mixed       $pageData   null when the page passed none
 * @var string      $headExtra  raw markup for <head>
 */

if (!defined('PORTAL_BOOTSTRAP')) {
    http_response_code(403);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes" />
  <meta name="theme-color" content="#667eea" />
  <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
<?php foreach ($css as $href): ?>
  <link rel="stylesheet" href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>" />
<?php endforeach; ?>
<?= $headExtra ?>
</head>
<body class="<?= htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8') ?>">
<?php
/*
 * Data the page's script.js needs. Rendered as a JSON island rather than
 * interpolated into an inline <script>, which is what forced 4,000 lines of
 * JavaScript to live inside pages/Bid_tracking/index.php: the script had to be
 * in the PHP file to see PHP variables. It no longer does.
 *
 * JSON_HEX_TAG escapes < and > so a value containing "</script>" cannot close
 * the element early.
 */
if ($pageData !== null):
?>
  <script id="page-data" type="application/json"><?= json_encode(
      $pageData,
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
  ) ?></script>
<?php endif; ?>
  <div class="admin-container">
<?php require PORTAL_ROOT . '/layouts/parts/header.php'; ?>
    <div class="admin-layout">
<?php if ($showSide) require PORTAL_ROOT . '/layouts/parts/sidebar.php'; ?>
      <main class="content-area<?= $mainClass !== '' ? ' ' . htmlspecialchars($mainClass, ENT_QUOTES, 'UTF-8') : '' ?>">
        <div class="main-content<?= $mainClass !== '' ? ' ' . htmlspecialchars($mainClass, ENT_QUOTES, 'UTF-8') : '' ?>">
