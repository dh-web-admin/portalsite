<?php
require_once __DIR__ . '/../../src/bootstrap.php';

// Clear remember token from database if user is logged in
if (isset($_SESSION['email'])) {
    $stmt = $conn->prepare("UPDATE users SET remember_token = NULL, remember_token_expires = NULL WHERE email = ?");
    $stmt->bind_param("s", $_SESSION['email']);
    $stmt->execute();
    $stmt->close();
}

// Unset all session variables
$_SESSION = [];

// If session uses cookies, invalidate the cookie
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], isset($params['httponly']) ? $params['httponly'] : false
    );
}

// Clear remember me cookie
if (isset($_COOKIE['remember_token'])) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    
    setcookie('remember_token', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

// Destroy the session
session_destroy();

portal_start(__DIR__, [
    'title'  => 'Logged Out',
    'layout' => 'blank',
]);
?>
    <div class="logout-container">
        <div class="checkmark">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z"/>
            </svg>
        </div>
        <h1>You Are Now Logged Out</h1>
        <p>You have been successfully logged out.</p>
        <div class="button-group">
            <a href="<?php echo htmlspecialchars(base_url('/auth/login/view.php')); ?>" class="btn btn-primary">
                Return to Login Page
            </a>
            <a href="https://darkhorsestabilization.com/" class="btn btn-secondary">
                Visit Dark Horse Stabilization
            </a>
        </div>
    </div>
<?php
portal_end();
