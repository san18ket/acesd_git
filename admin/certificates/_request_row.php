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

if (!function_exists('renderCertRequestPrimaryMenuItemsHtml')) {
    function renderCertRequestPrimaryMenuItemsHtml(array $r, array $elig, string $payloadJson): string
    {
        $reqId       = (int)$r['id'];
        $pk          = (string)$elig['primary_action_key'];
        $escapedJson = e($payloadJson);
        $paySearch   = !empty($r['first_pending_payment_no']) ? (string)$r['first_pending_payment_no'] : (string)$r['request_no'];
        $verifyUrl   = '../institute-payments/index.php?' . http_build_query(['status' => 'pending', 'search' => $paySearch]);
        $payListUrl  = '../institute-payments/index.php?' . http_build_query(['status' => 'all', 'search' => (string)$r['request_no']]);

        switch ($pk) {
            case 'approve':
                return '<button type="button" class="action-dropdown-item success js-open-approve" data-req="' . $escapedJson . '">'
                     . '<i class="fas fa-check-circle"></i> <span>Approve Request</span></button>';

            case 'verify_payment':
                return '<a href="' . e($verifyUrl) . '" class="action-dropdown-item view">'
                     . '<i class="fas fa-receipt"></i> <span>Verify Payment</span></a>';

            case 'payment_pending':
                return '<a href="' . e($payListUrl) . '" class="action-dropdown-item warning" '
                     . 'title="Verified: &#8377;' . e($elig['verified_paid_amount']) . ' | Remaining: &#8377;' . e($elig['outstanding_amount']) . '">'
                     . '<i class="fas fa-hourglass-half"></i> <span>Pay Pending (&#8377;' . e($elig['outstanding_amount']) . ')</span></a>';

            case 'awaiting_payment':
                return '<button type="button" class="action-dropdown-item warning js-open-details" data-req-id="' . $reqId . '" data-tab="payments" '
                     . 'title="No verified payment received yet — click to view payment breakdown">'
                     . '<i class="fas fa-clock"></i> <span>Awaiting Payment</span></button>';

            case 'awaiting_correction':
                return '<button type="button" class="action-dropdown-item warning js-open-details" data-req-id="' . $reqId . '" data-tab="overview" '
                     . 'title="Waiting for institute to submit required corrections">'
                     . '<i class="fas fa-exclamation-triangle"></i> <span>Awaiting Correction</span></button>';

            case 'issue':
                return '<button type="button" class="action-dropdown-item success js-open-issue" data-req="' . $escapedJson . '">'
                     . '<i class="fas fa-award"></i> <span>Issue Certificate</span></button>';

            case 'view_certificate':
                $certCode = (string)($r['official_certificate_id'] ?? '');
                $certDbId = (int)($r['certificate_id'] ?? 0);
                $viewHref = $certCode !== ''
                    ? 'view.php?certificate_id=' . urlencode($certCode)
                    : 'view.php?id=' . $certDbId;
                $dlHref   = $viewHref . '&download=1';
                return '<a href="' . e($viewHref) . '" target="_blank" class="action-dropdown-item success"><i class="fas fa-certificate"></i> <span>View Certificate</span></a>'
                     . '<a href="' . e($dlHref) . '" target="_blank" class="action-dropdown-item view"><i class="fas fa-download"></i> <span>Download Certificate</span></a>';

            default:
                return '';
        }
    }
}

