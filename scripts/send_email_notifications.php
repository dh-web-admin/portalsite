<?php
// Command line only (Railway cron): never run from a web request.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

// scripts/send_email_notifications.php
// In use: a Railway cron job runs this to send the daily update emails.
// Nothing in the portal calls it, so don't remove it as unused.

require_once __DIR__ . '/../config/config.php'; // $conn (mysqli)

function logit($msg) {
    error_log('[bids email] ' . $msg);
}


// ----------------------------
// Mailer (Mailjet)
// ----------------------------

$mailerCandidates = [
    __DIR__ . '/../src/mail.php'
];


$mailerPath = null;

foreach ($mailerCandidates as $cand) {

    if (file_exists($cand)) {
        $mailerPath = $cand;
        break;
    }

}


if (!$mailerPath) {

    logit(
        'Cron error: Mailer helper not found. Checked: '
        . implode(', ', $mailerCandidates)
    );

    throw new RuntimeException(
        'Mailer helper missing'
    );
}


require_once $mailerPath;



/**
 * Normalize mail function
 * Expected:
 * sendMail($to, $subject, $text, $html)
 */

if (!function_exists('sendMail')) {


    if (function_exists('send_mailjet')) {


        function sendMail($to, $subject, $text, $html)
        {
            return send_mailjet(
                $to,
                $subject,
                $text,
                $html
            );
        }


    } elseif (function_exists('sendMailjet')) {


        function sendMail($to, $subject, $text, $html)
        {
            return sendMailjet(
                $to,
                $subject,
                $text,
                $html
            );
        }


    } elseif (function_exists('send_email')) {


        function sendMail($to, $subject, $text, $html)
        {
            return send_email(
                $to,
                $subject,
                $text,
                $html
            );
        }


    } else {


        logit(
            'Cron error: No recognized mail function found. '
            . 'Expected sendMail/send_mailjet/sendMailjet/send_email'
        );


        throw new RuntimeException(
            'No mail sending function available'
        );

    }

}


// ----------------------------
// Replacement Daily Summary Script
// ----------------------------

$new = __DIR__ . '/../api/send_daily_bid_summaries.php';


if (file_exists($new)) {

    logit(
        'Starting daily bid summary sender: ' . $new
    );

    require_once $new;

    logit(
        'Daily bid summary sender completed'
    );

    return;

}



// Fallback if missing

logit(
    'ERROR: Replacement daily summary script missing'
);


http_response_code(500);


echo json_encode([
    'success' => false,
    'error' => 'Replacement daily summary script not found'
]);


exit(1);