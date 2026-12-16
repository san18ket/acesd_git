<?php
declare(strict_types=1);

$requiredPermission = 'institute_payments_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$centreId = (int)($_GET['centre_id'] ?? 0);

if ($centreId <= 0) {
    http_response_code(404);
    exit('Invalid institute ID.');
}

$details = getInstituteFinancialDetails($centreId);

if (!$details) {
    http_response_code(404);
    exit('Institute not found or access denied.');
}

$centre      = $details['centre'];
$overview    = $details['overview'];
$students    = $details['students'];
$paymentHist = $details['payment_history'];
$pendingStud = $details['pending_students'];

$centreName  = $centre['centre_name'];
$centreCode  = $centre['centre_code'];

$tab = trim((string)($_GET['tab'] ?? 'students'));
$allowedTabs = ['students', 'payments', 'pending'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'students';
}

$centreAuthStatus = $centre['auth_status'] ?? 'active';
$centreStatus     = (int)($centre['status'] ?? 1);
$centreBadge      = $centreAuthStatus === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800';

$flashOk  = flashGet('inst_pay_view_ok');
$flashErr = flashGet('inst_pay_view_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($centreName) ?> — Institute Financial Details</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
        <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

        <!-- Institute Header -->
        <div class="glass-card mb-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="badge bg-sky-100 text-sky-800 font-mono font-bold"><?= e($centreCode) ?></span>
                        <span class="badge <?= $centreBadge ?>">
                            <?= e(ucfirst($centreAuthStatus)) ?> Partner
                        </span>
                    </div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-[#082038] mt-1 mb-0"><?= e($centreName) ?></h1>
                    <div class="text-xs text-slate-500 mt-1">
                        <?= e(($centre['city'] ?? '') . ', ' . ($centre['state'] ?? '')) ?>
                        <?php if (!empty($centre['phone'])): ?> · <?= e($centre['phone']) ?><?php endif; ?>
                        <?php if (!empty($centre['email'])): ?> · <?= e($centre['email']) ?><?php endif; ?>
                        <?php if (!empty($centre['contact_person'])): ?> · Contact: <?= e($centre['contact_person']) ?><?php endif; ?>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="<?= e(adminUrl('institute-payments/index.php')) ?>" class="btn btn-outline"><i class="fas fa-arrow-left mr-1"></i> Back to Institute Payments</a>
                    <a href="<?= e(adminUrl('centres/details.php?id=' . $centreId . '&tab=payments')) ?>" class="btn btn-outline"><i class="fas fa-external-link-alt mr-1"></i> Centre Details</a>
                </div>
            </div>
        </div>

        <!-- Section B: Student Summary Cards -->
        <div class="glass-card mb-4">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
                <?php
                $totalStudents = count($details['students']);
                $paidStudents = array_reduce($details['students'], fn($c, $s) => $c + ($s['status'] === 'paid' ? 1 : 0), 0);
                $settledWaiverStudents = array_reduce($details['students'], fn($c, $s) => $c + ($s['status'] === 'settled_with_waiver' ? 1 : 0), 0);
                $partialStudents = array_reduce($details['students'], fn($c, $s) => $c + ($s['status'] === 'partial' ? 1 : 0), 0);
                $unpaidStudents = array_reduce($details['students'], fn($c, $s) => $c + ($s['status'] === 'unpaid' ? 1 : 0), 0);
                $waivedStudents = array_reduce($details['students'], fn($c, $s) => $c + ($s['status'] === 'waived' ? 1 : 0), 0);
                $noFeeStudents = array_reduce($details['students'], fn($c, $s) => $c + ($s['status'] === 'no_fee' ? 1 : 0), 0);
                $fullyPaidCount = $paidStudents + $settledWaiverStudents;
                ?>
                <!-- Total Students -->
                <div class="p-3 rounded-xl bg-white border border-slate-200">
                    <div class="text-xs font-bold text-slate-500">Total Students</div>
                    <div class="text-2xl font-extrabold text-[#082038] mt-1"><?= number_format($totalStudents) ?></div>
                    <div class="text-[10px] text-slate-400 mt-1">Unique students with certificate requests</div>
                </div>
                <!-- Paid Students (fully paid, excluding waived) -->
                <div class="p-3 rounded-xl bg-white border border-slate-200">
                    <div class="text-xs font-bold text-slate-500">Paid Students</div>
                    <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= number_format($fullyPaidCount) ?></div>
                    <div class="text-[10px] text-slate-400 mt-1"><?= number_format($paidStudents) ?> paid · <?= number_format($settledWaiverStudents) ?> settled w/ waiver</div>
                </div>
                <!-- Partially Paid -->
                <div class="p-3 rounded-xl bg-white border border-slate-200">
                    <div class="text-xs font-bold text-slate-500">Partially Paid</div>
                    <div class="text-2xl font-extrabold text-amber-700 mt-1"><?= number_format($partialStudents) ?></div>
                    <div class="text-[10px] text-slate-400 mt-1">Partial payments received</div>
                </div>
                <!-- Unpaid Students -->
                <div class="p-3 rounded-xl bg-white border border-slate-200">
                    <div class="text-xs font-bold text-slate-500">Unpaid Students</div>
                    <div class="text-2xl font-extrabold text-rose-700 mt-1"><?= number_format($unpaidStudents) ?></div>
                    <?php if ($waivedStudents > 0 || $noFeeStudents > 0): ?>
                    <div class="text-[10px] text-slate-400 mt-1">
                        <?php if ($waivedStudents > 0): ?><?= number_format($waivedStudents) ?> waived<?php endif; ?>
                        <?php if ($waivedStudents > 0 && $noFeeStudents > 0): ?> · <?php endif; ?>
                        <?php if ($noFeeStudents > 0): ?><?= number_format($noFeeStudents) ?> no fee<?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Section C: Financial Summary with Progress Bar -->
            <?php
            $totalFees = array_sum(array_column($details['students'], 'total_fees'));
            $totalReceived = array_sum(array_column($details['students'], 'total_paid'));
            $totalPending = array_sum(array_column($details['students'], 'total_pending'));
            $totalWaived = array_sum(array_column($details['students'], 'waived_total'));
            $pendingVerification = (float)($overview['pending_verification'] ?? 0);
            $firstPaymentDate = $overview['first_payment_date'] ?? null;
            $lastPaymentDate = $overview['last_payment_date'] ?? null;
            $collectionPct = $totalFees > 0 ? round(($totalReceived / $totalFees) * 100, 1) : 0;
            ?>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
                <div class="p-3 rounded-xl bg-white border border-slate-200">
                    <div class="text-xs font-bold text-slate-500">Total Fees</div>
                    <div class="text-xl font-extrabold text-[#082038] mt-1">&#8377;<?= number_format($totalFees, 2) ?></div>
                </div>
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                    <div class="text-xs font-bold text-emerald-800">Received Amount</div>
                    <div class="text-xl font-extrabold text-emerald-900 mt-1">&#8377;<?= number_format($totalReceived, 2) ?></div>
                </div>
                <div class="p-3 rounded-xl bg-purple-50 border border-purple-200">
                    <div class="text-xs font-bold text-purple-800">Waived Amount</div>
                    <div class="text-xl font-extrabold text-purple-900 mt-1">&#8377;<?= number_format($totalWaived, 2) ?></div>
                </div>
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200">
                    <div class="text-xs font-bold text-amber-800">Pending Amount</div>
                    <div class="text-xl font-extrabold text-amber-900 mt-1">&#8377;<?= number_format($totalPending, 2) ?></div>
                </div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
                <div class="p-3 rounded-xl bg-orange-50 border border-orange-200">
                    <div class="text-xs font-bold text-orange-800">Pending Verification</div>
                    <div class="text-xl font-extrabold text-orange-900 mt-1">&#8377;<?= number_format($pendingVerification, 2) ?></div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-xs font-bold text-slate-500">First Payment</div>
                    <div class="text-sm font-medium text-slate-700 mt-1"><?= $firstPaymentDate ? e(date('d M Y', strtotime((string)$firstPaymentDate))) : '—' ?></div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-xs font-bold text-slate-500">Last Payment</div>
                    <div class="text-sm font-medium text-slate-700 mt-1"><?= $lastPaymentDate ? e(date('d M Y', strtotime((string)$lastPaymentDate))) : '—' ?></div>
                </div>
                <div class="p-3 rounded-xl bg-indigo-50 border border-indigo-200">
                    <div class="text-xs font-bold text-indigo-800">Collection %</div>
                    <div class="text-xl font-extrabold text-indigo-900 mt-1"><?= number_format($collectionPct, 1) ?>%</div>
                </div>
            </div>

            <!-- Collection Progress Bar -->
            <div class="mb-4">
                <div class="flex items-center justify-between text-xs mb-1">
                    <span class="font-bold text-slate-500">Payment Collection Progress</span>
                    <span class="font-bold text-indigo-700"><?= number_format($collectionPct, 1) ?>%</span>
                </div>
                <div class="h-3 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full bg-gradient-to-r from-indigo-500 to-emerald-500 rounded-full transition-all duration-500" style="width: <?= $collectionPct ?>%"></div>
                </div>
            </div>
        </div>

        <!-- Tab Navigation -->
        <div class="glass-card mb-4">
            <div class="flex flex-wrap gap-1" role="tablist">
                <a href="<?= e(adminUrl('institute-payments/view.php?centre_id=' . $centreId . '&tab=students')) ?>"
                   class="btn btn-sm <?= $tab === 'students' ? 'btn-primary' : 'btn-outline-secondary' ?>"
                   role="tab" aria-selected="<?= $tab === 'students' ? 'true' : 'false' ?>">
                    <i class="fas fa-user-graduate mr-1"></i> Student Payments
                </a>
                <a href="<?= e(adminUrl('institute-payments/view.php?centre_id=' . $centreId . '&tab=payments')) ?>"
                   class="btn btn-sm <?= $tab === 'payments' ? 'btn-primary' : 'btn-outline-secondary' ?>"
                   role="tab" aria-selected="<?= $tab === 'payments' ? 'true' : 'false' ?>">
                    <i class="fas fa-receipt mr-1"></i> Payment History
                </a>
                <a href="<?= e(adminUrl('institute-payments/view.php?centre_id=' . $centreId . '&tab=pending')) ?>"
                   class="btn btn-sm <?= $tab === 'pending' ? 'btn-primary' : 'btn-outline-secondary' ?>"
                   role="tab" aria-selected="<?= $tab === 'pending' ? 'true' : 'false' ?>">
                    <i class="fas fa-hourglass-half mr-1"></i> Pending Payments
                </a>
            </div>
        </div>

        <?php if ($tab === 'students'): ?>
            <!-- TAB 1: Student Payments -->
            <div class="glass-card mb-4">
                <!-- Student Payments Table - Course-level rows -->
                <section class="table-card">
                    <?php
                    // Flatten student courses for course-level display
                    $courseRows = [];
                    foreach ($details['students'] as $stu) {
                        foreach ($stu['courses'] as $course) {
                            $courseRows[] = [
                                'student_db_id' => $stu['student_db_id'],
                                'student_name' => $stu['student_name'],
                                'student_code' => $stu['student_code'],
                                'course_title' => $course['course_title'],
                                'course_code' => $course['course_code'],
                                'cert_fee' => $course['cert_fee'],
                                'verified_paid' => $course['verified_paid'],
                                'pending_alloc' => $course['pending_alloc'],
                                'outstanding' => $course['outstanding'],
                                'status' => $course['status'],
                                'payment_status' => $course['payment_status'],
                                'official_cert' => $course['official_cert'],
                                'issue_date' => $course['issue_date'],
                                'delivery_status' => $course['delivery_status'],
                                'request_id' => $course['request_id'],
                                'grade' => $course['grade'],
                                'completion_date' => $course['completion_date'],
                                'fee_waived' => $course['fee_waived'],
                                'waived_amount' => $course['waived_amount'],
                                'last_payment_date' => $course['last_payment_date'] ?? null,
                            ];
                        }
                    }
                    ?>
                    <?= renderListingSectionHeader('Student Certification Fee Details', count($courseRows), 'studentPaymentsTotal') ?>
                    <?php if (empty($courseRows)): ?>
                        <?= renderListingEmptyState('No Students Found', 'No student enrollment records found for this institute.', '', 'fas fa-user-graduate') ?>
                    <?php else: ?>
                        <div class="modern-table-container">
                            <table class="modern-table">
                                <thead>
                                    <tr>
                                        <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                                        <th>Student Name</th>
                                        <th class="col-priority-2">Course</th>
                                        <th class="col-priority-3">Total Fees</th>
                                        <th class="col-priority-2 text-right">Paid Amount</th>
                                        <th class="col-priority-2 text-right">Pending Amount</th>
                                        <th class="col-priority-2">Last Payment Date</th>
                                        <th class="col-priority-2">Payment Status</th>
                                        <th class="table-col-actions text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($courseRows as $idx => $course): 
                                        $srNo = $idx + 1;
                                    ?>
                                    <tr>
                                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                        <td class="font-semibold text-[#082038]">
                                            <a href="<?= e(adminUrl('students/view.php?id=' . $course['student_db_id'])) ?>" class="no-underline hover:underline" target="_blank">
                                                <?= e($course['student_name']) ?>
                                            </a>
                                            <div class="text-xs text-slate-500 font-mono"><?= e($course['student_code']) ?></div>
                                        </td>
                                        <td class="col-priority-2">
                                            <div class="text-sm text-slate-700"><?= e($course['course_title']) ?>
                                                <?php if (!empty($course['course_code'])): ?>
                                                    <span class="text-xs text-slate-400 font-mono ml-1">(<?= e($course['course_code']) ?>)</span>
                                                <?php endif; ?>
                                                <?php if (!empty($course['official_cert'])): ?>
                                                    <span class="badge bg-emerald-100 text-emerald-700 ml-1">Issued</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="col-priority-3 text-right font-mono text-xs">&#8377;<?= number_format((float)$course['cert_fee'], 2) ?></td>
                                        <td class="col-priority-2 text-right font-mono text-xs text-emerald-700">&#8377;<?= number_format((float)$course['verified_paid'], 2) ?></td>
                                        <td class="col-priority-2 text-right font-mono text-xs <?= $course['outstanding'] > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= number_format((float)$course['outstanding'], 2) ?></td>
                                        <td class="col-priority-2 text-xs text-slate-600">
                                            <?php if (!empty($course['pending_alloc']) && (float)$course['pending_alloc'] > 0): ?>
                                                <span class="text-amber-600">Pending verification</span>
                                            <?php elseif (!empty($course['last_payment_date'])): ?>
                                                <?= e(date('d M Y', strtotime((string)$course['last_payment_date']))) ?>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </td>
                                        <td class="col-priority-2">
                                            <span class="cust-toggle-pill 
                                                <?php 
                                                    $st = $course['status'];
                                                    echo match($st) {
                                                        'paid' => 'is-active',
                                                        'settled_with_waiver' => 'is-info',
                                                        'partial' => 'is-warning',
                                                        'waived' => 'is-purple',
                                                        'unpaid' => 'is-inactive',
                                                        'no_fee' => 'is-muted',
                                                        'payment_submitted' => 'is-warning',
                                                        'verified_paid' => 'is-active',
                                                        'rejected_payment' => 'is-inactive',
                                                        'fee_waived' => 'is-purple',
                                                        default => 'is-muted',
                                                    }; 
                                                ?>">
                                                <?= e(ucfirst(str_replace('_', ' ', $course['status']))) ?>
                                            </span>
                                        </td>
                                        <td class="table-col-actions text-right">
                                            <button type="button" class="btn btn-xs btn-outline-primary" 
                                                    onclick="openStudentPaymentModal(<?= json_encode($course, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)">
                                                <i class="fas fa-eye mr-1"></i> View Details
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

            <?php elseif ($tab === 'payments'): ?>
                <!-- TAB 2: Payment History -->
                <section class="table-card">
                    <?= renderListingSectionHeader('Payment History', count($details['payment_history']), 'paymentHistoryTotal') ?>
                    <?php if (empty($details['payment_history'])): ?>
                        <?= renderListingEmptyState('No Payments Found', 'No payment transactions recorded for this institute.', '', 'fas fa-receipt') ?>
                    <?php else: ?>
                        <div class="modern-table-container">
                            <table class="modern-table">
                                <thead>
                                    <tr>
                                        <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                                        <th>Payment Reference</th>
                                        <th>Students Covered</th>
                                        <th>Payment Amount</th>
                                        <th>Payment Date</th>
                                        <th>Payment Status</th>
                                        <th class="table-col-actions text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($details['payment_history'] as $idx => $ph): 
                                        $srNo = $idx + 1;
                                    ?>
                                    <tr>
                                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                        <td>
                                            <code class="tbl-code-pill font-bold"><?= e($ph['payment_no']) ?></code>
                                            <?php if (!empty($ph['receipt_no'])): ?>
                                                <code class="tbl-code-pill font-bold text-emerald-700 ml-1"><?= e($ph['receipt_no']) ?></code>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-xs text-slate-700" title="<?= e($ph['request_nos']) ?>">
                                            <?= e($ph['allocation_count']) ?> request(s)
                                        </td>
                                        <td class="font-bold font-mono text-slate-900">&#8377;<?= number_format((float)$ph['amount'], 2) ?></td>
                                        <td class="text-xs text-slate-600"><?= e(date('d M Y', strtotime((string)$ph['payment_date']))) ?></td>
                                        <td>
                                            <span class="cust-toggle-pill 
                                                <?= match($ph['status']) {
                                                    'verified' => 'is-active',
                                                    'rejected' => 'is-inactive',
                                                    'reversed' => 'is-inactive',
                                                    default => 'is-warning',
                                                } ?>">
                                                <?= e(ucfirst($ph['status'])) ?>
                                            </span>
                                        </td>
                                        <td class="table-col-actions text-right">
                                            <?php ob_start(); ?>
                                            <a href="<?= e(adminUrl('institute-payments/receipt.php?id=' . (int)$ph['id'])) ?>" target="_blank" class="action-dropdown-item success"><i class="fas fa-receipt"></i> <span>Official Receipt</span></a>
                                            <?php if (!empty($ph['proof_path'])): ?>
                                                <a href="<?= e(adminUrl('institute-payments/proof.php?id=' . (int)$ph['id'])) ?>" target="_blank" class="action-dropdown-item view"><i class="fas fa-paperclip"></i> <span>View Proof</span></a>
                                            <?php endif; ?>
                                            <?php if ($ph['status'] === 'pending_verification'): ?>
                                                <div class="action-dropdown-divider"></div>
                                                <form method="POST" action="<?= e(adminUrl('institute-payments/index.php')) ?>" class="m-0">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="verify" />
                                                    <input type="hidden" name="payment_id" value="<?= (int)$ph['id'] ?>" />
                                                    <button type="submit" class="action-dropdown-item success"><i class="fas fa-check-circle"></i> <span>Verify Payment</span></button>
                                                </form>
                                                <button type="button" class="action-dropdown-item danger" data-bs-toggle="modal" data-bs-target="#rejectPayModal" data-id="<?= (int)$ph['id'] ?>" data-no="<?= e($ph['payment_no']) ?>"><i class="fas fa-times-circle"></i> <span>Reject Payment</span></button>
                                            <?php elseif ($ph['status'] === 'verified'): ?>
                                                <div class="action-dropdown-divider"></div>
                                                <a href="<?= e(adminUrl('institute-payments/receipt.php?id=' . (int)$ph['id'])) ?>" target="_blank" class="action-dropdown-item success"><i class="fas fa-receipt"></i> <span>Official Receipt</span></a>
                                                <button type="button" class="action-dropdown-item warning" data-bs-toggle="modal" data-bs-target="#reversePayModal" data-id="<?= (int)$ph['id'] ?>" data-no="<?= e($ph['payment_no']) ?>"><i class="fas fa-undo"></i> <span>Reverse Payment</span></button>
                                            <?php endif; ?>
                                            <a href="<?= e(adminUrl('institute-payments/proof.php?id=' . (int)$ph['id'])) ?>" target="_blank" class="action-dropdown-item view"><i class="fas fa-paperclip"></i> <span>View Proof</span></a>
                                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

            <?php else: ?>
                <!-- TAB 3: Pending Payments -->
                <section class="table-card">
                    <?= renderListingSectionHeader('Pending Certification Payments', count($details['pending_students']), 'pendingPaymentsTotal') ?>
                    <?php if (empty($details['pending_students'])): ?>
                        <?= renderListingEmptyState('No Pending Payments', 'All certification fees are settled or waived for this institute.', '<a href="' . e(adminUrl('institute-payments/view.php?centre_id=' . $centreId . '&tab=students')) . '" class="btn btn-primary">View All Students</a>', 'fas fa-circle-check') ?>
                    <?php else: ?>
                        <div class="modern-table-container">
                            <table class="modern-table">
                                <thead>
                                    <tr>
                                        <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                                        <th>Student</th>
                                        <th>Course</th>
                                        <th class="col-priority-3">Total Fees</th>
                                        <th class="col-priority-2 text-right">Paid Amount</th>
                                        <th class="col-priority-2 text-right">Pending Amount</th>
                                        <th class="col-priority-2">Payment Status</th>
                                        <th class="table-col-actions text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($details['pending_students'] as $idx => $ps): 
                                        $srNo = $idx + 1;
                                    ?>
                                    <tr>
                                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                        <td class="font-semibold text-[#082038]"><?= e($ps['student_name']) ?> <code class="tbl-code-pill ml-1"><?= e($ps['student_code']) ?></code></td>
                                        <td><?= e($ps['course_title']) ?></td>
                                        <td class="col-priority-3 font-mono text-xs">&#8377;<?= number_format((float)$ps['total_fees'], 2) ?></td>
                                        <td class="col-priority-2 text-right font-mono text-xs text-emerald-700">&#8377;<?= number_format((float)$ps['paid_amount'], 2) ?></td>
                                        <td class="col-priority-2 text-right font-mono text-xs text-rose-700">&#8377;<?= number_format((float)$ps['pending_amount'], 2) ?></td>
                                        <td>
                                            <span class="cust-toggle-pill 
                                                <?= match($ps['status']) {
                                                    'partial' => 'is-warning',
                                                    'unpaid' => 'is-inactive',
                                                    default => 'is-muted',
                                                } ?>">
                                                <?= e(ucfirst($ps['status'])) ?>
                                            </span>
                                        </td>
                                        <td class="table-col-actions text-right">
                                            <button type="button" class="btn btn-xs btn-outline-primary" 
                                                    onclick="openStudentPaymentModal(<?= json_encode([
                                                        'student_db_id' => $ps['request_id'], // We'll need to fetch student_db_id
                                                        'student_name' => $ps['student_name'],
                                                        'student_code' => $ps['student_code'],
                                                        'course_title' => $ps['course_title'],
                                                        'course_code' => '',
                                                        'cert_fee' => $ps['total_fees'],
                                                        'verified_paid' => $ps['paid_amount'],
                                                        'pending_alloc' => $ps['pending_amount'],
                                                        'outstanding' => $ps['pending_amount'],
                                                        'status' => $ps['status'],
                                                        'payment_status' => $ps['status'],
                                                        'official_cert' => '',
                                                        'issue_date' => '',
                                                        'delivery_status' => '',
                                                        'request_id' => $ps['request_id'],
                                                        'grade' => '',
                                                        'completion_date' => '',
                                                        'fee_waived' => false,
                                                        'waived_amount' => '0.00',
                                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)">
                                                <i class="fas fa-eye mr-1"></i> View Details
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>

        <!-- Student Payment Detail Modal -->
        <div class="modal fade" id="studentPaymentModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow-lg">
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title font-bold text-slate-900"><i class="fas fa-user-graduate text-emerald-600 mr-1.5"></i> Student Payment Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body space-y-4" id="studentPaymentModalBody">
                        <!-- Content populated via JavaScript -->
                    </div>
                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Reject Payment Modal -->
        <div class="modal fade" id="rejectPayModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow-lg">
                    <form method="POST" action="<?= e(adminUrl('institute-payments/index.php')) ?>" id="rejectPayForm">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="reject" />
                        <input type="hidden" name="payment_id" id="rejectPayId" value="" />
                        <div class="modal-header border-bottom">
                            <h5 class="modal-title font-bold text-slate-900"><i class="fas fa-times-circle text-rose-600 mr-1.5"></i> Reject Payment</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body space-y-3">
                            <p class="text-slate-600">Are you sure you want to reject payment <strong id="rejectPayNo" class="text-rose-700"></strong>?</p>
                            <div>
                                <label class="form-label font-bold text-xs">Rejection Reason <span class="text-rose-500">*</span></label>
                                <textarea name="rejection_reason" class="form-control" rows="3" required placeholder="Enter reason for rejection..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-sm btn-rose"><i class="fas fa-times-circle mr-1"></i> Confirm Rejection</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Reverse Payment Modal -->
        <div class="modal fade" id="reversePayModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow-lg">
                    <form method="POST" action="<?= e(adminUrl('institute-payments/index.php')) ?>" id="reversePayForm">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="reverse" />
                        <input type="hidden" name="payment_id" id="reversePayId" value="" />
                        <div class="modal-header border-bottom">
                            <h5 class="modal-title font-bold text-slate-900"><i class="fas fa-undo text-amber-600 mr-1.5"></i> Reverse Verified Payment</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body space-y-3">
                            <p class="text-slate-600">Are you sure you want to reverse payment <strong id="reversePayNo" class="text-amber-700"></strong>? This will mark the payment as reversed and update all linked certificate requests.</p>
                            <div>
                                <label class="form-label font-bold text-xs">Reversal Reason <span class="text-rose-500">*</span></label>
                                <textarea name="reversal_reason" class="form-control" rows="3" required placeholder="Enter reason for reversal..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-sm btn-amber"><i class="fas fa-undo mr-1"></i> Confirm Reversal</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    // Initialize modals
    document.addEventListener('DOMContentLoaded', function() {
        // Reject modal
        const rejectModalEl = document.getElementById('rejectPayModal');
        if (rejectModalEl) {
            rejectModalEl.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const payId = button.getAttribute('data-id');
                const payNo = button.getAttribute('data-no');
                document.getElementById('rejectPayId').value = payId;
                document.getElementById('rejectPayNo').textContent = payNo;
            });
        }

        // Reverse modal
        const reverseModalEl = document.getElementById('reversePayModal');
        if (reverseModalEl) {
            reverseModalEl.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const payId = button.getAttribute('data-id');
                const payNo = button.getAttribute('data-no');
                document.getElementById('reversePayId').value = payId;
                document.getElementById('reversePayNo').textContent = payNo;
            });
        }
    });

    function openStudentPaymentModal(courseData) {
        const modalEl = document.getElementById('studentPaymentModal');
        const body = document.getElementById('studentPaymentModalBody');
        
        // If it's a student-level object (has courses array), use first course
        const isStudentLevel = courseData.courses && Array.isArray(courseData.courses);
        const course = isStudentLevel ? courseData.courses[0] : courseData;
        const studentName = courseData.student_name || 'Unknown';
        const studentCode = courseData.student_code || 'N/A';
        
        let html = `
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 mb-3">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="font-semibold text-slate-900">${studentName}</div>
                        <div class="text-xs text-slate-500">ID: ${studentCode}</div>
                    </div>
                    <span class="cust-toggle-pill ${getStatusClass(course.status)}">
                        ${course.status.replace('_', ' ').toUpperCase()}
                    </span>
                </div>
            </div>
            
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-3">
                <div class="rounded-xl bg-white border border-slate-200 p-3">
                    <div class="text-xs font-bold text-slate-500">Total Fee</div>
                    <div class="text-lg font-extrabold text-[#082038] mt-0.5">₹${formatCurrency(course.cert_fee)}</div>
                </div>
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3">
                    <div class="text-xs font-bold text-emerald-800">Received Amount</div>
                    <div class="text-lg font-extrabold text-emerald-900 mt-0.5">₹${formatCurrency(course.verified_paid)}</div>
                </div>
                <div class="rounded-xl bg-amber-50 border border-amber-200 p-3">
                    <div class="text-xs font-bold text-amber-800">Pending Amount</div>
                    <div class="text-lg font-extrabold text-amber-900 mt-0.5">₹${formatCurrency(course.outstanding)}</div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label font-bold text-xs">Course Details</label>
                <div class="rounded-xl bg-white border border-slate-200 p-3">
                    <div class="text-sm font-medium text-slate-800">${course.course_title}
                        ${course.course_code ? '<span class="text-xs text-slate-400 font-mono ml-1">(' + course.course_code + ')</span>' : ''}
                        ${course.official_cert ? '<span class="badge bg-emerald-100 text-emerald-700 ml-1 text-[10px]">Issued</span>' : ''}
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-3 text-xs">
                        <div>
                            <div class="text-slate-500">Completion Date</div>
                            <div class="font-mono">${course.completion_date || '—'}</div>
                        </div>
                        <div>
                            <div class="text-slate-500">Grade</div>
                            <div class="font-mono">${course.grade || '—'}</div>
                        </div>
                        <div>
                            <div class="text-slate-500">Certificate</div>
                            <div class="font-mono">${course.official_cert || 'Not issued'}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label font-bold text-xs">Installment History</label>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="bg-slate-50 text-slate-600">
                                <th class="px-3 py-2 text-left">Date</th>
                                <th class="px-3 py-2 text-left">Course</th>
                                <th class="px-3 py-2 text-right">Amount</th>
                                <th class="px-3 py-2 text-left">Method</th>
                                <th class="px-3 py-2 text-left">Reference</th>
                                <th class="px-3 py-2 text-left">Status</th>
                                <th class="px-3 py-2 text-left">Verified</th>
                                <th class="px-3 py-2 text-left">Verified By</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100" id="installmentHistoryBody">
                            <tr>
                                <td class="px-3 py-4 text-center text-slate-500" colspan="8">Loading installment history...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        `;
        
        body.innerHTML = html;
        
        // Fetch installment history via AJAX
        fetchInstallmentHistory(course.request_id);
        
        // Show modal using Bootstrap 5
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }

    function fetchInstallmentHistory(requestId) {
        const tbody = document.getElementById('installmentHistoryBody');
        if (!tbody) return;
        
        // Use existing AJAX endpoint or create inline fetch
        fetch('<?= e(adminUrl('institute-payments/api/student-payment-history.php')) ?>?request_id=' + requestId, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.history && data.history.length > 0) {
                let html = '';
                data.history.forEach(item => {
                    const statusClass = getStatusClass(item.status);
                    html += `
                        <tr>
                            <td class="px-3 py-2 font-mono">${item.payment_date}</td>
                            <td class="px-3 py-2">${item.course_title}</td>
                            <td class="px-3 py-2 text-right font-mono text-emerald-700">₹${formatCurrency(item.allocated_amount)}</td>
                            <td class="px-3 py-2">${item.payment_method}</td>
                            <td class="px-3 py-2 font-mono text-xs">${item.transaction_reference || '—'}</td>
                            <td class="px-3 py-2"><span class="cust-toggle-pill ${statusClass}">${item.status.replace('_', ' ')}</span></td>
                            <td class="px-3 py-2">${item.verified_at ? item.verified_at.split(' ')[0] : '—'}</td>
                            <td class="px-3 py-2">${item.verifier_name || '—'}</td>
                        </tr>
                    `;
                });
                tbody.innerHTML = html;
            } else {
                tbody.innerHTML = '<tr><td class="px-3 py-4 text-center text-slate-500" colspan="8">No payment history found for this course.</td></tr>';
            }
        })
        .catch(err => {
            console.error('Failed to fetch installment history:', err);
            tbody.innerHTML = '<tr><td class="px-3 py-4 text-center text-rose-500" colspan="8">Failed to load installment history.</td></tr>';
        });
    }

    function getStatusClass(status) {
        const classes = {
            'paid': 'is-active',
            'settled_with_waiver': 'is-info',
            'partial': 'is-warning',
            'waived': 'is-purple',
            'unpaid': 'is-inactive',
            'no_fee': 'is-muted',
            'payment_submitted': 'is-warning',
            'verified_paid': 'is-active',
            'rejected_payment': 'is-inactive',
            'fee_waived': 'is-purple',
            'pending_verification': 'is-warning',
            'verified': 'is-active',
            'rejected': 'is-inactive',
            'reversed': 'is-inactive',
        };
        return classes[status] || 'is-muted';
    }

    function formatCurrency(val) {
        return Number(val).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    </script>
</body>
</html>