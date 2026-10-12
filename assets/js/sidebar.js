/**
 * Control-panel sidebar behaviour: collapse/expand, and the nav dropdowns.
 *
 * Previously this lived in two places — the collapse half inline at the bottom
 * of partials/sidebar.php, and the dropdown half copy-pasted into the 29 pages
 * that render a sidebar. Both are here now, so a page renders markup only.
 *
 * Loaded on every portal page, including pages that render no sidebar at all
 * (the control panel is only emitted for users with admin_panel access), so
 * every lookup below is guarded rather than assumed.
 */
(function () {
  'use strict';

  var STORAGE_KEY = 'admin_sidebar_collapsed';

  function readCollapsed() {
    try {
      return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch (e) {
      return false;
    }
  }

  function writeCollapsed(collapsed) {
    try {
      window.localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
    } catch (e) {
      /* Private windows and blocked site data both throw. Not worth reporting. */
    }
  }

  function initCollapse() {
    var sideNav = document.getElementById('adminSideNav');
    var collapseBtn = document.getElementById('sideNavCollapseBtn');
    var body = document.body;

    // No sidebar on this page, or the user has no control panel. Nothing to do.
    if (!sideNav || !collapseBtn || !body) return;

    var adminLayout = sideNav.closest('.admin-layout');

    function isDesktopViewport() {
      return window.matchMedia('(min-width: 769px)').matches;
    }

    function setCollapsed(collapsed, persist) {
      // Below the desktop breakpoint the drawer pattern takes over and the
      // collapsed state is meaningless, so it is always cleared there.
      var on = isDesktopViewport() && collapsed;

      body.classList.toggle('sidebar-collapsed', on);
      sideNav.classList.toggle('is-collapsed', on);
      if (adminLayout) adminLayout.classList.toggle('sidebar-collapsed', on);

      collapseBtn.setAttribute('aria-expanded', on ? 'false' : 'true');
      collapseBtn.setAttribute('aria-label', on ? 'Expand sidebar' : 'Collapse sidebar');
      collapseBtn.setAttribute('title', on ? 'Expand sidebar' : 'Collapse sidebar');

      if (persist) writeCollapsed(collapsed);
    }

    setCollapsed(readCollapsed(), false);

    window.__toggleAdminSidebar = function () {
      setCollapsed(!sideNav.classList.contains('is-collapsed'), true);
    };

    collapseBtn.addEventListener('click', function (e) {
      e.preventDefault();
      window.__toggleAdminSidebar();
    });

    window.addEventListener('resize', function () {
      setCollapsed(readCollapsed(), false);
    });
  }

  function initDropdowns() {
    // Each pair is a button that opens the group it sits in.
    [
      ['usersToggle', 'usersGroup'],
      ['devToggle', 'devGroup'],
      ['maintenanceToggle', 'maintenanceGroup']
    ].forEach(function (pair) {
      var toggle = document.getElementById(pair[0]);
      var group = document.getElementById(pair[1]);
      if (!toggle || !group) return;

      toggle.addEventListener('click', function () {
        group.classList.toggle('open');
      });
    });
  }

  function init() {
    initCollapse();
    initDropdowns();
  }

  // Loaded with defer, so the document is normally already parsed — but stay
  // correct if that ever changes.
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
