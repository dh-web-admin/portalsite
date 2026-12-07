<?php
require_once __DIR__ . '/../../session_init.php';

if (empty($_SESSION['email'])) {
  require_once __DIR__ . '/../../partials/url.php';
  header('Location: ' . base_url('/auth/login/view.php'));
  exit();
}

$name = 'Employee';

$sessionName = trim((string)($_SESSION['name'] ?? ''));
$sessionFirst = trim((string)($_SESSION['first_name'] ?? ''));
$sessionLast = trim((string)($_SESSION['last_name'] ?? ''));

if ($sessionFirst !== '' || $sessionLast !== '') {
  $name = trim($sessionFirst . ' ' . $sessionLast);
} elseif ($sessionName !== '') {
  $name = $sessionName;
}

// If the session only has a first name, try to get full name from DB.
if (isset($_SESSION['email']) && $_SESSION['email'] && strpos($name, ' ') === false) {
  try {
    require_once __DIR__ . '/../../config/config.php';
    if (isset($conn) && $conn instanceof mysqli) {
      $email = (string)$_SESSION['email'];
      $sql = "SELECT COALESCE(first_name, '') AS first_name, COALESCE(last_name, '') AS last_name, COALESCE(name, '') AS name FROM users WHERE email = ? LIMIT 1";
      $stmt = $conn->prepare($sql);
      if ($stmt) {
        $stmt->bind_param('s', $email);
        if ($stmt->execute()) {
          $res = $stmt->get_result();
          if ($res && $row = $res->fetch_assoc()) {
            $dbFirst = trim((string)($row['first_name'] ?? ''));
            $dbLast = trim((string)($row['last_name'] ?? ''));
            $dbName = trim((string)($row['name'] ?? ''));

            if ($dbFirst !== '' || $dbLast !== '') {
              $name = trim($dbFirst . ' ' . $dbLast);
            } elseif ($dbName !== '') {
              $name = $dbName;
            }
          }
        }
        $stmt->close();
      }
    }
  } catch (Throwable $e) {
    // Keep fallback name if DB lookup fails.
  }
}

if (trim($name) === '') {
  $name = 'Employee';
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Weekly Worksheet</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../styles/Worksheet.css?v=<?php echo filemtime(__DIR__ . '/../styles/Worksheet.css'); ?>" />
  </head>
  <body>

    <!-- Top bar -->
    <nav class="topbar">
      <div class="topbar-left">
        <button class="btn-back" onclick="location.href='index.php'" title="Back to developer dashboard">← Back</button>
        <span class="wordmark">TimeSheet</span>
        <div class="sep"></div>
        <div class="employee-badge">
          <div class="avatar" id="avatar-initials">??</div>
          <span class="employee-name"><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
      </div>
      <div class="topbar-right">
        <span id="today-string"></span>
        
        <button class="btn btn-ghost" onclick="clearTable()">
          <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M2 4h12M5 4V2.5a.5.5 0 01.5-.5h5a.5.5 0 01.5.5V4M6.5 7v5M9.5 7v5M3 4l.8 9.1a.5.5 0 00.5.4h7.4a.5.5 0 00.5-.4L13 4" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          Clear
        </button>
          <button class="btn btn-primary" onclick="saveSheet()">
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
              <path d="M2 2h9l3 3v9H2V2z" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M5 2v4h6V2M5 9h6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Save Worksheet
          </button>
          <button id="printBtn" class="btn btn-primary" onclick="printWeek()">
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
              <path d="M3 7h10v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7z" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M5 3h6v4H5z" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Print
          </button>
      </div>
    </nav>

    <div class="page">

      <!-- Summary strip -->
      <div class="summary-strip">
        <div class="metric-card">
          <span class="metric-label">Total Hours</span>
          <span class="metric-value accent" id="metric-total">0.00</span>
          <span class="metric-sub">this week</span>
        </div>
        <div class="week-range-card">
          <div class="week-nav">
            <button class="btn btn-ghost" onclick="prevWeek()" aria-label="Previous week">◀</button>
            <div class="week-text">
              <span class="week-label">Week</span>
              <span class="week-dates" id="week-dates">—</span>
              <span class="week-num" id="week-num"></span>
            </div>
            <button class="btn btn-ghost" onclick="nextWeek()" aria-label="Next week">▶</button>
          </div>
        </div>
        <div class="status-card">
          <span class="metric-label">Completion</span>
          <span class="metric-value" id="metric-pct">0%</span>
          <div class="progress-wrap"><div class="progress-bar" id="progress-bar"></div></div>
          <span class="metric-sub">of 40h standard week</span>
        </div>
      </div>

      <!-- Table -->
      <div class="table-card">
        <div class="table-wrap">
          <table id="worksheet-table">
            <thead>
              <tr>
                <th class="col-day">Day</th>
                <th class="col-date">Date</th>
                <th>Description of work</th>
                <th class="col-hours">Hours</th>
              </tr>
            </thead>
            <tbody>
            <?php for ($i=0; $i<7; $i++): ?>
              <tr data-row="<?php echo $i; ?>">
                <td>
                  <span class="day-chip" data-day-chip></span>
                  <select class="field-hidden" name="day[]" aria-hidden="true">
                    <option value=""></option>
                    <option value="SUN">SUN</option>
                    <option value="MON">MON</option>
                    <option value="TUE">TUE</option>
                    <option value="WED">WED</option>
                    <option value="THU">THU</option>
                    <option value="FRI">FRI</option>
                    <option value="SAT">SAT</option>
                  </select>
                </td>
                <td>
                  <div class="date-display" data-date-display></div>
                  <input class="field-hidden" type="date" name="date[]" aria-hidden="true" />
                </td>
                <td>
                  <textarea name="description[]" placeholder="Describe tasks worked on…" aria-label="Description for row <?php echo $i+1; ?>"></textarea>
                </td>
                <td>
                  <div class="hours-input-wrap hours-right">
                    <input type="number" name="hours[]" step="0.25" min="0" max="24" value="" aria-label="Hours for row <?php echo $i+1; ?>" oninput="recalcTotals()"/>
                    <span class="hrs-unit">hrs</span>
                  </div>
                </td>
              </tr>
            <?php endfor; ?>
            </tbody>
            <tfoot>
              <tr>
                <td colspan="3" class="total-label">Weekly Total</td>
                <td class="total-cell">
                  <span id="total-hours">0.00</span>
                  <span class="hrs-unit total-unit">hrs</span>
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>

    <div class="toast" id="toast"></div>

    <script id="page-data" type="application/json"><?php echo json_encode([
      'name' => $name,
      'logoSvg' => (string)@file_get_contents(__DIR__ . '/../assets/Horse.svg'),
      'printCss' => '../styles/Worksheet-print.css?v=' . filemtime(__DIR__ . '/../styles/Worksheet-print.css'),
    ], JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
    <script src="../scripts/Worksheet.js?v=<?php echo filemtime(__DIR__ . '/../scripts/Worksheet.js'); ?>"></script>
  </body>
</html>
