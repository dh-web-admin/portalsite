<?php
/**
 * Dashboard — the page everyone lands on after login. Two views, picked per
 * person on Account Settings: Laminar (a searchable list of the pages this
 * user can open, and a notification panel on the right) and Original (the
 * earlier grid of tiles).
 */
require_once __DIR__ . '/../../src/bootstrap.php';

$role = current_role() ?? 'laborer';

// Tiles come from the shared manifest (config/pages.php); can_access() decides
// which of them this user sees.
$pagesManifest = require PORTAL_ROOT . '/config/pages.php';

// access_gate.php sends people here when they open a page they can't use.
// Read once, so a refresh doesn't repeat the message.
$deniedKey = $_SESSION['access_denied_page'] ?? null;
unset($_SESSION['access_denied_page']);
$deniedLabel = $deniedKey !== null ? ($pagesManifest[$deniedKey]['label'] ?? 'that page') : null;

// Each person picks their dashboard on Account Settings: Original (the tile
// grid, the default) or Laminar (this page's list and notifications).
require_once PORTAL_ROOT . '/src/dashboard_view.php';
$dashboardView = dashboard_view_current(db());

if ($dashboardView === 'original') {
    portal_start(__DIR__, ['title' => 'Dark horse Dashboard', 'main_class' => 'dash-view-original']);
    if ($deniedLabel !== null) {
        echo '<div class="access-denied" role="alert">You don\'t have access to ' . htmlspecialchars($deniedLabel, ENT_QUOTES, 'UTF-8') . '. Ask an admin if you need it.</div>';
    }
    echo '<div class="tiles">';
    foreach ($pagesManifest as $page => $def) {
        if (empty($def['tile']) || !can_access((string)$role, (string)$page)) continue;
        // for_sale is a redirect stub with no view.php of its own.
        $entryFile = $page === 'for_sale' ? 'index.php' : 'view.php';
        echo '<a href="' . htmlspecialchars(base_url('/pages/' . $page . '/' . $entryFile), ENT_QUOTES, 'UTF-8') . '" class="tile">'
           . '<h2>' . htmlspecialchars($def['label'], ENT_QUOTES, 'UTF-8') . '</h2></a>';
    }
    echo '</div>';
    portal_end();
    return;
}

// Notification panel on the right. Each section belongs to a page and is only
// shown to people who can open that page. Sections without content yet show
// their placeholder line.
$panelSections = [
    ['page' => 'bid_tracking', 'title' => 'Bid Summary',      'icon' => 'clipboard-list', 'empty' => 'Bids coming due will show here.'],
    ['page' => 'project_checklist', 'title' => 'Project Summary', 'icon' => 'clipboard-check', 'empty' => 'No project changes in the last 7 days.'],
    ['page' => 'equipments',   'title' => 'Equipment Status', 'icon' => 'tractor',        'empty' => 'No equipment changes or issues in the last 7 days.'],
];
$panelSections = array_values(array_filter(
    $panelSections,
    fn($sec) => can_access((string)$role, $sec['page'])
));

// Bid Summary: the same bids as the daily email, plus wins from the last week.
$bidSummary = null;
if (in_array('bid_tracking', array_column($panelSections, 'page'), true)) {
    require_once PORTAL_ROOT . '/src/bid_summary.php';
    try {
        $conn = db();
        $bidSummary = [
            'wins'     => bid_summary_recent_wins($conn),
            'upcoming' => bid_summary_upcoming($conn),
        ];
    } catch (Throwable $e) {
        error_log('dashboard bid summary: ' . $e->getMessage());
    }
}
$bidTrackingUrl = base_url('/pages/bid_tracking/view.php');

// Project Summary: what changed on the Project Checklist in the last week.
$projectSummary = null;
if (in_array('project_checklist', array_column($panelSections, 'page'), true)) {
    require_once PORTAL_ROOT . '/src/project_activity.php';
    try {
        $projectSummary = project_activity_recent(db());
    } catch (Throwable $e) {
        error_log('dashboard project summary: ' . $e->getMessage());
    }
}
$projectChecklistUrl = base_url('/pages/project_checklist/view.php');

