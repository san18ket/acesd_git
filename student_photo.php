<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

$studentDbId = (int)($_GET['sid'] ?? 0);
$token       = trim((string)($_GET['t'] ?? ''));
$expires     = (int)($_GET['e'] ?? 0);

if ($studentDbId <= 0 || $token === '' || $expires < time()) {
    http_response_code(403);
    exit('Forbidden');
}

$student = getStudentById($studentDbId);
if (!$student || empty($student['profile_photo'])) {
    http_response_code(404);
    exit('Not found');
}

$expected = signStudentPhotoToken($studentDbId, (string)$student['profile_photo'], $expires);
if ($expected === '' || !hash_equals($expected, $token)) {
    http_response_code(403);
    exit('Forbidden');
}

$safeFile = basename(str_replace('\\', '/', (string)$student['profile_photo']));
$diskPath = uploadDiskDir('students') . DIRECTORY_SEPARATOR . $safeFile;
if ($safeFile === '.htaccess' || !is_file($diskPath)) {
    http_response_code(404);
    exit('Not found');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = (string)$finfo->file($diskPath);
$allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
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
header('Cache-Control: private, max-age=300');
readfile($diskPath);
exit;
