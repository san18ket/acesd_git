<?php
declare(strict_types=1);

$requiredPermission = 'institute_applications_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$inquiryId = (int)($_GET['id'] ?? 0);
$inquiry   = $inquiryId > 0 ? getInstituteInquiryById($inquiryId) : null;
if (!$inquiry) {
    flashSet('inst_app_error', 'Application not found.');
    header('Location: applications.php');
    exit;
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$pdo = getPdo();
$csrf = ensureCsrfToken();

$st = (string)$inquiry['status'];
$statusPillClass = match ($st) {
    'approved'     => 'is-active',
    'rejected'     => 'is-inactive',
    'under_review' => 'is-info',
    default        => 'is-warning',
};

$statusLabel = match ($st) {
    'under_review' => 'Under Review',
    default        => ucfirst($st),
};

// Get centre info if approved
$centre = null;
if (!empty($inquiry['centre_id'])) {
    $centre = getCentreById((int)$inquiry['centre_id']);
}

// Get reviewer name
$reviewerName = $inquiry['reviewer_name'] ?? '—';

// Handle POST actions: mark_review, approve, reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_view_err', 'Security token invalid or expired.');
    } else {
        $action = (string)($_POST['action'] ?? '');
        
        if ($action === 'mark_review' && in_array($st, ['pending'], true)) {
            $res = markInstituteInquiryUnderReview($inquiryId, $adminId, trim((string)($_POST['review_notes'] ?? '')));
            flashSet(!empty($res['success']) ? 'inst_view_ok' : 'inst_view_err', (string)($res['message'] ?? 'Unable to update application status.'));
        } elseif ($action === 'reject' && in_array($st, ['pending', 'under_review'], true)) {
            $reason = trim((string)($_POST['rejection_reason'] ?? ''));
            $res    = rejectInstituteInquiry($inquiryId, $adminId, $reason);
            flashSet(!empty($res['success']) ? 'inst_view_ok' : 'inst_view_err', (string)($res['message'] ?? 'Unable to reject application.'));
        } elseif ($action === 'approve' && in_array($st, ['pending', 'under_review'], true)) {
            $courseIds = array_map('intval', (array)($_POST['course_ids'] ?? []));
            $payload   = [
                'institute_name' => trim((string)($_POST['institute_name'] ?? '')),
                'centre_code'    => trim((string)($_POST['centre_code'] ?? '')),
                'username'       => trim((string)($_POST['username'] ?? '')),
                'temp_password'  => (string)($_POST['temp_password'] ?? ''),
                'authorized_at'  => trim((string)($_POST['authorized_at'] ?? date('Y-m-d'))),
                'account_active' => isset($_POST['account_active']) ? (int)$_POST['account_active'] : 1,
                'course_ids'     => $courseIds,
            ];
            $res = approveInstituteInquiry($inquiryId, $adminId, $payload);
            if (!empty($res['success'])) {
                flashSet('inst_app_success', sprintf(
                    'Institute approved! Centre Code: %s | Auth Ref: %s',
                    (string)$res['centre_code'],
                    (string)$res['authorization_ref']
                ));
                // Store generated initial credentials in session flash ONCE for authorized delivery
                flashSet('inst_approved_credentials', json_encode([
                    'centre_name'       => (string)($payload['institute_name'] ?: $res['centre_code']),
                    'centre_code'       => (string)$res['centre_code'],
                    'authorization_ref' => (string)$res['authorization_ref'],
                    'username'          => (string)$res['username'],
                    'temp_password'     => (string)$res['temp_password'],
                    'centre_id'         => (int)$res['centre_id'],
                ]));
                // Redirect to authorised centres list on successful approval
                header('Location: index.php?type=authorised_centre');
                exit;
            } else {
                flashSet('inst_view_err', (string)($res['message'] ?? 'Unable to approve application.'));
            }
        }
    }
    header('Location: view_application.php?id=' . $inquiryId);
    exit;
}

// Get all active courses for approve modal
$allCourses = $pdo->query("SELECT `id`, COALESCE(NULLIF(`title`, ''), `name`) AS `title`, `course_code`, `certification_fee`, `status` FROM `courses` WHERE `status` = 1 AND `is_active` = 1 ORDER BY `title` ASC")->fetchAll();

