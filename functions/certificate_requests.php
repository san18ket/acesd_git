<?php
declare(strict_types=1);

/**
 * Training Completion, Institute Certificate Request Lifecycle & Official Issuance
 * Reuses existing `certifyStudentCourse()` and `certificates` registry without creating a competing engine.
 */

const VALID_CERT_REQUEST_STATUSES = [
    'pending',
    'under_review',
    'correction_required',
    'approved',
    'rejected',
    'issued',
];

const VALID_CERT_PAYMENT_STATUSES = [
    'unpaid',
    'payment_submitted',
    'partially_paid',
    'verified_paid',
    'rejected_payment',
    'fee_waived',
];

const VALID_COMPLETION_GRADES = ['A+', 'A', 'B+', 'B', 'C+', 'C'];

function generateCertificateRequestNo(?string $year = null, ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $yr  = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq = nextAtomicSequence(
        $pdo,
        'cert_req_no:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`request_no`, '-', -1) AS UNSIGNED)) FROM `certificate_requests` WHERE `request_no` LIKE :prefix");
            $stmt->execute([':prefix' => "CREQ-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('CREQ-%s-%04d', $yr, $seq);
}

/**
 * Mark an authorized institute enrollment as completed (without certifying!).
 * Institutes can never directly mark a student as officially certified.
 */
function markInstituteCourseCompleted(
    int $centreId,
    int $studentCourseId,
    array $data,
    ?int $instAccountId = null,
    ?int $adminId = null
): array {
    if ($centreId <= 0 || $studentCourseId <= 0) {
        return ['success' => false, 'message' => 'Invalid enrollment selection.'];
    }
    $centre = getCentreById($centreId);
    if (!$centre || $centre['centre_type'] !== 'authorised_centre' || ($centre['auth_status'] ?? 'active') !== 'active' || (int)$centre['status'] !== 1) {
        return ['success' => false, 'message' => 'Institute authorization is not active.'];
    }

    $completedAt = trim((string)($data['completed_at'] ?? date('Y-m-d')));
    $grade       = strtoupper(trim((string)($data['grade'] ?? '')));
    $remarks     = normalizeText($data['remarks'] ?? '', 500);

    if (!isValidDate($completedAt)) {
        return ['success' => false, 'message' => 'Valid completion date (YYYY-MM-DD) is required.'];
    }
    if ($completedAt > date('Y-m-d')) {
        return ['success' => false, 'message' => 'Completion date cannot be in the future.'];
    }
    if ($grade !== '' && !in_array($grade, VALID_COMPLETION_GRADES, true)) {
        return ['success' => false, 'message' => 'Grade must be one of A+, A, B+, B, C+, C.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT sc.*, s.`student_id` AS student_code, s.`registration_date`
            FROM `student_courses` sc
            INNER JOIN `students` s ON s.`id` = sc.`student_id`
            WHERE sc.`id` = :scid
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':scid' => $studentCourseId]);
        $sc = $stmt->fetch();
        if (!$sc || (int)($sc['centre_id'] ?? 0) !== $centreId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Enrollment record not found for your institute.'];
        }
        $scStatus = (string)($sc['status'] ?? '');
        if ($scStatus === 'certified') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'This enrollment is already officially certified.'];
        }
        if ($scStatus === 'completed') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'This enrollment is already marked as completed.'];
        }
        if ($scStatus !== 'active') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only active enrollments can be marked as completed.'];
        }

        $enrolledDate = !empty($sc['enrolled_at']) ? substr((string)$sc['enrolled_at'], 0, 10) : (string)($sc['registration_date'] ?? '');
        if ($enrolledDate !== '' && isValidDate($enrolledDate) && $completedAt < $enrolledDate) {
            $pdo->rollBack();
            return ['success' => false, 'message' => "Completion date ({$completedAt}) cannot be earlier than enrollment date ({$enrolledDate})."];
        }

        $upd = $pdo->prepare("
            UPDATE `student_courses`
            SET `status` = 'completed',
                `completed_at` = :cat,
                `completion_grade` = :grade,
                `completion_remarks` = :rem,
                `completed_by_institute_id` = :inst_id,
                `completion_recorded_at` = NOW()
            WHERE `id` = :scid
        ");
        $upd->execute([
            ':cat'     => $completedAt,
            ':grade'   => $grade !== '' ? $grade : null,
            ':rem'     => $remarks !== '' ? $remarks : null,
            ':inst_id' => $instAccountId,
            ':scid'    => $studentCourseId,
        ]);

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_course_completed',
                'student_course',
                $studentCourseId,
                "Institute {$centre['centre_code']} marked enrollment #{$studentCourseId} ({$sc['student_code']}) completed on {$completedAt}.",
                $adminId
            );
        }
        return ['success' => true, 'message' => 'Course marked as completed. You may now submit a certificate request.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('markInstituteCourseCompleted failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to mark course completion.'];
    }
}

/**
 * Submit one or more certificate requests for completed institute enrollments.
 */
