<?php
$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 25);
$limit      = in_array($limitRaw, [10, 25, 50, 100], true) ? $limitRaw : 25;
$search     = trim((string)($_GET['search'] ?? ''));
$courseId   = (int)($_GET['course_id'] ?? 0);
$certStatus = trim((string)($_GET['cert_status'] ?? 'all'));

$list       = listCertifiedStudents(['search' => $search, 'course_id' => $courseId, 'cert_status' => $certStatus], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$courses    = getAllCourses();
$totalPages = $total > 0 ? (int)max(1, ceil($total / $limit)) : 1;
$csrf       = ensureCsrfToken();

$flashSuccess = '';
$flashError   = '';
if (!empty($_GET['revoked']))  $flashSuccess = 'Certificate revoked successfully.';
if (!empty($_GET['error']))    $flashError   = htmlspecialchars($_GET['error']);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .cert-table th { font-size:.7rem; letter-spacing:.08em; text-transform:uppercase; color:#002d54; background:#f0f5fa; font-weight:700; }
        .cert-table tr:last-child td { border-bottom:0; }
        .course-badge { display:inline-block; background:#f1f5f9; color:#374151; border-radius:999px; padding:3px 9px; font-size:.68rem; font-weight:600; margin:2px 2px 2px 0; }
        .status-pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.7rem; font-weight:700; }
        .pill-valid   { background:rgba(16,185,129,.12); color:#047857; }
        .pill-partial { background:rgba(245,158,11,.15); color:#b45309; }
        .pill-revoked { background:#fee2e2; color:#b91c1c; }
        .stu-avatar { width:36px; height:36px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#002d54,#0284c7); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:.8rem; flex-shrink:0; }
        .action-btn { display:inline-flex; align-items:center; gap:5px; padding:5px 10px; border-radius:8px; font-size:.75rem; font-weight:600; text-decoration:none; border:none; cursor:pointer; transition:all .2s; }
        .ab-view   { background:rgba(2,132,199,.1); color:#005a9c; }
        .ab-vcert  { background:rgba(6,182,212,.1); color:#0e7490; }
        .ab-verify { background:rgba(0,45,84,.1); color:#002d54; }
        .action-btn:hover { filter:brightness(.92); transform:translateY(-1px); }
        .empty-state { text-align:center; padding:48px 16px; color:#94a3b8; }
        .empty-state i { font-size:2.5rem; margin-bottom:12px; display:block; }
        .pg-btn { display:inline-flex; align-items:center; justify-content:center; min-width:36px; height:36px; padding:0 10px; border-radius:8px; font-size:.8rem; font-weight:600; text-decoration:none; border:1px solid #e5e7eb; color:#374151; background:#fff; transition:all .2s; }
        .pg-btn:hover, .pg-btn.active { background:linear-gradient(135deg,#002d54,#0284c7); color:#fff; border-color:transparent; }
        .pg-btn.disabled { opacity:.4; pointer-events:none; }
        .filter-form select, .filter-form input[type=text] { border:1px solid #e5e7eb; border-radius:10px; padding:9px 12px; font-size:.85rem; background:#fff; }
        .filter-form select:focus, .filter-form input:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }
        /* ── Course portal ── */
        .course-dropdown-btn { border:1px solid #e5e7eb; border-radius:8px; padding:5px 10px; font-size:.78rem; font-weight:600; background:#fff; cursor:pointer; display:inline-flex; align-items:center; gap:5px; transition:all .2s; white-space:nowrap; }
        .course-dropdown-btn:hover { border-color:#0284c7; color:#002d54; }
        #coursePortal { position:fixed; z-index:99999; background:#fff; border:1px solid #e5e7eb; border-radius:14px; min-width:min(300px, calc(100vw - 24px)); max-width:min(360px, calc(100vw - 24px)); box-shadow:0 12px 40px rgba(0,0,0,.15),0 2px 8px rgba(0,45,84,.08); display:none; overflow:hidden; }
        #coursePortal.open { display:block; animation:portalIn .15s cubic-bezier(.16,1,.3,1); }
        .cp-header { padding:10px 14px 9px; border-bottom:1px solid #f1f5f9; display:flex; align-items:center; justify-content:space-between; }
        .cp-header-title { font-size:.62rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:#002d54; }
        .cp-header-count { font-size:.65rem; font-weight:700; background:rgba(2,132,199,.1); color:#005a9c; border-radius:999px; padding:1px 8px; }
        .cp-row { display:grid; grid-template-columns:1fr auto auto; align-items:center; gap:10px; padding:10px 14px; border-bottom:1px solid #f8f9fa; transition:background .12s; }
        .cp-row:last-child { border-bottom:0; }
        .cp-row:hover { background:#f0f7ff; }
        .cp-course { font-size:.8rem; font-weight:700; color:#0f172a; }
        .cp-cert-id { font-size:.68rem; font-family:monospace; background:#f0fdf4; color:#166534; border-radius:5px; padding:2px 6px; white-space:nowrap; }
        .cp-status-ok  { font-size:.65rem; font-weight:700; background:rgba(16,185,129,.12); color:#047857; border-radius:999px; padding:2px 8px; white-space:nowrap; }
        .cp-status-rev { font-size:.65rem; font-weight:700; background:#fee2e2; color:#b91c1c; border-radius:999px; padding:2px 8px; white-space:nowrap; }
        .cp-date { font-size:.65rem; color:#94a3b8; white-space:nowrap; }
        .act-menu-btn { width:30px; height:30px; border-radius:8px; border:1px solid #e5e7eb; background:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:.9rem; color:#64748b; transition:all .2s; }
        .act-menu-btn:hover { background:#f3f4f6; border-color:#0284c7; color:#002d54; }
        #actionPortal { position:fixed; z-index:99999; background:#fff; border:1px solid #e5e7eb; border-radius:14px; min-width:190px; box-shadow:0 12px 40px rgba(0,0,0,.15),0 2px 8px rgba(0,45,84,.08); display:none; overflow:hidden; padding:6px; }
        #actionPortal.open { display:block; animation:portalIn .15s cubic-bezier(.16,1,.3,1); }
        .ap-item { display:flex; align-items:center; gap:9px; padding:8px 10px; border-radius:9px; font-size:.8rem; font-weight:600; cursor:pointer; text-decoration:none; transition:background .15s; color:#374151; border:none; background:none; width:100%; text-align:left; }
        .ap-item:hover { background:#f0f7ff; color:#002d54; }
        .ap-item.ap-vcert:hover { background:rgba(6,182,212,.08); color:#0e7490; }
        .ap-item.ap-verify:hover { background:rgba(2,132,199,.08); color:#005a9c; }
        .ap-item.ap-revoke:hover { background:#fef2f2; color:#b91c1c; }
        .ap-icon { width:26px; height:26px; border-radius:7px; display:flex; align-items:center; justify-content:center; font-size:.72rem; flex-shrink:0; }
        .ap-icon-view   { background:rgba(2,132,199,.1); color:#005a9c; }
        .ap-icon-vcert  { background:rgba(6,182,212,.1); color:#0e7490; }
        .ap-icon-verify { background:rgba(0,45,84,.1); color:#002d54; }
        .ap-icon-revoke { background:#fee2e2; color:#b91c1c; }
        .ap-divider { height:1px; background:#f1f5f9; margin:4px 0; }
        @keyframes portalIn { from{opacity:0;transform:translateY(-6px) scale(.97)} to{opacity:1;transform:translateY(0) scale(1)} }

        /* ══════════════════════════════════════════════════════════════
           Responsive Device Table -> Professional Cards Transformation
           ══════════════════════════════════════════════════════════════ */
        .card-field-label { display:none; }

        @media (max-width: 991.98px) {
            .glass-card-table {
                background:transparent !important;
                border:none !important;
                box-shadow:none !important;
                padding:0 !important;
            }
            .table-responsive-wrapper { overflow:visible !important; }
            .cert-table thead { display:none !important; }
            .cert-table { display:block !important; width:100% !important; border:none !important; }
            .cert-table tbody {
                display:flex !important;
                flex-direction:column !important;
                gap:16px !important;
                padding:4px 0 !important;
            }
            .cert-table tr.cert-row-card {
                display:grid !important;
                grid-template-columns:1fr 1fr !important;
                background:#ffffff !important;
                border:1px solid #e2e8f0 !important;
                border-radius:18px !important;
                padding:16px 18px !important;
                box-shadow:0 4px 18px rgba(0,45,84,.05) !important;
                position:relative !important;
                gap:10px !important;
                transition:all .2s ease !important;
            }
            .cert-table tr.cert-row-card:hover {
                box-shadow:0 8px 24px rgba(0,45,84,.09) !important;
                border-color:#cbd5e1 !important;
                transform:translateY(-2px);
            }
            .cert-table tr.cert-row-card > td {
                padding:0 !important;
                border:none !important;
                box-sizing:border-box !important;
            }
            .cert-td-profile {
                grid-column:1 / -1 !important;
                padding-right:48px !important;
            }
            .cert-td-actions {
                position:absolute !important;
                top:14px !important;
                right:14px !important;
                width:auto !important;
                z-index:3 !important;
            }
            .card-field-label {
                display:inline-flex !important;
                align-items:center !important;
                font-size:.65rem !important;
                font-weight:800 !important;
                color:#64748b !important;
                text-transform:uppercase !important;
                letter-spacing:.04em !important;
                margin-right:6px !important;
                flex-shrink:0 !important;
            }
            .cert-td-id, .cert-td-latest, .cert-td-date, .cert-td-status {
                display:flex !important;
                align-items:center !important;
                background:#f8fafc !important;
                border:1px solid #f1f5f9 !important;
                border-radius:10px !important;
                padding:8px 12px !important;
                min-height:38px !important;
            }
            .cert-td-id     { grid-column:1 / 2 !important; }
            .cert-td-latest { grid-column:2 / 3 !important; }
            .cert-td-date   { grid-column:1 / 2 !important; }
            .cert-td-status { grid-column:2 / 3 !important; }

            .cert-td-courses {
                grid-column:1 / -1 !important;
                display:flex !important;
                align-items:center !important;
                gap:8px !important;
                background:#f0f7ff !important;
                border:1px solid #bae6fd !important;
                border-radius:12px !important;
                padding:10px 14px !important;
                flex-wrap:wrap !important;
            }
            .cert-table tr.empty-row-card {
                display:block !important;
                background:#ffffff !important;
                border:1px solid #e2e8f0 !important;
                border-radius:18px !important;
            }
            .cert-table tr.empty-row-card > td {
                display:block !important;
                width:100% !important;
            }
        }
        @media (max-width: 575.98px) {
            .cert-table tr.cert-row-card {
                grid-template-columns:1fr !important;
                padding:14px !important;
            }
            .cert-td-id, .cert-td-latest, .cert-td-date, .cert-td-status {
                grid-column:1 / -1 !important;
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
        <div class="alert alert-success flex items-center gap-2 mb-3" style="border-radius:14px; border:1px solid #bbf7d0; background:#f0fdf4; color:#166534; font-weight:600;">
            <i class="fas fa-check-circle"></i> <?= $flashSuccess ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert flex items-center gap-2 mb-3" style="border-radius:14px; border:1px solid #fecaca; background:#fef2f2; color:#991b1b; font-weight:600;">
            <i class="fas fa-exclamation-circle"></i> <?= $flashError ?>
        </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="glass-card flex justify-between items-center flex-wrap gap-3 mb-3" style="padding:1.2rem 1.5rem;">
        <div>
            <div style="font-size:.7rem; letter-spacing:.1em; text-transform:uppercase; font-weight:700; color:#94a3b8;">Student Management</div>
            <h4 class="mb-0 mt-1" style="font-weight:800;">Certified Students</h4>
            <div class="text-xs text-slate-500 mt-1"><?= number_format($total) ?> certificate<?= $total !== 1 ? 's' : '' ?> issued</div>
        </div>
        <a href="<?= e(adminUrl('students/index.php')) ?>" style="padding:9px 16px; border-radius:10px; background:#f3f4f6; color:#374151; text-decoration:none; font-weight:600; font-size:.85rem;">
            <i class="fas fa-users mr-1"></i> All Students
        </a>
    </div>

    <!-- Filters -->
    <div class="glass-card mb-3" style="padding:1.2rem 1.5rem;">
        <form method="GET" class="filter-form">
            <div class="grid grid-cols-12 gap-2 items-end">
                <div class="col-span-12 md:col-span-4">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Search</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Name, Student ID, Certificate ID…" style="width:100%;">
                </div>
                <div class="col-span-6 md:col-span-2">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Cert Status</label>
                    <select name="cert_status" style="width:100%;">
                        <option value="all" <?= $certStatus === 'all' ? 'selected' : '' ?>>All</option>
                        <option value="valid" <?= $certStatus === 'valid' ? 'selected' : '' ?>>Valid</option>
                        <option value="revoked" <?= $certStatus === 'revoked' ? 'selected' : '' ?>>Revoked</option>
                    </select>
                </div>
                <div class="col-span-6 md:col-span-3">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Course</label>
                    <select name="course_id" style="width:100%;">
                        <option value="0">All Courses</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-span-6 md:col-span-2">
                    <label class="text-xs font-bold text-slate-500 block mb-1">Per Page</label>
                    <select name="limit" style="width:100%;">
                        <?php foreach ([10, 25, 50, 100] as $l): ?>
                            <option value="<?= $l ?>" <?= $limit === $l ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-span-12 md:col-span-1 flex gap-2">
                    <button type="submit" class="btn-primary-grad-sm flex-1 md:flex-none justify-center" style="padding:9px 14px; border-radius:10px;" title="Filter">
                        <i class="fas fa-search"></i> <span class="md:hidden">Filter</span>
                    </button>
                    <a href="index.php" class="btn-primary-grad-sm flex-1 md:flex-none justify-center" style="padding:9px 14px; border-radius:10px; background:linear-gradient(135deg,#64748b,#94a3b8); text-decoration:none;" title="Reset">
                        <i class="fas fa-times"></i> <span class="md:hidden">Reset</span>
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="glass-card glass-card-table" style="padding:0; overflow:hidden;">
        <div class="table-responsive-wrapper" style="overflow-x:auto;">
            <table class="cert-table" style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr>
                        <th style="padding:14px 16px;">Student</th>
                        <th style="padding:14px 16px;">Student ID</th>
                        <th style="padding:14px 16px;">Certificates / Courses</th>
                        <th style="padding:14px 16px;">Latest Cert ID</th>
                        <th style="padding:14px 16px;">Issue Date</th>
                        <th style="padding:14px 16px;">Status</th>
                        <th style="padding:14px 16px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr class="empty-row-card">
                        <td colspan="7">
                            <div class="empty-state">
                                <i class="fas fa-certificate"></i>
                                <div class="font-bold mb-1">No certified students found</div>
                                <div class="text-xs">Try changing your search or filters.</div>
                            </div>
                        </td>
                    </tr>
                <?php else: foreach ($rows as $row):
                    $certs    = $row['certs'];
                    $latest   = $certs[count($certs) - 1];
                    $isValid  = strtolower((string)($latest['status'] ?? '')) === 'valid';
                    $allValid = !empty($certs) && count(array_filter($certs, fn($c) => strtolower($c['status']) === 'valid')) === count($certs);
                    $anyValid = !empty(array_filter($certs, fn($c) => strtolower($c['status']) === 'valid'));
                    $photo    = !empty($row['profile_photo']) ? resolveUploadUrl('students', (string)$row['profile_photo']) : '';
                    $initials = strtoupper(mb_substr($row['full_name'] ?? 'S', 0, 1));
                    $stuUrl   = adminUrl('students/view.php?id=' . (int)$row['student_db_id']);
                    // pill based on all certs
                    $pillClass = $allValid ? 'pill-valid' : ($anyValid ? 'pill-partial' : 'pill-revoked');
                    $pillLabel = $allValid ? '<i class="fas fa-check-circle mr-1"></i>Valid' : ($anyValid ? '<i class="fas fa-adjust mr-1"></i>Mixed' : '<i class="fas fa-ban mr-1"></i>Revoked');
                ?>
                    <tr class="cert-row-card" style="border-bottom:1px solid #f1f5f9;">
                        <!-- Student -->
                        <td class="cert-td-profile" style="padding:12px 16px;">
                            <div class="flex items-center gap-2">
                                <?php if ($photo): ?>
                                    <img src="<?= $photo ?>" alt="" class="stu-avatar" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">
                                <?php else: ?>
                                    <div class="stu-avatar"><?= htmlspecialchars($initials) ?></div>
                                <?php endif; ?>
                                <div>
                                    <div class="font-bold" style="font-size:.88rem;"><?= htmlspecialchars($row['full_name'] ?? '') ?></div>
                                    <div class="text-xs text-slate-500"><?= htmlspecialchars($row['email'] ?? '') ?></div>
                                </div>
                            </div>
                        </td>
                        <!-- Student ID -->
                        <td class="cert-td-id" style="padding:12px 16px;">
                            <span class="card-field-label"><i class="fas fa-id-card"></i> ID:</span>
                            <code style="font-size:.78rem;background:#f3f4f6;padding:3px 7px;border-radius:6px;"><?= htmlspecialchars($row['student_code'] ?? '') ?></code>
                        </td>
                        <!-- Certificates / Courses -->
                        <td class="cert-td-courses" style="padding:12px 16px;">
                            <span class="card-field-label"><i class="fas fa-graduation-cap"></i> Courses:</span>
                            <?php if (count($certs) === 1): ?>
                                <span class="course-badge"><?= htmlspecialchars($certs[0]['course_name'] ?: '—') ?></span>
                            <?php else:
                                $nValid = count(array_filter($certs, fn($c) => strtolower($c['status']) === 'valid'));
                                $certsJson = htmlspecialchars(json_encode(array_map(fn($c) => [
                                    'course'  => $c['course_name'] ?: '—',
                                    'cert_id' => $c['certificate_id'],
                                    'date'    => $c['issue_date'],
                                    'status'  => strtolower($c['status'] ?? ''),
                                ], $certs)), ENT_QUOTES);
                            ?>
                                <button type="button" class="course-dropdown-btn"
                                    data-certs="<?= $certsJson ?>"
                                    data-label="<?= htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) ?>"
                                    onclick="openCoursePortal(this)">
                                    <i class="fas fa-certificate"></i>
                                    <?= count($certs) ?> Certs
                                    <?php if ($nValid > 0): ?>
                                        <span style="background:rgba(16,185,129,.15);color:#047857;border-radius:999px;padding:1px 6px;font-size:.65rem;"><?= $nValid ?>&check;</span>
                                    <?php endif; ?>
                                    <i class="fas fa-chevron-down" style="font-size:.6rem;"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                        <!-- Latest Cert ID -->
                        <td class="cert-td-latest" style="padding:12px 16px;">
                            <span class="card-field-label"><i class="fas fa-hashtag"></i> Cert ID:</span>
                            <code style="font-size:.75rem;background:#f0fdf4;color:#166534;padding:3px 7px;border-radius:6px;"><?= htmlspecialchars($latest['certificate_id'] ?? '') ?></code>
                        </td>
                        <!-- Issue Date -->
                        <td class="cert-td-date" style="padding:12px 16px;">
                            <span class="card-field-label"><i class="fas fa-calendar-alt"></i> Issued:</span>
                            <div class="text-xs"><?= htmlspecialchars($latest['issue_date'] ?? '') ?></div>
                        </td>
                        <!-- Status -->
                        <td class="cert-td-status" style="padding:12px 16px;">
                            <span class="card-field-label"><i class="fas fa-shield-alt"></i> Status:</span>
                            <span class="status-pill <?= $pillClass ?>"><?= $pillLabel ?></span>
                        </td>
                        <!-- Actions -->
                        <td class="cert-td-actions" style="padding:12px 16px;">
                            <?php
                                $certUrl = 'view.php?certificate_id=' . urlencode($latest['certificate_id'] ?? '');
                                $actJson = htmlspecialchars(json_encode([
                                    'stuUrl'  => $stuUrl,
                                    'certUrl' => $certUrl,
                                ]), ENT_QUOTES);
                            ?>
                            <button class="act-menu-btn" data-actions="<?= $actJson ?>" onclick="openActionPortal(this)" title="Actions">
                                <i class="fas fa-ellipsis-vertical"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($total > 0): ?>
        <div class="flex justify-between items-center flex-wrap gap-2 px-4 py-3" style="border-top:1px solid #f1f5f9;">
            <div class="text-xs text-slate-500">
                Showing <?= number_format(($page - 1) * $limit + 1) ?>–<?= number_format(min($page * $limit, $total)) ?> of <?= number_format($total) ?> certificates
            </div>
            <div class="flex gap-1 flex-wrap">
                <?php
                $baseUrl = 'index.php?search=' . urlencode($search) . '&cert_status=' . urlencode($certStatus) . '&course_id=' . $courseId . '&limit=' . $limit;
                ?>
                <a href="<?= $baseUrl ?>&page=1" class="pg-btn <?= $page <= 1 ? 'disabled' : '' ?>"><i class="fas fa-angles-left"></i></a>
                <a href="<?= $baseUrl ?>&page=<?= max(1, $page - 1) ?>" class="pg-btn <?= $page <= 1 ? 'disabled' : '' ?>"><i class="fas fa-angle-left"></i></a>
                <?php
                $start = max(1, $page - 2);
                $end   = min($totalPages, $page + 2);
                if ($start > 1) echo '<span class="pg-btn disabled">…</span>';
                for ($i = $start; $i <= $end; $i++):
                ?>
                    <a href="<?= $baseUrl ?>&page=<?= $i ?>" class="pg-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                <?php endfor;
                if ($end < $totalPages) echo '<span class="pg-btn disabled">…</span>';
                ?>
                <a href="<?= $baseUrl ?>&page=<?= min($totalPages, $page + 1) ?>" class="pg-btn <?= $page >= $totalPages ? 'disabled' : '' ?>"><i class="fas fa-angle-right"></i></a>
                <a href="<?= $baseUrl ?>&page=<?= $totalPages ?>" class="pg-btn <?= $page >= $totalPages ? 'disabled' : '' ?>"><i class="fas fa-angles-right"></i></a>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>

<!-- Course Portal -->
<div id="coursePortal">
    <div class="cp-header">
        <span class="cp-header-title" id="cpTitle">Certificates</span>
        <span class="cp-header-count" id="cpCount"></span>
    </div>
    <div id="cpItems"></div>
</div>

<!-- Action Portal -->
<div id="actionPortal">
    <div id="actionPortalItems"></div>
</div>

<script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
<script>
let _courseBtn = null, _actionBtn = null;

function positionPortal(portal, trigger) {
    adminPositionPortal(portal, trigger);
}

function closeAllPortals() {
    adminCloseAllPortals(['coursePortal', 'actionPortal']);
    _courseBtn = null;
    _actionBtn = null;
}

// ── Course Portal ──────────────────────────────────────────────────────────
function openCoursePortal(btn) {
    const portal = document.getElementById('coursePortal');
    if (_courseBtn === btn && portal.classList.contains('open')) { closeAllPortals(); return; }
    closeAllPortals();
    _courseBtn = btn;

    const certs = JSON.parse(btn.dataset.certs);
    const label = btn.dataset.label || 'Certificates';

    document.getElementById('cpTitle').textContent  = label;
    document.getElementById('cpCount').textContent  = certs.length + ' cert' + (certs.length !== 1 ? 's' : '');

    const cpItems = document.getElementById('cpItems');
    cpItems.textContent = '';
    certs.forEach(c => {
        const isValid = c.status === 'valid';
        const row = document.createElement('div');
        row.className = 'cp-row';

        const left = document.createElement('div');
        const cTitle = document.createElement('div');
        cTitle.className = 'cp-course';
        cTitle.textContent = c.course || '—';
        const cDate = document.createElement('div');
        cDate.className = 'cp-date';
        cDate.textContent = c.date || '—';
        left.append(cTitle, cDate);

        const codeEl = document.createElement('code');
        codeEl.className = 'cp-cert-id';
        codeEl.textContent = c.cert_id || '';

        const statusSpan = document.createElement('span');
        statusSpan.className = isValid ? 'cp-status-ok' : 'cp-status-rev';
        const statusIcon = document.createElement('i');
        statusIcon.className = isValid ? 'fas fa-check-circle' : 'fas fa-ban';
        statusSpan.append(statusIcon, document.createTextNode(isValid ? ' Valid' : ' Revoked'));

        row.append(left, codeEl, statusSpan);
        cpItems.appendChild(row);
    });

    portal.classList.add('open');
    positionPortal(portal, btn);
}

// ── Action Portal ──────────────────────────────────────────────────────────
function openActionPortal(btn) {
    const portal = document.getElementById('actionPortal');
    if (_actionBtn === btn && portal.classList.contains('open')) { closeAllPortals(); return; }
    closeAllPortals();
    _actionBtn = btn;

    const a = JSON.parse(btn.dataset.actions);
    const itemsEl = document.getElementById('actionPortalItems');
    itemsEl.textContent = '';

    const makeLink = (href, cls, iconWrapCls, iconCls, label) => {
        const link = document.createElement('a');
        link.href = href;
        link.className = cls;
        const wrap = document.createElement('span');
        wrap.className = iconWrapCls;
        const ico = document.createElement('i');
        ico.className = iconCls;
        wrap.appendChild(ico);
        link.append(wrap, document.createTextNode(' ' + label));
        return link;
    };

    const divider = document.createElement('div');
    divider.className = 'ap-divider';
    itemsEl.append(
        makeLink(a.stuUrl, 'ap-item', 'ap-icon ap-icon-view', 'fas fa-user', 'View Student'),
        divider,
        makeLink(a.certUrl, 'ap-item ap-vcert', 'ap-icon ap-icon-vcert', 'fas fa-file-certificate', 'View Certificate')
    );

    portal.classList.add('open');
    positionPortal(portal, btn);
}

// ── Close on outside click / scroll ───────────────────────────────────────
document.addEventListener('click', e => {
    if (!e.target.closest('#coursePortal') && !e.target.closest('.course-dropdown-btn') &&
        !e.target.closest('#actionPortal')  && !e.target.closest('.act-menu-btn')) {
        closeAllPortals();
    }
});
window.addEventListener('scroll', closeAllPortals, true);
</script>
</html>