// Generate suggested code and password
$suggestedCode = generateAuthorisedCentreCode($pdo);
$suggestedPwd  = generateSecureTempPassword(12);
$suggestedUser = generateSuggestedInstituteUsername((string)$inquiry['institute_name'], $suggestedCode);

$flashSuccess = flashGet('inst_view_ok');
$flashError   = flashGet('inst_view_err');
$credBannerData = null;
$approvedCredentialsBanner = flashGet('inst_approved_credentials');
if (is_string($approvedCredentialsBanner) && $approvedCredentialsBanner !== '') {
    $dec = json_decode($approvedCredentialsBanner, true);
    if (is_array($dec)) {
        $credBannerData = $dec;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($inquiry['institute_name']) ?> — Application Details</title>
    <?php
    $createdAtDisplay = !empty($inquiry['created_at']) ? date('d M Y, h:i A', strtotime((string)$inquiry['created_at'])) : 'Not Set';
    $updatedAtDisplay = !empty($inquiry['updated_at']) ? date('d M Y, h:i A', strtotime((string)$inquiry['updated_at'])) : 'Not Set';
    $vappStatusClass = match ($st) {
        'approved'     => 'completed',
        'rejected'     => 'cancelled',
        'under_review' => 'in-progress',
        default        => 'pending',
    };
    ?>
    <style>
        .modal-header.bg-emerald-50 { background: #f0fdf4; border-bottom: 1px solid #bbf7d0; }
        .modal-header.bg-rose-50 { background: #fdf2f2; border-bottom: 1px solid #fecaca; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?php if ($flashSuccess): ?>
        <script>
          document.addEventListener('DOMContentLoaded', function() {
            if (window.AcesdToast) {
              AcesdToast.success('Success', <?= json_encode($flashSuccess, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
            }
          });
        </script>
        <?php endif; ?>
        <?php if ($flashError): ?>
        <script>
          document.addEventListener('DOMContentLoaded', function() {
            if (window.AcesdToast) {
              AcesdToast.error('Error', <?= json_encode($flashError, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
            }
          });
        </script>
        <?php endif; ?>

        <div class="vapp-pms-wrap">
            <!-- Compact Header Banner -->
            <div class="client-header">
                <div class="header-content">
                    <div class="header-with-actions">
                        <div class="header-title-section">
                            <div class="client-title-row">
                                <h1 class="client-title"><?= e($inquiry['institute_name']) ?></h1>
                                <span class="header-status-pill"><?= e($statusLabel) ?></span>
                            </div>
                            <div class="client-meta">
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-hashtag"></i>
                                    <span><?= e($inquiry['inquiry_no']) ?></span>
                                </span>
                                <?php if (!empty($inquiry['institute_type'])): ?>
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-building"></i>
                                    <span><?= e($inquiry['institute_type']) ?></span>
                                </span>
                                <?php endif; ?>
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-envelope"></i>
                                    <span><?= e($inquiry['email']) ?></span>
                                </span>
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-phone"></i>
                                    <span><?= e($inquiry['mobile']) ?></span>
                                </span>
                            </div>
                        </div>
                        <div class="action-buttons">
                            <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
                                <button type="button" class="vapp-btn-action is-approve" data-bs-toggle="modal" data-bs-target="#approveModal">
                                    <i class="fa-solid fa-circle-check"></i>
                                    <span>Approve</span>
                                </button>
                                <button type="button" class="vapp-btn-action is-reject" data-bs-toggle="modal" data-bs-target="#rejectModal">
                                    <i class="fa-solid fa-circle-xmark"></i>
                                    <span>Reject</span>
                                </button>
                            <?php elseif (!empty($inquiry['centre_id']) && userCanAccess('centres_manage')): ?>
                                <a href="details.php?id=<?= (int)$inquiry['centre_id'] ?>" class="vapp-btn-action">
                                    <i class="fa-solid fa-building"></i>
                                    <span>Open Institute</span>
                                </a>
                                <a href="edit.php?id=<?= (int)$inquiry['centre_id'] ?>" class="vapp-btn-action">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    <span>Edit Profile</span>
                                </a>
                            <?php endif; ?>
                            <a href="applications.php" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>Back to Applications</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($credBannerData): ?>
            <!-- One-Time Credentials Card -->
            <div class="info-card" style="border: 1px solid #86EFAC;">
                <div class="card-header-modern" style="background: linear-gradient(135deg, #ECFDF5 0%, #D1FAE5 100%);">
                    <div class="card-title-section">
                        <div class="card-icon-modern creds">
                            <i class="fa-solid fa-key"></i>
                        </div>
                        <h3 class="card-title-modern">Authorized Partner Credentials (Shown Once)</h3>
                    </div>
                    <a href="details.php?id=<?= (int)$credBannerData['centre_id'] ?>" class="btn btn-sm btn-success">Open Institute Details</a>
                </div>
                <div class="card-body-modern">
                    <p class="text-xs text-emerald-800 mb-3">Deliver these initial credentials securely to <strong><?= e($credBannerData['centre_name']) ?></strong>. First login requires a password change.</p>
                    <div class="info-grid">
                        <div class="info-item-modern" style="border-left-color: #10B981;">
                            <span class="info-label-modern"><i class="fa-solid fa-barcode" style="color:#10B981;"></i>Centre Code</span>
                            <span class="info-value-modern mono"><?= e($credBannerData['centre_code']) ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color: #10B981;">
                            <span class="info-label-modern"><i class="fa-solid fa-shield-halved" style="color:#10B981;"></i>Authorization Ref</span>
                            <span class="info-value-modern mono"><?= e($credBannerData['authorization_ref']) ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color: #10B981;">
                            <span class="info-label-modern"><i class="fa-solid fa-user-check" style="color:#10B981;"></i>Username</span>
                            <span class="info-value-modern mono"><?= e($credBannerData['username']) ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color: #EF4444;">
                            <span class="info-label-modern"><i class="fa-solid fa-lock" style="color:#EF4444;"></i>Temporary Password</span>
                            <span class="info-value-modern mono text-rose-700"><?= e($credBannerData['temp_password']) ?></span>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Institute Details -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern client">
                            <i class="fa-solid fa-building"></i>
                        </div>
                        <h3 class="card-title-modern">Institute Details</h3>
                    </div>
                    <div class="card-badge">
                        ID: #<?= e(str_pad((string)$inquiryId, 5, '0', STR_PAD_LEFT)) ?>
                    </div>
                </div>
                <div class="card-body-modern">
                    <div class="info-grid">
                        <div class="info-item-modern">
                            <span class="info-label-modern">
                                <i class="fa-solid fa-building"></i>Institute Name
                            </span>
                            <span class="info-value-modern"><?= e($inquiry['institute_name']) ?></span>
                        </div>

                        <div class="info-item-modern">
                            <span class="info-label-modern">
                                <i class="fa-solid fa-layer-group"></i>Institute Type
                            </span>
                            <span class="info-value-modern"><?= e($inquiry['institute_type'] ?: 'Not Set') ?></span>
                        </div>

                        <div class="info-item-modern">
                            <span class="info-label-modern">
                                <i class="fa-solid fa-receipt"></i>Registration No.
                            </span>
                            <span class="info-value-modern mono"><?= e($inquiry['registration_no'] ?: 'Not Provided') ?></span>
                        </div>

                        <div class="info-item-modern">
                            <span class="info-label-modern">
                                <i class="fa-solid fa-globe"></i>Website
                            </span>
                            <span class="info-value-modern">
                                <?php if (!empty($inquiry['website'])): ?>
                                    <a href="<?= e($inquiry['website']) ?>" target="_blank" rel="noopener noreferrer">
                                        <?= e($inquiry['website']) ?> <i class="fa-solid fa-arrow-up-right-from-square ms-1 text-xs"></i>
                                    </a>
                                <?php else: ?>
                                    Not Provided
                                <?php endif; ?>
                            </span>
                        </div>

                        <div class="info-item-modern">
                            <span class="info-label-modern">
                                <i class="fa-solid fa-circle-plus"></i>Submitted
                            </span>
                            <span class="info-value-modern"><?= e($createdAtDisplay) ?></span>
                        </div>

                        <div class="info-item-modern">
                            <span class="info-label-modern">
                                <i class="fa-solid fa-pen-to-square"></i>Last Updated
                            </span>
                            <span class="info-value-modern"><?= e($updatedAtDisplay) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact & Owner Information -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern contact">
                            <i class="fa-solid fa-phone"></i>
                        </div>
                        <h3 class="card-title-modern">Contact Information</h3>
                    </div>
                    <div class="card-badge">
                        <?= e($inquiry['inquiry_no']) ?>
                    </div>
                </div>
                <div class="card-body-modern">
                    <div class="contact-layout">
                        <div class="owner-photo-box">
                            <?php if (!empty($inquiry['owner_photo'])): ?>
                                <img src="<?= e(adminUrl('centres/photo.php?inq_id=' . $inquiryId)) ?>" alt="Institute Owner Photograph" />
                            <?php else: ?>
                                <i class="fa-solid fa-user-tie text-3xl"></i>
                            <?php endif; ?>
                        </div>
                        <div class="info-grid">
                            <div class="info-item-modern">
                                <span class="info-label-modern">
                                    <i class="fa-solid fa-user"></i>Contact Person
                                </span>
                                <span class="info-value-modern"><?= e($inquiry['contact_person']) ?></span>
                            </div>

                            <div class="info-item-modern">
                                <span class="info-label-modern">
                                    <i class="fa-solid fa-envelope"></i>Email
                                </span>
                                <span class="info-value-modern">
                                    <a href="mailto:<?= e($inquiry['email']) ?>"><?= e($inquiry['email']) ?></a>
                                </span>
                            </div>

                            <div class="info-item-modern">
                                <span class="info-label-modern">
                                    <i class="fa-solid fa-phone"></i>Mobile
                                </span>
                                <span class="info-value-modern mono">
                                    <a href="tel:<?= e($inquiry['mobile']) ?>"><?= e($inquiry['mobile']) ?></a>
                                </span>
                            </div>

                            <div class="info-item-modern">
                                <span class="info-label-modern">
                                    <i class="fa-solid fa-map"></i>State
                                </span>
                                <span class="info-value-modern"><?= e($inquiry['state'] ?: 'Not Set') ?></span>
                            </div>

                            <div class="info-item-modern">
                                <span class="info-label-modern">
                                    <i class="fa-solid fa-city"></i>City
                                </span>
                                <span class="info-value-modern"><?= e($inquiry['city'] ?: 'Not Set') ?></span>
                            </div>

                            <div class="info-item-modern">
                                <span class="info-label-modern">
                                    <i class="fa-solid fa-location-pin"></i>PIN Code
                                </span>
                                <span class="info-value-modern mono"><?= e($inquiry['pincode'] ?: 'Not Set') ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Address Information -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern address">
                            <i class="fa-solid fa-location-dot"></i>
                        </div>
                        <h3 class="card-title-modern">Address Information</h3>
                    </div>
                </div>
                <div class="card-body-modern">
                    <?php
                    $addressParts = [];
                    if (!empty($inquiry['address'])) {
                        $addressParts[] = e($inquiry['address']);
                    }
                    if (!empty($inquiry['city'])) {
                        $addressParts[] = e($inquiry['city']);
                    }
                    if (!empty($inquiry['state'])) {
                        $addressParts[] = e($inquiry['state']);
                    }
                    if (!empty($inquiry['pincode'])) {
                        $addressParts[] = e($inquiry['pincode']);
                    }
                    ?>
                    <div class="address-box">
                        <div class="address-content">
                            <?= !empty($addressParts) ? implode(', ', $addressParts) : 'No address provided.' ?>
                        </div>
                    </div>

                    <?php if (!empty($inquiry['message'])): ?>
                    <div class="address-box mt-4" style="border-left-color: #002d54;">
                        <div class="address-content">
                            <div class="box-subtitle">Message from Applicant</div>
                            <div style="white-space: pre-wrap;"><?= e($inquiry['message']) ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Review & Authorization Status -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern projects">
                            <i class="fa-solid fa-clipboard-check"></i>
                        </div>
                        <h3 class="card-title-modern">Review &amp; Authorization</h3>
                    </div>
                    <div class="card-badge">
                        <?= e($statusLabel) ?>
                    </div>
                </div>
                <div class="card-body-modern">
                    <?php if (!empty($inquiry['centre_id']) && $centre): ?>
                        <div class="project-list">
                            <div class="project-item">
                                <div>
                                    <div class="project-name">
                                        <?php if (userCanAccess('centres_manage')): ?>
                                            <a href="details.php?id=<?= (int)$inquiry['centre_id'] ?>">
                                                <?= e($centre['centre_name'] ?? $inquiry['institute_name']) ?>
                                            </a>
                                        <?php else: ?>
                                            <?= e($centre['centre_name'] ?? $inquiry['institute_name']) ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="project-meta-info">
                                        Centre Code: <strong><?= e($centre['centre_code'] ?? '—') ?></strong>
                                        &bull; Authorization Ref: <strong><?= e($centre['authorization_ref'] ?? '—') ?></strong>
                                        &bull; Authorized Date: <?= !empty($centre['authorized_at']) ? e(date('d M Y', strtotime((string)$centre['authorized_at']))) : '—' ?>
                                    </div>
                                </div>
                                <div class="project-actions">
                                    <?php
                                    $authStatusClass = ($centre['auth_status'] ?? '') === 'active'
                                        ? 'completed'
                                        : (($centre['auth_status'] ?? '') === 'suspended' ? 'in-progress' : 'cancelled');
                                    ?>
                                    <span class="project-status <?= $authStatusClass ?>">
                                        <?= e(ucfirst((string)($centre['auth_status'] ?? 'Unknown'))) ?>
                                    </span>
                                    <?php if (userCanAccess('centres_manage')): ?>
                                        <a href="details.php?id=<?= (int)$inquiry['centre_id'] ?>" class="btn btn-sm btn-primary">
                                            <i class="fa-solid fa-building me-1"></i>Open
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="info-grid mt-2">
                            <div class="info-item-modern">
                                <span class="info-label-modern">
                                    <i class="fa-solid fa-user-check"></i>Reviewed By
                                </span>
                                <span class="info-value-modern"><?= e($reviewerName) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern">
                                    <i class="fa-solid fa-calendar-check"></i>Reviewed At
                                </span>
                                <span class="info-value-modern"><?= !empty($inquiry['reviewed_at']) ? e(date('d M Y, h:i A', strtotime((string)$inquiry['reviewed_at']))) : '—' ?></span>
                            </div>
                        </div>

                        <?php if (!empty($inquiry['review_notes'])): ?>
                        <div class="address-box mt-4">
                            <div class="address-content">
                                <div class="box-subtitle">Review Notes</div>
                                <div style="white-space: pre-wrap;"><?= e($inquiry['review_notes']) ?></div>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php elseif ($st === 'rejected'): ?>
                        <div class="project-list">
                            <div class="project-item" style="border-left-color: #EF4444;">
                                <div>
                                    <div class="project-name">Application Rejected</div>
                                    <div class="project-meta-info">
                                        Reviewed By: <strong><?= e($reviewerName) ?></strong>
                                        &bull; Reviewed At: <?= !empty($inquiry['reviewed_at']) ? e(date('d M Y, h:i A', strtotime((string)$inquiry['reviewed_at']))) : '—' ?>
                                    </div>
                                </div>
                                <div class="project-actions">
                                    <span class="project-status <?= $vappStatusClass ?>"><?= e($statusLabel) ?></span>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($inquiry['rejection_reason'])): ?>
                        <div class="address-box is-danger mt-2">
                            <div class="address-content">
                                <div class="box-subtitle" style="color:#991B1B;">Rejection Reason</div>
                                <div style="white-space: pre-wrap;"><?= e($inquiry['rejection_reason']) ?></div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($inquiry['review_notes'])): ?>
                        <div class="address-box mt-3">
                            <div class="address-content">
                                <div class="box-subtitle">Review Notes</div>
                                <div style="white-space: pre-wrap;"><?= e($inquiry['review_notes']) ?></div>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-hourglass-half"></i>
                            <h4>Application <?= e($statusLabel) ?></h4>
                            <p>This institute application is awaiting final approval or rejection.</p>
                            <?php if (!empty($inquiry['review_notes'])): ?>
                            <div class="address-box text-start mt-3 mb-3">
                                <div class="address-content">
                                    <div class="box-subtitle">Internal Review Notes</div>
                                    <div style="white-space: pre-wrap;"><?= e($inquiry['review_notes']) ?></div>
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
                            <div class="empty-state-actions">
                                <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#approveModal">
                                    <i class="fa-solid fa-circle-check me-2"></i>Approve Application
                                </button>
                                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">
                                    <i class="fa-solid fa-circle-xmark me-2"></i>Reject Application
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Approve Modal -->
    <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
    <div class="modal fade" id="approveModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="approve" />
                <input type="hidden" name="inquiry_id" value="<?= $inquiryId ?>" />
                <div class="modal-header bg-emerald-50">
                    <h5 class="modal-title font-bold text-emerald-900"><i class="fas fa-check-circle mr-1"></i> Approve Training Institute</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body space-y-3">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs">
                        Application <strong><?= e($inquiry['inquiry_no']) ?></strong> &bull; <span><?= e($inquiry['city'] . ', ' . $inquiry['state']) ?></span> &bull; Email: <span><?= e($inquiry['email']) ?></span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-semibold">Confirm Institute Name *</label>
                            <input type="text" name="institute_name" required class="form-control" value="<?= e($inquiry['institute_name']) ?>" />
                        </div>
                        <div>
                            <label class="form-label text-xs font-semibold">Unique Centre Code *</label>
                            <input type="text" name="centre_code" required value="<?= e($suggestedCode) ?>" class="form-control font-mono font-bold" />
                        </div>
                        <div>
                            <label class="form-label text-xs font-semibold">Portal Username *</label>
                            <input type="text" name="username" required pattern="[a-z0-9_.\-]{4,50}" class="form-control font-mono" placeholder="e.g., institute_name" autocomplete="off" />
                        </div>
                        <div>
                            <label class="form-label text-xs font-semibold">Temporary Password (10+ chars) *</label>
                            <input type="password" name="temp_password" required class="form-control font-mono" placeholder="Auto-generate or enter manually" autocomplete="new-password" />
                            <div class="text-xs text-slate-500 mt-1">First login requires password change. Leave blank to auto-generate.</div>
                        </div>
                        <div>
                            <label class="form-label text-xs font-semibold">Authorization Date</label>
                            <input type="date" name="authorized_at" value="<?= e(date('Y-m-d')) ?>" class="form-control" />
                        </div>
                        <div>
                            <label class="form-label text-xs font-semibold">Initial Account Status</label>
                            <select name="account_active" class="form-select">
                                <option value="1" selected>Active (Portal Enabled)</option>
                                <option value="0">Inactive (Portal Suspended)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="form-label text-xs font-semibold">Authorized Courses * (select at least one)</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto border border-slate-200 rounded-xl p-3 bg-slate-50">
                            <?php foreach ($allCourses as $c): ?>
                            <label class="flex items-center gap-2 text-xs cursor-pointer">
                                <input type="checkbox" name="course_ids[]" value="<?= (int)$c['id'] ?>" class="form-check-input" />
                                <span><?= e($c['title']) ?> <?= !empty($c['course_code']) ? '(' . e($c['course_code']) . ')' : '' ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check mr-1"></i> Approve &amp; Create Institute Account</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Reject Modal -->
    <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
    <div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="reject" />
                <input type="hidden" name="inquiry_id" value="<?= $inquiryId ?>" />
                <div class="modal-header bg-rose-50">
                    <h5 class="modal-title font-bold text-rose-900">Reject Partner Application</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-sm mb-2">Rejecting application for <strong><?= e($inquiry['institute_name']) ?></strong> (<code class="tbl-code-pill"><?= e($inquiry['inquiry_no']) ?></code>).</p>
                    <label class="form-label text-xs font-semibold">Rejection Reason (Required) *</label>
                    <textarea name="rejection_reason" rows="3" required class="form-control" placeholder="Specify reason for audit record..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>