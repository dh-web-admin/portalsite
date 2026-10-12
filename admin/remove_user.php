<?php
/**
 * Remove User — admin-only, and step-up re-authenticated.
 *
 * access_gate.php already gates every /admin/* request on 'admin_panel'
 * access, so the login check and the admin_panel check the original had here
 * are gone. require_reauth() stays: it is a second, stricter check — a
 * recent password re-confirmation — that access_gate does not perform.
 */
require_once __DIR__ . '/../src/bootstrap.php';

require_once __DIR__ . '/../partials/reauth.php';
require_reauth();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminEmail = current_email();
    $email = trim($_POST['email'] ?? '');

    if ($email === '') {
        $error = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } elseif ($email === $adminEmail) {
        $error = 'You cannot delete your own account';
    } else {
        $del = db()->prepare('DELETE FROM users WHERE email = ? LIMIT 1');
        $del->bind_param('s', $email);
        if ($del->execute()) {
            if ($del->affected_rows > 0) {
                $message = "User with email $email has been removed.";
            } else {
                $error = "No user found with email $email.";
            }
        } else {
            $error = 'Error executing delete: ' . db()->error;
        }
        $del->close();
    }
}

portal_start(__DIR__, [
    'title' => 'Remove User',
    // admin/ has one style.css per page today, not one folder each, so the
    // stylesheet has to be named explicitly rather than auto-detected.
    'css'   => ['/assets/css/remove-user.css'],
]);
?>
        <div class="remove-container">
          <a href="<?= htmlspecialchars(base_url('/pages/dashboard/'), ENT_QUOTES, 'UTF-8') ?>" class="back-btn">Back to Dashboard</a>
          <h1>Remove User</h1>

          <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
          <?php endif; ?>

          <?php if ($message): ?>
            <div class="message"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
          <?php endif; ?>

          <form method="POST" action="" id="removeForm">
            <div class="form-group">
              <label for="email">User Email</label>
              <input type="email" id="email" name="email" required placeholder="user@example.com">
              <small style="display:block; margin-top:4px; color:#666; font-size:12px;">Enter the user's email address</small>
            </div>
            <button type="submit" class="add-user-btn">Remove User</button>
          </form>
        </div>

        <script>
          (function(){
            var form = document.getElementById('removeForm');
            var emailInput = document.getElementById('email');
            form.addEventListener('submit', function(e){
              var emailVal = emailInput.value.trim();
              if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
                e.preventDefault();
                alert('Please enter a valid email address.');
                emailInput.focus();
              }
            });
          })();
        </script>
<?php
portal_end();
