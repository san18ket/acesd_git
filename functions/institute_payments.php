<?php
declare(strict_types=1);

/**
 * Institute Certification Fee & Manual Payment Allocation Engine
 * Strictly separated from student training fees and LMS sandbox orders.
 * Uses exact integer minor-unit (paise) math and row-level locking (`FOR UPDATE`).
 */

const VALID_INSTITUTE_PAYMENT_METHODS = [
    'upi'           => 'UPI / QR Transfer',
    'bank_transfer' => 'Bank Transfer (NEFT / IMPS / RTGS)',
    'cash'          => 'Cash Deposit',
    'other'         => 'Other Approved Method',
];

function generateInstitutePaymentNo(?string $year = null, ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $yr  = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq = nextAtomicSequence(
        $pdo,
        'inst_pay_no:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`payment_no`, '-', -1) AS UNSIGNED)) FROM `institute_payments` WHERE `payment_no` LIKE :prefix");
            $stmt->execute([':prefix' => "IPAY-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('IPAY-%s-%04d', $yr, $seq);
}

function generateInstituteReceiptNo(?string $year = null, ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $yr  = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq = nextAtomicSequence(
        $pdo,
        'inst_rcpt_no:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`receipt_no`, '-', -1) AS UNSIGNED)) FROM `institute_payments` WHERE `receipt_no` LIKE :prefix");
            $stmt->execute([':prefix' => "RCPT-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('RCPT-%s-%04d', $yr, $seq);
}

function updateCourseCertificationFee(int $courseId, string $rawFee, int $adminId): array
{
    if ($courseId <= 0 || !getCourseById($courseId)) {
        return ['success' => false, 'message' => 'Course not found.'];
    }
    $feeVal = parseStrictDecimalAmount($rawFee);
    if ($feeVal === null) {
        return ['success' => false, 'message' => 'Certification fee must be a valid non-negative decimal amount.'];
    }
    $feeDec = minorUnitsToDecimal(moneyToMinorUnits((string)$feeVal));
    $pdo    = getPdo();
    $ok     = $pdo->prepare('UPDATE `courses` SET `certification_fee` = :fee WHERE `id` = :id')
        ->execute([':fee' => $feeDec, ':id' => $courseId]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('course_certification_fee_updated', 'course', $courseId, "Updated certification fee for course #{$courseId} to ₹{$feeDec}.", $adminId);
    }
    return ['success' => $ok, 'fee' => $feeDec];
}

function uploadInstitutePaymentProof(string $fileInput): ?string
{
    if (!isset($_FILES[$fileInput]) || !is_array($_FILES[$fileInput]) || empty($_FILES[$fileInput]['name'])) {
        return null;
    }
    $dir = uploadDiskDir('payment_proofs');
    return safeUploadFile(
        $_FILES[$fileInput],
        $dir,
        ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
        ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        GENERAL_IMAGE_MAX_BYTES,
        true
    );
}

/**
 * Exact minor-unit payment breakdown for a single certificate request.
 */
function getCertificateRequestPaymentSummary(int $requestId, ?PDO $pdo = null): array
{
    $pdo  = $pdo ?? getPdo();
    $stmt = $pdo->prepare('SELECT `certification_fee`, `fee_waived`, `waived_amount`, `payment_status` FROM `certificate_requests` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $requestId]);
    $req = $stmt->fetch();
    if (!$req) {
        return [
            'fee_minor'                => 0,
            'verified_paid_minor'      => 0,
            'waived_minor'             => 0,
            'pending_allocated_minor'  => 0,
            'outstanding_minor'        => 0,
            'allocatable_minor'        => 0,
            'fee_waived'               => false,
            'effective_payment_status' => 'unpaid',
        ];
    }

    $feeMinor         = max(0, moneyToMinorUnits((string)$req['certification_fee']));
    $waived           = (int)$req['fee_waived'] === 1;
    $storedWaiveMinor = max(0, moneyToMinorUnits((string)($req['waived_amount'] ?? '0.00')));

    $aStmt = $pdo->prepare("
        SELECT ip.`status`, COALESCE(SUM(ipa.`allocated_amount`), 0) AS total_amt, COUNT(*) AS cnt
        FROM `institute_payment_allocations` ipa
        INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
        WHERE ipa.`certificate_request_id` = :rid
          AND ip.`status` IN ('verified', 'pending_verification', 'rejected')
        GROUP BY ip.`status`
    ");
    $aStmt->execute([':rid' => $requestId]);
    $verifiedMinor = 0;
    $pendingMinor  = 0;
    $rejectedCount = 0;
    foreach ($aStmt->fetchAll() as $row) {
        $u = max(0, moneyToMinorUnits((string)$row['total_amt']));
        if ($row['status'] === 'verified') {
            $verifiedMinor += $u;
        } elseif ($row['status'] === 'pending_verification') {
            $pendingMinor += $u;
        } elseif ($row['status'] === 'rejected') {
            $rejectedCount += (int)$row['cnt'];
        }
    }

    if ($waived) {
        $remainingBeforeWaiver = max(0, $feeMinor - $verifiedMinor);
        $waivedMinor           = $storedWaiveMinor > 0 ? min($storedWaiveMinor, $remainingBeforeWaiver) : $remainingBeforeWaiver;
        $outstandingMinor      = max(0, $feeMinor - $verifiedMinor - $waivedMinor);
    } else {
        $waivedMinor      = 0;
        $outstandingMinor = max(0, $feeMinor - $verifiedMinor);
    }
    $allocatableMinor = $waived ? 0 : max(0, $feeMinor - $verifiedMinor - $waivedMinor - $pendingMinor);

    if ($waived) {
        $effStatus = 'fee_waived';
    } elseif ($feeMinor > 0 && $verifiedMinor >= $feeMinor) {
        $effStatus = 'verified_paid';
    } elseif ($pendingMinor > 0) {
        $effStatus = 'payment_submitted';
    } elseif ($verifiedMinor > 0) {
        $effStatus = 'partially_paid';
    } elseif ($rejectedCount > 0) {
        $effStatus = 'rejected_payment';
    } else {
        $effStatus = 'unpaid';
    }

    return [
        'fee_minor'                => $feeMinor,
        'verified_paid_minor'      => $verifiedMinor,
        'waived_minor'             => $waivedMinor,
        'pending_allocated_minor'  => $pendingMinor,
        'outstanding_minor'        => $outstandingMinor,
        'allocatable_minor'        => $allocatableMinor,
        'fee_waived'               => $waived,
        'effective_payment_status' => $effStatus,
    ];
}

function recalculateCertificateRequestPaymentStatus(PDO $pdo, int $requestId, bool $lastWasRejected = false): string
{
    $stmt = $pdo->prepare('SELECT `certification_fee`, `fee_waived` FROM `certificate_requests` WHERE `id` = :id LIMIT 1 FOR UPDATE');
    $stmt->execute([':id' => $requestId]);
    $req = $stmt->fetch();
    if (!$req) {
        return 'unpaid';
    }
    $sum       = getCertificateRequestPaymentSummary($requestId, $pdo);
    $newStatus = (string)$sum['effective_payment_status'];
    if ($newStatus === 'unpaid' && $lastWasRejected) {
        $newStatus = 'rejected_payment';
    }

    $pdo->prepare('UPDATE `certificate_requests` SET `payment_status` = :ps WHERE `id` = :id')
        ->execute([':ps' => $newStatus, ':id' => $requestId]);
    return $newStatus;
}

function getInstituteOutstandingRequests(int $centreId): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare("
        SELECT cr.*,
               s.`student_id` AS student_code, COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS student_name,
               COALESCE(NULLIF(co.`title`, ''), co.`name`) AS course_name, co.`course_code`
        FROM `certificate_requests` cr
        INNER JOIN `students` s ON s.`id` = cr.`student_id`
        INNER JOIN `courses` co ON co.`id` = cr.`course_id`
        WHERE cr.`centre_id` = :cid
          AND cr.`status` != 'rejected'
          AND cr.`fee_waived` = 0
        ORDER BY cr.`id` DESC
    ");
    $stmt->execute([':cid' => $centreId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $sum = getCertificateRequestPaymentSummary((int)$r['id'], $pdo);
        if ($sum['outstanding_minor'] > 0) {
            $r['course_title']          = (string)$r['course_name'];
            $r['verified_paid_amount']  = minorUnitsToDecimal($sum['verified_paid_minor']);
            $r['verified_paid']         = $r['verified_paid_amount'];
            $r['pending_alloc_amount']  = minorUnitsToDecimal($sum['pending_allocated_minor']);
            $r['submitted_pending']     = $r['pending_alloc_amount'];
            $r['outstanding_amount']    = minorUnitsToDecimal($sum['outstanding_minor']);
            $r['allocatable_amount']    = minorUnitsToDecimal($sum['allocatable_minor']);
            $r['allocatable_minor']     = $sum['allocatable_minor'];
            $r['outstanding_minor']     = $sum['outstanding_minor'];
            $rows[] = $r;
        }
    }
    return $rows;
}

/**
 * Submit a manual certification payment with strict per-request allocation locking.
 * Supports single request, bulk multi-request, and partial payments.
 */
function submitInstitutePayment(
    int $centreId,
    array $data,
    ?string $proofFile = null,
    ?int $instAccountId = null,
    ?int $adminId = null
): array {
    if ($centreId <= 0) {
        return ['success' => false, 'message' => 'Invalid institute context.'];
    }
    $centre = getCentreById($centreId);
    if (!$centre || $centre['centre_type'] !== 'authorised_centre' || ($centre['auth_status'] ?? 'active') !== 'active' || (int)$centre['status'] !== 1) {
        return ['success' => false, 'message' => 'Institute authorization is not active.'];
    }

    $method = strtolower(str_replace(' ', '_', trim((string)($data['payment_method'] ?? ''))));
    if (!isset(VALID_INSTITUTE_PAYMENT_METHODS[$method])) {
        return ['success' => false, 'message' => 'Please select a valid payment method.'];
    }

    $payDate = trim((string)($data['payment_date'] ?? ''));
    if (!isValidDate($payDate) || $payDate > date('Y-m-d')) {
        return ['success' => false, 'message' => 'Valid payment date (not in the future) is required.'];
    }

    $txnRef = normalizeText($data['transaction_reference'] ?? '', 120);
    if (in_array($method, ['upi', 'bank_transfer'], true) && $txnRef === '') {
        return ['success' => false, 'message' => 'Transaction reference / UTR number is required for UPI and Bank Transfers.'];
    }

    $rawAmount = parseStrictDecimalAmount($data['amount'] ?? null);
    if ($rawAmount === null) {
        return ['success' => false, 'message' => 'Payment amount must be a valid decimal number.'];
    }
    $totalMinor = moneyToMinorUnits((string)$rawAmount);
    if ($totalMinor <= 0) {
        return ['success' => false, 'message' => 'Payment amount must be greater than zero.'];
    }

    $rawAllocs = (array)($data['allocations'] ?? []);
    $allocs    = [];
    $allocSum  = 0;
    foreach ($rawAllocs as $reqIdKey => $rawAllocAmt) {
        $rid = (int)$reqIdKey;
        if ($rid <= 0) {
            continue;
        }
        $parsedAmt = parseStrictDecimalAmount($rawAllocAmt);
        if ($parsedAmt === null) {
            return ['success' => false, 'message' => 'Invalid allocation amount specified.'];
        }
        $minor = moneyToMinorUnits((string)$parsedAmt);
        if ($minor < 0) {
            return ['success' => false, 'message' => 'Negative allocation amounts are not permitted.'];
        }
        if ($minor > 0) {
            $allocs[$rid] = $minor;
            $allocSum += $minor;
        }
    }

    if (empty($allocs)) {
        return ['success' => false, 'message' => 'Please allocate the payment amount to at least one certificate request.'];
    }
    if ($allocSum !== $totalMinor) {
        return ['success' => false, 'message' => 'Total allocated amount (₹' . minorUnitsToDecimal($allocSum) . ') must exactly match payment amount (₹' . minorUnitsToDecimal($totalMinor) . ').'];
    }

    $remarks      = normalizeText($data['remarks'] ?? '', 1000);
    $activeTxnKey = $txnRef !== '' ? strtolower($txnRef) : null;

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        if ($activeTxnKey !== null) {
            $dupTxn = $pdo->prepare('SELECT `id`, `payment_no` FROM `institute_payments` WHERE `active_txn_ref` = :t LIMIT 1 FOR UPDATE');
            $dupTxn->execute([':t' => $activeTxnKey]);
            $dupRow = $dupTxn->fetch();
            if ($dupRow) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Transaction reference "' . $txnRef . '" is already recorded under payment ' . $dupRow['payment_no'] . '.'];
            }
        }

        // Lock and validate every allocated certificate request
        $reqLock = $pdo->prepare('SELECT * FROM `certificate_requests` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        foreach ($allocs as $rid => $allocMinor) {
            $reqLock->execute([':id' => $rid]);
            $req = $reqLock->fetch();
            if (!$req) {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Certificate request #{$rid} not found."];
            }
            if ((int)$req['centre_id'] !== $centreId) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Cross-institute payment allocation is strictly forbidden.'];
            }
            if ($req['status'] === 'rejected' || (int)$req['fee_waived'] === 1) {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Request {$req['request_no']} is rejected or fee-waived and cannot accept payments."];
            }
            $sum = getCertificateRequestPaymentSummary($rid, $pdo);
            if ($allocMinor > $sum['allocatable_minor']) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => "Allocation of ₹" . minorUnitsToDecimal($allocMinor) . " for {$req['request_no']} exceeds remaining allocatable fee (₹" . minorUnitsToDecimal($sum['allocatable_minor']) . ").",
                ];
            }
        }

        $payNo = generateInstitutePaymentNo(null, $pdo);
        $insP  = $pdo->prepare("
            INSERT INTO `institute_payments`
            (`payment_no`, `centre_id`, `amount`, `payment_method`, `transaction_reference`, `active_txn_ref`, `payment_date`, `proof_path`, `status`, `submitted_by`, `submitted_by_admin_id`, `remarks`)
            VALUES
            (:pno, :cid, :amt, :method, :tref, :atref, :pdate, :proof, 'pending_verification', :sby, :sadmin, :rem)
        ");
        $insP->execute([
            ':pno'    => $payNo,
            ':cid'    => $centreId,
            ':amt'    => minorUnitsToDecimal($totalMinor),
            ':method' => $method,
            ':tref'   => $txnRef,
            ':atref'  => $activeTxnKey,
            ':pdate'  => $payDate,
            ':proof'  => $proofFile,
            ':sby'    => $instAccountId,
            ':sadmin' => $adminId,
            ':rem'    => $remarks !== '' ? $remarks : null,
        ]);
        $paymentId = (int)$pdo->lastInsertId();

        $insA = $pdo->prepare('INSERT INTO `institute_payment_allocations` (`payment_id`, `certificate_request_id`, `allocated_amount`) VALUES (:pid, :rid, :amt)');
        foreach ($allocs as $rid => $allocMinor) {
            $insA->execute([
                ':pid' => $paymentId,
                ':rid' => $rid,
                ':amt' => minorUnitsToDecimal($allocMinor),
            ]);
            recalculateCertificateRequestPaymentStatus($pdo, $rid, false);
        }

        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_payment_submitted',
                'institute_payment',
                $paymentId,
                "Institute {$centre['centre_code']} submitted payment {$payNo} (₹" . minorUnitsToDecimal($totalMinor) . ", {$method}) pending verification.",
                $adminId
            );
        }
        if (function_exists('createNotification')) {
            createNotification(
                'admin',
                null,
                'institute_payment_submitted',
                'Institute Payment Submitted for Verification',
                "{$centre['centre_name']} ({$centre['centre_code']}) submitted ₹" . minorUnitsToDecimal($totalMinor) . " ({$payNo}).",
                adminUrl('institute-payments/index.php?search=' . urlencode($payNo)),
                'institute_payment',
                $paymentId
            );
        }

        return ['success' => true, 'payment_id' => $paymentId, 'payment_no' => $payNo];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('submitInstitutePayment failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to submit payment. Please verify reference and allocations.'];
    }
}

function verifyInstitutePayment(int $paymentId, int $adminId, string $remarks = ''): array
{
    if ($paymentId <= 0) {
        return ['success' => false, 'message' => 'Invalid payment ID.'];
    }
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT ip.*, ce.`centre_code`, ce.`centre_name`
            FROM `institute_payments` ip
            INNER JOIN `centres` ce ON ce.`id` = ip.`centre_id`
            WHERE ip.`id` = :id
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':id' => $paymentId]);
        $pay = $stmt->fetch();
        if (!$pay) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Payment record not found.'];
        }
        if ($pay['status'] !== 'pending_verification') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only payments pending verification can be verified (current: ' . $pay['status'] . ').'];
        }

        $aStmt = $pdo->prepare('SELECT `certificate_request_id`, `allocated_amount` FROM `institute_payment_allocations` WHERE `payment_id` = :pid ORDER BY `certificate_request_id` ASC');
        $aStmt->execute([':pid' => $paymentId]);
        $allocRows = $aStmt->fetchAll();

        $reqLock = $pdo->prepare('SELECT `id`, `request_no`, `status`, `fee_waived`, `certification_fee`, `waived_amount` FROM `certificate_requests` WHERE `id` = :rid LIMIT 1 FOR UPDATE');
        foreach ($allocRows as $ar) {
            $rid        = (int)$ar['certificate_request_id'];
            $allocMinor = max(0, moneyToMinorUnits((string)$ar['allocated_amount']));
            $reqLock->execute([':rid' => $rid]);
            $crRow = $reqLock->fetch();
            if (!$crRow) {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Allocated certificate request #{$rid} no longer exists."];
            }
            if ((string)$crRow['status'] === 'rejected') {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Cannot verify payment: request {$crRow['request_no']} is rejected."];
            }
            if ((int)$crRow['fee_waived'] === 1) {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Cannot verify payment: request {$crRow['request_no']} already has an authorized fee waiver. Reject the pending payment instead."];
            }
            $curSum   = getCertificateRequestPaymentSummary($rid, $pdo);
            $remCap   = max(0, $curSum['fee_minor'] - $curSum['waived_minor'] - $curSum['verified_paid_minor']);
            if ($allocMinor > $remCap) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => "Cannot verify payment: allocation of ₹" . minorUnitsToDecimal($allocMinor) . " for {$crRow['request_no']} exceeds remaining payable fee (₹" . minorUnitsToDecimal($remCap) . ").",
                ];
            }
        }

        $receiptNo = generateInstituteReceiptNo(null, $pdo);
        $upd       = $pdo->prepare("
            UPDATE `institute_payments`
            SET `status` = 'verified',
                `verified_by` = :vid,
                `verified_at` = NOW(),
                `receipt_no` = :rcpt,
                `remarks` = COALESCE(NULLIF(:rem, ''), `remarks`)
            WHERE `id` = :id
        ");
        $upd->execute([
            ':vid'  => $adminId > 0 ? $adminId : null,
            ':rcpt' => $receiptNo,
            ':rem'  => mb_substr(trim($remarks), 0, 1000),
            ':id'   => $paymentId,
        ]);

        foreach ($allocRows as $ar) {
            recalculateCertificateRequestPaymentStatus($pdo, (int)$ar['certificate_request_id'], false);
        }

        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_payment_verified',
                'institute_payment',
                $paymentId,
                "Verified payment {$pay['payment_no']} (Receipt {$receiptNo}, ₹{$pay['amount']}) for {$pay['centre_code']}.",
                $adminId
            );
        }
        if (function_exists('createNotification')) {
            createNotification(
                'institute',
                (int)$pay['centre_id'],
                'institute_payment_verified',
                'Certification Payment Verified',
                "Payment {$pay['payment_no']} (₹{$pay['amount']}) verified. Receipt {$receiptNo} is ready.",
                instituteUrl('payments/receipt.php?id=' . $paymentId),
                'institute_payment',
                $paymentId
            );
        }

        return ['success' => true, 'receipt_no' => $receiptNo, 'payment_no' => $pay['payment_no']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('verifyInstitutePayment failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to verify payment.'];
    }
}

