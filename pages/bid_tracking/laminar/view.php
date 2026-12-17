<?php
/**
 * Bid Tracking, Laminar version. Served by bootstrap.php to people on the
 * Laminar theme (src/theme.php); while LAMINAR_PAGES is 'preview', only to
 * developers. ?view=classic opens the classic page for a visit.
 * Same workflow and data as the classic page
 * (pages/bid_tracking/view.php), which is untouched; saves go through the
 * same API endpoints in ../api/.
 *
 * Everything is sent once as data and drawn by script.js: a pipeline of
 * status tabs, a lean table grouped by status, and a side panel for one bid.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../../../src/bid_gc.php';
bid_gc_ensure_schema($conn);

$canEdit = function_exists('can_edit_page') ? can_edit_page('bid_tracking') : false;

$bids = [];
$gcsByProject = [];
// Same list as the real page's edit window ("Other" lets people type one).
$reasons = [
    'CANCELLED STABILIZATION', 'CONTRACTOR WAS HIGH', "DON'T KNOW GC", 'HIGH',
    'DID NOT BID', 'DID NOT BID (UNION)', 'PROJECT DIDNOT GO', 'DID IT THEMSELVES',
    'GOING TO REBID', 'NOTHING TO BID',
];
$loadError = null;

/** Project numbers match with spaces and leading zeros ignored, as on the real page. */
function bts_project_key($v): string
{
    $k = strtolower(trim((string)$v));
    $t = ltrim($k, '0');
    return $t === '' ? ($k === '' ? '' : '0') : $t;
}

try {
    $res = $conn->query('SELECT * FROM bids ORDER BY bid_id DESC');
    foreach ($res->fetch_all(MYSQLI_ASSOC) as $b) {
        unset($b['created_at'], $b['updated_at']);
        $bids[] = $b;
    }

    // Column names in general_contractor are mixed case (dhss_Project_NUmber...);
    // hand the script lower-case keys, the names the API endpoints use.
    $res = $conn->query('SELECT * FROM general_contractor ORDER BY IFNULL(winner,0) DESC, id ASC');
    foreach (bid_gc_rows_out($res->fetch_all(MYSQLI_ASSOC)) as $g) {
        $g = array_change_key_case($g, CASE_LOWER);
        unset($g['created_at']);
        $key = bts_project_key($g['dhss_project_number'] ?? '');
        if ($key === '') continue;
        $gcsByProject[$key][] = $g;
    }
} catch (Throwable $e) {
    error_log('bid tracking laminar: ' . $e->getMessage());
    $loadError = 'Bids could not be loaded.';
}

portal_start(__DIR__, [
    'title'     => 'Bid Tracking',
    // The shared person/company field for the GC forms.
    'css'       => ['/assets/css/contact-field.css'],
    'js'        => ['/assets/js/contact-field.js'],
    'page_data' => [
        'bids'      => $bids,
        'gcs'       => (object)$gcsByProject,
        'reasons'   => $reasons,
        'canEdit'   => (bool)$canEdit,
        'api'       => base_url('/pages/bid_tracking/api/'),
        'classic'   => base_url('/pages/bid_tracking/view.php?view=classic'),
        'today'     => (new DateTimeImmutable('today', new DateTimeZone('America/New_York')))->format('Y-m-d'),
    ],
]);
?>
<div class="bts" id="bts">
  <header class="bts-top">
    <div class="bts-title">
      <h1>Bid Tracking</h1>
<?php if (theme_laminar_is_preview()): ?>
      <span class="bts-badge" title="Only developers see the Laminar version until it is released">Preview</span>
