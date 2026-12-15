<?php
/**
 * The page shell, as two calls.
 *
 * A page does its own work — queries, data prep — and then hands off:
 *
 *   require_once __DIR__ . '/../../src/bootstrap.php';
 *   $rows = ...;
 *   portal_start(__DIR__, ['title' => 'Employee Information', 'page_data' => $rows]);
 *   ?>  ...body markup...  <?php
 *   portal_end();
 *
 * portal_start() emits the doctype, <head>, the portal header, the sidebar and
 * the content wrappers. portal_end() closes them and emits the footer scripts.
 * Between the two, a page writes only its own markup — no doctype, no CSS
 * chain, no partial includes, no closing </body></html>.
 *
 * Everything before portal_start() can still redirect: nothing has been sent
 * yet, and bootstrap.php buffers output anyway. After it, a page is committed
 * to rendering, which is the intended constraint — decide, then draw.
 *
 * Conventions, so a page declares nothing it does not have to:
 *   <pageDir>/style.css   linked automatically if it exists
 *   <pageDir>/script.js   linked automatically if it exists, deferred
 * Both get ?v=<filemtime>, so an edit invalidates the browser cache on its own.
 *
 * Note the login, account-lock and page-permission checks are NOT here. They
 * already ran in src/access_gate.php, which session_init.php invokes
 * before any page code executes.
 */

if (!function_exists('portal_start')) {

    /** Shared state between portal_start() and portal_end(). */
    function &portal_page_state(): array
    {
        static $state = ['open' => false, 'dir' => '', 'js' => [], 'foot' => '', 'layout' => 'portal'];
        return $state;
    }

    /**
     * Web URL for a path inside the project, as an absolute same-site path.
     *
     * Beats the ../../ relative links pages use today: those break whenever a
     * file moves to a different depth, which is exactly what this
     * reorganization does.
     */
    function portal_url(string $fsPath): string
    {
        $root = str_replace('\\', '/', PORTAL_ROOT);
        $path = str_replace('\\', '/', $fsPath);

        if (strncmp($path, $root, strlen($root)) === 0) {
            $path = substr($path, strlen($root));
        }

        return base_url('/' . ltrim($path, '/'));
    }

    /** Same, with ?v=<filemtime> so edits bust the browser cache. */
    function portal_asset(string $fsPath): string
    {
        $url = portal_url($fsPath);
        $mtime = @filemtime($fsPath);

        return $mtime ? $url . '?v=' . $mtime : $url;
    }

    /**
     * Open the page shell.
     *
     * @param string $pageDir __DIR__ of the calling page, used to find its
     *                        style.css and script.js.
     * @param array{
     *   title?:string,
     *   body_class?:string,
     *   main_class?:string,
     *   css?:array<int,string>,
     *   js?:array<int,string>,
     *   page_data?:mixed,
     *   head?:string,
     *   sidebar?:bool,
     *   layout?:string
     * } $opts
     *   css/js   — extra files. A bare name resolves inside $pageDir; a path
     *              starting with / is treated as project-absolute.
     *   page_data— rendered as a JSON island the page's script.js can read,
     *              so JavaScript no longer has to live inside the PHP file to
     *              see PHP values.
     *   head     — raw markup appended to <head>, for pages that still carry
     *              an inline <style> block.
     *   sidebar  — false to omit the control panel (it self-hides for users
     *              without admin_panel access regardless).
     *   layout   — 'portal' (default): header + sidebar + content wrappers.
     *              'blank': no chrome, for login/logout/print — just base.css,
     *              the page's own assets, and whatever <head> markup it adds.
     */
    function portal_start(string $pageDir, array $opts = []): void
    {
        $state = &portal_page_state();
        if ($state['open']) return;

        $state['open'] = true;
        $state['dir']  = rtrim(str_replace('\\', '/', $pageDir), '/');
        $layout        = (string)($opts['layout'] ?? 'portal');
        $state['layout'] = $layout;

        $title      = (string)($opts['title'] ?? 'Portal');
        $bodyClass  = trim('admin-page ' . (string)($opts['body_class'] ?? ''));
        $mainClass  = trim((string)($opts['main_class'] ?? ''));
        $showSide   = $opts['sidebar'] ?? true;

        // Resolve stylesheets: the global ones for this layout, then anything
        // the page asked for, then its own style.css last so it can override.
        // The portal chrome (header/sidebar) needs admin-layout.css and
        // dashboard.css; a blank page has neither, so it skips both.
        $globals = $layout === 'blank' ? ['base.css'] : ['base.css', 'admin-layout.css', 'dashboard.css'];
        $css = [];
        foreach ($globals as $global) {
            $css[] = portal_asset(PORTAL_ROOT . '/assets/css/' . $global);
        }
        foreach ((array)($opts['css'] ?? []) as $extra) {
            $css[] = portal_resolve_asset($extra, $state['dir']);
        }
        $own = $state['dir'] . '/style.css';
        if (is_file($own)) $css[] = portal_asset($own);

        // Scripts are emitted by portal_end(), after the markup they act on.
        $js = [];
        foreach ((array)($opts['js'] ?? []) as $extra) {
            $js[] = portal_resolve_asset($extra, $state['dir']);
        }
        $ownJs = $state['dir'] . '/script.js';
        if (is_file($ownJs)) $js[] = portal_asset($ownJs);
        $state['js'] = $js;

        $pageData = array_key_exists('page_data', $opts) ? $opts['page_data'] : null;
        $headExtra = (string)($opts['head'] ?? '');

        // Count this as a visit to its page, for the Laminar dashboard's
        // most-used-first order.
        $visitKey = null;
        if ($layout !== 'blank') {
            require_once PORTAL_ROOT . '/src/page_visits.php';
            $visitKey = page_visits_key_for_dir($state['dir']);
            if ($visitKey !== null) page_visits_record($visitKey);
        }

        require PORTAL_ROOT . '/layouts/' . ($layout === 'blank' ? 'blank.php' : 'portal.php');
    }

    /** Close the page shell and emit the footer scripts. */
    function portal_end(): void
    {
        $state = &portal_page_state();
        if (!$state['open']) return;
        $state['open'] = false;

        $js = $state['js'];
        require PORTAL_ROOT . '/layouts/' . ($state['layout'] === 'blank' ? 'blank_foot.php' : 'portal_foot.php');
    }

    /**
     * Resolve one css/js entry from $opts.
     *
     * "/assets/css/x.css" is project-absolute. "x.css" or "../y/x.css" is
     * relative to the page's own directory. A full URL passes through so a
     * page can still load a CDN stylesheet.
     */
    function portal_resolve_asset(string $ref, string $pageDir): string
    {
        if (preg_match('#^(https?:)?//#i', $ref)) return $ref;

        $fs = ($ref[0] === '/')
            ? PORTAL_ROOT . '/' . ltrim($ref, '/')
            : $pageDir . '/' . $ref;

        $real = realpath($fs);

        return $real !== false ? portal_asset($real) : portal_url($fs);
    }
}
