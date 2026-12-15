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
        ];
        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

if (!function_exists('renderCertRequestPrimaryActionHtml')) {
    function renderCertRequestPrimaryActionHtml(array $r, array $elig, string $payloadJson): string
    {
        $reqId       = (int)$r['id'];
        $pk          = (string)$elig['primary_action_key'];
        $escapedJson = e($payloadJson);
        $paySearch   = !empty($r['first_pending_payment_no']) ? (string)$r['first_pending_payment_no'] : (string)$r['request_no'];
        $verifyUrl   = '../institute-payments/index.php?' . http_build_query(['status' => 'pending', 'search' => $paySearch]);
        $payListUrl  = '../institute-payments/index.php?' . http_build_query(['status' => 'all', 'search' => (string)$r['request_no']]);

        switch ($pk) {
            case 'approve':
                return '<button type="button" class="btn btn-sm btn-success font-semibold js-open-approve whitespace-nowrap" data-req="' . $escapedJson . '">'
                     . '<i class="fas fa-check-circle mr-1"></i> Approve Request</button>';

            case 'verify_payment':
                return '<a href="' . e($verifyUrl) . '" class="btn btn-sm btn-info text-white font-semibold whitespace-nowrap">'
                     . '<i class="fas fa-receipt mr-1"></i> Verify Payment</a>';

            case 'payment_pending':
                return '<a href="' . e($payListUrl) . '" class="btn btn-sm btn-outline-warning font-semibold whitespace-nowrap" '
                     . 'title="Verified: &#8377;' . e($elig['verified_paid_amount']) . ' | Remaining: &#8377;' . e($elig['outstanding_amount']) . '">'
                     . '<i class="fas fa-hourglass-half mr-1"></i> Payment Pending (&#8377;' . e($elig['outstanding_amount']) . ')</a>';

            case 'awaiting_payment':
                return '<button type="button" class="btn btn-sm btn-outline-secondary whitespace-nowrap js-open-details" data-req-id="' . $reqId . '" data-tab="payments" disabled '
                     . 'style="pointer-events:auto;opacity:.8;" title="No verified payment received yet">'
                     . '<i class="fas fa-clock mr-1"></i> Awaiting Payment</button>';

            case 'awaiting_correction':
                return '<button type="button" class="btn btn-sm btn-outline-warning whitespace-nowrap" disabled '
                     . 'title="Waiting for institute to submit required corrections">'
                     . '<i class="fas fa-exclamation-triangle mr-1"></i> Awaiting Correction</button>';

            case 'issue':
                return '<button type="button" class="btn btn-sm btn-primary font-semibold js-open-issue whitespace-nowrap" data-req="' . $escapedJson . '" '
                     . 'style="background:#002d54;border-color:#002d54;">'
                     . '<i class="fas fa-award mr-1"></i> Issue Certificate</button>';

            case 'view_certificate':
                $certCode = (string)($r['official_certificate_id'] ?? '');
                $certDbId = (int)($r['certificate_id'] ?? 0);
                $viewHref = $certCode !== ''
                    ? 'view.php?certificate_id=' . urlencode($certCode)
                    : 'view.php?id=' . $certDbId;
                $dlHref   = $viewHref . '&download=1';
                return '<div class="inline-flex items-center gap-1">'
                     . '<a href="' . e($viewHref) . '" target="_blank" class="btn btn-sm btn-outline-success font-semibold whitespace-nowrap"><i class="fas fa-certificate mr-1"></i> View Certificate</a>'
                     . '<a href="' . e($dlHref) . '" target="_blank" class="btn btn-sm btn-outline-secondary" title="Download / Print Certificate PDF"><i class="fas fa-download"></i></a>'
                     . '</div>';

            default:
                return '<button type="button" class="btn btn-sm btn-outline-secondary js-open-details whitespace-nowrap" data-req-id="' . $reqId . '" data-tab="overview">'
                     . '<i class="fas fa-eye mr-1"></i> View Details</button>';
        }
    }
}

