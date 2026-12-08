<?php
/**
 * Saves the signed-in user's contact details and profile photo.
 */
require_once __DIR__ . '/../../../src/bootstrap.php';
require_once PORTAL_ROOT . '/partials/upload_guard.php';

/** End the request with a JSON reply. */
function reply(array $data): void
{
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/** Folder for profile photos. On Railway it must be the volume, or a deploy erases it. */
function photo_dir(): string
{
    if (getenv('RAILWAY_ENVIRONMENT') !== false) {
        return rtrim(getenv('UPLOADS_MOUNT_PATH') ?: '/portalsite/uploads', '/') . '/profile_images';
    }
    return PORTAL_ROOT . '/uploads/profile_images';
}

/** Delete a stored photo. Older photos sit in the app folder, so check both. */
function delete_photo(?string $url): void
{
    if (!$url || strpos($url, '/uploads/profile_images/') === false) return;

    $filename = basename($url);
    foreach ([photo_dir(), PORTAL_ROOT . '/uploads/profile_images'] as $dir) {
        if (is_file("$dir/$filename")) @unlink("$dir/$filename");
    }
}

$user = current_user();
if ($user === null) {
    reply(['success' => false, 'error' => 'Not authenticated']);
}
$userId = $user['id'];

// PHP empties $_POST when an upload is far too big. Stop here, or the save
// below would blank out the user's details.
if (!$_POST) {
    reply(['success' => false, 'error' => 'Nothing to save. The photo may be too large (5 MB maximum).']);
}

$newFile = null; // path of a photo saved by this request

try {
    $row = db_row('SELECT profile_picture FROM user_details WHERE user_id = ? LIMIT 1', [$userId]);
    $oldUrl = $row['profile_picture'] ?? null;

    if (!empty($_POST['remove_picture'])) {
        $stmt = db()->prepare('UPDATE user_details SET profile_picture = NULL WHERE user_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();

        // Older accounts may also have a photo in users.profile_image.
        if (db_column_exists('users', 'profile_image')) {
            $stmt = db()->prepare('UPDATE users SET profile_image = NULL WHERE id = ?');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
        }

        delete_photo($oldUrl);
        unset($_SESSION['profile_image']);
        reply(['success' => true]);
    }

    $newUrl = null;
    $file = $_FILES['profile_picture'] ?? null;
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        $tooBig = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        if ($tooBig || $file['size'] > 5 * 1024 * 1024) {
            reply(['success' => false, 'error' => 'Photo is too large (5 MB maximum).']);
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            reply(['success' => false, 'error' => 'Photo could not be uploaded.']);
        }

        $ext = safe_upload_extension($file, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
        if ($ext === null) {
            reply(['success' => false, 'error' => 'Photo must be a JPG, PNG, GIF or WebP image.']);
        }

        $dir = photo_dir();
        $filename = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        if ((!is_dir($dir) && !@mkdir($dir, 0755, true))
            || !move_uploaded_file($file['tmp_name'], "$dir/$filename")) {
            reply(['success' => false, 'error' => 'Photo could not be saved.']);
        }
        $newFile = "$dir/$filename";
        @chmod($newFile, 0644);
        $newUrl = base_url('/uploads/profile_images/' . $filename);
    }

    $street = isset($_POST['street_address']) ? trim($_POST['street_address']) : null;
    $city   = isset($_POST['city']) ? trim($_POST['city']) : null;
    $state  = isset($_POST['state']) ? trim($_POST['state']) : null;
    $phone  = isset($_POST['phone']) ? trim($_POST['phone']) : null;

    // COALESCE keeps the current photo when this save has no new one.
    $stmt = db()->prepare(
        'INSERT INTO user_details (user_id, profile_picture, street_address, city, state, phone)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            profile_picture = COALESCE(VALUES(profile_picture), profile_picture),
            street_address = VALUES(street_address), city = VALUES(city),
            state = VALUES(state), phone = VALUES(phone), updated_at = CURRENT_TIMESTAMP'
    );
    $stmt->bind_param('isssss', $userId, $newUrl, $street, $city, $state, $phone);
    $stmt->execute();
} catch (Throwable $e) {
    if ($newFile !== null) @unlink($newFile);
    error_log('save_user_details: ' . $e->getMessage());
    reply(['success' => false, 'error' => 'Could not save. Please try again.']);
}

if ($newUrl !== null) {
    delete_photo($oldUrl);
    $_SESSION['profile_image'] = $newUrl; // the header reads this first
}
reply(['success' => true, 'url' => $newUrl]);
