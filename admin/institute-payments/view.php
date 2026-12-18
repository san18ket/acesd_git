<?php
declare(strict_types=1);

$requiredPermission = 'institute_payments_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$centreId = (int)($_GET['centre_id'] ?? 0);
if ($centreId <= 0) { http_response_code(404); exit('Invalid institute ID.'); }

$details = getInstituteFinancialDetails($centreId);
if (!$details) { http_response_code(404); exit('Institute not found or access denied.'); }

$centre      = $details['centre'];
$overview    = $details['overview'];
$students    = $details['students'];
$paymentHist = $details['payment_history'];
$pendingStud = $details['pending_students'];
$centreName  = $centre['centre_name'];
$centreCode  = $centre['centre_code'];

$tab = trim((string)($_GET['tab'] ?? 'students'));
if (!in_array($tab, ['students', 'payments', 'pending'], true)) $tab = 'students';

$centreAuthStatus = $centre['auth_status'] ?? 'active';
$centreBadge      = $centreAuthStatus === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800';

// Student counts - use overview data which is already correctly calculated
$totalStudents         = (int)($overview['total_students'] ?? 0);
$paidStudents          = (int)($overview['paid_students'] ?? 0);
$settledWaiverStudents = (int)($overview['settled_waiver_students'] ?? 0);
$partialStudents       = (int)($overview['partial_students'] ?? 0);
$unpaidStudents        = (int)($overview['unpaid_students'] ?? 0);
$waivedStudents        = (int)($overview['waived_students'] ?? 0);
$noFeeStudents         = (int)($overview['no_fee_students'] ?? 0);
$fullyPaidCount        = $paidStudents + $settledWaiverStudents;

// Financial totals - use overview data
$totalFees           = (float)($overview['total_fees'] ?? 0);
$totalReceived       = (float)($overview['total_received'] ?? 0);
$totalPending        = (float)($overview['pending_amount'] ?? 0);
$totalWaived         = (float)($overview['waived_amount'] ?? 0);
$pendingVerification = (float)($overview['pending_verification'] ?? 0);
$firstPaymentDate    = $overview['first_payment_date'] ?? null;
$lastPaymentDate     = $overview['last_payment_date'] ?? null;
$collectionPct       = $totalFees > 0 ? min(100, round(($totalReceived / $totalFees) * 100, 1)) : 0;

// Flatten to course rows for students tab (using 'enrolments' from new structure)
$courseRows = [];
foreach ($students as $stu) {
    foreach ($stu['enrolments'] as $enr) {
        $feeMinor     = (int)($enr['fee_minor'] ?? 0);
        $paidMinor    = (int)($enr['verified_paid_minor'] ?? 0);
        $pendingMinor = (int)($enr['outstanding_minor'] ?? 0);
        $waivedMinor  = (int)($enr['waived_minor'] ?? 0);
        $pendAllocMin = (int)($enr['pending_alloc_minor'] ?? 0);

        if ($feeMinor <= 0) {
            $rowStatus = 'no_fee';
        } elseif ($pendingMinor <= 0 && $waivedMinor <= 0) {
            $rowStatus = 'paid';
        } elseif ($pendingMinor <= 0 && $waivedMinor > 0 && $paidMinor > 0) {
            $rowStatus = 'settled_with_waiver';
        } elseif ($pendingMinor <= 0 && $waivedMinor > 0 && $paidMinor <= 0) {
            $rowStatus = 'waived';
        } elseif ($pendAllocMin > 0 && $paidMinor <= 0) {
            $rowStatus = 'payment_submitted';
        } elseif ($paidMinor > 0 || $waivedMinor > 0) {
            $rowStatus = 'partial';
        } else {
            $rowStatus = 'unpaid';
        }

        $courseRows[] = array_merge($enr, [
            'student_db_id'     => $stu['student_db_id'],
            'student_name'      => $stu['student_name'],
            'student_code'      => $stu['student_code'],
            // Map fields for compatibility with existing template
            'cert_fee'          => $enr['cert_fee'],
            'verified_paid'     => minorUnitsToDecimal($paidMinor),
            'pending_alloc'     => minorUnitsToDecimal($pendAllocMin),
            'outstanding'       => minorUnitsToDecimal($pendingMinor),
            'fee_waived'        => $enr['fee_waived'],
            'waived_amount'     => minorUnitsToDecimal($waivedMinor),
            'last_payment_date' => $enr['last_verified_payment_date'] ?? null,
            'status'            => $rowStatus,
            'official_cert'     => '', // Will be populated if certificate exists
        ]);
    }
}

