<?php
declare(strict_types=1);

$requiredPermission = 'institute_applications_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = getPdo();
$allCourses = $pdo->query("SELECT `id`, COALESCE(NULLIF(`title`, ''), `name`) AS `title`, `course_code`, `status` FROM `courses` WHERE `status` = 1 AND `is_active` = 1 ORDER BY `title` ASC")->fetchAll();

// Handle POST Actions: mark_review, approve, reject
$approvedCredentialsBanner = flashGet('inst_approved_credentials');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string)($_POST['csrf_token'] ?? '');
    if (!verifyCsrfToken($csrfToken)) {
        flashSet('inst_app_error', 'Security token invalid or expired.');
        header('Location: applications.php');
        exit;
    }

    $action    = (string)($_POST['action'] ?? '');
    $inquiryId = (int)($_POST['inquiry_id'] ?? 0);
    $adminId   = (int)($_SESSION['admin_id'] ?? 0);

    if ($action === 'mark_review' && $inquiryId > 0) {
        $res = markInstituteInquiryUnderReview($inquiryId, $adminId, trim((string)($_POST['review_notes'] ?? '')));
        if (!empty($res['success'])) {
            flashSet('inst_app_success', 'Application marked Under Review.');
        } else {
            flashSet('inst_app_error', (string)($res['message'] ?? 'Unable to update application status.'));
        }
    } elseif ($action === 'reject' && $inquiryId > 0) {
        $reason = trim((string)($_POST['rejection_reason'] ?? ''));
        $res    = rejectInstituteInquiry($inquiryId, $adminId, $reason);
        if (!empty($res['success'])) {
            flashSet('inst_app_success', 'Partner application rejected.');
        } else {
            flashSet('inst_app_error', (string)($res['message'] ?? 'Unable to reject application.'));
        }
    } elseif ($action === 'approve' && $inquiryId > 0) {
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
        } else {
            flashSet('inst_app_error', (string)($res['message'] ?? 'Unable to approve application.'));
        }
    }

    header('Location: applications.php');
    exit;
}

$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = 15;
$status   = trim((string)($_GET['status'] ?? 'all'));
$search   = trim((string)($_GET['search'] ?? ''));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo   = trim((string)($_GET['date_to'] ?? ''));

$filters = [
    'status'    => $status,
    'search'    => $search,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
];

