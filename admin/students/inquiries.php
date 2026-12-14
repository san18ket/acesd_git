<?php
$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

$adminId   = (int)($_SESSION['admin_id'] ?? 0);
$csrf      = ensureCsrfToken();

// ── Handle POST actions ──────────────────────────────────────
$ajaxError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Security token expired. Refresh and try again.']);
            exit;
        }
        $ajaxError = 'Security token expired.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'accept' && userCanAccess('students_manage')) {
            $iid = (int)($_POST['inquiry_id'] ?? 0);
            $regNo = trim((string)($_POST['registration_no'] ?? ''));
            $enrollNo = trim((string)($_POST['enrollment_no'] ?? ''));
            $confirmed = !empty($_POST['confirmed']);

            if (!$confirmed) {
                $result = ['success' => false, 'message' => 'Please confirm and verify the applicant details before proceeding.'];
            } else {
                $extraData = [
                    'registration_no' => $regNo,
                    'enrollment_no'   => $enrollNo,
                    'enrollment_nos'  => [],
                ];
                $result = acceptInquiry($iid, $adminId, $extraData);
            }
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                while (ob_get_level()) ob_end_clean();
                header('Content-Type: application/json');
                echo json_encode($result);
                exit;
            }
            if ($result['success']) {
                header('Location: index.php?accepted_sid=' . urlencode($result['student_id'] ?? ''));
            } else {
                header('Location: inquiries.php?error=' . urlencode($result['message'] ?? 'Error'));
            }
            exit;
        }

        if ($action === 'reject' && userCanAccess('students_manage')) {
            $iid    = (int)($_POST['inquiry_id'] ?? 0);
            $reason = trim((string)($_POST['reason'] ?? ''));
            $result = rejectInquiry($iid, $adminId, $reason);
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                while (ob_get_level()) ob_end_clean();
                header('Content-Type: application/json');
                echo json_encode($result);
                exit;
            }
            header('Location: inquiries.php?' . ($result['success'] ? 'rejected=1' : 'error=' . urlencode($result['message'] ?? 'Error')));
            exit;
        }

        if ($action === 'reopen' && userCanAccess('students_manage')) {
            $iid    = (int)($_POST['inquiry_id'] ?? 0);
            $result = reopenInquiry($iid, $adminId);
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                while (ob_get_level()) ob_end_clean();
                header('Content-Type: application/json');
                echo json_encode($result);
                exit;
            }
            header('Location: inquiries.php?' . ($result['success'] ? 'reopened=1' : 'error=' . urlencode($result['message'] ?? 'Error')));
            exit;
        }
    }
}