$flashOk  = flashGet('inst_pay_view_ok');
$flashErr = flashGet('inst_pay_view_err');
$csrf     = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($centreName) ?> — Institute Financial Details</title>
    <style>
        .ipv-stat-card {
            background:#fff; border-radius:14px; padding:14px 16px;
            border:1px solid #e2e8f0; transition:box-shadow .15s;
        }
        .ipv-stat-card:hover { box-shadow:0 4px 14px rgba(0,45,84,.07); }
        .ipv-stat-label { font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:#64748b; margin-bottom:4px; }
        .ipv-stat-value { font-size:1.55rem; font-weight:900; line-height:1.1; }
        .ipv-stat-sub { font-size:.68rem; color:#94a3b8; margin-top:3px; }
        .ipv-fin-card {
            border-radius:14px; padding:14px 16px; border:1px solid;
        }
        .ipv-tab-link {
            display:inline-flex; align-items:center; gap:7px;
            padding:8px 16px; border-radius:10px; font-size:.8rem; font-weight:700;
            border:1.5px solid transparent; cursor:pointer; text-decoration:none;
            transition:all .15s; white-space:nowrap;
        }
        .ipv-tab-link.active {
            background:#002d54; color:#fff; border-color:#002d54;
            box-shadow:0 4px 12px rgba(0,45,84,.2);
        }
        .ipv-tab-link:not(.active) {
            background:#fff; color:#475569; border-color:#e2e8f0;
        }
        .ipv-tab-link:not(.active):hover { border-color:#0284c7; color:#002d54; background:#f0f7ff; }
        .ipv-tab-badge {
            display:inline-flex; align-items:center; justify-content:center;
            min-width:20px; height:18px; border-radius:999px; padding:0 5px;
            font-size:.62rem; font-weight:800;
        }
        .ipv-tab-link.active .ipv-tab-badge { background:rgba(255,255,255,.2); color:#fff; }
        .ipv-tab-link:not(.active) .ipv-tab-badge { background:#f1f5f9; color:#64748b; }
        .ipv-kv { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:6px 0; border-bottom:1px solid #f1f5f9; font-size:.8rem; }
        .ipv-kv:last-child { border-bottom:0; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">

        <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-4"><i class="fas fa-check-circle mr-1.5"></i><?= e($flashOk) ?></div><?php endif; ?>
        <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-4"><i class="fas fa-exclamation-triangle mr-1.5"></i><?= e($flashErr) ?></div><?php endif; ?>

        <div class="vapp-pms-wrap">
            <!-- Compact Header Banner -->
            <div class="client-header">
                <div class="header-content">
                    <div class="header-with-actions">
                        <div class="header-title-section">
                            <div class="client-title-row">
                                <h1 class="client-title"><?= e($centreName) ?></h1>
                                <span class="header-status-pill <?= $centreAuthStatus === 'active' ? 'is-success' : 'is-warning' ?>"><?= e(ucfirst($centreAuthStatus)) ?> Partner</span>
                            </div>
                            <div class="client-meta">
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-barcode"></i>
                                    <span><?= e($centreCode) ?></span>
                                </span>
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-user-graduate"></i>
                                    <span><?= number_format($totalStudents) ?> Students</span>
                                </span>
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-indian-rupee-sign"></i>
                                    <span>Received &#8377;<?= number_format($totalReceived, 2) ?> (<?= $collectionPct ?>%)</span>
                                </span>
                            </div>
                        </div>
                        <div class="action-buttons">
                            <a href="<?= e(adminUrl('centres/details.php?id=' . $centreId . '&tab=payments')) ?>" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-building"></i>
                                <span>Centre Profile</span>
                            </a>
                            <a href="<?= e(adminUrl('institute-payments/index.php')) ?>" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>All Institutes</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Financial Summary Cards -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern client"><i class="fa-solid fa-chart-pie"></i></div>
                        <h3 class="card-title-modern">Financial Overview</h3>
                    </div>
                    <div class="card-badge"><?= number_format($collectionPct, 1) ?>% Collected</div>
                </div>
                <div class="card-body-modern space-y-4">
                    <div class="vapp-stat-grid">
                        <div class="vapp-stat-box">
                            <div class="vapp-stat-label">Total Students</div>
                            <div class="vapp-stat-val"><?= number_format($totalStudents) ?></div>
                            <div class="vapp-stat-sub">Eligible enrollments</div>
                        </div>
                        <div class="vapp-stat-box is-emerald">
                            <div class="vapp-stat-label text-emerald-700">Fully Paid</div>
                            <div class="vapp-stat-val text-emerald-700"><?= number_format($paidStudents) ?></div>
                            <div class="vapp-stat-sub">Excludes settled with waiver</div>
                        </div>
                        <div class="vapp-stat-box is-amber">
                            <div class="vapp-stat-label text-amber-700">Partial / Pending</div>
                            <div class="vapp-stat-val text-amber-700"><?= number_format($partialStudents + $unpaidStudents) ?></div>
                            <div class="vapp-stat-sub"><?= number_format($partialStudents) ?> partial · <?= number_format($unpaidStudents) ?> unpaid</div>
                        </div>
                        <div class="vapp-stat-box is-purple">
                            <div class="vapp-stat-label text-purple-700">Settled / Waived / No Fee</div>
                            <div class="vapp-stat-val text-purple-700"><?= number_format($settledWaiverStudents + $waivedStudents + $noFeeStudents) ?></div>
                            <div class="vapp-stat-sub"><?= number_format($settledWaiverStudents) ?> settled · <?= number_format($waivedStudents) ?> waived · <?= number_format($noFeeStudents) ?> no fee</div>
                        </div>
                    </div>

                    <div class="info-grid">
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-file-invoice-dollar"></i>Total Fees</span>
                            <span class="info-value-modern mono">&#8377;<?= number_format($totalFees, 2) ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color:#059669;">
                            <span class="info-label-modern"><i class="fa-solid fa-circle-check" style="color:#059669;"></i>Received</span>
                            <span class="info-value-modern mono text-emerald-700">&#8377;<?= number_format($totalReceived, 2) ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color:#7c3aed;">
                            <span class="info-label-modern"><i class="fa-solid fa-hand-holding-heart" style="color:#7c3aed;"></i>Waived</span>
                            <span class="info-value-modern mono text-purple-700">&#8377;<?= number_format($totalWaived, 2) ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color:#dc2626;">
                            <span class="info-label-modern"><i class="fa-solid fa-circle-exclamation" style="color:#dc2626;"></i>Outstanding Pending</span>
                            <span class="info-value-modern mono text-rose-700">&#8377;<?= number_format($totalPending, 2) ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color:#d97706;">
                            <span class="info-label-modern"><i class="fa-solid fa-hourglass-half" style="color:#d97706;"></i>Pending Verification</span>
                            <span class="info-value-modern mono text-amber-700">&#8377;<?= number_format($pendingVerification, 2) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-calendar-days"></i>First / Last Payment</span>
                            <span class="info-value-modern">
                                <?= $firstPaymentDate ? e(date('d M Y', strtotime((string)$firstPaymentDate))) . ' / ' . ($lastPaymentDate ? e(date('d M Y', strtotime((string)$lastPaymentDate))) : '—') : 'No payments yet' ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Unified Tab Navigation -->
            <div class="vapp-tabs">
                <?php
                $tabs = [
                    'students' => ['icon' => 'fa-solid fa-user-graduate', 'label' => 'Student Payments', 'count' => count($courseRows)],
                    'payments' => ['icon' => 'fa-solid fa-receipt',       'label' => 'Payment History',  'count' => count($paymentHist)],
                    'pending'  => ['icon' => 'fa-solid fa-hourglass-half','label' => 'Pending Payments', 'count' => count($pendingStud)],
                ];
                foreach ($tabs as $key => $t):
                    $isActive = $tab === $key;
                    $url = e(adminUrl('institute-payments/view.php?centre_id='.$centreId.'&tab='.$key));
                ?>
                <a href="<?= $url ?>" class="vapp-tab-link <?= $isActive ? 'active' : '' ?>">
                    <i class="<?= $t['icon'] ?>"></i>
                    <span><?= $t['label'] ?></span>
                    <span class="vapp-tab-badge"><?= $t['count'] ?></span>
                </a>
                <?php endforeach; ?>
            </div>

            <?php if ($tab === 'students'): ?>
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern contact"><i class="fa-solid fa-user-graduate"></i></div>
                        <h3 class="card-title-modern">Student Certification Fee Details</h3>
                    </div>
                    <div class="card-badge"><?= count($courseRows) ?> Record(s)</div>
                </div>
                <div class="card-body-modern">
            <?php if (empty($courseRows)): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-user-graduate"></i>
                    <h4>No Students Found</h4>
                    <p>No student enrollment records found for this institute.</p>
                </div>
            <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th style="width:52px;">#</th>
                            <th>Student</th>
                            <th class="col-priority-2">Course</th>
                            <th class="col-priority-3 text-right">Fee</th>
                            <th class="col-priority-2 text-right">Paid</th>
                            <th class="col-priority-2 text-right">Outstanding</th>
                            <th class="col-priority-3">Last Payment</th>
                            <th class="col-priority-2">Status</th>
                            <th class="table-col-actions text-right">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($courseRows as $idx => $cr):
                        $outstanding = (float)$cr['outstanding'];
                        $statusPill = match($cr['status']) {
                            'paid','verified_paid'       => 'is-active',
                            'settled_with_waiver'        => 'is-info',
                            'partial','payment_submitted'=> 'is-warning',
                            'waived','fee_waived'        => 'is-purple',
                            'unpaid','rejected_payment'  => 'is-inactive',
                            default                      => 'is-muted',
                        };
                    ?>
                    <tr>
                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $idx+1 ?></td>
                        <td>
                            <a href="<?= e(adminUrl('students/view.php?id='.(int)$cr['student_db_id'])) ?>" class="font-semibold text-[#082038] hover:text-sky-700 no-underline" target="_blank"><?= e($cr['student_name']) ?></a>
                            <div class="text-[11px] text-slate-400 font-mono"><?= e($cr['student_code']) ?></div>
                        </td>
                        <td class="col-priority-2">
                            <div class="text-sm text-slate-800 font-medium"><?= e($cr['course_title']) ?></div>
                            <?php if (!empty($cr['course_code'])): ?>
                                <div class="text-[11px] text-slate-400 font-mono"><?= e($cr['course_code']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($cr['official_cert'])): ?>
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-full px-2 py-0.5 mt-0.5"><i class="fas fa-certificate"></i> Issued</span>
                            <?php endif; ?>
                        </td>
                        <td class="col-priority-3 text-right font-mono text-xs font-bold text-slate-700">&#8377;<?= number_format((float)$cr['cert_fee'], 2) ?></td>
                        <td class="col-priority-2 text-right font-mono text-xs font-bold text-emerald-700">&#8377;<?= number_format((float)$cr['verified_paid'], 2) ?></td>
                        <td class="col-priority-2 text-right font-mono text-xs font-bold <?= $outstanding > 0 ? 'text-rose-600' : 'text-emerald-600' ?>">&#8377;<?= number_format($outstanding, 2) ?></td>
                        <td class="col-priority-3 text-xs text-slate-500">
                            <?php if (!empty($cr['pending_alloc']) && (float)$cr['pending_alloc'] > 0): ?>
                                <span class="text-amber-600 font-semibold">Pending verify</span>
                            <?php elseif (!empty($cr['last_payment_date'])): ?>
                                <?= e(date('d M Y', strtotime((string)$cr['last_payment_date']))) ?>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td><span class="cust-toggle-pill <?= $statusPill ?>"><?= e(ucfirst(str_replace('_',' ',$cr['status']))) ?></span></td>
                        <td class="table-col-actions text-right">
                            <button type="button" class="btn btn-xs btn-outline-primary"
                                onclick="openStudentModal(<?= htmlspecialchars(json_encode($cr, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP), ENT_QUOTES) ?>)">
                                <i class="fas fa-eye mr-1"></i> View
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
                </div>
            </div>

        <?php elseif ($tab === 'payments'): ?>
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern projects"><i class="fa-solid fa-receipt"></i></div>
                        <h3 class="card-title-modern">Payment History</h3>
                    </div>
                    <div class="card-badge"><?= count($paymentHist) ?> Transaction(s)</div>
                </div>
                <div class="card-body-modern">
            <?php if (empty($paymentHist)): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-receipt"></i>
                    <h4>No Payments Found</h4>
                    <p>No payment transactions recorded for this institute.</p>
                </div>
            <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th style="width:52px;">#</th>
                            <th>Payment Reference</th>
                            <th class="col-priority-2">Requests Covered</th>
                            <th class="col-priority-2 text-right">Amount</th>
                            <th class="col-priority-3">Date</th>
                            <th class="col-priority-2">Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paymentHist as $idx => $ph):
                        $phPill = match($ph['status']) {
                            'verified' => 'is-active',
                            'rejected','reversed' => 'is-inactive',
                            default => 'is-warning',
                        };
                    ?>
                    <tr>
                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $idx+1 ?></td>
                        <td>
                            <code class="tbl-code-pill font-bold"><?= e($ph['payment_no']) ?></code>
                            <?php if (!empty($ph['receipt_no'])): ?>
                                <code class="tbl-code-pill text-emerald-700 ml-1"><?= e($ph['receipt_no']) ?></code>
                            <?php endif; ?>
                        </td>
                        <td class="col-priority-2 text-xs text-slate-600" title="<?= e($ph['request_nos'] ?? '') ?>">
                            <?= (int)($ph['allocation_count'] ?? 0) ?> request(s)
                        </td>
                        <td class="col-priority-2 text-right font-mono font-bold text-slate-900">&#8377;<?= number_format((float)$ph['amount'], 2) ?></td>
                        <td class="col-priority-3 text-xs text-slate-600"><?= e(date('d M Y', strtotime((string)$ph['payment_date']))) ?></td>
                        <td><span class="cust-toggle-pill <?= $phPill ?>"><?= e(ucfirst($ph['status'])) ?></span></td>
                        <td class="table-col-actions text-right">
                            <?php
                            $menuHtml = '<a href="' . e(adminUrl('institute-payments/receipt.php?id='.(int)$ph['id'])) . '" target="_blank" class="action-dropdown-item success"><i class="fas fa-receipt"></i><span>Receipt</span></a>';
                            if (!empty($ph['proof_path'])) {
                                $menuHtml .= '<a href="' . e(adminUrl('institute-payments/proof.php?id='.(int)$ph['id'])) . '" target="_blank" class="action-dropdown-item view"><i class="fas fa-paperclip"></i><span>View Proof</span></a>';
                            }
                            if ($ph['status'] === 'pending_verification') {
                                $menuHtml .= '<div class="action-dropdown-divider"></div>';
                                $menuHtml .= '<form method="POST" action="' . e(adminUrl('institute-payments/index.php')) . '" class="m-0">' . csrfField() . '<input type="hidden" name="action" value="verify"><input type="hidden" name="payment_id" value="' . (int)$ph['id'] . '"><button type="submit" class="action-dropdown-item success"><i class="fas fa-check-circle"></i><span>Verify</span></button></form>';
                                $menuHtml .= '<button type="button" class="action-dropdown-item danger js-reject-pay" data-id="' . (int)$ph['id'] . '" data-no="' . e($ph['payment_no']) . '"><i class="fas fa-times-circle"></i><span>Reject</span></button>';
                            } elseif ($ph['status'] === 'verified') {
                                $menuHtml .= '<div class="action-dropdown-divider"></div>';
                                $menuHtml .= '<button type="button" class="action-dropdown-item warning js-reverse-pay" data-id="' . (int)$ph['id'] . '" data-no="' . e($ph['payment_no']) . '"><i class="fas fa-undo"></i><span>Reverse</span></button>';
                            }
                            echo renderListingActionMenuWrap($menuHtml);
                            ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
                </div>
            </div>

        <?php else: ?>
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern amber"><i class="fa-solid fa-hourglass-half"></i></div>
                        <h3 class="card-title-modern">Pending Certification Payments</h3>
                    </div>
                    <div class="card-badge"><?= count($pendingStud) ?> Pending</div>
                </div>
                <div class="card-body-modern">
            <?php if (empty($pendingStud)): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-circle-check"></i>
                    <h4>No Pending Payments</h4>
                    <p>All certification fees are settled or waived for this institute.</p>
                    <div class="empty-state-actions">
                        <a href="<?= e(adminUrl('institute-payments/view.php?centre_id=' . $centreId . '&tab=students')) ?>" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                            <i class="fa-solid fa-user-graduate me-1"></i> View All Students
                        </a>
                    </div>
                </div>
            <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th style="width:52px;">#</th>
                            <th>Student</th>
                            <th class="col-priority-2">Course</th>
                            <th class="col-priority-3 text-right">Total Fee</th>
                            <th class="col-priority-2 text-right">Paid</th>
                            <th class="col-priority-2 text-right">Outstanding</th>
                            <th class="col-priority-2">Status</th>
                            <th class="table-col-actions text-right">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pendingStud as $idx => $ps):
                        $psPill = match($ps['status']) {
                            'partial' => 'is-warning',
                            'unpaid'  => 'is-inactive',
                            default   => 'is-muted',
                        };
                        $psData = [
                            'student_db_id' => $ps['student_db_id'],
                            'student_name'  => $ps['student_name'],
                            'student_code'  => $ps['student_code'],
                            'course_title'  => $ps['course_title'],
                            'course_code'   => $ps['course_code'] ?? '',
                            'cert_fee'      => $ps['total_fees'],
                            'verified_paid' => $ps['paid_amount'],
                            'pending_alloc' => $ps['pending_amount'],
                            'outstanding'   => $ps['pending_amount'],
                            'status'        => $ps['status'],
                            'official_cert' => $ps['official_cert'] ?? '',
                            'issue_date'    => $ps['issue_date'] ?? '',
                            'request_id'    => $ps['request_id'],
                            'grade'         => $ps['grade'] ?? '',
                            'completion_date'=> $ps['completion_date'] ?? '',
                            'fee_waived'    => $ps['fee_waived'] ?? false,
                            'waived_amount' => $ps['waived_amount'] ?? '0.00',
                            'last_payment_date' => $ps['last_payment_date'] ?? null,
                        ];
                    ?>
                    <tr>
                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $idx+1 ?></td>
                        <td class="font-semibold text-[#082038]">
                            <?= e($ps['student_name']) ?>
                            <div class="text-[11px] text-slate-400 font-mono"><?= e($ps['student_code']) ?></div>
                        </td>
                        <td class="col-priority-2 text-sm text-slate-700"><?= e($ps['course_title']) ?></td>
                        <td class="col-priority-3 text-right font-mono text-xs font-bold text-slate-700">&#8377;<?= number_format((float)$ps['total_fees'], 2) ?></td>
                        <td class="col-priority-2 text-right font-mono text-xs font-bold text-emerald-700">&#8377;<?= number_format((float)$ps['paid_amount'], 2) ?></td>
                        <td class="col-priority-2 text-right font-mono text-xs font-bold text-rose-600">&#8377;<?= number_format((float)$ps['pending_amount'], 2) ?></td>
                        <td><span class="cust-toggle-pill <?= $psPill ?>"><?= e(ucfirst($ps['status'])) ?></span></td>
                        <td class="table-col-actions text-right">
                            <button type="button" class="btn btn-xs btn-outline-primary"
                                onclick="openStudentModal(<?= htmlspecialchars(json_encode($psData, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP), ENT_QUOTES) ?>)">
                                <i class="fas fa-eye mr-1"></i> View
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        </div><!-- /.vapp-pms-wrap -->

    </div><!-- /.bookings-page-view -->

    <!-- Student Payment Detail Modal -->
    <div class="modal fade" id="studentPayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom">
                    <div>
                        <h5 class="modal-title font-bold text-slate-900 mb-0">
                            <i class="fas fa-user-graduate text-sky-600 mr-1.5"></i>
                            <span id="stuModalName">Student Payment Details</span>
                        </h5>
                        <div class="text-xs text-slate-500 mt-0.5" id="stuModalSub"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-4 text-xs" id="stuModalBody">
                    <div class="py-6 text-center text-slate-400"><i class="fas fa-spinner fa-spin mr-2"></i>Loading...</div>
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
            <form method="POST" action="<?= e(adminUrl('institute-payments/index.php')) ?>" class="modal-content rounded-4 border-0 shadow-lg">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="payment_id" id="rejectPayId">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900"><i class="fas fa-times-circle text-rose-600 mr-1.5"></i> Reject Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-sm">
                    <p class="text-slate-600 mb-0">Reject payment <strong class="text-rose-700 font-mono" id="rejectPayNo"></strong>?</p>
                    <div>
                        <label class="form-label font-bold text-xs">Rejection Reason <span class="text-rose-500">*</span></label>
                        <textarea name="rejection_reason" class="form-control" rows="3" required placeholder="Enter reason for rejection..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger font-semibold"><i class="fas fa-times-circle mr-1"></i> Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reverse Payment Modal -->
    <div class="modal fade" id="reversePayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="<?= e(adminUrl('institute-payments/index.php')) ?>" class="modal-content rounded-4 border-0 shadow-lg">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reverse">
                <input type="hidden" name="payment_id" id="reversePayId">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900"><i class="fas fa-undo text-amber-600 mr-1.5"></i> Reverse Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-sm">
                    <p class="text-slate-600 mb-0">Reverse verified payment <strong class="text-amber-700 font-mono" id="reversePayNo"></strong>? This will update all linked certificate requests.</p>
                    <div>
                        <label class="form-label font-bold text-xs">Reversal Reason <span class="text-rose-500">*</span></label>
                        <textarea name="reversal_reason" class="form-control" rows="3" required placeholder="Enter reason for reversal..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-warning font-semibold"><i class="fas fa-undo mr-1"></i> Confirm Reversal</button>
                </div>
            </form>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    (() => {
        const API_URL = '<?= e(adminUrl('institute-payments/api/student-payment-history.php')) ?>';

        function esc(v) {
            return String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }
        function fmt(v) {
            return Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits:2, maximumFractionDigits:2 });
        }
        function statusClass(s) {
            const m = {
                paid:'is-active', verified_paid:'is-active', settled_with_waiver:'is-info',
                partial:'is-warning', payment_submitted:'is-warning', pending_verification:'is-warning',
                waived:'is-purple', fee_waived:'is-purple',
                unpaid:'is-inactive', rejected_payment:'is-inactive', rejected:'is-inactive', reversed:'is-inactive',
            };
            return m[s] || 'is-muted';
        }

        window.openStudentModal = function(cr) {
            document.getElementById('stuModalName').textContent = cr.student_name || 'Student';
            document.getElementById('stuModalSub').textContent  = (cr.student_code || '') + (cr.course_title ? ' · ' + cr.course_title : '');

            const outstanding = parseFloat(cr.outstanding || 0);
            const body = document.getElementById('stuModalBody');
            body.innerHTML = `
                <div class="grid grid-cols-3 gap-3">
                    <div class="rounded-xl bg-white border border-slate-200 p-3 text-center">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Total Fee</div>
                        <div class="text-base font-extrabold text-[#082038] font-mono">₹${fmt(cr.cert_fee)}</div>
                    </div>
                    <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3 text-center">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-600 mb-1">Received</div>
                        <div class="text-base font-extrabold text-emerald-800 font-mono">₹${fmt(cr.verified_paid)}</div>
                    </div>
                    <div class="rounded-xl ${outstanding > 0 ? 'bg-rose-50 border-rose-200' : 'bg-emerald-50 border-emerald-200'} border p-3 text-center">
                        <div class="text-[10px] font-bold uppercase tracking-wider ${outstanding > 0 ? 'text-rose-600' : 'text-emerald-600'} mb-1">Outstanding</div>
                        <div class="text-base font-extrabold ${outstanding > 0 ? 'text-rose-700' : 'text-emerald-700'} font-mono">₹${fmt(cr.outstanding)}</div>
                    </div>
                </div>

                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-1.5">
                    <div class="ipv-kv"><span class="text-slate-500">Course</span><strong>${esc(cr.course_title)}${cr.course_code ? ' <span class=\'font-mono text-slate-400\'>(' + esc(cr.course_code) + ')</span>' : ''}</strong></div>
                    <div class="ipv-kv"><span class="text-slate-500">Completion Date</span><span class="font-mono">${esc(cr.completion_date) || '—'}</span></div>
                    <div class="ipv-kv"><span class="text-slate-500">Grade</span><span class="font-mono">${esc(cr.grade) || '—'}</span></div>
                    <div class="ipv-kv"><span class="text-slate-500">Certificate ID</span><span class="font-mono text-emerald-700">${esc(cr.official_cert) || 'Not issued'}</span></div>
                    <div class="ipv-kv"><span class="text-slate-500">Payment Status</span><span class="cust-toggle-pill ${statusClass(cr.status)}">${esc(cr.status.replace(/_/g,' '))}</span></div>
                    ${cr.fee_waived ? `<div class="ipv-kv"><span class="text-slate-500">Waived Amount</span><span class="font-mono text-purple-700">₹${fmt(cr.waived_amount)}</span></div>` : ''}
                </div>

                <div>
                    <div class="font-bold text-xs text-slate-600 uppercase tracking-wider mb-2">Payment History</div>
                    <div class="rounded-xl border border-slate-200 overflow-hidden">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 border-b border-slate-200">
                                <tr>
                                    <th class="px-3 py-2 text-left font-bold text-slate-500">Date</th>
                                    <th class="px-3 py-2 text-right font-bold text-slate-500">Amount</th>
                                    <th class="px-3 py-2 text-left font-bold text-slate-500">Method</th>
                                    <th class="px-3 py-2 text-left font-bold text-slate-500">Reference</th>
                                    <th class="px-3 py-2 text-left font-bold text-slate-500">Status</th>
                                    <th class="px-3 py-2 text-left font-bold text-slate-500">Verified By</th>
                                </tr>
                            </thead>
                            <tbody id="stuHistBody" class="divide-y divide-slate-100">
                                <tr><td colspan="6" class="px-3 py-4 text-center text-slate-400"><i class="fas fa-spinner fa-spin mr-1"></i> Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;

            const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('studentPayModal'));
            modal.show();

            fetch(API_URL + '?request_id=' + encodeURIComponent(cr.request_id || ''), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(data => {
                const tbody = document.getElementById('stuHistBody');
                if (!tbody) return;
                const hist = Array.isArray(data.history) ? data.history : [];
                if (hist.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="px-3 py-4 text-center text-slate-400">No payment history found.</td></tr>';
                    return;
                }
                tbody.innerHTML = hist.map(h => `
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono">${esc(h.payment_date)}</td>
                        <td class="px-3 py-2 text-right font-mono font-bold text-emerald-700">₹${fmt(h.allocated_amount)}</td>
                        <td class="px-3 py-2">${esc(String(h.payment_method||'').replace(/_/g,' '))}</td>
                        <td class="px-3 py-2 font-mono text-slate-500">${esc(h.transaction_reference) || '—'}</td>
                        <td class="px-3 py-2"><span class="cust-toggle-pill ${statusClass(h.status)}">${esc(String(h.status||'').replace(/_/g,' '))}</span></td>
                        <td class="px-3 py-2 text-slate-500">${esc(h.verifier_name) || '—'}</td>
                    </tr>
                `).join('');
            })
            .catch(() => {
                const tbody = document.getElementById('stuHistBody');
                if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="px-3 py-4 text-center text-rose-500">Failed to load history.</td></tr>';
            });
        };

        // Reject / Reverse modal wiring via event delegation
        document.addEventListener('click', ev => {
            const rj = ev.target.closest('.js-reject-pay');
            if (rj) {
                document.getElementById('rejectPayId').value = rj.dataset.id || '';
                document.getElementById('rejectPayNo').textContent = rj.dataset.no || '';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectPayModal')).show();
                return;
            }
            const rv = ev.target.closest('.js-reverse-pay');
            if (rv) {
                document.getElementById('reversePayId').value = rv.dataset.id || '';
                document.getElementById('reversePayNo').textContent = rv.dataset.no || '';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('reversePayModal')).show();
            }
        });
    })();
    </script>
</body>
</html>
