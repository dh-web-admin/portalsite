<?php
/**
 * Warranty Uploads — file manager for one equipment's warranty documents.
 *
 * The original defined IS_API before loading partials/permissions.php
 * specifically to suppress its auto-hide echo, because that echo would have
 * been sent to the browser before the header('Location: ...') redirects
 * below it — "headers already sent". src/bootstrap.php now wraps every
 * request in ob_start(), so a redirect works correctly however much has
 * already been echoed; that workaround is no longer needed here.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';

$canEdit = can_edit_page('equipments');
$equipment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($equipment_id <= 0) {
    die("Invalid equipment ID.");
}

$uploads = db_rows(
    "SELECT id, file_url, filename, original_name, mime_type, size_bytes, created_at
       FROM uploads WHERE equipment_id=? AND field='warranty' ORDER BY created_at DESC",
    [$equipment_id],
    'i'
);

$fileList = [];
// Use stored `file_url` where possible; normalize legacy /PortalSite/ prefix.
$uploads_mount = getenv('UPLOADS_MOUNT_PATH') ?: '/portalsite/uploads';
foreach ($uploads as $row) {
    $stored = isset($row['file_url']) ? $row['file_url'] : '';
    if (!$stored) continue;
    // Normalize legacy values
    $fileUrl = preg_replace('#^/PortalSite/uploads/#', '/uploads/', $stored);
    $fileUrl = preg_replace('#/+#', '/', $fileUrl);
    $filename = basename($fileUrl);
    if (!$filename) continue;

    $filePath = rtrim($uploads_mount, '/') . '/equipment/' . $filename;
    if (!file_exists($filePath)) continue;

    $ext = strtolower(pathinfo($fileUrl, PATHINFO_EXTENSION));
    $isImage = in_array($ext, ['jpg','jpeg','png','gif','bmp','webp','svg']);
    $fileList[] = [
        'url' => $fileUrl,
        'name' => $row['original_name'] ?? $filename,
        'isImage' => $isImage,
        'uploaded_at' => $row['created_at'] ?? null,
        'id' => $row['id']
    ];
}
$fileCount = count($fileList);

portal_start(__DIR__, [
    'title' => 'Warranty Uploads',
    'css'   => ['warranty.css'],
    'js'    => ['warranty.js'],
    'page_data' => [
        'canEdit'      => $canEdit,
        'equipmentId'  => $equipment_id,
    ],
]);
?>
            <div style="display:flex;flex-direction:row;gap:40px;align-items:flex-start;min-height:480px;width:100%;">
                <div style="flex:2 1 0;min-width:400px;max-width:60vw;">
                    <a id="backBtn" href="../index.php" class="equipment-btn equipment-btn--secondary" style="padding: 10px 28px; border-radius: 8px; font-weight: 600; font-size: 15px; background: #f3f4f6; color: #6b7280; border: none; text-decoration: none; display: inline-block; margin-bottom:18px; transition: background 0.2s;">Back ← </a>
                    <div style="background:#e0e7ff;padding:16px 24px;border-radius:12px;font-weight:600;font-size:1.2rem;color:#374151;margin-bottom:18px;">
                        <?php echo $fileCount; ?> item<?php echo $fileCount !== 1 ? 's' : ''; ?> available for equipment #<?php echo $equipment_id; ?>
                    </div>
                    <?php if ($canEdit): ?>
                        <button id="uploadFilterBtn" class="download-print-btn" style="margin-bottom:12px;">
                            <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                <!-- Up arrow for upload -->
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5"/><polyline points="5 12 12 5 19 12"/></svg>
                            </span>
                            <span>Upload</span>
                        </button>
                    <?php endif; ?>
                    <div id="uploadStatusMsg" style="margin:8px 0 0 0;font-weight:600;color:#22c55e;display:none;"></div>
                    <input type="file" id="filterFileInput" multiple style="display:none;" />
                    <ul id="filterFileList" class="file-list" style="list-style:none;padding:0;margin:0;min-height:40px;">
                        <?php if ($fileCount > 0): ?>
                            <?php foreach ($fileList as $file): ?>
                                <li class="filter-file-item" data-file-url="<?php echo htmlspecialchars($file['url']); ?>" data-file-id="<?php echo $file['id']; ?>" style="padding:12px 0;border-bottom:1px solid #f1f1f1;cursor:pointer;display:flex;align-items:center;justify-content:space-between;">
                                    <span>📄 <?php echo htmlspecialchars($file['name']); ?></span>
                                    <?php if ($canEdit): ?>
                                        <button class="delete-upload-btn" style="margin-left:18px;padding:4px 12px;border-radius:6px;background:#f87171;color:#fff;border:none;font-size:13px;cursor:pointer;">Delete</button>
                                    <?php endif; ?>
                                </li>

                            <?php endforeach; ?>
                        <?php else: ?>
                            <li style="color:#94a3b8;font-style:italic;">No warranty files uploaded yet.</li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div id="filterPreviewPanel" style="flex:3 1 0;min-width:320px;max-width:75vw;background:#f8fafc;border-radius:14px;box-shadow:0 2px 8px #0001;padding:32px 18px;display:flex;flex-direction:column;align-items:center;justify-content:flex-start;min-height:520px;">
                    <div style="width:100%;text-align:center;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;">
                        <span id="filterPreviewCountMsg" style="color:#374151;font-weight:600;font-size:1.1rem;"></span>
                        <div>
                            <button id="downloadFilterBtn" class="download-print-btn" style="margin-right:18px;">
                                <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M19 12l-7 7-7-7"/></svg>
                                </span>
                                <span>Download Original File</span>
                            </button>
                            <button id="printFilterBtn" class="download-print-btn">
                                <span class="icon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="9" width="12" height="7" rx="2"/><path d="M6 17v2a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-2"/><polyline points="6 9 6 4 18 4 18 9"/><line x1="9" y1="13" x2="15" y2="13"/></svg>
                                </span>
                                <span>Print</span>
                            </button>
                        </div>
                    </div>
                    <div id="filterPreviewWindow" style="width:100%;min-height:320px;max-height:480px;overflow-y:auto;display:flex;flex-direction:column;gap:18px;align-items:center;justify-content:flex-start;background:#fff;border-radius:10px;box-shadow:0 1px 4px #0001;margin-bottom:18px;padding:18px 0;">
                        <span class="no-image">No file selected</span>
                    </div>
                </div>
            </div>
<?php
portal_end();
