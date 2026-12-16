<?php
declare(strict_types=1);

/**
 * Centralized Secure File Upload Management
 * - Validates extension + actual MIME via finfo_file()
 * - Enforces byte limits
 * - Prevents duplicate file storage via SHA-256 content matching
 * - Prevents deleting files still referenced by other database rows
 */

function findExistingFileByHash(string $uploadDir, string $sha256): ?string
{
    if (!is_dir($uploadDir)) {
        return null;
    }
    $entries = @scandir($uploadDir);
    if (!is_array($entries)) {
        return null;
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || $entry === '.htaccess') {
            continue;
        }
        $full = $uploadDir . DIRECTORY_SEPARATOR . $entry;
        if (is_file($full) && hash_file('sha256', $full) === $sha256) {
            return $entry;
        }
    }
    return null;
}

function safeUploadFile(
    array $file,
    string $uploadDir,
    array $allowedMime = [],
    array $allowedExt = [],
    int $maxBytes = 5 * 1024 * 1024,
    bool $deduplicate = true
): ?string {
    if (empty($file['name']) || empty($file['tmp_name'])) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        return null;
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return null;
    }

    $origBase = basename(str_replace('\\', '/', (string)$file['name']));
    if ($origBase === '' || str_contains($origBase, "\0") || str_starts_with($origBase, '.')) {
        return null;
    }

    // Reject double-extension executable payloads (e.g. shell.php.jpg, payload.phtml.pdf)
    $dangerousSegments = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'pl', 'py', 'cgi', 'sh', 'exe', 'bat', 'cmd', 'asp', 'aspx', 'jsp', 'svg', 'htm', 'html'];
    $nameSegments      = explode('.', strtolower($origBase));
    $ext               = array_pop($nameSegments);
    if (!empty($allowedExt) && !in_array($ext, $allowedExt, true)) {
        return null;
    }
    foreach ($nameSegments as $seg) {
        if (in_array($seg, $dangerousSegments, true)) {
            return null;
        }
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string)$finfo->file($file['tmp_name']);
    if (!empty($allowedMime) && !in_array($mime, $allowedMime, true)) {
        return null;
    }

    if (str_starts_with($mime, 'image/')) {
        $imgInfo = @getimagesize($file['tmp_name']);
        if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1])) {
            return null;
        }
    } elseif ($mime === 'application/pdf') {
        $fh   = @fopen($file['tmp_name'], 'rb');
        $head = $fh ? (string)fread($fh, 8) : '';
        if ($fh) {
            fclose($fh);
        }
        if (!str_starts_with($head, '%PDF-')) {
            return null;
        }
    }

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // Duplicate upload prevention using SHA-256 content hash
    if ($deduplicate) {
        $hash = hash_file('sha256', $file['tmp_name']);
        if ($hash !== false) {
            $existing = findExistingFileByHash($uploadDir, $hash);
            if ($existing !== null) {
                return $existing;
            }
        }
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest     = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return null;
    }

    return $filename;
}

function uploadImage(string $fileInput, string $uploadDir, int $maxBytes = GENERAL_IMAGE_MAX_BYTES, bool $allowGif = true): ?string
{
    if (!isset($_FILES[$fileInput]) || !is_array($_FILES[$fileInput])) {
        return null;
    }
    $allowedMime = ['image/jpeg', 'image/png', 'image/webp'];
    $allowedExt  = ['jpg', 'jpeg', 'png', 'webp'];
    if ($allowGif) {
        $allowedMime[] = 'image/gif';
        $allowedExt[]  = 'gif';
    }
    return safeUploadFile($_FILES[$fileInput], $uploadDir, $allowedMime, $allowedExt, $maxBytes, true);
}

/**
 * Shared profile/owner photograph upload helper: JPG, PNG, WEBP up to 2 MB (recommended).
 * Returns ['success' => bool, 'filename' => ?string, 'error' => string].
 */
