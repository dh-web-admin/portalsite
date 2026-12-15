<?php
// Command line only (Railway cron): never run from a web request.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/mail.php';
if (!defined('IS_API')) define('IS_API', true); // stops permissions.php printing HTML
require_once __DIR__ . '/../src/permissions.php';
require_once __DIR__ . '/../src/bid_summary_email.php';

// Run by cron (no login): emails everyone who can open Bid Tracking and hasn't
// turned daily updates off a summary of bids due today through the next 5 days.
// The bids come from bid_summary_upcoming() (src/bid_summary.php), the same
// list the dashboard's Bid Summary shows.

try {
    // Everyone with an email who can open Bid Tracking
    $usersRes = $conn->query("SELECT id, email, name, role FROM users WHERE email IS NOT NULL AND email != ''"
        // Dummy (test) accounts have made-up addresses: never email them
        . " AND email NOT LIKE '%@dummy.invalid' AND email NOT LIKE '%@dummy.com'");
    $users = [];
    if ($usersRes) {
        while ($u = $usersRes->fetch_assoc()) {
            if (user_can_access($u['email'], (string)$u['role'], 'bid_tracking')) $users[] = $u;
        }
    }

    $upcoming = bid_summary_upcoming($conn);

    // For each user, check daily_opted and send email
    foreach ($users as $u) {
        $to = $u['email'];
        $name = !empty($u['name']) ? $u['name'] : 'user';

        // load preference
        $daily_opted = 1;
        try {
            $pstmt = $conn->prepare('SELECT preferred_days FROM bids_email WHERE email = ? LIMIT 1');
            if ($pstmt) {
                $pstmt->bind_param('s', $to);
                $pstmt->execute();
                $pres = $pstmt->get_result();
                $prow = $pres ? $pres->fetch_assoc() : null;
                $pstmt->close();
                if ($prow && isset($prow['preferred_days'])) {
                    $pd = $prow['preferred_days'];
                    $decoded = json_decode($pd, true);
                    if (is_array($decoded) && isset($decoded['daily_opted'])) {
                        $daily_opted = intval($decoded['daily_opted']) ? 1 : 0;
                    } else {
                        $daily_opted = 1; // default
                    }
                }
            }
        } catch (Throwable $e) {
            $daily_opted = 1;
        }

        if (!$daily_opted) continue;

        $html = bid_summary_email_html($name, $upcoming);
        $text = bid_summary_email_text($name, $upcoming);

        // Send
        try {
            $res = sendMail($to, BID_SUMMARY_EMAIL_SUBJECT, $text, $html);
            error_log("daily bid email: sent to $to result: " . json_encode($res));
        } catch (Throwable $e) {
            error_log("daily bid email: failed for $to: " . $e->getMessage());
        }

    }

    echo json_encode(['success'=>true]);
    exit();

} catch (Throwable $e) {
    error_log('daily bid email: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success'=>false,'error'=>$e->getMessage()]);
    exit();
}
