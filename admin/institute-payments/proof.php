<?php
declare(strict_types=1);

$requiredPermission = 'institute_payments_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$paymentId = (int)($_GET['id'] ?? 0);
$payment   = $paymentId > 0 ? getInstitutePaymentById($paymentId, null) : null;
if (!$payment || empty($payment['proof_path'])) {
    http_response_code(404);
    exit('Payment proof file not found.');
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
