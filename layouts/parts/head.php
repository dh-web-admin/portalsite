<?php
/**
 * <head>, shared by both layouts/portal.php and layouts/blank.php.
 *
 * Included by either, which is the only supported way to reach it; the
 * variables below come from portal_start() via whichever layout required
 * this. Never requested directly: .htaccess returns 403 for anything under
 * layouts/.
 *
 * @var string   $title
 * @var string[] $css        already cache-busted URLs
 * @var string   $headExtra  raw markup for <head>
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
