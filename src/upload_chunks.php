<?php
/**
 * Chunked uploads, for every upload handler.
 *
 * Production sits behind Cloudflare, which turns away any request body over
 * 100 MB before PHP sees it, and PHP takes at most 20 files per request. So a
 * file is sent in pieces, one request each, and put back together here.
 * The browser side is assets/js/chunked-upload.js (ChunkedUpload.send).
 *
 * A piece is a multipart POST with these fields, next to the handler's own:
 *   chunk        the piece itself (a file part)
 *   upload_id    32 hex characters the browser picks for one file
 *   offset       how many bytes of the file came before this piece
 *   total_size   the size of the whole file
 *   file_name    the file's name
 *   file_type    the type the browser reports (optional)
 *
 * In a handler, after its sign-in and permission checks:
 *
 *   $c = upload_chunk_receive();
 *   if ($c === null)            not a chunked request: read $_FILES as before
 *   elseif (isset($c['error'])) answer http $c['status'] with $c['error']
 *   elseif (!$c['done'])        answer {"success":true,"done":false} and stop
 *   else                        $c['file'] is a $_FILES-style entry for the whole
 *                               file: check it with safe_upload_extension() and
 *                               keep it with upload_store_file()
 *
 * A piece sent twice (the reply was lost and the browser retried) is taken
 * once. Unfinished files are removed after a day.
 */

require_once __DIR__ . '/upload_guard.php';

const UPLOAD_CHUNK_MAX_PIECE = 48 * 1024 * 1024;           // the browser sends 16 MB
const UPLOAD_CHUNK_MAX_TOTAL = 2 * 1024 * 1024 * 1024;     // one whole file
const UPLOAD_CHUNK_MAX_AGE   = 86400;                      // unfinished files, seconds

function upload_chunk_dir(): string
{
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'portal_upload_chunks';
}

/** Why PHP refused a file, in words for the person uploading. */
function upload_error_text(int $code, string $name): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:  return $name . ' is too large for the server.';
        case UPLOAD_ERR_PARTIAL:    return $name . ' arrived incomplete; try again.';
        case UPLOAD_ERR_NO_FILE:    return 'No file arrived for ' . $name . '.';
        default:                    return 'The server could not save ' . $name . ' (error ' . $code . ').';
    }
}

/** True for a whole file put together by upload_chunk_receive(). */
function upload_chunk_is_assembled(string $path): bool
{
    if (substr($path, -5) !== '.part' || !is_file($path)) return false;
    $dir = realpath(upload_chunk_dir());
    $real = realpath($path);
    return $dir !== false && $real !== false && dirname($real) === $dir;
}

/** A file this request may keep: uploaded by PHP or assembled from pieces. */
function upload_file_is_ours(array $file): bool
{
    $tmp = (string)($file['tmp_name'] ?? '');
    return $tmp !== '' && (is_uploaded_file($tmp) || upload_chunk_is_assembled($tmp));
}

/** Move an uploaded or assembled file to $target. */
function upload_store_file(array $file, string $target): bool
{
    $tmp = (string)($file['tmp_name'] ?? '');
    $ok = false;
    if ($tmp !== '' && is_uploaded_file($tmp)) {
        $ok = move_uploaded_file($tmp, $target);
    } elseif (upload_chunk_is_assembled($tmp)) {
        $ok = @rename($tmp, $target);       // fails across disks (the temp folder and the volume)
    }
    if (!$ok && upload_file_is_ours($file) && @copy($tmp, $target)) {
        @unlink($tmp);
        $ok = true;
    }
    if ($ok) @chmod($target, 0644);
    return $ok;
}

/** Remove what is left of an assembled file the handler did not keep. */
function upload_chunk_discard(array $file): void
{
    $tmp = (string)($file['tmp_name'] ?? '');
    if (upload_chunk_is_assembled($tmp)) @unlink($tmp);
}

function upload_chunk_sweep(string $dir): void
{
    foreach (glob($dir . DIRECTORY_SEPARATOR . '*.part') ?: [] as $old) {
        if (@filemtime($old) < time() - UPLOAD_CHUNK_MAX_AGE) @unlink($old);
    }
}

