<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$centre = getCentreById(INSTITUTE_CENTRE_ID);
$photo  = trim((string)($centre['owner_photo'] ?? ''));
if ($photo === '' || str_contains($photo, '..')) {
    http_response_code(404);
    exit('Photo not found.');
}

$safeFile = basename(str_replace('\\', '/', $photo));
$fullPath = uploadDiskDir('institute_owners') . DIRECTORY_SEPARATOR . $safeFile;
if ($safeFile === '.htaccess' || !is_file($fullPath)) {
    http_response_code(404);
    exit('Photo not found.');
}

$finfo   = new finfo(FILEINFO_MIME_TYPE);
$mime    = (string)$finfo->file($fullPath);
$allowed = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(403);
    exit('Forbidden');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($fullPath);
exit;
