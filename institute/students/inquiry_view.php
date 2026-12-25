<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$inqId = (int)($_GET['id'] ?? $_POST['inquiry_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $inqId > 0) {
    instituteAssertWritable(instituteUrl('students/inquiry_view.php?id=' . $inqId));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_inq_view_err', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'accept') {
            $res = acceptInquiry(
                $inqId,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : 0,
                ['batch_name' => trim((string)($_POST['batch_name'] ?? ''))],
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_CENTRE_ID
            );
            if (!empty($res['success'])) {
                $_SESSION['inst_stu_accepted_flash'] = [
                    'title'           => 'Student Accepted Successfully!',
                    'kicker'          => 'Enrollment Confirmed',
                    'student_db_id'   => (int)($res['student_db_id'] ?? 0),
                    'student_id'      => (string)($res['student_id'] ?? ''),
                    'application_no'  => (string)($res['application_no'] ?? ''),
                    'full_name'       => (string)($res['full_name'] ?? ''),
                    'registration_no' => (string)($res['registration_no'] ?? ''),
                    'enrollment_nos'  => (array)($res['enrollment_nos'] ?? []),
                    'courses'         => (array)($res['courses'] ?? []),
                    'centre_label'    => (string)($res['centre_label'] ?? ''),
                    'photo_url'       => !empty($res['profile_photo']) ? instituteUrl('students/photo.php?student_id=' . (int)$res['student_db_id']) : '',
                    'status_text'     => 'Active Student',
                ];
                header('Location: ' . instituteUrl('students/index.php'));
                exit;
            }
            flashSet('inst_inq_view_err', (string)($res['message'] ?? 'Unable to accept inquiry.'));
        } elseif ($act === 'reject') {
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($reason === '') {
                $reason = 'Rejected by institute during screening.';
            }
            $res = rejectInquiry(
                $inqId,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : 0,
                $reason,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_CENTRE_ID
            );
            flashSet(!empty($res['success']) ? 'inst_inq_view_ok' : 'inst_inq_view_err',
                !empty($res['success']) ? 'Student inquiry rejected and moved to Rejected Students.' : (string)($res['message'] ?? 'Unable to reject inquiry.')
            );
        }
    }
    header('Location: ' . instituteUrl('students/inquiry_view.php?id=' . $inqId));
    exit;
}

$inq = $inqId > 0 ? getInquiryById($inqId) : null;
if (!$inq || (int)($inq['centre_id'] ?? 0) !== INSTITUTE_CENTRE_ID) {
    http_response_code(403);
    exit('Student inquiry not found under your Authorized Training Institute.');
}

$courses  = getInquiryCourses($inqId);
$st       = (string)($inq['status'] ?? 'Pending');
$initials = strtoupper(mb_substr((string)($inq['full_name'] ?? 'S'), 0, 1));
$hasPhoto = !empty($inq['profile_photo']);
$photoUrl = $hasPhoto ? instituteUrl('students/photo.php?inq_id=' . $inqId) : '';

$statusPillTone = $st === 'Accepted' ? 'is-success' : ($st === 'Rejected' ? 'is-danger' : 'is-warning');
$reviewerDisplay = !empty($inq['reviewer_name'])
    ? (string)$inq['reviewer_name']
    : (!empty($inq['reviewer_institute_username']) ? (string)$inq['reviewer_institute_username'] . ' (Institute)' : '—');