function rejectInstitutePayment(int $paymentId, int $adminId, string $reason): array
{
    $reason = trim($reason);
    if ($paymentId <= 0) {
        return ['success' => false, 'message' => 'Invalid payment ID.'];
    }
    if ($reason === '') {
        return ['success' => false, 'message' => 'A rejection reason is required.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT ip.*, ce.`centre_code`
            FROM `institute_payments` ip
            INNER JOIN `centres` ce ON ce.`id` = ip.`centre_id`
            WHERE ip.`id` = :id
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':id' => $paymentId]);
        $pay = $stmt->fetch();
        if (!$pay) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Payment record not found.'];
        }
        if ($pay['status'] !== 'pending_verification') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only pending payments can be rejected. Verified financial records must use Reversal.'];
        }

        $aStmt = $pdo->prepare('SELECT `certificate_request_id` FROM `institute_payment_allocations` WHERE `payment_id` = :pid');
        $aStmt->execute([':pid' => $paymentId]);
        $reqIds = array_map('intval', $aStmt->fetchAll(PDO::FETCH_COLUMN));

        $pdo->prepare("
            UPDATE `institute_payments`
            SET `status` = 'rejected',
                `active_txn_ref` = NULL,
                `verified_by` = :vid,
                `verified_at` = NOW(),
                `rejection_reason` = :reason
            WHERE `id` = :id
        ")->execute([
            ':vid'    => $adminId > 0 ? $adminId : null,
            ':reason' => mb_substr($reason, 0, 2000),
            ':id'     => $paymentId,
        ]);

        foreach ($reqIds as $rid) {
            recalculateCertificateRequestPaymentStatus($pdo, $rid, true);
        }

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('institute_payment_rejected', 'institute_payment', $paymentId, "Rejected payment {$pay['payment_no']} ({$pay['centre_code']}): {$reason}", $adminId);
        }
        if (function_exists('createNotification')) {
            createNotification('institute', (int)$pay['centre_id'], 'institute_payment_rejected', 'Certification Payment Rejected', "Payment {$pay['payment_no']} was rejected: {$reason}", instituteUrl('payments/index.php?search=' . urlencode((string)$pay['payment_no'])), 'institute_payment', $paymentId);
        }
        return ['success' => true, 'message' => 'Payment rejected.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('rejectInstitutePayment failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to reject payment.'];
    }
}

