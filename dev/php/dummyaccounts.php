<?php require_once __DIR__ . '/auth_check.php'; ?>
<?php require_once __DIR__ . '/../../partials/url.php'; ?>
<?php $subTitle = 'Dummy Accounts'; ?>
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
          <button class="btn-back" onclick="location.href='index.php'" title="Back to developer dashboard">← Back</button>
          <div class="top-bar-title">
          <h1>Developer Dashboard</h1>
          <?php if (!empty($subTitle)): ?>
            <span class="top-subtitle"><?php echo htmlspecialchars($subTitle); ?></span>
          <?php endif; ?>
          </div>
        </div>
        <div class="actions">
          <a class="secondary" href="<?php echo htmlspecialchars(base_url('/pages/dashboard/view.php')); ?>">Employee Portal</a>
          <a id="logoutLink" href="<?php echo htmlspecialchars(base_url('/auth/logout/view.php')); ?>">Logout</a>
        </div>
      </div>

      <main class="main-content">
        <?php
        // Load dummy users (prefer explicit is_dummy marker, fallback to +dev@example.test tag)
        $useIsDummy = false;
        $hasCreatedAt = false;
        $createdCol = 'created_at';
        try {
          $r = $conn->query("SHOW COLUMNS FROM users LIKE 'is_dummy'");
          if ($r && $r->num_rows > 0) $useIsDummy = true;
          $r2 = $conn->query("SHOW COLUMNS FROM users LIKE 'created_at'");
          if ($r2 && $r2->num_rows > 0) {
            $hasCreatedAt = true; $createdCol = 'created_at';
          } else {
            $r3 = $conn->query("SHOW COLUMNS FROM users LIKE 'created'");
            if ($r3 && $r3->num_rows > 0) { $hasCreatedAt = true; $createdCol = 'created'; }
          }
        } catch (Throwable $e) { $useIsDummy = false; $hasCreatedAt = false; }

        // Build safe select: if created column missing, alias an empty string so SQL doesn't fail
        $createdSelect = $hasCreatedAt ? $createdCol : "'' AS created_at";
        $orderBy = $hasCreatedAt ? "ORDER BY {$createdCol} DESC" : "ORDER BY id DESC";

        if ($useIsDummy) {
          $sql = "SELECT id,name,email,role,{$createdSelect} FROM users WHERE is_dummy = 1 {$orderBy} LIMIT 200";
          $stmt = $conn->prepare($sql);
          $stmt->execute();
          $res = $stmt->get_result();
        } else {
          $like = '%+dev@example.test';
          $sql = "SELECT id,name,email,role,{$createdSelect} FROM users WHERE email LIKE ? {$orderBy} LIMIT 200";
          $stmt = $conn->prepare($sql);
          $stmt->bind_param('s', $like);
          $stmt->execute();
          $res = $stmt->get_result();
        }
        ?>

        <section class="card">
          <h3>Dummy Accounts</h3>
          <p>.</p>

          <div class="create-row">
            <form class="create-form" id="createForm">
              <select class="role-select" name="role">
                <option value="laborer">laborer</option>
                <option value="operator">operator</option>
                <option value="foreman">foreman</option>
                <option value="developer">developer</option>
              </select>
              <button class="create-btn" type="submit">Create Dummy</button>
            </form>
          </div>

          <div class="result-area" id="resultArea"></div>

          <h4 class="list-heading">Existing Dummy Accounts</h4>
          <div class="table-scroll">
            <table class="accounts-table">
              <thead class="accounts-head">
                <tr><th class="cell">Name</th><th class="cell">Email</th><th class="cell">Role</th><th class="cell">Created</th><th class="cell">Actions</th></tr>
              </thead>
              <tbody>
                <?php while ($row = $res->fetch_assoc()): ?>
                  <tr class="account-row">
                    <td class="cell-name"><?php echo htmlspecialchars($row['name']); ?></td>
                    <td class="cell-muted"><?php echo htmlspecialchars($row['email']); ?></td>
                    <td class="cell-muted"><?php echo htmlspecialchars($row['role']); ?></td>
                    <td class="cell-muted"><?php echo htmlspecialchars($row['created_at']); ?></td>
                    <td class="cell-muted">
                      <button class="removeBtn remove-btn" data-id="<?php echo htmlspecialchars($row['id']); ?>">Remove</button>
                    </td>
                  </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          </div>
        </section>
      </main>

      <footer>
    
        <p>• Maintained by Samip Kafle</p>
      </footer>
    </div>

    <script src="../scripts/dummyaccounts.js?v=<?php echo filemtime(__DIR__ . '/../scripts/dummyaccounts.js'); ?>"></script>
  </body>
</html>
