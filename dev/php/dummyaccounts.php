<?php
/**
 * Dummy accounts: developers make test users from a name and a role, then
 * "Login as" one to see the portal exactly as that role does.
 */
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../../src/url.php';
require_once __DIR__ . '/../../src/dummy_accounts.php';

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$roles = [];
$accounts = [];
$loadError = '';
try {
    $roles = dummy_roles($conn);
    $accounts = dummy_list($conn);
} catch (Throwable $ex) {
    error_log('dummyaccounts: ' . $ex->getMessage());
    $loadError = 'Could not load dummy accounts.';
}
$locked = !empty($isProduction);   // made and used on the local copy only
?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Dummy Accounts</title>
    <link rel="stylesheet" href="../styles/dummyaccounts.css?v=<?php echo filemtime(__DIR__ . '/../styles/dummyaccounts.css'); ?>" />
  </head>
  <body>
    <div class="layout-shell">
      <div class="top-bar">
        <div class="top-bar-left">
          <a class="btn-back" href="index.php" title="Back to the Developer Dashboard">← Back</a>
          <div class="top-bar-title">
            <h1>Developer Dashboard</h1>
            <span class="top-subtitle">Dummy Accounts</span>
          </div>
        </div>
        <div class="actions">
          <a class="secondary" href="<?= $e(base_url('/pages/dashboard/view.php')) ?>">Employee Portal</a>
          <a id="logoutLink" href="<?= $e(base_url('/auth/logout/view.php')) ?>">Logout</a>
        </div>
      </div>

      <main class="da-page">
        <header class="da-head">
          <h2>Dummy accounts</h2>
          <p>Test the portal as any role. Make an account with a name and a role, then use <strong>Login as</strong> to open the portal as that person. <strong>Back to my account</strong>, at the top of every page, returns you here.</p>
        </header>

        <?php if ($locked): ?>
        <div class="da-notice" role="note">Dummy accounts can only be made and used on the local copy, not on the live site.</div>
        <?php endif; ?>
        <?php if ($loadError !== ''): ?>
        <div class="da-notice da-notice--error" role="alert"><?= $e($loadError) ?></div>
        <?php endif; ?>

        <div class="da-layout">
          <section class="da-card da-create" aria-labelledby="daCreateTitle">
            <h3 id="daCreateTitle">New dummy account</h3>
            <p class="da-card-sub">No password needed. It can only be opened with Login as.</p>
            <form id="daCreateForm" class="da-form" novalidate>
              <label class="da-field">
                <span>Name</span>
                <input type="text" name="name" maxlength="100" placeholder="e.g. Test Foreman" autocomplete="off" required <?= $locked ? 'disabled' : '' ?> />
              </label>
              <label class="da-field">
                <span>Role</span>
                <select name="role" required <?= $locked ? 'disabled' : '' ?>>
                  <?php foreach ($roles as $r): ?>
                  <option value="<?= $e($r) ?>"<?= $r === 'laborer' ? ' selected' : '' ?>><?= $e(dummy_role_label($r)) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <button type="submit" class="da-btn da-btn--primary" <?= $locked ? 'disabled' : '' ?>>Create account</button>
              <p class="da-form-error" id="daCreateError" role="alert" hidden></p>
            </form>
          </section>

          <section class="da-card da-list" aria-labelledby="daListTitle">
            <div class="da-list-head">
              <h3 id="daListTitle">Accounts <span class="da-count" id="daCount"><?= count($accounts) ?></span></h3>
            </div>
            <p class="da-empty" id="daEmpty"<?= $accounts ? ' hidden' : '' ?>>No dummy accounts yet. Make one on the left.</p>
            <ul class="da-rows" id="daRows">
              <?php foreach ($accounts as $a): ?>
              <li class="da-row" data-id="<?= (int)$a['id'] ?>">
                <span class="da-avatar" aria-hidden="true"><?= $e(strtoupper(substr(trim((string)$a['name']), 0, 1)) ?: '?') ?></span>
                <span class="da-who">
                  <span class="da-name"><?= $e($a['name']) ?></span>
                  <span class="da-email"><?= $e($a['email']) ?></span>
                </span>
                <span class="da-role da-role--<?= $e($a['role']) ?>"><?= $e(dummy_role_label((string)$a['role'])) ?></span>
                <span class="da-actions">
                  <form method="post" action="../api/login_as_dummy.php">
                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>" />
                    <button type="submit" class="da-btn da-btn--login" <?= $locked ? 'disabled' : '' ?>>Login as</button>
                  </form>
                  <button type="button" class="da-btn da-btn--delete" data-delete="<?= (int)$a['id'] ?>" data-name="<?= $e($a['name']) ?>" <?= $locked ? 'disabled' : '' ?>>Delete</button>
                </span>
              </li>
              <?php endforeach; ?>
            </ul>
          </section>
        </div>
      </main>

      <div class="da-toast" id="daToast" role="status" aria-live="polite" hidden></div>
    </div>

    <script src="../scripts/dummyaccounts.js?v=<?php echo filemtime(__DIR__ . '/../scripts/dummyaccounts.js'); ?>"></script>
  </body>
</html>
