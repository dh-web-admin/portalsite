<?php
/**
 * Manuals — one equipment's manuals (operator, service and parts books).
 * Manuals belong to trucks, not to makes or models: one file can be attached
 * to several trucks. The page is shared with Warranty: equipment_documents.php.
 */
$docField = 'manuals';
$docTitle = 'Manuals';
$docNoun  = 'manual';
$docIntro = 'Operator, service and parts books for this truck.';
$docShareable = true;
require __DIR__ . '/equipment_documents.php';
