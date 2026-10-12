<?php
/**
 * Edit User — admin-only, and step-up re-authenticated.
 *
 * access_gate.php already gates every /admin/* request on 'admin_panel'
 * access, so the login and admin_panel checks the original had here are
 * gone. require_reauth() stays: a stricter, separate check access_gate does
 * not perform.
 */
require_once __DIR__ . '/../src/bootstrap.php';

require_once __DIR__ . '/../partials/reauth.php';
require_reauth();

// Target user id from GET.
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    header('Location: ' . base_url('/admin/user_list.php'));
    exit();
}

$user = db_row('SELECT id, name, email, role FROM users WHERE id = ? LIMIT 1', [$id], 'i');
if ($user === null) {
    header('Location: ' . base_url('/admin/user_list.php'));
    exit();
}

$error = '';
$message = '';

$allowedRoles = ['admin', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman', 'mechanic', 'operator', 'laborer', 'developer', 'data_entry'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $role = $_POST['role'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!in_array($role, $allowedRoles, true)) {
        $error = 'Invalid role';
    }

    // Verify role exists in DB ENUM to avoid silent empty role writes.
    if (empty($error)) {
        $colRes = db()->query("SHOW COLUMNS FROM users LIKE 'role'");
        if ($colRes) {
            $col = $colRes->fetch_assoc();
            if (isset($col['Type']) && preg_match("/^enum\\((.*)\\)$/i", $col['Type'], $m)) {
                preg_match_all("/'([^']*)'/", $m[1], $matches);
                $enum_vals = $matches[1] ?? [];
                if (!in_array($role, $enum_vals, true)) {
                    $error = 'Selected role is not supported by the database. Please run the migration to add this role.';
                }
            } else {
                $error = 'Unable to verify role support in database.';
            }
        } else {
            $error = 'Unable to read database schema to verify role support.';
        }
    }

    if (empty($error)) {
        if ($password !== '') {
            if (strlen($password) < 8 || !preg_match('/[0-9]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[!@#$%^&*()_+\-=[\]{};:\'"\\|,.<>\/\?]/', $password)) {
                $error = 'Password must be at least 8 chars, include number, uppercase and special char';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $update = db()->prepare('UPDATE users SET name = ?, role = ?, password = ? WHERE id = ?');
                $update->bind_param('sssi', $name, $role, $hashed, $id);
                $ok = $update->execute();
                $update->close();
                if ($ok) $message = 'User updated successfully'; else $error = 'Error updating user: ' . db()->error;
            }
        } else {
            $update = db()->prepare('UPDATE users SET name = ?, role = ? WHERE id = ?');
            $update->bind_param('ssi', $name, $role, $id);
            $ok = $update->execute();
            $update->close();
            if ($ok) $message = 'User updated successfully'; else $error = 'Error updating user: ' . db()->error;
        }
    }

    // Reload user data so the form reflects what was actually saved.
    $user = db_row('SELECT id, name, email, role FROM users WHERE id = ? LIMIT 1', [$id], 'i');

    if (!empty($message) && isset($role) && $user) {
        if ($user['role'] !== $role) {
            $message .= ' (role saved as: ' . htmlspecialchars($user['role']) . ')';
        }
    }
}

portal_start(__DIR__, [
    'title' => 'Edit User',
    'css'   => ['/assets/css/edit-user.css'],
]);
?>
            <div class="edit-container">
                <a href="<?= htmlspecialchars(base_url('/admin/user_list.php'), ENT_QUOTES, 'UTF-8') ?>" class="back-btn">Back to User List</a>
                <h1>Edit User</h1>

                <?php if ($error): ?>
                    <div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <?php if ($message): ?>
                    <div class="success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <form method="post">
                    <div class="form-group">
                        <label>Name</label>
                        <input type="text" name="name" value="<?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>" disabled>
                    </div>
                    <div class="form-group">
                        <label>Role</label>
                        <select name="role" required>
                            <?php foreach ($allowedRoles as $r):
                                $sel = ($user['role'] === $r) ? 'selected' : '';
                                echo "<option value=\"$r\" $sel>$r</option>";
                            endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>New Password (leave blank to keep current)</label>
                        <input type="password" name="password">
                    </div>
                    <button type="submit" class="add-user-btn">Save Changes</button>
                </form>
            </div>
<?php
portal_end();
