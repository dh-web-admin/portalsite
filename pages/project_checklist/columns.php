<?php
/**
 * Project Checklist columns — the one list used by the grid and the save APIs.
 *
 * Keys are Projects table columns; values are the grid headers.
 * Project_Name is edited through Rename, so it is not in this list.
 */

const PROJECT_CHECKLIST_STATUSES = ['Ongoing', 'Completed', 'Cancelled'];

const PROJECT_CHECKLIST_COLUMNS = [
    'Status'                      => 'Status',
    'City'                        => 'City',
    'County'                      => 'County',
    'State'                       => 'State',
    'Coordinates'                 => 'Coordinates',
    'Client'                      => 'Client',
    'Anticipated_Start_Date'      => 'Anticipated Start Date',
    'State_License'               => 'State License',
    'City_License'                => 'City License',
    'Get_Contract'                => 'Get Contract',
    'Review_and_Sign_Contract'    => 'Review and sign Contract',
    'Get_Tax_Exempt_Form'         => 'Get Tax Exempt Form',
    'Complete_Vendor_Form'        => 'Complete Vendor Form',
    'Send_W9'                     => 'Send W9',
    'Send_BWC'                    => 'Send BWC',
    'Request_Certificate_of_INS'  => 'Request Certificate of INS',
    'Send_Certificate_of_INS'     => 'Send Certificate of INS',
    'Send_to_Lawyer'              => 'Send to Lawyer',
    'Request_NOC'                 => 'Request NOC',
    'Send_NOF'                    => 'Send NOF',
    'Get_Signed_Quote'            => 'Get signed Quote',
    'Complete_Win_Packet'         => 'Complete Win Packet',
    'Create_Foreman_Field_Folder' => 'Create Foreman Field Folder',
    'Add_to_Project_Calendar'     => 'Add to Project Calendar',
    'Soil_Testing'                => 'Soil Testing',
    'Soil_Sampling'               => 'Soil Sampling',
    'Lab'                         => 'Lab',
    'Mix_Design_Sent'             => 'Mix Design Sent',
    'Results'                     => 'Results',
    'Mix_Design_Approval'         => 'Mix Design Approval',
    'Call_OUPS'                   => 'Call OUPS',
    'Schedule_Mobilization'       => 'Schedule Mobilization',
    'Schedule_Field_Testing'      => 'Schedule Field Testing',
    'Get_Field_Testing_Results'   => 'Get Field Testing Results',
    'Send_Submittals'             => 'Send Submittals',
    'Schedule_Fuel'               => 'Schedule Fuel',
    'Fuel_Supplier'               => 'Fuel Supplier',
    'Selected_Material_Supplier'  => 'Selected Material Supplier',
    'Schedule_Material'           => 'Schedule Material',
    'Selected_Trucking_Company'   => 'Selected Trucking Company',
    'Schedule_Trucker'            => 'Schedule Trucker',
    'Hotel'                       => 'Hotel',
    'Find_Water'                  => 'Find Water',
    'Water_Semi'                  => 'Water Semi',
    'Schedule_Men'                => 'Schedule Men',
    'Grade_File'                  => 'Grade File',
    'Cure_Type'                   => 'Cure Type',
    'Schedule_Cure'               => 'Schedule Cure',
    'Cure_Provider'               => 'Cure Provider',
    'Turn_in_Paperwork'           => 'Turn in Paperwork',
    'Process_Field_Paperwork'     => 'Process Field Paperwork',
    'Review_Processed_Paperwork'  => 'Review Processed Paperwork',
    'Sign_Change_Order'           => 'Sign Change Order',
    'Send_Signed_Change_Order'    => 'Send Signed Change Order',
    'Invoice'                     => 'Invoice',
    'AIA'                         => 'AIA',
    'Supplier_Lein_Waiver'        => 'Supplier Lein Waiver',
    'Send_Supplier_Lein_Waiver'   => 'Send Supplier Lein Waiver',
    'DHSS_Lein_Waiver'            => 'DHSS Lein Waiver',
    'Updated_BWC'                 => 'Updated BWC',
    'File_NOC_NOF'                => 'File NOC/NOF',
];

/** Columns the grid can show: Status only when the table has it. */
function project_checklist_columns(bool $hasStatus): array
{
    $cols = PROJECT_CHECKLIST_COLUMNS;
    if (!$hasStatus) unset($cols['Status']);
    return $cols;
}

/** Shows a stored cell value; the old 0000-00-00 "no date" reads as blank. */
function project_checklist_display($value): string
{
    $v = (string)($value ?? '');
    return $v === '0000-00-00' ? '' : $v;
}

/** Column types of the Projects table, read once per request. */
function project_checklist_table_columns(mysqli $conn): array
{
    static $info = null;
    if ($info === null) {
        $info = [];
        $res = $conn->query('SHOW COLUMNS FROM `Projects`');
        while ($row = $res->fetch_assoc()) {
            $info[$row['Field']] = strtolower($row['Type']);
        }
    }
    return $info;
}

/** Reads a typed date, or null when it isn't one. Accepts 2026-05-01, 5/1/2026, 5/1/26, May 1 2026. */
function project_checklist_parse_date(string $v): ?string
{
    foreach (['Y-m-d', 'n/j/Y', 'n/j/y', 'n-j-Y', 'n-j-y', 'M j Y', 'M j, Y', 'F j Y', 'F j, Y', 'j M Y', 'j F Y'] as $fmt) {
        $d = DateTimeImmutable::createFromFormat('!' . $fmt, $v);
        $errors = DateTimeImmutable::getLastErrors();
        if ($d && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $d->format('Y-m-d');
        }
    }
    return null;
}

/**
 * Checks one cell before it is saved.
 * Returns ['ok' => true, 'value' => stored value] or ['ok' => false, 'message' => why].
 */
function project_checklist_clean_value(mysqli $conn, string $column, $value): array
{
    $label = PROJECT_CHECKLIST_COLUMNS[$column] ?? null;
    $types = project_checklist_table_columns($conn);
    if ($label === null || !isset($types[$column])) {
        return ['ok' => false, 'message' => 'That column cannot be edited'];
    }
    if (!is_scalar($value) && $value !== null) {
        return ['ok' => false, 'message' => $label . ': invalid value'];
    }
    $v = trim((string)($value ?? ''));
    $type = $types[$column];

    if ($column === 'Status') {
        if (!in_array($v, PROJECT_CHECKLIST_STATUSES, true)) {
            return ['ok' => false, 'message' => 'Status must be Ongoing, Completed or Cancelled'];
        }
        return ['ok' => true, 'value' => $v];
    }

    if ($type === 'date') {
        if ($v === '') return ['ok' => true, 'value' => null];
        $d = project_checklist_parse_date($v);
        if ($d === null) {
            return ['ok' => false, 'message' => $label . ': "' . $v . '" is not a date. Use a date like 5/1/2026.'];
        }
        return ['ok' => true, 'value' => $d];
    }

    if (preg_match('/^(?:var)?char\((\d+)\)/', $type, $m) && mb_strlen($v) > (int)$m[1]) {
        return ['ok' => false, 'message' => $label . ': too long (at most ' . $m[1] . ' characters)'];
    }
    return ['ok' => true, 'value' => $v];
}