function submitCertificateRequests(
    int $centreId,
    array $studentCourseIds,
    array $meta = [],
    ?int $instAccountId = null,
    ?int $adminId = null
): array {
    if ($centreId <= 0) {
        return ['success' => false, 'message' => 'Invalid institute context.'];
    }
    $centre = getCentreById($centreId);
    if (!$centre || $centre['centre_type'] !== 'authorised_centre' || ($centre['auth_status'] ?? 'active') !== 'active' || (int)$centre['status'] !== 1) {
        return ['success' => false, 'message' => 'Institute authorization is not active. Certificate requests are blocked.'];
    }

    $scIds = array_values(array_unique(array_filter(array_map('intval', $studentCourseIds), static fn($v) => $v > 0)));
    if (empty($scIds)) {
        return ['success' => false, 'message' => 'Please select at least one completed enrollment.'];
    }

    $gradeOverride = strtoupper(trim((string)($meta['grade'] ?? '')));
    if ($gradeOverride !== '' && !in_array($gradeOverride, VALID_COMPLETION_GRADES, true)) {
        return ['success' => false, 'message' => 'Grade must be one of A+, A, B+, B, C+, C.'];
    }
    $remarks = normalizeText($meta['remarks'] ?? '', 1000);

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $created = [];
        $scStmt  = $pdo->prepare('
            SELECT sc.*, co.`certification_fee`, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_title,
                   s.`student_id` AS student_code, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name
            FROM `student_courses` sc
            INNER JOIN `courses` co ON co.`id` = sc.`course_id`
            INNER JOIN `students` s ON s.`id` = sc.`student_id`
            WHERE sc.`id` = :scid
            LIMIT 1
            FOR UPDATE
        ');
        $certChk = $pdo->prepare('
            SELECT c.`id`
            FROM `certificates` c
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            WHERE c.`student_id` = :sid AND COALESCE(cc.`course_id`, c.`course_id`) = :cid AND c.`status` = "valid"
            LIMIT 1
        ');
        $actReqChk = $pdo->prepare('
            SELECT `id`, `request_no`, `status`
            FROM `certificate_requests`
            WHERE `student_course_id` = :scid AND `active_student_course_id` IS NOT NULL
            LIMIT 1
            FOR UPDATE
        ');
        $insStmt = $pdo->prepare('
            INSERT INTO `certificate_requests`
            (`request_no`, `centre_id`, `student_course_id`, `active_student_course_id`, `student_id`, `course_id`, `requested_by`, `requested_by_admin_id`, `completion_date`, `grade`, `remarks`, `certification_fee`, `fee_waived`, `status`, `payment_status`)
            VALUES
            (:rno, :cid, :scid, :ascid, :sid, :coid, :rby, :radmin, :cdate, :grade, :rem, :fee, 0, "pending", :pay_status)
        ');

        foreach ($scIds as $scId) {
            $scStmt->execute([':scid' => $scId]);
            $sc = $scStmt->fetch();
            if (!$sc || (int)($sc['centre_id'] ?? 0) !== $centreId) {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Enrollment #{$scId} does not belong to your institute."];
            }
            if (($sc['status'] ?? '') !== 'completed' || empty($sc['completed_at'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Enrollment #{$scId} ({$sc['full_name']} — {$sc['course_title']}) must be marked completed before requesting a certificate."];
            }
            if (($sc['certification_status'] ?? '') === 'certified') {
                $pdo->rollBack();
                return ['success' => false, 'message' => "Enrollment #{$scId} ({$sc['full_name']}) is already certified."];
            }

            $certChk->execute([':sid' => (int)$sc['student_id'], ':cid' => (int)$sc['course_id']]);
            if ($certChk->fetch()) {
                $pdo->rollBack();
                return ['success' => false, 'message' => "A valid certificate already exists for {$sc['full_name']} in {$sc['course_title']}."];
            }

            $actReqChk->execute([':scid' => $scId]);
            $existingReq = $actReqChk->fetch();
            if ($existingReq) {
                $pdo->rollBack();
                return ['success' => false, 'message' => "An active certificate request ({$existingReq['request_no']}) already exists for {$sc['full_name']} — {$sc['course_title']}."];
            }

            $reqNo     = generateCertificateRequestNo(null, $pdo);
            $globalFee = function_exists('getGlobalCertificationCharge') ? getGlobalCertificationCharge($pdo) : '500.00';
            $rawFee    = (isset($sc['certification_charge']) && $sc['certification_charge'] !== null && $sc['certification_charge'] !== '')
                ? (string)$sc['certification_charge']
                : $globalFee;
            $feeUnits      = moneyToMinorUnits($rawFee);
            $feeDec        = minorUnitsToDecimal(max(0, $feeUnits));
            $initPayStatus = $feeUnits <= 0 ? 'verified_paid' : 'unpaid';
            $useGrade      = $gradeOverride !== '' ? $gradeOverride : trim((string)($sc['completion_grade'] ?? ''));

            $insStmt->execute([
                ':rno'        => $reqNo,
                ':cid'        => $centreId,
                ':scid'       => $scId,
                ':ascid'      => $scId,
                ':sid'        => (int)$sc['student_id'],
                ':coid'       => (int)$sc['course_id'],
                ':rby'        => $instAccountId,
                ':radmin'     => $adminId,
                ':cdate'      => (string)$sc['completed_at'],
                ':grade'      => $useGrade !== '' ? $useGrade : null,
                ':rem'        => $remarks !== '' ? $remarks : null,
                ':fee'        => $feeDec,
                ':pay_status' => $initPayStatus,
            ]);
            $created[] = [
                'id'         => (int)$pdo->lastInsertId(),
                'request_no' => $reqNo,
                'student'    => (string)$sc['full_name'],
                'course'     => (string)$sc['course_title'],
                'fee'        => $feeDec,
            ];
        }

        $pdo->commit();

        $refs = implode(', ', array_column($created, 'request_no'));
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'certificate_request_submitted',
                'certificate_request',
                $created[0]['id'] ?? null,
                "Institute {$centre['centre_code']} submitted " . count($created) . " certificate request(s): {$refs}.",
                $adminId
            );
        }
        if (function_exists('createNotification')) {
            createNotification(
                'admin',
                null,
                'certificate_request_submitted',
                'New Certificate Request(s)',
                "{$centre['centre_name']} ({$centre['centre_code']}) submitted " . count($created) . " certificate request(s): {$refs}.",
                adminUrl('certificates/requests.php?search=' . urlencode($created[0]['request_no'] ?? '')),
                'certificate_request',
                $created[0]['id'] ?? null
            );
        }

        return ['success' => true, 'created' => $created, 'count' => count($created)];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('submitCertificateRequests failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to submit certificate request(s).'];
    }
}

function getCertificateRequestStatusMeta(string $status): array
{
    return match ($status) {
        'pending'             => ['label' => 'Pending', 'badge' => 'bg-amber-100 text-amber-800 border border-amber-200', 'icon' => 'fa-hourglass-start'],
        'under_review'        => ['label' => 'Under Review', 'badge' => 'bg-sky-100 text-sky-800 border border-sky-200', 'icon' => 'fa-search'],
        'correction_required' => ['label' => 'Correction Required', 'badge' => 'bg-orange-100 text-orange-800 border border-orange-200', 'icon' => 'fa-exclamation-triangle'],
        'approved'            => ['label' => 'Approved', 'badge' => 'bg-indigo-100 text-indigo-800 border border-indigo-200', 'icon' => 'fa-check-double'],
        'rejected'            => ['label' => 'Rejected', 'badge' => 'bg-rose-100 text-rose-800 border border-rose-200', 'icon' => 'fa-ban'],
        'issued'              => ['label' => 'Issued', 'badge' => 'bg-emerald-100 text-emerald-800 border border-emerald-200', 'icon' => 'fa-award'],
        default               => ['label' => ucwords(str_replace('_', ' ', $status)), 'badge' => 'bg-slate-100 text-slate-800', 'icon' => 'fa-circle'],
    };
}

function getCertificatePaymentStatusMeta(string $paymentStatus): array
{
    return match ($paymentStatus) {
        'unpaid'            => ['label' => 'Unpaid', 'badge' => 'bg-amber-100 text-amber-800 border border-amber-200', 'icon' => 'fa-clock'],
        'payment_submitted' => ['label' => 'Payment Submitted', 'badge' => 'bg-sky-100 text-sky-800 border border-sky-200', 'icon' => 'fa-paper-plane'],
        'partially_paid'    => ['label' => 'Partially Paid', 'badge' => 'bg-orange-100 text-orange-800 border border-orange-200', 'icon' => 'fa-adjust'],
        'verified_paid'     => ['label' => 'Fully Paid & Verified', 'badge' => 'bg-emerald-100 text-emerald-800 border border-emerald-200', 'icon' => 'fa-check-circle'],
        'fee_waived'        => ['label' => 'Fee Waived', 'badge' => 'bg-purple-100 text-purple-800 border border-purple-200', 'icon' => 'fa-hand-holding-heart'],
        'rejected_payment'  => ['label' => 'Payment Rejected', 'badge' => 'bg-rose-100 text-rose-800 border border-rose-200', 'icon' => 'fa-times-circle'],
        default             => ['label' => ucwords(str_replace('_', ' ', $paymentStatus)), 'badge' => 'bg-slate-100 text-slate-800', 'icon' => 'fa-receipt'],
    };
}

/**
 * Single authoritative approval, fee-waiver, and issuance eligibility evaluator.
 * Uses exact integer minor units (paise) and validates live payment allocations.
 */
function evaluateCertificateRequestEligibility(array|int $reqOrId, ?PDO $pdo = null): array
{
    if (is_int($reqOrId)) {
        $pdo = $pdo ?? getPdo();
        $stmt = $pdo->prepare('
            SELECT cr.*,
                   ce.`centre_type`, ce.`centre_code`, ce.`centre_name`, ce.`auth_status` AS centre_auth_status, ce.`status` AS centre_active_flag,
                   s.`student_id` AS student_code, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS student_name,
                   s.`registration_no` AS stu_reg_no, s.`enrollment_no` AS stu_enr_no,
                   sc.`centre_id` AS sc_centre_id, sc.`status` AS sc_status, sc.`completed_at` AS sc_completed_at,
                   sc.`certification_status` AS sc_certification_status,
                   sc.`registration_no` AS sc_reg_no, sc.`enrollment_no` AS sc_enr_no,
                   COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name, co.`course_code`,
                   cert.`id` AS official_cert_db_id, cert.`certificate_id` AS official_cert_code,
                   cert.`verification_token` AS official_verification_token,
                   cert.`status` AS cert_status, cert.`preview_reviewed` AS cert_preview_reviewed,
                   cert.`shared_with_institute` AS cert_shared_with_institute
            FROM `certificate_requests` cr
            INNER JOIN `centres` ce ON ce.`id` = cr.`centre_id`
            INNER JOIN `students` s ON s.`id` = cr.`student_id`
            INNER JOIN `student_courses` sc ON sc.`id` = cr.`student_course_id`
            INNER JOIN `courses` co ON co.`id` = cr.`course_id`
            LEFT JOIN `certificates` cert ON cert.`id` = cr.`certificate_id`
            WHERE cr.`id` = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $reqOrId]);
        $row = $stmt->fetch();
        if (!$row) {
            return [
                'found'                    => false,
                'can_approve'              => false,
                'can_waive_fee'            => false,
                'can_authorize_issue'      => false,
                'can_verify_student'       => false,
                'can_generate_numbers'     => false,
                'can_issue'                => false,
                'can_mark_under_review'    => false,
                'can_request_correction'   => false,
                'can_reject'               => false,
                'student_verified'         => false,
                'numbers_generated'        => false,
                'certificate_stage_key'    => 'not_available',
                'certificate_stage_label'  => 'Not Available',
                'approve_blockers'         => ['Certificate request not found.'],
                'primary_action_key'       => 'view_details',
                'fee_minor'                => 0,
                'verified_paid_minor'      => 0,
                'waived_minor'             => 0,
                'pending_alloc_minor'      => 0,
                'outstanding_minor'        => 0,
                'certification_fee'        => '0.00',
                'verified_paid_amount'     => '0.00',
                'waived_amount'            => '0.00',
                'pending_alloc_amount'     => '0.00',
                'outstanding_amount'       => '0.00',
                'is_waived'                => false,
                'is_fully_paid'            => false,
                'effective_payment_status' => 'unpaid',
            ];
        }
        $sum = getCertificateRequestPaymentSummary((int)$row['id'], $pdo);
        $feeMinor         = (int)$sum['fee_minor'];
        $verifiedMinor    = (int)$sum['verified_paid_minor'];
        $waivedMinor      = (int)$sum['waived_minor'];
        $pendingMinor     = (int)$sum['pending_allocated_minor'];
        $outstandingMinor = (int)$sum['outstanding_minor'];
        $isWaived         = (bool)$sum['fee_waived'];
        $effPayStatus     = (string)$sum['effective_payment_status'];

        $certStmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM `certificates` c
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            WHERE c.`student_id` = :sid
              AND COALESCE(cc.`course_id`, c.`course_id`) = :coid
              AND c.`status` = "valid"
        ');
        $certStmt->execute([':sid' => (int)$row['student_id'], ':coid' => (int)$row['course_id']]);
        $validCertCount = (int)$certStmt->fetchColumn();
    } else {
        $row              = $reqOrId;
        $feeMinor         = max(0, moneyToMinorUnits((string)($row['certification_fee'] ?? '0.00')));
        $verifiedMinor    = max(0, moneyToMinorUnits((string)($row['verified_paid_amount'] ?? $row['verified_paid'] ?? '0.00')));
        $pendingMinor     = max(0, moneyToMinorUnits((string)($row['pending_alloc_amount'] ?? $row['submitted_pending'] ?? '0.00')));
        $isWaived         = (int)($row['fee_waived'] ?? 0) === 1;
        $storedWaiveMinor = max(0, moneyToMinorUnits((string)($row['waived_amount'] ?? '0.00')));
        $rejectedCount    = (int)($row['rejected_payment_count'] ?? 0);
        if ($isWaived) {
            $remBefore        = max(0, $feeMinor - $verifiedMinor);
            $waivedMinor      = $storedWaiveMinor > 0 ? min($storedWaiveMinor, $remBefore) : $remBefore;
            $outstandingMinor = max(0, $feeMinor - $verifiedMinor - $waivedMinor);
        } else {
            $waivedMinor      = 0;
            $outstandingMinor = max(0, $feeMinor - $verifiedMinor);
        }
        if ($isWaived) {
            $effPayStatus = 'fee_waived';
        } elseif ($verifiedMinor >= $feeMinor) {
            $effPayStatus = 'verified_paid';
        } elseif ($pendingMinor > 0) {
            $effPayStatus = 'payment_submitted';
        } elseif ($verifiedMinor > 0) {
            $effPayStatus = 'partially_paid';
        } elseif ($rejectedCount > 0 || (string)($row['payment_status'] ?? '') === 'rejected_payment') {
            $effPayStatus = 'rejected_payment';
        } else {
            $effPayStatus = 'unpaid';
        }
        $validCertCount = (int)($row['valid_cert_count'] ?? 0);
    }

    $st               = (string)($row['status'] ?? '');
    $isFullyPaid      = !$isWaived && $verifiedMinor >= $feeMinor && $outstandingMinor === 0;
    $paySettled       = ($isWaived && $outstandingMinor === 0) || $isFullyPaid;
    $scCompleted      = ((string)($row['sc_status'] ?? '') === 'completed' || (string)($row['sc_status'] ?? '') === 'certified') && !empty($row['sc_completed_at']);
    $scUncertified    = ((string)($row['sc_certification_status'] ?? '') !== 'certified');
    $scOwnerOk        = ((int)($row['sc_centre_id'] ?? 0) === (int)($row['centre_id'] ?? 0));
    $centreOk         = ((string)($row['centre_type'] ?? 'authorised_centre') === 'authorised_centre')
        && ((string)($row['centre_auth_status'] ?? 'active') === 'active')
        && ((int)($row['centre_active_flag'] ?? 1) === 1);
    $studentOk        = trim((string)($row['student_name'] ?? '')) !== '' && trim((string)($row['student_code'] ?? '')) !== '';
    $gradeVal         = strtoupper(trim((string)($row['grade'] ?? '')));
    $gradeValid       = ($gradeVal === '' || in_array($gradeVal, VALID_COMPLETION_GRADES, true));
    $noDupCert        = empty($row['certificate_id']) && $validCertCount === 0;

    $isStudentVerified = ((int)($row['student_verified'] ?? 0) === 1) || ($st === 'issued');
    $effRegNo          = trim((string)($row['generated_registration_no'] ?? $row['effective_reg_no'] ?? $row['sc_reg_no'] ?? $row['stu_reg_no'] ?? ''));
    $effEnrNo          = trim((string)($row['generated_enrollment_no'] ?? $row['effective_enroll_no'] ?? $row['sc_enr_no'] ?? $row['stu_enr_no'] ?? ''));
    $hasNumbers        = (((int)($row['numbers_generated'] ?? 0) === 1) && $effRegNo !== '' && $effEnrNo !== '') || ($st === 'issued' && $effRegNo !== '' && $effEnrNo !== '');

    $blockers = [];
    if ($st === 'correction_required') {
        $blockers[] = 'Correction Required: institute must submit corrections before this request can proceed.';
    } elseif ($st === 'issued') {
        $blockers[] = 'An official certificate has already been issued for this request.';
    } elseif ($st === 'rejected') {
        $blockers[] = 'Rejected requests cannot proceed.';
    } elseif (!in_array($st, ['pending', 'under_review', 'approved'], true)) {
        $blockers[] = 'Only open certificate requests can be processed.';
    }
    if (!$scOwnerOk || !$centreOk) {
        $blockers[] = 'Authorized institute ownership or active institute authorization check failed.';
    }
    if (!$scCompleted) {
        $blockers[] = 'Student enrollment must be marked course-completed before verification.';
    }
    if (!$gradeValid) {
        $blockers[] = 'Grade is invalid.';
    }
    if (!$scUncertified || !$noDupCert) {
        $blockers[] = 'A valid certificate has already been issued for this student enrollment.';
    }
    if (!$studentOk) {
        $blockers[] = 'Required student identification details are incomplete.';
    }
    if (!$paySettled) {
        $blockers[] = 'Certification fee must be fully paid and verified (or authorized fee waiver applied) — remaining due: ₹' . minorUnitsToDecimal($outstandingMinor) . '.';
    }
    if ($paySettled && !$isStudentVerified) {
        $blockers[] = 'Student & course verification pending by Main Admin.';
    }
    if ($paySettled && $isStudentVerified && !$hasNumbers) {
        $blockers[] = 'Registration & Enrollment Numbers must be generated before certificate issuance.';
    }

    $openStageEligible    = in_array($st, ['pending', 'under_review', 'approved'], true) && $noDupCert && $scUncertified && $scCompleted && $scOwnerOk && $centreOk && $studentOk && $gradeValid;
    $canApprove           = false;
    $canWaiveFee          = !$isWaived && $outstandingMinor > 0 && $pendingMinor === 0 && $openStageEligible;
    $canAuthorizeIssue    = $canWaiveFee;
    $canMarkUnderReview   = false;
    $canRequestCorrection = in_array($st, ['pending', 'under_review', 'approved'], true);
    $canReject            = in_array($st, ['pending', 'under_review', 'correction_required', 'approved'], true);
    $canVerifyStudent     = $openStageEligible && $paySettled && !$isStudentVerified;
    $canGenerateNumbers   = $openStageEligible && $paySettled && $isStudentVerified && !$hasNumbers;
    // Allow final confirmed certificate generation to atomically allocate Enrollment No. if unassigned
    $canIssue             = $openStageEligible && $paySettled && $isStudentVerified;

    $submittedFullCover = ($pendingMinor > 0) && (($verifiedMinor + $waivedMinor + $pendingMinor) >= $feeMinor);

    $certStatusDb   = strtolower((string)($row['cert_status'] ?? ''));
    $certReviewed   = (int)($row['cert_preview_reviewed'] ?? 0) === 1;
    $certShared     = (int)($row['cert_shared_with_institute'] ?? 0) === 1;

    if ($certStatusDb === 'revoked') {
        $certStageKey   = 'revoked';
        $certStageLabel = 'Revoked';
    } elseif ($st === 'issued' && !empty($row['official_cert_code'])) {
        if ($certShared) {
            $certStageKey   = 'shared';
            $certStageLabel = 'Shared / View';
        } elseif ($certReviewed) {
            $certStageKey   = 'reviewed';
            $certStageLabel = 'Preview / Send';
        } else {
            $certStageKey   = 'generated';
            $certStageLabel = 'Preview';
        }
    } elseif ($st === 'rejected') {
        $certStageKey   = 'not_available';
        $certStageLabel = 'Not Available';
    } elseif (!$paySettled || $st === 'correction_required') {
        $certStageKey   = 'payment_pending';
        $certStageLabel = 'Not Available';
    } elseif (!$isStudentVerified) {
        $certStageKey   = 'verification_pending';
        $certStageLabel = 'Awaiting Verification';
    } elseif (!$hasNumbers) {
        $certStageKey   = 'numbers_pending';
        $certStageLabel = 'Numbers Pending';
    } else {
        $certStageKey   = 'ready_to_generate';
        $certStageLabel = 'Generate Certificate';
    }

    if ($st === 'issued') {
        $primaryKey = 'view_certificate';
    } elseif ($st === 'rejected') {
        $primaryKey = 'view_details';
    } elseif ($st === 'correction_required') {
        $primaryKey = 'awaiting_correction';
    } elseif ($canIssue) {
        $primaryKey = 'issue';
    } elseif ($canGenerateNumbers) {
        $primaryKey = 'generate_numbers';
    } elseif ($canVerifyStudent) {
        $primaryKey = 'verify_student';
    } elseif ($submittedFullCover) {
        $primaryKey = 'verify_payment';
    } elseif ($verifiedMinor > 0 || $pendingMinor > 0) {
        $primaryKey = 'payment_pending';
    } else {
        $primaryKey = 'awaiting_payment';
    }

    return [
        'found'                    => true,
        'fee_minor'                => $feeMinor,
        'verified_paid_minor'      => $verifiedMinor,
        'waived_minor'             => $waivedMinor,
        'pending_alloc_minor'      => $pendingMinor,
        'outstanding_minor'        => $outstandingMinor,
        'certification_fee'        => minorUnitsToDecimal($feeMinor),
        'verified_paid_amount'     => minorUnitsToDecimal($verifiedMinor),
        'waived_amount'            => minorUnitsToDecimal($waivedMinor),
        'pending_alloc_amount'     => minorUnitsToDecimal($pendingMinor),
        'outstanding_amount'       => minorUnitsToDecimal($outstandingMinor),
        'is_waived'                => $isWaived,
        'is_fully_paid'            => $isFullyPaid,
        'is_payment_settled'       => $paySettled,
        'sc_completed'             => $scCompleted,
        'student_verified'         => $isStudentVerified,
        'numbers_generated'        => $hasNumbers,
        'effective_payment_status' => $effPayStatus,
        'can_approve'              => $canApprove,
        'can_waive_fee'            => $canWaiveFee,
        'can_authorize_issue'      => $canAuthorizeIssue,
        'can_verify_student'       => $canVerifyStudent,
        'can_generate_numbers'     => $canGenerateNumbers,
        'can_issue'                => $canIssue,
        'can_mark_under_review'    => $canMarkUnderReview,
        'can_request_correction'   => $canRequestCorrection,
        'can_reject'               => $canReject,
        'certificate_stage_key'    => $certStageKey,
        'certificate_stage_label'  => $certStageLabel,
        'approve_blockers'         => $blockers,
        'primary_action_key'       => $primaryKey,
    ];
}

function getCertificateRequestById(int $requestId, ?int $scopeCentreId = null): ?array
{
    if ($requestId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT cr.*,
               ce.`centre_type`, ce.`centre_code`, ce.`centre_name`, ce.`auth_status` AS centre_auth_status, ce.`status` AS centre_active_flag, ce.`city`, ce.`state`,
               s.`student_id` AS student_code, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS student_name,
               COALESCE(NULLIF(s.`profile_photo`, ""), s.`pfp`) AS student_photo,
               s.`email` AS student_email, s.`mobile` AS student_mobile, s.`registration_no` AS stu_reg_no, s.`enrollment_no` AS stu_enr_no,
               sc.`centre_id` AS sc_centre_id, sc.`status` AS sc_status, sc.`completed_at` AS sc_completed_at, sc.`certification_status` AS sc_certification_status,
               sc.`registration_no` AS sc_reg_no, sc.`enrollment_no` AS sc_enr_no, sc.`batch_code`, sc.`registration_source`,
               COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name, co.`course_code`,
               cert.`id` AS official_cert_db_id,
               cert.`certificate_id` AS official_cert_code, cert.`verification_token` AS official_verification_token, cert.`issue_date` AS cert_issue_date, cert.`status` AS cert_status,
               COALESCE(cert.`delivery_status`, "issued") AS cert_delivery_status, cert.`delivered_at` AS cert_delivered_at,
               cert.`preview_reviewed` AS cert_preview_reviewed, cert.`preview_reviewed_at` AS cert_preview_reviewed_at,
               cert.`shared_with_institute` AS cert_shared_with_institute, cert.`shared_at` AS cert_shared_at, cert.`shared_centre_id` AS cert_shared_centre_id,
               u.`name` AS reviewer_name,
               wu.`name` AS fee_waived_by_name,
               svu.`name` AS verified_by_name,
               ngu.`name` AS numbers_generated_by_name,
               ia.`username` AS requested_by_username
        FROM `certificate_requests` cr
        INNER JOIN `centres` ce ON ce.`id` = cr.`centre_id`
        INNER JOIN `students` s ON s.`id` = cr.`student_id`
        INNER JOIN `student_courses` sc ON sc.`id` = cr.`student_course_id`
        INNER JOIN `courses` co ON co.`id` = cr.`course_id`
        LEFT JOIN `certificates` cert ON cert.`id` = cr.`certificate_id`
        LEFT JOIN `users` u ON u.`id` = cr.`reviewed_by`
        LEFT JOIN `users` wu ON wu.`id` = cr.`fee_waived_by`
        LEFT JOIN `users` svu ON svu.`id` = cr.`student_verified_by`
        LEFT JOIN `users` ngu ON ngu.`id` = cr.`numbers_generated_by`
        LEFT JOIN `institute_accounts` ia ON ia.`id` = cr.`requested_by`
        WHERE cr.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $requestId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    if ($scopeCentreId !== null && $scopeCentreId > 0 && (int)$row['centre_id'] !== $scopeCentreId) {
        return null;
    }

    $elig = evaluateCertificateRequestEligibility($requestId, $pdo);
    $row['verified_paid_amount']     = $elig['verified_paid_amount'];
    $row['verified_paid']            = $elig['verified_paid_amount'];
    $row['waived_amount']            = $elig['waived_amount'];
    $row['pending_alloc_amount']     = $elig['pending_alloc_amount'];
    $row['submitted_pending']        = $elig['pending_alloc_amount'];
    $row['outstanding_amount']       = $elig['outstanding_amount'];
    $row['effective_payment_status'] = $elig['effective_payment_status'];
    $row['eligibility']              = $elig;
    return $row;
}

function getCertificateRequestPaymentHistory(int $requestId): array
{
    if ($requestId <= 0) {
        return [];
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT ipa.`id` AS allocation_id, ipa.`allocated_amount`,
               ip.`id` AS payment_id, ip.`payment_no`, ip.`receipt_no`, ip.`amount` AS payment_total_amount,
               ip.`payment_method`, ip.`transaction_reference`, ip.`payment_date`, ip.`proof_path`,
               ip.`status`, ip.`remarks`, ip.`rejection_reason`, ip.`reversal_reason`,
               ip.`verified_at`, ip.`created_at`,
               u.`name` AS verifier_name
        FROM `institute_payment_allocations` ipa
        INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
        LEFT JOIN `users` u ON u.`id` = ip.`verified_by`
        WHERE ipa.`certificate_request_id` = :rid
        ORDER BY ip.`id` DESC, ipa.`id` DESC
    ');
    $stmt->execute([':rid' => $requestId]);
    return $stmt->fetchAll();
}

function getCertificateRequestActivityHistory(int $requestId, string $requestNo = ''): array
{
    if ($requestId <= 0) {
        return [];
    }
    $pdo = getPdo();
    $reqNoLike = $requestNo !== '' ? ('%' . $requestNo . '%') : 'NEVER_MATCH_EMPTY';
    $stmt = $pdo->prepare("
        SELECT `id`, `admin_id`, `admin_name`, `action`, `entity_type`, `entity_id`, `summary`, `created_at`
        FROM `admin_activity_logs`
        WHERE (`entity_type` = 'certificate_request' AND `entity_id` = :rid1)
           OR (`entity_type` = 'institute_payment' AND `entity_id` IN (
                SELECT `payment_id` FROM `institute_payment_allocations` WHERE `certificate_request_id` = :rid2
           ))
           OR (`summary` LIKE :rno)
        ORDER BY `id` DESC
        LIMIT 50
    ");
    $stmt->execute([':rid1' => $requestId, ':rid2' => $requestId, ':rno' => $reqNoLike]);
    return $stmt->fetchAll();
}

function listCertificateRequests(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['centre_id']) && (int)$filters['centre_id'] > 0) {
        $where[] = 'cr.`centre_id` = :cid';
        $params[':cid'] = (int)$filters['centre_id'];
    }
    if (!empty($filters['centre_code'])) {
        $where[] = 'ce.`centre_code` LIKE :ccode';
        $params[':ccode'] = '%' . trim((string)$filters['centre_code']) . '%';
    }
    if (!empty($filters['exclude_issued'])) {
        $where[] = "cr.`status` != 'issued'";
    }
    if (!empty($filters['exclude_verified_issued'])) {
        $where[] = "NOT (cr.`status` = 'issued' AND (COALESCE(cert.`preview_reviewed`, 0) = 1 OR COALESCE(cert.`shared_with_institute`, 0) = 1 OR LOWER(COALESCE(cert.`status`, '')) = 'revoked'))";
    }
    if (!empty($filters['payment_pending'])) {
        $where[] = "cr.`status` IN ('pending','under_review','correction_required','approved') AND cr.`fee_waived` = 0 AND COALESCE(vp.`verified_paid`, 0) < cr.`certification_fee`";
    }
    $statusFilter = trim((string)($filters['status'] ?? ''));
    $readyOnly    = !empty($filters['ready_only']) || in_array($statusFilter, ['ready_to_issue', 'ready_for_approval'], true);
    if ($readyOnly) {
        $where[] = "cr.`status` IN ('pending','under_review','approved')
                    AND sc.`centre_id` = cr.`centre_id`
                    AND sc.`status` = 'completed'
                    AND sc.`completed_at` IS NOT NULL
                    AND sc.`certification_status` != 'certified'
                    AND ce.`centre_type` = 'authorised_centre'
                    AND ce.`auth_status` = 'active'
                    AND ce.`status` = 1
                    AND cr.`certificate_id` IS NULL
                    AND COALESCE(ecert.`valid_cert_count`, 0) = 0
                    AND TRIM(COALESCE(NULLIF(s.`full_name`, ''), s.`name`, '')) != ''
                    AND TRIM(COALESCE(s.`student_id`, '')) != ''
                    AND (cr.`fee_waived` = 1 OR COALESCE(vp.`verified_paid`, 0) >= cr.`certification_fee`)";
    } elseif ($statusFilter !== '' && $statusFilter !== 'all') {
        if ($statusFilter === 'payment_pending') {
            $where[] = "cr.`status` IN ('pending','under_review','correction_required','approved') AND cr.`fee_waived` = 0 AND COALESCE(vp.`verified_paid`, 0) < cr.`certification_fee`";
        } elseif ($statusFilter === 'awaiting_certificate') {
            $where[] = "cr.`status` IN ('pending','under_review','approved') AND (cr.`fee_waived` = 1 OR COALESCE(vp.`verified_paid`, 0) >= cr.`certification_fee`)";
        } elseif (in_array($statusFilter, ['returned_or_rejected', 'rejected_or_returned'], true)) {
            $where[] = "cr.`status` IN ('rejected','correction_required')";
        } else {
            $where[] = 'cr.`status` = :st';
            $params[':st'] = $statusFilter;
        }
    }
    if (!empty($filters['payment_status']) && $filters['payment_status'] !== 'all') {
        $pst = (string)$filters['payment_status'];
        if ($pst === 'fee_waived') {
            $where[] = 'cr.`fee_waived` = 1';
        } elseif ($pst === 'verified_paid') {
            $where[] = '(cr.`fee_waived` = 0 AND COALESCE(vp.`verified_paid`, 0) >= cr.`certification_fee`)';
        } elseif ($pst === 'payment_submitted') {
            $where[] = '(cr.`fee_waived` = 0 AND COALESCE(pp.`pending_alloc`, 0) > 0 AND COALESCE(vp.`verified_paid`, 0) < cr.`certification_fee`)';
        } elseif ($pst === 'partially_paid') {
            $where[] = '(cr.`fee_waived` = 0 AND COALESCE(vp.`verified_paid`, 0) > 0 AND COALESCE(vp.`verified_paid`, 0) < cr.`certification_fee` AND COALESCE(pp.`pending_alloc`, 0) = 0)';
        } elseif ($pst === 'rejected_payment') {
            $where[] = '(cr.`fee_waived` = 0 AND COALESCE(vp.`verified_paid`, 0) = 0 AND COALESCE(pp.`pending_alloc`, 0) = 0 AND cr.`payment_status` = "rejected_payment")';
        } elseif ($pst === 'unpaid') {
            $where[] = '(cr.`fee_waived` = 0 AND COALESCE(vp.`verified_paid`, 0) = 0 AND COALESCE(pp.`pending_alloc`, 0) = 0 AND cr.`payment_status` = "unpaid")';
        } else {
            $where[] = 'cr.`payment_status` = :pst';
            $params[':pst'] = $pst;
        }
    }
    if (!empty($filters['course_id']) && (int)$filters['course_id'] > 0) {
        $where[] = 'cr.`course_id` = :coid';
        $params[':coid'] = (int)$filters['course_id'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(cr.`request_no` LIKE :s1 OR ce.`centre_name` LIKE :s2 OR ce.`centre_code` LIKE :s3 OR s.`student_id` LIKE :s4 OR COALESCE(NULLIF(s.`full_name`, ""), s.`name`) LIKE :s5 OR COALESCE(NULLIF(co.`title`, ""), co.`name`) LIKE :s6 OR COALESCE(cert.`certificate_id`, "") LIKE :s7)';
        for ($i = 1; $i <= 7; $i++) {
            $params[":s{$i}"] = $s;
        }
    }
    if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_from'])) {
        $where[] = 'DATE(cr.`created_at`) >= :df';
        $params[':df'] = (string)$filters['date_from'];
    }
    if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_to'])) {
        $where[] = 'DATE(cr.`created_at`) <= :dt';
        $params[':dt'] = (string)$filters['date_to'];
    }

    $whereSql = implode(' AND ', $where);
    $joinsSql = '
        FROM `certificate_requests` cr
        INNER JOIN `centres` ce ON ce.`id` = cr.`centre_id`
        INNER JOIN `students` s ON s.`id` = cr.`student_id`
        INNER JOIN `student_courses` sc ON sc.`id` = cr.`student_course_id`
        INNER JOIN `courses` co ON co.`id` = cr.`course_id`
        LEFT JOIN `certificates` cert ON cert.`id` = cr.`certificate_id`
        LEFT JOIN `users` wu ON wu.`id` = cr.`fee_waived_by`
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS verified_paid
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = "verified"
            GROUP BY ipa.`certificate_request_id`
        ) vp ON vp.`certificate_request_id` = cr.`id`
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`,
                   SUM(ipa.`allocated_amount`) AS pending_alloc,
                   MIN(ip.`id`) AS first_pending_payment_id,
                   MIN(ip.`payment_no`) AS first_pending_payment_no
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = "pending_verification"
            GROUP BY ipa.`certificate_request_id`
        ) pp ON pp.`certificate_request_id` = cr.`id`
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`, COUNT(*) AS rejected_pay_cnt
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = "rejected"
            GROUP BY ipa.`certificate_request_id`
        ) rp ON rp.`certificate_request_id` = cr.`id`
        LEFT JOIN (
            SELECT c.`student_id`, COALESCE(cc.`course_id`, c.`course_id`) AS cert_course_id, COUNT(*) AS valid_cert_count
            FROM `certificates` c
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            WHERE c.`status` = "valid"
            GROUP BY c.`student_id`, COALESCE(cc.`course_id`, c.`course_id`)
        ) ecert ON ecert.`student_id` = cr.`student_id` AND ecert.`cert_course_id` = cr.`course_id`
    ';

    $countStmt = $pdo->prepare("SELECT COUNT(*) {$joinsSql} WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "
        SELECT cr.*,
               ce.`centre_type`, ce.`centre_code`, ce.`centre_name`, ce.`auth_status` AS centre_auth_status, ce.`status` AS centre_active_flag,
               s.`student_id` AS student_code, COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS student_name,
               sc.`centre_id` AS sc_centre_id, sc.`status` AS sc_status, sc.`completed_at` AS sc_completed_at, sc.`certification_status` AS sc_certification_status,
               COALESCE(NULLIF(sc.`registration_no`, ''), s.`registration_no`) AS effective_reg_no,
               COALESCE(NULLIF(sc.`enrollment_no`, ''), s.`enrollment_no`) AS effective_enroll_no,
               sc.`registration_no` AS sc_reg_no, sc.`enrollment_no` AS sc_enr_no,
               s.`registration_no` AS stu_reg_no, s.`enrollment_no` AS stu_enr_no,
               COALESCE(NULLIF(co.`title`, ''), co.`name`) AS course_name,
               COALESCE(NULLIF(co.`title`, ''), co.`name`) AS course_title,
               co.`course_code`,
               cert.`id` AS official_cert_db_id,
               cert.`certificate_id` AS official_cert_code,
               cert.`certificate_id` AS official_certificate_id,
               cert.`verification_token` AS official_verification_token,
               cert.`issue_date` AS cert_issue_date,
               cert.`status` AS cert_status,
               cert.`preview_reviewed` AS cert_preview_reviewed,
               cert.`preview_reviewed_at` AS cert_preview_reviewed_at,
               cert.`shared_with_institute` AS cert_shared_with_institute,
               cert.`shared_at` AS cert_shared_at,
               cert.`shared_centre_id` AS cert_shared_centre_id,
               COALESCE(cert.`delivery_status`, 'issued') AS cert_delivery_status,
               cert.`delivered_at` AS cert_delivered_at,
               wu.`name` AS fee_waived_by_name,
               COALESCE(vp.`verified_paid`, 0) AS verified_paid_amount,
               COALESCE(vp.`verified_paid`, 0) AS verified_paid,
               COALESCE(pp.`pending_alloc`, 0) AS pending_alloc_amount,
               COALESCE(pp.`pending_alloc`, 0) AS submitted_pending,
               pp.`first_pending_payment_id`,
               pp.`first_pending_payment_no`,
               COALESCE(rp.`rejected_pay_cnt`, 0) AS rejected_payment_count,
               COALESCE(ecert.`valid_cert_count`, 0) AS valid_cert_count
        {$joinsSql}
        WHERE {$whereSql}
        ORDER BY FIELD(cr.`status`, 'approved', 'pending', 'under_review', 'correction_required', 'issued', 'rejected'), cr.`id` DESC
        LIMIT :limit OFFSET :offset
    ";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $elig                         = evaluateCertificateRequestEligibility($r, null);
        $r['verified_paid_amount']    = $elig['verified_paid_amount'];
        $r['verified_paid']           = $elig['verified_paid_amount'];
        $r['waived_amount']           = $elig['waived_amount'];
        $r['pending_alloc_amount']    = $elig['pending_alloc_amount'];
        $r['submitted_pending']       = $elig['pending_alloc_amount'];
        $r['outstanding_amount']      = $elig['outstanding_amount'];
        $r['effective_payment_status'] = $elig['effective_payment_status'];
        $r['eligibility']             = $elig;
    }
    unset($r);

    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function getCertificateRequestStats(?int $centreId = null): array
{
    $pdo   = getPdo();
    $where = $centreId !== null && $centreId > 0 ? 'WHERE cr.`centre_id` = :cid' : '';
    $stmt  = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN cr.`status` != 'issued' THEN 1 ELSE 0 END) AS open_total,
            SUM(CASE WHEN NOT (cr.`status` = 'issued' AND (COALESCE(cert.`preview_reviewed`, 0) = 1 OR COALESCE(cert.`shared_with_institute`, 0) = 1 OR LOWER(COALESCE(cert.`status`, '')) = 'revoked')) THEN 1 ELSE 0 END) AS open_admin_queue,
            SUM(CASE WHEN cr.`status` = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN cr.`status` = 'under_review' THEN 1 ELSE 0 END) AS under_review,
            SUM(CASE WHEN cr.`status` = 'correction_required' THEN 1 ELSE 0 END) AS correction_required,
            SUM(CASE WHEN cr.`status` = 'approved' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN cr.`status` = 'rejected' THEN 1 ELSE 0 END) AS rejected,
            SUM(CASE WHEN cr.`status` = 'issued' THEN 1 ELSE 0 END) AS issued,
            SUM(CASE WHEN cr.`status` IN ('pending','under_review','correction_required','approved')
                      AND cr.`fee_waived` = 0
                      AND COALESCE(vp.`verified_paid`, 0) < cr.`certification_fee`
                     THEN 1 ELSE 0 END) AS payment_pending,
            SUM(CASE WHEN cr.`status` IN ('pending','under_review','approved')
                      AND sc.`centre_id` = cr.`centre_id`
                      AND sc.`status` = 'completed'
                      AND sc.`completed_at` IS NOT NULL
                      AND sc.`certification_status` != 'certified'
                      AND ce.`centre_type` = 'authorised_centre'
                      AND ce.`auth_status` = 'active'
                      AND ce.`status` = 1
                      AND cr.`certificate_id` IS NULL
                      AND COALESCE(ecert.`valid_cert_count`, 0) = 0
                      AND TRIM(COALESCE(NULLIF(s.`full_name`, ''), s.`name`, '')) != ''
                      AND TRIM(COALESCE(s.`student_id`, '')) != ''
                      AND (cr.`fee_waived` = 1 OR COALESCE(vp.`verified_paid`, 0) >= cr.`certification_fee`)
                     THEN 1 ELSE 0 END) AS ready_to_issue
        FROM `certificate_requests` cr
        INNER JOIN `centres` ce ON ce.`id` = cr.`centre_id`
        INNER JOIN `students` s ON s.`id` = cr.`student_id`
        INNER JOIN `student_courses` sc ON sc.`id` = cr.`student_course_id`
        LEFT JOIN `certificates` cert ON cert.`id` = cr.`certificate_id`
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS verified_paid
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = 'verified'
            GROUP BY ipa.`certificate_request_id`
        ) vp ON vp.`certificate_request_id` = cr.`id`
        LEFT JOIN (
            SELECT c.`student_id`, COALESCE(cc.`course_id`, c.`course_id`) AS cert_course_id, COUNT(*) AS valid_cert_count
            FROM `certificates` c
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            WHERE c.`status` = 'valid'
            GROUP BY c.`student_id`, COALESCE(cc.`course_id`, c.`course_id`)
        ) ecert ON ecert.`student_id` = cr.`student_id` AND ecert.`cert_course_id` = cr.`course_id`
        {$where}
    ");
    if ($centreId !== null && $centreId > 0) {
        $stmt->execute([':cid' => $centreId]);
    } else {
        $stmt->execute();
    }
    $r = $stmt->fetch() ?: [];
    return [
        'total'               => (int)($r['total'] ?? 0),
        'open_total'          => (int)($r['open_total'] ?? 0),
        'open_admin_queue'    => (int)($r['open_admin_queue'] ?? 0),
        'pending'             => (int)($r['pending'] ?? 0),
        'under_review'        => (int)($r['under_review'] ?? 0),
        'correction_required' => (int)($r['correction_required'] ?? 0),
        'approved'            => (int)($r['approved'] ?? 0),
        'rejected'            => (int)($r['rejected'] ?? 0),
        'issued'              => (int)($r['issued'] ?? 0),
        'payment_pending'     => (int)($r['payment_pending'] ?? 0),
        'ready_to_issue'      => (int)($r['ready_to_issue'] ?? 0),
        'ready_for_approval'  => (int)($r['ready_to_issue'] ?? 0),
    ];
}

