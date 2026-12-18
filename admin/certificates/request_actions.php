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
        'success'             => true,
        'request'             => $row,
        'eligibility'         => $elig,
        'status_meta'         => $stMeta,
        'pay_meta'            => $payMeta,
        'payments'            => $payments,
        'activities'          => $activities,
        'can_manage_payments' => userCanAccess('institute_payments_manage'),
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

if ($action === 'prepare_authorize_issue') {
    $reason = trim((string)($_POST['reason'] ?? ''));
    $prep   = prepareSpecialCertificateAuthorization($reqId, $adminId, $reason);
    if (empty($prep['success'])) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => (string)($prep['message'] ?? 'Unable to prepare special authorization.'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    echo json_encode([
        'success' => true,
        'prepare' => $prep,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'verify_payment') {
    if (!userCanAccess('institute_payments_manage')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You do not have permission to verify institute payments.']);
        exit;
    }
    $payId   = (int)($_POST['payment_id'] ?? 0);
    $remarks = trim((string)($_POST['remarks'] ?? ''));
    $pdo     = getPdo();
    if ($payId > 0) {
        $chk = $pdo->prepare("
            SELECT ip.`id`
            FROM `institute_payments` ip
            INNER JOIN `institute_payment_allocations` ipa ON ipa.`payment_id` = ip.`id`
            WHERE ip.`id` = :pid AND ipa.`certificate_request_id` = :rid AND ip.`status` = 'pending_verification'
            LIMIT 1
        ");
        $chk->execute([':pid' => $payId, ':rid' => $reqId]);
        if (!$chk->fetchColumn()) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Selected pending payment submission was not found for this request.']);
            exit;
        }
    } else {
        $find = $pdo->prepare("
            SELECT ip.`id`
            FROM `institute_payments` ip
            INNER JOIN `institute_payment_allocations` ipa ON ipa.`payment_id` = ip.`id`
            WHERE ipa.`certificate_request_id` = :rid AND ip.`status` = 'pending_verification'
            ORDER BY ip.`id` ASC
            LIMIT 1
        ");
        $find->execute([':rid' => $reqId]);
        $payId = (int)$find->fetchColumn();
        if ($payId <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'No payment pending verification found for this request.']);
            exit;
        }
    }
    $res = verifyInstitutePayment($payId, $adminId, $remarks);
} elseif ($action === 'confirm_preview_review') {
    $certDbId = (int)($_POST['cert_db_id'] ?? 0);
    if ($certDbId <= 0 && $reqId > 0) {
        $reqRow = getCertificateRequestById($reqId, null);
        $certDbId = (int)($reqRow['official_cert_db_id'] ?? $reqRow['certificate_id'] ?? 0);
    }
    $res = confirmCertificatePreviewReview($certDbId, $adminId, trim((string)($_POST['notes'] ?? '')));
} elseif ($action === 'share_with_institute') {
    $certDbId = (int)($_POST['cert_db_id'] ?? 0);
    if ($certDbId <= 0 && $reqId > 0) {
        $reqRow = getCertificateRequestById($reqId, null);
        $certDbId = (int)($reqRow['official_cert_db_id'] ?? $reqRow['certificate_id'] ?? 0);
    }
    $res = shareCertificateWithInstitute($certDbId, $adminId, trim((string)($_POST['notes'] ?? '')));
} else {
    $res = reviewCertificateRequest($reqId, $action, $adminId, $_POST);
}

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
$stats = getCertificateRequestStats(null);

echo json_encode([
    'success'      => true,
    'message'      => (string)($res['message'] ?? 'Updated successfully.'),
    'result'       => $res,
    'request'      => $freshRow,
    'eligibility'  => $freshRow['eligibility'] ?? null,
    'row_html'     => $rowHtml,
    'card_html'    => $cardHtml,
    'stats'        => $stats,
    'redirect_url' => '',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
