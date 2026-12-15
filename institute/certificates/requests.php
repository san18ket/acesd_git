<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('certificates/requests.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_creqs_err', 'Security token invalid or expired.');
    } else {
        $reqId = (int)($_POST['request_id'] ?? 0);
        if ((string)($_POST['action'] ?? '') === 'resubmit' && $reqId > 0) {
            $res = resubmitCorrectedCertificateRequest(
                $reqId,
                INSTITUTE_CENTRE_ID,
                $_POST,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            flashSet(!empty($res['success']) ? 'inst_creqs_ok' : 'inst_creqs_err', (string)($res['message'] ?? 'Updated.'));
        }
    }
    header('Location: ' . instituteUrl('certificates/requests.php'));
    exit;
}

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$status   = trim((string)($_GET['status'] ?? 'all'));
$search   = trim((string)($_GET['search'] ?? ''));

$list = listCertificateRequests([
    'centre_id' => INSTITUTE_CENTRE_ID,
    'status'    => $status,
    'search'    => $search,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

// Real DB stats strictly isolated to INSTITUTE_CENTRE_ID
$crStatsStmt = getPdo()->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `status` = 'pending' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN `status` = 'correction_required' THEN 1 ELSE 0 END) AS corr_cnt,
        SUM(CASE WHEN `status` = 'approved' THEN 1 ELSE 0 END) AS app_cnt,
        SUM(CASE WHEN `status` = 'issued' THEN 1 ELSE 0 END) AS issued_cnt
    FROM `certificate_requests`
    WHERE `centre_id` = :cid
");
$crStatsStmt->execute([':cid' => INSTITUTE_CENTRE_ID]);
$crStats = $crStatsStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'pending_cnt' => 0, 'corr_cnt' => 0, 'app_cnt' => 0, 'issued_cnt' => 0];