if (!function_exists('renderCertRequestDropdownHtml')) {
    function renderCertRequestDropdownHtml(array $r, array $elig, string $payloadJson): string
    {
        $reqId       = (int)$r['id'];
        $escapedJson = e($payloadJson);

        $items = [];
        $items[] = '<li><button type="button" class="dropdown-item js-open-details" data-req-id="' . $reqId . '" data-tab="overview"><i class="fas fa-eye text-sky-600 me-2"></i>View Details</button></li>';
        $items[] = '<li><button type="button" class="dropdown-item js-open-details" data-req-id="' . $reqId . '" data-tab="payments"><i class="fas fa-rupee-sign text-emerald-600 me-2"></i>View Payment Details</button></li>';
        $items[] = '<li><button type="button" class="dropdown-item js-open-details" data-req-id="' . $reqId . '" data-tab="activity"><i class="fas fa-history text-slate-600 me-2"></i>View Activity History</button></li>';

        $hasStateActions = !empty($elig['can_mark_under_review']) || !empty($elig['can_request_correction']) || !empty($elig['can_waive_fee']) || !empty($elig['can_reject']);
        if ($hasStateActions) {
            $items[] = '<li><hr class="dropdown-divider"></li>';
        }
        if (!empty($elig['can_mark_under_review'])) {
            $items[] = '<li><button type="button" class="dropdown-item js-quick-action" data-req-id="' . $reqId . '" data-action="under_review"><i class="fas fa-search text-sky-600 me-2"></i>Mark Under Review</button></li>';
        }
        if (!empty($elig['can_request_correction'])) {
            $items[] = '<li><button type="button" class="dropdown-item js-open-correction" data-req="' . $escapedJson . '"><i class="fas fa-edit text-amber-600 me-2"></i>Request Correction</button></li>';
        }
        if (!empty($elig['can_waive_fee'])) {
            $items[] = '<li><button type="button" class="dropdown-item js-open-waive" data-req="' . $escapedJson . '"><i class="fas fa-hand-holding-heart text-purple-600 me-2"></i>Authorize Fee Waiver</button></li>';
        }
        if (!empty($elig['can_reject'])) {
            $items[] = '<li><button type="button" class="dropdown-item text-danger js-open-reject" data-req="' . $escapedJson . '"><i class="fas fa-times-circle me-2"></i>Reject Request</button></li>';
        }

        return '<div class="d-inline-block creq-action-menu">'
             . '<button class="creq-dots-btn" type="button" aria-expanded="false" aria-label="Secondary actions" title="More Actions">'
             . '<i class="fas fa-ellipsis-v"></i>'
             . '</button>'
             . '<template class="creq-menu-tpl">' . implode('', $items) . '</template>'
             . '</div>';
    }
}

