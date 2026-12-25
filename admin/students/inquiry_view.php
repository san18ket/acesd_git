<?php
declare(strict_types=1);

$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

$inqId = (int)($_GET['id'] ?? $_POST['inquiry_id'] ?? 0);
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$canManage = userCanAccess('students_manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $inqId > 0) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('admin_inq_view_err', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'accept' && $canManage) {
            if (empty($_POST['confirmed'])) {
                flashSet('admin_inq_view_err', 'Please confirm the applicant details before accepting.');
            } else {
                $res = acceptInquiry($inqId, $adminId, []);
                if (!empty($res['success'])) {
                    $_SESSION['admin_stu_accepted_flash'] = [
                        'title'           => 'Student Accepted Successfully!',
                        'kicker'          => 'Enrollment Confirmed',
                        'student_db_id'   => (int)($res['student_db_id'] ?? 0),
                        'student_id'      => (string)($res['student_id'] ?? ''),
                        'application_no'  => (string)($res['application_no'] ?? ''),
                        'full_name'       => (string)($res['full_name'] ?? ''),
                        'registration_no' => (string)($res['registration_no'] ?? ''),
                        'enrollment_nos'  => (array)($res['enrollment_nos'] ?? []),
                        'courses'         => (array)($res['courses'] ?? []),
                        'centre_label'    => (string)($res['centre_label'] ?? 'Direct Registration — ACESD'),
                        'photo_url'       => !empty($res['profile_photo']) ? resolveUploadUrl('students', (string)$res['profile_photo']) : '',
                        'status_text'     => 'Active Student',
                    ];
                    header('Location: index.php', true, 303);
                    exit;
                }
                flashSet('admin_inq_view_err', (string)($res['message'] ?? 'Unable to accept application.'));
            }
        } elseif ($act === 'reject' && $canManage) {
            $reason = trim((string)($_POST['reason'] ?? ''));
            $res = rejectInquiry($inqId, $adminId, $reason);
            flashSet(!empty($res['success']) ? 'admin_inq_view_ok' : 'admin_inq_view_err',
                !empty($res['success']) ? 'Application rejected.' : (string)($res['message'] ?? 'Unable to reject application.')
            );
        } elseif ($act === 'reopen' && $canManage) {
            $res = reopenInquiry($inqId, $adminId);
            flashSet(!empty($res['success']) ? 'admin_inq_view_ok' : 'admin_inq_view_err',
                !empty($res['success']) ? 'Application reopened for review.' : (string)($res['message'] ?? 'Unable to reopen application.')
            );
        }
    }
    header('Location: inquiry_view.php?id=' . $inqId, true, 303);
    exit;
}

$inq = $inqId > 0 ? getInquiryById($inqId) : null;
if (!$inq) {
    flashSet('admin_inq_view_err', 'Student application not found.');
    header('Location: inquiries.php');
    exit;
}

$courses  = getInquiryCourses($inqId);
$st       = (string)($inq['status'] ?? 'Pending');
$initials = strtoupper(mb_substr((string)($inq['full_name'] ?? 'S'), 0, 1));
$hasPhoto = !empty($inq['profile_photo']);
$photoUrl = $hasPhoto ? resolveUploadUrl('students', (string)$inq['profile_photo']) : '';
$csrf     = ensureCsrfToken();

$centreLabel = !empty($inq['centre_name'])
    ? ((string)$inq['centre_name'] . (!empty($inq['centre_code']) ? ' (' . (string)$inq['centre_code'] . ')' : ''))
    : 'Direct Registration — ACESD';

$statusPillTone = $st === 'Accepted' ? 'is-success' : ($st === 'Rejected' ? 'is-danger' : 'is-warning');
$reviewerDisplay = !empty($inq['reviewer_name'])
    ? (string)$inq['reviewer_name']
    : (!empty($inq['reviewer_institute_username']) ? (string)$inq['reviewer_institute_username'] . ' (Institute)' : '—');