function reverseInstitutePayment(int $paymentId, int $adminId, string $reason): array
{
    $reason = trim($reason);
    if ($paymentId <= 0 || $reason === '') {
        return ['success' => false, 'message' => 'Payment ID and reversal reason are required.'];
    }
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM `institute_payments` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $paymentId]);
        $pay = $stmt->fetch();
        if (!$pay || $pay['status'] !== 'verified') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only verified payments can be reversed.'];
        }

        $aStmt = $pdo->prepare('
            SELECT cr.`id`, cr.`request_no`, cr.`status`
            FROM `institute_payment_allocations` ipa
            INNER JOIN `certificate_requests` cr ON cr.`id` = ipa.`certificate_request_id`
            WHERE ipa.`payment_id` = :pid
            FOR UPDATE
        ');
        $aStmt->execute([':pid' => $paymentId]);
        $linked = $aStmt->fetchAll();
        foreach ($linked as $lr) {
            if ($lr['status'] === 'issued') {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Cannot reverse payment: certificate already issued for {$lr['request_no']}. Revoke certificate first."];
            }
        }

        $pdo->prepare("
            UPDATE `institute_payments`
            SET `status` = 'reversed',
                `active_txn_ref` = NULL,
                `reversal_reason` = :reason
            WHERE `id` = :id
        ")->execute([':reason' => mb_substr($reason, 0, 2000), ':id' => $paymentId]);

        foreach ($linked as $lr) {
            recalculateCertificateRequestPaymentStatus($pdo, (int)$lr['id'], false);
        }

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('institute_payment_reversed', 'institute_payment', $paymentId, "Reversed verified payment {$pay['payment_no']}: {$reason}", $adminId);
        }
        return ['success' => true, 'message' => 'Verified payment marked as Reversed with audit trail.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('reverseInstitutePayment failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to reverse payment.'];
    }
}

