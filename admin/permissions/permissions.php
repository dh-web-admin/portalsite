<?php
/**
 * Permissions editor — shared by admin/permissions/role_permissions.php and
 * admin/permissions/employee_permissions.php, which each set $permissionsView and
 * require this file. Not requested directly: the guard below redirects
 * anyone who reaches it without that variable set.
 */

// Both access pages share the existing authorization checks and permission editor.
if (!isset($permissionsView) || !in_array($permissionsView, ['role', 'employee'], true)) {
    header('Location: role_permissions.php');
    exit();
}
$permissionsTitle = $permissionsView === 'role' ? 'Role Based Access' : 'Employee Based Access';

require_once __DIR__ . '/../../src/bootstrap.php';

// Sensitive area: require a fresh password confirmation.
require_once __DIR__ . '/../../partials/reauth.php';
require_reauth();

// Only load the data needed by the selected access page.
$users = $permissionsView === 'employee'
    ? db_rows('SELECT id, name, role FROM users ORDER BY name ASC')
    : [];

$allPages = function_exists('portal_all_pages') ? portal_all_pages() : [];
$allRoles = $permissionsView === 'role' && function_exists('portal_all_roles') ? portal_all_roles() : [];

// Authoritative labels from config/pages.php (via portal_page_label()), sent
// to the JS below so its prettyLabel() only has to guess for a page key
// that isn't in the manifest yet.
$pageLabels = [];
foreach ($allPages as $pk) {
    $pageLabels[$pk] = function_exists('portal_page_label') ? portal_page_label($pk) : $pk;
}

// How many pages each role can currently reach, for the summary column.
$roleAccessCounts = [];
foreach ($allRoles as $r) {
    $roleAccessCounts[$r] = count(allowed_pages_for_role($r));
}

portal_start(__DIR__, [
    'title'     => $permissionsTitle . ' | Permissions',
    'css'       => ['/assets/css/user-list.css'],
    'page_data' => [
        'pageKeys'   => array_values($allPages),
        'pageLabels' => $pageLabels,
    ],
]);
?>
                    <h1><?php echo htmlspecialchars($permissionsTitle); ?></h1>

                    <?php if ($permissionsView === 'role'): ?>
                    <div class="perm-help">Set default access for everyone with a role. Settings in <a href="employee_permissions.php">Employee Based Access</a> override these defaults.</div>

                    <table class="user-table" id="permRoleTable">
                        <thead>
                            <tr>
                                <th>Role</th>
                                <th>Pages Accessible</th>
                                <th>Manage Access</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($allRoles as $r): ?>
                            <tr data-role="<?php echo htmlspecialchars((string)$r); ?>">
                                <td><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', (string)$r))); ?></td>
                                <td><?php echo (int)($roleAccessCounts[$r] ?? 0); ?> of <?php echo count($allPages); ?></td>
                                <td>
                                    <button type="button" class="perm-btn btn-manage-role">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                        Edit Role Defaults
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php else: ?>
                    <div class="perm-help">Control page access and editing privileges for each employee. These settings override the defaults in <a href="role_permissions.php">Role Based Access</a>.</div>

                    <table class="user-table" id="permUserTable">
                        <thead>
                            <tr>
                                <th>Employee Name</th>
                                <th>Role</th>
                                <th>Manage Access</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr data-user-id="<?php echo htmlspecialchars((string)$u['id']); ?>" data-user-name="<?php echo htmlspecialchars((string)$u['name']); ?>" data-user-role="<?php echo htmlspecialchars((string)$u['role']); ?>">
                                <td><?php echo htmlspecialchars((string)$u['name']); ?></td>
                                <td><?php echo htmlspecialchars((string)$u['role']); ?></td>
                                <td>
                                    <button type="button" class="perm-btn btn-manage-access">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                        Edit Permissions
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php endif; ?>

                    <div class="perm-modal" id="permModal" aria-hidden="true">
                        <div class="perm-dialog" role="dialog" aria-modal="true" aria-label="Edit permissions">
                            <div class="perm-header">
                                <h2 class="perm-title" id="permModalTitle">Manage Access Permissions</h2>
                                <button type="button" class="perm-close" id="permCloseBtn" aria-label="Close">×</button>
                            </div>
                            <div class="perm-body">
                                <input type="hidden" id="permUserId" value="" />
                                
                                <div class="perm-employee-info">
                                    <span class="perm-employee-label">Employee:</span>
                                    <span class="perm-employee-value" id="permEmployeeName"></span>
                                </div>

                                <div class="perm-grid" id="permPagesGrid">
                                    <div class="perm-grid-header">
                                        <div>Pages</div>
                                        <div>Access</div>
                                        <div>Edit</div>
                                    </div>
                                    <div id="permPagesBody"></div>
                                </div>
                            </div>
                            <div class="perm-footer">
                                <div class="perm-status" id="permStatus"></div>
                                <div class="perm-footer-actions">
                                    <button type="button" class="perm-footer-btn perm-cancel-btn" id="permCancelBtn">Cancel</button>
                                    <button type="button" class="perm-footer-btn perm-save-btn" id="permSaveBtn">Save Changes</button>
                                </div>
                            </div>

                            <div class="perm-confirm" id="permAdminPanelConfirm" aria-hidden="true">
                                <div class="perm-confirm-card" role="dialog" aria-modal="true" aria-label="Admin panel confirmation">
                                    <h3 class="perm-confirm-title">Admin Panel Access</h3>
                                    <p class="perm-confirm-text">You have selected admin panel access to this user. this will give them full control over the site settings. Please un-check this option if this was not intentional.</p>
                                    <div class="perm-confirm-actions">
                                        <button type="button" class="perm-footer-btn perm-confirm-remove" id="permAdminPanelRemoveBtn">Remove admin panel access</button>
                                        <button type="button" class="perm-footer-btn perm-confirm-allow" id="permAdminPanelAllowBtn">Allow admin panel access</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

<?php
portal_end();
