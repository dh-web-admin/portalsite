<?php
/**
 * Database Backup — admin-only, and step-up re-authenticated.
 *
 * access_gate.php already gates every /admin/* request on 'admin_panel'
 * access, so the login and admin_panel checks the original had here are
 * gone. require_reauth() stays: a stricter, separate check access_gate does
 * not perform.
 */
require_once __DIR__ . '/../../src/bootstrap.php';

require_once __DIR__ . '/../../partials/reauth.php';
require_reauth();

$mysqli = $conn; // config.php provides $conn

$show_hidden = isset($_GET['show_hidden']) && $_GET['show_hidden'] === '1';

// Hide system/auth tables from this UI (and block direct downloads)
$hidden_tables = [
    'password_resets',
    'sso_tokens',
    // Common token table names (in case they exist in the DB)
    'auth_tokens',
    'api_tokens',
    'access_tokens',
    'refresh_tokens',
    'oauth_access_tokens',
    'oauth_refresh_tokens',
    'personal_access_tokens',
];

$hidden_table_patterns = [
    // Anything that looks like an auth/token system table
    '/token/i',
    '/password_reset/i',
];

function is_hidden_table(string $table): bool {
    global $hidden_tables;
    global $hidden_table_patterns;
    if (in_array($table, $hidden_tables, true)) {
        return true;
    }
    foreach ($hidden_table_patterns as $pattern) {
        if (preg_match($pattern, $table)) {
            return true;
        }
    }
    return false;
}

function is_valid_table_name(string $table): bool {
    // MySQL identifiers we expect in this app are simple snake_case
    return (bool)preg_match('/^[A-Za-z0-9_]+$/', $table);
}

// Fetch tables
$tables = [];
$res = $mysqli->query("SHOW TABLES");
if ($res) {
    while ($row = $res->fetch_array()) {
        $t = $row[0];
        if ($show_hidden || !is_hidden_table($t)) {
            $tables[] = $t;
        }
    }
}

// Helper: table row count
function table_count($conn, $table) {
    $safe = $conn->real_escape_string($table);
    $r = $conn->query("SELECT COUNT(*) AS c FROM `" . $safe . "`");
    if ($r) return (int)$r->fetch_assoc()['c'];
    return 0;
}

// ---- Download handlers -------------------------------------------------------
// Per-table CSV
if (isset($_GET['download_table'])) {
    $requested = (string)$_GET['download_table'];
    if (!is_valid_table_name($requested) || (!$show_hidden && is_hidden_table($requested))) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    $table = $mysqli->real_escape_string($requested);
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $table . '.csv"');
    $out = fopen('php://output', 'w');
    $r = $mysqli->query("SELECT * FROM `$table` LIMIT 10000");
    if ($r) {
        $first = true;
        while ($row = $r->fetch_assoc()) {
            if ($first) { fputcsv($out, array_keys($row)); $first = false; }
            fputcsv($out, array_values($row));
        }
    }
    fclose($out);
    exit;
}

// Per-table Excel-compatible (HTML table)
if (isset($_GET['download_table_xls'])) {
    $requested = (string)$_GET['download_table_xls'];
    if (!is_valid_table_name($requested) || (!$show_hidden && is_hidden_table($requested))) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    $table = $mysqli->real_escape_string($requested);
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $table . '.xls"');
    echo "\xEF\xBB\xBF"; // BOM
    echo "<table border=1><tr>";
    $r = $mysqli->query("SELECT * FROM `$table` LIMIT 10000");
    $first = true;
    while ($row = $r->fetch_assoc()) {
        if ($first) { foreach (array_keys($row) as $h) echo "<th>".htmlspecialchars($h)."</th>"; echo "</tr>"; $first = false; }
        echo "<tr>";
        foreach ($row as $v) echo "<td>".htmlspecialchars($v)."</td>";
        echo "</tr>";
    }
    echo "</table>";
    exit;
}