<?php endif; ?>
      <a class="bts-classic" href="<?= htmlspecialchars(base_url('/pages/bid_tracking/view.php?view=classic'), ENT_QUOTES, 'UTF-8') ?>">Classic view</a>
    </div>
    <div class="bts-actions">
      <!-- The signed-in person's own bid emails (same settings as the classic page's bell). -->
      <div class="bts-menu" id="btsEmailMenu">
        <button type="button" class="bts-btn" id="btsEmailBtn" aria-haspopup="true" aria-expanded="false"><?= portal_icon('bell', 'bts-ico') ?>Emails</button>
        <div class="bts-menu-pop bts-email-pop" id="btsEmailPop" hidden>
          <h4>Bid emails to you</h4>
          <label><input type="checkbox" id="btsEmailDaily"><span><strong>Daily bid update</strong><small>Every day: the bids coming up in the next 6 days.</small></span></label>
          <label><input type="checkbox" id="btsEmailWin"><span><strong>Project wins</strong><small>When a bid is marked Won.</small></span></label>
          <p class="bts-email-note" id="btsEmailNote" role="status"></p>
          <div class="bts-row-end">
            <button type="button" class="bts-btn bts-btn-sm" id="btsEmailCancel">Cancel</button>
            <button type="button" class="bts-btn bts-btn-sm bts-btn-primary" id="btsEmailSave">Save</button>
          </div>
        </div>
      </div>
      <div class="bts-menu" id="btsColumnsMenu">
        <button type="button" class="bts-btn" id="btsColumnsBtn" aria-haspopup="true" aria-expanded="false"><?= portal_icon('columns-3', 'bts-ico') ?>Columns</button>
        <div class="bts-menu-pop" id="btsColumnsPop" hidden></div>
      </div>
      <button type="button" class="bts-btn" id="btsPrint"><?= portal_icon('printer', 'bts-ico') ?>Print</button>
      <?php if ($canEdit): ?>
      <button type="button" class="bts-btn bts-btn-primary" id="btsNew"><?= portal_icon('plus', 'bts-ico') ?>New bid</button>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($loadError): ?>
  <div class="bts-error" role="alert"><?= htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>


  <section class="bts-filters" aria-label="Filters">
    <nav class="bts-tabs" id="btsTabs" aria-label="Status"></nav>
    <div class="bts-filter-row">
      <div class="bts-years" id="btsYears" role="group" aria-label="Year"></div>
      <label class="bts-search">
        <?= portal_icon('search', 'bts-ico') ?>
        <input type="search" id="btsSearch" placeholder="Search name, number, city, GC…  ( / )" autocomplete="off">
      </label>
      <label class="bts-sort">Sort
        <select id="btsSort">
          <option value="grouped">By status</option>
          <option value="date_asc">Bid date, soonest first</option>
          <option value="date_desc">Bid date, latest first</option>
          <option value="num_desc">Project number, newest first</option>
          <option value="name_asc">Project name, A to Z</option>
        </select>
      </label>
    </div>
  </section>

  <section class="bts-table-wrap" aria-label="Bids">
    <table class="bts-table" id="btsTable">
      <thead><tr id="btsHead"></tr></thead>
      <tbody id="btsBody"></tbody>
    </table>
    <p class="bts-empty" id="btsEmpty" hidden>No bids match these filters.</p>
  </section>
  <footer class="bts-foot" id="btsFoot"></footer>
</div>

<!-- Side panel: one bid (view, edit, or new) -->
<div class="bts-scrim" id="btsScrim" hidden></div>
<aside class="bts-panel" id="btsPanel" aria-hidden="true" aria-labelledby="btsPanelTitle" role="dialog">
  <header class="bts-panel-head">
    <div>
      <div class="bts-panel-kicker" id="btsPanelKicker"></div>
      <h2 id="btsPanelTitle"></h2>
    </div>
    <button type="button" class="bts-icon-btn" id="btsPanelClose" aria-label="Close"><?= portal_icon('x', 'bts-ico') ?></button>
  </header>
  <div class="bts-panel-body" id="btsPanelBody"></div>
  <footer class="bts-panel-foot" id="btsPanelFoot"></footer>
</aside>

<div class="bts-toast" id="btsToast" role="status" aria-live="polite" hidden></div>
<?php portal_end(); ?>