if (!function_exists('renderCertRequestDesktopRow')) {
    function renderCertRequestDesktopRow(array $r): string
    {
        $reqId       = (int)$r['id'];
        $elig        = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
        $stMeta      = getCertificateRequestStatusMeta((string)$r['status']);
        $payMeta     = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
        $payloadJson = buildCertRequestPayloadAttr($r, $elig);
        $primaryHtml = renderCertRequestPrimaryActionHtml($r, $elig, $payloadJson);
        $menuHtml    = renderCertRequestDropdownHtml($r, $elig, $payloadJson);
        $outMinor    = (int)$elig['outstanding_minor'];
        $waivedMinor = (int)$elig['waived_minor'];
        $pendMinor   = (int)$elig['pending_alloc_minor'];

        ob_start();
        ?>
        <tr data-req-id="<?= $reqId ?>">
            <td class="col-priority-1">
                <div class="font-mono font-bold text-[#082038] text-xs"><?= e($r['request_no']) ?></div>
                <div class="text-[11px] text-slate-500"><?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></div>
                <?php if (!empty($r['official_certificate_id'])): ?>
                    <div class="font-mono text-[11px] font-bold text-emerald-700 mt-0.5"><i class="fas fa-certificate mr-1"></i><?= e($r['official_certificate_id']) ?></div>
                <?php endif; ?>
            </td>
            <td class="col-priority-1">
                <div class="font-bold text-[#082038]"><?= e($r['student_name']) ?></div>
                <div class="font-mono text-[11px] text-sky-700"><?= e($r['student_code']) ?></div>
            </td>
            <td class="col-priority-2" data-column-priority="secondary">
                <a href="../centres/details.php?id=<?= (int)$r['centre_id'] ?>" class="font-semibold text-[#082038] no-underline hover:text-sky-700"><?= e($r['centre_name']) ?></a>
                <div class="font-mono text-[11px] text-slate-500"><?= e($r['centre_code'] ?? '') ?></div>
            </td>
            <td class="col-priority-3 col-optional" data-column-priority="optional">
                <div class="font-medium text-slate-900 table-cell-truncate" title="<?= e($r['course_title'] ?? $r['course_name'] ?? '') ?>"><?= e($r['course_title'] ?? $r['course_name'] ?? '') ?></div>
                <div class="text-[11px] text-slate-500">
                    Comp: <?= e($r['completion_date']) ?>
                    <?php if (!empty($r['grade'])): ?> &bull; Grade: <strong><?= e($r['grade']) ?></strong><?php endif; ?>
                </div>
            </td>
            <td class="col-priority-2 font-mono text-[11px] whitespace-nowrap" data-column-priority="secondary">
                <div>Fee: <strong>&#8377;<?= e($elig['certification_fee']) ?></strong></div>
                <div class="text-emerald-700">Verified: &#8377;<?= e($elig['verified_paid_amount']) ?></div>
                <?php if ($waivedMinor > 0 || !empty($elig['is_waived'])): ?>
                    <div class="text-purple-700">Waived: &#8377;<?= e($elig['waived_amount']) ?></div>
                <?php else: ?>
                    <div class="text-slate-400">Waived: &#8377;0.00</div>
                <?php endif; ?>
                <div class="<?= $outMinor > 0 ? 'text-rose-700 font-bold' : 'text-slate-500' ?>">Outst: &#8377;<?= e($elig['outstanding_amount']) ?></div>
                <?php if ($pendMinor > 0): ?>
                    <div class="text-sky-700">Pending Verif: &#8377;<?= e($elig['pending_alloc_amount']) ?></div>
                <?php endif; ?>
            </td>
            <td class="col-priority-1">
                <div class="flex flex-col gap-1 items-start">
                    <span class="badge <?= e($stMeta['badge']) ?>"><i class="fas <?= e($stMeta['icon']) ?> mr-1"></i><?= e($stMeta['label']) ?></span>
                    <span class="badge <?= e($payMeta['badge']) ?>"><i class="fas <?= e($payMeta['icon']) ?> mr-1"></i><?= e($payMeta['label']) ?></span>
                </div>
                <?php if (!empty($elig['is_waived']) && !empty($r['fee_waiver_reason'])): ?>
                    <div class="text-[11px] text-purple-700 mt-1 max-w-[190px] truncate" title="<?= e($r['fee_waiver_reason']) ?>">
                        Waiver: <?= e($r['fee_waiver_reason']) ?>
                    </div>
                <?php endif; ?>
                <?php if ($r['status'] === 'correction_required' && !empty($r['correction_notes'])): ?>
                    <div class="text-[11px] text-orange-700 mt-1 max-w-[190px] truncate" title="<?= e($r['correction_notes']) ?>">
                        Note: <?= e($r['correction_notes']) ?>
                    </div>
                <?php elseif ($r['status'] === 'rejected' && !empty($r['rejection_reason'])): ?>
                    <div class="text-[11px] text-rose-700 mt-1 max-w-[190px] truncate" title="<?= e($r['rejection_reason']) ?>">
                        Reason: <?= e($r['rejection_reason']) ?>
                    </div>
                <?php endif; ?>
            </td>
            <td class="col-priority-1 table-col-actions text-end">
                <div class="inline-flex items-center justify-end gap-1.5">
                    <?= $primaryHtml ?>
                    <?= $menuHtml ?>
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
        $stMeta      = getCertificateRequestStatusMeta((string)$r['status']);
        $payMeta     = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
        $payloadJson = buildCertRequestPayloadAttr($r, $elig);
        $primaryHtml = renderCertRequestPrimaryActionHtml($r, $elig, $payloadJson);
        $menuHtml    = renderCertRequestDropdownHtml($r, $elig, $payloadJson);
        $outMinor    = (int)$elig['outstanding_minor'];

        $initial     = strtoupper(mb_substr(trim((string)($r['student_name'] ?? 'S')), 0, 1));
        $courseTitle = (string)($r['course_title'] ?? $r['course_name'] ?? '');

        ob_start();
        ?>
        <div class="mv-booking-card-wrapper creq-mobile-card" data-req-id="<?= $reqId ?>">
            <div class="mv-booking-card">
                <div class="mv-thumb-wrap is-avatar">
                    <div class="mv-thumb-avatar"><?= e($initial) ?></div>
                </div>
                <div class="mv-details">
                    <div class="mv-code"><?= e($r['request_no']) ?> &bull; <?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></div>
                    <div class="mv-tour-title" title="<?= e($r['student_name']) ?>">
                        <?= e($r['student_name']) ?> <span class="font-mono text-[11px] text-sky-700">(<?= e($r['student_code']) ?>)</span>
                    </div>
                    <div class="mv-date-duration">
                        <i class="fas fa-building"></i>
                        <span><?= e($r['centre_name']) ?> (<?= e($r['centre_code'] ?? '') ?>)</span>
                    </div>
                    <div class="mv-passenger">
                        <i class="fas fa-book-open"></i>
                        <span><?= e($courseTitle) ?> &bull; <?= e($r['completion_date']) ?></span>
                    </div>
                    <div class="mv-vehicle font-mono">
                        <i class="fas fa-rupee-sign"></i>
                        <span>Fee &#8377;<?= e($elig['certification_fee']) ?> &bull; Paid &#8377;<?= e($elig['verified_paid_amount']) ?><?= !empty($elig['is_waived']) ? ' &bull; Waived &#8377;' . e($elig['waived_amount']) : '' ?></span>
                    </div>
                    <?php if (!empty($r['official_certificate_id'])): ?>
                        <div class="mv-vehicle font-mono text-emerald-700 font-bold">
                            <i class="fas fa-certificate"></i>
                            <span><?= e($r['official_certificate_id']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mv-right-col">
                    <div class="flex flex-col items-end gap-1">
                        <span class="badge <?= e($stMeta['badge']) ?> text-[10px]"><?= e($stMeta['label']) ?></span>
                        <span class="badge <?= e($payMeta['badge']) ?> text-[10px]"><?= e($payMeta['label']) ?></span>
                    </div>
                    <div class="mv-price <?= $outMinor > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">
                        <?= $outMinor > 0 ? 'Due &#8377;' . e($elig['outstanding_amount']) : '&#8377;' . e($elig['certification_fee']) ?>
                    </div>
                </div>
            </div>
            <div class="mv-card-actions justify-between">
                <div class="flex-1 min-w-0"><?= $primaryHtml ?></div>
                <div class="shrink-0"><?= $menuHtml ?></div>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
