<?php
declare(strict_types=1);

$requiredPermission = 'certificate_manage';
require_once __DIR__ . '/../../admin/includes/auth_check.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$builtin = trim((string)($_GET['builtin'] ?? ''));
if ($builtin !== '') {
    if ($builtin === 'sample_name') {
        $html = @file_get_contents(getCertificateTemplateOriginalHtmlPath());
        if ($html && preg_match('/<image id="student-name"[^>]+href="data:image\/png;base64,([^"]+)"/', $html, $m)) {
            $bin = base64_decode($m[1], true);
            if ($bin !== false) {
                header('Content-Type: image/png');
                header('Content-Length: ' . strlen($bin));
                echo $bin;
                exit;
            }
        }
    }
    $map = [
        'border'         => 'builtin_border.png',
        'watermark_logo' => 'builtin_watermark.png',
        'header_logo'    => 'builtin_header_logo.png',
    ];
    if (isset($map[$builtin])) {
        $disk = STORAGE_PATH . DIRECTORY_SEPARATOR . 'certificate_templates' . DIRECTORY_SEPARATOR . $map[$builtin];
        if (is_file($disk)) {
            header('Content-Type: image/png');
            header('Content-Length: ' . (string)filesize($disk));
            readfile($disk);
            exit;
        }
    }
    http_response_code(404);
    exit('Asset not found.');
}

$uuid = trim((string)($_GET['uuid'] ?? ''));
$asset = getCertificateTemplateAssetByUuid($uuid);
if (!$asset || empty($asset['disk_path'])) {
    http_response_code(404);
    exit('Asset not found.');
}

$mime = (string)($asset['mime_type'] ?: 'image/png');
$disk = (string)$asset['disk_path'];
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($disk));
readfile($disk);
exit;
