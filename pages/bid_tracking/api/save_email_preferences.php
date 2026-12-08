<?php
/**
 * Saves the signed-in user's bid email settings and emails a confirmation.
 *
 * Turning emails off keeps a row with everything set to 0: the code that sends
 * them treats a missing row as "send".
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once PORTAL_ROOT . '/src/mail.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$email = current_email();
if ($email === null) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

$optedIn = (int)($_POST['opted_in'] ?? 1) ? 1 : 0;
$daily   = ($optedIn && (int)($_POST['daily_opted'] ?? 1)) ? 1 : 0;
$win     = ($optedIn && (int)($_POST['win_opted'] ?? 1)) ? 1 : 0;

try {
    // preferred_days is the old column name; it now holds these two switches.
    $prefs = json_encode(['daily_opted' => $daily, 'win_opted' => $win]);
    $conn = db();
    $conn->begin_transaction();
    $stmt = $conn->prepare('DELETE FROM bids_email WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt = $conn->prepare('INSERT INTO bids_email (email, opted_in, preferred_days) VALUES (?, ?, ?)');
    $stmt->bind_param('sis', $email, $optedIn, $prefs);
    $stmt->execute();
    $conn->commit();
} catch (Throwable $e) {
    error_log('save_email_preferences: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'DB error']);
    exit;
}

if ($optedIn) {
    $subject = 'Bid email notification settings updated';
    $lines = [
        'Your bid email settings have been updated.',
        'Daily bid updates: ' . ($daily ? 'on' : 'off'),
        'Project win notifications: ' . ($win ? 'on' : 'off'),
    ];
} else {
    $subject = 'Bid email notifications turned off';
    $lines = ['You have turned off bid email notifications.'];
}

$sent = null;
try {
    $sent = sendMail($email, $subject, implode("\n", $lines), '<p>' . implode('</p><p>', $lines) . '</p>');
} catch (Throwable $e) {
    $sent = ['error' => $e->getMessage()];
}
if (empty($sent['success'])) {
    error_log('save_email_preferences confirm failed: ' . json_encode($sent));
}

echo json_encode(['success' => true, 'email_sent' => !empty($sent['success'])]);