$flashOk  = flashGet('admin_inq_view_ok');
$flashErr = flashGet('admin_inq_view_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e((string)$inq['full_name']) ?> — Student Application</title>
</head>
<body>
<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="bookings-page-view">
    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="vapp-pms-wrap">
        <!-- Header Banner (Matches shared Student View design) -->
        <div class="client-header">
            <div class="header-content">
                <div class="header-with-actions">
                    <div class="header-title-section">
                        <div class="flex items-center gap-4">
                            <?php if ($hasPhoto): ?>
                                <img src="<?= e($photoUrl) ?>" alt="Applicant Photo" class="header-avatar" />
                            <?php else: ?>
                                <div class="header-avatar"><?= e($initials) ?></div>
                            <?php endif; ?>
                            <div class="min-w-0">
                                <div class="client-title-row">
                                    <h1 class="client-title"><?= e((string)$inq['full_name']) ?></h1>
                                    <span class="header-status-pill <?= $statusPillTone ?>"><?= e($st) ?></span>
                                </div>
                                <div class="client-meta">
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-hashtag"></i>
                                        <span><?= e((string)($inq['application_no'] ?: ('INQ-' . $inqId))) ?></span>
                                    </span>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-building"></i>
                                        <span><?= e($centreLabel) ?></span>
                                    </span>
                                    <?php if (!empty($inq['mobile'])): ?>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-phone"></i>
                                        <span><?= e((string)$inq['mobile']) ?></span>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="action-buttons">
                        <?php if ($st === 'Pending' && $canManage): ?>
                            <button type="button" class="vapp-btn-action is-approve" data-open-modal="acceptAppModal">
                                <i class="fa-solid fa-circle-check"></i>
                                <span>Accept Application</span>
                            </button>
                            <button type="button" class="vapp-btn-action is-reject" data-open-modal="rejectAppModal">
                                <i class="fa-solid fa-circle-xmark"></i>
                                <span>Reject Application</span>
                            </button>
                        <?php elseif ($st === 'Accepted' && !empty($inq['approved_student_id'])): ?>
                            <a href="view.php?id=<?= (int)$inq['approved_student_id'] ?>" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-user-graduate"></i>
                                <span>View Student Profile</span>
                            </a>
                        <?php elseif ($st === 'Rejected' && $canManage): ?>
                            <form method="POST" class="inline m-0">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                <input type="hidden" name="action" value="reopen" />
                                <input type="hidden" name="inquiry_id" value="<?= $inqId ?>" />
                                <button type="submit" class="vapp-btn-action is-approve">
                                    <i class="fa-solid fa-rotate-left"></i>
                                    <span>Reopen Application</span>
                                </button>
                            </form>
                        <?php endif; ?>
                        <a href="inquiries.php" class="vapp-btn-action">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Back to Inquiries</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 1: Personal & Application Details -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern client"><i class="fa-solid fa-user-graduate"></i></div>
                    <h3 class="card-title-modern">Personal &amp; Application Details</h3>
                </div>
                <div class="card-badge"><?= e((string)($inq['application_no'] ?: ('ID #' . $inqId))) ?></div>
            </div>
            <div class="card-body-modern">
                <div class="contact-layout">
                    <div class="owner-photo-box">
                        <?php if ($hasPhoto): ?>
                            <img src="<?= e($photoUrl) ?>" alt="Applicant Photo" />
                        <?php else: ?>
                            <?= e($initials) ?>
                        <?php endif; ?>
                    </div>
                    <div class="info-grid">
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-hashtag"></i>Application Ref.</span>
                            <span class="info-value-modern mono"><?= e((string)($inq['application_no'] ?: '—')) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-user"></i>Full Name</span>
                            <span class="info-value-modern"><?= e((string)$inq['full_name']) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-venus-mars"></i>Gender</span>
                            <span class="info-value-modern"><?= e((string)($inq['gender'] ?: 'Not Set')) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-cake-candles"></i>Date of Birth</span>
                            <span class="info-value-modern"><?= !empty($inq['date_of_birth']) ? e(date('d M Y', strtotime((string)$inq['date_of_birth']))) : 'Not Set' ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-building"></i>Selected Institute</span>
                            <span class="info-value-modern"><?= e($centreLabel) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-code-branch"></i>Registration Source</span>
                            <span class="info-value-modern"><?= e((string)($inq['registration_source'] === 'institute' ? 'Institute Registration' : 'Direct / Self Registration')) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-calendar-plus"></i>Submitted On</span>
                            <span class="info-value-modern"><?= !empty($inq['created_at']) ? e(date('d M Y, h:i A', strtotime((string)$inq['created_at']))) : e((string)$inq['registration_date']) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Contact & Address -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern contact"><i class="fa-solid fa-address-book"></i></div>
                    <h3 class="card-title-modern">Contact &amp; Address Information</h3>
                </div>
            </div>
            <div class="card-body-modern">
                <div class="info-grid">
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-phone"></i>Mobile Number</span>
                        <span class="info-value-modern mono"><?= !empty($inq['mobile']) ? '<a href="tel:' . e((string)$inq['mobile']) . '">' . e((string)$inq['mobile']) . '</a>' : '—' ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-envelope"></i>Email Address</span>
                        <span class="info-value-modern"><?= !empty($inq['email']) ? '<a href="mailto:' . e((string)$inq['email']) . '">' . e((string)$inq['email']) . '</a>' : 'Not Provided' ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-city"></i>City</span>
                        <span class="info-value-modern"><?= e((string)($inq['city'] ?: 'Not Set')) ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-map"></i>State</span>
                        <span class="info-value-modern"><?= e((string)($inq['state'] ?: 'Not Set')) ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-location-pin"></i>PIN Code</span>
                        <span class="info-value-modern mono"><?= e((string)($inq['pincode'] ?: 'Not Set')) ?></span>
                    </div>
                </div>
                <?php
                $addrParts = array_filter([
                    trim((string)($inq['address'] ?? '')),
                    trim((string)($inq['city'] ?? '')),
                    trim((string)($inq['state'] ?? '')),
                    trim((string)($inq['pincode'] ?? '')),
                ]);
                ?>
                <div class="address-box mt-4">
                    <div class="address-content">
                        <div class="box-subtitle">Complete Residential Address</div>
                        <?= !empty($addrParts) ? e(implode(', ', $addrParts)) : 'No address provided.' ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 3: Requested Courses -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern address"><i class="fa-solid fa-book-open"></i></div>
                    <h3 class="card-title-modern">Requested Course(s)</h3>
                </div>
                <div class="card-badge"><?= count($courses) ?> Course(s)</div>
            </div>
            <div class="card-body-modern">
                <?php if (empty($courses)): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-book"></i>
                        <h4>No Course Selected</h4>
                    </div>
                <?php else: ?>
                    <div class="project-list">
                        <?php foreach ($courses as $cIdx => $cRow): ?>
                        <div class="project-item">
                            <div>
                                <div class="project-name"><?= e((string)$cRow['name']) ?></div>
                                <div class="project-meta-info">Course #<?= $cIdx + 1 ?> &bull; <?= e($centreLabel) ?></div>
                            </div>
                            <div class="project-actions">
                                <span class="project-status <?= $st === 'Accepted' ? 'completed' : ($st === 'Rejected' ? 'cancelled' : 'pending') ?>"><?= e($st) ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Card 4: Review Decision -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern projects"><i class="fa-solid fa-clipboard-check"></i></div>
                    <h3 class="card-title-modern">Review &amp; Decision Status</h3>
                </div>
                <div class="card-badge"><?= e($st) ?></div>
            </div>
            <div class="card-body-modern">
                <?php if ($st === 'Accepted'): ?>
                    <div class="project-item" style="border-left-color:#059669;">
                        <div>
                            <div class="project-name">Application Approved</div>
                            <div class="project-meta-info">
                                Reviewed By: <strong><?= e($reviewerDisplay) ?></strong>
                                <?php if (!empty($inq['reviewed_at'])): ?>
                                    &bull; <?= e(date('d M Y, h:i A', strtotime((string)$inq['reviewed_at']))) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="project-actions">
                            <span class="project-status completed">Approved</span>
                            <?php if (!empty($inq['approved_student_id'])): ?>
                                <a href="view.php?id=<?= (int)$inq['approved_student_id'] ?>" class="btn btn-sm btn-primary">
                                    <i class="fa-solid fa-user-graduate me-1"></i> Open Student Profile
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php elseif ($st === 'Rejected'): ?>
                    <div class="project-item" style="border-left-color:#dc2626;">
                        <div>
                            <div class="project-name">Application Rejected</div>
                            <div class="project-meta-info">
                                Reviewed By: <strong><?= e($reviewerDisplay) ?></strong>
                                <?php if (!empty($inq['reviewed_at'])): ?>
                                    &bull; <?= e(date('d M Y, h:i A', strtotime((string)$inq['reviewed_at']))) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="project-actions"><span class="project-status cancelled">Rejected</span></div>
                    </div>
                    <?php if (!empty($inq['admin_notes'])): ?>
                    <div class="address-box is-danger mt-3">
                        <div class="address-content">
                            <div class="box-subtitle" style="color:#991B1B;">Internal Review Note / Reason</div>
                            <div style="white-space:pre-wrap;"><?= e((string)$inq['admin_notes']) ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-hourglass-half"></i>
                        <h4>Awaiting Administrative Review</h4>
                        <p>Accepting this application automatically generates the student’s permanent Registration Number. The Enrollment Number will be assigned when the certificate is generated.</p>
                        <?php if ($canManage): ?>
                        <div class="empty-state-actions">
                            <button type="button" class="btn btn-success" data-open-modal="acceptAppModal"><i class="fa-solid fa-circle-check me-2"></i>Accept Application</button>
                            <button type="button" class="btn btn-danger" data-open-modal="rejectAppModal"><i class="fa-solid fa-circle-xmark me-2"></i>Reject Application</button>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($st === 'Pending' && $canManage): ?>
<!-- Simplified Accept Modal (Auto-generates Registration & Enrollment numbers) -->
<div class="inq-modal-simple" id="acceptAppModal" role="dialog" aria-modal="true" aria-labelledby="acceptAppTitle" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(11,31,58,.5);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:1rem;">
    <div style="background:#fff;border-radius:20px;padding:1.75rem;max-width:480px;width:100%;box-shadow:0 24px 60px rgba(0,0,0,.22);max-height:92dvh;overflow-y:auto;">
        <div style="text-align:center;margin-bottom:1.1rem;">
            <div style="width:52px;height:52px;background:rgba(16,185,129,.12);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
                <i class="fas fa-check-circle" style="font-size:1.4rem;color:#059669;"></i>
            </div>
            <h3 id="acceptAppTitle" style="font-size:1.15rem;font-weight:700;color:#0B1F3A;margin:0 0 4px;">Accept Student Registration</h3>
            <p style="font-size:.82rem;color:#64748b;margin:0;">Registration number will be generated automatically. Enrollment number will be assigned when the certificate is generated.</p>
        </div>

        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:1rem;margin-bottom:1rem;font-size:.84rem;">
            <div style="display:flex;justify-content:space-between;gap:12px;padding:5px 0;border-bottom:1px solid #e2e8f0;">
                <span style="color:#64748b;font-weight:600;">Applicant</span>
                <span style="font-weight:700;color:#0B1F3A;text-align:right;"><?= e((string)$inq['full_name']) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;gap:12px;padding:5px 0;border-bottom:1px solid #e2e8f0;">
                <span style="color:#64748b;font-weight:600;">Application Ref.</span>
                <span style="font-weight:700;font-family:monospace;color:#1C5973;"><?= e((string)$inq['application_no']) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;gap:12px;padding:5px 0;border-bottom:1px solid #e2e8f0;">
                <span style="color:#64748b;font-weight:600;">Institute</span>
                <span style="font-weight:600;color:#0f172a;text-align:right;"><?= e($centreLabel) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;gap:12px;padding:5px 0;">
                <span style="color:#64748b;font-weight:600;">Course(s)</span>
                <span style="font-weight:600;color:#0f172a;text-align:right;"><?= e(implode(', ', array_column($courses, 'name')) ?: '—') ?></span>
            </div>
        </div>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
            <input type="hidden" name="action" value="accept" />
            <input type="hidden" name="inquiry_id" value="<?= $inqId ?>" />
            <label style="display:flex;align-items:flex-start;gap:10px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;padding:11px 13px;cursor:pointer;margin-bottom:1.1rem;font-size:.82rem;color:#166534;">
                <input type="checkbox" name="confirmed" value="1" required style="margin-top:2px;width:16px;height:16px;accent-color:#059669;" />
                <span>I confirm the applicant details are verified. Create the official student profile with auto-generated numbers.</span>
            </label>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" data-close-modal="acceptAppModal" style="min-height:42px;padding:0 18px;border-radius:10px;background:#f1f5f9;border:1px solid #cbd5e1;color:#334155;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" style="min-height:42px;padding:0 20px;border-radius:10px;background:linear-gradient(135deg,#059669,#047857);border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-check mr-1"></i> Accept Student
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reject Modal -->
<div class="inq-modal-simple" id="rejectAppModal" role="dialog" aria-modal="true" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(11,31,58,.5);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:1rem;">
    <div style="background:#fff;border-radius:20px;padding:1.75rem;max-width:440px;width:100%;box-shadow:0 24px 60px rgba(0,0,0,.22);">
        <h3 style="font-size:1.1rem;font-weight:700;color:#991b1b;margin:0 0 6px;">Reject Application</h3>
        <p style="font-size:.82rem;color:#64748b;margin:0 0 12px;">Rejecting application <strong><?= e((string)$inq['application_no']) ?></strong> for <strong><?= e((string)$inq['full_name']) ?></strong>.</p>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
            <input type="hidden" name="action" value="reject" />
            <input type="hidden" name="inquiry_id" value="<?= $inqId ?>" />
            <label style="display:block;font-size:.75rem;font-weight:700;color:#334155;margin-bottom:6px;">Internal Note / Reason (Optional)</label>
            <textarea name="reason" rows="3" maxlength="500" placeholder="Enter reason..." style="width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:10px 12px;font-size:.86rem;margin-bottom:1rem;"></textarea>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" data-close-modal="rejectAppModal" style="min-height:42px;padding:0 18px;border-radius:10px;background:#f1f5f9;border:1px solid #cbd5e1;color:#334155;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" style="min-height:42px;padding:0 20px;border-radius:10px;background:#dc2626;border:none;color:#fff;font-weight:700;cursor:pointer;">Reject Application</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.querySelectorAll('[data-open-modal]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var m = document.getElementById(btn.getAttribute('data-open-modal'));
    if (m) m.style.display = 'flex';
  });
});
document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var m = document.getElementById(btn.getAttribute('data-close-modal'));
    if (m) m.style.display = 'none';
  });
});
document.querySelectorAll('.inq-modal-simple').forEach(function (m) {
  m.addEventListener('click', function (e) { if (e.target === m) m.style.display = 'none'; });
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
