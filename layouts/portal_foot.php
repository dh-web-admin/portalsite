<?php
/**
 * The standard portal shell — closing half.
 *
 * Included by portal_end() in src/page.php. Closes what layouts/portal.php
 * opened, then emits the site-wide scripts followed by the page's own.
 *
 * These four used to be emitted from partials/portalheader.php, i.e. from the
 * top of the document. They are deferred, so moving them here changes nothing
 * about when they run — it just puts them where scripts belong, after the
 * markup they operate on.
 *
 * @var string[] $js  the page's own scripts, already cache-busted
 */

if (!defined('PORTAL_BOOTSTRAP')) {
    http_response_code(403);
    exit;
}
?>
        </div>
      </main>
    </div>
  </div>
  <script>window.IDLE_TIMEOUT_MS = <?= (int)SESSION_IDLE_LIMIT_SECONDS * 1000 ?>;</script>
  <script src="<?= htmlspecialchars(portal_asset(PORTAL_ROOT . '/assets/js/unsaved-guard.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
  <script src="<?= htmlspecialchars(portal_asset(PORTAL_ROOT . '/assets/js/logout-confirm.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
  <script src="<?= htmlspecialchars(portal_asset(PORTAL_ROOT . '/assets/js/idle-timeout.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
  <script src="<?= htmlspecialchars(portal_asset(PORTAL_ROOT . '/assets/js/mobile-menu.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
  <script src="<?= htmlspecialchars(portal_asset(PORTAL_ROOT . '/assets/js/sidebar.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
<?php foreach ($js as $src): ?>
  <script src="<?= htmlspecialchars($src, ENT_QUOTES, 'UTF-8') ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
