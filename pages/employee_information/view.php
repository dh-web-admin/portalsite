<?php
/**
 * Employee Information — everyone's skills, certifications and background.
 * Pick a person on the left; their details show on the right.
 */

require_once __DIR__ . '/../../src/bootstrap.php';
require_once __DIR__ . '/sections.php';

// Leave out test accounts and accounts an admin has locked (people who have
// left). Accounts locked by too many wrong passwords still show.
$where = [];
if (db_column_exists('users', 'is_dummy'))  $where[] = 'u.is_dummy = 0';
if (db_column_exists('users', 'locked_at')) $where[] = "NOT (u.locked_at IS NOT NULL AND u.lock_reason = 'admin')";

$picture = db_column_exists('users', 'profile_image')
    ? 'COALESCE(ud.profile_picture, u.profile_image)'
    : 'ud.profile_picture';

$employees = db_rows(
    "SELECT u.id, u.email, u.role, COALESCE(NULLIF(TRIM(u.name), ''), u.email) AS display, $picture AS picture
       FROM users u LEFT JOIN user_details ud ON ud.user_id = u.id"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY display'
);

/** Up to two initials, for people without a photo. */
function employee_initials(string $display): string
{
    $parts = preg_split('/\s+/', trim($display)) ?: [];
    $initials = strtoupper(substr($parts[0] ?? '', 0, 1) . substr($parts[1] ?? '', 0, 1));
    return $initials !== '' ? $initials : strtoupper(substr($display, 0, 2));
}

/** A stored photo path may be a full URL, root-relative, or relative to the app. */
function employee_picture_url(string $pic): string
{
    return (strpos($pic, 'http') === 0 || strpos($pic, '/') === 0) ? $pic : base_url($pic);
}

portal_start(__DIR__, [
    'title'     => 'Employee Information',
    'page_data' => [
        'canEdit'  => can_edit_page('employee_information'),
        'sections' => EMPLOYEE_SECTIONS,
        'pencil'   => base_url('/assets/images/pencil.svg'),
    ],
]);
?>
          <section class="emp-shell">
            <aside class="emp-sidebar" aria-label="Employees">
              <div class="emp-sidebar-title">Employees</div>
              <div class="emp-list" id="empList">
                <?php // Not <button>s: for view-only users permissions.php hides any
                      // button whose text has "edit", "add" or "remove" in it, names included. ?>
                <?php foreach ($employees as $emp):
                  $display = (string)$emp['display'];
                ?>
                  <div class="emp-card" role="button" tabindex="0" data-user-id="<?= (int)$emp['id'] ?>">
                    <span class="emp-avatar">
                      <?php if (!empty($emp['picture'])): ?>
                        <img src="<?= htmlspecialchars(employee_picture_url((string)$emp['picture']), ENT_QUOTES, 'UTF-8') ?>" alt="" />
                      <?php else: ?>
                        <?= htmlspecialchars(employee_initials($display), ENT_QUOTES, 'UTF-8') ?>
                      <?php endif; ?>
                    </span>
                    <span class="emp-texts">
                      <span class="emp-name"><?= htmlspecialchars($display, ENT_QUOTES, 'UTF-8') ?></span>
                      <span class="emp-role"><?= htmlspecialchars(ucfirst((string)($emp['role'] ?: 'user')), ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                  </div>
                <?php endforeach; ?>
                <?php if (!$employees): ?>
                  <div class="emp-empty">No employees found</div>
                <?php endif; ?>
              </div>
            </aside>

            <div class="emp-details">
              <div class="emp-details-head">
                <h2>Employee Details</h2>
                <div id="selectedEmployee"></div>
              </div>
              <div id="empLoadError" class="emp-load-error" role="alert" hidden></div>
              <div id="employeeFields" class="emp-sections"></div>
            </div>
          </section>

<?php
portal_end();
