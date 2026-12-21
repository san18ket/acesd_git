<?php
declare(strict_types=1);

$requiredPermission = 'content_manage';
require_once __DIR__ . '/includes/auth_check.php';
require_once INCLUDES_PATH . '/dashboard_charts.php';

$range    = resolveDashboardDateRange($_GET);
$loadErr  = '';
$overview = null;
try {
    $overview = getAdminDashboardOverview($range);
} catch (Throwable $ex) {
    if (function_exists('logAppError')) {
        logAppError('Admin dashboard load error: ' . $ex->getMessage());
    }
    $loadErr = 'Unable to load dashboard statistics right now. Please refresh or try again shortly.';
}

$kpis      = (array)($overview['kpis'] ?? []);
$actions   = (array)($overview['actions'] ?? []);
$finance   = (array)($overview['finance'] ?? []);
$monthly   = (array)($overview['monthly'] ?? ['months' => [], 'enrollments' => [], 'certs' => []]);
$sources   = (array)($overview['sources'] ?? ['total' => 0, 'buckets' => []]);
$topInst   = (array)($overview['top_institutes'] ?? []);

$actionItems = [
    [
        'label' => 'New Institute Applications',
        'sub'   => 'Awaiting review or approval',
        'count' => (int)($actions['pending_applications'] ?? 0),
        'href'  => 'centres/applications.php?status=pending',
        'icon'  => 'fa-building-circle-exclamation',
        'tone'  => 'amber',
        'show'  => userCanAccess('centres_manage') || userCanAccess('content_manage'),
    ],
    [
        'label' => 'Pending Student Inquiries',
        'sub'   => 'Waiting for admission approval',
        'count' => (int)($actions['pending_inquiries'] ?? 0),
        'href'  => 'students/inquiries.php?status=Pending',
        'icon'  => 'fa-inbox',
        'tone'  => 'amber',
        'show'  => userCanAccess('students_view') || userCanAccess('students_manage'),
    ],
    [
        'label' => 'Payments Awaiting Verification',
        'sub'   => 'Submitted receipts to verify',
        'count' => (int)($actions['pending_payments'] ?? 0),
        'href'  => 'institute-payments/index.php?status=pending',
        'icon'  => 'fa-money-check-dollar',
        'tone'  => 'rose',
        'show'  => userCanAccess('institute_payments_manage') || userCanAccess('content_manage'),
    ],
    [
        'label' => 'Certificates Awaiting Approval',
        'sub'   => 'Pending or under review',
        'count' => (int)($actions['awaiting_approval'] ?? 0),
        'href'  => 'certificates/requests.php?status=pending',
        'icon'  => 'fa-file-signature',
        'tone'  => 'sky',
        'show'  => userCanAccess('certificate_manage') || userCanAccess('students_view'),
    ],
    [
        'label' => 'Approved Awaiting Generation',
        'sub'   => 'Ready to generate certificate',
        'count' => (int)($actions['approved_awaiting_gen'] ?? 0),
        'href'  => 'certificates/requests.php?status=approved',
        'icon'  => 'fa-wand-magic-sparkles',
        'tone'  => 'indigo',
        'show'  => userCanAccess('certificate_manage'),
    ],
    [
        'label' => 'Awaiting Physical Delivery',
        'sub'   => 'Valid certificates not yet delivered',
        'count' => (int)($actions['awaiting_delivery'] ?? 0),
        'href'  => 'certificates/index.php?cert_status=valid',
        'icon'  => 'fa-truck-fast',
        'tone'  => 'slate',
        'show'  => userCanAccess('certificate_manage') || userCanAccess('students_view'),
    ],
];
$visibleActions   = array_values(array_filter($actionItems, static fn($i) => !empty($i['show'])));
$pendingActions   = array_values(array_filter($visibleActions, static fn($i) => $i['count'] > 0));
$totalPendingWork = array_sum(array_map(static fn($i) => $i['count'], $visibleActions));

// Finance progress percentages
$totalFeesNum = (float)($finance['total_fees'] ?? 0);
$recNum       = (float)($finance['total_received'] ?? 0);
$waivedNum    = (float)($finance['waived'] ?? 0);
$outNum       = (float)($finance['outstanding'] ?? 0);
$pendVerNum   = (float)($finance['pending_verification'] ?? 0);
$periodRecNum = (float)($finance['period_received'] ?? 0);