function resubmitCorrectedCertificateRequest(
    int $requestId,
    int $centreId,
    array $data,
    ?int $instAccountId = null,
    ?int $adminId = null
): array {
    $grade   = strtoupper(trim((string)($data['grade'] ?? '')));
    $remarks = normalizeText($data['remarks'] ?? '', 1000);
    $compDt  = trim((string)($data['completion_date'] ?? ''));

    if ($compDt !== '' && (!isValidDate($compDt) || $compDt > date('Y-m-d'))) {
        return ['success' => false, 'message' => 'Invalid completion date.'];
    }
    if ($grade !== '' && !in_array($grade, VALID_COMPLETION_GRADES, true)) {
        return ['success' => false, 'message' => 'Invalid grade selection.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM `certificate_requests` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $requestId]);
        $req = $stmt->fetch();
        if (!$req || (int)$req['centre_id'] !== $centreId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Certificate request not found for your institute.'];
        }
        if ($req['status'] !== 'correction_required') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only requests marked Correction Required can be resubmitted.'];
        }

        $upd = $pdo->prepare("
            UPDATE `certificate_requests`
            SET `status` = 'pending',
                `completion_date` = :cd,
                `grade` = :gr,
                `remarks` = :rem
            WHERE `id` = :id
        ");
        $upd->execute([
            ':cd'  => $compDt !== '' ? $compDt : $req['completion_date'],
            ':gr'  => $grade !== '' ? $grade : $req['grade'],
            ':rem' => $remarks !== '' ? $remarks : $req['remarks'],
            ':id'  => $requestId,
        ]);
        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'certificate_request_resubmitted',
                'certificate_request',
                $requestId,
                "Institute resubmitted corrected certificate request {$req['request_no']}.",
                $adminId
            );
        }
        if (function_exists('createNotification')) {
            createNotification(
                'admin',
                null,
                'certificate_request_resubmitted',
                'Corrected Certificate Request Resubmitted',
                "Certificate request {$req['request_no']} has been updated and resubmitted by the institute.",
                adminUrl('certificates/requests.php?search=' . urlencode((string)$req['request_no'])),
                'certificate_request',
                $requestId
            );
        }
        return ['success' => true, 'message' => 'Corrections submitted and request returned to Pending review.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('resubmitCorrectedCertificateRequest failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to resubmit certificate request.'];
    }
}

