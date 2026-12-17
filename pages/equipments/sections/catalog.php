<?php
/**
 * Parts Catalog — every filter, fluid, tire and part stored once
 * (../catalog_lib.php), with the trucks that use each one. Editing an item
 * here changes it on all of those trucks (the page says so before saving);
 * duplicates can be merged, interchangeable items linked as equivalents,
 * parts from before the catalog checked, and unused entries removed.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../catalog_lib.php';

$canEdit = can_edit_page('equipments');
$ready = false;
$items = [];
try {
    $ready = eqc_ensure($conn);
    if ($ready) $items = eqc_catalog_items($conn);
} catch (Throwable $e) {
    error_log('[catalog] ' . $e->getMessage());
}

portal_start(__DIR__, [
    'title' => 'Parts Catalog',
    'css'   => ['../catalog-field.css', 'catalog.css'],
    'js'    => ['../catalog-field.js', 'catalog.js'],
    'page_data' => [
        'canEdit' => $canEdit,
        'items'   => $items,
    ],
]);
?>
<div class="catalog-page">
    <div class="catalog-top">
        <a href="../view.php" class="catalog-back">Back ← </a>
        <h1 class="admin-page-title">Parts Catalog</h1>
        <span></span>
    </div>
    <p class="catalog-intro">Every filter, fluid, tire and part is stored once and each truck points to it, so the same item is never entered twice. Changing an item here changes it on every truck that has it.</p>

    <?php if (!$ready): ?>
        <div class="catalog-empty">The catalog is being set up. Reload the page in a moment.</div>
    <?php else: ?>
    <div class="catalog-toolbar">
        <div class="catalog-tabs" role="tablist" aria-label="Kind">
            <button type="button" role="tab" data-kind="" aria-selected="true">All <span data-count=""></span></button>
            <button type="button" role="tab" data-kind="filter" aria-selected="false">Filters <span data-count="filter"></span></button>
            <button type="button" role="tab" data-kind="fluid" aria-selected="false">Fluids <span data-count="fluid"></span></button>
            <button type="button" role="tab" data-kind="tire" aria-selected="false">Tires <span data-count="tire"></span></button>
            <button type="button" role="tab" data-kind="part" aria-selected="false">Parts <span data-count="part"></span></button>
        </div>
        <input type="search" id="catalogSearch" class="catalog-search" placeholder="Search make, part number, name or truck" autocomplete="off">
        <label class="catalog-check"><input type="checkbox" id="catalogReview"> Needs a check <span data-count="review"></span></label>
        <label class="catalog-check"><input type="checkbox" id="catalogUnused"> Not on any truck <span data-count="unused"></span></label>
    </div>

    <table class="catalog-table">
        <thead>
            <tr><th>Item</th><th>Kind</th><th>Trucks</th><th>Equivalents</th></tr>
        </thead>
        <tbody id="catalogRows"></tbody>
    </table>
    <div id="catalogNone" class="catalog-empty" hidden>Nothing matches.</div>
    <?php endif; ?>
</div>

<div id="catalogDialog" class="catalog-scrim" hidden>
    <form class="catalog-dialog" role="dialog" aria-modal="true" aria-labelledby="catalogDialogTitle" novalidate>
        <div class="catalog-dialog-head">
            <h3 id="catalogDialogTitle"></h3>
            <button type="button" class="catalog-close" data-close aria-label="Close">&times;</button>
        </div>
        <div class="catalog-dialog-body">
            <p class="catalog-used" data-used></p>
            <div class="eqc-note is-warn" data-review hidden>
                <strong>Check the makes:</strong> before the catalog, this part had several makes shown on every truck with this part name.
                Make sure each truck has the right one, then mark it checked.
                <button type="button" class="catalog-link-btn" data-reviewed>Mark checked</button>
            </div>
            <div class="eqc-note is-warn" data-same hidden></div>
            <div class="catalog-fields" data-fields></div>
            <div class="catalog-equivs">
                <h4>Equivalents <small>(interchangeable: either one fits)</small></h4>
                <ul data-equivs></ul>
                <div class="catalog-equiv-add">
                    <input type="search" data-equiv-search placeholder="Link an equivalent: type its part number or make" autocomplete="off">
                    <ul data-equiv-results hidden></ul>
                </div>
            </div>
            <p class="catalog-error" data-error hidden></p>
        </div>
        <div class="catalog-dialog-foot">
            <button type="button" class="catalog-btn catalog-btn--danger" data-delete hidden>Delete</button>
            <span></span>
            <button type="button" class="catalog-btn" data-close>Cancel</button>
            <button type="submit" class="catalog-btn catalog-btn--primary" data-save>Save</button>
        </div>
    </form>
</div>
<?php
portal_end();
