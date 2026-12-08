<?php
/**
 * The signed-in user's bid email settings. Someone who has never saved any
 * gets the emails, so no row counts as everything on.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$email = current_email();
if ($email === null) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

try {
    $row = db_row('SELECT opted_in, preferred_days FROM bids_email WHERE email = ? LIMIT 1', [$email]);
} catch (Throwable $e) {
    error_log('get_email_preferences: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'DB error']);
    exit;
}

$optedIn = $row === null || (int)$row['opted_in'] === 1;
$prefs = json_decode((string)($row['preferred_days'] ?? ''), true);

echo json_encode([
    'success'     => true,
    'opted_in'    => $optedIn ? 1 : 0,
    'daily_opted' => (int)($prefs['daily_opted'] ?? 1),
    'win_opted'   => (int)($prefs['win_opted'] ?? 1),
]);
