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
    <style>
        .app-detail-section { margin-bottom: 1.5rem; }
        .app-detail-label { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; font-weight: 600; margin-bottom: 0.25rem; }
        .app-detail-value { font-size: 0.9rem; color: #1e293b; }
        .app-detail-value.mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; }
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem; }
        .info-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1rem; }
        .status-badge { display: inline-flex; align-items: center; gap: 0.375rem; padding: 0.375rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; text-transform: capitalize; }
        .status-badge.is-active { background: #dcfce7; color: #166534; }
        .status-badge.is-inactive { background: #fee2e2; color: #991b1b; }
        .status-badge.is-info { background: #dbeafe; color: #1e40af; }
        .status-badge.is-warning { background: #fef3c7; color: #92400e; }
        .doc-link { display: inline-flex; align-items: center; gap: 0.375rem; color: #002d54; font-weight: 600; font-size: 0.825rem; text-decoration: none; }
        .doc-link:hover { color: #00478a; text-decoration: underline; }
        .modal-header.bg-emerald-50 { background: #f0fdf4; border-bottom: 1px solid #bbf7d0; }
        .modal-header.bg-rose-50 { background: #fdf2f2; border-bottom: 1px solid #fecaca; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
    <?= renderListingMobileHeader([
        'title'       => e($inquiry['institute_name']),
        'back_url'    => adminUrl('centres/applications.php'),
        'action_html' => '',
        'show_search' => false,
    ]) ?>

    <?php
    $hdrActions = '';
    if (!empty($inquiry['centre_id']) && userCanAccess('centres_manage')) {
        $hdrActions .= '<a href="details.php?id=' . (int)$inquiry['centre_id'] . '" class="btn btn-primary"><i class="fa-solid fa-building"></i><span>Open Institute</span></a>';
    }
    $hdrActions .= '<a href="applications.php" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i><span>Back to Applications</span></a>';

    echo renderListingPageHeader([
        'title'       => e($inquiry['institute_name']),
        'description' => 'Inquiry No: ' . e($inquiry['inquiry_no']) . ' • Status: ' . e($statusLabel),
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Centres Management', 'url' => adminUrl('centres/index.php?type=authorised_centre')],
            ['label' => 'Institute Applications', 'url' => adminUrl('centres/applications.php')],
            ['label' => e($inquiry['inquiry_no'])],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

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

    <?php if ($credBannerData): ?>
    <div class="glass-card mb-4 border-2 border-emerald-400 bg-emerald-50">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h5 class="font-bold text-emerald-900 mb-1"><i class="fas fa-key mr-1"></i> Authorized Partner Credentials Created (Shown Once)</h5>
                <p class="text-xs text-emerald-800 mb-2">Deliver these initial credentials securely to <strong><?= e($credBannerData['centre_name']) ?></strong>. First login will require a mandatory password change.</p>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-2 text-xs">
                    <div class="bg-white rounded-lg p-2 border border-emerald-200">
                        <div class="text-slate-500">Centre Code</div>
                        <div class="font-mono font-bold text-slate-900"><?= e($credBannerData['centre_code']) ?></div>
                    </div>
                    <div class="bg-white rounded-lg p-2 border border-emerald-200">
                        <div class="text-slate-500">Authorization Ref</div>
                        <div class="font-mono font-bold text-slate-900"><?= e($credBannerData['authorization_ref']) ?></div>
                    </div>
                    <div class="bg-white rounded-lg p-2 border border-emerald-200">
                        <div class="text-slate-500">Username</div>
                        <div class="font-mono font-bold text-slate-900"><?= e($credBannerData['username']) ?></div>
                    </div>
                    <div class="bg-white rounded-lg p-2 border border-emerald-200">
                        <div class="text-slate-500">Temporary Password</div>
                        <div class="font-mono font-bold text-rose-700"><?= e($credBannerData['temp_password']) ?></div>
                    </div>
                </div>
            </div>
            <a href="details.php?id=<?= (int)$credBannerData['centre_id'] ?>" class="btn btn-sm btn-success">Open Institute Details</a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Status Header Card -->
    <div class="glass-card mb-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-3 mb-2">
                    <span class="status-badge <?= $statusPillClass ?>"><?= e($statusLabel) ?></span>
                    <code class="tbl-code-pill font-bold text-sm"><?= e($inquiry['inquiry_no']) ?></code>
                    <?php if (!empty($inquiry['centre_id'])): ?>
                        <span class="badge bg-emerald-100 text-emerald-800">Approved as Centre</span>
                    <?php endif; ?>
                </div>
                <p class="text-slate-600 text-sm mb-0">Submitted on <?= e(date('d M Y, h:i A', strtotime((string)$inquiry['created_at']))) ?></p>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
                    <?php if ($st === 'pending'): ?>
                    <button type="button" class="btn btn-info" data-bs-toggle="modal" data-bs-target="#markReviewModal">
                        <i class="fas fa-search mr-1"></i> Mark Under Review
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#approveModal">
                        <i class="fas fa-check-circle mr-1"></i> Approve Application
                    </button>
                    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">
                        <i class="fas fa-times-circle mr-1"></i> Reject Application
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Left Column: Institute Details -->
        <div class="lg:col-span-2 space-y-4">
            <!-- Institute Identity -->
            <section class="glass-card app-detail-section">
                <h5 class="font-bold mb-3 flex items-center gap-2"><i class="fas fa-building text-sky-600"></i> Institute Identity</h5>
                <div class="info-grid">
                    <div class="info-card">
                        <div class="app-detail-label">Institute Name</div>
                        <div class="app-detail-value font-semibold"><?= e($inquiry['institute_name']) ?></div>
                    </div>
                    <div class="info-card">
                        <div class="app-detail-label">Institute Type</div>
                        <div class="app-detail-value"><?= e($inquiry['institute_type']) ?></div>
                    </div>
                    <div class="info-card">
                        <div class="app-detail-label">Registration No.</div>
                        <div class="app-detail-value mono"><?= e($inquiry['registration_no'] ?: '—') ?></div>
                    </div>
                    <div class="info-card">
                        <div class="app-detail-label">Website</div>
                        <div class="app-detail-value"><?= !empty($inquiry['website']) ? '<a href="' . e($inquiry['website']) . '" target="_blank" class="doc-link"><i class="fas fa-external-link-alt"></i> ' . e($inquiry['website']) . '</a>' : '—' ?></div>
                    </div>
                </div>
            </section>

            <!-- Contact Information -->
            <section class="glass-card app-detail-section">
                <h5 class="font-bold mb-3 flex items-center gap-2"><i class="fas fa-user-tie text-sky-600"></i> Contact &amp; Owner Information</h5>
                <div class="flex flex-col sm:flex-row items-start gap-4">
                    <div class="shrink-0">
                        <?php if (!empty($inquiry['owner_photo'])): ?>
                            <img src="<?= e(adminUrl('centres/photo.php?inq_id=' . $inquiryId)) ?>" alt="Institute Owner Photograph" class="w-20 h-20 rounded-2xl object-cover border border-slate-200 shadow-sm" />
                        <?php else: ?>
                            <div class="w-20 h-20 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400">
                                <i class="fas fa-user-tie text-2xl"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="info-grid flex-1 w-full">
                        <div class="info-card">
                            <div class="app-detail-label">Contact Person / Owner</div>
                            <div class="app-detail-value font-semibold"><?= e($inquiry['contact_person']) ?></div>
                        </div>
                        <div class="info-card">
                            <div class="app-detail-label">Mobile</div>
                            <div class="app-detail-value mono"><a href="tel:<?= e($inquiry['mobile']) ?>" class="doc-link"><?= e($inquiry['mobile']) ?></a></div>
                        </div>
                        <div class="info-card">
                            <div class="app-detail-label">Email</div>
                            <div class="app-detail-value"><a href="mailto:<?= e($inquiry['email']) ?>" class="doc-link"><?= e($inquiry['email']) ?></a></div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Address -->
            <section class="glass-card app-detail-section">
                <h5 class="font-bold mb-3 flex items-center gap-2"><i class="fas fa-map-marker-alt text-sky-600"></i> Address</h5>
                <div class="info-grid">
                    <div class="info-card lg:col-span-2">
                        <div class="app-detail-label">Full Address</div>
                        <div class="app-detail-value">
                            <?= e($inquiry['address']) ?><br>
                            <?= e($inquiry['city']) ?>, <?= e($inquiry['state']) ?> - <?= e($inquiry['pincode']) ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Message / Additional Info -->
            <?php if (!empty($inquiry['message'])): ?>
            <section class="glass-card app-detail-section">
                <h5 class="font-bold mb-3 flex items-center gap-2"><i class="fas fa-comment-alt text-sky-600"></i> Message from Applicant</h5>
                <div class="bg-slate-50 rounded-xl p-3 border border-slate-200">
                    <p class="text-slate-700 text-sm whitespace-pre-wrap mb-0"><?= e($inquiry['message']) ?></p>
                </div>
            </section>
            <?php endif; ?>
        </div>

        <!-- Right Column: Actions & Review Info -->
        <div class="space-y-4">
            <!-- Quick Actions -->
            <section class="glass-card">
                <h5 class="font-bold mb-3 flex items-center gap-2"><i class="fas fa-bolt text-amber-600"></i> Quick Actions</h5>
                <div class="space-y-2">
                    <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
                        <?php if ($st === 'pending'): ?>
                        <button type="button" class="btn btn-outline-info w-100" data-bs-toggle="modal" data-bs-target="#markReviewModal">
                            <i class="fas fa-search mr-1"></i> Mark Under Review
                        </button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#approveModal">
                            <i class="fas fa-check-circle mr-1"></i> Approve Application
                        </button>
                        <button type="button" class="btn btn-danger w-100" data-bs-toggle="modal" data-bs-target="#rejectModal">
                            <i class="fas fa-times-circle mr-1"></i> Reject Application
                        </button>
                    <?php elseif ($st === 'approved' && !empty($inquiry['centre_id'])): ?>
                        <a href="details.php?id=<?= (int)$inquiry['centre_id'] ?>" class="btn btn-primary w-100">
                            <i class="fas fa-building mr-1"></i> Open Institute Portal
                        </a>
                        <a href="edit.php?id=<?= (int)$inquiry['centre_id'] ?>" class="btn btn-outline w-100">
                            <i class="fas fa-pen mr-1"></i> Edit Institute Profile
                        </a>
                    <?php else: ?>
                        <div class="text-center py-2 text-slate-500 text-sm">
                            <i class="fas fa-info-circle mr-1"></i> No actions available for this status
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Review Information -->
            <?php if (in_array($st, ['under_review', 'approved', 'rejected'], true)): ?>
            <section class="glass-card">
                <h5 class="font-bold mb-3 flex items-center gap-2"><i class="fas fa-clipboard-check text-emerald-600"></i> Review Information</h5>
                <div class="info-grid">
                    <div class="info-card">
                        <div class="app-detail-label">Reviewed By</div>
                        <div class="app-detail-value font-medium"><?= e($reviewerName) ?></div>
                    </div>
                    <div class="info-card">
                        <div class="app-detail-label">Reviewed At</div>
                        <div class="app-detail-value mono"><?= !empty($inquiry['reviewed_at']) ? e(date('d M Y, h:i A', strtotime((string)$inquiry['reviewed_at']))) : '—' ?></div>
                    </div>
                    <?php if (!empty($inquiry['review_notes'])): ?>
                    <div class="info-card lg:col-span-2">
                        <div class="app-detail-label">Review Notes</div>
                        <div class="app-detail-value">
                            <div class="bg-slate-50 rounded-xl p-2 border border-slate-200">
                                <p class="text-slate-700 text-sm whitespace-pre-wrap mb-0"><?= e($inquiry['review_notes']) ?></p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($st === 'rejected' && !empty($inquiry['rejection_reason'])): ?>
                    <div class="info-card lg:col-span-2">
                        <div class="app-detail-label">Rejection Reason</div>
                        <div class="app-detail-value">
                            <div class="bg-rose-50 rounded-xl p-2 border border-rose-200">
                                <p class="text-rose-800 text-sm whitespace-pre-wrap mb-0"><?= e($inquiry['rejection_reason']) ?></p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- Centre Information (if approved) -->
            <?php if (!empty($inquiry['centre_id']) && $centre): ?>
            <section class="glass-card">
                <h5 class="font-bold mb-3 flex items-center gap-2"><i class="fas fa-certificate text-emerald-600"></i> Approved Centre Details</h5>
                <div class="info-grid">
                    <div class="info-card">
                        <div class="app-detail-label">Centre Code</div>
                        <div class="app-detail-value mono font-bold"><?= e($centre['centre_code'] ?? '—') ?></div>
                    </div>
                    <div class="info-card">
                        <div class="app-detail-label">Authorization Ref</div>
                        <div class="app-detail-value mono font-bold"><?= e($centre['authorization_ref'] ?? '—') ?></div>
                    </div>
                    <div class="info-card">
                        <div class="app-detail-label">Authorized Date</div>
                        <div class="app-detail-value mono"><?= !empty($centre['authorized_at']) ? e(date('d M Y', strtotime((string)$centre['authorized_at']))) : '—' ?></div>
                    </div>
                    <div class="info-card">
                        <div class="app-detail-label">Auth Status</div>
                        <div class="app-detail-value">
                            <span class="status-badge <?= $centre['auth_status'] === 'active' ? 'is-active' : ($centre['auth_status'] === 'suspended' ? 'is-info' : 'is-inactive') ?>">
                                <?= e(ucfirst((string)$centre['auth_status'])) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </section>
            <?php endif; ?>
        </div>
    </div>
    </div>

    <!-- Mark Under Review Modal -->
    <?php if ($st === 'pending'): ?>
    <div class="modal fade" id="markReviewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="mark_review" />
                <input type="hidden" name="inquiry_id" value="<?= $inquiryId ?>" />
                <div class="modal-header bg-sky-50">
                    <h5 class="modal-title font-bold text-sky-900"><i class="fas fa-search mr-1"></i> Mark Under Review</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-sm mb-3">Mark application <strong><?= e($inquiry['inquiry_no']) ?></strong> for <strong><?= e($inquiry['institute_name']) ?></strong> as Under Review.</p>
                    <div>
                        <label class="form-label text-xs font-semibold">Review Notes (Optional)</label>
                        <textarea name="review_notes" rows="3" class="form-control" placeholder="Internal notes for the review team..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info"><i class="fas fa-search mr-1"></i> Mark Under Review</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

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
                        Application <strong><?= e($inquiry['inquiry_no']) ?></strong> • <span><?= e($inquiry['city'] . ', ' . $inquiry['state']) ?></span> • Email: <span><?= e($inquiry['email']) ?></span>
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