$recPct    = $totalFeesNum > 0 ? min(100, round(($recNum / $totalFeesNum) * 100, 1)) : 0.0;
$waivedPct = $totalFeesNum > 0 ? min(100 - $recPct, round(($waivedNum / $totalFeesNum) * 100, 1)) : 0.0;
$outPct    = $totalFeesNum > 0 ? max(0.0, round(100 - $recPct - $waivedPct, 1)) : 0.0;

$adminName = trim((string)($_SESSION['admin_name'] ?? 'Administrator'));
$todayText = date('l, d M Y');

$sourceSegments = [
    ['label' => 'ACETECH',               'value' => (int)($sources['buckets']['acetech'] ?? 0),   'color' => '#0B1F3A'],
    ['label' => 'Institute Registration', 'value' => (int)($sources['buckets']['institute'] ?? 0), 'color' => '#0284C7'],
    ['label' => 'Self Registration',      'value' => (int)($sources['buckets']['self'] ?? 0),      'color' => '#16A34A'],
    ['label' => 'Legacy / Other',         'value' => (int)($sources['buckets']['legacy'] ?? 0),    'color' => '#94A3B8'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title>Dashboard Overview — ACESD Admin</title>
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
        .dash-shell {
            padding-bottom: 24px;
        }
        @media (max-width: 991px) {
            .dash-shell { padding-bottom: 84px; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/sidebar.php'; ?>
    <div class="overlay" id="overlay"></div>

    <div class="main-content" id="mainContent">
        <?php include __DIR__ . '/includes/navbar.php'; ?>

        <div class="dash-shell space-y-5">
            <!-- SECTION 1: PROFESSIONAL RESPONSIVE DASHBOARD HEADER -->
            <?php
                $dashRefreshBtn = '<a href="' . e($_SERVER['REQUEST_URI'] ?? 'index.php') . '"'
                    . ' class="hidden lg:inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200/90 bg-slate-50/90 text-slate-600 no-underline shadow-xs transition hover:border-[#0B1F3A] hover:bg-[#0B1F3A] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0284C7]"'
                    . ' title="Refresh Dashboard" aria-label="Refresh Dashboard">'
                    . '<i class="fas fa-rotate-right text-xs" aria-hidden="true"></i>'
                    . '</a>';
            ?>
            <section aria-labelledby="dashOverviewTitle" class="relative overflow-hidden rounded-xl border border-slate-200/90 bg-white shadow-[0_4px_18px_-10px_rgba(11,31,58,0.14)] lg:rounded-2xl lg:shadow-[0_8px_28px_-14px_rgba(11,31,58,0.16)]">
                <!-- Subtle Brand Accent Strip (desktop only for ultra-clean compact mobile bar) -->
                <div aria-hidden="true" class="hidden h-1 w-full bg-gradient-to-r from-[#0B1F3A] via-[#0284C7] to-[#38bdf8] lg:block"></div>

                <!-- Mobile / Tablet (< lg): Tiny, sleek single-row welcome + period dropdown -->
                <div class="px-3.5 py-2.5 lg:hidden">
                    <div class="flex items-center justify-between gap-2.5">
                        <p class="m-0 min-w-0 flex-1 text-[clamp(11px,2.9vw,13px)] leading-snug text-slate-500">
                            <span>Welcome back,</span>
                            <strong class="block truncate text-[clamp(12px,3.2vw,13.5px)] font-bold text-[#0B1F3A] min-[430px]:inline"><?= e($adminName) ?>.</strong>
                        </p>
                        <div class="shrink-0">
                            <form method="GET" action="index.php" class="m-0" id="dashDateFilterFormMob">
                                <label for="dashRangeSelectMob" class="sr-only">Date range</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-[#0284C7]" aria-hidden="true">
                                        <i class="fas fa-calendar-days text-[10px]"></i>
                                    </span>
                                    <select
                                        name="range"
                                        id="dashRangeSelectMob"
                                        class="dash-compact-select h-8 cursor-pointer appearance-none rounded-lg border border-slate-200 bg-slate-50 py-1 pr-6 pl-6.5 font-semibold text-[#0B1F3A] shadow-2xs transition focus:border-[#0284C7] focus:bg-white focus:ring-2 focus:ring-[#0284C7]/20 focus:outline-none sm:h-9 sm:pl-7 sm:pr-7"
                                    >
                                        <?php
                                            $__mobPresets = [
                                                'today'      => 'Today',
                                                'this_week'  => 'This Week',
                                                'this_month' => 'This Month',
                                                'last_month' => 'Last Month',
                                                'this_year'  => 'This Year',
                                                'all_time'   => 'All Time',
                                                'custom'     => 'Custom',
                                            ];
                                            $__activePreset = (string)($range['preset'] ?? 'this_month');
                                            foreach ($__mobPresets as $__mv => $__ml):
                                        ?>
                                            <option value="<?= e($__mv) ?>" <?= $__activePreset === $__mv ? 'selected' : '' ?>><?= e($__ml) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2 text-slate-400" aria-hidden="true">
                                        <i class="fas fa-chevron-down text-[9px]"></i>
                                    </span>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Mobile Custom Range Drawer (only shown when Custom is selected) -->
                    <form method="GET" action="index.php" id="dashCustomDatesMob" class="<?= $__activePreset === 'custom' ? 'grid' : 'hidden' ?> mt-2.5 grid-cols-2 gap-2 border-t border-slate-100 pt-2.5">
                        <input type="hidden" name="range" value="custom" />
                        <input type="date" name="date_from" value="<?= e((string)($range['from'] ?? '')) ?>" aria-label="From date" class="h-10 w-full rounded-lg border border-slate-200 bg-slate-50 px-2 text-sm text-[#0B1F3A] focus:border-[#0284C7] focus:bg-white focus:outline-none" />
                        <input type="date" name="date_to" value="<?= e((string)($range['to'] ?? '')) ?>" aria-label="To date" class="h-10 w-full rounded-lg border border-slate-200 bg-slate-50 px-2 text-sm text-[#0B1F3A] focus:border-[#0284C7] focus:bg-white focus:outline-none" />
                        <button type="submit" class="col-span-2 inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg border-0 bg-[#0B1F3A] px-3 text-xs font-bold text-white">
                            <i class="fas fa-check text-[10px]" aria-hidden="true"></i>
                            <span>Apply Range</span>
                        </button>
                    </form>
                    <script>
                    (function () {
                        var s = document.getElementById('dashRangeSelectMob');
                        var f = document.getElementById('dashDateFilterFormMob');
                        var c = document.getElementById('dashCustomDatesMob');
                        if (!s || !f) return;
                        s.addEventListener('change', function () {
                            if (s.value === 'custom') {
                                if (c) { c.classList.remove('hidden'); c.classList.add('grid'); }
                            } else {
                                if (c) { c.classList.add('hidden'); c.classList.remove('grid'); }
                                f.submit();
                            }
                        });
                    })();
                    </script>
                </div>

                <!-- Desktop (lg+): Full executive header preserved -->
                <div class="hidden px-6 py-5 lg:block">
                    <div class="flex flex-row items-center justify-between gap-6">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <span aria-hidden="true" class="inline-flex size-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-[#0B1F3A] to-[#163d6e] text-white shadow-[0_6px_16px_-6px_rgba(11,31,58,0.45)] ring-1 ring-white/20">
                                <i class="fas fa-chart-line text-base"></i>
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1.5">
                                    <h1 id="dashOverviewTitle" class="m-0 text-2xl leading-tight font-extrabold tracking-tight text-[#0B1F3A]">
                                        Dashboard Overview
                                    </h1>
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200/90 bg-slate-100/80 px-3 py-1 text-xs font-semibold text-slate-600">
                                        <i class="far fa-calendar text-[10.5px] text-[#0284C7]" aria-hidden="true"></i>
                                        <span class="whitespace-nowrap"><?= e($todayText) ?></span>
                                    </span>
                                </div>

                                <p class="mt-1.5 mb-0 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm leading-relaxed text-slate-500">
                                    <span>Welcome back, <strong class="font-bold text-[#0B1F3A]"><?= e($adminName) ?></strong>.</span>
                                    <span class="inline-flex flex-wrap items-center gap-1.5">
                                        <span>Showing period metrics for</span>
                                        <span class="inline-flex items-center gap-1 rounded-md border border-sky-200/80 bg-sky-50 px-2 py-0.5 text-xs font-bold text-[#0B1F3A]">
                                            <span class="size-1.5 rounded-full bg-[#0284C7]" aria-hidden="true"></span>
                                            <span><?= e($range['label']) ?></span>
                                        </span>
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div class="shrink-0">
                            <?= renderDashboardDateFilterBar($range, 'index.php', $dashRefreshBtn) ?>
                        </div>
                    </div>
                </div>
            </section>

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

            <!-- SECTION 2: FOUR PRIMARY KPI CARDS (LIFETIME TOTALS) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <a href="students/index.php" class="dash-kpi">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-500">Total Students</span>
                        <span class="dash-kpi-ico" style="background:rgba(11,31,58,0.08);color:#0B1F3A;"><i class="fas fa-user-graduate"></i></span>
                    </div>
                    <div class="dash-kpi-val"><?= number_format((int)($kpis['total_students'] ?? 0)) ?></div>
                    <div class="text-[11px] text-slate-500 truncate">
                        Unique students &middot; <span class="font-semibold text-[#0284C7]"><?= number_format((int)($kpis['period_enrollments'] ?? 0)) ?> enr.</span> in period
                    </div>
                </a>

                <a href="centres/index.php?type=authorised_centre&amp;auth_status=active" class="dash-kpi">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-500">Active Institutes</span>
                        <span class="dash-kpi-ico" style="background:rgba(2,132,199,0.1);color:#0284C7;"><i class="fas fa-building"></i></span>
                    </div>
                    <div class="dash-kpi-val"><?= number_format((int)($kpis['active_institutes'] ?? 0)) ?></div>
                    <div class="text-[11px] text-slate-500 truncate">Authorized active centres</div>
                </a>

                <a href="courses/index.php?status=1" class="dash-kpi">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-500">Active Courses</span>
                        <span class="dash-kpi-ico" style="background:rgba(217,119,6,0.11);color:#D97706;"><i class="fas fa-book-open"></i></span>
                    </div>
                    <div class="dash-kpi-val"><?= number_format((int)($kpis['active_courses'] ?? 0)) ?></div>
                    <div class="text-[11px] text-slate-500 truncate">Published catalog courses</div>
                </a>

                <a href="certificates/index.php?cert_status=valid" class="dash-kpi">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-500">Certificates Issued</span>
                        <span class="dash-kpi-ico" style="background:rgba(22,163,74,0.11);color:#16A34A;"><i class="fas fa-certificate"></i></span>
                    </div>
                    <div class="dash-kpi-val"><?= number_format((int)($kpis['valid_certificates'] ?? 0)) ?></div>
                    <div class="text-[11px] text-slate-500 truncate">
                        Valid lifetime<?php if ((int)($kpis['revoked_certs'] ?? 0) > 0): ?> &middot; <?= (int)$kpis['revoked_certs'] ?> revoked excl.<?php else: ?> &middot; <?= (int)($kpis['period_certs'] ?? 0) ?> in period<?php endif; ?>
                    </div>
                </a>
            </div>

            <!-- SECTION 3 & 4: ACTION REQUIRED + QUICK ACTIONS -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
                <!-- Action Required -->
                <div class="lg:col-span-7 dash-card flex flex-col">
                    <div class="flex items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-100">
                        <div>
                            <h2 class="dash-sec-title">
                                <i class="fas fa-list-check text-[#D97706]"></i>
                                <span>Action Required</span>
                            </h2>
                            <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Live pending tasks across the organization (not filtered by date).</p>
                        </div>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold <?= $totalPendingWork > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' ?>">
                            <?= $totalPendingWork > 0 ? (number_format($totalPendingWork) . ' Pending') : 'All Clear' ?>
                        </span>
                    </div>

                    <?php if (empty($pendingActions)): ?>
                        <div class="flex-1 flex flex-col items-center justify-center text-center py-6 px-4 rounded-xl bg-emerald-50/60 border border-emerald-200/70">
                            <span class="inline-flex size-11 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 mb-2.5">
                                <i class="fas fa-check text-lg"></i>
                            </span>
                            <div class="text-sm font-bold text-emerald-900">You're all caught up. No pending actions.</div>
                            <p class="text-xs text-emerald-700/80 mt-1 mb-0">All applications, inquiries, payments, and certificate requests are up to date.</p>
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <?php foreach ($visibleActions as $act):
                                if ($act['count'] <= 0) continue;
                                $badgeCls = match ($act['tone']) {
                                    'rose'   => 'bg-rose-100 text-rose-700',
                                    'sky'    => 'bg-sky-100 text-sky-800',
                                    'indigo' => 'bg-indigo-100 text-indigo-800',
                                    'slate'  => 'bg-slate-200 text-slate-800',
                                    default  => 'bg-amber-100 text-amber-800',
                                };
                                $icoCls = match ($act['tone']) {
                                    'rose'   => 'text-rose-600',
                                    'sky'    => 'text-[#0284C7]',
                                    'indigo' => 'text-indigo-600',
                                    'slate'  => 'text-slate-600',
                                    default  => 'text-[#D97706]',
                                };
                            ?>
                            <a href="<?= e($act['href']) ?>" class="dash-action-row">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <i class="fas <?= e($act['icon']) ?> <?= $icoCls ?> text-sm w-4 text-center shrink-0"></i>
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

                <!-- Quick Actions -->
                <div class="lg:col-span-5 dash-card flex flex-col">
                    <div class="pb-3 mb-3 border-b border-slate-100">
                        <h2 class="dash-sec-title">
                            <i class="fas fa-bolt text-[#0284C7]"></i>
                            <span>Quick Actions</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Common daily operations at one click.</p>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                        <?php if (userCanAccess('students_manage')): ?>
                        <a href="students/add.php" class="dash-qa-btn">
                            <span class="dash-qa-ico"><i class="fas fa-user-plus"></i></span>
                            <span>Add Student</span>
                        </a>
                        <?php endif; ?>
                        <?php if (userCanAccess('courses_manage')): ?>
                        <a href="courses/add.php" class="dash-qa-btn">
                            <span class="dash-qa-ico"><i class="fas fa-book-medical"></i></span>
                            <span>Add Course</span>
                        </a>
                        <?php endif; ?>
                        <?php if (userCanAccess('centres_manage')): ?>
                        <a href="centres/add.php" class="dash-qa-btn">
                            <span class="dash-qa-ico"><i class="fas fa-building-user"></i></span>
                            <span>Add Institute</span>
                        </a>
                        <?php endif; ?>
                        <?php if (userCanAccess('certificate_manage') || userCanAccess('students_view')): ?>
                        <a href="certificates/requests.php" class="dash-qa-btn">
                            <span class="dash-qa-ico"><i class="fas fa-certificate"></i></span>
                            <span>Cert Requests</span>
                        </a>
                        <?php endif; ?>
                        <?php if (userCanAccess('institute_payments_manage')): ?>
                        <a href="institute-payments/index.php" class="dash-qa-btn">
                            <span class="dash-qa-ico"><i class="fas fa-indian-rupee-sign"></i></span>
                            <span>Payments</span>
                        </a>
                        <?php endif; ?>
                        <?php if (userCanAccess('reports_view')): ?>
                        <a href="reports/index.php" class="dash-qa-btn">
                            <span class="dash-qa-ico"><i class="fas fa-chart-column"></i></span>
                            <span>Reports</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- SECTION 5: CERTIFICATE FEE OVERVIEW -->
            <div class="dash-card">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-4 border-b border-slate-100">
                    <div>
                        <h2 class="dash-sec-title">
                            <i class="fas fa-indian-rupee-sign text-[#16A34A]"></i>
                            <span>Certificate Fee Overview</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5 mb-0">
                            Authorized institute certificate fees only (ACETECH students are fee-exempt; course fees excluded).
                        </p>
                    </div>
                    <?php if (userCanAccess('institute_payments_manage')): ?>
                        <a href="institute-payments/index.php" class="text-xs font-bold text-[#0284C7] hover:underline no-underline">View Payments &rarr;</a>
                    <?php endif; ?>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div class="text-[11px] font-semibold text-slate-500">Total Certificate Fees</div>
                        <div class="text-base sm:text-lg font-extrabold text-[#0B1F3A] mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($totalFeesNum)) ?></div>
                        <div class="text-[10.5px] text-slate-400">Lifetime obligations</div>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3">
                        <div class="text-[11px] font-semibold text-emerald-800">Payment Received</div>
                        <div class="text-base sm:text-lg font-extrabold text-emerald-900 mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($recNum)) ?></div>
                        <div class="text-[10.5px] text-emerald-700"><?= e(formatInr($periodRecNum)) ?> in period</div>
                    </div>
                    <a href="institute-payments/index.php?status=pending" class="rounded-xl border border-rose-200 bg-rose-50/70 p-3 no-underline block hover:border-rose-400">
                        <div class="text-[11px] font-semibold text-rose-800">Outstanding Payment</div>
                        <div class="text-base sm:text-lg font-extrabold text-rose-900 mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($outNum)) ?></div>
                        <div class="text-[10.5px] text-rose-700">Current unpaid balance</div>
                    </a>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div class="text-[11px] font-semibold text-slate-600">Fee Waived</div>
                        <div class="text-base sm:text-lg font-extrabold text-slate-800 mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($waivedNum)) ?></div>
                        <div class="text-[10.5px] text-slate-500">Not counted as revenue</div>
                    </div>
                    <a href="institute-payments/index.php?status=pending" class="rounded-xl border border-amber-200 bg-amber-50/70 p-3 no-underline block hover:border-amber-400 col-span-2 sm:col-span-1">
                        <div class="text-[11px] font-semibold text-amber-800">Awaiting Verification</div>
                        <div class="text-base sm:text-lg font-extrabold text-amber-900 mt-0.5 font-mono tabular-nums break-words"><?= e(formatInr($pendVerNum)) ?></div>
                        <div class="text-[10.5px] text-amber-700">Included in outstanding</div>
                    </a>
                </div>

                <!-- Collection Progress Bar -->
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-semibold text-slate-600 mb-1.5">
                        <span>Collection Progress (<?= number_format($recPct, 1) ?>% verified received)</span>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#16A34A] inline-block"></span> Received (<?= number_format($recPct, 1) ?>%)</span>
                            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#DC2626] inline-block"></span> Outstanding (<?= number_format($outPct, 1) ?>%)</span>
                            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#64748b] inline-block"></span> Waived (<?= number_format($waivedPct, 1) ?>%)</span>
                        </div>
                    </div>
                    <div class="w-full h-3 rounded-full bg-slate-200 overflow-hidden flex" role="img" aria-label="Certificate fee collection breakdown">
                        <?php if ($recPct > 0): ?><div style="width:<?= $recPct ?>%;background:#16A34A;" title="Verified Received: <?= e(formatInr($recNum)) ?>"></div><?php endif; ?>
                        <?php if ($waivedPct > 0): ?><div style="width:<?= $waivedPct ?>%;background:#64748b;" title="Fee Waived: <?= e(formatInr($waivedNum)) ?>"></div><?php endif; ?>
                        <?php if ($outPct > 0): ?><div style="width:<?= $outPct ?>%;background:#DC2626;" title="Outstanding: <?= e(formatInr($outNum)) ?>"></div><?php endif; ?>
                    </div>
                    <?php if ($pendVerNum > 0): ?>
                        <p class="text-[11px] text-amber-800 mt-2 mb-0">
                            <i class="fas fa-circle-info mr-1"></i>
                            <strong><?= e(formatInr($pendVerNum)) ?></strong> in submitted payments is awaiting verification and is already included inside the <strong><?= e(formatInr($outNum)) ?></strong> outstanding balance above (never counted twice).
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- SECTION 6 & 7: MONTHLY PERFORMANCE + REGISTRATION SOURCES -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                <div class="lg:col-span-7 dash-card">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-100">
                        <div>
                            <h2 class="dash-sec-title">
                                <i class="fas fa-chart-column text-[#0284C7]"></i>
                                <span>Monthly Performance</span>
                            </h2>
                            <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Student enrollments vs valid certificates issued (last 6 months).</p>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10.5px] font-bold text-slate-600">6-Month Trend</span>
                    </div>
                    <?= renderGroupedBarChartSvg(
                        (array)($monthly['months'] ?? []),
                        (array)($monthly['enrollments'] ?? []),
                        (array)($monthly['certs'] ?? []),
                        'Enrollments',
                        'Certificates Issued'
                    ) ?>
                </div>

                <div class="lg:col-span-5 dash-card flex flex-col">
                    <div class="pb-3 mb-3 border-b border-slate-100">
                        <h2 class="dash-sec-title">
                            <i class="fas fa-chart-pie text-[#0B1F3A]"></i>
                            <span>Registration Sources</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Unique students by mutually exclusive registration source.</p>
                    </div>
                    <div class="flex-1 flex items-center">
                        <div class="w-full">
                            <?= renderDonutChartSvg($sourceSegments, (int)($sources['total'] ?? 0), 'Students') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 8: INSTITUTE PERFORMANCE (TOP 5) -->
            <div class="dash-card">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-100">
                    <div>
                        <h2 class="dash-sec-title">
                            <i class="fas fa-ranking-star text-[#0B1F3A]"></i>
                            <span>Institute Performance</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5 mb-0">Top 5 authorized institutes ranked by unique student count.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-xs font-bold">
                        <a href="centres/index.php?type=authorised_centre" class="text-[#0284C7] hover:underline no-underline">View All Institutes &rarr;</a>
                        <?php if (userCanAccess('reports_view')): ?>
                            <a href="reports/index.php" class="text-slate-600 hover:text-[#0B1F3A] hover:underline no-underline">Detailed Report</a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (empty($topInst)): ?>
                    <div class="text-center py-6 text-xs text-slate-500">
                        No authorized institutes added yet. <a href="centres/add.php" class="text-[#0284C7] font-semibold underline">Add your first institute</a>.
                    </div>
                <?php else: ?>
                    <!-- Desktop Table -->
                    <div class="hidden sm:block overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500">
                                    <th class="py-2.5 pr-3">Institute</th>
                                    <th class="py-2.5 px-3">Center Code</th>
                                    <th class="py-2.5 px-3 text-right">Students</th>
                                    <th class="py-2.5 px-3 text-right">Certificates</th>
                                    <th class="py-2.5 pl-3 text-right">Outstanding Fees</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($topInst as $ir): ?>
                                    <tr class="hover:bg-slate-50/80">
                                        <td class="py-3 pr-3">
                                            <a href="centres/details.php?id=<?= (int)$ir['id'] ?>" class="font-bold text-[#0B1F3A] hover:text-[#0284C7] no-underline">
                                                <?= e($ir['centre_name']) ?>
                                            </a>
                                        </td>
                                        <td class="py-3 px-3 font-mono text-slate-600"><?= e($ir['centre_code']) ?></td>
                                        <td class="py-3 px-3 text-right font-bold text-[#0B1F3A]"><?= number_format((int)$ir['unique_students']) ?></td>
                                        <td class="py-3 px-3 text-right font-semibold text-emerald-700"><?= number_format((int)$ir['valid_certs']) ?></td>
                                        <td class="py-3 pl-3 text-right font-mono font-bold <?= (float)$ir['outstanding'] > 0 ? 'text-rose-700' : 'text-slate-500' ?>">
                                            <?= e(formatInr($ir['outstanding'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile Compact Cards -->
                    <div class="sm:hidden space-y-2.5">
                        <?php foreach ($topInst as $ir): ?>
                            <a href="centres/details.php?id=<?= (int)$ir['id'] ?>" class="block rounded-xl border border-slate-200 bg-slate-50 p-3 no-underline">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-[#0B1F3A] truncate"><?= e($ir['centre_name']) ?></div>
                                        <div class="text-[10.5px] font-mono text-slate-500"><?= e($ir['centre_code']) ?></div>
                                    </div>
                                    <span class="text-xs font-mono font-bold shrink-0 <?= (float)$ir['outstanding'] > 0 ? 'text-rose-700' : 'text-slate-500' ?>">
                                        <?= e(formatInr($ir['outstanding'])) ?>
                                    </span>
                                </div>
                                <div class="flex items-center gap-4 mt-2 pt-2 border-t border-slate-200/80 text-[11px] text-slate-600">
                                    <span><strong class="text-[#0B1F3A]"><?= number_format((int)$ir['unique_students']) ?></strong> students</span>
                                    <span><strong class="text-emerald-700"><?= number_format((int)$ir['valid_certs']) ?></strong> certificates</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php endif; ?>
        </div>

        <?php include __DIR__ . '/includes/footer.php'; ?>
    </div>
</body>
</html>
