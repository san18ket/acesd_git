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

function getGlobalCertificationCharge(?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    try {
        $stmt = $pdo->prepare("SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = 'global_certification_charge' LIMIT 1");
        $stmt->execute();
        $val = $stmt->fetchColumn();
        if ($val !== false && is_numeric($val)) {
            $minor = max(0, moneyToMinorUnits((string)$val));
            return minorUnitsToDecimal($minor);
        }
    } catch (Throwable $e) {
        // Fallback if app_settings not yet created
    }
    return '500.00';
}

function updateGlobalCertificationCharge(string $rawCharge, int $adminId): array
{
    $val = parseStrictDecimalAmount($rawCharge);
    if ($val === null) {
        return ['success' => false, 'message' => 'Certification charge must be a valid non-negative decimal amount.'];
    }
    $minor = moneyToMinorUnits((string)$val);
    if ($minor < 0) {
        return ['success' => false, 'message' => 'Certification charge cannot be negative.'];
    }
    if ($minor > 10000000) {
        return ['success' => false, 'message' => 'Certification charge must not exceed ₹1,00,000.00.'];
    }
    $dec = minorUnitsToDecimal($minor);
    $pdo = getPdo();
    $stmt = $pdo->prepare("
        INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_by`)
        VALUES ('global_certification_charge', :val, :uid)
        ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_by` = VALUES(`updated_by`)
    ");
    $ok = $stmt->execute([
        ':val' => $dec,
        ':uid' => $adminId > 0 ? $adminId : null,
    ]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('global_certification_charge_updated', 'app_setting', null, "Updated global certification charge to ₹{$dec} per student per course certificate.", $adminId);
    }
    return ['success' => $ok, 'charge' => $dec, 'message' => $ok ? "Global certification charge updated to ₹{$dec}." : 'Unable to update global certification charge.'];
}

function getOfficialAcesdPaymentInstructions(): array
{
    $company = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
    $compName = !empty($company['name']) ? (string)$company['name'] : 'ACESD';
    $compEmail = !empty($company['email']) ? (string)$company['email'] : '';
    $compMobile = !empty($company['mobile']) ? (string)$company['mobile'] : '';
    return [
        'payee_name'   => $compName,
        'methods'      => VALID_INSTITUTE_PAYMENT_METHODS,
        'instructions' => [
            'Transfer the exact payable amount (or approved partial installment) using UPI, NEFT/IMPS/RTGS, or Cash Deposit to the official ACESD account.',
            'Enter the exact UTR / Transaction Reference Number and upload a clear screenshot or receipt (JPG, PNG, WEBP, or PDF).',
            'Payments remain Pending Verification until confirmed by ACESD Finance. Only verified payments count toward certificate issuance.',
        ],
        'support_email'  => $compEmail,
        'support_mobile' => $compMobile,
    ];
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
    } elseif ($verifiedMinor >= $feeMinor) {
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
    if (empty($data['allow_empty_txn_ref']) && in_array($method, ['upi', 'bank_transfer'], true) && $txnRef === '') {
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
                adminUrl('institute-payments/view.php?centre_id=' . $centreId . '&tab=payments'),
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
            createNotification(
                'institute',
                (int)$pay['centre_id'],
                'institute_payment_rejected',
                'Certification Payment Rejected',
                "Payment {$pay['payment_no']} was rejected: {$reason}",
                instituteUrl('payments/index.php?tab=payments'),
                'institute_payment',
                $paymentId
            );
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
        if (function_exists('createNotification')) {
            // Notify institute
            createNotification(
                'institute',
                (int)$pay['centre_id'],
                'institute_payment_reversed',
                'Certification Payment Reversed',
                "Verified payment {$pay['payment_no']} (₹{$pay['amount']}) has been reversed. Reason: {$reason}",
                adminUrl('institute-payments/view.php?centre_id=' . (int)$pay['centre_id'] . '&tab=payments'),
                'institute_payment',
                $paymentId
            );
            // Notify admin
            createNotification(
                'admin',
                null,
                'institute_payment_reversed',
                'Certification Payment Reversed',
                "Verified payment {$pay['payment_no']} (₹{$pay['amount']}) for {$pay['centre_code']} has been reversed.",
                adminUrl('institute-payments/view.php?centre_id=' . (int)$pay['centre_id'] . '&tab=payments'),
                'institute_payment',
                $paymentId
            );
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

/**
 * Institute-wise payment listing with consolidated financials per institute.
 * Uses the authoritative calculation based on student_courses enrollments.
 */
function listInstitutePaymentSummaries(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $search       = trim((string)($filters['search'] ?? ''));
    $centreId     = (int)($filters['centre_id'] ?? 0);
    $statusFilter = trim((string)($filters['status'] ?? 'all'));
    $sortBy       = trim((string)($filters['sort'] ?? 'received_desc'));
    $showZeroPay  = !empty($filters['show_zero']);

    // Base WHERE conditions for centres
    $whereCentre = ['ce.`centre_type` = "authorised_centre"', 'ce.`status` = 1', 'ce.`auth_status` = "active"'];
    $params = [];

    if ($centreId > 0) {
        $whereCentre[] = 'ce.`id` = :cid';
        $params[':cid'] = $centreId;
    }

    if ($search !== '') {
        $s = '%' . $search . '%';
        $whereCentre[] = '(ce.`centre_name` LIKE :s1 OR ce.`centre_code` LIKE :s2)';
        $params[':s1'] = $params[':s2'] = $s;
    }

    $whereCentreSql = implode(' AND ', $whereCentre);

    // Authoritative financial aggregation subquery based on student_courses (eligible enrollments)
    $financialSubquery = "
        SELECT 
            sc.`centre_id`,
            -- Total fees from enrollment certification_charge snapshots
            SUM(sc.`certification_charge`) AS total_fees,
            -- Verified payments from certificate_requests linked to these enrolments
            COALESCE(SUM(vp.verified_paid), 0) AS total_received,
            -- Pending verification payments
            COALESCE(SUM(pp.pending_alloc), 0) AS pending_verification,
            -- Waived amounts from certificate_requests
            COALESCE(SUM(CASE WHEN cr.fee_waived = 1 THEN COALESCE(cr.waived_amount, 0) ELSE 0 END), 0) AS waived_amount,
            -- Outstanding after verified payments and waivers
            COALESCE(SUM(GREATEST(0, sc.`certification_charge` - COALESCE(vp.verified_paid, 0) - CASE WHEN cr.fee_waived = 1 THEN COALESCE(cr.waived_amount, 0) ELSE 0 END)), 0) AS pending_amount,
            -- First/last verified payment dates
            MIN(vp.first_verified_payment_date) AS first_payment_date,
            MAX(vp.last_verified_payment_date) AS last_payment_date,
            -- Student-level classifications (count distinct students per category)
            COUNT(DISTINCT sc.student_id) AS total_students,
            SUM(CASE 
                WHEN sc.student_id IS NOT NULL 
                 AND COALESCE(student_financial.pending_minor, 0) = 0 
                 AND COALESCE(student_financial.waived_minor, 0) = 0
                 AND COALESCE(student_financial.fees_minor, 0) > 0
                THEN 1 ELSE 0 END) AS paid_students,
            SUM(CASE 
                WHEN sc.student_id IS NOT NULL 
                 AND COALESCE(student_financial.pending_minor, 0) = 0 
                 AND COALESCE(student_financial.waived_minor, 0) > 0
                 AND COALESCE(student_financial.fees_minor, 0) > 0
                THEN 1 ELSE 0 END) AS settled_waiver_students,
            SUM(CASE 
                WHEN sc.student_id IS NOT NULL 
                 AND COALESCE(student_financial.paid_minor, 0) > 0
                 AND COALESCE(student_financial.pending_minor, 0) > 0
                 AND COALESCE(student_financial.fees_minor, 0) > 0
                THEN 1 ELSE 0 END) AS partial_students,
            SUM(CASE 
                WHEN sc.student_id IS NOT NULL 
                 AND COALESCE(student_financial.paid_minor, 0) = 0
                 AND COALESCE(student_financial.waived_minor, 0) = 0
                 AND COALESCE(student_financial.fees_minor, 0) > 0
                THEN 1 ELSE 0 END) AS unpaid_students,
            SUM(CASE 
                WHEN sc.student_id IS NOT NULL 
                 AND COALESCE(student_financial.paid_minor, 0) = 0
                 AND COALESCE(student_financial.waived_minor, 0) > 0
                 AND COALESCE(student_financial.fees_minor, 0) > 0
                THEN 1 ELSE 0 END) AS waived_students,
            SUM(CASE 
                WHEN sc.student_id IS NOT NULL 
                 AND COALESCE(student_financial.fees_minor, 0) = 0
                THEN 1 ELSE 0 END) AS no_fee_students
        FROM `student_courses` sc
        INNER JOIN `students` s ON s.`id` = sc.`student_id`
        INNER JOIN `courses` co ON co.`id` = sc.`course_id`
        LEFT JOIN `certificate_requests` cr ON cr.`student_course_id` = sc.`id` AND cr.`status` != 'rejected'
        LEFT JOIN (
            SELECT 
                ipa.certificate_request_id,
                SUM(ipa.allocated_amount) AS verified_paid,
                MIN(ip.payment_date) AS first_verified_payment_date,
                MAX(ip.payment_date) AS last_verified_payment_date
            FROM institute_payment_allocations ipa
            INNER JOIN institute_payments ip ON ip.id = ipa.payment_id
            WHERE ip.status = 'verified'
            GROUP BY ipa.certificate_request_id
        ) vp ON vp.certificate_request_id = cr.id
        LEFT JOIN (
            SELECT 
                ipa.certificate_request_id,
                SUM(ipa.allocated_amount) AS pending_alloc
            FROM institute_payment_allocations ipa
            INNER JOIN institute_payments ip ON ip.id = ipa.payment_id
            WHERE ip.status = 'pending_verification'
            GROUP BY ipa.certificate_request_id
        ) pp ON pp.certificate_request_id = cr.id
        LEFT JOIN (
            -- Pre-aggregate per-student financials for classification
            SELECT 
                sc2.`student_id` AS student_id,
                SUM(sc2.`certification_charge`) AS fees_minor,
                SUM(COALESCE(vp2.verified_paid, 0)) AS paid_minor,
                SUM(GREATEST(0, sc2.`certification_charge` - COALESCE(vp2.verified_paid, 0) - CASE WHEN cr2.fee_waived = 1 THEN COALESCE(cr2.waived_amount, 0) ELSE 0 END)) AS pending_minor,
                SUM(CASE WHEN cr2.fee_waived = 1 THEN COALESCE(cr2.waived_amount, 0) ELSE 0 END) AS waived_minor
            FROM `student_courses` sc2
            INNER JOIN `students` s2 ON s2.`id` = sc2.`student_id`
            LEFT JOIN `certificate_requests` cr2 ON cr2.`student_course_id` = sc2.`id` AND cr2.`status` != 'rejected'
            LEFT JOIN (
                SELECT ipa.certificate_request_id, SUM(ipa.allocated_amount) AS verified_paid
                FROM institute_payment_allocations ipa
                INNER JOIN institute_payments ip ON ip.id = ipa.payment_id
                WHERE ip.status = 'verified'
                GROUP BY ipa.certificate_request_id
            ) vp2 ON vp2.certificate_request_id = cr2.id
            WHERE sc2.status IN ('active', 'completed', 'certified')
              AND sc2.certification_charge IS NOT NULL
              AND sc2.certification_charge > 0
            GROUP BY sc2.`student_id`
        ) student_financial ON student_financial.student_id = sc.`student_id`
        WHERE sc.status IN ('active', 'completed', 'certified')
          AND sc.certification_charge IS NOT NULL
          AND sc.certification_charge > 0
        GROUP BY sc.centre_id
    ";

    // Status HAVING clause - map to new column names
    $statusHaving = '';
    if ($statusFilter === 'fully_paid') {
        $statusHaving = 'HAVING pending_amount = 0 AND pending_verification = 0 AND total_fees > 0';
    } elseif ($statusFilter === 'payment_pending') {
        $statusHaving = 'HAVING pending_amount > 0 AND pending_verification = 0';
    } elseif ($statusFilter === 'pending_verification') {
        $statusHaving = 'HAVING pending_verification > 0';
    } elseif ($statusFilter === 'no_payments') {
        $statusHaving = 'HAVING total_received = 0 AND pending_verification = 0 AND total_fees > 0';
    }

    $sortSql = match ($sortBy) {
        'received_desc' => 'total_received DESC',
        'received_asc'  => 'total_received ASC',
        'pending_desc'  => 'pending_amount DESC',
        'pending_asc'   => 'pending_amount ASC',
        'name_asc'      => 'ce.`centre_name` ASC',
        'name_desc'     => 'ce.`centre_name` DESC',
        default         => 'total_received DESC',
    };

    // Count query - count distinct institutes
    $countSql = "
        SELECT COUNT(DISTINCT ce.id)
        FROM `centres` ce
        LEFT JOIN ({$financialSubquery}) fi ON fi.centre_id = ce.id
        WHERE {$whereCentreSql}
    ";
    if ($statusHaving) {
        $countSql = "
            SELECT COUNT(*)
            FROM (
                SELECT ce.id
                FROM `centres` ce
                LEFT JOIN ({$financialSubquery}) fi ON fi.centre_id = ce.id
                WHERE {$whereCentreSql}
                {$statusHaving}
            ) t
        ";
    }
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    // Main query
    $selectSql = "
        SELECT ce.`id` AS centre_id,
               ce.`centre_code`,
               ce.`centre_name`,
               ce.`city`,
               ce.`state`,
               ce.`auth_status`,
               COALESCE(fi.total_fees, 0) AS total_fees,
               COALESCE(fi.total_received, 0) AS total_received,
               COALESCE(fi.pending_verification, 0) AS pending_verification,
               COALESCE(fi.waived_amount, 0) AS waived_amount,
               COALESCE(fi.pending_amount, 0) AS pending_amount,
               COALESCE(fi.total_students, 0) AS total_students,
               COALESCE(fi.paid_students, 0) AS paid_students,
               COALESCE(fi.settled_waiver_students, 0) AS settled_waiver_students,
               COALESCE(fi.partial_students, 0) AS partial_students,
               COALESCE(fi.unpaid_students, 0) AS unpaid_students,
               COALESCE(fi.waived_students, 0) AS waived_students,
               COALESCE(fi.no_fee_students, 0) AS no_fee_students,
               fi.first_payment_date,
               fi.last_payment_date
        FROM `centres` ce
        LEFT JOIN ({$financialSubquery}) fi ON fi.centre_id = ce.id
        WHERE {$whereCentreSql}
    ";

    if ($statusHaving) {
        $selectSql .= " {$statusHaving}";
    }

    $selectSql .= " ORDER BY {$sortSql} LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($selectSql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Process rows for display
    foreach ($rows as &$r) {
        $r['total_fees']            = number_format((float)($r['total_fees'] ?? 0), 2, '.', '');
        $r['total_received']        = number_format((float)($r['total_received'] ?? 0), 2, '.', '');
        $r['pending_verification']  = number_format((float)($r['pending_verification'] ?? 0), 2, '.', '');
        $r['waived_amount']         = number_format((float)($r['waived_amount'] ?? 0), 2, '.', '');
        $r['pending_amount']        = number_format((float)($r['pending_amount'] ?? 0), 2, '.', '');
        $r['total_received_raw']    = (float)($r['total_received'] ?? 0);
        $r['pending_amount_raw']    = (float)($r['pending_amount'] ?? 0);
        $r['pending_verification_raw'] = (float)($r['pending_verification'] ?? 0);
        $r['paid_students']         = (int)($r['paid_students'] ?? 0);
        $r['settled_waiver_students'] = (int)($r['settled_waiver_students'] ?? 0);
        $r['partial_students']      = (int)($r['partial_students'] ?? 0);
        $r['unpaid_students']       = (int)($r['unpaid_students'] ?? 0);
        $r['waived_students']       = (int)($r['waived_students'] ?? 0);
        $r['no_fee_students']       = (int)($r['no_fee_students'] ?? 0);
        $r['total_students']        = (int)($r['total_students'] ?? 0);
        $r['first_payment_date']    = $r['first_payment_date'] ?? null;
        $r['last_payment_date']     = $r['last_payment_date'] ?? null;
    }

    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
}

/**
 * Calculate authoritative financial data for an institute based on eligible student-course enrollments.
 * This is the single source of truth for all financial calculations.
 * 
 * Authoritative source: student_courses where status IN ('active', 'completed', 'certified') 
 * (enrollments with approved certification_charge snapshots after enrollment approval).
 * Each enrollment's certification_charge snapshot is the fee basis.
 * 
 * @param PDO $pdo
 * @param int $centreId
 * @return array|null Returns null if centre not found/invalid
 */
function calculateInstituteFinancials(PDO $pdo, int $centreId): ?array
{
    $centre = getCentreById($centreId);
    if (!$centre || $centre['centre_type'] !== 'authorised_centre') {
        return null;
    }

    // Step 1: Get all eligible enrollments (active, completed, or certified) with their certification charge snapshots
    // These represent the authoritative fee obligations (including zero-fee enrollments)
    // Active enrollments are included because they have approved certification_charge snapshots after enrollment approval
    $enrolStmt = $pdo->prepare("
        SELECT 
            sc.`id` AS enrolment_id,
            sc.`student_id`,
            sc.`course_id`,
            sc.`certification_charge`,
            sc.`status` AS enrolment_status,
            sc.`certification_status`,
            s.`student_id` AS student_code,
            COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS student_name,
            co.`title` AS course_title,
            co.`course_code`,
            cr.`id` AS request_id,
            cr.`certification_fee` AS request_fee,
            cr.`fee_waived`,
            cr.`waived_amount`,
            cr.`payment_status` AS request_payment_status,
            cr.`status` AS request_status
        FROM `student_courses` sc
        INNER JOIN `students` s ON s.`id` = sc.`student_id`
        INNER JOIN `courses` co ON co.`id` = sc.`course_id`
        LEFT JOIN `certificate_requests` cr ON cr.`student_course_id` = sc.`id` AND cr.`status` != 'rejected'
        WHERE sc.`centre_id` = :cid
          AND sc.`status` IN ('active', 'completed', 'certified')
          AND sc.`certification_charge` IS NOT NULL
        ORDER BY sc.`student_id`, sc.`id`
    ");
    $enrolStmt->execute([':cid' => $centreId]);
    $enrolments = $enrolStmt->fetchAll();

    if (empty($enrolments)) {
        // No eligible enrollments
        return [
            'overview' => [
                'total_fees' => '0.00',
                'total_received' => '0.00',
                'pending_verification' => '0.00',
                'waived_amount' => '0.00',
                'pending_amount' => '0.00',
                'total_students' => 0,
                'paid_students' => 0,
                'partial_students' => 0,
                'unpaid_students' => 0,
                'waived_students' => 0,
                'settled_waiver_students' => 0,
                'no_fee_students' => 0,
                'first_payment_date' => null,
                'last_payment_date' => null,
            ],
            'students' => [],
            'payment_history' => [],
            'pending_students' => [],
        ];
    }

    // Step 2: Get verified payment allocations per certificate_request_id
    $requestIds = array_values(array_unique(array_filter(array_column($enrolments, 'request_id'))));
    $verifiedPayments = [];
    $pendingPayments = [];
    $firstPaymentDate = null;
    $lastPaymentDate = null;

    if (!empty($requestIds)) {
        $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
        $vpStmt = $pdo->prepare("
            SELECT 
                ipa.`certificate_request_id`,
                SUM(ipa.`allocated_amount`) AS verified_paid,
                MIN(ip.`payment_date`) AS first_verified_payment_date,
                MAX(ip.`payment_date`) AS last_verified_payment_date
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ipa.`certificate_request_id` IN ($placeholders)
              AND ip.`status` = 'verified'
            GROUP BY ipa.`certificate_request_id`
        ");
        $vpStmt->execute($requestIds);
        foreach ($vpStmt->fetchAll() as $row) {
            $verifiedPayments[(int)$row['certificate_request_id']] = [
                'verified_paid' => moneyToMinorUnits((string)$row['verified_paid']),
                'first_verified_payment_date' => $row['first_verified_payment_date'],
                'last_verified_payment_date' => $row['last_verified_payment_date'],
            ];
            if ($row['first_verified_payment_date']) {
                $firstPaymentDate = $firstPaymentDate ? min($firstPaymentDate, $row['first_verified_payment_date']) : $row['first_verified_payment_date'];
            }
            if ($row['last_verified_payment_date']) {
                $lastPaymentDate = $lastPaymentDate ? max($lastPaymentDate, $row['last_verified_payment_date']) : $row['last_verified_payment_date'];
            }
        }

        $ppStmt = $pdo->prepare("
            SELECT 
                ipa.`certificate_request_id`,
                SUM(ipa.`allocated_amount`) AS pending_alloc
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ipa.`certificate_request_id` IN ($placeholders)
              AND ip.`status` = 'pending_verification'
            GROUP BY ipa.`certificate_request_id`
        ");
        $ppStmt->execute($requestIds);
        foreach ($ppStmt->fetchAll() as $row) {
            $pendingPayments[(int)$row['certificate_request_id']] = moneyToMinorUnits((string)$row['pending_alloc']);
        }
    }

    // Step 3: Calculate per-enrollment financials using minor units
    // We track per-student aggregations
    $students = [];
    $totalFeesMinor = 0;
    $totalReceivedMinor = 0;
    $totalPendingVerificationMinor = 0;
    $totalWaivedMinor = 0;
    $totalPendingMinor = 0;

    foreach ($enrolments as $enr) {
        $studentId = (int)$enr['student_id'];
        $enrolmentId = (int)$enr['enrolment_id'];
        $requestId = $enr['request_id'] !== null ? (int)$enr['request_id'] : null;

        // Authoritative fee from enrollment snapshot (minor units)
        $feeMinor = max(0, moneyToMinorUnits((string)$enr['certification_charge']));

        // Waiver info from certificate request (if exists)
        $feeWaived = $requestId !== null && (int)$enr['fee_waived'] === 1;
        $waivedAmountMinor = $feeWaived ? max(0, moneyToMinorUnits((string)($enr['waived_amount'] ?? '0'))) : 0;

        // Verified payments for this request (if exists)
        $verifiedMinor = 0;
        $pendingMinor = 0;
        if ($requestId !== null) {
            $verifiedMinor = $verifiedPayments[$requestId]['verified_paid'] ?? 0;
            $pendingMinor = $pendingPayments[$requestId] ?? 0;
        }

        // Outstanding after verified payments and waivers
        $outstandingMinor = max(0, $feeMinor - $verifiedMinor - $waivedAmountMinor);

        // Initialize student record
        if (!isset($students[$studentId])) {
            $students[$studentId] = [
                'student_db_id' => $studentId,
                'student_code' => $enr['student_code'],
                'student_name' => $enr['student_name'],
                'enrolments' => [],
                'total_fees_minor' => 0,
                'total_paid_minor' => 0,
                'total_pending_minor' => 0,
                'total_waived_minor' => 0,
                'total_pending_verification_minor' => 0,
                'status' => 'unpaid',
            ];
        }

        // Add enrolment to student
        $lastVerifiedDate = $requestId !== null ? ($verifiedPayments[$requestId]['last_verified_payment_date'] ?? null) : null;
        $enrolmentData = [
            'enrolment_id' => $enrolmentId,
            'request_id' => $requestId,
            'course_title' => $enr['course_title'],
            'course_code' => $enr['course_code'],
            'cert_fee' => minorUnitsToDecimal($feeMinor),
            'fee_minor' => $feeMinor,
            'fee_waived' => $feeWaived,
            'waived_minor' => $waivedAmountMinor,
            'verified_paid_minor' => $verifiedMinor,
            'pending_alloc_minor' => $pendingMinor,
            'outstanding_minor' => $outstandingMinor,
            'enrolment_status' => $enr['enrolment_status'],
            'certification_status' => $enr['certification_status'],
            'last_verified_payment_date' => $lastVerifiedDate,
        ];
        $students[$studentId]['enrolments'][] = $enrolmentData;

        // Aggregate per student
        $students[$studentId]['total_fees_minor'] += $feeMinor;
        $students[$studentId]['total_paid_minor'] += $verifiedMinor;
        $students[$studentId]['total_pending_minor'] += $outstandingMinor;
        $students[$studentId]['total_waived_minor'] += $waivedAmountMinor;
        $students[$studentId]['total_pending_verification_minor'] += $pendingMinor;

        // Aggregate totals
        $totalFeesMinor += $feeMinor;
        $totalReceivedMinor += $verifiedMinor;
        $totalPendingVerificationMinor += $pendingMinor;
        $totalWaivedMinor += $waivedAmountMinor;
        $totalPendingMinor += $outstandingMinor;
    }

    // Step 4: Determine per-student status
    $paidStudents = 0;
    $partialStudents = 0;
    $unpaidStudents = 0;
    $waivedStudents = 0;
    $noFeeStudents = 0;
    $settledWaiverStudents = 0;

    foreach ($students as &$stu) {
        $fees = $stu['total_fees_minor'];
        $paid = $stu['total_paid_minor'];
        $pending = $stu['total_pending_minor'];
        $waived = $stu['total_waived_minor'];

        if ($fees > 0) {
            if ($pending === 0 && $waived === 0) {
                // Fully paid, no waivers
                $stu['status'] = 'paid';
                $paidStudents++;
            } elseif ($pending === 0 && $waived > 0 && $paid > 0) {
                // Settled with waiver (partial payment + waiver covers full fee)
                $stu['status'] = 'settled_with_waiver';
                $settledWaiverStudents++;
            } elseif ($pending === 0 && $waived > 0 && $paid === 0) {
                // Fully waived (no payments, but waiver covers full fee)
                $stu['status'] = 'waived';
                $waivedStudents++;
            } elseif ($paid > 0) {
                // Partially paid
                $stu['status'] = 'partial';
                $partialStudents++;
            } elseif ($waived > 0) {
                // Partially waived but still has outstanding (should be rare)
                $stu['status'] = 'partial';
                $partialStudents++;
            } else {
                // Unpaid
                $stu['status'] = 'unpaid';
                $unpaidStudents++;
            }
        } else {
            $stu['status'] = 'no_fee';
            $noFeeStudents++;
        }

        // Convert minor units to decimal strings for display
        $stu['total_fees'] = number_format((float)($stu['total_fees_minor'] / 100), 2, '.', '');
        $stu['total_paid'] = number_format((float)($stu['total_paid_minor'] / 100), 2, '.', '');
        $stu['total_pending'] = number_format((float)($stu['total_pending_minor'] / 100), 2, '.', '');
        $stu['waived_total'] = number_format((float)($stu['total_waived_minor'] / 100), 2, '.', '');
        $stu['pending_verification'] = number_format((float)($stu['total_pending_verification_minor'] / 100), 2, '.', '');
    }

    // Step 5: Build pending students list (enrolments with outstanding > 0 and not waived)
    $pendingStudents = [];
    foreach ($students as $stu) {
        foreach ($stu['enrolments'] as $enr) {
            if ($enr['outstanding_minor'] > 0 && !$enr['fee_waived']) {
                $pendingStudents[] = [
                    'student_db_id' => $stu['student_db_id'],
                    'student_name' => $stu['student_name'],
                    'student_code' => $stu['student_code'],
                    'course_title' => $enr['course_title'],
                    'course_code' => $enr['course_code'],
                    'total_fees' => $enr['cert_fee'],
                    'paid_amount' => minorUnitsToDecimal((int)$enr['verified_paid_minor']),
                    'pending_amount' => minorUnitsToDecimal((int)$enr['outstanding_minor']),
                    'status' => $enr['fee_waived'] ? 'waived' : ($enr['verified_paid_minor'] > 0 ? 'partial' : 'unpaid'),
                    'request_id' => $enr['request_id'],
                    'fee_waived' => $enr['fee_waived'],
                    'waived_amount' => minorUnitsToDecimal((int)$enr['waived_minor']),
                    'official_cert' => '',
                    'issue_date' => '',
                    'delivery_status' => '',
                    'grade' => '',
                    'completion_date' => '',
                    'last_payment_date' => $enr['request_id'] !== null ? ($verifiedPayments[$enr['request_id']]['last_verified_payment_date'] ?? null) : null,
                ];
            }
        }
    }

    // Step 6: Get payment history
    $payHistStmt = $pdo->prepare("
        SELECT ip.*, 
               COUNT(ipa.id) AS allocation_count,
               GROUP_CONCAT(COALESCE(cr.request_no, '')) AS request_nos
        FROM institute_payments ip
        LEFT JOIN institute_payment_allocations ipa ON ipa.payment_id = ip.id
        LEFT JOIN certificate_requests cr ON cr.id = ipa.certificate_request_id
        WHERE ip.centre_id = :cid
        GROUP BY ip.id
        ORDER BY ip.payment_date DESC, ip.id DESC
    ");
    $payHistStmt->execute([':cid' => $centreId]);
    $paymentHistory = $payHistStmt->fetchAll();

    foreach ($paymentHistory as &$ph) {
        $ph['amount'] = number_format((float)$ph['amount'], 2, '.', '');
    }

    // Step 7: Build overview
    $overview = [
        'total_fees' => number_format((float)($totalFeesMinor / 100), 2, '.', ''),
        'total_received' => number_format((float)($totalReceivedMinor / 100), 2, '.', ''),
        'pending_verification' => number_format((float)($totalPendingVerificationMinor / 100), 2, '.', ''),
        'waived_amount' => number_format((float)($totalWaivedMinor / 100), 2, '.', ''),
        'pending_amount' => number_format((float)($totalPendingMinor / 100), 2, '.', ''),
        'total_students' => count($students),
        'paid_students' => $paidStudents,
        'partial_students' => $partialStudents,
        'unpaid_students' => $unpaidStudents,
        'waived_students' => $waivedStudents,
        'settled_waiver_students' => $settledWaiverStudents,
        'no_fee_students' => $noFeeStudents,
        'first_payment_date' => $firstPaymentDate,
        'last_payment_date' => $lastPaymentDate,
    ];

    return [
        'centre' => $centre,
        'overview' => $overview,
        'students' => $students,
        'payment_history' => $paymentHistory,
        'pending_students' => $pendingStudents,
    ];
}

/**
 * Get detailed financial data for a specific institute.
 * Uses the authoritative calculation from calculateInstituteFinancials().
 */
function getInstituteFinancialDetails(int $centreId): ?array
{
    $pdo = getPdo();
    return calculateInstituteFinancials($pdo, $centreId);
}

/**
 * Student payment details for modal/details view.
 */
function getStudentPaymentDetails(int $centreId, int $studentDbId, int $requestId): ?array
{
    $pdo = getPdo();
    $stmt = $pdo->prepare("
        SELECT cr.*, s.student_id, COALESCE(NULLIF(s.full_name, ''), s.name) AS student_name,
               co.title AS course_title, co.course_code,
               cert.certificate_id AS official_cert_code, cert.issue_date AS cert_issue_date,
               cert.delivery_status, cert.delivered_at, cert.grade,
               COALESCE(vp.verified_paid, 0) AS verified_paid,
               COALESCE(pp.pending_alloc, 0) AS pending_alloc,
               pp.first_pending_date, pp.first_pending_no
        FROM certificate_requests cr
        INNER JOIN students s ON s.id = cr.student_id
        INNER JOIN courses co ON co.id = cr.course_id
        LEFT JOIN certificates cert ON cert.id = cr.certificate_id
        LEFT JOIN (
            SELECT ipa.certificate_request_id, SUM(ipa.allocated_amount) AS verified_paid
            FROM institute_payment_allocations ipa
            INNER JOIN institute_payments ip ON ip.id = ipa.payment_id
            WHERE ip.status = 'verified'
            GROUP BY ipa.certificate_request_id
        ) vp ON vp.certificate_request_id = cr.id
        LEFT JOIN (
            SELECT ipa.certificate_request_id, SUM(ipa.allocated_amount) AS pending_alloc,
                   MIN(ip.payment_date) AS first_pending_date, MIN(ip.payment_no) AS first_pending_no
            FROM institute_payment_allocations ipa
            INNER JOIN institute_payments ip ON ip.id = ipa.payment_id
            WHERE ip.status = 'pending_verification'
            GROUP BY ipa.certificate_request_id
        ) pp ON pp.certificate_request_id = cr.id
        WHERE cr.centre_id = :cid AND cr.student_id = :sid AND cr.id = :rid
        LIMIT 1
    ");
    $stmt->execute([':cid' => $centreId, ':sid' => $studentDbId, ':rid' => $requestId]);
    $row = $stmt->fetch();
    if (!$row) return null;

    // Payment allocations for this request
    $stmt = getPdo()->prepare("
        SELECT ipa.*, ip.payment_no, ip.payment_date, ip.amount, ip.payment_method,
               ip.transaction_reference, ip.receipt_no, ip.status, ip.verified_at,
               ip.verified_by, u.name AS verifier_name, ip.proof_path
        FROM institute_payment_allocations ipa
        INNER JOIN institute_payments ip ON ip.id = ipa.payment_id
        LEFT JOIN users u ON u.id = ip.verified_by
        WHERE ipa.certificate_request_id = :rid
        ORDER BY ip.payment_date DESC, ip.id DESC
    ");
    $stmt->execute([':rid' => $requestId]);
    $allocations = $stmt->fetchAll();

    // Payment history for this student across all requests
    $stmt = getPdo()->prepare("
        SELECT ip.*, ipa.allocated_amount, cr.request_no, cr.course_id,
               co.title AS course_title, COALESCE(NULLIF(co.title, ''), co.name) AS course_title
        FROM institute_payment_allocations ipa
        INNER JOIN institute_payments ip ON ip.id = ipa.payment_id
        INNER JOIN certificate_requests cr ON cr.id = ipa.certificate_request_id
        INNER JOIN courses co ON co.id = cr.course_id
        WHERE cr.student_id = (SELECT student_id FROM certificate_requests WHERE id = :rid LIMIT 1)
          AND ip.centre_id = :cid
        ORDER BY ip.payment_date DESC, ip.id DESC
    ");
    $stmt->execute([':rid' => $requestId, ':cid' => $centreId]);
    $fullHistory = $stmt->fetchAll();

    $elig = evaluateCertificateRequestEligibility($row, null);
    $row['eligibility'] = $elig;
    $row['allocations'] = $allocations;
    $row['full_history'] = $fullHistory;
    $row['eligibility'] = $elig;
    return $row;
}