/** Take one piece. See the top of this file. */
function upload_chunk_receive(): ?array
{
    if (!isset($_POST['upload_id'])) return null;
    $fail = function (int $status, string $error, array $more = []): array {
        return ['status' => $status, 'error' => $error] + $more;
    };

    $id = (string)$_POST['upload_id'];
    $name = trim(str_replace(["\0", '/', '\\'], '', (string)($_POST['file_name'] ?? '')));
    $total = filter_var($_POST['total_size'] ?? null, FILTER_VALIDATE_INT);
    $offset = filter_var($_POST['offset'] ?? null, FILTER_VALIDATE_INT);
    if (!preg_match('/^[a-f0-9]{32}$/', $id) || $name === '' || $total === false || $offset === false
        || $offset < 0 || $offset > $total) {
        return $fail(400, 'The upload request was not understood.');
    }
    if ($total <= 0) return $fail(400, $name . ' is empty.');
    if ($total > UPLOAD_CHUNK_MAX_TOTAL) {
        return $fail(413, $name . ' is larger than ' . (UPLOAD_CHUNK_MAX_TOTAL >> 30) . ' GB.');
    }
    if (upload_extension_is_dangerous((string)pathinfo($name, PATHINFO_EXTENSION))) {
        return $fail(415, 'File type not allowed: ' . $name);
    }

    $piece = $_FILES['chunk'] ?? null;
    $code = is_array($piece) ? (int)($piece['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file((string)$piece['tmp_name'])) {
        return $fail(400, upload_error_text($code, $name));
    }
    $len = (int)$piece['size'];
    if ($len <= 0 || $len > UPLOAD_CHUNK_MAX_PIECE || $offset + $len > $total) {
        return $fail(400, 'A piece of ' . $name . ' had the wrong size.');
    }

    $dir = upload_chunk_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        error_log('upload_chunks: cannot create ' . $dir);
        return $fail(500, 'The server has no room for uploads right now.');
    }
    if ($offset === 0) upload_chunk_sweep($dir);

    // The file belongs to this session: nobody else can add to it.
    if (session_status() !== PHP_SESSION_ACTIVE || session_id() === '') {
        return $fail(401, 'Your session has ended. Sign in again and retry.');
    }
    $part = $dir . DIRECTORY_SEPARATOR . hash('sha256', session_id() . '|' . $id) . '.part';
    $fh = @fopen($part, 'c+b');
    if (!$fh) return $fail(500, 'The server could not save ' . $name . '.');
    flock($fh, LOCK_EX);
    clearstatcache(true, $part);
    $have = (int)fstat($fh)['size'];
    if ($offset === 0 && $have !== $len) {           // a fresh start
        ftruncate($fh, 0);
        $have = 0;
    }
    if ($have === $offset) {
        $in = fopen((string)$piece['tmp_name'], 'rb');
        fseek($fh, $offset);
        $copied = $in ? stream_copy_to_stream($in, $fh) : false;
        if ($in) fclose($in);
        fflush($fh);
        if ($copied !== $len) {
            ftruncate($fh, $offset);
            flock($fh, LOCK_UN);
            fclose($fh);
            return $fail(500, 'The server ran out of room while saving ' . $name . '.');
        }
        $have += $len;
    } elseif ($have !== $offset + $len) {           // not a repeat of the last piece either
        flock($fh, LOCK_UN);
        fclose($fh);
        if ($have === 0) @unlink($part);            // opened just now for nothing
        return $fail(409, 'The upload of ' . $name . ' went out of step; try again.', ['received' => $have]);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    @touch($part);

    if ($have < $total) return ['done' => false, 'received' => $have];

    $type = substr(preg_replace('/[^A-Za-z0-9.+\/-]/', '', (string)($_POST['file_type'] ?? '')), 0, 120);
    if ($type === '' && function_exists('finfo_open') && ($fi = finfo_open(FILEINFO_MIME_TYPE))) {
        $type = (string)finfo_file($fi, $part);
    }
    return ['done' => true, 'received' => $have, 'file' => [
        'name' => $name, 'tmp_name' => $part, 'type' => $type ?: 'application/octet-stream',
        'size' => $have, 'error' => UPLOAD_ERR_OK,
    ]];
}
