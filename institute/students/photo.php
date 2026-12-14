<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$studentDbId = (int)($_GET['id'] ?? 0);
$scoped      = $studentDbId > 0 ? getInstituteStudentScoped(INSTITUTE_CENTRE_ID, $studentDbId) : null;
if (!$scoped || empty($scoped['profile_photo'])) {
    http_response_code(403);
    exit('Student photo access forbidden.');
}

$filename = basename((string)$scoped['profile_photo']);
$fullPath = uploadDiskDir('students') . DIRECTORY_SEPARATOR . $filename;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Photo not found.');
}

$mime = mime_content_type($fullPath) ?: 'image/jpeg';
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($fullPath);
exit;
