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
    <title><?= e($student['full_name'] ?? 'Student') ?> — Student Profile</title>
</head>
<body>
<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="bookings-page-view">
    <div class="vapp-pms-wrap">
        <!-- Compact Header Banner -->
        <div class="client-header">
            <div class="header-content">
                <div class="header-with-actions">
                    <div class="header-title-section">
                        <div class="flex items-center gap-4">
                            <?php if ($photo): ?>
                                <img src="<?= e($photo) ?>" alt="Student Photo" class="header-avatar" />
                            <?php else: ?>
                                <div class="header-avatar"><?= e($initials) ?></div>
                            <?php endif; ?>
                            <div class="min-w-0">
                                <div class="client-title-row">
                                    <h1 class="client-title"><?= e($student['full_name'] ?? 'N/A') ?></h1>
                                    <span class="header-status-pill <?= $isCertified ? 'is-success' : ($isPartial ? 'is-warning' : '') ?>"><?= e($overallStatus) ?></span>
                                </div>
                                <div class="client-meta">
                                    <?php if (!empty($student['student_id'])): ?>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-id-card"></i>
                                        <span><?= e($student['student_id']) ?></span>
                                    </span>
                                    <?php endif; ?>
                                    <?php if (!empty($student['email'])): ?>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-envelope"></i>
                                        <span><?= e($student['email']) ?></span>
                                    </span>
                                    <?php endif; ?>
                                    <?php if (!empty($student['mobile'])): ?>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-phone"></i>
                                        <span><?= e($student['mobile']) ?></span>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="action-buttons">
                        <?php if (userCanAccess('students_manage')): ?>
                            <a href="edit.php?id=<?= $id ?>" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-pen-to-square"></i>
                                <span>Edit</span>
                            </a>
                        <?php endif; ?>
                        <a href="index.php" class="vapp-btn-action">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Back to Students</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 1: Personal Information -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern client">
                        <i class="fa-solid fa-user"></i>
                    </div>
                    <h3 class="card-title-modern">Personal Information</h3>
                </div>
                <?php if (!empty($student['student_id'])): ?>
                    <div class="card-badge">ID: #<?= e($student['student_id']) ?></div>
                <?php endif; ?>
            </div>
            <div class="card-body-modern">
                <div class="info-grid">
                    <?php
                    $pf = [
                        ['fa-solid fa-user',          'Full Name',       $student['full_name']         ?? ''],
                        ['fa-solid fa-id-badge',      'Registration No.',$student['registration_no']   ?? ''],
                        ['fa-solid fa-hashtag',       'Enrollment No.',  $student['enrollment_no']     ?? ''],
                        ['fa-solid fa-venus-mars',    'Gender',          $student['gender']            ?? ''],
                        ['fa-solid fa-cake-candles',  'Date of Birth',   $student['date_of_birth']     ?? ''],
                        ['fa-solid fa-calendar-plus', 'Registered On',   $student['registration_date'] ?? ''],
                    ];
                    if (!empty($student['batch']) && $student['batch'] !== 'none' && $student['batch'] !== '"none"') {
                        $pf[] = ['fa-solid fa-layer-group', 'Batch', (string)$student['batch']];
                    }
                    if (!empty($student['CID'])) {
                        $pf[] = ['fa-solid fa-barcode', 'CID', (string)$student['CID']];
                    }
                    if (!empty($student['school_name']) && $student['school_name'] !== '-') {
                        $pf[] = ['fa-solid fa-school', 'School / College', (string)$student['school_name']];
                    }
                    if (!empty($student['city']) || !empty($student['state'])) {
                        $locParts = array_filter([trim((string)($student['city'] ?? '')), trim((string)($student['state'] ?? ''))]);
                        if (!empty($locParts)) {
                            $pf[] = ['fa-solid fa-location-dot', 'City / State', implode(', ', $locParts)];
                        }
                    }
                    if (!empty($student['date_of_joining'])) {
                        $pf[] = ['fa-solid fa-calendar-check', 'Date of Joining', (string)$student['date_of_joining']];
                    }
                    foreach ($pf as [$icon, $label, $val]):
                        $isUnassignedEnr = ($label === 'Enrollment No.' && trim((string)$val) === '');
                    ?>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="<?= e($icon) ?>"></i><?= e($label) ?></span>
                        <span class="info-value-modern">
                            <?php if ($isUnassignedEnr): ?>
                                <span style="color:#64748b;font-weight:500;">Not Assigned</span>
                                <span style="display:block;font-size:0.71rem;font-weight:400;color:#94a3b8;">Assigned when certificate is generated.</span>
                            <?php else: ?>
                                <?= $val !== '' ? e((string)$val) : '—' ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Section 2: Contact & Address -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern contact">
                        <i class="fa-solid fa-address-book"></i>
                    </div>
                    <h3 class="card-title-modern">Contact &amp; Address Information</h3>
                </div>
            </div>
            <div class="card-body-modern">
                <div class="info-grid">
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-envelope"></i>Email</span>
                        <span class="info-value-modern"><?= !empty($student['email']) ? '<a href="mailto:' . e($student['email']) . '">' . e($student['email']) . '</a>' : '—' ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-phone"></i>Phone</span>
                        <span class="info-value-modern mono"><?= !empty($student['mobile']) ? '<a href="tel:' . e($student['mobile']) . '">' . e($student['mobile']) . '</a>' : '—' ?></span>
                    </div>
                </div>
                <?php if (!empty($student['address'])): ?>
                <div class="address-box mt-4">
                    <div class="address-content">
                        <div class="box-subtitle">Address</div>
                        <div style="white-space: pre-wrap;"><?= e((string)$student['address']) ?></div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Section 3: Certification Progress -->
        <?php if ($totalCourses > 0): ?>
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern projects">
                        <i class="fa-solid fa-chart-line"></i>
                    </div>
                    <h3 class="card-title-modern">Certification Progress</h3>
                </div>
                <div class="card-badge"><?= $certifiedCount ?> / <?= $totalCourses ?> Certified</div>
            </div>
            <div class="card-body-modern">
                <div class="vapp-prog-header">
                    <span class="vapp-prog-label">Overall Completion</span>
                    <span class="vapp-prog-pct"><?= $progressPct ?>%</span>
                </div>
                <div class="vapp-prog-track">
                    <div class="vapp-prog-fill" style="width:<?= $progressPct ?>%;"></div>
                </div>
                <div class="vapp-stat-grid">
                    <div class="vapp-stat-box is-emerald">
                        <div class="vapp-stat-label">Certified</div>
                        <div class="vapp-stat-val text-emerald-700"><?= $certifiedCount ?></div>
                    </div>
                    <div class="vapp-stat-box is-amber">
                        <div class="vapp-stat-label">Pending</div>
                        <div class="vapp-stat-val text-amber-700"><?= $pendingCount ?></div>
                    </div>
                    <div class="vapp-stat-box">
                        <div class="vapp-stat-label">Total Enrolled</div>
                        <div class="vapp-stat-val text-sky-700"><?= $totalCourses ?></div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Section 4: Enrolled Courses & Certificates -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern creds">
                        <i class="fa-solid fa-chalkboard-user"></i>
                    </div>
                    <h3 class="card-title-modern">Enrolled Courses &amp; Certificates</h3>
                </div>
                <div class="card-badge"><?= $totalCourses ?> Course<?= $totalCourses !== 1 ? 's' : '' ?></div>
            </div>
            <div class="card-body-modern">
                <?php if (empty($courseCertStatus)): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-chalkboard"></i>
                        <h4>No Courses Enrolled</h4>
                        <p>This student has no enrolled courses yet.</p>
                    </div>
                <?php else: ?>
                    <div class="project-list">
                        <?php foreach ($courseCertStatus as $cs):
                            $isCert = (bool)$cs['is_certified'];
                        ?>
                        <div class="project-item" style="<?= $isCert ? 'border-left-color:#059669;' : '' ?>">
                            <div>
                                <div class="project-name"><?= e($cs['course_name']) ?></div>
                                <div class="project-meta-info">
                                    <?php if (!empty($cs['registration_no'])): ?>
                                        Reg: <strong class="font-mono"><?= e($cs['registration_no']) ?></strong> &bull;
                                    <?php endif; ?>
                                    <?php if (!empty($cs['enrollment_no'])): ?>
                                        Enroll: <strong class="font-mono"><?= e($cs['enrollment_no']) ?></strong> &bull;
                                    <?php endif; ?>
                                    <?php if ($isCert): ?>
                                        Cert ID: <strong class="font-mono"><?= e($cs['certificate_id']) ?></strong>
                                        <?php if (!empty($cs['issue_date'])): ?> &bull; Issued: <?= e(date('d M Y', strtotime($cs['issue_date']))) ?><?php endif; ?>
                                        <?php if (!empty($cs['grade'])): ?> &bull; Grade: <strong><?= e($cs['grade']) ?></strong><?php endif; ?>
                                    <?php else: ?>
                                        Pending certification
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="project-actions">
                                <span class="project-status <?= $isCert ? 'completed' : 'pending' ?>">
                                    <?= $isCert ? 'Certified' : 'Pending' ?>
                                </span>
                                <?php if ($isCert): ?>
                                    <a href="<?= e(appUrl('verify-certificate.php?id=' . urlencode($cs['certificate_id']))) ?>" target="_blank" class="btn btn-sm btn-outline-success">
                                        <i class="fa-solid fa-shield-halved me-1"></i> Verify
                                    </a>
                                <?php elseif (userCanAccess('students_certify')): ?>
                                    <a href="index.php" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                                        <i class="fa-solid fa-certificate me-1"></i> Certify
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
</div>
</body>
</html>
