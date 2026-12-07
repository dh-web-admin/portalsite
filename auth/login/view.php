<?php
require_once __DIR__ . '/../../src/bootstrap.php';

// If user is already authenticated, skip login page
if (isset($_SESSION['email']) && isset($_SESSION['name'])) {
  // Ensure role is available in session; fetch if missing
  if (!isset($_SESSION['role'])) {
    $email = $_SESSION['email'];
    if (isset($conn)) {
      if ($stmt = $conn->prepare("SELECT role FROM users WHERE email = ? LIMIT 1")) {
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $row = $result->fetch_assoc()) {
          $_SESSION['role'] = $row['role'];
        }
        $stmt->close();
      }
    }
  }

  // Already signed in (e.g. remember-me kicked in on the way here) — still
  // honour a pending destination before falling back to the dashboards.
  $intendedUrl = take_intended_url();
  if ($intendedUrl !== null) {
    header('Location: ' . $intendedUrl);
  } elseif (isset($_SESSION['role']) && $_SESSION['role'] === 'developer') {
    header('Location: ' . base_url('/dev/php/index.php'));
  } else {
    header('Location: ' . base_url('/pages/dashboard/view.php'));
  }
  exit();
}

// Only capture error + active form, do NOT wipe entire session (was causing logout-on-new-window)
$errors = [
  'login' => $_SESSION['login_error'] ?? ''
]; 
$active_form = $_SESSION['active_form'] ?? 'login';
// Clear transient error flags without destroying auth session data
unset($_SESSION['login_error'], $_SESSION['active_form']);
function showError($error){
  return !empty($error) ? "<p class='error-message'>$error</p>" : '';   
}
function isActiveForm($formName, $activeForm){
  return $formName === $activeForm ? 'active' : '';
}
portal_start(__DIR__, [
    'title'  => 'Login',
    'layout' => 'blank',
]);
?>
    <div class="login-container <?= isActiveForm('login', $active_form) ?>">
      <img src="<?= htmlspecialchars(base_url('/assets/images/logo.svg'), ENT_QUOTES, 'UTF-8') ?>" alt="Darkhorse Logo" class="logo" />
      <?= showError($errors['login']) ?>
      <h1>Login</h1>
      <form action="<?= htmlspecialchars(base_url('/auth/login_register.php'), ENT_QUOTES, 'UTF-8') ?>" method="post" class="login-form" id="loginForm">
        <label for="email">Email:</label>
        <input type="text" id="email" name="email" required />
        <label for="password">Password:</label>
        <div class="password-field">
          <input type="password" id="password" name="password" required />
          <button type="button" id="togglePassword" class="pw-toggle" aria-pressed="false" aria-controls="password" aria-label="Show password" title="Show password">Show</button>
        </div>
        <button type="submit" name="login">Login</button>
        <div style="margin-top: 15px; text-align: center; padding: 10px; background-color: #f0f4f8; border-radius: 6px;">
          <p style="margin: 0; color: #555; font-size: 14px;">
            Can't login? <a href="<?= htmlspecialchars(base_url('/auth/request_reset/view.php'), ENT_QUOTES, 'UTF-8') ?>" style="color: #4a5fcf; text-decoration: none; font-weight: 600;">Reset your password</a> or contact your administrator.
          </p>
        </div>
      </form>
    </div>
<?php
portal_end();
