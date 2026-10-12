<?php
/**
 * Account Settings — own profile, contact details, and password change.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

// Sensitive area: require a fresh password confirmation.
require_once __DIR__ . '/../../partials/reauth.php';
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

// Read once, here, so both the inline HTML status divs below and the
// page-data island (read by script.js) see the same values; the originals
// unset these from $_SESSION so a refresh doesn't replay the message.
$passwordSuccess = $_SESSION['password_success'] ?? null;
unset($_SESSION['password_success']);
$passwordError = $_SESSION['password_error'] ?? null;
unset($_SESSION['password_error']);
$passwordLogout = !empty($_SESSION['password_logout']);
unset($_SESSION['password_logout']);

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
        'hasPhoto'        => $hasPhoto,
        'initials'        => $initials,
        'passwordSuccess' => $passwordSuccess,
        'passwordError'   => $passwordError,
        'passwordLogout'  => $passwordLogout,
    ],
]);
?>
                <div class="ac-page">
                <div class="ac-card">

                    <!-- LEFT: Avatar panel -->
                    <div class="ac-avatar-col">
                        <input
                            type="file"
                            id="accPhotoInput"
                            name="profile_picture"
                            accept="image/*"
                            style="display:none"
                            aria-label="Choose profile photo"
                        >

                        <div
                            class="left-avatar-box"
                            id="accAvatarWrap"
                            tabindex="0"
                            role="button"
                            aria-label="Profile photo"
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

                        <div class="left-upload-wrap">
                            <button
                                type="button"
                                id="leftUploadBtn"
                                class="left-upload-btn"
                                onclick="accTriggerPicker()"
                            >
                                <?php echo $hasPhoto ? 'Change Photo' : 'Upload Photo'; ?>
                            </button>
                        </div>

                        <div class="ac-identity">
                            <p class="ac-identity-name"><?php echo htmlspecialchars($displayName ?: $name); ?></p>
                            <span class="ac-role-badge"><?php echo htmlspecialchars(ucfirst($role)); ?></span>
                        </div>

                        <div class="left-change-pw">
                            <button
                                type="button"
                                class="left-change-toggle"
                                id="leftChangeToggle"
                                aria-expanded="false"
                                aria-controls="leftChangePanel"
                            >
                                Change Password
                            </button>

                            <div id="leftChangePanel" class="left-change-pw-content" hidden>
                                <?php if ($passwordSuccess !== null): ?>
                                    <div class="ac-status ac-status--success">
                                        <?php echo htmlspecialchars($passwordSuccess); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($passwordError !== null): ?>
                                    <div class="ac-status ac-status--error">
                                        <?php echo htmlspecialchars($passwordError); ?>
                                    </div>
                                <?php endif; ?>

                                <form action="../../api/change_own_password.php" method="POST" class="left-pw-form">
                                    <div class="left-pw-field">
                                        <label for="current_password">Old Password</label>
                                        <div class="pw-input-wrap">
                                            <input
                                                type="password"
                                                id="current_password"
                                                name="current_password"
                                                required
                                                autocomplete="current-password"
                                                class="left-pw-input"
                                            >
                                            <button
                                                type="button"
                                                class="pw-toggle-btn"
                                                onclick="accTogglePw('current_password', this)"
                                                aria-label="Toggle password visibility"
                                            >Show</button>
                                        </div>
                                    </div>

                                    <div class="left-pw-field">
                                        <label for="new_password">New Password</label>
                                        <div class="pw-input-wrap">
                                            <input
                                                type="password"
                                                id="new_password"
                                                name="new_password"
                                                required
                                                minlength="8"
                                                autocomplete="new-password"
                                                class="left-pw-input"
                                            >
                                            <button
                                                type="button"
                                                class="pw-toggle-btn"
                                                onclick="accTogglePw('new_password', this)"
                                                aria-label="Toggle password visibility"
                                            >Show</button>
                                        </div>
                                    </div>

                                    <div class="left-pw-field">
                                        <label for="confirm_password">Confirm New Password</label>
                                        <div class="pw-input-wrap">
                                            <input
                                                type="password"
                                                id="confirm_password"
                                                name="confirm_password"
                                                required
                                                autocomplete="new-password"
                                                class="left-pw-input"
                                            >
                                            <button
                                                type="button"
                                                class="pw-toggle-btn"
                                                onclick="accTogglePw('confirm_password', this)"
                                                aria-label="Toggle password visibility"
                                            >Show</button>
                                        </div>
                                    </div>

                                    <button type="submit" class="left-change-btn">Change Password</button>
                                </form>
                            </div>

                        </div>

                        <div class="left-save-wrap">
                            <button form="accDetailsForm" type="submit" id="accSaveBtn" class="ac-btn-primary ac-save-bottom">
                                <span>Save Details</span>
                                <span class="ac-spinner" style="opacity:0;" aria-hidden="true"></span>
                            </button>
                        </div>
                    </div>

                    <div class="ac-divider" aria-hidden="true"></div>

                    <!-- RIGHT: Details form -->
                    <div class="ac-form-col">
                        <div class="ac-section-head">
                            <h2>Personal Details</h2>
                        </div>

                        <div class="ac-status" id="accStatus" role="alert" aria-live="polite"></div>

                        <form id="accDetailsForm" onsubmit="return accSubmit(event)" novalidate>
                            <div class="ac-fields">
                                <div class="ac-field">
                                    <label for="first_name">First Name</label>
                                    <input
                                        type="text"
                                        name="first_name"
                                        id="first_name"
                                        placeholder="First name"
                                        value="<?php echo htmlspecialchars($first_name ?? ''); ?>"
                                        readonly
                                    >
                                </div>

                                <div class="ac-field">
                                    <label for="last_name">Last Name</label>
                                    <input
                                        type="text"
                                        name="last_name"
                                        id="last_name"
                                        placeholder="Last name"
                                        value="<?php echo htmlspecialchars($last_name ?? ''); ?>"
                                        readonly
                                    >
                                </div>
                            </div>

                            <div style="height:18px"></div>

                            <div class="ac-section-head">
                                <h2>Contact Details</h2>
                            </div>

                            <div class="ac-fields">
                                <div class="ac-field ac-field--full">
                                    <label for="email">Email</label>
                                    <input
                                        type="email"
                                        id="email"
                                        name="email"
                                        value="<?php echo htmlspecialchars($email); ?>"
                                        readonly
                                    >
                                </div>

                                <div class="ac-field ac-field--full">
                                    <label for="street_address">Street Address</label>
                                    <input
                                        type="text"
                                        name="street_address"
                                        id="street_address"
                                        placeholder="123 Main St"
                                        autocomplete="street-address"
                                        value="<?php echo htmlspecialchars($userDetails['street_address'] ?? ''); ?>"
                                    >
                                </div>

                                <div class="ac-field">
                                    <label for="city">City</label>
                                    <input
                                        type="text"
                                        name="city"
                                        id="city"
                                        placeholder="City"
                                        autocomplete="address-level2"
                                        value="<?php echo htmlspecialchars($userDetails['city'] ?? ''); ?>"
                                    >
                                </div>

                                <div class="ac-field">
                                    <label for="state">State</label>
                                    <input
                                        type="text"
                                        name="state"
                                        id="state"
                                        placeholder="State"
                                        autocomplete="address-level1"
                                        value="<?php echo htmlspecialchars($userDetails['state'] ?? ''); ?>"
                                    >
                                </div>

                                <div class="ac-field ac-field--full">
                                    <label for="phone">Phone Number</label>
                                    <input
                                        type="tel"
                                        name="phone"
                                        id="phone"
                                        placeholder="(555) 000-0000"
                                        autocomplete="tel"
                                        value="<?php echo htmlspecialchars($userDetails['phone'] ?? ''); ?>"
                                    >
                                </div>
                            </div>
                        </form>
                    </div>
                        <!-- Save button removed from card footer; it will appear inside the left avatar column -->
                </div>
                </div>

<?php
portal_end();