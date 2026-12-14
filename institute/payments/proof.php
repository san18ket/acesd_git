<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$paymentId = (int)($_GET['id'] ?? 0);
$payment   = $paymentId > 0 ? getInstitutePaymentById($paymentId, INSTITUTE_CENTRE_ID) : null;
if (!$payment || empty($payment['proof_path'])) {
    http_response_code(403);
    exit('Payment proof not found or unauthorized for this institute.');
}

$filename = basename((string)$payment['proof_path']);
$fullPath = uploadDiskDir('payment_proofs') . DIRECTORY_SEPARATOR . $filename;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Proof file missing from secure storage.');
}

$mime = mime_content_type($fullPath) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . rawurlencode($filename) . '"');
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($fullPath);
exit;
