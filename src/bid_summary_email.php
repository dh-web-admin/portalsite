<?php
/**
 * The daily bid summary email: subject, HTML and plain text.
 * Data comes from bid_summary_upcoming() (src/bid_summary.php).
 * Same look as before; it now lists every bid due today and tomorrow,
 * where it used to show only the first of each.
 */

require_once __DIR__ . '/bid_summary.php';

const BID_SUMMARY_EMAIL_SUBJECT = 'Daily Bid Summary — 6 Day Outlook';

function bid_summary_email_esc($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** One bid in a "Due Today" / "Due Tomorrow" box. */
function bid_summary_email_bid_html(array $b): string
{
    $html  = "<div style='margin-top:10px;'>";
    $html .= "<div style='font-size:16px;color:#0b1726;font-weight:600;'>" . bid_summary_email_esc($b['project'] !== '' ? $b['project'] : '-') . "</div>";
    $html .= "<div style='color:#475569;margin-top:6px;line-height:1.45;'>";
    if ($b['address'] !== '') $html .= "<div><strong>Address:</strong> " . bid_summary_email_esc($b['address']) . "</div>";
    if ($b['gc'] !== '')      $html .= "<div><strong>General Contractor:</strong> " . bid_summary_email_esc($b['gc']) . "</div>";
    $html .= "</div></div>";
    return $html;
}

/** A coloured box for one day; $style = [background, border, title colour]. */
function bid_summary_email_day_html(string $title, array $bids, array $style, string $none): string
{
    [$bg, $border, $titleColor] = $style;
    if (!$bids) {
        return "<div style='background:{$bg};border-left:4px solid {$border};padding:14px;border-radius:8px;margin-bottom:14px;color:#475569;'>" . bid_summary_email_esc($none) . "</div>";
    }
    $count = count($bids) > 1 ? ' (' . count($bids) . ')' : '';
    $html  = "<div style='background:{$bg};border-left:4px solid {$border};padding:12px 14px;border-radius:8px;margin-bottom:14px;'>";
    $html .= "<div style='font-size:14px;color:{$titleColor};font-weight:600;'>" . bid_summary_email_esc($title . $count) . "</div>";
    foreach ($bids as $i => $b) {
        if ($i > 0) $html .= "<div style='border-top:1px solid rgba(15,23,42,0.08);margin-top:10px;'></div>";
        $html .= bid_summary_email_bid_html($b);
    }
    $html .= "</div>";
    return $html;
}

function bid_summary_email_html(string $name, array $up): string
{
    $html  = "<div style='font-family: Arial, sans-serif; max-width:700px; color:#0f172a; border:1px solid #eef2f6; border-radius:8px; overflow:hidden;'>";
    $html .= "<div style='background:#0b76ef;color:#fff;padding:16px 20px;'><h2 style='margin:0;font-size:20px;'>Daily Bid Summary</h2></div>";
    $html .= "<div style='padding:16px;background:#fff;'>";
    $html .= "<div style='font-size:15px;margin-bottom:6px;'>Good morning " . bid_summary_email_esc($name) . ",</div>";
    $html .= "<div style='font-size:15px;margin-bottom:16px;color:#334155;'>Here is your daily bids summary</div>";

    $html .= bid_summary_email_day_html('Due Today', $up['today'], ['#f1f8ff', '#0b76ef', '#0b1726'], 'No bids due today');
    $html .= bid_summary_email_day_html('Due Tomorrow', $up['tomorrow'], ['#fff7ed', '#ff9800', '#b45309'], 'No bids due tomorrow');

    $html .= "<div style='background:#eef2ff;border-left:4px solid #3b82f6;padding:14px;border-radius:8px;margin-top:8px;color:#0f172a;'>";
    $html .= "<div style='font-weight:600;margin-bottom:8px;'>More updates</div>";
    if ($up['later']) {
        $html .= "<ul style='padding-left:20px;margin:0;color:#334155;line-height:1.8;'>";
        foreach ($up['later'] as $b) {
            $line = bid_summary_day_label($b['bid_date']) . ' - ' . ($b['project'] !== '' ? $b['project'] : '-');
            if ($b['address'] !== '') $line .= ' - ' . $b['address'];
            $html .= "<li style='margin-bottom:6px;'>" . bid_summary_email_esc($line) . "</li>";
        }
        $html .= "</ul>";
    } else {
        $html .= "<div style='color:#475569;'>No bids due this week</div>";
    }
    $html .= "</div>";

    $html .= "<hr style='margin:16px 0;border:none;border-top:1px solid #eef2f6' />";
    $html .= "<div style='font-size:13px;color:#6b7280;'>Want fewer emails? Open the Bid Tracking bell icon → Email Notifications to turn off daily or project-win notifications.</div>";
    $html .= "</div></div>";
    return $html;
}

function bid_summary_email_text(string $name, array $up): string
{
    $text = "Daily Bid Summary\n\nGood morning " . $name . ",\n\nHere is your daily bids summary\n\n";
    foreach (['today' => ['DUE TODAY', 'No bids due today'], 'tomorrow' => ['DUE TOMORROW', 'No bids due tomorrow']] as $key => [$title, $none]) {
        if (!$up[$key]) { $text .= $none . "\n\n"; continue; }
        $text .= $title . "\n";
        foreach ($up[$key] as $b) {
            $text .= "- " . $b['project'] . "\n";
            if ($b['address'] !== '') $text .= "  Address: " . $b['address'] . "\n";
            if ($b['gc'] !== '')      $text .= "  GC: " . $b['gc'] . "\n";
        }
        $text .= "\n";
    }
    $text .= "MORE UPDATES\n";
    if ($up['later']) {
        foreach ($up['later'] as $b) $text .= "- " . bid_summary_day_label($b['bid_date']) . " — " . $b['project'] . "\n";
    } else {
        $text .= "No bids due this week\n";
    }
    $text .= "\nWant fewer emails? Open the Bid Tracking bell icon → Email Notifications to change your preferences.\n";
    return $text;
}
