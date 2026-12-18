<?php
declare(strict_types=1);

$requiredPermission = 'certificate_requests_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$reqId   = max(0, (int)($_GET['request_id'] ?? $_GET['id'] ?? $_POST['request_id'] ?? 0));
$adminId = (int)($_SESSION['admin_id'] ?? 0);

$row = $reqId > 0 ? getCertificateRequestById($reqId, null) : null;
if (!$row) {
    flashSet('cert_req_err', 'Certificate request not found.');
    header('Location: requests.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_vstu_err', 'Security token invalid or expired.');
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        if (in_array($action, ['verify_student', 'generate_numbers', 'correction_required', 'reject'], true)) {
            $res = reviewCertificateRequest($reqId, $action, $adminId, $_POST);
            flashSet(!empty($res['success']) ? 'cert_vstu_ok' : 'cert_vstu_err', (string)($res['message'] ?? 'Updated successfully.'));
        } else {
            flashSet('cert_vstu_err', 'Unsupported action.');
        }
    }
    header('Location: verify_student.php?request_id=' . $reqId);
    exit;
}

// Re-fetch authoritative records
$row     = getCertificateRequestById($reqId, null);
$student = getStudentById((int)$row['student_id']) ?: [];
$elig    = $row['eligibility'] ?? evaluateCertificateRequestEligibility($reqId);
$st      = (string)$row['status'];
$stMeta  = getCertificateRequestStatusMeta($st);
$payMeta = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
$csrf    = ensureCsrfToken();

$stuVerified = !empty($elig['student_verified']);
$numGen      = !empty($elig['numbers_generated']);
$paySettled  = !empty($elig['is_payment_settled']);
$scComp      = !empty($elig['sc_completed']);
$canVerify   = !empty($elig['can_verify_student']);
$canGenNums  = !empty($elig['can_generate_numbers']);
$canIssue    = !empty($elig['can_issue']);
$canCorr     = !empty($elig['can_request_correction']);
$canReject   = !empty($elig['can_reject']);

$regNo = trim((string)($row['generated_registration_no'] ?? $row['sc_reg_no'] ?? $student['registration_no'] ?? ''));
$enrNo = trim((string)($row['generated_enrollment_no'] ?? $row['sc_enr_no'] ?? $student['enrollment_no'] ?? ''));
$certCode = trim((string)($row['official_cert_code'] ?? ''));

$photoRaw = $student['profile_photo'] ?? $row['student_photo'] ?? '';
$photo    = !empty($photoRaw) ? resolveUploadUrl('students', (string)$photoRaw) : '';
$initials = strtoupper(mb_substr((string)($row['student_name'] ?? 'S'), 0, 1));

$heroPillCls = match (true) {
    $st === 'rejected' => 'is-danger',
    $stuVerified       => 'is-success',
    default            => 'is-warning',
};
$heroPillTxt = match (true) {
    $st === 'rejected' => 'Rejected',
    $stuVerified       => 'Student Verified',
    default            => 'Awaiting Student Verification',
};

$addressText = trim((string)($student['address'] ?? ''));
$cityStatePin = trim(
    implode(', ', array_filter([
        trim((string)($student['city'] ?? '')),
        trim((string)($student['state'] ?? '')),
    ])) . (!empty($student['pincode']) ? ' - ' . trim((string)$student['pincode']) : ''),
    ' -,'
);
$fullAddress = trim(implode("\n", array_filter([$addressText, $cityStatePin])));

