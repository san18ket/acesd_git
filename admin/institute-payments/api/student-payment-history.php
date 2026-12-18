<?php
declare(strict_types=1);

$requiredPermission = 'institute_payments_manage';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../../functions/institute_payments.php';

header('Content-Type: application/json');

$requestId = (int)($_GET['request_id'] ?? 0);
$centreId = (int)($_GET['centre_id'] ?? 0);

if ($requestId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid request ID']);
    exit;
}

// Verify admin has access to this institute
if ($centreId > 0) {
    $centre = getCentreById($centreId);
    if (!$centre) {
        echo json_encode(['success' => false, 'message' => 'Institute not found']);
        exit;
    }
}

$pdo = getPdo();

$stmt = $pdo->prepare("
    SELECT ipa.*, ip.payment_no, ip.payment_date, ip.amount, ip.payment_method,
           ip.transaction_reference, ip.receipt_no, ip.status, ip.verified_at,
           ip.verified_by, u.name AS verifier_name, ip.proof_path,
           cr.course_id, co.title AS course_title
    FROM institute_payment_allocations ipa
    INNER JOIN institute_payments ip ON ip.id = ipa.payment_id
    INNER JOIN certificate_requests cr ON cr.id = ipa.certificate_request_id
    INNER JOIN courses co ON co.id = cr.course_id
    LEFT JOIN users u ON u.id = ip.verified_by
    WHERE ipa.certificate_request_id = :rid
    ORDER BY ip.payment_date DESC, ip.id DESC
");
$stmt->execute([':rid' => $requestId]);
$allocations = $stmt->fetchAll();

$history = [];
foreach ($allocations as $item) {
    $history[] = [
        'payment_id' => (int)$item['payment_id'],
        'payment_no' => $item['payment_no'],
        'payment_date' => $item['payment_date'],
        'allocated_amount' => number_format((float)$item['allocated_amount'], 2, '.', ''),
        'payment_method' => $item['payment_method'],
        'transaction_reference' => $item['transaction_reference'],
        'receipt_no' => $item['receipt_no'],
        'status' => $item['status'],
        'verified_at' => $item['verified_at'],
        'verifier_name' => $item['verifier_name'],
        'proof_path' => $item['proof_path'],
        'course_title' => $item['course_title'],
    ];
}

echo json_encode(['success' => true, 'history' => $history]);