/**
 * Step 1 of Server-Enforced Special Certificate Authorization:
 * Validates admin eligibility, pending payments, and reason, and issues a short-lived single-use confirmation token
 * bound strictly to the administrator, certificate request, exact outstanding amount, and reason.
 */
function prepareSpecialCertificateAuthorization(int $requestId, int $adminId, string $reason): array
{
    $cleanReason = mb_substr(trim($reason), 0, 255);
    if ($requestId <= 0 || $adminId <= 0) {
        return ['success' => false, 'message' => 'Invalid administrator or certificate request context.'];
    }
    if (mb_strlen($cleanReason) < 3) {
        return ['success' => false, 'message' => 'A mandatory authorization reason (at least 3 characters) is required.'];
    }

    $row = getCertificateRequestById($requestId, null);
    if (!$row) {
        return ['success' => false, 'message' => 'Certificate request not found.'];
    }
    if ($row['status'] === 'issued' || !empty($row['certificate_id'])) {
        return ['success' => false, 'message' => 'A certificate has already been issued for this request.'];
    }
    if ((int)($row['fee_waived'] ?? 0) === 1) {
        return ['success' => false, 'message' => 'A fee waiver has already been authorized for this request.'];
    }

    $elig = evaluateCertificateRequestEligibility($requestId, getPdo());
    if ((int)($elig['pending_alloc_minor'] ?? 0) > 0) {
        return [
            'success' => false,
            'message' => 'Cannot prepare special authorization while a payment submission (₹' . minorUnitsToDecimal((int)$elig['pending_alloc_minor']) . ') is awaiting verification.',
        ];
    }
    if (empty($elig['can_authorize_issue'])) {
        if ((string)($row['status'] ?? '') === 'correction_required') {
            return ['success' => false, 'message' => 'Correction Required: institute must submit corrections before special authorization or issuance.'];
        }
        if ((string)($row['status'] ?? '') === 'rejected') {
            return ['success' => false, 'message' => 'Rejected requests cannot be authorized or issued.'];
        }
        if (empty($elig['sc_completed'])) {
            return ['success' => false, 'message' => 'Course completion is required before issuing a certificate.'];
        }
        if ((int)($elig['outstanding_minor'] ?? 0) <= 0) {
            return ['success' => false, 'message' => 'No outstanding balance remains. Use normal Verify & Issue instead.'];
        }
        return ['success' => false, 'message' => (string)($elig['approve_blockers'][0] ?? 'This request is not eligible for special authorization.')];
    }

    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
    }
    $now = time();
    $store = (array)($_SESSION['acesd_spec_auth_tokens'] ?? []);
    foreach ($store as $tk => $meta) {
        if (!is_array($meta) || !empty($meta['used']) || (int)($meta['expires_at'] ?? 0) < $now) {
            unset($store[$tk]);
        }
    }
    if (count($store) > 25) {
        $store = array_slice($store, -25, 25, true);
    }

    $token = bin2hex(random_bytes(24));
    $store[$token] = [
        'admin_id'            => $adminId,
        'request_id'          => $requestId,
        'outstanding_minor'   => (int)$elig['outstanding_minor'],
        'verified_paid_minor' => (int)$elig['verified_paid_minor'],
        'reason'              => $cleanReason,
        'expires_at'          => $now + 600,
        'used'                => false,
    ];
    $_SESSION['acesd_spec_auth_tokens'] = $store;

    return [
        'success'              => true,
        'confirm_token'        => $token,
        'certification_fee'    => $elig['certification_fee'],
        'verified_paid_amount' => $elig['verified_paid_amount'],
        'waive_amount'         => $elig['outstanding_amount'],
        'reason'               => $cleanReason,
        'expires_in'           => 600,
    ];
}

