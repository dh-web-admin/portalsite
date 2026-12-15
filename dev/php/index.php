<?php require_once __DIR__ . '/auth_check.php'; ?>
<?php require_once __DIR__ . '/../../src/url.php'; ?>
<?php $subTitle = '';?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Dev Dashboard</title>
    <link rel="stylesheet" href="../styles/index.css?v=<?php echo filemtime(__DIR__ . '/../styles/index.css'); ?>" />
  </head>
  <body>
    <div class="layout-shell">
      <div class="top-bar">
        <div class="top-bar-title">
          <h1>Developer Dashboard</h1>
          <?php if (!empty($subTitle)): ?>
            <span class="top-subtitle"><?php echo htmlspecialchars($subTitle); ?></span>
          <?php endif; ?>
        </div>
        <div class="actions">
          <a class="secondary" href="<?php echo htmlspecialchars(base_url('/dev/getting-started.php')); ?>">Getting Started</a>
          <a class="secondary" href="<?php echo htmlspecialchars(base_url('/pages/dashboard/view.php')); ?>">Employee Portal</a>
          <a id="logoutLink" href="<?php echo htmlspecialchars(base_url('/auth/logout/view.php')); ?>">Logout</a>
        </div>
      </div>
      <header>
        <h2>Developer Dashboard</h2>
        <p>Access internal technical references, environment setup guides, architectural notes, and operational workflows. Use search or filters to quickly locate what you need.</p>
      </header>

      <div class="docs-wrap">
        <div class="docs-grid" id="docsGrid">
          <a href="getting-started.php" class="doc-card" data-category="essential">
            <h2>Getting Started</h2>
            <p>Use this module to get access to resources and initial setup of the project.</p>
            <div class="doc-card-meta">
              <span class="badge badge-essential">Guide</span>
            </div>
          </a>

          <a href="Worksheet.php" class="doc-card" data-category="essential">
            <h2>Weekly Worksheet</h2>
            <p>Open the weekly worksheet to record hours and tasks for the current week. Save, print, and navigate weeks.</p>
            <div class="doc-card-meta">
              <span class="badge badge-essential">Tool</span>
            </div>
          </a>
          
          <a href="dummyaccounts.php" class="doc-card" data-category="essential">
            <h2>Dummy accounts</h2>
            <p>Make test users by role and log in as them to see the portal the way they do.</p>
            <div class="doc-card-meta">
              <span class="badge badge-essential">Tool</span>
            </div>
          </a>
        </div>
      </div>

      <footer>
        <p>Developer Documentation • Internal Use Only</p>
        <p>PortalSite v2.0 • Maintained by dh-web-admin</p>
      </footer>
    </div>

    <script src="../scripts/index.js?v=<?php echo filemtime(__DIR__ . '/../scripts/index.js'); ?>"></script>
  </body>
</html>
