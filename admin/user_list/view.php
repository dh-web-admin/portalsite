<?php
/**
 * User List — admin roster with inline lock/unlock, role and password edits.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

require_once __DIR__ . '/../../partials/reauth.php';
require_reauth();

require_once __DIR__ . '/../../partials/account_lock.php';
account_lock_ensure_columns(db());

$users = db_rows("SELECT id, name, email, role, locked_at, lock_reason, failed_login_attempts FROM users ORDER BY id DESC");

portal_start(__DIR__, [
    'title' => 'User List',
    'css'   => ['/assets/css/user-list.css'],
]);
?>
                    <h1>User List</h1>
                    <div class="search-box">
                        <input type="search" id="userSearch" placeholder="Search by name or email" style="padding:8px; width:100%; max-width:360px">
                    </div>

                    <table class="user-table" id="userTable">
                        <thead>
                            <tr>
                                <th class="col-id">ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($users as $u): ?>
                            <?php
                                $isLocked = !empty($u['locked_at']);
                                $lockReason = (string)($u['lock_reason'] ?? '');
                                $isSelf = strcasecmp((string)$u['email'], (string)($_SESSION['email'] ?? '')) === 0;
                                if ($isLocked) {
                                    $lockTitle = $lockReason === 'admin'
                                        ? 'Locked by an administrator on ' . $u['locked_at']
                                        : 'Locked after ' . (int)$u['failed_login_attempts'] . ' failed sign-in attempts on ' . $u['locked_at'];
                                    $lockText = $lockReason === 'admin' ? 'Locked (admin)' : 'Locked';
                                }
                            ?>
                            <tr data-user-id="<?php echo htmlspecialchars($u['id']); ?>"<?php echo $isLocked ? ' data-locked="1"' : ''; ?>>
                                <td class="col-id"><?php echo htmlspecialchars($u['id']); ?></td>
                                <td class="col-name"><span class="view-name"><?php echo htmlspecialchars($u['name']); ?></span></td>
                                <td class="col-email"><?php echo htmlspecialchars($u['email']); ?></td>
                                <td class="col-role">
                                    <span class="view-role"><?php echo htmlspecialchars($u['role']); ?></span>
                                </td>
                                <td class="col-status">
                                    <?php if ($isLocked): ?>
                                        <span class="status-badge status-locked" title="<?php echo htmlspecialchars($lockTitle); ?>"><?php echo htmlspecialchars($lockText); ?></span>
                                    <?php else: ?>
                                        <span class="status-badge status-active">Active</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="user-actions">
                                        <button class="nav-btn btn-edit-all" data-user-id="<?php echo htmlspecialchars($u['id']); ?>" data-user-email="<?php echo htmlspecialchars($u['email']); ?>" data-user-name="<?php echo htmlspecialchars($u['name']); ?>" data-user-role="<?php echo htmlspecialchars($u['role']); ?>" style="padding:8px 12px; background:#667eea; color:#fff; border:none; border-radius:6px;">Edit</button>
                                        <?php if ($isLocked): ?>
                                            <button class="nav-btn btn-unlock-user" data-user-id="<?php echo htmlspecialchars($u['id']); ?>" data-user-name="<?php echo htmlspecialchars($u['name']); ?>" style="padding:8px 12px; background:#10b981; color:#fff; border:none; border-radius:6px;">Unlock</button>
                                        <?php elseif (!$isSelf): ?>
                                            <button class="nav-btn btn-lock-user" data-user-id="<?php echo htmlspecialchars($u['id']); ?>" data-user-name="<?php echo htmlspecialchars($u['name']); ?>" style="padding:8px 12px; background:#b42318; color:#fff; border:none; border-radius:6px;">Lock</button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                <!-- Unified Edit Modal -->
                <div id="userEditModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.4); z-index:2500; align-items:center; justify-content:center;">
                    <div style="background:#fff; width:720px; max-width:95%; border-radius:10px; padding:20px; box-shadow:0 8px 30px rgba(0,0,0,0.25); position:relative;">
                        <button id="modalCloseBtn" style="position:absolute; right:12px; top:12px; background:none;border:none;font-size:18px;cursor:pointer;">✕</button>
                        <h2 id="modalTitle">Edit User</h2>
                        <div style="display:flex; gap:18px;">
                            <div style="flex:1;">
                                <div style="margin-bottom:10px;"><strong>Name</strong><div id="modalName">&nbsp;</div></div>
                                <div style="margin-bottom:10px;">
                                    <strong>Email</strong>
                                    <div id="modalEmail">&nbsp;</div>
                                    <div id="modalEmailActions" style="margin-top:6px;">
                                        <input id="modalNewEmailInput" type="email" placeholder="Enter email" style="display:none; padding:8px; border-radius:6px; border:1px solid #ddd; width:70%; margin-right:8px;">
                                        <button id="modalConfirmAddEmail" class="nav-btn" style="display:none; padding:8px 12px; border-radius:6px; background:#059669; color:#fff; border:none; font-weight:700;">Add</button>
                                        <button id="modalAddEmailBtn" class="nav-btn" style="display:none; padding:8px 12px; border-radius:6px; background:#3b82f6; color:#fff; border:none; font-weight:700;">Add Email</button>
                                    </div>
                                </div>
                                <div style="margin-bottom:10px;"><strong>Role</strong>
                                    <select id="modalRole" style="width:100%; padding:8px; border-radius:6px; border:1px solid #ddd;">
                                    <?php
                                        $roles = ['admin','projectmanager','estimator','accounting','superintendent','foreman','mechanic','operator','laborer','developer','data_entry'];
                                        foreach ($roles as $r) {
                                            echo "<option value=\"$r\">$r</option>";
                                        }
                                    ?>
                                    </select>
                                </div>
                            </div>
                            <div style="flex:1;">
                                <div style="margin-bottom:10px;">
                                    <button id="modalShowResetBtn" type="button" class="nav-btn" style="background:#e5e7eb;color:#111;padding:8px 12px;border-radius:6px;font-weight:700;">Reset Password</button>
                                    <div id="modalPasswordSection" style="display:none;margin-top:10px;">
                                        <input id="modalNewPassword" type="password" placeholder="New password" style="width:100%; padding:8px; border-radius:6px; border:1px solid #ddd; margin-top:6px;">
                                        <input id="modalConfirmPassword" type="password" placeholder="Confirm password" style="width:100%; padding:8px; border-radius:6px; border:1px solid #ddd; margin-top:8px;">
                                        <div style="margin-top:8px; display:flex; gap:8px;"><button id="modalGenPassword" class="nav-btn" type="button" style="padding:8px 10px; border-radius:6px; border:1px solid #d1d5db; background:#fff; cursor:pointer;">Generate</button><button id="modalCopyPassword" class="nav-btn" type="button" style="padding:8px 10px; border-radius:6px; border:1px solid #d1d5db; background:#fff; cursor:pointer;">Copy</button></div>
                                    </div>
                                </div>
                                
                            </div>
                        </div>
                        <div class="modal-actions" style="margin-top:18px; display:flex; gap:12px; justify-content:flex-end;">
                            <button id="modalSaveBtn" class="modal-save-btn" style="min-width:160px;">Save Changes</button>
                            <button id="modalRemoveBtn" class="nav-btn" style="background:#f44336; color:#fff; border:none;">Remove User</button>
                        </div>

                        <div id="modalStatus" style="margin-top:10px;color:#10b981;font-weight:600;display:none"></div>
                    </div>
                </div>
<?php
portal_end();
