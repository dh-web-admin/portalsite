<?php
/**
 * "Login as": signs the developer in as a dummy account and opens the
 * dashboard that role lands on. "Back to my account" in the header returns.
 * A form POST, so the browser follows the redirect.
 */
require_once __DIR__ . '/../php/auth_check.php';
require_once __DIR__ . '/../../src/url.php';
require_once __DIR__ . '/../../src/dummy_accounts.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('/dev/php/dummyaccounts.php'));
    exit;
}
if (!empty($isProduction)) {
    http_response_code(403);
    exit('Dummy accounts can only be used on the local copy.');
}

$dummy = dummy_get($conn, (int)($_POST['id'] ?? 0));
if (!$dummy) {
    header('Location: ' . base_url('/dev/php/dummyaccounts.php?missing=1'));
    exit;
}

$stmt = $conn->prepare('SELECT id, name, email FROM users WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $_SESSION['email']);
$stmt->execute();
$developer = $stmt->get_result()->fetch_assoc();

impersonation_start($developer, $dummy);
@session_write_close();

// Where this role lands after a normal sign-in
header('Location: ' . base_url($dummy['role'] === 'developer' ? '/dev/php/index.php' : '/pages/dashboard/view.php'));
exit;
