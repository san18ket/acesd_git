<?php
$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

$id      = (int)($_GET['id'] ?? 0);
$student = $id ? getStudentById($id) : null;
if (!$student) { header('Location: index.php'); exit; }

$courseCertStatus = getStudentCoursesCertStatus($id);
$overallStatus    = $student['status'] ?? 'Not Certified';
$isCertified      = $overallStatus === 'Certified';
$isPartial        = $overallStatus === 'Partially Certified';

$totalCourses   = count($courseCertStatus);
$certifiedCount = count(array_filter($courseCertStatus, fn($c) => $c['is_certified']));
$pendingCount   = $totalCourses - $certifiedCount;
$progressPct    = $totalCourses > 0 ? round(($certifiedCount / $totalCourses) * 100) : 0;

$statusColor = $isCertified ? '#10b981' : ($isPartial ? '#f59e0b' : '#94a3b8');
$statusBg    = $isCertified ? 'rgba(16,185,129,.12)' : ($isPartial ? 'rgba(245,158,11,.12)' : 'rgba(148,163,184,.12)');

$photo    = !empty($student['profile_photo']) ? resolveUploadUrl('students', (string)$student['profile_photo']) : '';
$initials = strtoupper(mb_substr($student['full_name'] ?? 'S', 0, 1));
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        /* ── Page bg ── */
        .main-content { background: #f4f5f7; }

        /* ── Header bar ── */
        .vp-header {
            background: linear-gradient(135deg, #002d54 0%, #005a9c 100%);
            padding: 28px 32px 28px;
            display: flex; align-items: center; justify-content: space-between;
            gap: 16px; flex-wrap: wrap;
            margin-bottom: 24px;
            border-radius: 10px;
        }
        .vp-header-left { display: flex; align-items: center; gap: 16px; }
        .vp-avatar {
            width: 52px; height: 52px; border-radius: 50%;
            object-fit: cover;
            border: 2px solid rgba(255,255,255,.3);
            flex-shrink: 0;
        }
        .vp-avatar-initials {
            width: 52px; height: 52px; border-radius: 50%;
            background: rgba(255,255,255,.2);
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 1.3rem; font-weight: 800;
            border: 2px solid rgba(255,255,255,.3);
            flex-shrink: 0;
        }
        .vp-header-name {
            font-size: 1.45rem; font-weight: 800; color: #fff;
            letter-spacing: -.02em; line-height: 1.2;
        }
        .vp-header-meta {
            display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
            margin-top: 4px;
        }
        .vp-header-meta span {
            display: inline-flex; align-items: center; gap: 5px;
            font-size: .75rem; color: rgba(255,255,255,.65);
        }
        .vp-header-meta i { font-size: .65rem; }
        .vp-back-btn {
            display: inline-flex; align-items: center; gap: 7px;
            padding: 8px 18px; border-radius: 10px;
            background: rgba(255,255,255,.15);
            border: 1px solid rgba(255,255,255,.25);
            color: #fff; font-size: .8rem; font-weight: 700;
            text-decoration: none; white-space: nowrap;
            transition: background .2s;
        }
        .vp-back-btn:hover { background: rgba(255,255,255,.25); color: #fff; }

        /* ── Section card ── */
        .vp-card {
            background: #fff;
            border-radius: 14px;
            margin-bottom: 18px;
            overflow: hidden;
            box-shadow: 0 1px 4px rgba(0,0,0,.06);
        }
        .vp-card-head {
            display: flex; align-items: center; justify-content: space-between;
            padding: 18px 24px;
            border-bottom: 1px solid #f1f5f9;
        }
        .vp-card-head-left { display: flex; align-items: center; gap: 14px; }
        .vp-card-icon {
            width: 40px; height: 40px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: .95rem; color: #fff; flex-shrink: 0;
        }
        .vp-card-title {
            font-size: 1rem; font-weight: 800; color: #111827;
            letter-spacing: -.01em;
        }
        .vp-card-badge {
            font-size: .72rem; font-weight: 700;
            padding: 3px 12px; border-radius: 999px;
            background: #f3f4f6; color: #6b7280;
        }

        /* ── Field rows ── */
        .vp-fields { padding: 0 24px; }
        .vp-field-row {
            display: flex; align-items: center;
            padding: 13px 0;
            border-bottom: 1px solid #f8fafc;
            gap: 12px;
        }
        .vp-field-row:last-child { border-bottom: none; }
        .vp-field-icon-sm {
            width: 28px; height: 28px; border-radius: 7px;
            display: flex; align-items: center; justify-content: center;
            font-size: .68rem; flex-shrink: 0;
        }
        .vp-field-label {
            font-size: .8rem; color: #6b7280; font-weight: 500;
            min-width: 140px; flex-shrink: 0;
        }
        .vp-field-value {
            font-size: .85rem; font-weight: 700; color: #111827;
            flex: 1; text-align: right;
        }
        .vp-field-value.muted { color: #9ca3af; font-weight: 500; }

        /* ── Field rows in 2-col grid ── */
        .vp-fields-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
            padding: 0 24px;
        }
        .vp-fields-grid .vp-field-row {
            padding: 13px 12px;
            border-bottom: 1px solid #f8fafc;
            border-right: 1px solid #f8fafc;
        }
        .vp-fields-grid .vp-field-row:nth-child(2n) { border-right: none; }
        .vp-fields-grid .vp-field-row:nth-last-child(-n+2) { border-bottom: none; }

        /* ── Progress bar ── */
        .vp-prog-wrap { padding: 20px 24px; }
        .vp-prog-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .vp-prog-label { font-size: .8rem; color: #6b7280; font-weight: 500; }
        .vp-prog-pct { font-size: .9rem; font-weight: 800; color: #0284c7; }
        .vp-prog-track {
            height: 7px; background: #f1f5f9; border-radius: 999px; overflow: hidden;
            margin-bottom: 18px;
        }
        .vp-prog-fill {
            height: 100%; border-radius: 999px;
            background: linear-gradient(90deg, #002d54, #0284c7);
            transition: width .6s cubic-bezier(.16,1,.3,1);
        }
        .vp-stat-pills { display: flex; gap: 10px; flex-wrap: wrap; }
        .vp-stat-pill {
            flex: 1; min-width: 90px;
            display: flex; flex-direction: column; align-items: center;
            padding: 12px 10px; border-radius: 12px;
            border: 1px solid transparent;
        }
        .vp-stat-pill-val { font-size: 1.3rem; font-weight: 800; line-height: 1; }
        .vp-stat-pill-lbl { font-size: .65rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #9ca3af; margin-top: 4px; }

        /* ── Course rows ── */
        .vp-course-list { padding: 0 24px; }
        .vp-course-row {
            display: flex; align-items: center; gap: 14px;
            padding: 14px 0;
            border-bottom: 1px solid #f8fafc;
        }
        .vp-course-row:last-child { border-bottom: none; }
        .vp-course-icon {
            width: 38px; height: 38px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: .85rem; flex-shrink: 0;
        }
        .vp-course-icon.cert { background: linear-gradient(135deg,#10b981,#059669); color: #fff; box-shadow: 0 3px 10px rgba(16,185,129,.25); }
        .vp-course-icon.pend { background: rgba(2,132,199,.1); color: #0284c7; }
        .vp-course-name { font-size: .88rem; font-weight: 700; color: #111827; flex: 1; }
        .vp-course-chips { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 3px; }
        .vp-chip {
            display: inline-flex; align-items: center; gap: 4px;
            font-size: .62rem; font-weight: 600;
            padding: 2px 8px; border-radius: 6px;
        }
        .vp-chip.green { background: rgba(16,185,129,.1); color: #047857; }
        .vp-chip.purple { background: rgba(2,132,199,.1); color: #0369a1; }
        .vp-chip.amber { background: rgba(245,158,11,.1); color: #b45309; }
        .vp-course-action {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 5px 13px; border-radius: 8px;
            font-size: .72rem; font-weight: 700;
            text-decoration: none; border: none; cursor: pointer;
            transition: all .2s; white-space: nowrap; flex-shrink: 0;
        }
        .ca-view   { background: rgba(16,185,129,.1); color: #047857; }
        .ca-view:hover { background: rgba(16,185,129,.2); color: #047857; }
        .ca-certify { background: rgba(124,58,237,.1); color: #5b21b6; }
        .ca-certify:hover { background: rgba(124,58,237,.2); color: #5b21b6; }

        /* ── Address box ── */
        .vp-address-box {
            margin: 0 24px 18px;
            background: #f8fafc;
            border: 1px solid #e9edf2;
            border-radius: 10px;
            padding: 14px 16px;
        }
        .vp-address-label {
            font-size: .68rem; font-weight: 800; letter-spacing: .07em;
            text-transform: uppercase; color: #9ca3af;
            margin-bottom: 8px;
            display: flex; align-items: center; gap: 6px;
        }
        .vp-address-label i { color: #b91c1c; font-size: .65rem; }
        .vp-address-text {
            font-size: .85rem; font-weight: 600; color: #111827;
            line-height: 1.6;
        }

        /* ── Empty ── */
        .vp-empty { text-align: center; padding: 36px 16px; color: #9ca3af; }
        .vp-empty i { font-size: 1.8rem; margin-bottom: 8px; display: block; }

        @media (max-width: 768px) {
            .vp-header { padding: 20px 18px; }
            .vp-header-name { font-size: 1.15rem; }
            .vp-fields-grid { grid-template-columns: 1fr; }
            .vp-fields-grid .vp-field-row { border-right: none; }
            .vp-fields-grid .vp-field-row:nth-last-child(-n+2) { border-bottom: 1px solid #f8fafc; }
            .vp-fields-grid .vp-field-row:last-child { border-bottom: none; }
            .vp-field-label { min-width: 110px; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <!-- ── Purple Header Bar ── -->
    <div class="vp-header">
        <div class="vp-header-left">
            <?php if ($photo): ?>
                <img src="<?= $photo ?>" alt="" class="vp-avatar">
            <?php else: ?>
                <div class="vp-avatar-initials"><?= htmlspecialchars($initials) ?></div>
            <?php endif; ?>
            <div>
                <div class="vp-header-name"><?= htmlspecialchars($student['full_name'] ?? 'N/A') ?></div>
                <div class="vp-header-meta">
                    <?php if (!empty($student['student_id'])): ?>
                        <span><i class="fas fa-id-card"></i> <?= htmlspecialchars($student['student_id']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($student['email'])): ?>
                        <span><i class="fas fa-envelope"></i> <?= htmlspecialchars($student['email']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($student['mobile'])): ?>
                        <span><i class="fas fa-phone"></i> <?= htmlspecialchars($student['mobile']) ?></span>
                    <?php endif; ?>
                    <span style="background:<?= $statusBg ?>;color:<?= $statusColor ?>;padding:2px 10px;border-radius:999px;font-weight:800;font-size:.68rem;letter-spacing:.05em;text-transform:uppercase;">
                        <?= htmlspecialchars($overallStatus) ?>
                    </span>
                </div>
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <?php if (userCanAccess('students_manage')): ?>
                <a href="edit.php?id=<?= $id ?>" class="vp-back-btn" style="background:rgba(255,255,255,.22);border-color:rgba(255,255,255,.3);">
                    <i class="fas fa-pen"></i> Edit
                </a>
            <?php endif; ?>
            <a href="index.php" class="vp-back-btn">
                <i class="fas fa-arrow-left"></i> Back to Students
            </a>
        </div>
    </div>

    <div style="padding: 0 24px 24px;">

    <!-- ── Section 1: Personal Information ── -->
    <div class="vp-card">
        <div class="vp-card-head">
            <div class="vp-card-head-left">
                <div class="vp-card-icon" style="background:linear-gradient(135deg,#002d54,#0284c7);">
                    <i class="fas fa-user"></i>
                </div>
                <div class="vp-card-title">Personal Information</div>
            </div>
            <?php if (!empty($student['student_id'])): ?>
                <div class="vp-card-badge">ID: #<?= htmlspecialchars($student['student_id']) ?></div>
            <?php endif; ?>
        </div>
        <div class="vp-fields-grid">
            <?php
            $pf = [
                ['fa-user',          'rgba(2,132,199,.1)',   '#0284c7', 'Full Name',       $student['full_name']        ?? ''],
                ['fa-envelope',      'rgba(59,130,246,.1)',  '#2563eb', 'Email Address',   $student['email']            ?? ''],
                ['fa-phone',         'rgba(16,185,129,.1)',  '#047857', 'Mobile Number',   $student['mobile']           ?? ''],
                ['fa-id-badge',      'rgba(2,132,199,.1)',   '#0284c7', 'Registration No.', $student['registration_no'] ?? ''],
                ['fa-hashtag',       'rgba(6,182,212,.1)',   '#0e7490', 'Enrollment No.',  $student['enrollment_no']    ?? ''],
                ['fa-venus-mars',    'rgba(236,72,153,.1)',  '#be185d', 'Gender',          $student['gender']           ?? ''],
                ['fa-cake-candles',  'rgba(245,158,11,.1)',  '#b45309', 'Date of Birth',   $student['date_of_birth']    ?? ''],
                ['fa-calendar-plus', 'rgba(16,185,129,.1)',  '#047857', 'Registered On',   $student['registration_date']?? ''],
            ];
            if (!empty($student['batch']) && $student['batch'] !== 'none' && $student['batch'] !== '"none"') {
                $pf[] = ['fa-layer-group', 'rgba(2,132,199,.1)', '#0284c7', 'Batch', (string)$student['batch']];
            }
            if (!empty($student['CID'])) {
                $pf[] = ['fa-barcode', 'rgba(6,182,212,.1)', '#0e7490', 'CID', (string)$student['CID']];
            }
            if (!empty($student['school_name']) && $student['school_name'] !== '-') {
                $pf[] = ['fa-school', 'rgba(59,130,246,.1)', '#2563eb', 'School / College', (string)$student['school_name']];
            }
            if (!empty($student['city']) || !empty($student['state'])) {
                $locParts = array_filter([trim((string)($student['city'] ?? '')), trim((string)($student['state'] ?? ''))]);
                if (!empty($locParts)) {
                    $pf[] = ['fa-location-dot', 'rgba(16,185,129,.1)', '#047857', 'City / State', implode(', ', $locParts)];
                }
            }
            if (!empty($student['date_of_joining'])) {
                $pf[] = ['fa-calendar-check', 'rgba(245,158,11,.1)', '#b45309', 'Date of Joining', (string)$student['date_of_joining']];
            }
            foreach ($pf as [$icon, $ibg, $ifg, $label, $val]):
            ?>
            <div class="vp-field-row">
                <div class="vp-field-icon-sm" style="background:<?= $ibg ?>;color:<?= $ifg ?>;"><i class="fas <?= $icon ?>"></i></div>
                <div class="vp-field-label"><?= $label ?></div>
                <div class="vp-field-value <?= $val === '' ? 'muted' : '' ?>"><?= $val !== '' ? htmlspecialchars($val) : '—' ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── Section 2: Contact & Address ── -->
    <div class="vp-card">
        <div class="vp-card-head">
            <div class="vp-card-head-left">
                <div class="vp-card-icon" style="background:linear-gradient(135deg,#f97316,#f59e0b);">
                    <i class="fas fa-address-book"></i>
                </div>
                <div class="vp-card-title">Contact Information</div>
            </div>
        </div>
        <div class="vp-fields-grid">
            <?php
            $cf = [
                ['fa-envelope', 'rgba(59,130,246,.1)', '#2563eb', 'Email', $student['email']  ?? ''],
                ['fa-phone',    'rgba(16,185,129,.1)', '#047857', 'Phone', $student['mobile'] ?? ''],
            ];
            foreach ($cf as [$icon, $ibg, $ifg, $label, $val]):
            ?>
            <div class="vp-field-row">
                <div class="vp-field-icon-sm" style="background:<?= $ibg ?>;color:<?= $ifg ?>;">
                    <i class="fas <?= $icon ?>"></i>
                </div>
                <div class="vp-field-label"><?= $label ?></div>
                <div class="vp-field-value <?= $val === '' ? 'muted' : '' ?>"><?= $val !== '' ? htmlspecialchars($val) : '—' ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if (!empty($student['address'])): ?>
        <div class="vp-address-box">
            <div class="vp-address-label"><i class="fas fa-map-marker-alt"></i> Address</div>
            <div class="vp-address-text"><?= nl2br(htmlspecialchars($student['address'])) ?></div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Section 3: Certification Progress ── -->
    <?php if ($totalCourses > 0): ?>
    <div class="vp-card">
        <div class="vp-card-head">
            <div class="vp-card-head-left">
                <div class="vp-card-icon" style="background:linear-gradient(135deg,#002d54,#0284c7);">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="vp-card-title">Certification Progress</div>
            </div>
            <div class="vp-card-badge"><?= $certifiedCount ?> / <?= $totalCourses ?> Certified</div>
        </div>
        <div class="vp-prog-wrap">
            <div class="vp-prog-header">
                <span class="vp-prog-label">Overall completion</span>
                <span class="vp-prog-pct"><?= $progressPct ?>%</span>
            </div>
            <div class="vp-prog-track">
                <div class="vp-prog-fill" style="width:<?= $progressPct ?>%;"></div>
            </div>
            <div class="vp-stat-pills">
                <div class="vp-stat-pill" style="background:rgba(16,185,129,.07);border-color:rgba(16,185,129,.2);">
                    <div class="vp-stat-pill-val" style="color:#10b981;"><?= $certifiedCount ?></div>
                    <div class="vp-stat-pill-lbl">Certified</div>
                </div>
                <div class="vp-stat-pill" style="background:rgba(245,158,11,.07);border-color:rgba(245,158,11,.2);">
                    <div class="vp-stat-pill-val" style="color:#f59e0b;"><?= $pendingCount ?></div>
                    <div class="vp-stat-pill-lbl">Pending</div>
                </div>
                <div class="vp-stat-pill" style="background:rgba(2,132,199,.07);border-color:rgba(2,132,199,.2);">
                    <div class="vp-stat-pill-val" style="color:#0284c7;"><?= $totalCourses ?></div>
                    <div class="vp-stat-pill-lbl">Total</div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ── Section 4: Enrolled Courses & Certificates ── -->
    <div class="vp-card">
        <div class="vp-card-head">
            <div class="vp-card-head-left">
                <div class="vp-card-icon" style="background:linear-gradient(135deg,#10b981,#059669);">
                    <i class="fas fa-chalkboard-user"></i>
                </div>
                <div class="vp-card-title">Enrolled Courses &amp; Certificates</div>
            </div>
            <div class="vp-card-badge"><?= $totalCourses ?> Course<?= $totalCourses !== 1 ? 's' : '' ?></div>
        </div>

        <?php if (empty($courseCertStatus)): ?>
            <div class="vp-empty">
                <i class="fas fa-chalkboard"></i>
                <div style="font-weight:700;color:#374151;margin-bottom:4px;">No courses enrolled</div>
                <div class="text-xs text-slate-500">This student has no enrolled courses yet.</div>
            </div>
        <?php else: ?>
        <div class="vp-course-list">
            <?php foreach ($courseCertStatus as $cs):
                $isCert = (bool)$cs['is_certified'];
            ?>
            <div class="vp-course-row">
                <div class="vp-course-icon <?= $isCert ? 'cert' : 'pend' ?>">
                    <i class="fas <?= $isCert ? 'fa-certificate' : 'fa-book-open' ?>"></i>
                </div>
                <div style="flex:1;min-width:0;">
                    <div class="vp-course-name"><?= htmlspecialchars($cs['course_name']) ?></div>
                    <div class="vp-course-chips">
                        <?php if (!empty($cs['registration_no'])): ?>
                            <span class="vp-chip" style="background:#e0f2fe;color:#0369a1;border:1px solid #bae6fd;" title="Course Registration No">
                                <i class="fas fa-id-badge"></i> Reg: <?= htmlspecialchars($cs['registration_no']) ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($cs['enrollment_no'])): ?>
                            <span class="vp-chip font-mono" style="background:#f3e8ff;color:#6b21a8;border:1px solid #e9d5ff;" title="Course Enrollment No">
                                <i class="fas fa-id-card"></i> Enroll: <?= htmlspecialchars($cs['enrollment_no']) ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($isCert): ?>
                            <span class="vp-chip green"><i class="fas fa-hashtag"></i><?= htmlspecialchars($cs['certificate_id']) ?></span>
                            <?php if (!empty($cs['issue_date'])): ?>
                                <span class="vp-chip green"><i class="fas fa-calendar"></i><?= date('d M Y', strtotime($cs['issue_date'])) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($cs['grade'])): ?>
                                <span class="vp-chip green"><i class="fas fa-star"></i>Grade: <?= htmlspecialchars($cs['grade']) ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="vp-chip amber"><i class="fas fa-hourglass-half"></i>Pending certification</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($isCert): ?>
                    <a href="<?= e(adminUrl('certificates/view.php?certificate_id=' . urlencode($cs['certificate_id']))) ?>" class="vp-course-action ca-view">
                        <i class="fas fa-file-certificate"></i> View Cert
                    </a>
                <?php elseif (userCanAccess('students_certify')): ?>
                    <a href="index.php" class="vp-course-action ca-certify">
                        <i class="fas fa-certificate"></i> Certify
                    </a>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    </div><!-- /padding wrapper -->

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>

<script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
</body>
</html>
