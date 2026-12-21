<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$rawId    = trim((string)($_GET['id'] ?? $_GET['certificate_id'] ?? ''));
$certDbId = ctype_digit($rawId) ? (int)$rawId : (int)($_GET['cert_id'] ?? 0);
$certCode = (!ctype_digit($rawId) && $rawId !== '') ? $rawId : '';

$cert = ($certCode !== '' || $certDbId > 0) ? getCertificateDataForView($certCode, 0, $certDbId) : null;

$ownerCentreId  = (int)($cert['resolved_centre_id'] ?? 0);
$sharedCentreId = (int)($cert['shared_centre_id'] ?? 0);
$isShared       = (int)($cert['shared_with_institute'] ?? 0) === 1;
$isValid        = $cert && strtolower((string)($cert['status'] ?? '')) === 'valid';

if (!$cert || $ownerCentreId !== INSTITUTE_CENTRE_ID || $sharedCentreId !== INSTITUTE_CENTRE_ID || !$isShared || !$isValid) {
    http_response_code(403);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Certificate Printing Restricted</title></head>'
       . '<body style="font-family:system-ui,sans-serif;padding:40px;text-align:center;color:#991b1b;background:#fef2f2;">'
       . '<h2>Access Restricted</h2><p>This certificate is either unshared, revoked, or does not belong to your institute.</p>'
       . '</body></html>';
    exit;
}

$includeSignature = !isset($_GET['sig']) || ((string)$_GET['sig'] !== '0' && strtolower((string)$_GET['sig']) !== 'false');
$resolved = resolveOfficialCertificateForRender($cert);
$artwork  = renderCertificateArtworkHtml($resolved['template_settings'], $resolved['render_data'], [
    'include_signature' => $includeSignature,
]);

echo renderIsolatedCertificateDocument($artwork, [
    'title'            => 'Certificate ' . (string)$cert['certificate_id'] . ' — ' . (string)($resolved['render_data']['student_name'] ?? ''),
    'auto_print'       => empty($_GET['no_print']),
    'for_print'        => true,
    'embed_font'       => true,
    'no_stage_padding' => false,
]);
