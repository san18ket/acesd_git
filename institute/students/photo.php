<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$studentDbId = (int)($_GET['id'] ?? 0);
$inqId       = (int)($_GET['inq_id'] ?? 0);
$photoVal    = '';

if ($studentDbId > 0) {
    $scoped = getInstituteStudentScoped(INSTITUTE_CENTRE_ID, $studentDbId);
    if (!$scoped || empty($scoped['profile_photo'])) {
        http_response_code(403);
        exit('Student photo access forbidden.');
    }
    $photoVal = (string)$scoped['profile_photo'];
} elseif ($inqId > 0) {
    $inq = getInquiryById($inqId);
    if (!$inq || (int)($inq['centre_id'] ?? 0) !== INSTITUTE_CENTRE_ID || empty($inq['profile_photo'])) {
        http_response_code(403);
        exit('Inquiry photo access forbidden.');
    }
    $photoVal = (string)$inq['profile_photo'];
} else {
    http_response_code(403);
    exit('Student photo access forbidden.');
}

$filename = basename(str_replace('\\', '/', $photoVal));
if ($filename === '' || $filename === '.htaccess' || str_contains($photoVal, '..')) {
    http_response_code(404);
    exit('Photo not found.');
}
$fullPath = uploadDiskDir('students') . DIRECTORY_SEPARATOR . $filename;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Photo not found.');
}

$finfo   = new finfo(FILEINFO_MIME_TYPE);
$mime    = (string)$finfo->file($fullPath);
$allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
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
header('Cache-Control: private, max-age=300');
readfile($fullPath);
exit;
