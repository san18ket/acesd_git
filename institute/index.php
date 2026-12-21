<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once INCLUDES_PATH . '/dashboard_charts.php';

$range    = resolveDashboardDateRange($_GET);
$loadErr  = '';
$overview = null;
try {
    $overview = getInstituteDashboardOverview(INSTITUTE_CENTRE_ID, $range);
} catch (Throwable $ex) {
    if (function_exists('logAppError')) {
        logAppError('Institute dashboard load error: ' . $ex->getMessage());
    }
    $loadErr = 'Unable to load dashboard statistics right now. Please refresh or try again shortly.';
}

$kpis     = (array)($overview['kpis'] ?? []);
$actions  = (array)($overview['actions'] ?? []);
$finance  = (array)($overview['finance'] ?? []);
$statuses = (array)($overview['request_statuses'] ?? []);
$monthly  = (array)($overview['monthly'] ?? ['months' => [], 'enrollments' => []]);

$centreName = (string)($__instCentre['centre_name'] ?? 'Institute Portal');
$centreCode = (string)($__instCentre['centre_code'] ?? '');
$authStatus = strtolower((string)($__instCentre['auth_status'] ?? 'inactive'));
$isActive   = ($authStatus === 'active') && ((int)($__instCentre['status'] ?? 0) === 1);
$logoUrl    = !empty($__instCentre['logo']) ? resolveUploadUrl('centres', (string)$__instCentre['logo']) : '';
$todayText  = date('l, d M Y');

$actionItems = [
    [
        'label' => 'Pending Student Inquiries',
        'sub'   => 'Waiting for your review',
        'count' => (int)($actions['pending_inquiries'] ?? 0),
        'href'  => instituteUrl('students/inquiries.php?status=Pending'),
        'icon'  => 'fa-inbox',
        'tone'  => 'amber',
    ],
    [
        'label' => 'Ready for Certificate Request',
        'sub'   => 'Completed courses not yet certified',
        'count' => (int)($actions['ready_for_request'] ?? 0),
        'href'  => instituteUrl('students/completed.php'),
        'icon'  => 'fa-clipboard-check',
        'tone'  => 'sky',
    ],
    [
        'label' => 'Certificate Payments Due',
        'sub'   => 'Students with unpaid balance',
        'count' => (int)($actions['payments_due'] ?? 0),
        'href'  => instituteUrl('payments/index.php'),
        'icon'  => 'fa-indian-rupee-sign',
        'tone'  => 'rose',
    ],
    [
        'label' => 'Requests Needing Correction',
        'sub'   => 'Update details and resubmit',
        'count' => (int)($actions['correction_required'] ?? 0),
        'href'  => instituteUrl('certificates/requests.php?status=correction_required'),
        'icon'  => 'fa-triangle-exclamation',
        'tone'  => 'amber',
    ],
    [
        'label' => 'Certificates Ready to View / Print',
        'sub'   => 'Issued certificates for your students',
        'count' => (int)($actions['ready_to_print'] ?? 0),
        'href'  => instituteUrl('certificates/requests.php?status=issued'),
        'icon'  => 'fa-print',
        'tone'  => 'emerald',
    ],
];
$pendingActions = array_values(array_filter($actionItems, static fn($i) => $i['count'] > 0));
$totalPending   = array_sum(array_map(static fn($i) => $i['count'], array_slice($actionItems, 0, 4)));

$totalFeesNum = (float)($finance['total_fees'] ?? 0);
$recNum       = (float)($finance['total_received'] ?? 0);
$waivedNum    = (float)($finance['waived'] ?? 0);
$outNum       = (float)($finance['outstanding'] ?? 0);
$pendVerNum   = (float)($finance['pending_verification'] ?? 0);
$periodRecNum = (float)($finance['period_received'] ?? 0);

$recPct    = $totalFeesNum > 0 ? min(100, round(($recNum / $totalFeesNum) * 100, 1)) : 0.0;
$waivedPct = $totalFeesNum > 0 ? min(100 - $recPct, round(($waivedNum / $totalFeesNum) * 100, 1)) : 0.0;
$outPct    = $totalFeesNum > 0 ? max(0.0, round(100 - $recPct - $waivedPct, 1)) : 0.0;

