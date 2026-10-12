<?php
/**
 * Shared bottom half of every engineering sub-page. Closes what
 * _section_top.php opened via portal_start().
 *
 * The dropdown-toggle script and the mobile-menu/logout-confirm tags that
 * used to be hand-written here now come from layouts/portal_foot.php via
 * portal_end() — loaded once, globally, instead of once per section page.
 */
portal_end();
