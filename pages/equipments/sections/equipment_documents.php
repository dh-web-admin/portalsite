<?php
/**
 * Shared page for one equipment's documents (Manuals, Warranty): the files
 * with upload (button or drag and drop) and delete, and a preview of the
 * selected one (PDFs and images inline) with open, download and print.
 * Included by manuals.php and warranty.php, which set $docField, $docTitle,
 * $docNoun and $docIntro first. Files live in the uploads table under that field.
 *
 * A file is stored once and can be attached to several machines (see the
 * uploaded-files helpers in ../equipment_lib.php). With $docShareable the page
 * also offers the files other machines have ("From another truck").
 * The list is drawn by equipment_documents.js, from the page data at first
 * and from ../api/list_equipment_documents.php after each change.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../equipment_lib.php';

/** @var string $docField     uploads.field these files are stored under, e.g. 'warranty' */
/** @var string $docTitle     the kind of documents, e.g. 'Manuals' */
/** @var string $docNoun      one of them, e.g. 'manual' */
/** @var string $docIntro     one line on what belongs here */
/** @var bool   $docShareable offer other machines' files (manuals) */
$docShareable = !empty($docShareable);
$docIntro = $docIntro ?? '';

$canEdit = can_edit_page('equipments');
$equipment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($equipment_id <= 0) {
    die("Invalid equipment ID.");
}
$equipment = db_row(
    'SELECT equipment_id, dhss_equipment_number, dhcst_equipment_number, type FROM equipments WHERE equipment_id = ? LIMIT 1',
    [$equipment_id],
    'i'
);
if (!$equipment) {
    die('Equipment not found.');
}

$labels = equipment_labels($conn);
$heading = $labels[$equipment_id] ?? ('#' . $equipment_id);
if (!empty($equipment['type'])) $heading .= ' | ' . $equipment['type'];

$docs = equipment_documents($conn, $equipment_id, $docField, $docShareable && $canEdit);
$machines = [];
foreach ($labels as $id => $label) $machines[] = ['id' => $id, 'label' => $label];

portal_start(__DIR__, [
    'title' => $docTitle,
    'css'   => ['equipment_documents.css'],
    'js'    => ['/assets/js/chunked-upload.js', 'equipment_documents.js'],
    'page_data' => [
        'canEdit'     => $canEdit,
        'equipmentId' => $equipment_id,
        'field'       => $docField,
        'title'       => $docTitle,
        'noun'        => $docNoun,
        'shareable'   => $docShareable,
        'files'       => $docs['files'],
        'others'      => $docs['others'],
        'machines'    => $machines,
        'page'        => basename($_SERVER['SCRIPT_NAME']),
        // PDF.js, loaded only when a PDF is opened: shows the pages and nothing else.
        'pdfjs'       => base_url('/assets/vendor/pdfjs/'),
    ],
]);
?>
<div class="docs-page">
    <div class="docs-sticky" id="docsSticky">
        <div class="docs-top">
            <a id="backBtn" href="../view.php" class="docs-back">Back ←</a>
        </div>
        <div class="docs-heading">
            <h1><?php echo htmlspecialchars($heading); ?></h1>
            <div class="docs-subtitle"><?php echo htmlspecialchars($docTitle); ?></div>
        </div>
    </div>

    <div class="docs-grid">
        <section class="docs-card docs-files" id="docsFiles" aria-labelledby="docsFilesTitle">
            <div class="docs-card-head">
                <h3 id="docsFilesTitle"><?php echo htmlspecialchars($docTitle); ?> <span class="docs-count" id="docsCount"></span></h3>
                <?php if ($canEdit): ?>
                <div class="docs-actions">
                    <?php if ($docShareable): ?>
                    <button type="button" class="docs-btn" id="docsAttachBtn" hidden title="Add a <?php echo htmlspecialchars($docNoun); ?> another truck already has. The file is stored once and shared.">Use existing</button>
                    <?php endif; ?>
                    <button type="button" class="docs-btn docs-btn--primary" id="docsUploadBtn">Upload new</button>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($docIntro !== ''): ?><p class="docs-intro"><?php echo htmlspecialchars($docIntro); ?></p><?php endif; ?>
            <div class="docs-status" id="docsStatus" role="status" hidden></div>
            <?php if ($canEdit): ?><div class="docs-progress" id="docsProgress" aria-live="polite" hidden></div><?php endif; ?>
            <ul class="docs-list" id="docsList" role="listbox" aria-label="<?php echo htmlspecialchars($docTitle); ?>"></ul>
            <?php if ($canEdit): ?>
            <div class="docs-drop" id="docsDrop" aria-hidden="true">Drop files to upload them to this truck</div>
            <input type="file" id="docsFileInput" multiple hidden>
            <?php endif; ?>
        </section>

        <section class="docs-card docs-preview" aria-labelledby="docsPreviewTitle">
            <div class="docs-card-head">
                <h3 id="docsPreviewTitle">Preview</h3>
                <div class="docs-actions">
                    <a class="docs-btn" id="docsOpen" target="_blank" rel="noopener" aria-disabled="true">Open</a>
                    <a class="docs-btn" id="docsDownload" aria-disabled="true">Download</a>
                    <button type="button" class="docs-btn" id="docsPrint" disabled>Print</button>
                </div>
            </div>
            <div class="docs-viewer" id="docsViewer"></div>
        </section>
    </div>
</div>

<?php if ($canEdit && $docShareable): ?>
<div id="docsAttachModal" class="docs-modal" hidden>
    <div class="docs-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="docsAttachTitle">
        <div class="docs-modal__header">
            <h3 id="docsAttachTitle">Use an existing <?php echo htmlspecialchars($docNoun); ?></h3>
            <button type="button" class="docs-modal__close" data-close aria-label="Close">&times;</button>
        </div>
        <div class="docs-modal__body">
            <p class="docs-intro">Pick a file other trucks already have. It is stored once and shared: removing it from this truck later leaves it on the others.</p>
            <input type="search" id="docsAttachFilter" class="docs-input" placeholder="Filter by name or truck" autocomplete="off">
            <ul id="docsAttachList" class="docs-attach-list"></ul>
        </div>
    </div>
</div>
<?php endif; ?>
<?php
portal_end();
