<?php
/**
 * Who is signed in, resolved once per request.
 *
 * Before this file, a single page load ran "SELECT role FROM users WHERE
 * email = ?" at least twice: once in the ~30-line block copied into 68 files,
 * and again unconditionally in partials/portalheader.php. get_current_role()
 * in partials/permissions.php could fire a third.
 *
 * These read the users row once and cache it for the request. The resolved
 * role is also written to $GLOBALS['role'], which get_current_role() checks
 * first — so every existing permissions helper now reuses the same lookup
 * instead of issuing its own.
 *
 * Deliberately authoritative over $_SESSION['role']. Login writes the role
 * into the session, so an admin changing someone's role left the old value in
 * force until that person signed out. Reading the row each request means a
 * role or permission change takes effect on the user's very next page load,
 * which is what the permissions screen implies it does.
 *
 * Note that the login check itself lives in partials/access_gate.php, which
 * session_init.php runs before any page code. Nothing here needs to guard a
 * page; these just answer questions about the already-authenticated user.
 */

if (!function_exists('current_email')) {

    /** The signed-in user's email, or null when nobody is signed in. */
    function current_email(): ?string
    {
        $email = $_SESSION['email'] ?? null;
        return (is_string($email) && $email !== '') ? $email : null;
    }

    /** Is anyone signed in on this request? */
    function is_signed_in(): bool
    {
        return current_email() !== null;
    }

    /**
     * The signed-in user's row — id, name, email, role — or null.
     *
     * Cached for the request. Pass true to force a re-read, which matters
     * only for code that has just written to the users row and needs to see
     * its own change (account settings saving a new name, for instance).
     *
     * @return array{id:int,name:string,email:string,role:string}|null
     */
    function current_user(bool $refresh = false): ?array
    {
        static $user = null;
        static $loaded = false;

        if ($loaded && !$refresh) return $user;

        $loaded = true;
        $user = null;

        $email = current_email();
        if ($email === null) return null;

        try {
            $row = db_row(
                'SELECT id, name, email, role FROM users WHERE email = ? LIMIT 1',
                [$email]
            );
        } catch (Throwable $e) {
            // No connection. Callers fall back to their own defaults rather
            // than the page dying on a lookup it only needed for a label.
            return null;
        }

        if ($row === null) return null;

        $user = [
            'id'    => (int)($row['id'] ?? 0),
            'name'  => (string)($row['name'] ?? ''),
            'email' => (string)($row['email'] ?? $email),
            'role'  => (string)($row['role'] ?? ''),
        ];

        // partials/permissions.php reads $GLOBALS['role'] before it queries,
        // so publishing it here collapses every later lookup into this one.
        if ($user['role'] !== '') {
            $GLOBALS['role'] = $user['role'];
        }

        return $user;
    }

    /**
     * The signed-in user's role, or null when it cannot be resolved.
     *
     * Callers that need a safe default should write current_role() ?? 'laborer'
     * — matching what the copied page blocks did — rather than having this
     * invent a role for someone the database does not recognise.
     */
    function current_role(): ?string
    {
        $user = current_user();
        if ($user !== null && $user['role'] !== '') return $user['role'];

        // No row, no connection, or a blank role column. Fall back to whatever
        // the session recorded at login so a transient DB blip degrades to the
        // old behaviour instead of logging everybody out of everything.
        $fallback = $_SESSION['role'] ?? null;
        return (is_string($fallback) && $fallback !== '') ? $fallback : null;
    }

    /** The signed-in user's display name, falling back to 'User'. */
    function current_name(): string
    {
        $user = current_user();
        if ($user !== null && $user['name'] !== '') return $user['name'];

        $name = $_SESSION['name'] ?? '';
        return (is_string($name) && $name !== '') ? $name : 'User';
    }

    /** Drop the cached row after writing to the users table. */
    function refresh_current_user(): void
    {
        unset($GLOBALS['role']);
        current_user(true);
    }
}
