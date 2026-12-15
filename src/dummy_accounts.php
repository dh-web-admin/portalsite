<?php
/**
 * Dummy accounts for developers: test users made with just a name and a role,
 * and "Login as" to see the portal as them.
 *
 * A dummy has no usable password (a random one nobody knows), so the only way
 * in is a developer's "Login as". Dummies are marked users.is_dummy = 1 and
 * get an address on the reserved .invalid domain, so no email can reach anyone.
 *
 * While a developer is logged in as a dummy, $_SESSION['impersonator'] holds
 * who they really are; "Back to my account" in the header returns them.
 */

const DUMMY_EMAIL_DOMAIN = 'dummy.invalid';

/** Readable names for roles. */
const DUMMY_ROLE_LABELS = [
    'projectmanager' => 'Project manager',
    'estimator'      => 'Estimator',
    'accounting'     => 'Accounting',
    'superintendent' => 'Superintendent',
    'foreman'        => 'Foreman',
    'mechanic'       => 'Mechanic',
    'operator'       => 'Operator',
    'laborer'        => 'Laborer',
    'developer'      => 'Developer',
    'data_entry'     => 'Data entry',
    'admin'          => 'Admin',
];

function dummy_role_label(string $role): string
{
    return DUMMY_ROLE_LABELS[$role] ?? ucwords(str_replace('_', ' ', $role));
}

/** Adds users.is_dummy if missing, and marks dummies made by the older tool. */
function dummy_ensure(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $res = $conn->query("SHOW COLUMNS FROM `users` LIKE 'is_dummy'");
    if ($res && $res->num_rows === 0) {
        $conn->query('ALTER TABLE `users` ADD COLUMN `is_dummy` TINYINT(1) NOT NULL DEFAULT 0');
    }
    $conn->query("UPDATE `users` SET is_dummy = 1 WHERE is_dummy = 0 AND (email LIKE '%@dummy.com' OR email LIKE '%+dev@example.test' OR email LIKE '%@" . DUMMY_EMAIL_DOMAIN . "')");
}

/** Roles a dummy can have: every role the users table allows, except admin. */
function dummy_roles(mysqli $conn): array
{
    $roles = [];
    $res = $conn->query("SHOW COLUMNS FROM `users` LIKE 'role'");
    $type = $res ? (string)($res->fetch_assoc()['Type'] ?? '') : '';
    if (preg_match_all("/'([^']+)'/", $type, $m)) $roles = $m[1];
    if (!$roles) $roles = array_keys(DUMMY_ROLE_LABELS);
    $roles = array_values(array_diff($roles, ['admin']));
    // Same order as the labels list (most senior first)
    $order = array_flip(array_keys(DUMMY_ROLE_LABELS));
    usort($roles, fn($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));
    return $roles;
}

/** All dummy accounts, newest first. */
function dummy_list(mysqli $conn): array
{
    dummy_ensure($conn);
    $res = $conn->query('SELECT id, name, email, role FROM users WHERE is_dummy = 1 ORDER BY id DESC LIMIT 500');
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

/** One dummy account by id, or null if there is none (or it isn't a dummy). */
function dummy_get(mysqli $conn, int $id): ?array
{
    dummy_ensure($conn);
    $stmt = $conn->prepare('SELECT id, name, email, role FROM users WHERE id = ? AND is_dummy = 1 LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/**
 * Creates a dummy account. Returns the new row, or throws
 * InvalidArgumentException with a message fit to show.
 */
function dummy_create(mysqli $conn, string $name, string $role): array
{
    dummy_ensure($conn);
    $name = trim(preg_replace('/\s+/', ' ', $name));
    if ($name === '') throw new InvalidArgumentException('Enter a name.');
    if ((function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) > 100) throw new InvalidArgumentException('Keep the name under 100 characters.');
    if (!in_array($role, dummy_roles($conn), true)) throw new InvalidArgumentException('Pick a role from the list.');

    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    $slug = substr($slug !== '' ? $slug : 'user', 0, 40);
    $email = 'dummy-' . $slug . '-' . bin2hex(random_bytes(3)) . '@' . DUMMY_EMAIL_DOMAIN;
    // Nobody knows this password, so a dummy can't be signed into directly
    $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

    $stmt = $conn->prepare('INSERT INTO users (name, email, password, role, is_dummy) VALUES (?, ?, ?, ?, 1)');
    $stmt->bind_param('ssss', $name, $email, $hash, $role);
    $stmt->execute();
    return ['id' => (int)$conn->insert_id, 'name' => $name, 'email' => $email, 'role' => $role];
}

/** Deletes a dummy account and its own rows elsewhere. False if it isn't a dummy. */
function dummy_delete(mysqli $conn, int $id): bool
{
    if (!dummy_get($conn, $id)) return false;
    foreach (['employee_details', 'user_page_permissions', 'user_details', 'page_visits'] as $table) {
        try {
            $exists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
            if (!$exists || $exists->num_rows === 0) continue;
            $col = $conn->query("SHOW COLUMNS FROM `$table` LIKE 'user_id'");
            if (!$col || $col->num_rows === 0) continue;
            $stmt = $conn->prepare("DELETE FROM `$table` WHERE user_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
        } catch (Throwable $e) {
            error_log("dummy_delete $table: " . $e->getMessage());
        }
    }
    $stmt = $conn->prepare('DELETE FROM users WHERE id = ? AND is_dummy = 1 LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->affected_rows === 1;
}

/** Who the developer really is while logged in as a dummy, or null. */
function impersonation_active(): ?array
{
    $who = $_SESSION['impersonator'] ?? null;
    return is_array($who) && !empty($who['email']) ? $who : null;
}

/** Session keys that belong to whoever is signed in, reset on every switch. */
const IMPERSONATION_RESET_KEYS = ['profile_image', 'page_visit_at', 'reauth_at', 'access_denied_page', 'role'];

/** Signs the developer in as $dummy, remembering who they are. */
function impersonation_start(array $developer, array $dummy): void
{
    $back = impersonation_active() ?? [
        'email'   => (string)$developer['email'],
        'name'    => (string)$developer['name'],
        'user_id' => (int)$developer['id'],
    ];
    @session_regenerate_id(true);
    foreach (IMPERSONATION_RESET_KEYS as $k) unset($_SESSION[$k]);
    $_SESSION['impersonator'] = $back;
    $_SESSION['email']   = (string)$dummy['email'];
    $_SESSION['name']    = (string)$dummy['name'];
    $_SESSION['role']    = (string)$dummy['role'];
    $_SESSION['user_id'] = (int)$dummy['id'];
}

/**
 * Returns the developer to their own account. False (and signed out of the
 * dummy) if that account is no longer a developer.
 */
function impersonation_stop(mysqli $conn): bool
{
    $back = impersonation_active();
    if (!$back) return false;
    $stmt = $conn->prepare('SELECT id, name, email, role FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $back['email']);
    $stmt->execute();
    $me = $stmt->get_result()->fetch_assoc();

    @session_regenerate_id(true);
    foreach (IMPERSONATION_RESET_KEYS as $k) unset($_SESSION[$k]);
    unset($_SESSION['impersonator']);
    if (!$me || $me['role'] !== 'developer') {
        unset($_SESSION['email'], $_SESSION['name'], $_SESSION['user_id']);
        return false;
    }
    $_SESSION['email']   = (string)$me['email'];
    $_SESSION['name']    = (string)$me['name'];
    $_SESSION['role']    = (string)$me['role'];
    $_SESSION['user_id'] = (int)$me['id'];
    return true;
}
