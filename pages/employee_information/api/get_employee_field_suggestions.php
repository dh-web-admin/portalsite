<?php
/**
 * Everything already entered in each section, across all employees, for the
 * type-ahead suggestions: [section key => [items]].
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once __DIR__ . '/../sections.php';

header('Content-Type: application/json; charset=utf-8');

if (current_email() === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$out = array_fill_keys(array_keys(EMPLOYEE_SECTIONS), []);
try {
    foreach (db_rows("SELECT DISTINCT detail, TRIM(items) AS item FROM employee_details WHERE TRIM(items) <> '' ORDER BY item") as $row) {
        $key = employee_section_key((string)$row['detail']);
        if ($key !== null && !in_array($row['item'], $out[$key], true)) $out[$key][] = $row['item'];
    }
} catch (Throwable $e) {
    error_log('get_employee_field_suggestions: ' . $e->getMessage());
}
echo json_encode($out);
