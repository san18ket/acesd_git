<?php
declare(strict_types=1);

$requiredPermission = !empty($_GET['inq_id']) ? 'institute_applications_manage' : 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$fileParam = trim((string)($_GET['file'] ?? ''));
if ($fileParam === '' && !empty($_GET['centre_id'])) {
    $c = getCentreById((int)$_GET['centre_id']);
    $fileParam = (string)($c['owner_photo'] ?? '');
} elseif ($fileParam === '' && !empty($_GET['inq_id'])) {
    $inq = function_exists('getInstituteInquiryById') ? getInstituteInquiryById((int)$_GET['inq_id']) : null;
    $fileParam = (string)($inq['owner_photo'] ?? '');
}

if ($fileParam === '' || str_contains($fileParam, '..')) {
    http_response_code(404);
    exit('Not found');
}

$safeFile = basename(str_replace('\\', '/', $fileParam));
$diskPath = uploadDiskDir('institute_owners') . DIRECTORY_SEPARATOR . $safeFile;
if ($safeFile === '.htaccess' || !is_file($diskPath)) {
    http_response_code(404);
    exit('Not found');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = (string)$finfo->file($diskPath);
$allowed = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(403);
    exit('Forbidden');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($diskPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($diskPath);
exit;
