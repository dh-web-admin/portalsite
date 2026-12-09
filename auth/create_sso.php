<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../partials/url.php';

// Short-lived SSO token lifetime in seconds
$DEFAULT_TTL = 120; // 2 minutes

// Only the Shop app or a same-site path is allowed; anything else would be an open redirect.
$shopOrigin = 'https://shop-production-ce5b.up.railway.app';
$redirect = $_GET['redirect'] ?? '/shop';
if (!is_string($redirect) || ($redirect !== $shopOrigin && strpos($redirect, $shopOrigin . '/') !== 0)) {
    $redirect = is_safe_local_redirect($redirect) ?? '/shop';
}

// If there's a configured SHOP_SSO_URL, use that as the destination base
$shop_sso_url = getenv('SHOP_SSO_URL') ?: null;

// If user is not logged in, just redirect to the shop target (no SSO)
if (empty($_SESSION['user_id']) || !is_numeric($_SESSION['user_id'])) {
    header('Location: ' . $redirect);
    exit();
}

$user_id = (int) $_SESSION['user_id'];

// Ensure we have a token secret for hashing
$token_secret = getenv('SSO_TOKEN_SECRET') ?: '';
if (empty($token_secret)) {
    error_log('Warning: SSO_TOKEN_SECRET not configured; tokens will be hashed without server secret.');
}

try {
    $token = bin2hex(random_bytes(32));
} catch (Exception $e) {
    // Fallback - should not happen on modern PHP
    $token = bin2hex(openssl_random_pseudo_bytes(32));
}

$token_hash = hash_hmac('sha256', $token, $token_secret);
$expires = time() + $DEFAULT_TTL;

// Store token hash. If that fails, still open the shop, just without the
// automatic sign-in.
$stored = false;
try {
    // Used and expired tokens are never needed again.
    $now = time();
    $stmt = $conn->prepare('DELETE FROM sso_tokens WHERE used = 1 OR expires_at < ?');
    $stmt->bind_param('i', $now);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('INSERT INTO sso_tokens (user_id, token_hash, expires_at, used) VALUES (?, ?, ?, 0)');
    $stmt->bind_param('isi', $user_id, $token_hash, $expires);
    $stored = $stmt->execute();
    $stmt->close();
} catch (Throwable $e) {
    error_log('create_sso: could not store token: ' . $e->getMessage());
}

// Build final redirect URL
if ($shop_sso_url && $stored) {
    // Append token and original redirect
    $sep = (strpos($shop_sso_url, '?') === false) ? '?' : '&';
    $final = $shop_sso_url . $sep . 'sso_token=' . urlencode($token) . '&redirect=' . urlencode($redirect);
} else {
    // No SSO target configured; send user to redirect directly
    $final = $redirect;
}

header('Location: ' . $final);
exit();

?>