// Bulk ZIP of all tables (CSV)
if (isset($_GET['download_all_zip'])) {
    $tmpdir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'portalsite_backup_' . time() . '_' . uniqid();
    if (!mkdir($tmpdir) && !is_dir($tmpdir)) {
        http_response_code(500);
        echo 'Failed to create temp directory.';
        exit;
    }
    $filenames = [];
    foreach ($tables as $table) {
        $fname = $tmpdir . DIRECTORY_SEPARATOR . $table . '.csv';
        $filenames[] = $fname;
        $out = fopen($fname, 'w');
        $r = $mysqli->query("SELECT * FROM `$table`");
        if ($r) {
            $first = true;
            while ($row = $r->fetch_assoc()) {
                if ($first) { fputcsv($out, array_keys($row)); $first = false; }
                fputcsv($out, array_values($row));
            }
        }
        fclose($out);
    }

    // Prefer ZipArchive when available
    $timestamp = date('Ymd_His');
    $zipname = $tmpdir . DIRECTORY_SEPARATOR . 'portalsite_backup_' . $timestamp . '.zip';
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipname, ZipArchive::CREATE) === TRUE) {
            foreach ($filenames as $f) $zip->addFile($f, basename($f));
            $zip->close();
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . basename($zipname) . '"');
            readfile($zipname);
            // cleanup
            foreach ($filenames as $f) @unlink($f);
            @unlink($zipname);
            @rmdir($tmpdir);
            exit;
        } else {
            http_response_code(500);
            echo 'Failed to create zip archive.';
            // cleanup files
            foreach ($filenames as $f) @unlink($f);
            @rmdir($tmpdir);
            exit;
        }
    }

    // Fallback: use PharData to create a tar.gz if available
    if (class_exists('PharData')) {
        try {
            $tarPath = $tmpdir . DIRECTORY_SEPARATOR . 'portalsite_backup_' . $timestamp . '.tar';
            $phar = new PharData($tarPath);
            foreach ($filenames as $f) {
                $phar->addFile($f, basename($f));
            }
            // compress to gzip (.tar.gz)
            $phar->compress(Phar::GZ);
            $gzPath = $tarPath . '.gz';
            header('Content-Type: application/gzip');
            header('Content-Disposition: attachment; filename="' . basename($gzPath) . '"');
            readfile($gzPath);
            // cleanup
            foreach ($filenames as $f) @unlink($f);
            @unlink($tarPath);
            @unlink($gzPath);
            @rmdir($tmpdir);
            exit;
        } catch (Exception $e) {
            http_response_code(500);
            echo 'Failed to create archive: ' . htmlspecialchars($e->getMessage());
            foreach ($filenames as $f) @unlink($f);
            @rmdir($tmpdir);
            exit;
        }
    }

    // Last resort: combine all CSVs into one downloadable CSV with table markers
    $combined = $tmpdir . DIRECTORY_SEPARATOR . 'portalsite_combined_' . $timestamp . '.csv';
    $outc = fopen($combined, 'w');
    foreach ($filenames as $f) {
        $tableName = pathinfo($f, PATHINFO_FILENAME);
        fwrite($outc, "## Table: " . $tableName . "\n");
        $fh = fopen($f, 'r');
        if ($fh) {
            while (($line = fgets($fh)) !== false) fwrite($outc, $line);
            fclose($fh);
        }
        fwrite($outc, "\n");
    }
    fclose($outc);
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . basename($combined) . '"');
    readfile($combined);
    // cleanup
    foreach ($filenames as $f) @unlink($f);
    @unlink($combined);
    @rmdir($tmpdir);
    exit;
}

// Per-table preview (HTML snippet)
if (isset($_GET['preview_table'])) {
    $requested = (string)$_GET['preview_table'];
    if (!is_valid_table_name($requested) || (!$show_hidden && is_hidden_table($requested))) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }

    $table = $mysqli->real_escape_string($requested);
    $res2 = $mysqli->query("SELECT * FROM `" . $table . "` LIMIT 5");
    if ($res2 && $res2->num_rows) {
        echo '<table class="preview-table">';
        $first = true;
        while ($row = $res2->fetch_assoc()) {
            if ($first) {
                echo '<tr>';
                foreach (array_keys($row) as $h) {
                    echo '<th>' . htmlspecialchars($h) . '</th>';
                }
                echo '</tr>';
                $first = false;
            }
            echo '<tr>';
            foreach ($row as $c) {
                echo '<td>' . htmlspecialchars(substr((string)$c, 0, 200)) . '</td>';
            }
            echo '</tr>';
        }
        echo '</table>';
        $res2->free();
    } else {
        echo '<em>(no rows)</em>';
    }
    exit;
}
// -----------------------------------------------------------------------------
portal_start(__DIR__, [
    'title'     => 'Database Backup (Admin)',
    'page_data' => ['showHidden' => $show_hidden],
]);
?>
    <div style="display:flex;align-items:center;gap:12px;">
        <h1 style="margin:0">Database Backup (Admin)</h1>
        <div style="margin-left:auto">
            <?php if ($show_hidden): ?>
                <a class="btn" href="?show_hidden=0">Hide System Tables</a>
            <?php else: ?>
                <a class="btn" href="?show_hidden=1">View Hidden Tables</a>
            <?php endif; ?>
            <a class="btn" href="<?php echo htmlspecialchars(base_url('/pages/dashboard/view.php')); ?>">Home</a>
        </div>
    </div>
    <p class="muted">
        <?php if ($show_hidden): ?>
            Showing all tables (including system/auth tables).
        <?php else: ?>
            Showing application tables only. System/auth tables (like password resets and SSO tokens) are hidden.
        <?php endif; ?>
    </p>

    <p>
        <a class="btn" href="?download_all_zip=1<?php echo $show_hidden ? '&show_hidden=1' : ''; ?>">Download All Tables (ZIP)</a>
    </p>

    <div class="tables-list">
    <?php foreach ($tables as $t):
        $count = table_count($mysqli, $t);
    ?>
        <div class="table-card">
            <div class="table-card-header">
                <div class="table-title"><?php echo htmlspecialchars($t); ?></div>
                <div class="table-meta"><?php echo number_format($count); ?> rows</div>
                <div class="table-actions">
                    <a class="btn" href="?download_table=<?php echo urlencode($t); ?>">CSV</a>
                    <a class="btn" href="?download_table_xls=<?php echo urlencode($t); ?>">Excel</a>
                    <button class="btn toggle-preview" data-table="<?php echo htmlspecialchars($t); ?>" aria-label="Toggle preview">&#9660;</button>
                </div>
            </div>
            <div class="preview" id="preview-<?php echo htmlspecialchars($t); ?>">
                <em class="muted">(click &#9660; to load 5 rows)</em>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
<?php
portal_end();