function uploadProtectedPhoto(string $fileInput, string $category = 'students', int $maxBytes = 2097152): array
{
    if (!isset($_FILES[$fileInput]) || !is_array($_FILES[$fileInput])) {
        return ['success' => true, 'filename' => null, 'error' => ''];
    }
    $errCode = (int)($_FILES[$fileInput]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE || empty($_FILES[$fileInput]['name'])) {
        return ['success' => true, 'filename' => null, 'error' => ''];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['success' => false, 'filename' => null, 'error' => 'Photograph upload failed. Please choose a valid image under 2 MB.'];
    }
    if ((int)($_FILES[$fileInput]['size'] ?? 0) > $maxBytes) {
        return ['success' => false, 'filename' => null, 'error' => 'Photograph size exceeds the 2 MB limit.'];
    }
    $dir = uploadDiskDir($category);
    $saved = safeUploadFile(
        $_FILES[$fileInput],
        $dir,
        ['image/jpeg', 'image/png', 'image/webp'],
        ['jpg', 'jpeg', 'png', 'webp'],
        $maxBytes,
        true
    );
    if ($saved === null) {
        return ['success' => false, 'filename' => null, 'error' => 'Invalid photograph format. Only JPG, PNG, and WEBP images up to 2 MB are allowed.'];
    }
    return ['success' => true, 'filename' => $saved, 'error' => ''];
}

/**
 * Strict course thumbnail upload per PDF spec: JPG, JPEG, PNG, WebP up to 2MB.
 * Returns relative path 'uploads/courses/thumbnails/<filename>' or null on error.
 */
function uploadCourseThumbnail(string $fileInput): ?string
{
    if (!isset($_FILES[$fileInput]) || !is_array($_FILES[$fileInput])) {
        return null;
    }
    $dir = uploadDiskDir('courses_thumbnails');
    $allowedMime = ['image/jpeg', 'image/png', 'image/webp'];
    $allowedExt  = ['jpg', 'jpeg', 'png', 'webp'];
    $filename = safeUploadFile($_FILES[$fileInput], $dir, $allowedMime, $allowedExt, COURSE_THUMB_MAX_BYTES, true);
    return $filename !== null ? ('uploads/courses/thumbnails/' . $filename) : null;
}

function uploadPdf(string $fileInput, string $uploadDir, int $maxBytes = SYLLABUS_PDF_MAX_BYTES): ?string
{
    if (!isset($_FILES[$fileInput]) || !is_array($_FILES[$fileInput])) {
        return null;
    }
    return safeUploadFile($_FILES[$fileInput], $uploadDir, ['application/pdf'], ['pdf'], $maxBytes, true);
}

/**
 * Count how many DB rows across all media tables reference a given filename/path.
 */
function countUploadReferences(string $filenameOrPath): int
{
    $clean = trim($filenameOrPath);
    if ($clean === '') {
        return 0;
    }
    $base = basename($clean);
    $pdo  = getPdo();

    $checks = [
        ['courses', 'thumbnail_path'],
        ['courses', 'syllabus'],
        ['gallery', 'image'],
        ['company_details', 'logo'],
        ['hero_section', 'image'],
        ['students', 'profile_photo'],
        ['student_inquiries', 'profile_photo'],
        ['centres', 'owner_photo'],
        ['institute_inquiries', 'owner_photo'],
    ];

    $total = 0;
    foreach ($checks as [$table, $col]) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$col}` = :full OR `{$col}` = :base");
        $stmt->execute([':full' => $clean, ':base' => $base]);
        $total += (int)$stmt->fetchColumn();
    }
    return $total;
}

/**
 * Safely delete an uploaded file only when no remaining DB record references it.
 */
function safeUnlinkUpload(string $category, ?string $storedValue): void
{
    $stored = trim((string)$storedValue);
    if ($stored === '' || str_contains($stored, '..')) {
        return;
    }
    if (countUploadReferences($stored) > 0) {
        return;
    }

    $norm = str_replace('\\', '/', ltrim($stored, '/'));
    if (str_starts_with($norm, 'uploads/')) {
        $disk = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $norm);
    } else {
        $disk = uploadDiskDir($category) . DIRECTORY_SEPARATOR . basename($norm);
    }

    if (is_file($disk)) {
        @unlink($disk);
    }
}
