<?php
declare(strict_types=1);

/**
 * Shared PHP row and mobile-card renderer for Admin Certificate Requests.
 * Used identically by both initial SSR (`requests.php`) and AJAX JSON updates (`request_actions.php`)
 * so frontend display and backend eligibility never diverge.
 */

if (!function_exists('buildCertRequestPayloadAttr')) {
    function buildCertRequestPayloadAttr(array $r, array $elig): string
    {
        $stMeta  = getCertificateRequestStatusMeta((string)$r['status']);
        $payMeta = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
        $payload = [
            'id'                       => (int)$r['id'],
            'request_no'               => (string)$r['request_no'],
            'status'                   => (string)$r['status'],
            'status_label'             => (string)$stMeta['label'],
            'student_name'             => (string)$r['student_name'],
            'student_code'             => (string)$r['student_code'],
            'centre_id'                => (int)$r['centre_id'],
            'centre_name'              => (string)$r['centre_name'],
            'centre_code'              => (string)($r['centre_code'] ?? ''),
            'course_name'              => (string)($r['course_title'] ?? $r['course_name'] ?? ''),
            'completion_date'          => (string)($r['completion_date'] ?? ''),
            'grade'                    => (string)($r['grade'] ?? ''),
            'completion_status'        => !empty($elig['sc_completed']) ? 'Completed' : 'Incomplete',
            'effective_reg_no'         => (string)($r['effective_reg_no'] ?? ''),
            'effective_enroll_no'      => (string)($r['effective_enroll_no'] ?? ''),
            'certification_fee'        => (string)$elig['certification_fee'],
            'verified_paid_amount'     => (string)$elig['verified_paid_amount'],
            'waived_amount'            => (string)$elig['waived_amount'],
            'pending_alloc_amount'     => (string)$elig['pending_alloc_amount'],
            'outstanding_amount'       => (string)$elig['outstanding_amount'],
            'is_waived'                => (bool)$elig['is_waived'],
            'is_fully_paid'            => (bool)$elig['is_fully_paid'],
            'fee_waiver_reason'        => (string)($r['fee_waiver_reason'] ?? ''),
            'effective_payment_status' => (string)$elig['effective_payment_status'],
            'payment_status_label'     => (string)$payMeta['label'],
            'correction_notes'         => (string)($r['correction_notes'] ?? ''),
            'rejection_reason'         => (string)($r['rejection_reason'] ?? ''),
            'created_at'               => (string)($r['created_at'] ?? ''),
            'official_certificate_id'  => (string)($r['official_certificate_id'] ?? ''),
            'certificate_id'           => (int)($r['certificate_id'] ?? 0),
            'first_pending_payment_id' => (int)($r['first_pending_payment_id'] ?? 0),
            'first_pending_payment_no' => (string)($r['first_pending_payment_no'] ?? ''),
        ];
        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

if (!function_exists('renderCertRequestPrimaryBtnHtml')) {
    function renderCertRequestPrimaryBtnHtml(array $r, array $elig, string $payloadJson, bool $isMobile = false): string
    {
        $reqId       = (int)$r['id'];
        $pk          = (string)$elig['primary_action_key'];
        $escapedJson = e($payloadJson);
        $canPayMgr   = function_exists('userCanAccess') ? userCanAccess('institute_payments_manage') : false;

        switch ($pk) {
            case 'issue':
                $cls = $isMobile ? 'mv-card-btn mv-card-btn--success flex-1 justify-center js-open-issue' : 'btn btn-sm btn-success font-semibold js-open-issue whitespace-nowrap';
                return '<button type="button" class="' . $cls . '" data-req="' . $escapedJson . '">'
                     . '<i class="fas fa-award mr-1"></i> Issue Certificate</button>';

            case 'verify_payment':
                if ($canPayMgr) {
                    $cls = $isMobile ? 'mv-card-btn mv-card-btn--primary flex-1 justify-center js-open-verify-pay' : 'btn btn-sm btn-info text-white font-semibold js-open-verify-pay whitespace-nowrap';
                    return '<button type="button" class="' . $cls . '" data-req-id="' . $reqId . '" data-req="' . $escapedJson . '">'
                         . '<i class="fas fa-receipt mr-1"></i> Verify Payment</button>';
                }
                $cls = $isMobile ? 'mv-card-btn js-open-details' : 'btn btn-sm btn-outline-secondary whitespace-nowrap js-open-details';
                return '<button type="button" class="' . $cls . '" data-req-id="' . $reqId . '" data-tab="payments">'
                     . '<i class="fas fa-clock mr-1"></i> Payment Submitted</button>';

            case 'payment_pending':
                $cls = $isMobile ? 'mv-card-btn js-open-details' : 'btn btn-sm btn-outline-warning font-semibold whitespace-nowrap js-open-details';
                return '<button type="button" class="' . $cls . '" data-req-id="' . $reqId . '" data-tab="payments" '
                     . 'title="Verified: &#8377;' . e($elig['verified_paid_amount']) . ' | Remaining: &#8377;' . e($elig['outstanding_amount']) . '">'
                     . '<i class="fas fa-hourglass-half mr-1"></i> Payment Pending</button>';

            case 'awaiting_payment':
                $cls = $isMobile ? 'mv-card-btn js-open-details' : 'btn btn-sm btn-outline-secondary whitespace-nowrap js-open-details';
                return '<button type="button" class="' . $cls . '" data-req-id="' . $reqId . '" data-tab="payments" '
                     . 'title="Unpaid — click to inspect payment details">'
                     . '<i class="fas fa-clock mr-1"></i> Awaiting Payment</button>';

            case 'awaiting_correction':
                $cls = $isMobile ? 'mv-card-btn js-open-details' : 'btn btn-sm btn-outline-warning whitespace-nowrap js-open-details';
                return '<button type="button" class="' . $cls . '" data-req-id="' . $reqId . '" data-tab="overview" '
                     . 'title="Waiting for institute correction">'
                     . '<i class="fas fa-exclamation-triangle mr-1"></i> Correction Req.</button>';

            case 'view_certificate':
                $certCode = (string)($r['official_certificate_id'] ?? '');
                $certDbId = (int)($r['certificate_id'] ?? 0);
                $viewHref = $certCode !== ''
                    ? 'view.php?certificate_id=' . urlencode($certCode)
                    : 'view.php?id=' . $certDbId;
                $dlHref   = $viewHref . '&download=1';
                $vCls     = $isMobile ? 'mv-card-btn mv-card-btn--success' : 'btn btn-sm btn-outline-success font-semibold whitespace-nowrap';
                $dCls     = $isMobile ? 'mv-card-btn' : 'btn btn-sm btn-outline-secondary whitespace-nowrap';
                return '<a href="' . e($viewHref) . '" target="_blank" class="' . $vCls . '"><i class="fas fa-certificate mr-1"></i> View Certificate</a>'
                     . '<a href="' . e($dlHref) . '" target="_blank" class="' . $dCls . '" title="Download / Print Certificate PDF"><i class="fas fa-download mr-1"></i> Download</a>';

            default:
                return '';
        }
    }
}

if (!function_exists('getShortCertPayBadge')) {
    function getShortCertPayBadge(string $effStatus): string
    {
        return match ($effStatus) {
            'verified_paid'     => renderListingStatusPill('Paid', 'success'),
            'payment_submitted' => renderListingStatusPill('Unverified', 'warning'),
            'partially_paid'    => renderListingStatusPill('Partial', 'warning'),
            'fee_waived'        => renderListingStatusPill('Waived', 'purple'),
            'rejected_payment'  => renderListingStatusPill('Rejected', 'danger'),
            default             => renderListingStatusPill('Unpaid', 'danger'),
        };
    }
}

if (!function_exists('getShortCertStatusBadge')) {
    function getShortCertStatusBadge(string $status, bool $canIssue = false): string
    {
        if ($status === 'issued') {
            return renderListingStatusPill('Issued', 'success');
        }
        if ($status === 'rejected') {
            return renderListingStatusPill('Rejected', 'danger');
        }
        if ($status === 'correction_required') {
            return renderListingStatusPill('Correction', 'warning');
        }
        if ($canIssue || $status === 'approved') {
            return renderListingStatusPill('Ready to Issue', 'info');
        }
        return renderListingStatusPill('Pending', 'warning');
    }
}

if (!function_exists('renderCertRequestDesktopRow')) {
    function renderCertRequestDesktopRow(array $r): string
    {
        $reqId       = (int)$r['id'];
        $elig        = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
        $payloadJson = buildCertRequestPayloadAttr($r, $elig);
        $actionBtn   = renderCertRequestPrimaryBtnHtml($r, $elig, $payloadJson, false);
        $courseTitle = (string)($r['course_title'] ?? $r['course_name'] ?? '');
        $reqTitleTip = trim($r['request_no'] . ' | Submitted: ' . date('d M Y', strtotime((string)$r['created_at'])) . (!empty($r['official_certificate_id']) ? ' | Cert: ' . $r['official_certificate_id'] : ''));
        $stuTip      = trim(($r['student_name'] ?? '') . (!empty($r['student_code']) ? ' (' . $r['student_code'] . ')' : ''));
        $instTip     = trim(($r['centre_name'] ?? '') . (!empty($r['centre_code']) ? ' (' . $r['centre_code'] . ')' : ''));
        $courseTip   = trim($courseTitle . (!empty($r['completion_date']) ? ' | Comp: ' . $r['completion_date'] : '') . (!empty($r['grade']) ? ' | Grade: ' . $r['grade'] : ''));

        ob_start();
        ?>
        <tr data-req-id="<?= $reqId ?>">
            <td class="col-priority-1 font-mono font-bold text-[#082038] text-xs" title="<?= e($reqTitleTip) ?>"><?= e($r['request_no']) ?></td>
            <td class="col-priority-1 font-semibold text-[#082038]" title="<?= e($stuTip) ?>"><?= e($r['student_name']) ?></td>
            <td class="col-priority-2" data-column-priority="secondary" title="<?= e($instTip) ?>">
                <a href="../centres/details.php?id=<?= (int)$r['centre_id'] ?>" class="text-[#082038] no-underline hover:text-sky-700"><?= e($r['centre_name']) ?></a>
            </td>
            <td class="col-priority-3 col-optional" data-column-priority="optional" title="<?= e($courseTip) ?>"><?= e($courseTitle) ?></td>
            <td class="col-priority-1" title="Fee: &#8377;<?= e($elig['certification_fee']) ?> | Verified: &#8377;<?= e($elig['verified_paid_amount']) ?> | Outstanding: &#8377;<?= e($elig['outstanding_amount']) ?>"><?= getShortCertPayBadge((string)$elig['effective_payment_status']) ?></td>
            <td class="col-priority-1"><?= getShortCertStatusBadge((string)$r['status'], !empty($elig['can_issue'])) ?></td>
            <td class="col-priority-1 table-col-actions text-end">
                <div class="table-actions-row justify-end">
                    <button type="button" class="btn-icon-action btn-icon-view js-open-details" data-req-id="<?= $reqId ?>" data-tab="overview" title="View Details" aria-label="View Details">
                        <i class="fas fa-eye"></i>
                    </button>
                    <?= $actionBtn ?>
                </div>
            </td>
        </tr>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('renderCertRequestMobileCard')) {
    function renderCertRequestMobileCard(array $r): string
    {
        $reqId       = (int)$r['id'];
        $elig        = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
        $payloadJson = buildCertRequestPayloadAttr($r, $elig);
        $actionBtn   = renderCertRequestPrimaryBtnHtml($r, $elig, $payloadJson, true);
        $courseTitle = (string)($r['course_title'] ?? $r['course_name'] ?? '');

        ob_start();
        ?>
        <div class="mv-booking-card-wrapper creq-mobile-card" data-req-id="<?= $reqId ?>">
            <div class="mv-booking-card">
                <div class="mv-card-header">
                    <div class="min-w-0">
                        <div class="mv-card-title truncate"><?= e($r['student_name']) ?></div>
                        <div class="mv-card-sub truncate font-mono"><?= e($r['request_no']) ?> &bull; <?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></div>
                    </div>
                    <div class="flex flex-col items-end gap-1 shrink-0">
                        <?= getShortCertStatusBadge((string)$r['status'], !empty($elig['can_issue'])) ?>
                        <?= getShortCertPayBadge((string)$elig['effective_payment_status']) ?>
                    </div>
                </div>
                <div class="mv-card-meta-grid">
                    <div class="mv-meta-item">
                        <span class="mv-meta-label">Institute</span>
                        <span class="mv-meta-val truncate"><?= e($r['centre_name']) ?></span>
                    </div>
                    <div class="mv-meta-item">
                        <span class="mv-meta-label">Course</span>
                        <span class="mv-meta-val truncate"><?= e($courseTitle) ?></span>
                    </div>
                </div>
            </div>
            <div class="mv-card-actions justify-between">
                <button type="button" class="btn-icon-action btn-icon-view js-open-details" data-req-id="<?= $reqId ?>" data-tab="overview" title="View Details" aria-label="View Details">
                    <i class="fas fa-eye"></i>
                </button>
                <?= $actionBtn ?>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