function getInstitutePaymentById(int $paymentId, ?int $scopeCentreId = null): ?array
{
    if ($paymentId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT ip.*,
               ce.`centre_code`, ce.`centre_name`, ce.`address_line`, ce.`city`, ce.`state`, ce.`pincode`, ce.`phone`, ce.`email` AS centre_email,
               u.`name` AS verifier_name,
               ia.`username` AS submitted_by_username
        FROM `institute_payments` ip
        INNER JOIN `centres` ce ON ce.`id` = ip.`centre_id`
        LEFT JOIN `users` u ON u.`id` = ip.`verified_by`
        LEFT JOIN `institute_accounts` ia ON ia.`id` = ip.`submitted_by`
        WHERE ip.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $paymentId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    if ($scopeCentreId !== null && $scopeCentreId > 0 && (int)$row['centre_id'] !== $scopeCentreId) {
        return null;
    }

    $aStmt = $pdo->prepare('
        SELECT ipa.*, cr.`request_no`, cr.`certification_fee`, cr.`status` AS request_status, cr.`payment_status`,
               s.`student_id` AS student_code, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS student_name,
               COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name,
               COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_title,
               co.`course_code`
        FROM `institute_payment_allocations` ipa
        INNER JOIN `certificate_requests` cr ON cr.`id` = ipa.`certificate_request_id`
        INNER JOIN `students` s ON s.`id` = cr.`student_id`
        INNER JOIN `courses` co ON co.`id` = cr.`course_id`
        WHERE ipa.`payment_id` = :pid
        ORDER BY ipa.`id` ASC
    ');
    $aStmt->execute([':pid' => $paymentId]);
    $row['allocations'] = $aStmt->fetchAll();
    return $row;
}

function listInstitutePayments(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['centre_id']) && (int)$filters['centre_id'] > 0) {
        $where[] = 'ip.`centre_id` = :cid';
        $params[':cid'] = (int)$filters['centre_id'];
    }
    if (!empty($filters['status']) && $filters['status'] !== 'all') {
        $where[] = 'ip.`status` = :st';
        $stVal = (string)$filters['status'];
        $params[':st'] = ($stVal === 'pending') ? 'pending_verification' : $stVal;
    }
    if (!empty($filters['method']) && $filters['method'] !== 'all') {
        $where[] = 'ip.`payment_method` = :pm';
        $params[':pm'] = (string)$filters['method'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(ip.`payment_no` LIKE :s1 OR ip.`transaction_reference` LIKE :s2 OR COALESCE(ip.`receipt_no`, "") LIKE :s3 OR ce.`centre_name` LIKE :s4 OR ce.`centre_code` LIKE :s5 OR EXISTS (SELECT 1 FROM `institute_payment_allocations` ipa_s INNER JOIN `certificate_requests` cr_s ON cr_s.`id` = ipa_s.`certificate_request_id` WHERE ipa_s.`payment_id` = ip.`id` AND cr_s.`request_no` LIKE :s6))';
        for ($i = 1; $i <= 6; $i++) {
            $params[":s{$i}"] = $s;
        }
    }
    if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_from'])) {
        $where[] = 'ip.`payment_date` >= :df';
        $params[':df'] = (string)$filters['date_from'];
    }
    if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_to'])) {
        $where[] = 'ip.`payment_date` <= :dt';
        $params[':dt'] = (string)$filters['date_to'];
    }

    $whereSql  = implode(' AND ', $where);
    $fromSql   = 'FROM `institute_payments` ip INNER JOIN `centres` ce ON ce.`id` = ip.`centre_id` LEFT JOIN `users` u ON u.`id` = ip.`verified_by`';
    $countStmt = $pdo->prepare("SELECT COUNT(*) {$fromSql} WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "
        SELECT ip.*, ce.`centre_code`, ce.`centre_name`, u.`name` AS verifier_name,
               (SELECT COUNT(*) FROM `institute_payment_allocations` ipa WHERE ipa.`payment_id` = ip.`id`) AS allocated_requests_count
        {$fromSql}
        WHERE {$whereSql}
        ORDER BY FIELD(ip.`status`, 'pending_verification', 'verified', 'rejected', 'reversed'), ip.`id` DESC
        LIMIT :limit OFFSET :offset
    ";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function getInstitutePaymentStats(?int $centreId = null): array
{
    $pdo   = getPdo();
    $where = $centreId !== null && $centreId > 0 ? 'WHERE `centre_id` = :cid' : '';
    $stmt  = $pdo->prepare("
        SELECT COUNT(*) AS total_count,
               SUM(CASE WHEN `status` = 'pending_verification' THEN 1 ELSE 0 END) AS pending_count,
               COALESCE(SUM(CASE WHEN `status` = 'pending_verification' THEN `amount` ELSE 0 END), 0) AS pending_amount,
               SUM(CASE WHEN `status` = 'verified' THEN 1 ELSE 0 END) AS verified_count,
               COALESCE(SUM(CASE WHEN `status` = 'verified' THEN `amount` ELSE 0 END), 0) AS verified_amount,
               SUM(CASE WHEN `status` = 'rejected' THEN 1 ELSE 0 END) AS rejected_count,
               SUM(CASE WHEN `status` = 'reversed' THEN 1 ELSE 0 END) AS reversed_count
        FROM `institute_payments`
        {$where}
    ");
    if ($centreId !== null && $centreId > 0) {
        $stmt->execute([':cid' => $centreId]);
    } else {
        $stmt->execute();
    }
    $r = $stmt->fetch() ?: [];

    $outWhere = $centreId !== null && $centreId > 0 ? 'AND cr.`centre_id` = :cid' : '';
    $outStmt  = $pdo->prepare("
        SELECT COALESCE(SUM(GREATEST(0, cr.`certification_fee` - COALESCE(vp.`paid_sum`, 0))), 0) AS outstanding
        FROM `certificate_requests` cr
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS paid_sum
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = 'verified'
            GROUP BY ipa.`certificate_request_id`
        ) vp ON vp.`certificate_request_id` = cr.`id`
        WHERE cr.`status` != 'rejected' AND cr.`fee_waived` = 0 {$outWhere}
    ");
    if ($centreId !== null && $centreId > 0) {
        $outStmt->execute([':cid' => $centreId]);
    } else {
        $outStmt->execute();
    }
    $outstanding = (string)($outStmt->fetchColumn() ?: '0.00');

    return [
        'total_count'        => (int)($r['total_count'] ?? 0),
        'pending_count'      => (int)($r['pending_count'] ?? 0),
        'pending_amount'     => number_format((float)($r['pending_amount'] ?? 0), 2, '.', ''),
        'verified_count'     => (int)($r['verified_count'] ?? 0),
        'verified_amount'    => number_format((float)($r['verified_amount'] ?? 0), 2, '.', ''),
        'rejected_count'     => (int)($r['rejected_count'] ?? 0),
        'reversed_count'     => (int)($r['reversed_count'] ?? 0),
        'outstanding_amount' => number_format((float)$outstanding, 2, '.', ''),
    ];
}
