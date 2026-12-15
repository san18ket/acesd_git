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
$limitRaw = (int)($_GET['limit'] ?? 15);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 15;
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

$appKpiCards = [
    [
        'kpi_key'    => 'all',
        'label'      => 'Total Applications',
        'value'      => (int)($stats['total'] ?? 0),
        'sub'        => 'All partner inquiries',
        'icon'       => 'fa-solid fa-building-circle-check',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
        'selected'   => ($status === 'all'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'all',
    ],
    [
        'kpi_key'    => 'pending',
        'label'      => 'Pending',
        'value'      => (int)($stats['pending'] ?? 0),
        'sub'        => 'New submissions',
        'icon'       => 'fa-solid fa-clock',
        'icon_class' => 'icon-amber',
        'tone'       => 'amber',
        'pulse'      => ((int)($stats['pending'] ?? 0) > 0),
        'selected'   => ($status === 'pending'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'pending',
    ],
    [
        'kpi_key'    => 'under_review',
        'label'      => 'Under Review',
        'value'      => (int)($stats['under_review'] ?? 0),
        'sub'        => 'In evaluation',
        'icon'       => 'fa-solid fa-magnifying-glass',
        'icon_class' => 'icon-sky',
        'tone'       => 'sky',
        'selected'   => ($status === 'under_review'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'under_review',
    ],
    [
        'kpi_key'    => 'approved',
        'label'      => 'Approved',
        'value'      => (int)($stats['approved'] ?? 0),
        'sub'        => 'Authorized centres',
        'icon'       => 'fa-solid fa-circle-check',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'selected'   => ($status === 'approved'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'approved',
    ],
    [
        'kpi_key'    => 'rejected',
        'label'      => 'Rejected',
        'value'      => (int)($stats['rejected'] ?? 0),
        'sub'        => 'Declined applications',
        'icon'       => 'fa-solid fa-circle-xmark',
        'icon_class' => 'icon-rose',
        'tone'       => 'rose',
        'selected'   => ($status === 'rejected'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'rejected',
    ],
];

$appMvPills = [
    ['label' => 'All', 'count' => (int)($stats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Pending', 'count' => (int)($stats['pending'] ?? 0), 'active' => ($status === 'pending'), 'filter_key' => 'status', 'filter_val' => 'pending'],
    ['label' => 'Review', 'count' => (int)($stats['under_review'] ?? 0), 'active' => ($status === 'under_review'), 'filter_key' => 'status', 'filter_val' => 'under_review'],
    ['label' => 'Approved', 'count' => (int)($stats['approved'] ?? 0), 'active' => ($status === 'approved'), 'filter_key' => 'status', 'filter_val' => 'approved'],
    ['label' => 'Rejected', 'count' => (int)($stats['rejected'] ?? 0), 'active' => ($status === 'rejected'), 'filter_key' => 'status', 'filter_val' => 'rejected'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0) + (($dateFrom !== '' || $dateTo !== '') ? 1 : 0);
$appQueryParams = array_merge($filters, ['limit' => $limit]);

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

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('centres/applications.php')) ?>"
         data-reset-url="<?= e(adminUrl('centres/applications.php')) ?>"
         data-default-status="all"
         data-default-limit="15">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>From Date</label>
                <input type="date" id="mvFilterFrom" value="' . e($dateFrom) . '">
            </div>
            <div class="mv-filter-field">
                <label>To Date</label>
                <input type="date" id="mvFilterTo" value="' . e($dateTo) . '">
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Institute Applications',
        'back_url'            => adminUrl('centres/index.php?type=authorised_centre'),
        'action_html'         => '<a href="index.php?type=authorised_centre" class="mv-add-btn"><i class="fa-solid fa-building"></i><span>Centres</span></a>',
        'form_action'         => 'applications.php',
        'search'              => $search,
        'search_placeholder'  => 'Search inquiry no, institute, city…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $appMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Authorized Training Institute Applications',
        'description' => 'Review partner institute applications, verify registration details, approve centres, and issue login credentials.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Centres Management', 'url' => adminUrl('centres/index.php?type=authorised_centre')],
            ['label' => 'Institute Applications'],
        ],
        'actions'     => '<a href="index.php?type=authorised_centre" class="btn btn-outline"><i class="fa-solid fa-building"></i><span>Authorised Centres</span></a><a href="accounts.php" class="btn btn-outline"><i class="fa-solid fa-user-lock"></i><span>Institute Accounts</span></a>',
    ]) ?>

    <?php if ($flashSuccess): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashSuccess) ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashError) ?></div><?php endif; ?>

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

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($appKpiCards, 'listingKpiGrid', 'booking-kpi-grid--5') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="applications.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Inquiry No, institute, contact, email, city…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" title="Application Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
            <option value="under_review" <?= $status === 'under_review' ? 'selected' : '' ?>>Under Review</option>
            <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Approved</option>
            <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
        </select>

        <div class="fbc-actions">
            <button type="button" class="fbc-btn fbc-adv-toggle" id="advFilterToggleBtn" aria-expanded="false" aria-controls="advFilterPanel" title="Date Filters">
                <i class="fa-solid fa-sliders"></i> <span>Filters</span>
            </button>
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Listing">
                <i class="fa-solid fa-rotate-right"></i>
            </button>
            <div id="fbcClearWrapper" style="<?= $activeFilterCount > 0 ? '' : 'display:none;' ?>">
                <button type="button" id="filterClearBtn" class="fbc-btn fbc-btn--clear" title="Clear All Filters">
                    <i class="fa-solid fa-filter-circle-xmark"></i>
                    <span>Clear (<?= $activeFilterCount ?>)</span>
                </button>
            </div>
        </div>

        <div class="fbc-adv-panel" id="advFilterPanel">
            <input type="date" name="date_from" class="fbc-date" data-mobile-sync="mvFilterFrom" value="<?= e($dateFrom) ?>" title="From Date" />
            <input type="date" name="date_to" class="fbc-date" data-mobile-sync="mvFilterTo" value="<?= e($dateTo) ?>" title="To Date" />
        </div>
    </form>

    <!-- Listing Section -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Partner Applications', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Partner Applications Found',
                'No institute authorization inquiries match your selected filters.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-building-circle-check'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Application ID</th>
                            <th>Institute</th>
                            <th class="col-priority-2">Applicant</th>
                            <th class="col-priority-3">City</th>
                            <th>Status</th>
                            <th class="col-priority-3">Submitted</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $st = (string)$r['status'];
                            $pillCls = match ($st) {
                                'approved'     => 'is-active',
                                'rejected'     => 'is-inactive',
                                'under_review' => 'is-info',
                                default        => 'is-warning',
                            };
                            $sugUser = generateSuggestedInstituteUsername((string)$r['institute_name'], $suggestedCode);
                        ?>
                        <tr>
                            <td class="font-mono text-xs font-bold text-[#082038]" title="<?= !empty($r['approved_centre_code']) ? 'Centre: ' . e($r['approved_centre_code']) : '' ?>"><?= e($r['inquiry_no']) ?></td>
                            <td class="font-semibold text-[#082038]" title="<?= e($r['institute_name'] . ' | ' . $r['institute_type'] . (!empty($r['registration_no']) ? ' | Reg: ' . $r['registration_no'] : '')) ?>"><?= e($r['institute_name']) ?></td>
                            <td class="col-priority-2 text-slate-700" title="<?= e($r['contact_person'] . ' | ' . $r['mobile'] . ' | ' . $r['email']) ?>"><?= e($r['contact_person']) ?></td>
                            <td class="col-priority-3 text-xs text-slate-600" title="<?= e($r['city'] . ', ' . $r['state'] . ' - ' . $r['pincode']) ?>"><?= e($r['city']) ?>, <?= e($r['state']) ?></td>
                            <td title="<?= !empty($r['rejection_reason']) ? e($r['rejection_reason']) : '' ?>">
                                <span class="cust-toggle-pill <?= $pillCls ?>"><?= e($st === 'under_review' ? 'Under Review' : ucfirst($st)) ?></span>
                            </td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <button type="button" class="action-dropdown-item view" data-bs-toggle="modal" data-bs-target="#viewAppModal" data-app='<?= e(json_encode($r)) ?>'><i class="fas fa-eye"></i> <span>View Application</span></button>
                                <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <?php if ($st === 'pending'): ?>
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                        <input type="hidden" name="action" value="mark_review" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                        <button type="submit" class="action-dropdown-item view"><i class="fas fa-search"></i> <span>Mark Under Review</span></button>
                                    </form>
                                    <?php endif; ?>
                                    <button type="button" class="action-dropdown-item success"
                                        data-bs-toggle="modal" data-bs-target="#approveAppModal"
                                        data-id="<?= (int)$r['id'] ?>"
                                        data-inquiry-no="<?= e($r['inquiry_no']) ?>"
                                        data-name="<?= e($r['institute_name']) ?>"
                                        data-email="<?= e($r['email']) ?>"
                                        data-city="<?= e($r['city'] . ', ' . $r['state']) ?>"
                                        data-sug-user="<?= e($sugUser) ?>"><i class="fas fa-check-circle"></i> <span>Approve Application</span></button>
                                    <button type="button" class="action-dropdown-item danger"
                                        data-bs-toggle="modal" data-bs-target="#rejectAppModal"
                                        data-id="<?= (int)$r['id'] ?>"
                                        data-name="<?= e($r['institute_name']) ?>"><i class="fas fa-times-circle"></i> <span>Reject Application</span></button>
                                <?php elseif ($st === 'approved' && !empty($r['centre_id'])): ?>
                                    <a href="details.php?id=<?= (int)$r['centre_id'] ?>" class="action-dropdown-item success"><i class="fas fa-building"></i> <span>Open Institute</span></a>
                                <?php endif; ?>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $r):
                    $st = (string)$r['status'];
                    $pillCls = match ($st) {
                        'approved'     => 'is-active',
                        'rejected'     => 'is-inactive',
                        'under_review' => 'is-info',
                        default        => 'is-warning',
                    };
                    $sugUser = generateSuggestedInstituteUsername((string)$r['institute_name'], $suggestedCode);
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($r['institute_name']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($r['inquiry_no']) ?> &bull; <?= e($r['city']) ?>, <?= e($r['state']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Contact</span>
                                <span class="mv-meta-val truncate"><?= e($r['contact_person']) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Mobile</span>
                                <span class="mv-meta-val"><?= e($r['mobile']) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <button type="button" class="action-dropdown-item view" data-bs-toggle="modal" data-bs-target="#viewAppModal" data-app='<?= e(json_encode($r)) ?>'><i class="fas fa-eye"></i> <span>View Application</span></button>
                            <?php if (in_array($st, ['pending', 'under_review'], true)): ?>
                                <div class="action-dropdown-divider"></div>
                                <?php if ($st === 'pending'): ?>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                    <input type="hidden" name="action" value="mark_review" />
                                    <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                    <button type="submit" class="action-dropdown-item view"><i class="fas fa-search"></i> <span>Mark Under Review</span></button>
                                </form>
                                <?php endif; ?>
                                <button type="button" class="action-dropdown-item success" data-bs-toggle="modal" data-bs-target="#approveAppModal"
                                    data-id="<?= (int)$r['id'] ?>" data-inquiry-no="<?= e($r['inquiry_no']) ?>"
                                    data-name="<?= e($r['institute_name']) ?>" data-email="<?= e($r['email']) ?>"
                                    data-city="<?= e($r['city'] . ', ' . $r['state']) ?>" data-sug-user="<?= e($sugUser) ?>"><i class="fas fa-check-circle"></i> <span>Approve Application</span></button>
                                <button type="button" class="action-dropdown-item danger" data-bs-toggle="modal" data-bs-target="#rejectAppModal"
                                    data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['institute_name']) ?>"><i class="fas fa-times-circle"></i> <span>Reject Application</span></button>
                            <?php elseif ($st === 'approved' && !empty($r['centre_id'])): ?>
                                <a href="details.php?id=<?= (int)$r['centre_id'] ?>" class="action-dropdown-item success"><i class="fas fa-building"></i> <span>Open Institute</span></a>
                            <?php endif; ?>
                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('applications.php', $appQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'application(s)') ?>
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
