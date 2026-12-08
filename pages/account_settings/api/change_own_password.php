<?php
/**
 * Changes the signed-in user's own password. Replies with JSON.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

/** End the request with a JSON reply. */
function reply(array $data): void
{
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function fail(string $error): void
{
    reply(['success' => false, 'error' => $error]);
}

$email = current_email();
if ($email === null) fail('Not authenticated');

$current = (string)($_POST['current_password'] ?? '');
$new     = (string)($_POST['new_password'] ?? '');
$confirm = (string)($_POST['confirm_password'] ?? '');

// Keep these rules in step with clientValidate() in ../script.js.
if ($current === '' || $new === '' || $confirm === '') fail('All fields are required');
if ($new !== $confirm) fail('New passwords do not match');
if (strlen($new) < 8) fail('Password must be at least 8 characters');
if (!preg_match('/[0-9]/', $new)) fail('Password must contain at least one number');
if (!preg_match('/[A-Z]/', $new)) fail('Password must contain at least one uppercase letter');
if (strpbrk($new, '!@#$%^&*()_+-=[]{};:\'"\\|,.<>/?') === false) {
    fail('Password must contain at least one special character');
}

try {
    $user = db_row('SELECT password FROM users WHERE email = ? LIMIT 1', [$email]);
    if ($user === null) fail('User not found');
    if (!password_verify($current, $user['password'])) fail('Current password is incorrect');

    // Clearing the remember-me token stops other devices signing in with it.
    $hash = password_hash($new, PASSWORD_DEFAULT);
    $stmt = db()->prepare(
        'UPDATE users SET password = ?, remember_token = NULL, remember_token_expires = NULL WHERE email = ?'
    );
    $stmt->bind_param('ss', $hash, $email);
    if (!$stmt->execute()) fail('Failed to update password');
} catch (Throwable $e) {
    error_log('change_own_password: ' . $e->getMessage());
    fail('Failed to update password');
}

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
setcookie('remember_token', '', [
    'expires'  => time() - 3600,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

// script.js shows the message, then logs the user out.
reply(['success' => true, 'message' => 'Password updated successfully.']);
