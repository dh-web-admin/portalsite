<?php
/**
 * JSON endpoint plumbing.
 *
 * Every endpoint under api/ opens with some subset of the same twenty lines:
 * a Content-Type header, display_errors off, an output buffer, a method check,
 * a permission check, then hand-rolled json_encode for each refusal. The
 * subset varies per file, which is why some endpoints return HTML on an error
 * and others return JSON.
 *
 * api_boot() does the whole preamble in one call; json_ok() and json_fail()
 * end the request in the shape the existing front-end already parses —
 * {"success":true,...} / {"success":false,"message":"..."}.
 *
 *   <?php
 *   define('IS_API', true);
 *   require_once __DIR__ . '/../../src/bootstrap.php';
 *   api_boot('bid_tracking');
 *   $in = json_input();
 *   json_ok(['id' => $id]);
 *
 * Define IS_API before the require, not after. partials/permissions.php echoes
 * a <style>/<script> block at include time to hide edit controls from viewers
 * who cannot edit, and skips it only when IS_API is already defined or the
 * request path contains /api/. Endpoints that live under an api/ directory are
 * covered either way, and json_out() discards the buffer regardless — but
 * defining it up front is what makes that guarantee independent of the path.
 */

if (!function_exists('api_boot')) {

    /**
     * Open a JSON endpoint: headers, error suppression, method and permission.
     *
     * Exits with a JSON refusal rather than returning when any check fails, so
     * callers can treat everything after it as authorised.
     *
     * @param string $pageKey  Page whose permissions govern this endpoint, as
     *                         used by can_edit_page()/can_access(). Empty
     *                         means "signed in is enough".
     * @param array{methods?:array<int,string>,require?:string} $opts
     *        methods — allowed HTTP verbs, default ['POST'].
     *        require — 'edit' (default), 'admin', or 'login'.
     */
    function api_boot(string $pageKey = '', array $opts = []): void
    {
        if (!defined('IS_API')) define('IS_API', true);

        json_headers();

        // A stray notice or warning printed into the body is what turns a JSON
        // response into unparseable text. Log them instead.
        @ini_set('display_errors', '0');
        @ini_set('log_errors', '1');

        if (ob_get_level() === 0) ob_start();

        $methods = $opts['methods'] ?? ['POST'];
        $method  = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $allowed = array_map('strtoupper', $methods);

        if (!in_array($method, $allowed, true)) {
            header('Allow: ' . implode(', ', $allowed));
            json_fail('Method not allowed', 405);
        }

        if (!is_signed_in()) {
            json_fail('Not authenticated', 401);
        }

        $require = $opts['require'] ?? 'edit';

        if ($require === 'admin') {
            $role = current_role();
            if ($role === null || !can_access($role, 'admin_panel')) {
                json_fail('Forbidden', 403);
            }
            return;
        }

        if ($require === 'edit' && $pageKey !== '') {
            if (!can_edit_page($pageKey)) {
                json_fail('Forbidden', 403);
            }
            return;
        }

        if ($require === 'login') return;

        // A read-only endpoint still has to respect page access.
        if ($pageKey !== '') {
            $role = current_role();
            if ($role === null || !can_access($role, $pageKey)) {
                json_fail('Forbidden', 403);
            }
        }
    }

    /** Send the JSON content type, if headers have not gone out already. */
    function json_headers(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
    }

    /**
     * Emit a JSON payload and end the request.
     *
     * Discards anything already buffered first — a stray byte of whitespace or
     * a warning printed before this point would otherwise be prepended to the
     * body and break JSON.parse on the other end.
     */
    function json_out(array $payload, int $status = 200): void
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        json_headers();
        if (!headers_sent()) http_response_code($status);

        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Succeed: {"success":true, ...$data}. */
    function json_ok(array $data = []): void
    {
        json_out(['success' => true] + $data, 200);
    }

    /** Refuse: {"success":false,"message":"..."}. */
    function json_fail(string $message, int $status = 400, array $extra = []): void
    {
        json_out(['success' => false, 'message' => $message] + $extra, $status);
    }

    /**
     * The request body as an array.
     *
     * Reads a JSON body when one was sent and falls back to form-encoded
     * $_POST otherwise, because the portal's front-end uses both.
     *
     * @return array<string,mixed>
     */
    function json_input(): array
    {
        static $input = null;
        if ($input !== null) return $input;

        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) return $input = $decoded;
        }

        return $input = $_POST;
    }
}
