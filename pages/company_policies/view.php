<?php
require_once __DIR__ . '/../../src/bootstrap.php';

portal_start(__DIR__, ['title' => 'Company Policies']);
?>
          <div class="maintenance-wrap">
            <img src="<?= htmlspecialchars(base_url('/assets/images/maintenance.png'), ENT_QUOTES, 'UTF-8') ?>" alt="Maintenance Image" class="maintenance-image large" />
          </div>
<?php
portal_end();