// ── Filters & pagination ─────────────────────────────────────
$page     = max(1, (int)($_GET['page']   ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 25);
$limit    = in_array($limitRaw, [10, 25, 50, 100]) ? $limitRaw : 25;
$search   = trim((string)($_GET['search']    ?? ''));
$status   = trim((string)($_GET['status']    ?? 'Pending'));
$courseId = (int)($_GET['course_id'] ?? 0);
$dateRange = trim((string)($_GET['date_range'] ?? 'all'));

$dateFrom = '';
$dateTo   = '';
if ($dateRange === 'today') {
    $dateFrom = $dateTo = date('Y-m-d');
} elseif ($dateRange === 'week') {
    $dateFrom = date('Y-m-d', strtotime('monday this week'));
    $dateTo   = date('Y-m-d');
} elseif ($dateRange === 'month') {
    $dateFrom = date('Y-m-01');
    $dateTo   = date('Y-m-d');
}

$filters = [
    'search'    => $search,
    'status'    => $status,
    'course_id' => $courseId,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
];

$list       = listInquiries($filters, $page, $limit);
$stats      = getInquiryStats();
$courses    = getAllCourses();
$totalPages = $list['total'] > 0 ? (int)ceil($list['total'] / $limit) : 1;

// Flash messages
$flashSuccess = '';
$flashError   = '';
if (!empty($_GET['accepted']))  $flashSuccess = 'Registration accepted. Student ID: ' . htmlspecialchars($_GET['sid'] ?? '');
if (!empty($_GET['rejected']))  $flashSuccess = 'Registration rejected.';
if (!empty($_GET['reopened']))  $flashSuccess = 'Inquiry reopened successfully.';
if (!empty($_GET['error']))     $flashError   = htmlspecialchars($_GET['error']);
if ($ajaxError)                 $flashError   = $ajaxError;

$canManage = userCanAccess('students_manage');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .inq-table th { font-size:.7rem; letter-spacing:.08em; text-transform:uppercase; color:#6b7280; background:#faf7ff; font-weight:700; }
        .inq-table td { vertical-align:middle; }
        .inq-table tr:last-child td { border-bottom:0; }
        .status-pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.7rem; font-weight:700; }
        .pill-pending  { background:rgba(245,158,11,.12);  color:#b45309; }
        .pill-accepted { background:rgba(16,185,129,.12);  color:#047857; }
        .pill-rejected { background:rgba(239,68,68,.12);   color:#b91c1c; }
        .inq-avatar { width:36px; height:36px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#002d54,#0284c7); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:.8rem; flex-shrink:0; }
        .course-chip { display:inline-block; background:#f3f4f6; color:#374151; border-radius:999px; padding:2px 8px; font-size:.67rem; font-weight:600; margin:2px 2px 2px 0; }
        .more-chip { background:#e0f2fe; color:#0369a1; cursor:pointer; }
        .action-btn { display:inline-flex; align-items:center; gap:4px; padding:5px 10px; border-radius:8px; font-size:.73rem; font-weight:600; text-decoration:none; border:none; cursor:pointer; transition:all .2s; }
        .ab-view   { background:#e0f2fe; color:#0369a1; }
        .ab-accept { background:rgba(16,185,129,.12); color:#047857; }
        .ab-reject { background:#fee2e2; color:#b91c1c; }
        .ab-reopen { background:rgba(245,158,11,.12); color:#b45309; }
        .ab-stu    { background:rgba(6,182,212,.1); color:#0e7490; }
        .action-btn:hover { filter:brightness(.92); transform:translateY(-1px); }
        .action-btn:disabled { opacity:.5; pointer-events:none; }
        .filter-form select, .filter-form input[type=text] { border:1px solid #e5e7eb; border-radius:10px; padding:9px 12px; font-size:.85rem; background:#fff; }
        .filter-form select:focus, .filter-form input:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }
        .pg-btn { display:inline-flex; align-items:center; justify-content:center; min-width:36px; height:36px; padding:0 10px; border-radius:8px; font-size:.8rem; font-weight:600; text-decoration:none; border:1px solid #e5e7eb; color:#374151; background:#fff; transition:all .2s; }
        .pg-btn:hover, .pg-btn.active { background:linear-gradient(135deg,#002d54,#0284c7); color:#fff; border-color:transparent; }
        .pg-btn.disabled { opacity:.4; pointer-events:none; }
        .empty-state { text-align:center; padding:48px 16px; color:#94a3b8; }
        .empty-state i { font-size:2.5rem; margin-bottom:12px; display:block; }
        /* Modal */
        .inq-modal { display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,.45); backdrop-filter:blur(4px); align-items:center; justify-content:center; }
        .inq-modal.open { display:flex; }
        .inq-modal-box { background:#fff; border-radius:24px; padding:2rem; max-width:480px; width:94%; box-shadow:0 24px 60px rgba(0,0,0,.2); max-height:90vh; overflow-y:auto; }
        .modal-info-row { display:flex; justify-content:space-between; align-items:flex-start; padding:8px 0; border-bottom:1px solid #f1f5f9; font-size:.83rem; }
        .modal-info-row:last-child { border-bottom:0; }
        .modal-info-label { color:#94a3b8; font-weight:700; font-size:.72rem; text-transform:uppercase; letter-spacing:.06em; flex-shrink:0; margin-right:12px; }
        .modal-info-val { font-weight:600; text-align:right; }
        .grade-select { border:1px solid #e5e7eb; border-radius:10px; padding:10px 13px; width:100%; font-size:.88rem; }
        .grade-select:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }

        /* ══════════════════════════════════════════════════════════════
           Responsive Device Table -> Professional Cards Transformation
           ══════════════════════════════════════════════════════════════ */
        .card-field-label { display: none; }

        @media (max-width: 991.98px) {
            .glass-card-table {
                background: transparent !important;
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
            }
            .table-responsive-wrapper { overflow: visible !important; }
            .inq-table thead { display: none !important; }
            .inq-table { display: block !important; width: 100% !important; border: none !important; }
            .inq-table tbody {
                display: flex !important;
                flex-direction: column !important;
                gap: 16px !important;
                padding: 4px 0 !important;
            }
            .inq-table tr.inq-row-card {
                display: grid !important;
                grid-template-columns: 1fr 1fr !important;
                background: #ffffff !important;
                border: 1px solid #e2e8f0 !important;
                border-radius: 18px !important;
                padding: 16px 18px !important;
                box-shadow: 0 4px 18px rgba(0,45,84,.05) !important;
                position: relative !important;
                gap: 10px 14px !important;
                transition: all .2s ease !important;
            }
            .inq-table tr.inq-row-card:hover {
                box-shadow: 0 8px 24px rgba(0,45,84,.09) !important;
                border-color: #cbd5e1 !important;
                transform: translateY(-2px);
            }
            .inq-table tr.inq-row-card > td {
                padding: 0 !important;
                border: none !important;
                box-sizing: border-box !important;
            }
            .inq-td-student {
                grid-column: 1 / -1 !important;
                padding-right: 110px !important;
            }
            .inq-td-status {
                position: absolute !important;
                top: 16px !important;
                right: 16px !important;
                z-index: 3 !important;
                width: auto !important;
            }
            .card-field-label {
                display: inline-flex !important;
                align-items: center !important;
                font-size: .65rem !important;
                font-weight: 800 !important;
                color: #64748b !important;
                text-transform: uppercase !important;
                letter-spacing: .04em !important;
                gap: 5px !important;
                margin-bottom: 4px !important;
            }
            .card-field-label i {
                color: #0284c7 !important;
                font-size: .7rem !important;
            }
            .inq-td-app {
                grid-column: 1 / 2 !important;
                background: #f8fafc !important;
                border: 1px solid #f1f5f9 !important;
                border-radius: 12px !important;
                padding: 8px 12px !important;
            }
            .inq-td-contact {
                grid-column: 2 / 3 !important;
                background: #f8fafc !important;
                border: 1px solid #f1f5f9 !important;
                border-radius: 12px !important;
                padding: 8px 12px !important;
            }
            .inq-td-date {
                grid-column: 1 / -1 !important;
                background: #f8fafc !important;
                border: 1px solid #f1f5f9 !important;
                border-radius: 12px !important;
                padding: 8px 12px !important;
            }
            .inq-td-courses {
                grid-column: 1 / -1 !important;
                background: #f0f7ff !important;
                border: 1px solid rgba(2,132,199,.15) !important;
                border-radius: 12px !important;
                padding: 10px 12px !important;
            }
            .inq-td-actions {
                grid-column: 1 / -1 !important;
                padding-top: 10px !important;
                border-top: 1px dashed #e2e8f0 !important;
                margin-top: 2px !important;
            }
            .inq-td-actions .action-btn {
                padding: 7px 14px !important;
                font-size: .78rem !important;
                border-radius: 10px !important;
            }
        }

        @media (max-width: 575.98px) {
            .inq-table tr.inq-row-card {
                grid-template-columns: 1fr !important;
                padding: 14px !important;
                gap: 10px !important;
            }
            .inq-td-student {
                padding-right: 90px !important;
            }
            .inq-td-app,
            .inq-td-contact,
            .inq-td-date {
                grid-column: 1 / -1 !important;
            }
            .inq-td-actions .action-btn {
                flex: 1 1 auto !important;
                justify-content: center !important;
            }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <?php if ($flashSuccess): ?>
        <div class="alert flex items-center gap-2 mb-3" style="border-radius:14px;border:1px solid #bbf7d0;background:#f0fdf4;color:#166534;font-weight:600;">
            <i class="fas fa-check-circle"></i> <?= $flashSuccess ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert flex items-center gap-2 mb-3" style="border-radius:14px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;font-weight:600;">
            <i class="fas fa-exclamation-circle"></i> <?= $flashError ?>
        </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="glass-card flex justify-between items-center flex-wrap gap-3 mb-3" style="padding:1.2rem 1.5rem;">
        <div>
            <div style="font-size:.7rem;letter-spacing:.1em;text-transform:uppercase;font-weight:700;color:#94a3b8;">Student Management</div>
            <h4 class="mb-0 mt-1" style="font-weight:800;">Registration Inquiries</h4>
            <div class="text-xs text-slate-500 mt-1">Review and manage registration applications submitted from the website.</div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="rejected.php" style="padding:10px 18px;font-size:.85rem;border-radius:12px;text-decoration:none;border:1px solid #fecaca;background:#fef2f2;color:#b91c1c;font-weight:600;display:inline-flex;align-items:center;gap:6px;">
                <i class="fas fa-user-times"></i> Rejected Students (<?= (int)$stats['Rejected'] ?>)
            </a>
            <a href="inquiries.php" class="btn-primary-grad-sm" style="padding:10px 20px;font-size:.85rem;border-radius:12px;text-decoration:none;">
                <i class="fas fa-sync-alt mr-1"></i> Refresh
            </a>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-12 gap-3 mb-3">
        <div class="col-span-6 md:col-span-3">
            <div class="sc sc-3">
                <div class="sc-bar"></div>
                <div class="sc-title-row">
                    <div class="sc-icon"><i class="fas fa-clock"></i></div>
                    <span class="sc-label">Pending</span>
                </div>
                <div class="sc-value"><?= number_format($stats['Pending']) ?></div>
            </div>
        </div>
        <div class="col-span-6 md:col-span-3">
            <div class="sc sc-4">
                <div class="sc-bar"></div>
                <div class="sc-title-row">
                    <div class="sc-icon"><i class="fas fa-check-circle"></i></div>
                    <span class="sc-label">Accepted</span>
                </div>
                <div class="sc-value"><?= number_format($stats['Accepted']) ?></div>
            </div>
        </div>
        <div class="col-span-6 md:col-span-3">
            <div class="sc sc-1">
                <div class="sc-bar"></div>
                <div class="sc-title-row">
                    <div class="sc-icon"><i class="fas fa-times-circle"></i></div>
                    <span class="sc-label">Rejected</span>
                </div>
                <div class="sc-value"><?= number_format($stats['Rejected']) ?></div>
            </div>
        </div>
        <div class="col-span-6 md:col-span-3">
            <div class="sc sc-2">
                <div class="sc-bar"></div>
                <div class="sc-title-row">
                    <div class="sc-icon"><i class="fas fa-inbox"></i></div>
                    <span class="sc-label">Total</span>
                </div>
                <div class="sc-value"><?= number_format(array_sum($stats)) ?></div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="glass-card mb-3" style="padding:1.2rem 1.5rem;">
        <form method="GET" class="filter-form">
            <div class="grid grid-cols-12 gap-2 items-end">
                <div class="col-span-12 md:col-span-4">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Search</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Application no., name, email or mobile…" style="width:100%;">
                </div>
                <div class="col-span-6 md:col-span-2">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Status</label>
                    <select name="status" style="width:100%;">
                        <option value="all"     <?= $status === 'all'      ? 'selected' : '' ?>>All Status</option>
                        <option value="Pending"  <?= $status === 'Pending'  ? 'selected' : '' ?>>Pending</option>
                        <option value="Accepted" <?= $status === 'Accepted' ? 'selected' : '' ?>>Accepted</option>
                        <option value="Rejected" <?= $status === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                    </select>
                </div>
                <div class="col-span-6 md:col-span-2">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Course</label>
                    <select name="course_id" style="width:100%;">
                        <option value="0">All Courses</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-span-6 md:col-span-2">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Date</label>
                    <select name="date_range" style="width:100%;">
                        <option value="all"   <?= $dateRange === 'all'   ? 'selected' : '' ?>>All Time</option>
                        <option value="today" <?= $dateRange === 'today' ? 'selected' : '' ?>>Today</option>
                        <option value="week"  <?= $dateRange === 'week'  ? 'selected' : '' ?>>This Week</option>
                        <option value="month" <?= $dateRange === 'month' ? 'selected' : '' ?>>This Month</option>
                    </select>
                </div>
                <div class="col-span-6 md:col-span-1">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Per Page</label>
                    <select name="limit" style="width:100%;">
                        <?php foreach ([10, 25, 50, 100] as $l): ?>
                            <option value="<?= $l ?>" <?= $limit === $l ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-span-12 md:col-span-1 flex gap-2">
                    <button type="submit" class="btn-primary-grad-sm flex-1 md:flex-none justify-center" style="padding:9px 14px;border-radius:10px;" title="Filter"><i class="fas fa-search"></i> <span class="md:hidden">Filter</span></button>
                    <a href="inquiries.php" class="btn-primary-grad-sm flex-1 md:flex-none justify-center" style="padding:9px 14px;border-radius:10px;background:linear-gradient(135deg,#64748b,#94a3b8);text-decoration:none;" title="Reset"><i class="fas fa-times"></i> <span class="md:hidden">Reset</span></a>
                </div>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="glass-card glass-card-table" style="padding:0;overflow:hidden;">
        <div class="table-responsive-wrapper" style="overflow-x:auto;">
            <table class="inq-table" style="width:100%;border-collapse:collapse;">
                <thead>
                    <tr>
                        <th style="padding:14px 16px;">Application</th>
                        <th style="padding:14px 16px;">Student</th>
                        <th style="padding:14px 16px;">Contact</th>
                        <th style="padding:14px 16px;">Courses</th>
                        <th style="padding:14px 16px;">Submitted</th>
                        <th style="padding:14px 16px;">Status</th>
                        <th style="padding:14px 16px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($list['rows'])): ?>
                    <tr><td colspan="7">
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <div class="font-bold mb-1">No Registration Inquiries</div>
                            <div class="text-xs">There are currently no applications matching your search or filters.</div>
                        </div>
                    </td></tr>
                <?php else: foreach ($list['rows'] as $row):
                    $iid      = (int)$row['id'];
                    $appNo    = htmlspecialchars($row['application_no'] ?? '');
                    $name     = htmlspecialchars($row['full_name'] ?? 'N/A');
                    $email    = htmlspecialchars($row['email'] ?? '');
                    $mobile   = htmlspecialchars($row['mobile'] ?? '');
                    $rowStatus = $row['status'] ?? 'Pending';
                    $photo    = !empty($row['profile_photo']) ? resolveUploadUrl('students', (string)$row['profile_photo']) : '';
                    $initials = strtoupper(mb_substr($row['full_name'] ?? 'A', 0, 1));
                    $pillClass = $rowStatus === 'Accepted' ? 'pill-accepted' : ($rowStatus === 'Rejected' ? 'pill-rejected' : 'pill-pending');
                    $pillIcon  = $rowStatus === 'Accepted' ? 'fa-check-circle' : ($rowStatus === 'Rejected' ? 'fa-times-circle' : 'fa-clock');
                    $rowCourses = $row['courses'] ?? [];
                    $submittedDate = !empty($row['created_at']) ? date('d M Y', strtotime($row['created_at'])) : ($row['registration_date'] ?? 'N/A');
                    $coursesJson = htmlspecialchars(json_encode(array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $rowCourses)), ENT_QUOTES);
                ?>
                    <tr class="inq-row-card" style="border-bottom:1px solid #f1f5f9;">
                        <td class="inq-td-app" style="padding:12px 16px;">
                            <span class="card-field-label"><i class="fas fa-file-signature"></i> Application</span>
                            <div><code style="font-size:.75rem;background:#f3f4f6;padding:3px 7px;border-radius:6px;"><?= $appNo ?></code></div>
                            <?php if (!empty($row['centre_name'])): ?>
                                <div class="text-xs font-semibold text-sky-700 mt-1"><?= htmlspecialchars((string)$row['centre_name']) ?> (<?= htmlspecialchars((string)($row['centre_code'] ?? '')) ?>)</div>
                            <?php endif; ?>
                            <div class="mt-0.5"><span class="badge bg-slate-100 text-slate-700" style="font-size:.62rem;">Source: <?= htmlspecialchars(ucfirst((string)($row['registration_source'] ?? 'self'))) ?></span></div>
                        </td>
                        <td class="inq-td-student" style="padding:12px 16px;">
                            <div class="flex items-center gap-2">
                                <?php if ($photo): ?>
                                    <img src="<?= $photo ?>" alt="" class="inq-avatar" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">
                                <?php else: ?>
                                    <div class="inq-avatar"><?= htmlspecialchars($initials) ?></div>
                                <?php endif; ?>
                                <div>
                                    <div class="font-bold" style="font-size:.87rem;"><?= $name ?></div>
                                    <?php if ($email): ?><div class="text-xs text-slate-500"><?= $email ?></div><?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td class="inq-td-contact" style="padding:12px 16px;">
                            <span class="card-field-label"><i class="fas fa-phone-alt"></i> Contact</span>
                            <div class="text-xs font-semibold"><?= $mobile ?: '—' ?></div>
                        </td>
                        <td class="inq-td-courses" style="padding:12px 16px;max-width:200px;">
                            <span class="card-field-label"><i class="fas fa-graduation-cap"></i> Courses</span>
                            <div>
                            <?php if (empty($rowCourses)): ?>
                                <span class="text-xs text-slate-500">—</span>
                            <?php elseif (count($rowCourses) <= 2): ?>
                                <?php foreach ($rowCourses as $c): ?>
                                    <span class="course-chip"><?= htmlspecialchars($c['name']) ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <?php foreach (array_slice($rowCourses, 0, 2) as $c): ?>
                                    <span class="course-chip"><?= htmlspecialchars($c['name']) ?></span>
                                <?php endforeach; ?>
                                <span class="course-chip more-chip" onclick="showCoursesModal(<?= $coursesJson ?>)">+<?= count($rowCourses) - 2 ?> more</span>
                            <?php endif; ?>
                            </div>
                        </td>
                        <td class="inq-td-date" style="padding:12px 16px;">
                            <span class="card-field-label"><i class="fas fa-calendar-alt"></i> Submitted</span>
                            <div class="text-xs"><?= htmlspecialchars($submittedDate) ?></div>
                        </td>
                        <td class="inq-td-status" style="padding:12px 16px;">
                            <span class="status-pill <?= $pillClass ?>">
                                <i class="fas <?= $pillIcon ?> mr-1"></i><?= htmlspecialchars($rowStatus) ?>
                            </span>
                        </td>
                        <td class="inq-td-actions" style="padding:12px 16px;">
                            <div class="flex gap-1 flex-wrap">
                                <?php if ($rowStatus === 'Pending'): ?>
                                    <?php if ($canManage): ?>
                                        <button class="action-btn ab-accept btn-accept"
                                            data-row="<?= htmlspecialchars(json_encode([
                                                'id'     => $iid,
                                                'app_no' => $row['application_no'] ?? '',
                                                'name'   => $row['full_name'] ?? '',
                                                'email'  => $row['email'] ?? '',
                                                'mobile' => $row['mobile'] ?? '',
                                                'status' => $rowStatus,
                                                'courses'=> array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $rowCourses),
                                            ]), ENT_QUOTES) ?>" title="Accept">
                                            <i class="fas fa-check"></i> Accept
                                        </button>
                                        <button class="action-btn ab-reject btn-reject"
                                            data-id="<?= $iid ?>"
                                            data-name="<?= htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) ?>" title="Reject">
                                            <i class="fas fa-times"></i> Reject
                                        </button>
                                    <?php endif; ?>
                                <?php elseif ($rowStatus === 'Accepted'): ?>
                                    <a href="index.php?search=<?= urlencode($row['mobile'] ?? '') ?>" class="action-btn ab-stu" title="View Student">
                                        <i class="fas fa-user-graduate"></i> View Student
                                    </a>
                                <?php elseif ($rowStatus === 'Rejected'): ?>
                                    <?php if ($canManage): ?>
                                        <button class="action-btn ab-reopen btn-reopen"
                                            data-id="<?= $iid ?>"
                                            data-name="<?= htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) ?>" title="Reopen">
                                            <i class="fas fa-redo"></i> Reopen
                                        </button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($list['total'] > 0): ?>
        <div class="flex justify-between items-center flex-wrap gap-2 px-4 py-3" style="border-top:1px solid #f1f5f9;">
            <div class="text-xs text-slate-500">
                Showing <?= number_format(($page - 1) * $limit + 1) ?>&ndash;<?= number_format(min($page * $limit, $list['total'])) ?> of <?= number_format($list['total']) ?> applications
            </div>
            <div class="flex gap-1 flex-wrap">
                <?php $baseUrl = 'inquiries.php?search=' . urlencode($search) . '&status=' . urlencode($status) . '&course_id=' . $courseId . '&date_range=' . urlencode($dateRange) . '&limit=' . $limit; ?>
                <a href="<?= $baseUrl ?>&page=1" class="pg-btn <?= $page <= 1 ? 'disabled' : '' ?>"><i class="fas fa-angles-left"></i></a>
                <a href="<?= $baseUrl ?>&page=<?= max(1, $page - 1) ?>" class="pg-btn <?= $page <= 1 ? 'disabled' : '' ?>"><i class="fas fa-angle-left"></i></a>
                <?php
                    $start = max(1, $page - 2);
                    $end   = min($totalPages, $page + 2);
                    if ($start > 1) echo '<span class="pg-btn disabled">&hellip;</span>';
                    for ($i = $start; $i <= $end; $i++):
                ?>
                    <a href="<?= $baseUrl ?>&page=<?= $i ?>" class="pg-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                <?php endfor;
                    if ($end < $totalPages) echo '<span class="pg-btn disabled">&hellip;</span>';
                ?>
                <a href="<?= $baseUrl ?>&page=<?= min($totalPages, $page + 1) ?>" class="pg-btn <?= $page >= $totalPages ? 'disabled' : '' ?>"><i class="fas fa-angle-right"></i></a>
                <a href="<?= $baseUrl ?>&page=<?= $totalPages ?>" class="pg-btn <?= $page >= $totalPages ? 'disabled' : '' ?>"><i class="fas fa-angles-right"></i></a>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>

<!-- Accept Modal -->
<div class="inq-modal" id="acceptModal">
    <div class="inq-modal-box">
        <div style="text-align:center;margin-bottom:1.2rem;">
            <div style="width:52px;height:52px;background:rgba(16,185,129,.12);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
                <i class="fas fa-check-circle" style="font-size:1.3rem;color:#047857;"></i>
            </div>
            <h5 class="font-bold mb-1">Accept Student Registration</h5>
            <p class="text-slate-500 text-xs mb-0">This will create an official student record.</p>
        </div>
        <div style="background:#f8fafc;border-radius:12px;padding:1rem;margin-bottom:1.2rem;">
            <div class="modal-info-row"><span class="modal-info-label">Applicant</span><span class="modal-info-val" id="acc-name"></span></div>
            <div class="modal-info-row"><span class="modal-info-label">Application</span><span class="modal-info-val" id="acc-appno" style="color:#5b21b6;"></span></div>
            <div class="modal-info-row"><span class="modal-info-label">Mobile</span><span class="modal-info-val" id="acc-mobile"></span></div>
            <div class="modal-info-row" style="border-bottom:0;"><span class="modal-info-label">Courses</span><span class="modal-info-val" id="acc-courses"></span></div>
        </div>
        <div class="mb-3">
            <label style="display:block;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#002d54;margin-bottom:6px;">Registration No. (Optional)</label>
            <input type="text" id="acc-reg-no" placeholder="e.g. E-3864" style="width:100%;border:1px solid #e5e7eb;border-radius:10px;padding:9px 12px;font-size:.88rem;">
        </div>
        <div class="mb-3">
            <label style="display:block;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#002d54;margin-bottom:6px;">Enrollment No. (Optional)</label>
            <input type="text" id="acc-enroll-no" placeholder="e.g. ACE/2026/PY/61" style="width:100%;border:1px solid #e5e7eb;border-radius:10px;padding:9px 12px;font-size:.88rem;">
        </div>
        <div class="mb-3">
            <label for="acc-confirm-check" id="acc-confirm-box" style="display:flex;align-items:flex-start;gap:11px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:11px 13px;cursor:pointer;transition:all .2s ease;user-select:none;">
                <input type="checkbox" id="acc-confirm-check" style="margin-top:2px;width:17px;height:17px;accent-color:#0284c7;cursor:pointer;flex-shrink:0;">
                <div>
                    <div style="font-size:.83rem;font-weight:700;color:#1e293b;line-height:1.35;">I confirm and verify the applicant details &amp; enrollment</div>
                    <div style="font-size:.72rem;color:#64748b;margin-top:2px;">Acknowledge that this creates an official active student profile.</div>
                </div>
            </label>
        </div>
        <form id="acceptForm" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="action" value="accept">
            <input type="hidden" name="inquiry_id" id="acc-inquiry-id">
            <input type="hidden" name="registration_no" id="acc-reg-no-hidden">
            <input type="hidden" name="enrollment_no" id="acc-enroll-no-hidden">
            <input type="hidden" name="confirmed" id="acc-confirmed-hidden" value="0">
            <div class="flex gap-2 justify-center">
                <button type="button" onclick="closeModal('acceptModal')" style="padding:10px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" id="acc-submit-btn" style="padding:10px 22px;border-radius:10px;background:linear-gradient(135deg,#10b981,#059669);border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-check mr-1"></i> Accept &amp; Create Student
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reject Modal -->
<div class="inq-modal" id="rejectModal">
    <div class="inq-modal-box">
        <div style="text-align:center;margin-bottom:1.2rem;">
            <div style="width:52px;height:52px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
                <i class="fas fa-times-circle" style="font-size:1.3rem;color:#b91c1c;"></i>
            </div>
            <h5 class="font-bold mb-1">Reject Application</h5>
            <p class="text-slate-500 text-xs mb-0">Rejecting: <strong id="rej-name"></strong></p>
        </div>
        <div class="mb-3">
            <label style="display:block;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#002d54;margin-bottom:6px;">Reason (Optional)</label>
            <textarea id="rej-reason" rows="3" placeholder="Enter rejection reason…" style="width:100%;border:1px solid #e5e7eb;border-radius:10px;padding:9px 12px;font-size:.88rem;resize:vertical;"></textarea>
        </div>
        <form id="rejectForm" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="inquiry_id" id="rej-inquiry-id">
            <input type="hidden" name="reason" id="rej-reason-hidden">
            <div class="flex gap-2 justify-center">
                <button type="button" onclick="closeModal('rejectModal')" style="padding:10px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" id="rej-submit-btn" style="padding:10px 22px;border-radius:10px;background:linear-gradient(135deg,#ef4444,#b91c1c);border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-times mr-1"></i> Reject Application
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reopen Modal -->
<div class="inq-modal" id="reopenModal">
    <div class="inq-modal-box" style="max-width:400px;">
        <div style="text-align:center;margin-bottom:1.2rem;">
            <div style="width:52px;height:52px;background:rgba(245,158,11,.12);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
                <i class="fas fa-redo" style="font-size:1.3rem;color:#b45309;"></i>
            </div>
            <h5 class="font-bold mb-1">Reopen Inquiry</h5>
            <p class="text-slate-500 text-xs mb-0">Reopen rejected application for <strong id="reopen-name"></strong>?</p>
        </div>
        <form id="reopenForm" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="action" value="reopen">
            <input type="hidden" name="inquiry_id" id="reopen-inquiry-id">
            <div class="flex gap-2 justify-center">
                <button type="button" onclick="closeModal('reopenModal')" style="padding:10px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" style="padding:10px 22px;border-radius:10px;background:linear-gradient(135deg,#f59e0b,#d97706);border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-redo mr-1"></i> Reopen
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Courses Modal -->
<div class="inq-modal" id="coursesModal">
    <div class="inq-modal-box" style="max-width:360px;">
        <h5 class="font-bold mb-3">All Courses</h5>
        <div id="courses-modal-list"></div>
        <div class="text-center mt-3">
            <button type="button" onclick="closeModal('coursesModal')" style="padding:9px 22px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Close</button>
        </div>
    </div>
</div>

<script>
function closeModal(id) {
    document.getElementById(id).classList.remove('open');
}
document.querySelectorAll('.inq-modal').forEach(m => {
    m.addEventListener('click', function(e) { if (e.target === this) this.classList.remove('open'); });
});

document.addEventListener('click', function(e) {
    const acceptBtn = e.target.closest('.btn-accept');
    if (acceptBtn) { openAcceptModal(JSON.parse(acceptBtn.dataset.row)); return; }
    const rejectBtn = e.target.closest('.btn-reject');
    if (rejectBtn) { openRejectModal(rejectBtn.dataset.id, rejectBtn.dataset.name); return; }
    const reopenBtn = e.target.closest('.btn-reopen');
    if (reopenBtn) { openReopenModal(reopenBtn.dataset.id, reopenBtn.dataset.name); return; }
});

function openAcceptModal(row) {
    document.getElementById('acc-name').textContent      = row.name;
    document.getElementById('acc-appno').textContent     = row.app_no;
    document.getElementById('acc-mobile').textContent    = row.mobile || '—';
    document.getElementById('acc-inquiry-id').value      = row.id;
    document.getElementById('acc-reg-no').value          = '';
    document.getElementById('acc-enroll-no').value       = '';
    const confirmCheck = document.getElementById('acc-confirm-check');
    const confirmBox   = document.getElementById('acc-confirm-box');
    if (confirmCheck) confirmCheck.checked = false;
    if (confirmBox) {
        confirmBox.style.borderColor = '#e2e8f0';
        confirmBox.style.background  = '#f8fafc';
        confirmBox.style.boxShadow   = 'none';
    }
    const courseHtml = (row.courses || []).map(c =>
        '<span class="course-chip">' + escHtml(c.name) + '</span>'
    ).join(' ');
    document.getElementById('acc-courses').innerHTML = courseHtml || '—';
    document.getElementById('acceptModal').classList.add('open');
    setTimeout(() => {
        const enr = document.getElementById('acc-enroll-no');
        if (enr) enr.focus();
    }, 150);
}

const confirmCheckEl = document.getElementById('acc-confirm-check');
const confirmBoxEl   = document.getElementById('acc-confirm-box');
if (confirmCheckEl && confirmBoxEl) {
    confirmCheckEl.addEventListener('change', function() {
        if (this.checked) {
            confirmBoxEl.style.borderColor = '#c4b5fd';
            confirmBoxEl.style.background  = '#f5f3ff';
            confirmBoxEl.style.boxShadow   = '0 0 0 3px rgba(124,58,237,.08)';
        } else {
            confirmBoxEl.style.borderColor = '#e2e8f0';
            confirmBoxEl.style.background  = '#f8fafc';
            confirmBoxEl.style.boxShadow   = 'none';
        }
    });
}

['acc-reg-no', 'acc-enroll-no'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
        el.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const form = document.getElementById('acceptForm');
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    document.getElementById('acc-submit-btn').click();
                }
            }
        });
    }
});

document.getElementById('acceptForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const enrollInput = document.getElementById('acc-enroll-no');
    const enrollVal   = (enrollInput ? enrollInput.value : '').trim();

    const confirmCheck = document.getElementById('acc-confirm-check');
    const confirmBox   = document.getElementById('acc-confirm-box');
    if (confirmCheck && !confirmCheck.checked) {
        showToast('Please confirm and verify applicant details before proceeding.', 'error');
        if (confirmBox) {
            confirmBox.style.borderColor = '#ef4444';
            confirmBox.style.background  = '#fef2f2';
            confirmBox.style.boxShadow   = '0 0 0 3px rgba(239,68,68,.12)';
        }
        confirmCheck.focus();
        return;
    }

    const btn = document.getElementById('acc-submit-btn');
    document.getElementById('acc-reg-no-hidden').value = document.getElementById('acc-reg-no').value.trim();
    document.getElementById('acc-enroll-no-hidden').value = enrollVal;
    document.getElementById('acc-confirmed-hidden').value = '1';
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Accepting…';

    const fd = new FormData(this);
    fetch('inquiries.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        closeModal('acceptModal');
        if (res.success) {
            showToast('Registration accepted. Moving to All Students... Student ID: ' + (res.student_id || ''), 'success');
            setTimeout(() => { window.location.href = 'index.php?accepted_sid=' + encodeURIComponent(res.student_id || ''); }, 700);
        } else {
            showToast(res.message || 'Unable to accept registration.', 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-check mr-1"></i> Accept & Create Student';
        }
    })
    .catch(() => {
        closeModal('acceptModal');
        showToast('Unable to accept registration. Please try again.', 'error');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-check mr-1"></i> Accept & Create Student';
    });
});

function openRejectModal(id, name) {
    document.getElementById('rej-inquiry-id').value = id;
    document.getElementById('rej-name').textContent  = name;
    document.getElementById('rej-reason').value      = '';
    document.getElementById('rejectModal').classList.add('open');
}

document.getElementById('rejectForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const btn = document.getElementById('rej-submit-btn');
    document.getElementById('rej-reason-hidden').value = document.getElementById('rej-reason').value;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Rejecting…';

    const fd = new FormData(this);
    fetch('inquiries.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        closeModal('rejectModal');
        if (res.success) {
            showToast('Application rejected.', 'success');
            setTimeout(() => location.reload(), 1200);
        } else {
            showToast(res.message || 'Unable to reject application.', 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-times mr-1"></i> Reject Application';
        }
    })
    .catch(() => {
        closeModal('rejectModal');
        showToast('Unable to reject application. Please try again.', 'error');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-times mr-1"></i> Reject Application';
    });
});

function openReopenModal(id, name) {
    document.getElementById('reopen-inquiry-id').value  = id;
    document.getElementById('reopen-name').textContent  = name;
    document.getElementById('reopenModal').classList.add('open');
}

function showCoursesModal(courses) {
    const list = document.getElementById('courses-modal-list');
    list.innerHTML = (courses || []).map(c =>
        '<div style="padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:.88rem;font-weight:600;">' +
        '<i class="fas fa-chalkboard mr-2" style="color:#0284c7;"></i>' + escHtml(c.name) + '</div>'
    ).join('');
    document.getElementById('coursesModal').classList.add('open');
}

function escHtml(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function showToast(msg, type) {
    adminShowToast(type === 'success' ? 'success' : 'error', msg, 4000);
}
</script>
</body>
</html>
