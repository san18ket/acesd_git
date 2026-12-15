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

// Authoritative institute-isolated stats
$crStats = getCertificateRequestStats(INSTITUTE_CENTRE_ID);

$icrKpiCards = [
    ['kpi_key' => 'all', 'label' => 'All Requests', 'value' => (int)($crStats['total'] ?? 0), 'icon' => 'fa-solid fa-file-signature', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'payment_pending', 'label' => 'Payment Pending', 'value' => (int)($crStats['payment_pending'] ?? 0), 'icon' => 'fa-solid fa-hourglass-half', 'icon_class' => 'icon-rose', 'tone' => 'rose', 'selected' => ($status === 'payment_pending'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'payment_pending'],
    ['kpi_key' => 'awaiting_certificate', 'label' => 'Awaiting Certificate', 'value' => (int)($crStats['ready_to_issue'] ?? 0), 'icon' => 'fa-solid fa-clock', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => ($status === 'awaiting_certificate'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'awaiting_certificate'],
    ['kpi_key' => 'issued', 'label' => 'Issued Certificates', 'value' => (int)($crStats['issued'] ?? 0), 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'issued'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'issued'],
];

$icrPills = [
    ['label' => 'All', 'count' => (int)($crStats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Pay Pending', 'count' => (int)($crStats['payment_pending'] ?? 0), 'active' => ($status === 'payment_pending'), 'filter_key' => 'status', 'filter_val' => 'payment_pending'],
    ['label' => 'Awaiting Cert', 'count' => (int)($crStats['ready_to_issue'] ?? 0), 'active' => ($status === 'awaiting_certificate'), 'filter_key' => 'status', 'filter_val' => 'awaiting_certificate'],
    ['label' => 'Issued', 'count' => (int)($crStats['issued'] ?? 0), 'active' => ($status === 'issued'), 'filter_key' => 'status', 'filter_val' => 'issued'],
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
            <option value="payment_pending" <?= $status === 'payment_pending' ? 'selected' : '' ?>>Payment Pending</option>
            <option value="awaiting_certificate" <?= $status === 'awaiting_certificate' ? 'selected' : '' ?>>Awaiting Certificate</option>
            <option value="issued" <?= $status === 'issued' ? 'selected' : '' ?>>Issued</option>
            <option value="correction_required" <?= $status === 'correction_required' ? 'selected' : '' ?>>Correction Required</option>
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
                    <thead>
                        <tr>
                            <th style="width:68px;">Sr. No.</th>
                            <th>Student</th>
                            <th class="col-priority-2">Course</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $instSimpleState = static function (array $r, array $elig): array {
                            $st = (string)$r['status'];
                            if ($st === 'issued') {
                                return ['Issued', 'success', 'Issued'];
                            }
                            if ($st === 'rejected') {
                                return ['Rejected', 'danger', 'Rejected'];
                            }
                            if ($st === 'correction_required') {
                                return ['Correction', 'warning', 'Correction Required'];
                            }
                            if (!empty($elig['is_payment_settled'])) {
                                return ['Awaiting Cert', 'info', 'Awaiting Certificate'];
                            }
                            if (($elig['primary_action_key'] ?? '') === 'verify_payment') {
                                return ['Awaiting Verif.', 'warning', 'Awaiting Payment Verification'];
                            }
                            return ['Payment Due', 'danger', 'Make Payment'];
                        };
                        foreach ($rows as $idx => $r):
                            $serialNo   = (($page - 1) * $limit) + $idx + 1;
                            $elig       = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
                            $feeStr     = (string)$elig['certification_fee'];
                            $paidStr    = (string)$elig['verified_paid_amount'];
                            $waivedStr  = (string)$elig['waived_amount'];
                            $outstStr   = (string)$elig['outstanding_amount'];
                            $outstMinor = (int)$elig['outstanding_minor'];
                            $st         = (string)$r['status'];
                            $effPay     = (string)$elig['effective_payment_status'];
                            $payPill    = match ($effPay) {
                                'verified_paid'     => renderListingStatusPill('Paid', 'success'),
                                'payment_submitted' => renderListingStatusPill('Unverified', 'warning'),
                                'partially_paid'    => renderListingStatusPill('Partial', 'warning'),
                                'fee_waived'        => renderListingStatusPill('Waived', 'purple'),
                                'rejected_payment'  => renderListingStatusPill('Rejected', 'danger'),
                                default             => renderListingStatusPill('Unpaid', 'danger'),
                            };
                            [$simpleBadgeText, $simpleBadgeTone, $simpleStatusLabel] = $instSimpleState($r, $elig);
                            $stPill     = renderListingStatusPill($simpleBadgeText, $simpleBadgeTone);
                            $certDlUrl  = ($st === 'issued' && !empty($r['certificate_id'])) ? instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'] . '&download=1') : '';
                            $detPayload = htmlspecialchars((string)json_encode([
                                'request_no'      => $r['request_no'],
                                'student_name'    => $r['student_name'],
                                'student_code'    => $r['student_code'],
                                'course_title'    => $r['course_title'],
                                'completion_date' => $r['completion_date'],
                                'grade'           => $r['grade'] ?: '—',
                                'fee'             => $feeStr,
                                'paid'            => $paidStr,
                                'waived'          => $waivedStr,
                                'outstanding'     => $outstStr,
                                'status'          => $simpleStatusLabel,
                                'pay_status'      => ucwords(str_replace('_', ' ', $effPay)),
                                'waiver_reason'   => (string)($r['fee_waiver_reason'] ?? ''),
                                'correction_notes'=> (string)($r['correction_notes'] ?? ''),
                                'rejection_reason'=> (string)($r['rejection_reason'] ?? ''),
                                'cert_dl_url'     => $certDlUrl,
                                'created_at'      => date('d M Y', strtotime((string)$r['created_at'])),
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES);
                        ?>
                        <tr>
                            <td class="font-mono font-bold text-xs text-[#082038]" style="width:68px;" title="Request ID: <?= e($r['request_no']) ?> | Submitted: <?= e(date('d M Y', strtotime((string)$r['created_at']))) ?>"><?= $serialNo ?></td>
                            <td class="font-semibold text-[#082038]" title="<?= e($r['student_name'] . ' (' . $r['student_code'] . ')') ?>"><?= e($r['student_name']) ?></td>
                            <td class="col-priority-2 text-slate-700" title="<?= e($r['course_title'] . ' | Comp: ' . $r['completion_date'] . ($r['grade'] ? ' | Grade: ' . $r['grade'] : '')) ?>"><?= e($r['course_title']) ?></td>
                            <td title="Fee: &#8377;<?= e($feeStr) ?> | Paid: &#8377;<?= e($paidStr) ?> | Outst: &#8377;<?= e($outstStr) ?>"><?= $payPill ?></td>
                            <td><?= $stPill ?></td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <?php if ($st === 'issued' && !empty($r['certificate_id'])): ?>
                                    <a href="<?= e(instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'])) ?>" target="_blank" class="action-dropdown-item success">
                                        <i class="fas fa-award"></i> <span>View Certificate</span>
                                    </a>
                                    <a href="<?= e(instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'] . '&download=1')) ?>" target="_blank" class="action-dropdown-item view">
                                        <i class="fas fa-download"></i> <span>Download Certificate</span>
                                    </a>
                                    <div class="action-dropdown-divider"></div>
                                <?php elseif ($st === 'correction_required' && !instituteIsReadOnly()): ?>
                                    <button type="button" class="action-dropdown-item warning" data-bs-toggle="modal" data-bs-target="#resubmitModal"
                                        data-id="<?= (int)$r['id'] ?>" data-date="<?= e($r['completion_date']) ?>" data-grade="<?= e($r['grade']) ?>" data-remarks="<?= e($r['remarks']) ?>">
                                        <i class="fas fa-edit"></i> <span>Fix &amp; Resubmit</span>
                                    </button>
                                    <div class="action-dropdown-divider"></div>
                                <?php elseif ($outstMinor > 0 && $st !== 'rejected' && empty($elig['is_payment_settled']) && ($elig['primary_action_key'] ?? '') !== 'verify_payment' && !instituteIsReadOnly()): ?>
                                    <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="action-dropdown-item pay">
                                        <i class="fas fa-rupee-sign"></i> <span>Make Payment</span>
                                    </a>
                                    <div class="action-dropdown-divider"></div>
                                <?php endif; ?>
                                <button type="button" class="action-dropdown-item view js-inst-req-det" data-det="<?= $detPayload ?>"><i class="fas fa-eye"></i> <span>View Details</span></button>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php
                foreach ($rows as $r):
                    $elig       = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
                    $feeStr     = (string)$elig['certification_fee'];
                    $paidStr    = (string)$elig['verified_paid_amount'];
                    $waivedStr  = (string)$elig['waived_amount'];
                    $outstStr   = (string)$elig['outstanding_amount'];
                    $outstMinor = (int)$elig['outstanding_minor'];
                    $st         = (string)$r['status'];
                    $effPay     = (string)$elig['effective_payment_status'];
                    $payMeta    = getCertificatePaymentStatusMeta($effPay);
                    [$simpleBadgeText, $simpleBadgeTone, $simpleStatusLabel] = $instSimpleState($r, $elig);
                    $stPill     = renderListingStatusPill($simpleBadgeText, $simpleBadgeTone);
                    $certDlUrl  = ($st === 'issued' && !empty($r['certificate_id'])) ? instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'] . '&download=1') : '';
                    $detPayload = htmlspecialchars((string)json_encode([
                        'request_no'      => $r['request_no'],
                        'student_name'    => $r['student_name'],
                        'student_code'    => $r['student_code'],
                        'course_title'    => $r['course_title'],
                        'completion_date' => $r['completion_date'],
                        'grade'           => $r['grade'] ?: '—',
                        'fee'             => $feeStr,
                        'paid'            => $paidStr,
                        'waived'          => $waivedStr,
                        'outstanding'     => $outstStr,
                        'status'          => $simpleStatusLabel,
                        'pay_status'      => ucwords(str_replace('_', ' ', $effPay)),
                        'waiver_reason'   => (string)($r['fee_waiver_reason'] ?? ''),
                        'correction_notes'=> (string)($r['correction_notes'] ?? ''),
                        'rejection_reason'=> (string)($r['rejection_reason'] ?? ''),
                        'cert_dl_url'     => $certDlUrl,
                        'created_at'      => date('d M Y', strtotime((string)$r['created_at'])),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES);
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($r['student_name']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($r['request_no']) ?> &bull; <?= e($r['course_title']) ?></div>
                            </div>
                            <?= $stPill ?>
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
                        <div class="mv-card-actions justify-between">
                            <span class="badge <?= e($payMeta['badge']) ?>"><?= e($payMeta['label']) ?></span>
                            <?php ob_start(); ?>
                            <?php if ($st === 'issued' && !empty($r['certificate_id'])): ?>
                                <a href="<?= e(instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'])) ?>" target="_blank" class="action-dropdown-item success">
                                    <i class="fas fa-award"></i> <span>View Certificate</span>
                                </a>
                                <a href="<?= e(instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'] . '&download=1')) ?>" target="_blank" class="action-dropdown-item view">
                                    <i class="fas fa-download"></i> <span>Download Certificate</span>
                                </a>
                                <div class="action-dropdown-divider"></div>
                            <?php elseif ($st === 'correction_required' && !instituteIsReadOnly()): ?>
                                <button type="button" class="action-dropdown-item warning" data-bs-toggle="modal" data-bs-target="#resubmitModal"
                                    data-id="<?= (int)$r['id'] ?>" data-date="<?= e($r['completion_date']) ?>" data-grade="<?= e($r['grade']) ?>" data-remarks="<?= e($r['remarks']) ?>">
                                    <i class="fas fa-edit"></i> <span>Fix &amp; Resubmit</span>
                                </button>
                                <div class="action-dropdown-divider"></div>
                            <?php elseif ($outstMinor > 0 && $st !== 'rejected' && empty($elig['is_payment_settled']) && ($elig['primary_action_key'] ?? '') !== 'verify_payment' && !instituteIsReadOnly()): ?>
                                <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="action-dropdown-item pay">
                                    <i class="fas fa-rupee-sign"></i> <span>Make Payment</span>
                                </a>
                                <div class="action-dropdown-divider"></div>
                            <?php endif; ?>
                            <button type="button" class="action-dropdown-item view js-inst-req-det" data-det="<?= $detPayload ?>"><i class="fas fa-eye"></i> <span>View Details</span></button>
                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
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

    <!-- Request View Details Modal -->
    <div class="modal fade" id="instReqDetModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
            <div class="modal-header"><h5 class="modal-title font-bold">Request Details <span class="font-mono text-sky-700" id="idetNo"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="idetBody"></div>
            <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
        </div></div>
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
    document.addEventListener('click', ev => {
        const btn = ev.target.closest('.js-inst-req-det');
        if (!btn) return;
        let d = {};
        try { d = JSON.parse(btn.getAttribute('data-det') || '{}'); } catch {}
        const esc = s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
        document.getElementById('idetNo').textContent = d.request_no || '';
        document.getElementById('idetBody').innerHTML = `
            <div class="vd-grid">
                <div class="vd-card">
                    <div class="vd-card-title"><i class="fas fa-user-graduate text-sky-600"></i> Basic Information</div>
                    <div class="vd-kv"><span class="vd-k">Request ID</span><span class="vd-v font-mono">${esc(d.request_no)}</span></div>
                    <div class="vd-kv"><span class="vd-k">Student</span><span class="vd-v">${esc(d.student_name)}</span></div>
                    <div class="vd-kv"><span class="vd-k">Student Code</span><span class="vd-v font-mono text-sky-700">${esc(d.student_code)}</span></div>
                    <div class="vd-kv"><span class="vd-k">Course</span><span class="vd-v">${esc(d.course_title)}</span></div>
                    <div class="vd-kv"><span class="vd-k">Completion &amp; Grade</span><span class="vd-v">${esc(d.completion_date)} &bull; ${esc(d.grade)}</span></div>
                </div>
                <div class="vd-card">
                    <div class="vd-card-title"><i class="fas fa-rupee-sign text-emerald-600"></i> Financial &amp; Status</div>
                    <div class="vd-kv"><span class="vd-k">Request Status</span><span class="vd-v">${esc(d.status)}</span></div>
                    <div class="vd-kv"><span class="vd-k">Payment Status</span><span class="vd-v">${esc(d.pay_status)}</span></div>
                    <div class="vd-kv"><span class="vd-k">Certification Fee</span><span class="vd-v font-mono">₹${esc(d.fee)}</span></div>
                    <div class="vd-kv"><span class="vd-k">Verified Paid</span><span class="vd-v font-mono text-emerald-700">₹${esc(d.paid)}</span></div>
                    <div class="vd-kv"><span class="vd-k">Waived / Outstanding</span><span class="vd-v font-mono">₹${esc(d.waived)} / ₹${esc(d.outstanding)}</span></div>
                    ${d.waiver_reason ? `<div class="vd-kv"><span class="vd-k">Waiver Reason</span><span class="vd-v text-purple-700">${esc(d.waiver_reason)}</span></div>` : ''}
                    ${d.correction_notes ? `<div class="vd-kv"><span class="vd-k">Correction Note</span><span class="vd-v text-orange-700">${esc(d.correction_notes)}</span></div>` : ''}
                    ${d.rejection_reason ? `<div class="vd-kv"><span class="vd-k">Rejection Reason</span><span class="vd-v text-rose-700">${esc(d.rejection_reason)}</span></div>` : ''}
                    ${d.cert_dl_url ? `<div class="mt-2 pt-2 border-t border-slate-100"><a href="${esc(d.cert_dl_url)}" target="_blank" class="btn btn-sm btn-success w-full"><i class="fas fa-download mr-1"></i> Download Certificate</a></div>` : ''}
                </div>
            </div>`;
        const m = document.getElementById('instReqDetModal');
        if (window.bootstrap?.Modal) window.bootstrap.Modal.getOrCreateInstance(m).show();
        else if (m) { m.classList.add('show'); m.style.display = 'block'; }
    });
    </script>
</body>
</html>