$stats      = getInstituteInquiryStats();
$list       = listInstituteInquiries($filters, $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$suggestedCode = generateAuthorisedCentreCode($pdo);
$suggestedPwd  = generateSecureTempPassword(12);

$flashSuccess = flashGet('inst_app_success');
$flashError   = flashGet('inst_app_error');
$csrf         = ensureCsrfToken();

$credBannerData = null;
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
    <title>Institute Applications — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase" style="letter-spacing:.08em;">Centres Management</div>
            <h1 class="page-title">Authorized Training Institute Applications</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="index.php?type=authorised_centre" class="btn btn-outline-primary"><i class="fas fa-building mr-1"></i> Authorised Centres</a>
            <a href="accounts.php" class="btn btn-outline-secondary"><i class="fas fa-user-lock mr-1"></i> Institute Accounts</a>
        </div>
    </div>

    <?php if ($flashSuccess): ?><div class="alert alert-success rounded-2xl"><?= e($flashSuccess) ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="alert alert-danger rounded-2xl"><?= e($flashError) ?></div><?php endif; ?>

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

    <!-- KPI Row -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-4">
        <a href="applications.php" class="glass-card p-3 block no-underline">
            <div class="text-xs text-slate-500 font-semibold">Total Applications</div>
            <div class="text-2xl font-bold text-slate-900 mt-1"><?= (int)$stats['total'] ?></div>
        </a>
        <a href="applications.php?status=pending" class="glass-card p-3 block no-underline">
            <div class="text-xs text-amber-600 font-semibold">Pending</div>
            <div class="text-2xl font-bold text-amber-700 mt-1"><?= (int)$stats['pending'] ?></div>
        </a>
        <a href="applications.php?status=under_review" class="glass-card p-3 block no-underline">
            <div class="text-xs text-sky-600 font-semibold">Under Review</div>
            <div class="text-2xl font-bold text-sky-700 mt-1"><?= (int)$stats['under_review'] ?></div>
        </a>
        <a href="applications.php?status=approved" class="glass-card p-3 block no-underline">
            <div class="text-xs text-emerald-600 font-semibold">Approved</div>
            <div class="text-2xl font-bold text-emerald-700 mt-1"><?= (int)$stats['approved'] ?></div>
        </a>
        <a href="applications.php?status=rejected" class="glass-card p-3 block no-underline">
            <div class="text-xs text-rose-600 font-semibold">Rejected</div>
            <div class="text-2xl font-bold text-rose-700 mt-1"><?= (int)$stats['rejected'] ?></div>
        </a>
    </div>

    <!-- Filters -->
    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-4">
                <label class="form-label text-xs font-semibold">Search</label>
                <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Inquiry No., institute, contact, email, city..." />
            </div>
            <div class="md:col-span-2">
                <label class="form-label text-xs font-semibold">Status</label>
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="under_review" <?= $status === 'under_review' ? 'selected' : '' ?>>Under Review</option>
                    <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label text-xs font-semibold">From Date</label>
                <input type="date" name="date_from" class="form-control" value="<?= e($dateFrom) ?>" />
            </div>
            <div class="md:col-span-2">
                <label class="form-label text-xs font-semibold">To Date</label>
                <input type="date" name="date_to" class="form-control" value="<?= e($dateTo) ?>" />
            </div>
            <div class="md:col-span-2 flex gap-2">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;">Filter</button>
                <a href="applications.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Table + Mobile Cards -->
    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No partner applications found for the selected filters.</div>
        <?php else: ?>
            <div class="table-responsive hidden md:block">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Application</th>
                            <th>Institute</th>
                            <th>Contact</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $st = (string)$r['status'];
                            $badgeCls = match ($st) {
                                'approved'     => 'bg-emerald-100 text-emerald-800',
                                'rejected'     => 'bg-rose-100 text-rose-800',
                                'under_review' => 'bg-sky-100 text-sky-800',
                                default        => 'bg-amber-100 text-amber-800',
                            };
                            $sugUser = generateSuggestedInstituteUsername((string)$r['institute_name'], $suggestedCode);
                        ?>
                        <tr>
                            <td>
                                <span class="font-mono font-bold text-slate-800 text-xs"><?= e($r['inquiry_no']) ?></span>
                                <?php if (!empty($r['approved_centre_code'])): ?>
                                    <div class="font-mono text-xs text-sky-700 mt-1"><?= e($r['approved_centre_code']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="font-semibold text-slate-900"><?= e($r['institute_name']) ?></div>
                                <div class="text-xs text-slate-500"><?= e($r['institute_type']) ?><?= !empty($r['registration_no']) ? ' • Reg: ' . e($r['registration_no']) : '' ?></div>
                            </td>
                            <td>
                                <div class="text-sm font-medium"><?= e($r['contact_person']) ?></div>
                                <div class="text-xs text-slate-500"><?= e($r['mobile']) ?> • <?= e($r['email']) ?></div>
                            </td>
                            <td>
                                <div class="text-sm"><?= e($r['city']) ?>, <?= e($r['state']) ?></div>
                                <div class="text-xs text-slate-500">PIN: <?= e($r['pincode']) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $badgeCls ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></span>
                                <?php if ($st === 'rejected' && !empty($r['rejection_reason'])): ?>
                                    <div class="text-xs text-rose-700 mt-1"><?= e(mb_strimwidth((string)$r['rejection_reason'], 0, 50, '...')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-xs text-slate-600"><?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></td>
                            <td class="text-end">
                                <div class="inline-flex flex-wrap gap-1 justify-end">
                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                        data-bs-toggle="modal" data-bs-target="#viewAppModal"
                                        data-app='<?= e(json_encode($r)) ?>'>Details</button>
                                    <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
                                        <?php if ($st === 'pending'): ?>
                                        <form method="POST" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                            <input type="hidden" name="action" value="mark_review" />
                                            <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                            <button type="submit" class="btn btn-sm btn-outline-info">Review</button>
                                        </form>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-success"
                                            data-bs-toggle="modal" data-bs-target="#approveAppModal"
                                            data-id="<?= (int)$r['id'] ?>"
                                            data-inquiry-no="<?= e($r['inquiry_no']) ?>"
                                            data-name="<?= e($r['institute_name']) ?>"
                                            data-email="<?= e($r['email']) ?>"
                                            data-city="<?= e($r['city'] . ', ' . $r['state']) ?>"
                                            data-sug-user="<?= e($sugUser) ?>">Approve</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal" data-bs-target="#rejectAppModal"
                                            data-id="<?= (int)$r['id'] ?>"
                                            data-name="<?= e($r['institute_name']) ?>">Reject</button>
                                    <?php elseif ($st === 'approved' && !empty($r['centre_id'])): ?>
                                        <a href="details.php?id=<?= (int)$r['centre_id'] ?>" class="btn btn-sm btn-outline-primary">Institute</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Cards -->
            <div class="grid gap-3 md:hidden">
                <?php foreach ($rows as $r):
                    $st = (string)$r['status'];
                    $sugUser = generateSuggestedInstituteUsername((string)$r['institute_name'], $suggestedCode);
                ?>
                <div class="border border-slate-200 rounded-2xl p-4 bg-white">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-mono text-xs text-slate-500"><?= e($r['inquiry_no']) ?></div>
                            <div class="font-bold text-slate-900"><?= e($r['institute_name']) ?></div>
                        </div>
                        <span class="badge bg-slate-100 text-slate-800"><?= e(ucwords(str_replace('_', ' ', $st))) ?></span>
                    </div>
                    <div class="text-xs text-slate-600 mt-2">
                        <div><?= e($r['contact_person']) ?> • <?= e($r['mobile']) ?></div>
                        <div><?= e($r['city']) ?>, <?= e($r['state']) ?></div>
                    </div>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#viewAppModal" data-app='<?= e(json_encode($r)) ?>'>Details</button>
                        <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#approveAppModal"
                            data-id="<?= (int)$r['id'] ?>" data-inquiry-no="<?= e($r['inquiry_no']) ?>"
                            data-name="<?= e($r['institute_name']) ?>" data-email="<?= e($r['email']) ?>"
                            data-city="<?= e($r['city'] . ', ' . $r['state']) ?>" data-sug-user="<?= e($sugUser) ?>">Approve</button>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectAppModal"
                            data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['institute_name']) ?>">Reject</button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
            <nav class="mt-4 flex justify-center gap-1">
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="applications.php?<?= e(http_build_query(array_merge($filters, ['page' => $p]))) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- View Details Modal -->
    <div class="modal fade" id="viewAppModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Application Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="viewAppBody"></div>
            </div>
        </div>
    </div>

    <!-- Approve Modal -->
    <div class="modal fade" id="approveAppModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="approve" />
                <input type="hidden" name="inquiry_id" id="appApproveId" value="" />
                <div class="modal-header bg-emerald-50">
                    <h5 class="modal-title font-bold text-emerald-900"><i class="fas fa-check-circle mr-1"></i> Approve Training Institute</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body space-y-3">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs">
                        Application <strong id="appApproveInqNo"></strong> • <span id="appApproveCity"></span> • Email: <span id="appApproveEmail"></span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-semibold">Confirm Institute Name *</label>
                            <input type="text" name="institute_name" id="appApproveName" required class="form-control" />
                        </div>
                        <div>
                            <label class="form-label text-xs font-semibold">Unique Centre Code *</label>
                            <input type="text" name="centre_code" id="appApproveCode" required value="<?= e($suggestedCode) ?>" class="form-control font-mono font-bold" />
                        </div>
                        <div>
                            <label class="form-label text-xs font-semibold">Portal Username *</label>
                            <input type="text" name="username" id="appApproveUsername" required pattern="[a-z0-9_.\-]{4,50}" class="form-control font-mono" />
                        </div>
                        <div>
                            <label class="form-label text-xs font-semibold">Temporary Password (10+ chars) *</label>
                            <input type="text" name="temp_password" id="appApprovePwd" required value="<?= e($suggestedPwd) ?>" class="form-control font-mono" />
                            <div class="text-xs text-slate-500 mt-1">First login requires password change.</div>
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

    <!-- Reject Modal -->
    <div class="modal fade" id="rejectAppModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="reject" />
                <input type="hidden" name="inquiry_id" id="appRejectId" value="" />
                <div class="modal-header bg-rose-50">
                    <h5 class="modal-title font-bold text-rose-900">Reject Partner Application</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-sm mb-2">Rejecting application for <strong id="appRejectName"></strong>.</p>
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

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    document.getElementById('viewAppModal')?.addEventListener('show.bs.modal', function(ev) {
        const raw = ev.relatedTarget?.getAttribute('data-app');
        if (!raw) return;
        const app = JSON.parse(raw);
        const body = document.getElementById('viewAppBody');
        const rows = [
            ['Reference No.', app.inquiry_no],
            ['Institute Name', app.institute_name],
            ['Type', app.institute_type],
            ['Registration No.', app.registration_no || '-'],
            ['Contact Person', app.contact_person],
            ['Mobile', app.mobile],
            ['Email', app.email],
            ['Address', [app.address, app.city, app.state, app.pincode].filter(Boolean).join(', ')],
            ['Website', app.website || '-'],
            ['Message', app.message || '-'],
            ['Status', app.status],
            ['Rejection Reason', app.rejection_reason || '-'],
        ];
        body.innerHTML = '<div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm">' +
            rows.map(([k, v]) => `<div class="p-2 bg-slate-50 rounded"><div class="text-xs text-slate-500">${k}</div><div class="font-semibold">${String(v ?? '').replace(/[<>&"]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]))}</div></div>`).join('') +
            '</div>';
    });

    document.getElementById('approveAppModal')?.addEventListener('show.bs.modal', function(ev) {
        const btn = ev.relatedTarget;
        document.getElementById('appApproveId').value = btn.getAttribute('data-id') || '';
        document.getElementById('appApproveInqNo').textContent = btn.getAttribute('data-inquiry-no') || '';
        document.getElementById('appApproveName').value = btn.getAttribute('data-name') || '';
        document.getElementById('appApproveEmail').textContent = btn.getAttribute('data-email') || '';
        document.getElementById('appApproveCity').textContent = btn.getAttribute('data-city') || '';
        document.getElementById('appApproveUsername').value = btn.getAttribute('data-sug-user') || '';
    });

    document.getElementById('rejectAppModal')?.addEventListener('show.bs.modal', function(ev) {
        const btn = ev.relatedTarget;
        document.getElementById('appRejectId').value = btn.getAttribute('data-id') || '';
        document.getElementById('appRejectName').textContent = btn.getAttribute('data-name') || '';
    });
    </script>
</body>
</html>
