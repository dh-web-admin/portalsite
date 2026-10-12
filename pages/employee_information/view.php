<?php
/**
 * Employee Information — directory of staff with their skills and background.
 *
 * First page on the shared layout. Compared with the index.php it replaces:
 * the session guard, the role query and the can_access() redirect are gone
 * (partials/access_gate.php already ran all three before this file executed),
 * as are the doctype, the <head>, the CSS chain, the two partial includes and
 * the closing tags.
 */

require_once __DIR__ . '/../../src/bootstrap.php';

/*
 * Older deployments predate first_name/last_name and the legacy
 * users.profile_image column, so the SELECT is shaped around what is actually
 * present. db_column_exists() caches each answer for the request.
 */
$hasFirst        = db_column_exists('users', 'first_name');
$hasLast         = db_column_exists('users', 'last_name');
$hasProfileImage = db_column_exists('users', 'profile_image');

$select = 'SELECT u.id, u.email, u.role, COALESCE(u.name, "") AS name';
$select .= $hasProfileImage
    ? ', COALESCE(ud.profile_picture, u.profile_image) AS picture'
    : ', ud.profile_picture AS picture';
$select .= $hasFirst ? ', u.first_name' : ", '' AS first_name";
$select .= $hasLast ? ', u.last_name' : ", '' AS last_name";
$select .= ' FROM users u LEFT JOIN user_details ud ON ud.user_id = u.id';
$select .= ($hasFirst || $hasLast)
    ? ' ORDER BY u.last_name ASC, u.first_name ASC'
    : ' ORDER BY u.email ASC';

$employees = db_rows($select);

/** Display name: the name column, else first+last, else the email. */
function employee_display_name(array $emp): string
{
    if (!empty($emp['name'])) return (string)$emp['name'];

    $full = trim(($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? ''));
    return $full !== '' ? $full : (string)$emp['email'];
}

/** Up to two initials, for the avatar placeholder. */
function employee_initials(string $display): string
{
    $parts = preg_split('/\s+/', trim($display)) ?: [];

    $initials = '';
    if (!empty($parts[0])) $initials .= strtoupper(substr($parts[0], 0, 1));
    if (!empty($parts[1])) $initials .= strtoupper(substr($parts[1], 0, 1));

    if ($initials === '' && $display !== '') {
        $initials = strtoupper(substr($display, 0, 2));
    }

    return $initials;
}

portal_start(__DIR__, [
    'title'      => 'Employee Information',
    'body_class' => 'scheduling-page',
    'main_class' => 'scheduling-page',
    // The resource-sidebar layout is defined in the scheduling page's stylesheet.
    // Step 5 copies what this page needs into its own style.css and drops this.
    'css'        => ['../scheduling/style.css'],
]);
?>
          <section class="scheduling-shell">
            <aside class="resource-sidebar" aria-label="Employees list">
              <div class="resource-group">
                <div class="resource-section-title">Employees</div>
                <div class="resource-list" id="empList">
                  <?php if (!empty($employees)): ?>
                    <?php foreach ($employees as $emp):
                      $display  = employee_display_name($emp);
                      $initials = employee_initials($display);
                      $picture  = !empty($emp['picture']) ? (string)$emp['picture'] : '';
                    ?>
                      <div class="resource-card" data-user-id="<?= (int)$emp['id'] ?>">
                        <div class="resource-avatar">
                          <?php if ($picture !== ''): ?>
                            <img src="<?= htmlspecialchars($picture, ENT_QUOTES, 'UTF-8') ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%" />
                          <?php else: ?>
                            <?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>
                          <?php endif; ?>
                        </div>
                        <div class="resource-texts">
                          <div class="resource-name"><a class="emp-open-link" href="?user_id=<?= (int)$emp['id'] ?>" target="_blank" style="color:inherit;text-decoration:none;"><?= htmlspecialchars($display, ENT_QUOTES, 'UTF-8') ?></a></div>
                          <div class="resource-sub"><?= htmlspecialchars(ucfirst($emp['role'] ?: 'user'), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <div class="resource-empty">No employees found</div>
                  <?php endif; ?>
                </div>
              </div>
            </aside>

            <div class="employee-details" style="min-width:60%;padding:18px;">
              <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
                <h2 style="margin:0;font-size:18px;color:#0f172a;">Employee Details</h2>
                <div id="selectedEmployee"></div>
              </div>

              <div id="employeeFields" style="display:grid;grid-template-columns:1fr;gap:18px;">
                <!-- Sections are built by the script below -->
              </div>

              <datalist id="datalist-operating-skills"></datalist>
              <datalist id="datalist-life-skills"></datalist>
              <datalist id="datalist-certifications"></datalist>
              <datalist id="datalist-background"></datalist>
            </div>
          </section>

<?php
portal_end();
