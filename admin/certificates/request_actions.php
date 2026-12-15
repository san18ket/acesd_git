<?php
declare(strict_types=1);

$requiredPermission = 'certificate_requests_manage';
require_once __DIR__ . '/../includes/auth_check.php';

header('Content-Type: application/json; charset=UTF-8');

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$method  = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $reqId = (int)($_GET['request_id'] ?? 0);
    $row   = getCertificateRequestById($reqId, null);
    if (!$row) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Certificate request not found.']);
        exit;
    }

    $elig        = $row['eligibility'] ?? evaluateCertificateRequestEligibility($reqId);
    $stMeta      = getCertificateRequestStatusMeta((string)$row['status']);
    $payMeta     = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
    $payments    = getCertificateRequestPaymentHistory($reqId);
    $activities  = getCertificateRequestActivityHistory($reqId, (string)$row['request_no']);

    echo json_encode([
        'success'     => true,
        'request'     => $row,
        'eligibility' => $elig,
        'status_meta' => $stMeta,
        'pay_meta'    => $payMeta,
        'payments'    => $payments,
        'activities'  => $activities,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security token invalid or expired. Please refresh the page.']);
    exit;
}

$reqId  = (int)($_POST['request_id'] ?? 0);
$action = trim((string)($_POST['action'] ?? ''));

$res = reviewCertificateRequest($reqId, $action, $adminId, $_POST);
if (empty($res['success'])) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => (string)($res['message'] ?? 'Operation could not be completed.'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/_request_row.php';

$freshRow = getCertificateRequestById($reqId, null);
$rowHtml  = '';
$cardHtml = '';
if ($freshRow) {
    $matchedList = listCertificateRequests(['search' => (string)$freshRow['request_no']], 1, 10)['rows'] ?? [];
    foreach ($matchedList as $mr) {
        if ((int)$mr['id'] === $reqId) {
            $freshRow = $mr;
            break;
        }
    }
    $rowHtml  = renderCertRequestDesktopRow($freshRow);
    $cardHtml = renderCertRequestMobileCard($freshRow);
}
$stats      = getCertificateRequestStats(null);
$redirectUrl = '';
if ($action === 'approve' && !empty($res['success'])) {
    flashSet('cert_req_ok', (string)($res['message'] ?? 'Certificate request approved and moved to Approved Requests.'));
    $redirectUrl = 'requests.php?status=approved';
}

echo json_encode([
    'success'      => true,
    'message'      => (string)($res['message'] ?? 'Updated successfully.'),
    'result'       => $res,
    'request'      => $freshRow,
    'eligibility'  => $freshRow['eligibility'] ?? null,
    'row_html'     => $rowHtml,
    'card_html'    => $cardHtml,
    'stats'        => $stats,
    'redirect_url' => $redirectUrl,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