if (!function_exists('renderCertRequestMenuBoxHtml')) {
    function renderCertRequestMenuBoxHtml(array $r, array $elig, string $payloadJson): string
    {
        $reqId       = (int)$r['id'];
        $escapedJson = e($payloadJson);
        $primaryHtml = renderCertRequestPrimaryMenuItemsHtml($r, $elig, $payloadJson);

        $items = [];
        if ($primaryHtml !== '') {
            $items[] = $primaryHtml;
            $items[] = '<div class="action-dropdown-divider"></div>';
        }
        $items[] = '<button type="button" class="action-dropdown-item view js-open-details" data-req-id="' . $reqId . '" data-tab="overview"><i class="fas fa-eye"></i> <span>View Details</span></button>';
        $items[] = '<button type="button" class="action-dropdown-item js-open-details" data-req-id="' . $reqId . '" data-tab="payments"><i class="fas fa-rupee-sign"></i> <span>Payment Details</span></button>';
        $items[] = '<button type="button" class="action-dropdown-item js-open-details" data-req-id="' . $reqId . '" data-tab="activity"><i class="fas fa-history"></i> <span>Activity History</span></button>';

        $hasStateActions = !empty($elig['can_mark_under_review']) || !empty($elig['can_request_correction']) || !empty($elig['can_waive_fee']) || !empty($elig['can_reject']);
        if ($hasStateActions) {
            $items[] = '<div class="action-dropdown-divider"></div>';
        }
        if (!empty($elig['can_mark_under_review'])) {
            $items[] = '<button type="button" class="action-dropdown-item view js-quick-action" data-req-id="' . $reqId . '" data-action="under_review"><i class="fas fa-search"></i> <span>Mark Under Review</span></button>';
        }
        if (!empty($elig['can_request_correction'])) {
            $items[] = '<button type="button" class="action-dropdown-item warning js-open-correction" data-req="' . $escapedJson . '"><i class="fas fa-edit"></i> <span>Request Correction</span></button>';
        }
        if (!empty($elig['can_waive_fee'])) {
            $items[] = '<button type="button" class="action-dropdown-item js-open-waive" data-req="' . $escapedJson . '" style="color:#7e22ce;"><i class="fas fa-hand-holding-heart" style="color:#9333ea;"></i> <span>Authorize Fee Waiver</span></button>';
        }
        if (!empty($elig['can_reject'])) {
            $items[] = '<button type="button" class="action-dropdown-item danger js-open-reject" data-req="' . $escapedJson . '"><i class="fas fa-times-circle"></i> <span>Reject Request</span></button>';
        }

        return '<div class="action-dropdown-wrap">'
             . '<button type="button" class="action-toggle-btn" onclick="toggleActions(this, event)" title="Actions" aria-label="Actions" aria-expanded="false">'
             . '<i class="fas fa-ellipsis-v"></i> <span>Actions</span>'
             . '</button>'
             . '<div class="action-dropdown-menu">' . implode('', $items) . '</div>'
             . '</div>';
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
    function getShortCertStatusBadge(string $status): string
    {
        return match ($status) {
            'pending'             => renderListingStatusPill('Pending', 'warning'),
            'under_review'        => renderListingStatusPill('Under Review', 'info'),
            'correction_required' => renderListingStatusPill('Correction', 'warning'),
            'approved'            => renderListingStatusPill('Approved', 'info'),
            'issued'              => renderListingStatusPill('Issued', 'success'),
            'rejected'            => renderListingStatusPill('Rejected', 'danger'),
            default               => renderListingStatusPill(ucwords(str_replace('_', ' ', $status)), 'muted'),
        };
    }
}

if (!function_exists('renderCertRequestDesktopRow')) {
    function renderCertRequestDesktopRow(array $r): string
    {
        $reqId       = (int)$r['id'];
        $elig        = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
        $payloadJson = buildCertRequestPayloadAttr($r, $elig);
        $menuBoxHtml = renderCertRequestMenuBoxHtml($r, $elig, $payloadJson);
        $courseTitle = (string)($r['course_title'] ?? $r['course_name'] ?? '');
        $reqTitleTip = trim($r['request_no'] . (!empty($r['official_certificate_id']) ? ' | Cert: ' . $r['official_certificate_id'] : ''));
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
            <td class="col-priority-2 text-xs text-slate-600" data-column-priority="secondary"><?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></td>
            <td class="col-priority-1" title="Fee: &#8377;<?= e($elig['certification_fee']) ?> | Verified: &#8377;<?= e($elig['verified_paid_amount']) ?> | Outstanding: &#8377;<?= e($elig['outstanding_amount']) ?>"><?= getShortCertPayBadge((string)$elig['effective_payment_status']) ?></td>
            <td class="col-priority-1"><?= getShortCertStatusBadge((string)$r['status']) ?></td>
            <td class="col-priority-1 table-col-actions text-end">
                <?= $menuBoxHtml ?>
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
        $menuBoxHtml = renderCertRequestMenuBoxHtml($r, $elig, $payloadJson);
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
                        <?= getShortCertStatusBadge((string)$r['status']) ?>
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
            <div class="mv-card-actions justify-end">
                <?= $menuBoxHtml ?>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