// Equipment Status: colour changes (engine, oil, filters, warranty) and
// issues reported or fixed in the last week. Checking for colour changes here
// also catches the ones that happen over time (hours, warranty dates).
$equipmentSummary = null;
if (in_array('equipments', array_column($panelSections, 'page'), true)) {
    require_once PORTAL_ROOT . '/src/equipment_activity.php';
    // Checking for new colour changes is separate from reading the list, so a
    // problem with the check (logged) still leaves the list showing.
    $eqConn = db();
    try {
        equipment_activity_sync($eqConn);
    } catch (Throwable $e) {
        error_log('dashboard equipment status sync: ' . $e->getMessage());
    }
    try {
        $equipmentSummary = equipment_activity_recent($eqConn);
    } catch (Throwable $e) {
        error_log('dashboard equipment status: ' . $e->getMessage());
    }
}

/**
 * The sentence for an automatic status change, e.g. "Change oil on WT-2",
 * "Filter change due soon on T3", "Oil change recorded by Samip for WT-1".
 * Returns '' for changes not worth showing.
 */
function dashboard_equipment_sentence(array $it): string
{
    $eq = $it['number'];
    $thing = ['oil' => 'Oil', 'filters' => 'Filter'][$it['key']] ?? null;
    if ($it['key'] === 'warranty') {
        if ($it['new'] === 'expired') return "Warranty expired on $eq";
        if ($it['new'] === 'active' && $it['old'] === 'expired') return "Warranty renewed on $eq";
        return '';
    }
    if ($thing === null) return '';
    switch ($it['new']) {
        case 'red':    return 'Change ' . ($it['key'] === 'oil' ? 'oil' : 'filters') . " on $eq";
        case 'yellow': return "$thing change due soon on $eq";
        case 'green':
            if (!in_array($it['old'], ['yellow', 'red'], true)) return '';
            return "$thing change recorded" . ($it['by'] !== '' ? ' by ' . $it['by'] : '') . " for $eq";
    }
    return '';
}

/**
 * One line in Equipment Status. Status changes are a short sentence; issues
 * are "number | issue | reported by" (or "fixed by" once repaired), with how
 * long an open issue has been waiting on the right.
 */
function dashboard_equipment_item(array $it): string
{
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $sep = '<span class="eq-sep">|</span>';
    $when = '';
    if ($it['kind'] === 'status') {
        $text = dashboard_equipment_sentence($it);
        if ($text === '') return '';
        $href = base_url('/pages/equipments/sections/equipment.php?id=' . $it['id']);
        $tone = ['green' => 'good', 'active' => 'good', 'yellow' => 'warn', 'red' => 'bad', 'expired' => 'bad'][$it['new']] ?? 'none';
        $tip = $text;
        $html = $e($text);
    } else {
        $fixed = $it['kind'] === 'fixed';
        $href = base_url('/pages/equipments/sections/all_engine_reports.php?selected=' . $it['id']);
        $tone = $fixed ? 'good' : 'bad';
        $by = $it['by'] !== '' ? ($fixed ? 'fixed by ' : 'reported by ') . $it['by'] : ($fixed ? 'fixed' : '');
        $parts = array_values(array_filter([$it['number'], $it['issue'], $by], 'strlen'));
        $tip = implode(' | ', $parts);
        $html = '<strong>' . $e($it['number']) . '</strong>' . $sep . '<span data-full="' . $e($it['issue_full'] ?? $it['issue']) . '">' . $e($it['issue']) . '</span>' . ($by !== '' ? $sep . '<span class="ps-by">' . $e($by) . '</span>' : '');
        if (!$fixed && $it['age'] !== 'Today') $when = $it['age'];   // how long it has been open
    }
    $stale = !empty($it['stale']) ? ' eq-item--stale' : '';
    $out  = '<a class="bs-item eq-line eq-item--' . $e($tone) . $stale . '" href="' . $e($href) . '" title="' . $e($tip . ($when !== '' ? ' | open ' . $when : '')) . '">';
    $out .= '<span class="eq-text">' . $html . '</span>';
    if ($when !== '') $out .= '<span class="bs-item-when">' . $e($when) . '</span>';
    return $out . '</a>';
}