$flashOk  = flashGet('cert_vstu_ok');
$flashErr = flashGet('cert_vstu_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Verify Student Details <?= e($row['request_no']) ?> — ACESD Admin</title>
    <style>
        .vs-kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        @media (max-width: 991px) {
            .vs-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        }
        @media (max-width: 360px) {
            .vs-kpi-strip { grid-template-columns: 1fr; }
        }
        .vs-kpi-tile {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 15px 17px;
            box-shadow: 0 2px 10px -2px rgba(0, 45, 84, 0.06);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .vs-kpi-tile.is-emerald { border-left: 4px solid #059669; }
        .vs-kpi-tile.is-amber { border-left: 4px solid #d97706; }
        .vs-kpi-tile.is-sky { border-left: 4px solid #0284c7; }
        .vs-kpi-tile.is-rose { border-left: 4px solid #dc2626; }
        .vs-kpi-ico {
            width: 40px;
            height: 40px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .vs-kpi-tile.is-emerald .vs-kpi-ico { background: #ecfdf5; color: #059669; }
        .vs-kpi-tile.is-amber .vs-kpi-ico { background: #fffbeb; color: #d97706; }
        .vs-kpi-tile.is-sky .vs-kpi-ico { background: #f0f9ff; color: #0284c7; }
        .vs-kpi-tile.is-rose .vs-kpi-ico { background: #fef2f2; color: #dc2626; }

        .vapp-pms-wrap.vs-wrap .info-card {
            opacity: 1 !important;
            animation: none !important;
        }
        .vs-verify-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 12px 24px;
            border-radius: 12px;
            border: 0;
            background: linear-gradient(135deg, #002d54 0%, #0284c7 100%);
            color: #ffffff;
            font-size: 0.9rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 8px 20px -4px rgba(0, 45, 84, 0.35);
            transition: transform 0.16s ease, box-shadow 0.16s ease;
        }
        .vs-verify-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px -4px rgba(2, 132, 199, 0.42);
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <div class="vapp-pms-wrap vs-wrap">

            <?php if ($flashOk): ?>
                <div class="alert alert-success flex items-center gap-2 rounded-2xl mb-4" role="alert">
                    <i class="fas fa-check-circle"></i>
                    <span><?= e($flashOk) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($flashErr): ?>
                <div class="alert alert-danger flex items-center gap-2 rounded-2xl mb-4" role="alert">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span><?= e($flashErr) ?></span>
                </div>
            <?php endif; ?>

            <!-- Compact Gradient Hero Banner -->
            <div class="client-header">
                <div class="header-content">
                    <div class="header-with-actions">
                        <div class="header-title-section">
                            <div class="flex items-center gap-4">
                                <?php if ($photo !== ''): ?>
                                    <img src="<?= e($photo) ?>" alt="<?= e($row['student_name']) ?>" class="header-avatar" />
                                <?php else: ?>
                                    <div class="header-avatar"><?= e($initials) ?></div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="client-title-row">
                                        <h1 class="client-title">Verify Student Details</h1>
                                        <span class="header-status-pill <?= e($heroPillCls) ?>"><?= e($heroPillTxt) ?></span>
                                        <span class="header-status-pill font-mono"><?= e($row['request_no']) ?></span>
                                    </div>
                                    <div class="client-meta">
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-user-graduate"></i>
                                            <span><?= e($row['student_name']) ?> (<span class="font-mono"><?= e($row['student_code']) ?></span>)</span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-building-columns"></i>
                                            <span><?= e($row['centre_name']) ?> (<?= e($row['centre_code']) ?>)</span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-book-open"></i>
                                            <span><?= e($row['course_name']) ?></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="action-buttons">
                            <a href="../students/view.php?id=<?= (int)$row['student_id'] ?>" class="vapp-btn-action">
                                <i class="fa-solid fa-user"></i>
                                <span>Student Profile</span>
                            </a>
                            <a href="request_view.php?id=<?= $reqId ?>" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-file-lines"></i>
                                <span>Request Details</span>
                            </a>
                            <a href="requests.php" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>Back to Requests</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4-Step Eligibility Checklist Strip -->
            <div class="vs-kpi-strip">
                <div class="vs-kpi-tile <?= $paySettled ? 'is-emerald' : 'is-amber' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">1. Payment Check</div>
                        <div class="mt-1 text-base font-extrabold <?= $paySettled ? 'text-emerald-700' : 'text-amber-700' ?>"><?= e($payMeta['label']) ?></div>
                        <div class="text-[11px] text-slate-500 mt-0.5">Fee: &#8377;<?= e((string)$elig['certification_fee']) ?></div>
                    </div>
                    <div class="vs-kpi-ico"><i class="fa-solid <?= $paySettled ? 'fa-circle-check' : 'fa-hourglass-half' ?>"></i></div>
                </div>

                <div class="vs-kpi-tile <?= $scComp ? 'is-emerald' : 'is-rose' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">2. Course Completion</div>
                        <div class="mt-1 text-base font-extrabold <?= $scComp ? 'text-emerald-700' : 'text-rose-700' ?>"><?= $scComp ? 'Completed' : 'Incomplete' ?></div>
                        <div class="text-[11px] text-slate-500 mt-0.5">
                            <?= !empty($row['completion_date']) ? e(date('d M Y', strtotime((string)$row['completion_date']))) : 'Date missing' ?>
                            <?= !empty($row['grade']) ? ' &bull; Grade ' . e($row['grade']) : '' ?>
                        </div>
                    </div>
                    <div class="vs-kpi-ico"><i class="fa-solid fa-graduation-cap"></i></div>
                </div>

                <div class="vs-kpi-tile <?= $stuVerified ? 'is-emerald' : 'is-sky' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">3. Student Verification</div>
                        <div class="mt-1 text-base font-extrabold <?= $stuVerified ? 'text-emerald-700' : 'text-[#0284c7]' ?>"><?= $stuVerified ? 'Verified' : ($canVerify ? 'Ready to Verify' : 'Blocked') ?></div>
                        <div class="text-[11px] text-slate-500 mt-0.5"><?= $stuVerified && !empty($row['verified_by_name']) ? 'By ' . e($row['verified_by_name']) : 'Identity & documents' ?></div>
                    </div>
                    <div class="vs-kpi-ico"><i class="fa-solid fa-user-check"></i></div>
                </div>

                <div class="vs-kpi-tile <?= $numGen ? 'is-emerald' : 'is-sky' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">4. Number Allocation</div>
                        <div class="mt-1 text-base font-extrabold <?= $numGen ? 'text-emerald-700' : 'text-slate-600' ?>"><?= $numGen ? 'Allocated' : 'Pending' ?></div>
                        <div class="text-[11px] font-mono text-slate-500 truncate mt-0.5"><?= $regNo !== '' ? e($regNo) : 'After verification' ?></div>
                    </div>
                    <div class="vs-kpi-ico"><i class="fa-solid fa-hashtag"></i></div>
                </div>
            </div>

            <!-- Card 1: Student Identity & Contact Profile -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern client"><i class="fa-solid fa-id-card"></i></div>
                        <div>
                            <h3 class="card-title-modern">Student Identity &amp; Personal Record</h3>
                            <p class="text-xs text-slate-500 mt-0.5 mb-0">Verify spelling of student name, parent details, contact info, and photo before certificate issuance</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="card-badge font-mono"><?= e($row['student_code']) ?></span>
                        <?php if (userCanAccess('students_manage')): ?>
                            <a href="../students/edit.php?id=<?= (int)$row['student_id'] ?>" class="btn btn-xs btn-outline-primary">
                                <i class="fas fa-pen-to-square mr-1"></i> Edit Student
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body-modern">
                    <div class="contact-layout">
                        <div class="owner-photo-box">
                            <?php if ($photo !== ''): ?>
                                <img src="<?= e($photo) ?>" alt="<?= e($row['student_name']) ?>" />
                            <?php else: ?>
                                <span><?= e($initials) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="info-grid">
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user"></i>Full Name (On Certificate)</span>
                                <span class="info-value-modern"><?= e((string)($student['full_name'] ?: $row['student_name'])) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-id-badge"></i>Student ID</span>
                                <span class="info-value-modern mono"><?= e($row['student_code']) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user-tie"></i>Father's Name</span>
                                <span class="info-value-modern"><?= e((string)(($student['father_name'] ?? '') ?: '—')) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user-group"></i>Mother's Name</span>
                                <span class="info-value-modern"><?= e((string)(($student['mother_name'] ?? '') ?: '—')) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-cake-candles"></i>Date of Birth</span>
                                <span class="info-value-modern"><?= !empty($student['date_of_birth']) ? e(date('d M Y', strtotime((string)$student['date_of_birth']))) : '—' ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-venus-mars"></i>Gender</span>
                                <span class="info-value-modern"><?= e(!empty($student['gender']) ? ucfirst((string)$student['gender']) : '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-phone"></i>Mobile</span>
                                <span class="info-value-modern mono"><?= e((string)(($student['mobile'] ?? $row['student_mobile'] ?? '') ?: '—')) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-envelope"></i>Email</span>
                                <span class="info-value-modern"><?= e((string)(($student['email'] ?? $row['student_email'] ?? '') ?: '—')) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-hashtag"></i>Permanent Reg. No.</span>
                                <span class="info-value-modern mono"><?= e($regNo !== '' ? $regNo : 'Will be allocated') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-address-card"></i>Aadhar / ID No.</span>
                                <span class="info-value-modern mono"><?= e((string)(($student['aadhar'] ?? '') ?: '—')) ?></span>
                            </div>
                        </div>
                    </div>

                    <?php if ($fullAddress !== ''): ?>
                        <div class="address-box mt-4">
                            <div class="address-content">
                                <div class="box-subtitle">Student Address</div>
                                <div style="white-space: pre-wrap;"><?= e($fullAddress) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Card 2: Course Completion & Institute Record -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern contact"><i class="fa-solid fa-book-open"></i></div>
                        <h3 class="card-title-modern">Course Completion &amp; Institute Record</h3>
                    </div>
                    <div class="card-badge font-mono"><?= e($row['course_code'] ?: 'COURSE') ?></div>
                </div>
                <div class="card-body-modern">
                    <div class="info-grid">
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-building-columns"></i>Authorized Institute</span>
                            <span class="info-value-modern">
                                <a href="../centres/details.php?id=<?= (int)$row['centre_id'] ?>"><?= e($row['centre_name']) ?></a>
                            </span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-code"></i>Centre Code</span>
                            <span class="info-value-modern mono"><?= e($row['centre_code'] ?: '—') ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-book"></i>Course Name</span>
                            <span class="info-value-modern"><?= e($row['course_name']) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-calendar-check"></i>Completion Date</span>
                            <span class="info-value-modern"><?= !empty($row['completion_date']) ? e(date('d M Y', strtotime((string)$row['completion_date']))) : '—' ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color:#059669;">
                            <span class="info-label-modern"><i class="fa-solid fa-award" style="color:#059669;"></i>Approved Grade</span>
                            <span class="info-value-modern mono text-emerald-700"><?= e($row['grade'] ?: '—') ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-barcode"></i>Enrollment No.</span>
                            <span class="info-value-modern mono"><?= e($enrNo !== '' ? $enrNo : 'Will be allocated') ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-layer-group"></i>Batch / Source</span>
                            <span class="info-value-modern"><?= e(($row['batch_code'] ?: '—') . ' / ' . ucfirst((string)($row['registration_source'] ?? 'institute'))) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-indian-rupee-sign"></i>Payment Verification</span>
                            <span class="info-value-modern"><?= e($payMeta['label']) ?> (&#8377;<?= e((string)$elig['certification_fee']) ?>)</span>
                        </div>
                    </div>

                    <?php if (!empty($row['remarks'])): ?>
                        <div class="address-box mt-4">
                            <div class="address-content">
                                <div class="box-subtitle">Institute Submission Remarks</div>
                                <div style="white-space: pre-wrap;"><?= e($row['remarks']) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Card 3: Verification Decision -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern creds"><i class="fa-solid fa-user-check"></i></div>
                        <h3 class="card-title-modern">Student Verification Decision</h3>
                    </div>
                    <div class="card-badge"><?= e($stMeta['label']) ?></div>
                </div>
                <div class="card-body-modern">
                    <?php if ($stuVerified): ?>
                        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 space-y-3">
                            <div class="flex items-center gap-2.5 text-emerald-900 font-bold text-base">
                                <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
                                <span>Student &amp; Course Details Verified</span>
                            </div>
                            <div class="text-xs text-emerald-900 space-y-1">
                                <?php if (!empty($row['verified_by_name'])): ?>
                                    <div>Verified By: <strong><?= e($row['verified_by_name']) ?></strong></div>
                                <?php endif; ?>
                                <?php if (!empty($row['student_verified_at'])): ?>
                                    <div>Verified At: <span><?= e(date('d M Y, h:i A', strtotime((string)$row['student_verified_at']))) ?></span></div>
                                <?php endif; ?>
                                <?php if (!empty($row['student_verification_notes'])): ?>
                                    <div>Notes: <span><?= e($row['student_verification_notes']) ?></span></div>
                                <?php endif; ?>
                            </div>
                            <div class="flex flex-wrap gap-2 pt-2">
                                <?php if ($canGenNums): ?>
                                    <form method="POST" class="inline m-0">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                        <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                                        <input type="hidden" name="action" value="generate_numbers" />
                                        <button type="submit" class="btn btn-sm btn-success font-semibold">
                                            <i class="fa-solid fa-hashtag mr-1"></i> Generate Reg. &amp; Enroll. No.
                                        </button>
                                    </form>
                                <?php elseif ($canIssue): ?>
                                    <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-success font-semibold">
                                        <i class="fa-solid fa-award mr-1"></i> Proceed to Certificate Generation
                                    </a>
                                <?php elseif ($certCode !== ''): ?>
                                    <a href="<?= e('view.php?id=' . urlencode($certCode)) ?>" class="btn btn-sm btn-outline-primary font-semibold">
                                        <i class="fa-solid fa-eye mr-1"></i> Preview Certificate
                                    </a>
                                <?php endif; ?>
                                <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                                    <i class="fa-solid fa-file-lines mr-1"></i> Request Details
                                </a>
                            </div>
                        </div>

                    <?php elseif (!$canVerify): ?>
                        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 space-y-3">
                            <div class="flex items-center gap-2 text-amber-900 font-bold text-sm">
                                <i class="fa-solid fa-triangle-exclamation text-amber-600 text-lg"></i>
                                <span>Student Verification Currently Unavailable</span>
                            </div>
                            <ul class="text-xs text-amber-900 space-y-1 pl-5 mb-0">
                                <?php if (!empty($elig['approve_blockers'])): ?>
                                    <?php foreach ($elig['approve_blockers'] as $blk): ?>
                                        <li><?= e((string)$blk) ?></li>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <li>Payment settlement and valid course completion are required before verifying student details.</li>
                                <?php endif; ?>
                            </ul>
                            <div class="flex flex-wrap gap-2 pt-1">
                                <?php if (($elig['primary_action_key'] ?? '') === 'verify_payment' && userCanAccess('institute_payments_manage')): ?>
                                    <a href="verify_payment.php?request_id=<?= $reqId ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                                        <i class="fa-solid fa-receipt mr-1"></i> Open Verify Payment
                                    </a>
                                <?php endif; ?>
                                <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-outline-secondary">Open Request Details</a>
                            </div>
                        </div>

                    <?php else: ?>
                        <form method="POST" id="vsConfirmForm" class="space-y-4">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                            <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                            <input type="hidden" name="action" value="verify_student" />

                            <div>
                                <label for="vsNotesInput" class="form-label text-xs font-bold text-slate-700 mb-1.5">
                                    Verification Notes <span class="text-slate-400 font-normal">(Optional)</span>
                                </label>
                                <input
                                    type="text"
                                    name="verification_notes"
                                    id="vsNotesInput"
                                    maxlength="500"
                                    class="form-control rounded-xl"
                                    placeholder="Documents, attendance, student spelling, and assessment grade checked..."
                                />
                            </div>

                            <label class="flex items-start gap-2.5 rounded-xl border border-sky-200 bg-sky-50/80 p-3.5 text-xs text-sky-950 cursor-pointer">
                                <input type="checkbox" id="vsConfirmCheck" required class="mt-0.5" />
                                <span>
                                    I confirm that the student's identity, course completion date, approved grade, and required documents have been verified and are ready for Registration &amp; Enrollment Number generation.
                                </span>
                            </label>

                            <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                                <div class="flex flex-wrap gap-2">
                                    <?php if ($canCorr): ?>
                                        <button type="button" id="vsToggleCorrBtn" class="btn btn-sm btn-outline-warning font-semibold">
                                            <i class="fa-solid fa-edit mr-1"></i> Request Correction
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canReject): ?>
                                        <button type="button" id="vsToggleRejBtn" class="btn btn-sm btn-outline-danger font-semibold">
                                            <i class="fa-solid fa-times-circle mr-1"></i> Reject Request
                                        </button>
                                    <?php endif; ?>
                                </div>

                                <button type="submit" id="vsConfirmBtn" class="vs-verify-btn">
                                    <i class="fa-solid fa-user-check"></i>
                                    <span>Confirm Student Verification</span>
                                </button>
                            </div>
                        </form>

                        <?php if ($canCorr): ?>
                        <form method="POST" id="vsCorrForm" class="hidden mt-4 rounded-xl border border-amber-200 bg-amber-50/80 p-4 space-y-2.5">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                            <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                            <input type="hidden" name="action" value="correction_required" />
                            <label for="vsCorrInput" class="form-label text-xs font-bold text-amber-950 mb-0">Correction Instructions <span class="text-rose-600">*</span></label>
                            <textarea name="correction_notes" id="vsCorrInput" rows="2" required class="form-control form-control-sm" placeholder="Describe clearly what the institute needs to correct..."><?= e((string)($row['correction_notes'] ?? '')) ?></textarea>
                            <div class="flex justify-end gap-2">
                                <button type="button" id="vsCancelCorrBtn" class="btn btn-xs btn-outline-secondary">Cancel</button>
                                <button type="submit" class="btn btn-xs btn-warning font-semibold">Return for Correction</button>
                            </div>
                        </form>
                        <?php endif; ?>

                        <?php if ($canReject): ?>
                        <form method="POST" id="vsRejForm" class="hidden mt-4 rounded-xl border border-rose-200 bg-rose-50/80 p-4 space-y-2.5">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                            <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                            <input type="hidden" name="action" value="reject" />
                            <label for="vsRejInput" class="form-label text-xs font-bold text-rose-950 mb-0">Rejection Reason <span class="text-rose-600">*</span></label>
                            <textarea name="reason" id="vsRejInput" rows="2" required class="form-control form-control-sm" placeholder="Enter reason for rejecting this request..."></textarea>
                            <div class="flex justify-end gap-2">
                                <button type="button" id="vsCancelRejBtn" class="btn btn-xs btn-outline-secondary">Cancel</button>
                                <button type="submit" class="btn btn-xs btn-danger font-semibold">Confirm Rejection</button>
                            </div>
                        </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    (function () {
        const corrForm = document.getElementById('vsCorrForm');
        const rejForm = document.getElementById('vsRejForm');
        document.getElementById('vsToggleCorrBtn')?.addEventListener('click', () => {
            rejForm?.classList.add('hidden');
            corrForm?.classList.toggle('hidden');
            if (corrForm && !corrForm.classList.contains('hidden')) {
                document.getElementById('vsCorrInput')?.focus();
            }
        });
        document.getElementById('vsCancelCorrBtn')?.addEventListener('click', () => corrForm?.classList.add('hidden'));
        document.getElementById('vsToggleRejBtn')?.addEventListener('click', () => {
            corrForm?.classList.add('hidden');
            rejForm?.classList.toggle('hidden');
            if (rejForm && !rejForm.classList.contains('hidden')) {
                document.getElementById('vsRejInput')?.focus();
            }
        });
        document.getElementById('vsCancelRejBtn')?.addEventListener('click', () => rejForm?.classList.add('hidden'));
    })();
    </script>
</body>
</html>
