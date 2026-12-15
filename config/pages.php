<?php
/**
 * Page manifest — key, label, icon (a file name in assets/icons/), and default per-role access for every
 * gated page. One declaration, read by:
 *
 *   - src/permissions.php   seeds portal_pages / role_page_permissions
 *                                from this on a fresh database, and derives
 *                                portal_page_label() from it.
 *   - pages/dashboard/view.php   builds the tile grid from it.
 *   - admin/permissions/permissions_editor.php sends it to the permissions-editor JS as
 *                                the authoritative label for each page key.
 *
 * 'roles' is only the DEFAULT used the first time a page/role pair is
 * seeded into role_page_permissions — once seeded, the database (editable
 * from Admin > Permissions) is authoritative and this list is never
 * consulted again for that role/page pair. It reproduces exactly what the
 * old hardcoded portal_legacy_allowed_pages_for_role() switch granted each
 * role, so moving to this file changes no one's existing access.
 *
 * 'tile' controls whether the page gets a dashboard tile. admin_panel is
 * access-gated like any other key but has no tile — it's reached from the
 * sidebar's Control Panel instead.
 *
 * Adding a new page: add one entry here. Nothing else needs to change —
 * src/access_gate.php self-registers any key it sees in a URL, and a
 * key with no 'roles' here simply seeds denied-for-everyone, same as an
 * unlisted key always has.
 */

return [
    'admin_panel' => [
        'label' => 'Admin Panel',
        'icon'  => 'wrench',
        'tile'  => false,
        'roles' => ['admin', 'developer'],
    ],
    'equipments' => [
        'label' => 'Equipment',
        'icon'  => 'tractor',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman', 'mechanic'],
    ],
    'client_profile' => [
        'label' => 'Client Profile',
        'icon'  => 'contact',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman', 'mechanic', 'operator', 'laborer'],
    ],
    'bid_tracking' => [
        'label' => 'Bid Tracking',
        'icon'  => 'clipboard-list',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting'],
    ],
    'scheduling' => [
        'label' => 'Scheduling',
        'icon'  => 'calendar-days',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman', 'mechanic'],
    ],
    'engineering' => [
        'label' => 'Engineering',
        'icon'  => 'settings',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent'],
    ],
    'employee_information' => [
        'label' => 'Employee Information',
        'icon'  => 'users',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman', 'mechanic', 'operator', 'laborer'],
    ],
    'for_sale' => [
        'label' => 'For Sale',
        'icon'  => 'tag',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman', 'mechanic'],
    ],
    'project_checklist' => [
        'label' => 'Project Checklist',
        'icon'  => 'clipboard-check',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman'],
    ],
    'forms' => [
        'label' => 'Forms',
        'icon'  => 'file-text',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman'],
    ],
    'company_policies' => [
        'label' => 'Company Policies',
        'icon'  => 'book-open',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman', 'mechanic', 'operator', 'laborer'],
    ],
    'sops' => [
        'label' => 'S.O.Ps',
        'icon'  => 'book-marked',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'foreman', 'mechanic', 'operator', 'laborer'],
    ],
    'maps' => [
        'label' => 'Maps',
        'icon'  => 'map',
        'tile'  => true,
        'roles' => ['admin', 'developer', 'projectmanager', 'estimator', 'accounting', 'superintendent', 'data_entry'],
    ],
];
