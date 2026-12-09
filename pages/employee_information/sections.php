<?php
/**
 * The four sections of an employee's details, shared by the page and its API.
 * Each item is one row in employee_details(user_id, detail, items), where
 * detail is the section's title.
 */

const EMPLOYEE_SECTIONS = [
    'operating'  => 'Operating Skills',
    'life'       => 'Life Skills',
    'certs'      => 'Certifications',
    'background' => 'Background',
];

/** Longest item the items column holds. */
const EMPLOYEE_ITEM_MAX = 255;

/**
 * Which section a stored detail belongs to, or null. Older versions of the
 * page sometimes saved the title with "+" or "Save" stuck on the end
 * ("Life Skills+Save"), so those still count.
 */
function employee_section_key(string $detail): ?string
{
    $clean = strtolower(trim((string)preg_replace('/[\s+]*(save)?[\s+]*$/i', '', $detail)));
    foreach (EMPLOYEE_SECTIONS as $key => $title) {
        if ($clean === strtolower($title)) return $key;
    }
    return null;
}

/** An employee's details as [section key => [items]], every section present. */
function employee_details(int $userId): array
{
    $out = array_fill_keys(array_keys(EMPLOYEE_SECTIONS), []);
    $rows = db_rows('SELECT detail, items FROM employee_details WHERE user_id = ? ORDER BY id', [$userId], 'i');
    foreach ($rows as $row) {
        $key = employee_section_key((string)$row['detail']);
        if ($key !== null && trim((string)$row['items']) !== '') $out[$key][] = (string)$row['items'];
    }
    return $out;
}