// Equipment Status lines, ready to print: [[day label, [line html, ...]], ...].
// Some status changes aren't worth a line, so days left empty are dropped.
$equipmentGroups = [];
foreach ($equipmentSummary ?? [] as $day) {
    $rows = array_values(array_filter(array_map('dashboard_equipment_item', $day['items']), 'strlen'));
    if ($rows) $equipmentGroups[] = [$day['label'], $rows];
}

/** One change in the Project Summary. */
function dashboard_project_item(array $it, string $href): string
{
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $kind = $it['kind'];
    $badge = '';
    $detail = '';
    switch ($kind) {
        case 'created':  $badge = 'New project'; break;
        case 'from_bid': $badge = 'New project'; $detail = 'from a won bid'; $kind = 'created'; break;
        case 'copied':   $badge = 'New project'; $detail = $it['old'] !== '' ? 'copied from ' . $it['old'] : 'copied'; $kind = 'created'; break;
        case 'renamed':  $badge = 'Renamed'; $detail = 'was ' . $it['old']; break;
        case 'deleted':  $badge = 'Deleted'; break;
        case 'status':
            $badge = $it['new'] === 'Ongoing' ? 'Reopened' : $it['new'];
            $kind = 'status-' . strtolower(preg_replace('/[^A-Za-z]/', '', $it['new']));
            break;
        case 'field':
            $fields = $it['fields'];
            if (count($fields) === 1) {
                $f = array_key_first($fields);
                $v = $fields[$f];
                $badge = 'Updated';
                $detail = $v !== '' ? $f . ': ' . $v : $f . ' cleared';
            } else {
                $names = array_keys($fields);
                $badge = count($names) . ' items updated';
                $shown = array_slice($names, 0, 3);
                $detail = implode(', ', $shown) . (count($names) > 3 ? ' and ' . (count($names) - 3) . ' more' : '');
            }
            break;
        default: $badge = ucfirst($kind);
    }
    $by = $it['user'] !== '' ? 'by ' . $it['user'] : '';
    $tip = $it['project'] . ' — ' . $badge . ($detail !== '' ? ' ' . $detail : '') . ($by !== '' ? ' · ' . $by : '');
    $html  = '<a class="bs-item ps-item ps-item--' . $e($kind) . '" href="' . $e($href) . '" title="' . $e($tip) . '">';
    $html .= '<span class="bs-item-name">' . $e($it['project']) . '</span>';
    $html .= '<span class="bs-item-when">' . $e($it['at']->format('g:i A')) . '</span>';
    $html .= '<span class="bs-item-meta"><span class="ps-badge">' . $e($badge) . '</span>';
    if ($detail !== '') $html .= ' ' . $e($detail);
    if ($by !== '') $html .= ' <span class="ps-by">· ' . $e($by) . '</span>';
    return $html . '</span></a>';
}

/** One bid line in the Bid Summary. */
function dashboard_bid_item(array $b, string $kind, string $href, string $when = ''): string
{
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $meta = array_values(array_filter([$b['place'], $b['gc']], 'strlen'));
    $name = $b['project'] !== '' ? $b['project'] : 'Untitled bid';
    // Opens this bid's edit window on the Bid Tracking page.
    if (!empty($b['bid_id'])) $href .= '?open_bid=' . (int)$b['bid_id'];
    $html  ='<a class="bs-item bs-item--' . $e($kind) . '" href="' . $e($href) . '" title="' . $e(implode(' · ', array_merge([$name], $meta))) . '">';
    $html .= '<span class="bs-item-name">' . $e($b['project'] !== '' ? $b['project'] : 'Untitled bid') . '</span>';
    if ($when !== '') $html .= '<span class="bs-item-when">' . $e($when) . '</span>';
    if ($meta) $html .= '<span class="bs-item-meta">' . $e(implode(' · ', $meta)) . '</span>';
    return $html . '</a>';
}