/**
 * Step 2 of Server-Enforced Special Certificate Authorization:
 * Validates and immediately consumes a single-use confirmation token bound to admin, request, reason, and live balance.
 */
function consumeSpecialCertificateAuthorizationToken(
    string $token,
    int $adminId,
    int $requestId,
    int $liveOutstandingMinor,
    string $submittedReason
): array {
    $cleanToken = trim($token);
    if ($cleanToken === '' || !isset($_SESSION['acesd_spec_auth_tokens'][$cleanToken]) || !is_array($_SESSION['acesd_spec_auth_tokens'][$cleanToken])) {
        return ['valid' => false, 'message' => 'Confirmation step required: valid authorization token is missing. Please complete Step 1 and Step 2 again.'];
    }

    $entry = $_SESSION['acesd_spec_auth_tokens'][$cleanToken];
    if (!empty($entry['used'])) {
        return ['valid' => false, 'message' => 'This authorization confirmation has already been used.'];
    }
    if (time() > (int)($entry['expires_at'] ?? 0)) {
        unset($_SESSION['acesd_spec_auth_tokens'][$cleanToken]);
        return ['valid' => false, 'message' => 'Authorization confirmation expired. Please review Step 1 again.'];
    }
    if ((int)($entry['admin_id'] ?? 0) !== $adminId || (int)($entry['request_id'] ?? 0) !== $requestId) {
        return ['valid' => false, 'message' => 'Authorization confirmation does not match this administrator or request.'];
    }
    if ((int)($entry['outstanding_minor'] ?? -1) !== $liveOutstandingMinor) {
        unset($_SESSION['acesd_spec_auth_tokens'][$cleanToken]);
        return ['valid' => false, 'message' => 'Outstanding payment balance changed since Step 1. Please review the updated figures before confirming.'];
    }
    $cleanSubmittedReason = mb_substr(trim($submittedReason), 0, 255);
    if (trim((string)($entry['reason'] ?? '')) !== $cleanSubmittedReason) {
        return ['valid' => false, 'message' => 'Authorization reason changed after confirmation. Please confirm again cleanly.'];
    }

    // Consume atomically before database write
    $_SESSION['acesd_spec_auth_tokens'][$cleanToken]['used'] = true;
    return ['valid' => true];
}

