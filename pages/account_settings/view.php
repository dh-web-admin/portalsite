<?php
/**
 * Account Settings — own profile, contact details, and password change.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

// Sensitive area: require a fresh password confirmation.
require_once __DIR__ . '/../../src/reauth.php';
require_reauth();

$email = current_email();
$name  = current_name();

// Fetch user details. Guard against older schemas that lack first_name/last_name.
$first_name = '';
$last_name = '';
$role = 'laborer';

$hasFirstName = db_column_exists('users', 'first_name');
$hasLastName  = db_column_exists('users', 'last_name');

// Build select list depending on available columns
$select = 'SELECT role, email';
if ($hasFirstName) {
    $select .= ', first_name';
}
if ($hasLastName) {
    $select .= ', last_name';
}
$select .= ' FROM users WHERE email = ? LIMIT 1';

$user = db_row($select, [$email]);

if ($user) {
    if ($hasFirstName) {
        $first_name = $user['first_name'] ?? '';
    }
    if ($hasLastName) {
        $last_name = $user['last_name'] ?? '';
    }
    $role  = $user['role'] ?? $role;
    $email = $user['email'] ?? $email;
}

// If schema lacks first/last name, try to split session name into parts
if (!$hasFirstName && !$hasLastName) {
    $parts = array_values(array_filter(explode(' ', trim($name))));
    $first_name = $parts[0] ?? '';
    $last_name = isset($parts[1]) ? implode(' ', array_slice($parts, 1)) : '';
}

// Fetch legacy profile_image column if it exists
$profileImage = null;
if (db_column_exists('users', 'profile_image')) {
    $row = db_row('SELECT profile_image FROM users WHERE email = ? LIMIT 1', [$email]);
    $profileImage = $row ? $row['profile_image'] : null;
}

// Fetch user_details
$userDetails = db_row('
    SELECT
        u.id AS user_id,
        ud.profile_picture,
        ud.street_address,
        ud.city,
        ud.state,
        ud.phone
    FROM users u
    LEFT JOIN user_details ud ON ud.user_id = u.id
    WHERE u.email = ?
    LIMIT 1
', [$email]) ?? [];

if (!empty($userDetails['profile_picture'])) {
    $profileImage = $userDetails['profile_picture'];
}

$displayName = trim(($first_name ? $first_name : $name) . ' ' . ($last_name ? $last_name : ''));

// Build initials (up to 2 chars from name parts)
$nameParts = array_values(array_filter(explode(' ', trim($displayName))));
$initials  = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    $initials .= strtoupper(mb_substr($part, 0, 1));
}
if (!$initials) {
    $initials = '?';
}

$hasPhoto = !empty($profileImage);

// Which dashboard this person sees (Laminar or Original).
require_once PORTAL_ROOT . '/src/dashboard_view.php';
$dashboardView = dashboard_view_current(db());

// style.css is auto-linked and cache-busted by portal_start() from this
// page's own directory; no need for a hand-rolled filemtime version here.
//
// Not passed as main_class: that option applies to BOTH .content-area and
// .main-content, and .ac-page carries real margin/padding that would then
// apply twice (nested, not scoped to one element). A plain inner wrapper
// keeps it applied exactly once, as the original had it on .main-content.
portal_start(__DIR__, [
    'title' => 'Account Details',
    'page_data' => [
        'initials' => $initials,
    ],
]);
?>
                <div class="ac-page">
                    <header class="ac-page-head">
                        <h1>Account settings</h1>
                        <p>Your profile, contact details and preferences.</p>
                    </header>

                    <!-- Messages slide in at the bottom of the screen, wherever you are on the page -->
                    <div class="ac-status" id="accStatus" role="status" aria-live="polite"></div>

                    <div class="ac-layout">
                    <!-- LEFT: profile, password, preferences -->
                    <div class="ac-side">
                    <aside class="ac-panel ac-profile">
                        <input
                            type="file"
                            id="accPhotoInput"
                            name="profile_picture"
                            accept="image/*"
                            hidden
                            aria-label="Choose profile photo"
                        >

                        <div class="ac-profile-top">
                            <div
                                class="left-avatar-box"
                                id="accAvatarWrap"
                                tabindex="0"
                                role="button"
                                aria-label="Change profile photo"
                            >
                                <?php if ($hasPhoto): ?>
                                    <img
                                        src="<?php echo htmlspecialchars($profileImage); ?>"
                                        alt="<?php echo htmlspecialchars($name); ?>'s photo"
                                        id="accAvatarImg"
                                        class="left-avatar-img left-avatar-plain"
                                    >
                                    <button
                                        type="button"
                                        id="accRemoveBtn"
                                        class="left-avatar-remove"
                                        title="Remove photo"
                                    >✕</button>
                                <?php else: ?>
                                    <div
                                        class="left-avatar-frame left-avatar-empty"
                                        id="accAvatarInitials"
                                    ><?php echo htmlspecialchars($initials); ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="ac-identity">
                                <p class="ac-identity-name"><?php echo htmlspecialchars($displayName ?: $name); ?></p>
                                <p class="ac-identity-email"><?php echo htmlspecialchars($email); ?></p>
                                <span class="ac-role-badge"><?php echo htmlspecialchars(ucfirst($role)); ?></span>
                            </div>
                        </div>

                        <div class="ac-photo-row">
                            <button
                                type="button"
                                id="leftUploadBtn"
                                class="ac-btn-secondary ac-btn-sm left-upload-btn"
                                onclick="accTriggerPicker()"
                            ><?php echo $hasPhoto ? 'Change Photo' : 'Upload Photo'; ?></button>
                            <span class="ac-photo-hint">JPG or PNG, up to 5 MB</span>
                        </div>

                        <div class="ac-profile-divider" aria-hidden="true"></div>

                        <div class="left-change-pw">
                            <button
                                type="button"
                                class="left-change-toggle"
                                id="leftChangeToggle"
                                aria-expanded="false"
                                aria-controls="leftChangePanel"
                            >
                                <span>
                                    <span class="ac-toggle-title">Password</span>
                                    <span class="ac-toggle-sub">Change your password</span>
                                </span>
                                <svg class="ac-chevron" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                            </button>

                            <div id="leftChangePanel" class="left-change-pw-content" hidden>
                                <form action="api/change_own_password.php" method="POST" class="left-pw-form">
                                    <?php foreach ([
                                        ['current_password', 'Current password', 'current-password', ''],
                                        ['new_password', 'New password', 'new-password', ' minlength="8"'],
                                        ['confirm_password', 'Confirm new password', 'new-password', ''],
                                    ] as [$pwId, $pwLabel, $pwAuto, $pwExtra]): ?>
                                    <div class="ac-field">
                                        <label for="<?= $pwId ?>"><?= $pwLabel ?></label>
                                        <div class="pw-input-wrap">
                                            <input type="password" id="<?= $pwId ?>" name="<?= $pwId ?>" required autocomplete="<?= $pwAuto ?>"<?= $pwExtra ?>>
                                            <button type="button" class="pw-toggle-btn" onclick="accTogglePw('<?= $pwId ?>', this)" aria-label="Show or hide password">Show</button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    <p class="ac-pw-rules">At least 8 characters, with a number, a capital letter and a symbol. You'll be signed out after changing it.</p>
                                    <button type="submit" class="ac-btn-primary ac-btn-block">Update password</button>
                                </form>
                            </div>
                        </div>
                    </aside>

                        <section class="ac-panel ac-section ac-prefs">
                            <div class="ac-section-head">
                                <h2>Preferences</h2>
                                <p>Saved as soon as you pick one.</p>
                            </div>
                            <fieldset class="ac-pref">
                                <legend class="ac-pref-label">Dashboard view</legend>
                                <div class="ac-view-options">
                                    <?php
                                    $viewInfo = [
                                        'original' => 'Your pages as a grid of large tiles.',
                                        'laminar'  => 'A searchable page list with live notifications.',
                                    ];
                                    ?>
                                    <?php foreach (DASHBOARD_VIEWS as $value => $label): ?>
                                    <label class="ac-view-option">
                                        <input type="radio" name="dashboard_view" value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" data-label="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>"<?= $dashboardView === $value ? ' checked' : '' ?>>
                                        <span class="ac-view-card">
                                            <span class="ac-view-preview ac-view-preview--<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true">
                                                <?php if ($value === 'original'): ?>
                                                    <i></i><i></i><i></i><i></i><i></i><i></i>
                                                <?php else: ?>
                                                    <span class="pv-list"><i></i><i></i><i></i><i></i></span><span class="pv-side"><i></i><i></i><i></i></span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="ac-view-text">
                                                <span class="ac-view-name"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?><?php if ($value === 'laminar'): ?> <span class="ac-view-badge">New</span><?php endif; ?></span>
                                                <span class="ac-view-desc"><?= htmlspecialchars($viewInfo[$value] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                                            </span>
                                            <span class="ac-view-check" aria-hidden="true"></span>
                                        </span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                            <!-- Invites people on Original to try Laminar; once they have, says
                                 how to go back. script.js swaps the two when the choice is saved. -->
                            <div class="ac-try" id="acTry">
                                <div class="ac-try-invite"<?= $dashboardView === 'laminar' ? ' hidden' : '' ?>>
                                    <p class="ac-try-title"><?= portal_icon('sparkles', 'ac-try-icon') ?>Try the new Laminar dashboard</p>
                                    <p class="ac-try-text">Search your pages and see what's new with bids, projects and equipment at a glance.</p>
                                    <div class="ac-try-actions">
                                        <button type="button" class="ac-try-btn" id="acTryLaminar">Switch to Laminar</button>
                                        <span class="ac-try-note">Switch back to Original anytime.</span>
                                    </div>
                                </div>
                                <div class="ac-try-done"<?= $dashboardView === 'laminar' ? '' : ' hidden' ?>>
                                    <p class="ac-try-title"><?= portal_icon('sparkles', 'ac-try-icon') ?>You're on Laminar</p>
                                    <p class="ac-try-text">Prefer the big tiles? Pick Original above anytime. Your choice is saved right away.</p>
                                    <a class="ac-try-link" href="<?= htmlspecialchars(base_url('/pages/dashboard/view.php'), ENT_QUOTES, 'UTF-8') ?>">Open your dashboard →</a>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- RIGHT: personal and contact details -->
                    <div class="ac-main">
                        <form id="accDetailsForm" class="ac-panel" onsubmit="return accSubmit(event)" novalidate>
                            <section class="ac-section">
                                <div class="ac-section-head">
                                    <h2>Personal details</h2>
                                    <p>Your name is managed by an administrator.</p>
                                </div>
                                <div class="ac-fields">
                                    <div class="ac-field">
                                        <label for="first_name">First name</label>
                                        <input type="text" name="first_name" id="first_name" placeholder="First name" value="<?php echo htmlspecialchars($first_name ?? ''); ?>" readonly>
                                    </div>
                                    <div class="ac-field">
                                        <label for="last_name">Last name</label>
                                        <input type="text" name="last_name" id="last_name" placeholder="Last name" value="<?php echo htmlspecialchars($last_name ?? ''); ?>" readonly>
                                    </div>
                                </div>
                            </section>

                            <section class="ac-section">
                                <div class="ac-section-head">
                                    <h2>Contact details</h2>
                                    <p>How the office can reach you.</p>
                                </div>
                                <div class="ac-fields">
                                    <div class="ac-field ac-field--full">
                                        <label for="email">Email</label>
                                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" readonly>
                                    </div>
                                    <div class="ac-field ac-field--full">
                                        <label for="street_address">Street address</label>
                                        <input type="text" name="street_address" id="street_address" placeholder="123 Main St" autocomplete="street-address" value="<?php echo htmlspecialchars($userDetails['street_address'] ?? ''); ?>">
                                    </div>
                                    <div class="ac-field">
                                        <label for="city">City</label>
                                        <input type="text" name="city" id="city" placeholder="City" autocomplete="address-level2" value="<?php echo htmlspecialchars($userDetails['city'] ?? ''); ?>">
                                    </div>
                                    <div class="ac-field">
                                        <label for="state">State</label>
                                        <input type="text" name="state" id="state" placeholder="State" autocomplete="address-level1" value="<?php echo htmlspecialchars($userDetails['state'] ?? ''); ?>">
                                    </div>
                                    <div class="ac-field ac-field--full">
                                        <label for="phone">Phone number</label>
                                        <input type="tel" name="phone" id="phone" placeholder="(555) 000-0000" autocomplete="tel" value="<?php echo htmlspecialchars($userDetails['phone'] ?? ''); ?>">
                                    </div>
                                </div>
                            </section>

                            <footer class="ac-form-foot">
                                <button type="submit" id="accSaveBtn" class="ac-btn-primary">
                                    <span>Save changes</span>
                                    <span class="ac-spinner" style="opacity:0;" aria-hidden="true"></span>
                                </button>
                            </footer>
                        </form>

                    </div>
                    </div>
                </div>

<?php
portal_end();