$flashOk  = flashGet('inst_inq_view_ok');
$flashErr = flashGet('inst_inq_view_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($inq['full_name']) ?> — Inquiry Details</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="vapp-pms-wrap">
        <!-- Compact Header Banner -->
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
                                    <h1 class="client-title"><?= e($inq['full_name']) ?></h1>
                                    <span class="header-status-pill <?= $statusPillTone ?>"><?= e($st) ?></span>
                                </div>
                                <div class="client-meta">
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-hashtag"></i>
                                        <span><?= e($inq['application_no'] ?: ('INQ-' . $inqId)) ?></span>
                                    </span>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-code-branch"></i>
                                        <span><?= e(ucfirst((string)($inq['registration_source'] ?? 'self'))) ?></span>
                                    </span>
                                    <?php if (!empty($inq['email'])): ?>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-envelope"></i>
                                        <span><?= e($inq['email']) ?></span>
                                    </span>
                                    <?php endif; ?>
                                    <?php if (!empty($inq['mobile'])): ?>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-phone"></i>
                                        <span><?= e($inq['mobile']) ?></span>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="action-buttons">
                        <?php if ($st === 'Pending' && !instituteIsReadOnly()): ?>
                            <button type="button" class="vapp-btn-action is-approve" data-bs-toggle="modal" data-bs-target="#acceptInqModal">
                                <i class="fa-solid fa-circle-check"></i>
                                <span>Accept Inquiry</span>
                            </button>
                            <button type="button" class="vapp-btn-action is-reject" data-bs-toggle="modal" data-bs-target="#rejectInqModal">
                                <i class="fa-solid fa-circle-xmark"></i>
                                <span>Reject Inquiry</span>
                            </button>
                        <?php elseif ($st === 'Accepted' && !empty($inq['approved_student_id'])): ?>
                            <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$inq['approved_student_id'])) ?>" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-user-graduate"></i>
                                <span>View Student</span>
                            </a>
                        <?php endif; ?>
                        <a href="<?= e(instituteUrl('students/inquiries.php')) ?>" class="vapp-btn-action">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Back to Inquiries</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 1: Applicant Information -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern client"><i class="fa-solid fa-user-graduate"></i></div>
                    <h3 class="card-title-modern">Applicant Details</h3>
                </div>
                <div class="card-badge"><?= e($inq['application_no'] ?: ('ID #' . $inqId)) ?></div>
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
                            <span class="info-label-modern"><i class="fa-solid fa-hashtag"></i>Application No.</span>
                            <span class="info-value-modern mono"><?= e($inq['application_no'] ?: '—') ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-user"></i>Full Name</span>
                            <span class="info-value-modern"><?= e($inq['full_name']) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-venus-mars"></i>Gender</span>
                            <span class="info-value-modern"><?= e($inq['gender'] ?: 'Not Set') ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-cake-candles"></i>Date of Birth</span>
                            <span class="info-value-modern"><?= !empty($inq['date_of_birth']) ? e(date('d M Y', strtotime((string)$inq['date_of_birth']))) : 'Not Set' ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-code-branch"></i>Registration Source</span>
                            <span class="info-value-modern"><?= e(ucfirst((string)($inq['registration_source'] ?? 'self'))) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-calendar-plus"></i>Submitted Date</span>
                            <span class="info-value-modern"><?= !empty($inq['created_at']) ? e(date('d M Y, h:i A', strtotime((string)$inq['created_at']))) : e((string)$inq['registration_date']) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Contact & Address Information -->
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
                        <span class="info-label-modern"><i class="fa-solid fa-phone"></i>Mobile</span>
                        <span class="info-value-modern mono"><?= !empty($inq['mobile']) ? '<a href="tel:' . e($inq['mobile']) . '">' . e($inq['mobile']) . '</a>' : '—' ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-envelope"></i>Email</span>
                        <span class="info-value-modern"><?= !empty($inq['email']) ? '<a href="mailto:' . e($inq['email']) . '">' . e($inq['email']) . '</a>' : 'Not Provided' ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-city"></i>City</span>
                        <span class="info-value-modern"><?= e($inq['city'] ?: 'Not Set') ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-map"></i>State</span>
                        <span class="info-value-modern"><?= e($inq['state'] ?: 'Not Set') ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-location-pin"></i>PIN Code</span>
                        <span class="info-value-modern mono"><?= e($inq['pincode'] ?: 'Not Set') ?></span>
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
                        <div class="box-subtitle">Residential Address</div>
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
                        <p>No specific course was linked with this inquiry.</p>
                    </div>
                <?php else: ?>
                    <div class="project-list">
                        <?php foreach ($courses as $cIdx => $cRow): ?>
                        <div class="project-item">
                            <div>
                                <div class="project-name"><?= e($cRow['name']) ?></div>
                                <div class="project-meta-info">Course Option #<?= $cIdx + 1 ?> &bull; Center: <?= e($__instCentre['centre_name'] ?? '') ?></div>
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

        <!-- Card 4: Admissions Screening Status -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern projects"><i class="fa-solid fa-clipboard-check"></i></div>
                    <h3 class="card-title-modern">Admissions Screening &amp; Decision</h3>
                </div>
                <div class="card-badge"><?= e($st) ?></div>
            </div>
            <div class="card-body-modern">
                <?php if ($st === 'Accepted'): ?>
                    <div class="project-item" style="border-left-color:#059669;">
                        <div>
                            <div class="project-name">Application Accepted</div>
                            <div class="project-meta-info">
                                Reviewed By: <strong><?= e($reviewerDisplay) ?></strong>
                                <?php if (!empty($inq['reviewed_at'])): ?>
                                    &bull; Reviewed At: <?= e(date('d M Y, h:i A', strtotime((string)$inq['reviewed_at']))) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="project-actions">
                            <span class="project-status completed">Accepted</span>
                            <?php if (!empty($inq['approved_student_id'])): ?>
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$inq['approved_student_id'])) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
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
                                    &bull; Reviewed At: <?= e(date('d M Y, h:i A', strtotime((string)$inq['reviewed_at']))) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="project-actions">
                            <span class="project-status cancelled">Rejected</span>
                        </div>
                    </div>
                    <?php if (!empty($inq['rejection_reason'])): ?>
                    <div class="address-box is-danger mt-3">
                        <div class="address-content">
                            <div class="box-subtitle" style="color:#991B1B;">Rejection Reason</div>
                            <div style="white-space: pre-wrap;"><?= e($inq['rejection_reason']) ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-hourglass-half"></i>
                        <h4>Pending Admissions Review</h4>
                        <p>Verify applicant information above and approve to enroll or reject this inquiry.</p>
                        <?php if (!instituteIsReadOnly()): ?>
                        <div class="empty-state-actions">
                            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#acceptInqModal">
                                <i class="fa-solid fa-circle-check me-2"></i>Accept Inquiry
                            </button>
                            <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#rejectInqModal">
                                <i class="fa-solid fa-circle-xmark me-2"></i>Reject Inquiry
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($st === 'Pending' && !instituteIsReadOnly()): ?>
    <!-- Accept Inquiry Modal -->
    <div class="modal fade" id="acceptInqModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <?= instituteCsrfField() ?>
                <input type="hidden" name="action" value="accept" />
                <input type="hidden" name="inquiry_id" value="<?= $inqId ?>" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-[#002d54]"><i class="fa-solid fa-circle-check text-emerald-600 me-2"></i>Accept Student Inquiry</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                        Approve admission inquiry <strong><?= e($inq['application_no'] ?: ('INQ-' . $inqId)) ?></strong> for <strong><?= e($inq['full_name']) ?></strong> and enroll under your institute.
                        <div class="mt-1 text-sky-800 font-semibold">Registration number will be generated automatically. Enrollment number will be assigned when the certificate is generated.</div>
                    </div>
                    <div>
                        <label class="form-label text-xs font-semibold">Batch Name / Code (Optional)</label>
                        <input type="text" name="batch_name" maxlength="80" class="form-control" placeholder="e.g., BATCH-2026-A" />
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success font-semibold">
                        <i class="fa-solid fa-check me-1"></i> Accept &amp; Enroll Student
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reject Inquiry Modal -->
    <div class="modal fade" id="rejectInqModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <?= instituteCsrfField() ?>
                <input type="hidden" name="action" value="reject" />
                <input type="hidden" name="inquiry_id" value="<?= $inqId ?>" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-rose-900"><i class="fa-solid fa-circle-xmark text-rose-600 me-2"></i>Reject Student Inquiry</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <p class="text-slate-600 mb-0">Rejecting application for <strong><?= e($inq['full_name']) ?></strong> (<code><?= e($inq['application_no'] ?: ('INQ-' . $inqId)) ?></code>).</p>
                    <div>
                        <label class="form-label text-xs font-semibold">Rejection Reason</label>
                        <textarea name="reason" rows="3" maxlength="500" class="form-control" placeholder="Rejected by institute during screening."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger font-semibold">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