/**
 * Central ACESD Admin review & issuance workflow for certificate requests.
 */
function reviewCertificateRequest(int $requestId, string $action, int $adminId, array $payload = []): array
{
    $allowed = ['under_review', 'verify_student', 'generate_numbers', 'correction_required', 'reject', 'waive_fee', 'authorize_and_issue', 'approve', 'issue'];
    if ($requestId <= 0 || !in_array($action, $allowed, true)) {
        return ['success' => false, 'message' => 'Invalid certificate request action.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT cr.*, sc.`registration_no` AS sc_reg_no, sc.`enrollment_no` AS sc_enr_no,
                   sc.`status` AS sc_status, sc.`completed_at` AS sc_completed_at, sc.`certification_status` AS sc_certification_status,
                   sc.`centre_id` AS sc_centre_id,
                   s.`registration_no` AS stu_reg_no, s.`enrollment_no` AS stu_enr_no,
                   ce.`centre_code`, ce.`centre_name`
            FROM `certificate_requests` cr
            INNER JOIN `student_courses` sc ON sc.`id` = cr.`student_course_id`
            INNER JOIN `students` s ON s.`id` = cr.`student_id`
            INNER JOIN `centres` ce ON ce.`id` = cr.`centre_id`
            WHERE cr.`id` = :id
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':id' => $requestId]);
        $req = $stmt->fetch();
        if (!$req) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Certificate request not found.'];
        }

        $reqNo    = (string)$req['request_no'];
        $centreId = (int)$req['centre_id'];

        if ($action === 'under_review') {
            if ($req['status'] !== 'pending') {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Only pending requests can be marked Under Review.'];
            }
            $pdo->prepare("UPDATE `certificate_requests` SET `status` = 'under_review', `reviewed_by` = :aid, `reviewed_at` = NOW() WHERE `id` = :id")
                ->execute([':aid' => $adminId > 0 ? $adminId : null, ':id' => $requestId]);
            $pdo->commit();
            if (function_exists('logAdminActivity')) {
                logAdminActivity('certificate_request_under_review', 'certificate_request', $requestId, "Marked request {$reqNo} as Under Review.", $adminId);
            }
            return ['success' => true, 'message' => 'Request marked Under Review.'];
        }

        if ($action === 'verify_student') {
            $elig = evaluateCertificateRequestEligibility($requestId, $pdo);
            if (!empty($elig['student_verified'])) {
                $pdo->commit();
                return ['success' => true, 'message' => 'Student & course details are already verified for this request.'];
            }
            if (empty($elig['is_payment_settled'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Certification payment must be fully verified (or authorized fee waiver applied) before verifying student details.'];
            }
            if (empty($elig['can_verify_student'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => (string)($elig['approve_blockers'][0] ?? 'Student verification eligibility check failed.')];
            }
            $notes = mb_substr(trim((string)($payload['notes'] ?? $payload['verification_notes'] ?? '')), 0, 500);
            $newSt = ($req['status'] === 'pending') ? 'under_review' : (string)$req['status'];
            $pdo->prepare("
                UPDATE `certificate_requests`
                SET `student_verified` = 1,
                    `student_verified_by` = :aid1,
                    `student_verified_at` = NOW(),
                    `student_verification_notes` = :notes,
                    `status` = :st,
                    `reviewed_by` = COALESCE(`reviewed_by`, :aid2),
                    `reviewed_at` = COALESCE(`reviewed_at`, NOW())
                WHERE `id` = :id
            ")->execute([
                ':aid1'  => $adminId > 0 ? $adminId : null,
                ':notes' => $notes !== '' ? $notes : null,
                ':st'    => $newSt,
                ':aid2'  => $adminId > 0 ? $adminId : null,
                ':id'    => $requestId,
            ]);
            $pdo->commit();
            if (function_exists('logAdminActivity')) {
                logAdminActivity('certificate_student_verified', 'certificate_request', $requestId, "Verified student & course details for request {$reqNo}.", $adminId);
            }
            return ['success' => true, 'message' => "Student & course verification completed for {$reqNo}. You may now generate Registration & Enrollment Numbers."];
        }

        if ($action === 'generate_numbers') {
            $elig = evaluateCertificateRequestEligibility($requestId, $pdo);
            // Idempotent return if numbers already allocated cleanly for this request
            if (!empty($elig['numbers_generated']) && !empty($req['generated_registration_no']) && !empty($req['generated_enrollment_no'])) {
                $pdo->commit();
                return [
                    'success'         => true,
                    'already_existed' => true,
                    'message'         => "Numbers already allocated — Reg No: {$req['generated_registration_no']}, Enroll No: {$req['generated_enrollment_no']}.",
                    'registration_no' => $req['generated_registration_no'],
                    'enrollment_no'   => $req['generated_enrollment_no'],
                ];
            }
            if (empty($elig['is_payment_settled'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Payment incomplete: unpaid or partially paid requests cannot generate Registration or Enrollment Numbers.'];
            }
            if (empty($elig['student_verified'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Student details must be verified before generating Registration & Enrollment Numbers.'];
            }
            if (empty($elig['can_generate_numbers'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => (string)($elig['approve_blockers'][0] ?? 'Request is not eligible for number generation.')];
            }

            $alloc = allocateStudentAndEnrollmentNumbers($pdo, (int)$req['student_id'], (int)$req['course_id'], (int)$req['student_course_id']);
            if (empty($alloc['success'])) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                return ['success' => false, 'message' => (string)($alloc['message'] ?? 'Unable to allocate Registration & Enrollment Numbers.')];
            }

            $regNo    = (string)$alloc['registration_no'];
            $enrollNo = (string)$alloc['enrollment_no'];
            $pdo->prepare("
                UPDATE `certificate_requests`
                SET `numbers_generated` = 1,
                    `numbers_generated_by` = :aid,
                    `numbers_generated_at` = NOW(),
                    `generated_registration_no` = :reg,
                    `generated_enrollment_no` = :enr,
                    `status` = CASE WHEN `status` IN ('pending','under_review') THEN 'approved' ELSE `status` END
                WHERE `id` = :id
            ")->execute([
                ':aid' => $adminId > 0 ? $adminId : null,
                ':reg' => $regNo,
                ':enr' => $enrollNo,
                ':id'  => $requestId,
            ]);
            $pdo->commit();
            if (function_exists('logAdminActivity')) {
                logAdminActivity('certificate_numbers_generated', 'certificate_request', $requestId, "Allocated Reg No. {$regNo} & Enroll No. {$enrollNo} for request {$reqNo}.", $adminId);
            }
            return [
                'success'         => true,
                'already_existed' => false,
                'message'         => "Generated Reg No: {$regNo} & Enroll No: {$enrollNo}. You can now click Generate Certificate.",
                'registration_no' => $regNo,
                'enrollment_no'   => $enrollNo,
            ];
        }

        if ($action === 'correction_required') {
            $notes = trim((string)($payload['notes'] ?? $payload['correction_notes'] ?? ''));
            if ($notes === '') {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Please specify what correction is required.'];
            }
            if (in_array($req['status'], ['correction_required', 'issued', 'rejected'], true)) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'This request cannot be marked Correction Required in its current state.'];
            }
            $pdo->prepare("UPDATE `certificate_requests` SET `status` = 'correction_required', `correction_notes` = :notes, `reviewed_by` = :aid, `reviewed_at` = NOW() WHERE `id` = :id")
                ->execute([':notes' => mb_substr($notes, 0, 2000), ':aid' => $adminId > 0 ? $adminId : null, ':id' => $requestId]);
            $pdo->commit();
            if (function_exists('createNotification')) {
                createNotification('institute', $centreId, 'certificate_request_correction', 'Correction Required on Certificate Request', "Request {$reqNo} requires correction: {$notes}", instituteUrl('certificates/requests.php?search=' . urlencode($reqNo)), 'certificate_request', $requestId);
            }
            if (function_exists('logAdminActivity')) {
                logAdminActivity('certificate_request_correction', 'certificate_request', $requestId, "Requested correction on {$reqNo}: {$notes}", $adminId);
            }
            return ['success' => true, 'message' => 'Request returned to institute for correction.'];
        }

        if ($action === 'reject') {
            $reason = trim((string)($payload['reason'] ?? $payload['rejection_reason'] ?? ''));
            if ($reason === '') {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'A rejection reason is required.'];
            }
            if (in_array($req['status'], ['issued', 'rejected'], true)) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'This request cannot be rejected.'];
            }
            $pdo->prepare("UPDATE `certificate_requests` SET `status` = 'rejected', `active_student_course_id` = NULL, `rejection_reason` = :reason, `reviewed_by` = :aid, `reviewed_at` = NOW() WHERE `id` = :id")
                ->execute([':reason' => mb_substr($reason, 0, 2000), ':aid' => $adminId > 0 ? $adminId : null, ':id' => $requestId]);
            $pdo->commit();
            if (function_exists('createNotification')) {
                createNotification('institute', $centreId, 'certificate_request_rejected', 'Certificate Request Rejected', "Request {$reqNo} was rejected: {$reason}", instituteUrl('certificates/requests.php?search=' . urlencode($reqNo)), 'certificate_request', $requestId);
            }
            if (function_exists('logAdminActivity')) {
                logAdminActivity('certificate_request_rejected', 'certificate_request', $requestId, "Rejected certificate request {$reqNo}: {$reason}", $adminId);
            }
            return ['success' => true, 'message' => 'Certificate request rejected.'];
        }

        if ($action === 'waive_fee') {
            $reason = trim((string)($payload['reason'] ?? $payload['waiver_reason'] ?? ''));
            if (mb_strlen($reason) < 3) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'A mandatory fee waiver authorization reason is required.'];
            }
            if ($req['status'] === 'issued' || !empty($req['certificate_id'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'A certificate has already been issued for this request.'];
            }
            if ((int)$req['fee_waived'] === 1) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Certification fee waiver has already been authorized for this request.'];
            }

            $elig = evaluateCertificateRequestEligibility($requestId, $pdo);
            if ((int)($elig['pending_alloc_minor'] ?? 0) > 0) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'Cannot authorize waiver while a payment submission (₹' . minorUnitsToDecimal((int)$elig['pending_alloc_minor']) . ') is awaiting verification. Verify or reject the submitted payment first.',
                ];
            }
            if (empty($elig['can_waive_fee'])) {
                $pdo->rollBack();
                if ($req['status'] === 'correction_required') {
                    return ['success' => false, 'message' => 'Correction Required: institute must submit corrections before a fee waiver can be authorized.'];
                }
                if ($req['status'] === 'rejected') {
                    return ['success' => false, 'message' => 'Rejected requests cannot receive a fee waiver.'];
                }
                if (empty($elig['sc_completed'])) {
                    return ['success' => false, 'message' => 'Course completion is required before authorizing a fee waiver.'];
                }
                if ((int)($elig['outstanding_minor'] ?? 0) <= 0) {
                    return ['success' => false, 'message' => 'No outstanding certification fee remains to be waived for this request.'];
                }
                return ['success' => false, 'message' => (string)($elig['approve_blockers'][0] ?? 'This request is not eligible for a certification fee waiver.')];
            }

            $waiveMinor = (int)($elig['outstanding_minor'] ?? 0);

            $waivedDec = minorUnitsToDecimal($waiveMinor);
            $pdo->prepare("
                UPDATE `certificate_requests`
                SET `fee_waived` = 1,
                    `waived_amount` = :waived_amt,
                    `fee_waiver_reason` = :r,
                    `fee_waived_by` = :wby,
                    `fee_waived_at` = NOW(),
                    `payment_status` = 'fee_waived'
                WHERE `id` = :id
            ")->execute([
                ':waived_amt' => $waivedDec,
                ':r'          => mb_substr($reason, 0, 255),
                ':wby'        => $adminId > 0 ? $adminId : null,
                ':id'         => $requestId,
            ]);
            $pdo->commit();

            if (function_exists('logAdminActivity')) {
                logAdminActivity(
                    'certificate_fee_waived',
                    'certificate_request',
                    $requestId,
                    "Authorized certification fee waiver of ₹{$waivedDec} for {$reqNo}. Reason: {$reason}",
                    $adminId
                );
            }
            if (function_exists('createNotification')) {
                createNotification(
                    'institute',
                    $centreId,
                    'certificate_fee_waived',
                    'Certification Fee Waiver Authorized',
                    "Outstanding certification fee (₹{$waivedDec}) for {$reqNo} has been waived ({$reason}).",
                    instituteUrl('certificates/requests.php?search=' . urlencode($reqNo)),
                    'certificate_request',
                    $requestId
                );
            }
            return ['success' => true, 'message' => "Certification fee waiver of ₹{$waivedDec} authorized.", 'waived_amount' => $waivedDec];
        }

        if ($action === 'authorize_and_issue') {
            $reason       = trim((string)($payload['reason'] ?? $payload['waiver_reason'] ?? ''));
            $confirmStep2 = (string)($payload['confirm_step2'] ?? '');
            $confirmToken = trim((string)($payload['confirm_token'] ?? ''));

            if (mb_strlen($reason) < 3) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'A mandatory authorization reason (at least 3 characters) is required.'];
            }
            if ($req['status'] === 'issued' || !empty($req['certificate_id'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'A certificate has already been issued for this request.'];
            }
            if ((int)$req['fee_waived'] === 1) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'A fee waiver has already been authorized for this request.'];
            }

            $elig = evaluateCertificateRequestEligibility($requestId, $pdo);
            if ((int)($elig['pending_alloc_minor'] ?? 0) > 0) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'Cannot authorize & issue while a payment submission (₹' . minorUnitsToDecimal((int)$elig['pending_alloc_minor']) . ') is awaiting verification. Verify or reject the submitted payment first.',
                ];
            }
            if (empty($elig['can_authorize_issue'])) {
                $pdo->rollBack();
                if ($req['status'] === 'correction_required') {
                    return ['success' => false, 'message' => 'Correction Required: institute must submit corrections before special authorization or issuance.'];
                }
                if ($req['status'] === 'rejected') {
                    return ['success' => false, 'message' => 'Rejected requests cannot be authorized or issued.'];
                }
                if (empty($elig['sc_completed'])) {
                    return ['success' => false, 'message' => 'Course completion is required before issuing a certificate.'];
                }
                if ((int)($elig['outstanding_minor'] ?? 0) <= 0) {
                    return ['success' => false, 'message' => 'No outstanding balance remains. Use normal Verify & Issue instead.'];
                }
                return ['success' => false, 'message' => (string)($elig['approve_blockers'][0] ?? 'This request is not eligible for special authorization.')];
            }
            if ($confirmStep2 !== '1') {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Final confirmation (Step 2) is required before authorizing and issuing.'];
            }

            $tokenCheck = consumeSpecialCertificateAuthorizationToken(
                $confirmToken,
                $adminId,
                $requestId,
                (int)$elig['outstanding_minor'],
                $reason
            );
            if (empty($tokenCheck['valid'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => (string)($tokenCheck['message'] ?? 'Invalid or expired authorization confirmation.')];
            }

            $waiveMinor = (int)$elig['outstanding_minor'];
            $waivedDec  = minorUnitsToDecimal($waiveMinor);

            $pdo->prepare("
                UPDATE `certificate_requests`
                SET `fee_waived` = 1,
                    `waived_amount` = :waived_amt,
                    `fee_waiver_reason` = :r,
                    `fee_waived_by` = :wby,
                    `fee_waived_at` = NOW(),
                    `payment_status` = 'fee_waived'
                WHERE `id` = :id
            ")->execute([
                ':waived_amt' => $waivedDec,
                ':r'          => mb_substr($reason, 0, 255),
                ':wby'        => $adminId > 0 ? $adminId : null,
                ':id'         => $requestId,
            ]);

            $alloc = allocateStudentAndEnrollmentNumbers($pdo, (int)$req['student_id'], (int)$req['course_id'], (int)$req['student_course_id']);
            if (empty($alloc['success'])) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                return ['success' => false, 'message' => (string)($alloc['message'] ?? 'Unable to allocate registration and enrollment numbers.')];
            }
            $regNo    = (string)$alloc['registration_no'];
            $enrollNo = (string)$alloc['enrollment_no'];
            $grade    = trim((string)($payload['grade'] ?? ($req['grade'] ?? '')));

            $certRes = certifyStudentCourse(
                (int)$req['student_id'],
                (int)$req['course_id'],
                $adminId > 0 ? $adminId : null,
                $grade,
                $regNo,
                $enrollNo,
                $centreId,
                (int)$req['student_course_id'],
                $requestId
            );
            if (empty($certRes['success'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => (string)($certRes['message'] ?? 'Certificate issuance failed.')];
            }

            $certDbId = (int)($certRes['cert_db_id'] ?? 0);
            if ($certDbId <= 0 && !empty($certRes['certificate_id'])) {
                $cIdStmt = $pdo->prepare('SELECT `id` FROM `certificates` WHERE `certificate_id` = :code LIMIT 1');
                $cIdStmt->execute([':code' => $certRes['certificate_id']]);
                $certDbId = (int)$cIdStmt->fetchColumn();
            }

            $pdo->prepare("
                UPDATE `certificate_requests`
                SET `status` = 'issued',
                    `payment_status` = 'fee_waived',
                    `student_verified` = 1,
                    `student_verified_by` = COALESCE(`student_verified_by`, :aid1),
                    `student_verified_at` = COALESCE(`student_verified_at`, NOW()),
                    `numbers_generated` = 1,
                    `numbers_generated_by` = COALESCE(`numbers_generated_by`, :aid2),
                    `numbers_generated_at` = COALESCE(`numbers_generated_at`, NOW()),
                    `generated_registration_no` = :reg,
                    `generated_enrollment_no` = :enr,
                    `certificate_id` = :cert_id,
                    `issued_at` = NOW(),
                    `reviewed_by` = COALESCE(`reviewed_by`, :aid3),
                    `reviewed_at` = COALESCE(`reviewed_at`, NOW())
                WHERE `id` = :id
            ")->execute([
                ':aid1'    => $adminId > 0 ? $adminId : null,
                ':aid2'    => $adminId > 0 ? $adminId : null,
                ':reg'     => $regNo,
                ':enr'     => $enrollNo,
                ':cert_id' => $certDbId > 0 ? $certDbId : null,
                ':aid3'    => $adminId > 0 ? $adminId : null,
                ':id'      => $requestId,
            ]);

            $pdo->commit();

            if (function_exists('logAdminActivity')) {
                logAdminActivity(
                    'certificate_authorized_and_issued',
                    'certificate_request',
                    $requestId,
                    "Special authorization by Admin #{$adminId}: waived ₹{$waivedDec} (Verified paid: ₹{$elig['verified_paid_amount']}) and issued certificate {$certRes['certificate_id']} for {$reqNo}. Reason: {$reason}",
                    $adminId
                );
            }
            if (function_exists('createNotification')) {
                createNotification(
                    'institute',
                    $centreId,
                    'certificate_issued',
                    'Official Certificate Issued (Authorized)',
                    "Certificate {$certRes['certificate_id']} issued for request {$reqNo} (waived balance: ₹{$waivedDec}).",
                    instituteUrl('certificates/requests.php?status=issued&search=' . urlencode((string)$certRes['certificate_id'])),
                    'certificate',
                    $certDbId
                );
            }

            return [
                'success'        => true,
                'message'        => "Authorized & issued certificate {$certRes['certificate_id']} (Waived: ₹{$waivedDec}, Verified Revenue: ₹{$elig['verified_paid_amount']}).",
                'certificate_id' => $certRes['certificate_id'],
                'cert_db_id'     => $certDbId,
                'waived_amount'  => $waivedDec,
                'verified_paid'  => $elig['verified_paid_amount'],
            ];
        }

        if ($action === 'approve') {
            $elig = evaluateCertificateRequestEligibility($requestId, $pdo);
            if (empty($elig['can_approve'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => (string)($elig['approve_blockers'][0] ?? 'This request is not eligible for approval.')];
            }

            // Keep cached payment_status synchronized with authoritative minor-unit calculation
            $pdo->prepare("UPDATE `certificate_requests` SET `status` = 'approved', `payment_status` = :ps, `reviewed_by` = :aid, `reviewed_at` = NOW() WHERE `id` = :id")
                ->execute([
                    ':ps'  => $elig['effective_payment_status'],
                    ':aid' => $adminId > 0 ? $adminId : null,
                    ':id'  => $requestId,
                ]);
            $pdo->commit();
            if (function_exists('createNotification')) {
                createNotification('institute', $centreId, 'certificate_request_approved', 'Certificate Request Approved', "Request {$reqNo} has been approved and is queued for certificate issuance.", instituteUrl('certificates/requests.php?search=' . urlencode($reqNo)), 'certificate_request', $requestId);
            }
            if (function_exists('logAdminActivity')) {
                logAdminActivity('certificate_request_approved', 'certificate_request', $requestId, "Approved certificate request {$reqNo} (Fee: ₹{$elig['certification_fee']}, Paid: ₹{$elig['verified_paid_amount']}, Waived: ₹{$elig['waived_amount']}).", $adminId);
            }
            return ['success' => true, 'message' => 'Certificate request approved. Ready for official certificate issuance.'];
        }

        // action === 'issue' (Final Official Certificate Generation stage AFTER payment, verification & number allocation)
        $elig = evaluateCertificateRequestEligibility($requestId, $pdo);
        if (empty($elig['can_issue'])) {
            $pdo->rollBack();
            if ($req['status'] === 'issued' || !empty($req['certificate_id'])) {
                return ['success' => false, 'message' => 'A certificate has already been issued for this request.'];
            }
            if ($req['status'] === 'correction_required') {
                return ['success' => false, 'message' => 'Correction Required: institute must resolve corrections before issuance.'];
            }
            if ($req['status'] === 'rejected') {
                return ['success' => false, 'message' => 'Rejected requests cannot be issued.'];
            }
            if (empty($elig['is_payment_settled'])) {
                return ['success' => false, 'message' => 'Certification fee must be fully paid and verified (or fee waived) before issuing certificate.'];
            }
            if (empty($elig['student_verified'])) {
                return ['success' => false, 'message' => 'Please complete Verify Student Details before generating the certificate.'];
            }
            return ['success' => false, 'message' => 'Student / institute eligibility check failed before issuance.'];
        }

        $regNo    = trim((string)($req['generated_registration_no'] ?: $req['sc_reg_no'] ?: ($req['stu_reg_no'] ?? '')));
        $enrollNo = trim((string)($req['generated_enrollment_no'] ?: $req['sc_enr_no'] ?: ($req['stu_enr_no'] ?? '')));

        // Final confirmed certificate generation: atomically assign Enrollment Number (and Registration No. if missing)
        if ($regNo === '' || $enrollNo === '') {
            $alloc = allocateStudentAndEnrollmentNumbers($pdo, (int)$req['student_id'], (int)$req['course_id'], (int)$req['student_course_id']);
            if (empty($alloc['success'])) {
                $pdo->rollBack();
                return ['success' => false, 'message' => (string)($alloc['message'] ?? 'Unable to allocate Enrollment Number during certificate generation.')];
            }
            $regNo    = (string)($alloc['registration_no'] ?? $regNo);
            $enrollNo = (string)($alloc['enrollment_no'] ?? $enrollNo);
            $pdo->prepare("
                UPDATE `certificate_requests`
                SET `numbers_generated` = 1,
                    `numbers_generated_by` = COALESCE(`numbers_generated_by`, :aid),
                    `numbers_generated_at` = COALESCE(`numbers_generated_at`, NOW()),
                    `generated_registration_no` = :reg,
                    `generated_enrollment_no` = :enr
                WHERE `id` = :id
            ")->execute([
                ':aid' => $adminId > 0 ? $adminId : null,
                ':reg' => $regNo,
                ':enr' => $enrollNo,
                ':id'  => $requestId,
            ]);
        }

        $grade    = trim((string)($payload['grade'] ?? ($req['grade'] ?? '')));

        $certRes = certifyStudentCourse(
            (int)$req['student_id'],
            (int)$req['course_id'],
            $adminId > 0 ? $adminId : null,
            $grade,
            $regNo,
            $enrollNo,
            $centreId,
            (int)$req['student_course_id'],
            $requestId
        );
        if (empty($certRes['success'])) {
            $pdo->rollBack();
            return ['success' => false, 'message' => (string)($certRes['message'] ?? 'Certificate issuance failed.')];
        }

        $certDbId = (int)($certRes['cert_db_id'] ?? 0);
        if ($certDbId <= 0 && !empty($certRes['certificate_id'])) {
            $cIdStmt = $pdo->prepare('SELECT `id` FROM `certificates` WHERE `certificate_id` = :code LIMIT 1');
            $cIdStmt->execute([':code' => $certRes['certificate_id']]);
            $certDbId = (int)$cIdStmt->fetchColumn();
        }

        $pdo->prepare("
            UPDATE `certificate_requests`
            SET `status` = 'issued',
                `payment_status` = :ps,
                `certificate_id` = :cert_id,
                `issued_at` = NOW(),
                `reviewed_by` = COALESCE(`reviewed_by`, :aid),
                `reviewed_at` = COALESCE(`reviewed_at`, NOW())
            WHERE `id` = :id
        ")->execute([
            ':ps'      => $elig['effective_payment_status'],
            ':cert_id' => $certDbId > 0 ? $certDbId : null,
            ':aid'     => $adminId > 0 ? $adminId : null,
            ':id'      => $requestId,
        ]);

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('certificate_issued', 'certificate_request', $requestId, "Issued official certificate {$certRes['certificate_id']} for request {$reqNo}.", $adminId);
        }
        if (function_exists('createNotification')) {
            createNotification(
                'institute',
                $centreId,
                'certificate_issued',
                'Official Certificate Issued',
                "Certificate {$certRes['certificate_id']} issued for request {$reqNo}.",
                instituteUrl('certificates/requests.php?status=issued&search=' . urlencode((string)$certRes['certificate_id'])),
                'certificate',
                $certDbId
            );
        }
        return [
            'success'        => true,
            'message'        => 'Official certificate issued: ' . $certRes['certificate_id'],
            'certificate_id' => $certRes['certificate_id'],
            'cert_db_id'     => $certDbId,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('reviewCertificateRequest failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to process certificate request.'];
    }
}
