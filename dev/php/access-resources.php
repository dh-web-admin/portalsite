<?php require_once __DIR__ . '/auth_check.php'; ?>
<?php require_once __DIR__ . '/../../src/url.php'; ?>
<?php
/**
 * An access request, opened from the "Review request" link in the email
 * dev/api/request_github_access.php sends to developers.
 *
 * Nothing here grants access by itself: it's a checklist with direct links
 * to the GitHub and Railway pages where a developer adds the person by hand,
 * then a link to email them back. (Granting automatically would need admin
 * GitHub and Railway tokens on the live site.)
 */
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$requester_email = trim((string)($_GET['requester_email'] ?? ''));
$requester_name  = trim((string)($_GET['requester_name'] ?? ''));
$github_username = trim((string)($_GET['github_username'] ?? ''));
$railway_email   = trim((string)($_GET['railway_email'] ?? ''));
$who = $requester_name !== '' ? $requester_name : $requester_email;

$githubUrl = 'https://github.com/dh-web-admin/portalsite/settings/access';
// Railway sets RAILWAY_PROJECT_ID on the live site; locally, open the dashboard.
$railwayProject = getenv('RAILWAY_PROJECT_ID') ?: '';
$railwayUrl = $railwayProject !== ''
    ? 'https://railway.com/project/' . rawurlencode($railwayProject) . '/settings'
    : 'https://railway.com/dashboard';

$done = [];
if ($github_username !== '') $done[] = 'GitHub (' . $github_username . ')';
if ($railway_email !== '')   $done[] = 'Railway (' . $railway_email . ')';
$mailto = 'mailto:' . rawurlencode($requester_email)
    . '?subject=' . rawurlencode('Your portal developer access')
    . '&body=' . rawurlencode("Hi " . ($requester_name !== '' ? $requester_name : 'there') . ",\n\n"
        . "You've been given access to " . implode(' and ', $done ?: ['the project']) . ". "
        . "Check your email for the invitations and accept them to get started.\n");
// Ticks are remembered in this browser per request.
$storeKey = 'accessReq:' . md5($requester_email . '|' . $github_username . '|' . $railway_email);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Access request</title>
    <link rel="stylesheet" href="../styles/access-resources.css?v=<?php echo filemtime(__DIR__ . '/../styles/access-resources.css'); ?>" />
</head>
<body>
    <div class="card">
        <h2>Access request</h2>
        <?php if ($who === ''): ?>
        <p class="muted">This link has no request details. Open it from the access request email.</p>
        <?php else: ?>
        <p><strong><?= $e($who) ?></strong><?php if ($requester_name !== '' && $requester_email !== ''): ?> (<?= $e($requester_email) ?>)<?php endif; ?> asked for developer access.</p>
        <p class="muted">Nothing is granted automatically. Do each step below, then tick it off.</p>

        <ol class="steps" data-store="<?= $e($storeKey) ?>">
            <?php if ($github_username !== ''): ?>
            <li>
                <label><input type="checkbox" data-step="github"> <span>Add <code><?= $e($github_username) ?></code> on GitHub</span></label>
                <p>Open the repository's access page, choose <em>Add people</em>, and paste the username.</p>
                <div class="step-actions">
                    <a class="btn" href="<?= $e($githubUrl) ?>" target="_blank" rel="noopener">Open GitHub access</a>
                    <button type="button" class="btn btn-ghost" data-copy="<?= $e($github_username) ?>">Copy username</button>
                </div>
            </li>
            <?php endif; ?>
            <?php if ($railway_email !== ''): ?>
            <li>
                <label><input type="checkbox" data-step="railway"> <span>Invite <code><?= $e($railway_email) ?></code> on Railway</span></label>
                <p>Open the project settings, go to <em>Members</em>, and invite the email.</p>
                <div class="step-actions">
                    <a class="btn" href="<?= $e($railwayUrl) ?>" target="_blank" rel="noopener">Open Railway</a>
                    <button type="button" class="btn btn-ghost" data-copy="<?= $e($railway_email) ?>">Copy email</button>
                </div>
            </li>
            <?php endif; ?>
            <?php if ($requester_email !== ''): ?>
            <li>
                <label><input type="checkbox" data-step="reply"> <span>Let <?= $e($requester_name !== '' ? $requester_name : $requester_email) ?> know</span></label>
                <p>Opens an email to them saying the invitations are on the way.</p>
                <div class="step-actions">
                    <a class="btn" href="<?= $e($mailto) ?>">Write email</a>
                </div>
            </li>
            <?php endif; ?>
        </ol>
        <?php endif; ?>
        <p class="back"><a href="index.php">← Dev Dashboard</a></p>
    </div>
    <script>
    (function () {
        var list = document.querySelector('.steps');
        if (list) {
            var key = list.getAttribute('data-store'), saved = {};
            try { saved = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) {}
            list.querySelectorAll('input[data-step]').forEach(function (box) {
                var li = box.closest('li');
                box.checked = !!saved[box.getAttribute('data-step')];
                li.classList.toggle('is-done', box.checked);
                box.addEventListener('change', function () {
                    saved[box.getAttribute('data-step')] = box.checked;
                    li.classList.toggle('is-done', box.checked);
                    try { localStorage.setItem(key, JSON.stringify(saved)); } catch (e) {}
                });
            });
        }
        document.querySelectorAll('[data-copy]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var label = btn.textContent;
                navigator.clipboard.writeText(btn.getAttribute('data-copy')).then(function () {
                    btn.textContent = 'Copied';
                    setTimeout(function () { btn.textContent = label; }, 1400);
                });
            });
        });
    })();
    </script>
</body>
</html>
