<?php
declare(strict_types=1);

$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$certCode = trim((string)($_GET['id'] ?? $_GET['certificate_id'] ?? ''));
$certDbId = (int)($_GET['cert_id'] ?? 0);

$cert = getCertificateDataForView($certCode, 0, $certDbId);
if (!$cert && $certDbId <= 0 && $certCode !== '' && ctype_digit($certCode)) {
    $cert = getCertificateDataForView('', 0, (int)$certCode);
}
if (!$cert) {
    http_response_code(404);
    exit('Official certificate record not found.');
}

if (strtolower((string)($cert['status'] ?? '')) !== 'valid') {
    http_response_code(403);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Certificate Revoked</title></head>'
       . '<body style="font-family:system-ui,sans-serif;padding:40px;text-align:center;color:#991b1b;background:#fef2f2;">'
       . '<h2>Printing Blocked — Certificate Revoked</h2>'
       . '<p>Official certificate <strong>' . htmlspecialchars((string)$cert['certificate_id']) . '</strong> has been revoked and cannot be officially printed.</p>'
       . '</body></html>';
    exit;
}

$includeSignature = !isset($_GET['sig']) || ((string)$_GET['sig'] !== '0' && strtolower((string)$_GET['sig']) !== 'false');
$resolved = resolveOfficialCertificateForRender($cert);
$artwork  = renderCertificateArtworkHtml($resolved['template_settings'], $resolved['render_data'], [
    'include_signature' => $includeSignature,
]);
$autoPrint = empty($_GET['embed']) && empty($_GET['no_print']);

echo renderIsolatedCertificateDocument($artwork, [
    'title'            => 'Certificate ' . (string)$cert['certificate_id'] . ' — ' . (string)($resolved['render_data']['student_name'] ?? ''),
    'auto_print'       => $autoPrint,
    'for_print'        => true,
    'embed_font'       => true,
    'no_stage_padding' => !empty($_GET['embed']),
]);