$icrKpiCards = [
    ['kpi_key' => 'all', 'label' => 'All Requests', 'value' => (int)($crStats['total'] ?? 0), 'sub' => 'Submitted by institute', 'icon' => 'fa-solid fa-file-signature', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'pending', 'label' => 'Pending Review', 'value' => (int)($crStats['pending_cnt'] ?? 0), 'sub' => 'Awaiting ACESD decision', 'icon' => 'fa-solid fa-clock', 'icon_class' => 'icon-amber', 'tone' => 'amber', 'selected' => ($status === 'pending'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'pending'],
    ['kpi_key' => 'correction', 'label' => 'Correction Required', 'value' => (int)($crStats['corr_cnt'] ?? 0), 'sub' => 'Action required', 'icon' => 'fa-solid fa-triangle-exclamation', 'icon_class' => 'icon-orange', 'tone' => 'amber', 'pulse' => ((int)($crStats['corr_cnt'] ?? 0) > 0), 'selected' => ($status === 'correction_required'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'correction_required'],
    ['kpi_key' => 'issued', 'label' => 'Issued Certificates', 'value' => (int)($crStats['issued_cnt'] ?? 0), 'sub' => 'Ready to download', 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'issued'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'issued'],
];

$icrPills = [
    ['label' => 'All', 'count' => (int)($crStats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Pending', 'count' => (int)($crStats['pending_cnt'] ?? 0), 'active' => ($status === 'pending'), 'filter_key' => 'status', 'filter_val' => 'pending'],
    ['label' => 'Correction', 'count' => (int)($crStats['corr_cnt'] ?? 0), 'active' => ($status === 'correction_required'), 'filter_key' => 'status', 'filter_val' => 'correction_required'],
    ['label' => 'Approved', 'count' => (int)($crStats['app_cnt'] ?? 0), 'active' => ($status === 'approved'), 'filter_key' => 'status', 'filter_val' => 'approved'],
    ['label' => 'Issued', 'count' => (int)($crStats['issued_cnt'] ?? 0), 'active' => ($status === 'issued'), 'filter_key' => 'status', 'filter_val' => 'issued'],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0);
$icrQueryParams = array_merge($ctxParam, ['status' => $status, 'search' => $search, 'limit' => $limit]);

$flashOk  = flashGet('inst_creqs_ok') ?: flashGet('inst_creq_ok');
$flashErr = flashGet('inst_creqs_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate Requests — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(appUrl('institute/certificates/requests.php')) ?>"
         data-reset-url="<?= e(instituteUrl('certificates/requests.php')) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?= renderListingMobileHeader([
        'title'               => 'Certificate Requests',
        'back_url'            => instituteUrl('dashboard.php'),
        'action_html'         => !instituteIsReadOnly() ? '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="mv-add-btn"><i class="fa-solid fa-plus"></i><span>Request</span></a>' : '',
        'form_action'         => appUrl('institute/certificates/requests.php'),
        'hidden_inputs'       => $ctxHidden,
        'search'              => $search,
        'search_placeholder'  => 'Search req no, student, course…',
        'active_filter_count' => $activeFilterCount,
        'pills'               => $icrPills,
    ]) ?>

    <?php
    $hdrActions = !instituteIsReadOnly()
        ? '<a href="' . e(instituteUrl('payments/submit.php')) . '" class="btn btn-outline"><i class="fas fa-indian-rupee-sign text-emerald-600"></i><span>Submit Fee Payment</span></a>'
          . '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="btn btn-primary"><i class="fas fa-plus"></i><span>Request Certificate</span></a>'
        : '<a href="' . e(instituteUrl('payments/index.php')) . '" class="btn btn-outline"><i class="fas fa-receipt"></i><span>Payment History</span></a>';

    echo renderListingPageHeader([
        'title'       => 'Certificate Requests',
        'description' => 'Track fee eligibility, submit corrections, and download issued official ACESD certificates.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Certificates'],
            ['label' => 'Requests'],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?= renderListingKpiGrid($icrKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="<?= e(appUrl('institute/certificates/requests.php')) ?>" id="listingFilterForm" class="filter-bar-compact">
        <?= $ctxHidden ?>
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search request no, student name, ID, course…" autocomplete="off" />
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" title="Request Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
            <option value="under_review" <?= $status === 'under_review' ? 'selected' : '' ?>>Under Review</option>
            <option value="correction_required" <?= $status === 'correction_required' ? 'selected' : '' ?>>Correction Required</option>
            <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Approved</option>
            <option value="issued" <?= $status === 'issued' ? 'selected' : '' ?>>Issued</option>
            <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
        </select>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="20" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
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
    </form>

    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Certificate Requests', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState('No Certificate Requests Found', 'No certificate requests match your selected filters.', !instituteIsReadOnly() ? '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="btn btn-primary">+ Request Certificate</a>' : '', 'fas fa-file-signature') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead><tr><th>Request No.</th><th>Student &amp; Course</th><th class="col-priority-3">Completion</th><th>Fee / Paid / Outst</th><th>Status</th><th class="table-col-actions text-right">Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $elig       = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
                            $feeStr     = (string)$elig['certification_fee'];
                            $paidStr    = (string)$elig['verified_paid_amount'];
                            $waivedStr  = (string)$elig['waived_amount'];
                            $outstStr   = (string)$elig['outstanding_amount'];
                            $waived     = (bool)$elig['is_waived'];
                            $outstMinor = (int)$elig['outstanding_minor'];
                            $st         = (string)$r['status'];
                            $stMeta     = getCertificateRequestStatusMeta($st);
                            $payMeta    = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
                        ?>
                        <tr>
                            <td>
                                <code class="tbl-code-pill font-bold"><?= e($r['request_no']) ?></code>
                                <div class="tbl-sub-text mt-0.5"><?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></div>
                            </td>
                            <td>
                                <div class="tbl-primary-text"><?= e($r['student_name']) ?> <span class="font-mono text-xs text-sky-700">(<?= e($r['student_code']) ?>)</span></div>
                                <div class="tbl-sub-text"><?= e($r['course_title']) ?></div>
                            </td>
                            <td class="col-priority-3 text-xs"><?= e($r['completion_date']) ?> (<?= e($r['grade'] ?: '—') ?>)</td>
                            <td class="font-mono text-xs">
                                <div>Fee: &#8377;<?= e($feeStr) ?></div>
                                <div class="text-emerald-700">Paid: &#8377;<?= e($paidStr) ?></div>
                                <?php if ($waived): ?>
                                    <div class="text-purple-700">Waived: &#8377;<?= e($waivedStr) ?></div>
                                <?php endif; ?>
                                <?php if ($outstMinor > 0): ?>
                                    <div class="text-rose-700 font-bold">Due: &#8377;<?= e($outstStr) ?></div>
                                <?php else: ?>
                                    <div class="text-slate-400">Due: &#8377;0.00</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="flex flex-col gap-1 items-start">
                                    <span class="badge <?= e($stMeta['badge']) ?>"><?= e($stMeta['label']) ?></span>
                                    <span class="badge <?= e($payMeta['badge']) ?>"><?= e($payMeta['label']) ?></span>
                                </div>
                                <?php if ($waived && !empty($r['fee_waiver_reason'])): ?>
                                    <div class="text-xs text-purple-700 mt-1">Waiver: <?= e($r['fee_waiver_reason']) ?></div>
                                <?php endif; ?>
                                <?php if ($st === 'correction_required' && !empty($r['correction_notes'])): ?>
                                    <div class="text-xs text-orange-700 mt-1">Note: <?= e($r['correction_notes']) ?></div>
                                <?php elseif ($st === 'rejected' && !empty($r['rejection_reason'])): ?>
                                    <div class="text-xs text-rose-700 mt-1">Reason: <?= e($r['rejection_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php if ($st === 'issued' && !empty($r['certificate_id'])): ?>
                                    <a href="<?= e(instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'])) ?>" target="_blank" class="btn btn-sm btn-success">
                                        <i class="fas fa-award mr-1"></i> View / Download
                                    </a>
                                <?php elseif ($st === 'correction_required' && !instituteIsReadOnly()): ?>
                                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#resubmitModal"
                                        data-id="<?= (int)$r['id'] ?>" data-date="<?= e($r['completion_date']) ?>" data-grade="<?= e($r['grade']) ?>" data-remarks="<?= e($r['remarks']) ?>">
                                        Fix &amp; Resubmit
                                    </button>
                                <?php elseif ($outstMinor > 0 && in_array($st, ['pending', 'under_review'], true) && !instituteIsReadOnly()): ?>
                                    <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="btn btn-sm btn-outline-primary">Pay Fee</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $r):
                    $elig       = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
                    $feeStr     = (string)$elig['certification_fee'];
                    $paidStr    = (string)$elig['verified_paid_amount'];
                    $outstStr   = (string)$elig['outstanding_amount'];
                    $outstMinor = (int)$elig['outstanding_minor'];
                    $st         = (string)$r['status'];
                    $stMeta     = getCertificateRequestStatusMeta($st);
                    $payMeta    = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($r['student_name']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($r['request_no']) ?> &bull; <?= e($r['course_title']) ?></div>
                            </div>
                            <span class="badge <?= e($stMeta['badge']) ?>"><?= e($stMeta['label']) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Fee / Paid</span>
                                <span class="mv-meta-val font-mono">&#8377;<?= e($feeStr) ?> / &#8377;<?= e($paidStr) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Outstanding</span>
                                <span class="mv-meta-val font-mono <?= $outstMinor > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= e($outstStr) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions">
                            <span class="badge <?= e($payMeta['badge']) ?>"><?= e($payMeta['label']) ?></span>
                            <?php if ($st === 'issued' && !empty($r['certificate_id'])): ?>
                                <a href="<?= e(instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'])) ?>" target="_blank" class="mv-card-btn mv-card-btn--success">View Cert</a>
                            <?php elseif ($st === 'correction_required' && !instituteIsReadOnly()): ?>
                                <button type="button" class="mv-card-btn mv-card-btn--primary" data-bs-toggle="modal" data-bs-target="#resubmitModal"
                                    data-id="<?= (int)$r['id'] ?>" data-date="<?= e($r['completion_date']) ?>" data-grade="<?= e($r['grade']) ?>" data-remarks="<?= e($r['remarks']) ?>">Fix &amp; Resubmit</button>
                            <?php elseif ($outstMinor > 0 && in_array($st, ['pending', 'under_review'], true) && !instituteIsReadOnly()): ?>
                                <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="mv-card-btn mv-card-btn--primary">Pay Fee</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?= renderListingPagination(appUrl('institute/certificates/requests.php'), $icrQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'request(s)') ?>
    </div>

    <!-- Correction Resubmit Modal -->
    <div class="modal fade" id="resubmitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><form method="POST" class="modal-content">
            <?= instituteCsrfField() ?>
            <input type="hidden" name="action" value="resubmit" />
            <input type="hidden" name="request_id" id="resubReqId" />
            <div class="modal-header"><h5 class="modal-title">Correct &amp; Resubmit Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body space-y-3">
                <div><label class="form-label text-xs font-bold">Completion Date</label><input type="date" name="completion_date" id="resubDate" required class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">Grade / Result</label><input type="text" name="grade" id="resubGrade" class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">Updated Remarks</label><textarea name="remarks" id="resubRemarks" rows="2" class="form-control"></textarea></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Resubmit for Review</button></div>
        </form></div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    document.getElementById('resubmitModal')?.addEventListener('show.bs.modal', ev => {
        const b = ev.relatedTarget;
        document.getElementById('resubReqId').value = b.getAttribute('data-id') || '';
        document.getElementById('resubDate').value = b.getAttribute('data-date') || '';
        document.getElementById('resubGrade').value = b.getAttribute('data-grade') || '';
        document.getElementById('resubRemarks').value = b.getAttribute('data-remarks') || '';
    });
    </script>
</body>
</html>