// Laminar lists each person's pages most-visited first (last 30 days);
// ties and never-visited pages keep the usual order.
require_once PORTAL_ROOT . '/src/page_visits.php';
$tileKeys = [];
foreach ($pagesManifest as $page => $def) {
    if (!empty($def['tile']) && can_access((string)$role, (string)$page)) $tileKeys[] = (string)$page;
}
$tileKeys = page_visits_sort($tileKeys, page_visits_counts(db(), (int)(current_user()['id'] ?? 0)));

portal_start(__DIR__, ['title' => 'Dark horse Dashboard', 'main_class' => 'dash-view-laminar']);
?>
<?php if ($deniedLabel !== null): ?>
                    <div class="access-denied" role="alert">You don't have access to <?= htmlspecialchars($deniedLabel, ENT_QUOTES, 'UTF-8') ?>. Ask an admin if you need it.</div>
<?php endif; ?>
                    <div class="dash-layout">
                    <div class="dash-grid">
                    <div class="dash-main">
                        <div class="dash-search-bar">
                        <div class="tile-search" role="search">
                            <label for="tileSearch" class="tile-search-label">Search pages</label>
                            <?= portal_icon('search', 'tile-search-icon') ?>
                            <input type="search" id="tileSearch" placeholder="Search pages…" autocomplete="off" spellcheck="false">
                            <button type="button" class="tile-search-clear" id="tileSearchClear" aria-label="Clear search" hidden><?= portal_icon('x', 'tile-search-clear-icon') ?></button>
                        </div>
                        </div>
                        <p class="tile-search-empty" id="tileSearchEmpty" role="status" hidden></p>
                        <nav class="tiles tiles--list" aria-label="Pages">
                        <?php foreach ($tileKeys as $page): $def = $pagesManifest[$page]; ?>
                            <?php
                                // Every page is view.php except for_sale, a pure
                                // redirect stub with no view of its own. Linking
                                // the real filename directly, rather than the
                                // bare directory, doesn't depend on .htaccess's
                                // DirectoryIndex override.
                                $entryFile = $page === 'for_sale' ? 'index.php' : 'view.php';
                            ?>
                            <a href="<?= htmlspecialchars(base_url('/pages/' . $page . '/' . $entryFile), ENT_QUOTES, 'UTF-8') ?>" class="tile" data-page="<?= htmlspecialchars((string)$page, ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars($def['label'] . ' ' . str_replace('_', ' ', $page), ENT_QUOTES, 'UTF-8') ?>">
                                <span class="tile-icon"><?= portal_icon((string)($def['icon'] ?? ''), 'tile-icon-svg') ?></span>
                                <h2><?= htmlspecialchars($def['label'], ENT_QUOTES, 'UTF-8') ?></h2>
                                <?= portal_icon('chevron-right', 'tile-arrow') ?>
                            </a>
                        <?php endforeach; ?>
                        </nav>
                    </div>
                    <?php if ($panelSections): ?>
                    <aside class="dash-panel" aria-label="Notifications">
                        <h2 class="dash-panel-title"><?= portal_icon('bell', 'dash-panel-title-icon') ?>Notifications</h2>
                        <?php foreach ($panelSections as $sec): ?>
                        <section class="dash-panel-section" data-section="<?= htmlspecialchars($sec['page'], ENT_QUOTES, 'UTF-8') ?>">
                            <header class="dash-panel-head">
                                <span class="dash-panel-icon"><?= portal_icon($sec['icon'], 'dash-panel-icon-svg') ?></span>
                                <h3><?= htmlspecialchars($sec['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <button type="button" class="dash-panel-more" data-view-all aria-haspopup="dialog">View all</button>
                            </header>
                            <div class="dash-panel-body">
                            <?php if ($sec['page'] === 'bid_tracking' && $bidSummary !== null): ?>
                                <?php
                                    $up = $bidSummary['upcoming'];
                                    $groups = [
                                        ['today',    'Due Today',        'No bids due today.'],
                                        ['tomorrow', 'Due Tomorrow',     'No bids due tomorrow.'],
                                        ['later',    'Later This Week',  'No other bids due this week.'],
                                    ];
                                ?>
                                <?php if ($bidSummary['wins']): ?>
                                <div class="bs-group">
                                    <h4 class="bs-group-title bs-group-title--won"><?= portal_icon('trophy', 'bs-group-icon') ?>Recent Wins</h4>
                                    <?php foreach ($bidSummary['wins'] as $b): ?>
                                    <?php $wonAt = $b['won_at'] ? (new DateTimeImmutable($b['won_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(BID_SUMMARY_TIMEZONE))->format('D, M j') : ''; ?>
                                    <?= dashboard_bid_item($b, 'won', $bidTrackingUrl, $wonAt !== '' ? 'Won ' . $wonAt : 'Won') ?>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                                <?php foreach ($groups as [$key, $title, $none]): ?>
                                <div class="bs-group">
                                    <h4 class="bs-group-title bs-group-title--<?= $key ?>"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?><?php if ($up[$key]): ?> <span class="bs-count"><?= count($up[$key]) ?></span><?php endif; ?></h4>
                                    <?php if ($up[$key]): ?>
                                        <?php foreach ($up[$key] as $b): ?>
                                        <?= dashboard_bid_item($b, $key, $bidTrackingUrl, $key === 'later' ? bid_summary_day_label($b['bid_date']) : '') ?>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                    <p class="bs-none"><?= htmlspecialchars($none, ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            <?php elseif ($sec['page'] === 'project_checklist' && $projectSummary): ?>
                                <?php foreach ($projectSummary as $day): ?>
                                <div class="bs-group">
                                    <h4 class="bs-group-title"><?= htmlspecialchars($day['label'], ENT_QUOTES, 'UTF-8') ?> <span class="bs-count"><?= count($day['items']) ?></span></h4>
                                    <?php foreach ($day['items'] as $it): ?>
                                    <?= dashboard_project_item($it, $projectChecklistUrl) ?>
                                    <?php endforeach; ?>
                                </div>
                                <?php endforeach; ?>
                            <?php elseif ($sec['page'] === 'equipments' && $equipmentGroups): ?>
                                <?php foreach ($equipmentGroups as [$label, $rows]): ?>
                                <div class="bs-group">
                                    <h4 class="bs-group-title"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?> <span class="bs-count"><?= count($rows) ?></span></h4>
                                    <?= implode("\n", $rows) ?>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="dash-panel-empty"><?= htmlspecialchars($sec['empty'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                            </div>
                        </section>
                        <?php endforeach; ?>
                    </aside>
                    <!-- "View all": the section's list in a bigger window (filled in by script.js) -->
                    <dialog class="dash-modal" id="dashModal" aria-labelledby="dashModalTitle">
                        <header class="dash-modal-head">
                            <span class="dash-modal-icon" id="dashModalIcon"></span>
                            <h2 id="dashModalTitle"></h2>
                            <button type="button" class="dash-modal-close" id="dashModalClose" aria-label="Close"><?= portal_icon('x', 'dash-modal-close-icon') ?></button>
                        </header>
                        <div class="dash-modal-body" id="dashModalBody"></div>
                    </dialog>
                    <?php endif; ?>
                    </div>
                    </div>
<?php
portal_end();