$flashOk  = flashGet('inst_portal_ok');
$flashErr = flashGet('inst_portal_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title>Dashboard — <?= e($centreName) ?></title>
    <style>
        .dash-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 2px 10px -4px rgba(11, 31, 58, 0.07);
            padding: 18px 20px;
        }
        @media (max-width: 640px) {
            .dash-card { padding: 15px 14px; border-radius: 14px; }
        }
        .dash-kpi {
            display: flex;
            flex-direction: column;
            gap: 10px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 16px 18px;
            text-decoration: none;
            box-shadow: 0 2px 10px -4px rgba(11, 31, 58, 0.07);
            transition: transform 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
            min-width: 0;
        }
        .dash-kpi:hover {
            transform: translateY(-2px);
            border-color: #94a3b8;
            box-shadow: 0 10px 22px -10px rgba(11, 31, 58, 0.16);
        }
        .dash-kpi-ico {
            width: 38px; height: 38px;
            border-radius: 11px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .dash-kpi-val {
            font-size: 1.65rem;
            line-height: 1.1;
            font-weight: 800;
            color: #0B1F3A;
            letter-spacing: -0.02em;
        }
        @media (max-width: 420px) {
            .dash-kpi { padding: 13px 12px; }
            .dash-kpi-val { font-size: 1.4rem; }
        }
        .dash-action-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .dash-action-row:hover {
            border-color: #0B1F3A;
            background: #ffffff;
            transform: translateX(2px);
        }
        .dash-qa-btn {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 13px 8px;
            border-radius: 13px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #0B1F3A;
            text-decoration: none;
            font-size: 0.74rem;
            font-weight: 700;
            text-align: center;
            min-height: 78px;
            transition: all 0.15s ease;
        }
        .dash-qa-btn:hover {
            background: #0B1F3A;
            border-color: #0B1F3A;
            color: #ffffff;
        }
        .dash-qa-btn:hover .dash-qa-ico {
            background: rgba(255, 255, 255, 0.16);
            color: #ffffff;
        }
        .dash-qa-ico {
            width: 34px; height: 34px;
            border-radius: 10px;
            display: inline-flex; align-items: center; justify-content: center;
            background: #ffffff;
            color: #0B1F3A;
            border: 1px solid #e2e8f0;
            font-size: 0.88rem;
            transition: all 0.15s ease;
        }
        .dash-sec-title {
            font-size: 0.92rem;
            font-weight: 800;
            color: #0B1F3A;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .dash-shell { padding-bottom: 24px; }
        @media (max-width: 991px) { .dash-shell { padding-bottom: 84px; } }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="dash-shell space-y-5">
        <?php if ($flashOk): ?>
            <div class="alert alert-success rounded-2xl mb-0"><?= e($flashOk) ?></div>
        <?php endif; ?>
        <?php if ($flashErr): ?>
            <div class="alert alert-danger rounded-2xl mb-0"><?= e($flashErr) ?></div>
        <?php endif; ?>

        <!-- SECTION 1: INSTITUTE PROFILE HEADER -->
        <div class="dash-card !py-4">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <?php if ($logoUrl !== ''): ?>
                        <img src="<?= e($logoUrl) ?>" alt="<?= e($centreName) ?>" class="size-12 rounded-xl object-contain border border-slate-200 bg-white p-1 shrink-0" />
                    <?php else: ?>
                        <span class="size-12 rounded-xl bg-[#0B1F3A] text-white inline-flex items-center justify-center shrink-0">
                            <i class="fas fa-building text-lg"></i>
                        </span>
                    <?php endif; ?>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-lg sm:text-xl font-extrabold text-[#0B1F3A] m-0 leading-tight truncate"><?= e($centreName) ?></h1>
                            <?php if ($centreCode !== ''): ?>
                                <span class="rounded-md bg-slate-100 border border-slate-200 px-2 py-0.5 text-[11px] font-mono font-bold text-slate-700"><?= e($centreCode) ?></span>
                            <?php endif; ?>
                            <?php if ($isActive): ?>
                                <span class="rounded-full bg-emerald-100 text-emerald-800 px-2.5 py-0.5 text-[11px] font-bold">Active Authorization</span>
                            <?php else: ?>
                                <span class="rounded-full bg-amber-100 text-amber-800 px-2.5 py-0.5 text-[11px] font-bold"><?= e(ucfirst($authStatus === 'suspended' ? 'Suspended' : 'Inactive')) ?></span>
                            <?php endif; ?>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5 mb-0">
                            <?= e($todayText) ?> &middot; Period: <strong class="text-[#0B1F3A]"><?= e($range['label']) ?></strong>
                        </p>
                    </div>
                </div>
                <div class="w-full border-t border-slate-100 pt-3 lg:w-auto lg:shrink-0 lg:border-t-0 lg:pt-0">
                    <?= renderDashboardDateFilterBar($range, 'index.php') ?>
                </div>
            </div>
        </div>

        <?php if (!empty($range['error'])): ?>
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-900" role="alert">
                <i class="fas fa-circle-info mr-1.5"></i><?= e($range['error']) ?>
            </div>
        <?php endif; ?>

        <?php if ($loadErr !== ''): ?>
            <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800" role="alert">
                <i class="fas fa-triangle-exclamation mr-2"></i><?= e($loadErr) ?>
            </div>
        <?php else: ?>

        <!-- SECTION 2: FOUR PRIMARY OVERVIEW CARDS -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <a href="<?= e(instituteUrl('students/index.php')) ?>" class="dash-kpi">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-500">Total Students</span>
                    <span class="dash-kpi-ico" style="background:rgba(11,31,58,0.08);color:#0B1F3A;"><i class="fas fa-user-graduate"></i></span>
                </div>
                <div class="dash-kpi-val"><?= number_format((int)($kpis['unique_students'] ?? 0)) ?></div>
                <div class="text-[11px] text-slate-500 truncate">Unique students at your centre</div>
            </a>

            <a href="<?= e(instituteUrl('students/index.php')) ?>" class="dash-kpi">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-500">Active Enrollments</span>
                    <span class="dash-kpi-ico" style="background:rgba(2,132,199,0.1);color:#0284C7;"><i class="fas fa-book-open-reader"></i></span>
                </div>
                <div class="dash-kpi-val"><?= number_format((int)($kpis['active_enrollments'] ?? 0)) ?></div>
                <div class="text-[11px] text-slate-500 truncate">
                    Ongoing &middot; <span class="font-semibold text-[#0284C7]"><?= number_format((int)($kpis['period_enrollments'] ?? 0)) ?> new</span> in period
                </div>
            </a>

            <a href="<?= e(instituteUrl('students/completed.php')) ?>" class="dash-kpi">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-500">Completed Courses</span>
                    <span class="dash-kpi-ico" style="background:rgba(217,119,6,0.11);color:#D97706;"><i class="fas fa-clipboard-check"></i></span>
                </div>
                <div class="dash-kpi-val"><?= number_format((int)($kpis['completed_enrollments'] ?? 0)) ?></div>
                <div class="text-[11px] text-slate-500 truncate">Completed student enrollments</div>
            </a>

            <a href="<?= e(instituteUrl('certificates/requests.php?status=issued')) ?>" class="dash-kpi">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-500">Certificates Issued</span>
                    <span class="dash-kpi-ico" style="background:rgba(22,163,74,0.11);color:#16A34A;"><i class="fas fa-certificate"></i></span>
                </div>
                <div class="dash-kpi-val"><?= number_format((int)($kpis['valid_certificates'] ?? 0)) ?></div>
                <div class="text-[11px] text-slate-500 truncate">Valid &middot; <?= number_format((int)($kpis['period_certs'] ?? 0)) ?> in period</div>
            </a>
        </div>

        <!-- SECTION 3 & 4: QUICK ACTIONS + ACTION REQUIRED -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
            <div class="lg:col-span-5 dash-card flex flex-col">
                <div class="pb-3 mb-3 border-b border-slate-100">
                    <h2 class="dash-sec-title">
                        <i class="fas fa-bolt text-[#0284C7]"></i>
                        <span>Quick Actions</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Daily tasks for your institute.</p>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                    <a href="<?= e(instituteUrl('students/register.php')) ?>" class="dash-qa-btn">
                        <span class="dash-qa-ico"><i class="fas fa-user-plus"></i></span>
                        <span>Add Student</span>
                    </a>
                    <a href="<?= e(instituteUrl('students/index.php')) ?>" class="dash-qa-btn">
                        <span class="dash-qa-ico"><i class="fas fa-users"></i></span>
                        <span>View Students</span>
                    </a>
                    <a href="<?= e(instituteUrl('students/index.php')) ?>" class="dash-qa-btn">
                        <span class="dash-qa-ico"><i class="fas fa-check-double"></i></span>
                        <span>Mark Completed</span>
                    </a>
                    <a href="<?= e(instituteUrl('students/completed.php')) ?>" class="dash-qa-btn">
                        <span class="dash-qa-ico"><i class="fas fa-file-signature"></i></span>
                        <span>Request Cert</span>
                    </a>
                    <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="dash-qa-btn">
                        <span class="dash-qa-ico"><i class="fas fa-indian-rupee-sign"></i></span>
                        <span>Make Payment</span>
                    </a>
                    <a href="<?= e(instituteUrl('certificates/requests.php?status=issued')) ?>" class="dash-qa-btn">
                        <span class="dash-qa-ico"><i class="fas fa-certificate"></i></span>
                        <span>View Certs</span>
                    </a>
                </div>
            </div>

            <div class="lg:col-span-7 dash-card flex flex-col">
                <div class="flex items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-100">
                    <div>
                        <h2 class="dash-sec-title">
                            <i class="fas fa-list-check text-[#D97706]"></i>
                            <span>Action Required</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Current tasks for your centre (not hidden by date filters).</p>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold <?= $totalPending > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' ?>">
                        <?= $totalPending > 0 ? (number_format($totalPending) . ' To Do') : 'All Clear' ?>
                    </span>
                </div>

                <?php if (empty($pendingActions)): ?>
                    <div class="flex-1 flex flex-col items-center justify-center text-center py-6 px-4 rounded-xl bg-emerald-50/60 border border-emerald-200/70">
                        <span class="inline-flex size-11 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 mb-2.5">
                            <i class="fas fa-check text-lg"></i>
                        </span>
                        <div class="text-sm font-bold text-emerald-900">You're all caught up. No pending actions.</div>
                        <p class="text-xs text-emerald-700/80 mt-1 mb-0">Your inquiries, payments, and certificate requests are all handled.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <?php foreach ($pendingActions as $act):
                            $badgeCls = match ($act['tone']) {
                                'rose'    => 'bg-rose-100 text-rose-700',
                                'sky'     => 'bg-sky-100 text-sky-800',
                                'emerald' => 'bg-emerald-100 text-emerald-800',
                                default   => 'bg-amber-100 text-amber-800',
                            };
                        ?>
                            <a href="<?= e($act['href']) ?>" class="dash-action-row">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <i class="fas <?= e($act['icon']) ?> text-slate-600 text-sm w-4 text-center shrink-0"></i>
                                    <span class="min-w-0">
                                        <span class="block text-xs font-bold text-[#0B1F3A] truncate"><?= e($act['label']) ?></span>
                                        <span class="block text-[10.5px] text-slate-500 truncate"><?= e($act['sub']) ?></span>
                                    </span>
                                </span>
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-extrabold font-mono shrink-0 <?= $badgeCls ?>"><?= number_format($act['count']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- SECTION 5: CERTIFICATE PAYMENTS -->
        <div class="dash-card">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-4 border-b border-slate-100">
                <div>
                    <h2 class="dash-sec-title">
                        <i class="fas fa-indian-rupee-sign text-[#16A34A]"></i>
                        <span>Certificate Payments</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Your institute's exact certificate fee balance (matches ACESD head office records).</p>
                </div>
                <div class="flex items-center gap-3 text-xs font-bold">
                    <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="inline-flex items-center gap-1.5 rounded-lg bg-[#0B1F3A] px-3 py-1.5 text-white no-underline hover:bg-[#14335c]">
                        <i class="fas fa-credit-card text-[11px]"></i><span>Make / View Payments</span>
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <div class="text-[11px] font-semibold text-slate-500">Total Certificate Fees</div>
                    <div class="text-base sm:text-lg font-extrabold text-[#0B1F3A] mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($totalFeesNum)) ?></div>
                    <div class="text-[10.5px] text-slate-400">Lifetime obligations</div>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3">
                    <div class="text-[11px] font-semibold text-emerald-800">Verified Payment</div>
                    <div class="text-base sm:text-lg font-extrabold text-emerald-900 mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($recNum)) ?></div>
                    <div class="text-[10.5px] text-emerald-700"><?= e(formatInr($periodRecNum)) ?> in period</div>
                </div>
                <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="rounded-xl border border-rose-200 bg-rose-50/70 p-3 no-underline block hover:border-rose-400">
                    <div class="text-[11px] font-semibold text-rose-800">Outstanding Amount</div>
                    <div class="text-base sm:text-lg font-extrabold text-rose-900 mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($outNum)) ?></div>
                    <div class="text-[10.5px] text-rose-700">Balance payable</div>
                </a>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <div class="text-[11px] font-semibold text-slate-600">Fee Waived</div>
                    <div class="text-base sm:text-lg font-extrabold text-slate-800 mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($waivedNum)) ?></div>
                    <div class="text-[10.5px] text-slate-500">Approved waivers</div>
                </div>
                <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-3 col-span-2 sm:col-span-1">
                    <div class="text-[11px] font-semibold text-amber-800">Awaiting Verification</div>
                    <div class="text-base sm:text-lg font-extrabold text-amber-900 mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($pendVerNum)) ?></div>
                    <div class="text-[10.5px] text-amber-700">Included in outstanding</div>
                </div>
            </div>

            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-semibold text-slate-600 mb-1.5">
                    <span>Payment Progress (<?= number_format($recPct, 1) ?>% verified)</span>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#16A34A] inline-block"></span> Verified</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#DC2626] inline-block"></span> Outstanding</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#64748b] inline-block"></span> Waived</span>
                    </div>
                </div>
                <div class="w-full h-3 rounded-full bg-slate-200 overflow-hidden flex" role="img" aria-label="Certificate payment progress bar">
                    <?php if ($recPct > 0): ?><div style="width:<?= $recPct ?>%;background:#16A34A;"></div><?php endif; ?>
                    <?php if ($waivedPct > 0): ?><div style="width:<?= $waivedPct ?>%;background:#64748b;"></div><?php endif; ?>
                    <?php if ($outPct > 0): ?><div style="width:<?= $outPct ?>%;background:#DC2626;"></div><?php endif; ?>
                </div>
            </div>
        </div>

        <!-- SECTION 6 & 7: CERTIFICATE REQUEST STATUS + MONTHLY ENROLLMENT GROWTH -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <div class="lg:col-span-5 dash-card">
                <div class="pb-3 mb-3 border-b border-slate-100">
                    <h2 class="dash-sec-title">
                        <i class="fas fa-award text-[#0B1F3A]"></i>
                        <span>Certificate Request Status</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Live breakdown of your institute's requests.</p>
                </div>
                <div class="space-y-2">
                    <?php
                    $reqBuckets = [
                        ['label' => 'Awaiting Payment',     'count' => (int)($statuses['awaiting_payment'] ?? 0),    'href' => 'certificates/requests.php?status=pending',             'badge' => 'bg-slate-100 text-slate-700'],
                        ['label' => 'Under Review',         'count' => (int)($statuses['under_review'] ?? 0),        'href' => 'certificates/requests.php?status=under_review',        'badge' => 'bg-sky-100 text-sky-800'],
                        ['label' => 'Correction Required',  'count' => (int)($statuses['correction_required'] ?? 0), 'href' => 'certificates/requests.php?status=correction_required', 'badge' => 'bg-amber-100 text-amber-800'],
                        ['label' => 'Approved',             'count' => (int)($statuses['approved'] ?? 0),            'href' => 'certificates/requests.php?status=approved',            'badge' => 'bg-indigo-100 text-indigo-800'],
                        ['label' => 'Issued',               'count' => (int)($statuses['issued'] ?? 0),              'href' => 'certificates/requests.php?status=issued',              'badge' => 'bg-emerald-100 text-emerald-800'],
                    ];
                    foreach ($reqBuckets as $rb): ?>
                        <a href="<?= e(instituteUrl($rb['href'])) ?>" class="dash-action-row">
                            <span class="text-xs font-bold text-[#0B1F3A]"><?= e($rb['label']) ?></span>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-extrabold font-mono <?= $rb['badge'] ?>"><?= number_format($rb['count']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="lg:col-span-7 dash-card">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-100">
                    <div>
                        <h2 class="dash-sec-title">
                            <i class="fas fa-chart-column text-[#0284C7]"></i>
                            <span>Monthly Student Enrollment Growth</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Enrollments recorded at your institute (last 6 months).</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10.5px] font-bold text-slate-600">6-Month Trend</span>
                </div>
                <?= renderSingleBarChartSvg(
                    (array)($monthly['months'] ?? []),
                    (array)($monthly['enrollments'] ?? []),
                    'Enrollments'
                ) ?>
            </div>
        </div>

        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
