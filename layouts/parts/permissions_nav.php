<?php
// Permissions menu in the admin sidebar; included by admin_panel.php.
require_once __DIR__ . '/../../partials/url.php';
$permissionsCurrentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$permissionsNavPages = [
    'role_permissions.php' => 'Role Based Access',
    'employee_permissions.php' => 'Employee Based Access',
];
$permissionsNavOpen = isset($permissionsNavPages[$permissionsCurrentPage]);
?>
<style>
    #permissionsMenu > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-sizing: border-box;
        list-style: none;
    }
    #permissionsMenu > summary::-webkit-details-marker { display: none; }
    #permissionsMenu > summary::after { content: '\25B8'; }
    #permissionsMenu[open] > summary::after { content: '\25BE'; }
    #permissionsMenu .permissions-submenu {
        margin: 0 0 12px 20px;
        border-left: 1px solid rgba(255, 255, 255, 0.25);
    }
    #permissionsMenu .permissions-submenu .nav-btn {
        padding: 10px 8px 10px 12px;
        box-sizing: border-box;
        white-space: normal;
        line-height: 1.4;
    }
    #permissionsMenu a[aria-current="page"] {
        background: rgba(255, 255, 255, 0.18);
        opacity: 1;
    }
    #permissionsMenu > summary:focus-visible,
    #permissionsMenu a:focus-visible {
        outline: 2px solid white;
        outline-offset: -2px;
    }
</style>
<details id="permissionsMenu"<?php echo $permissionsNavOpen ? ' open' : ''; ?>>
    <summary class="nav-btn">Permissions</summary>
    <div class="permissions-submenu">
        <?php foreach ($permissionsNavPages as $permissionsPage => $permissionsLabel): ?>
        <a href="<?php echo htmlspecialchars(base_url('/admin/permissions/' . $permissionsPage), ENT_QUOTES, 'UTF-8'); ?>" class="nav-btn"<?php echo $permissionsCurrentPage === $permissionsPage ? ' aria-current="page"' : ''; ?>><?php echo htmlspecialchars($permissionsLabel, ENT_QUOTES, 'UTF-8'); ?></a>
        <?php endforeach; ?>
    </div>
</details>
<?php if ($permissionsNavOpen): ?>
<script>
    // Keep the parent Users group visible when arriving directly at either page.
    (function () {
        var group = document.getElementById('usersGroup');
        if (group) group.classList.add('open');
    })();
</script>
<?php endif; ?>
