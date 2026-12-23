<?php
declare(strict_types=1);

/**
 * Shared PHP row and mobile-card renderer for Admin Certificate Requests.
 * Used identically by both initial SSR (`requests.php`) and AJAX JSON updates (`request_actions.php`).
 */

if (!function_exists('buildCertRequestPayloadAttr')) {
    function buildCertRequestPayloadAttr(array $r, array $elig): string
    {
        $stMeta  = getCertificateRequestStatusMeta((string)$r['status']);
        $payMeta = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
        $regNo   = trim((string)($r['generated_registration_no'] ?? $r['effective_reg_no'] ?? $r['sc_reg_no'] ?? $r['stu_reg_no'] ?? ''));
        $enrNo   = trim((string)($r['generated_enrollment_no'] ?? $r['effective_enroll_no'] ?? $r['sc_enr_no'] ?? $r['stu_enr_no'] ?? ''));

        $payload = [
            'id'                          => (int)$r['id'],
            'request_no'                  => (string)$r['request_no'],
            'status'                      => (string)$r['status'],
            'status_label'                => (string)$stMeta['label'],
            'student_name'                => (string)$r['student_name'],
            'student_code'                => (string)$r['student_code'],
            'centre_id'                   => (int)$r['centre_id'],
            'centre_name'                 => (string)$r['centre_name'],
            'centre_code'                 => (string)($r['centre_code'] ?? ''),
            'course_name'                 => (string)($r['course_title'] ?? $r['course_name'] ?? ''),
            'course_code'                 => (string)($r['course_code'] ?? ''),
            'completion_date'             => (string)($r['completion_date'] ?? ''),
            'grade'                       => (string)($r['grade'] ?? ''),
            'completion_status'           => !empty($elig['sc_completed']) ? 'Completed' : 'Incomplete',
            'effective_reg_no'            => $regNo,
            'effective_enroll_no'         => $enrNo,
            'certification_fee'           => (string)$elig['certification_fee'],
            'verified_paid_amount'        => (string)$elig['verified_paid_amount'],
            'waived_amount'               => (string)$elig['waived_amount'],
            'pending_alloc_amount'        => (string)$elig['pending_alloc_amount'],
            'outstanding_amount'          => (string)$elig['outstanding_amount'],
            'is_waived'                   => (bool)$elig['is_waived'],
            'is_fully_paid'               => (bool)$elig['is_fully_paid'],
            'is_payment_settled'          => !empty($elig['is_payment_settled']),
            'student_verified'            => !empty($elig['student_verified']),
            'numbers_generated'           => !empty($elig['numbers_generated']),
            'can_verify_student'          => !empty($elig['can_verify_student']),
            'can_generate_numbers'        => !empty($elig['can_generate_numbers']),
            'can_issue'                   => !empty($elig['can_issue']),
            'can_authorize_issue'         => !empty($elig['can_authorize_issue']),
            'fee_waiver_reason'           => (string)($r['fee_waiver_reason'] ?? ''),
            'effective_payment_status'    => (string)$elig['effective_payment_status'],
            'payment_status_label'        => (string)$payMeta['label'],
            'correction_notes'            => (string)($r['correction_notes'] ?? ''),
            'rejection_reason'            => (string)($r['rejection_reason'] ?? ''),
            'created_at'                  => (string)($r['created_at'] ?? ''),
            'official_certificate_id'     => (string)($r['official_certificate_id'] ?? $r['official_cert_code'] ?? ''),
            'official_cert_db_id'         => (int)($r['official_cert_db_id'] ?? $r['certificate_id'] ?? 0),
            'certificate_id'              => (int)($r['certificate_id'] ?? 0),
            'cert_status'                 => (string)($r['cert_status'] ?? ''),
            'cert_preview_reviewed'       => (int)($r['cert_preview_reviewed'] ?? 0) === 1,
            'cert_shared_with_institute'  => (int)($r['cert_shared_with_institute'] ?? 0) === 1,
            'certificate_stage_key'       => (string)($elig['certificate_stage_key'] ?? 'not_available'),
            'first_pending_payment_id'    => (int)($r['first_pending_payment_id'] ?? 0),
            'first_pending_payment_no'    => (string)($r['first_pending_payment_no'] ?? ''),
        ];
        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

if (!function_exists('renderCertColumnHtml')) {
    function renderCertColumnHtml(array $r, array $elig, string $payloadJson): string
    {
        $stageKey    = (string)($elig['certificate_stage_key'] ?? 'not_available');
        $certCode    = (string)($r['official_certificate_id'] ?? $r['official_cert_code'] ?? '');
        $certDbId    = (int)($r['official_cert_db_id'] ?? $r['certificate_id'] ?? 0);
        $escapedJson = e($payloadJson);
        $viewHref    = $certCode !== '' ? ('view.php?id=' . urlencode($certCode)) : ($certDbId > 0 ? ('view.php?cert_id=' . $certDbId) : '#');

        switch ($stageKey) {
            case 'ready_to_generate':
                return '<a href="generate.php?request_id=' . (int)$r['id'] . '" class="btn btn-xs btn-success font-semibold whitespace-nowrap">'
                     . '<i class="fas fa-award mr-1"></i>Generate Certificate</a>';

            case 'generated':
                return '<a href="' . e($viewHref) . '" class="btn btn-xs btn-outline-primary font-semibold whitespace-nowrap">'
                     . '<i class="fas fa-eye mr-1"></i>Preview</a>';

            case 'reviewed':
                $html = '<div class="inline-flex items-center gap-1 whitespace-nowrap">'
                      . '<a href="' . e($viewHref) . '" class="btn btn-xs btn-outline-primary font-semibold"><i class="fas fa-eye mr-1"></i>Preview</a>';
                if ((int)($r['centre_id'] ?? 0) > 0) {
                    $html .= '<button type="button" class="btn btn-xs btn-primary font-semibold js-open-share-cert" style="background:#0B1F3A;border-color:#0B1F3A;" data-req="' . $escapedJson . '"><i class="fas fa-paper-plane mr-1"></i>Send</button>';
                }
                return $html . '</div>';

            case 'shared':
                return '<div class="inline-flex items-center gap-1.5 whitespace-nowrap">'
                     . renderListingStatusPill('Shared', 'success')
                     . '<a href="' . e($viewHref) . '" class="btn btn-xs btn-outline-secondary font-semibold">View</a>'
                     . '</div>';

            case 'revoked':
                return renderListingStatusPill('Revoked', 'danger');

            case 'numbers_pending':
                return renderListingStatusPill('Numbers Pending', 'info');

            case 'verification_pending':
                return renderListingStatusPill('Awaiting Verification', 'warning');

            default:
                return '<span class="text-xs text-slate-400 font-medium">Not Available</span>';
        }
    }
}

if (!function_exists('renderCertRequestMenuBoxHtml')) {
    function renderCertRequestMenuBoxHtml(array $r, array $elig, string $payloadJson): string
    {
        $reqId       = (int)$r['id'];
        $escapedJson = e($payloadJson);
        $canPayMgr   = function_exists('userCanAccess') ? userCanAccess('institute_payments_manage') : false;
        $st          = (string)($r['status'] ?? '');
        $certCode    = (string)($r['official_certificate_id'] ?? $r['official_cert_code'] ?? '');
        $certDbId    = (int)($r['official_cert_db_id'] ?? $r['certificate_id'] ?? 0);
        $certValid   = strtolower((string)($r['cert_status'] ?? 'valid')) === 'valid';
        $certRev     = (int)($r['cert_preview_reviewed'] ?? 0) === 1;
        $certShared  = (int)($r['cert_shared_with_institute'] ?? 0) === 1;
        $hasCentre   = (int)($r['centre_id'] ?? 0) > 0;

        $primaryItems = '';
        if ($st === 'issued' && $certCode !== '') {
            $viewHref   = 'view.php?id=' . urlencode($certCode);
            $printHref  = 'print.php?id=' . urlencode($certCode);
            $certTok    = trim((string)($r['official_verification_token'] ?? ''));
            $verifyHref = ($certTok !== '' && isValidVerificationTokenFormat($certTok))
                ? buildCertificateVerificationUrl($certTok, true)
                : appUrl('verify-certificate.php?id=' . urlencode($certCode));
            $primaryItems .= '<a href="' . e($viewHref) . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Preview Certificate</span></a>';
            if ($certValid) {
                $primaryItems .= '<a href="' . e($printHref) . '" target="_blank" class="action-dropdown-item success"><i class="fas fa-print"></i> <span>Print Certificate</span></a>';
                if ($hasCentre && !$certShared) {
                    if ($certRev) {
                        $primaryItems .= '<button type="button" class="action-dropdown-item view js-open-share-cert" data-req="' . $escapedJson . '"><i class="fas fa-paper-plane"></i> <span>Send to Institute</span></button>';
                    } else {
                        $primaryItems .= '<a href="' . e($viewHref) . '" class="action-dropdown-item warning"><i class="fas fa-clipboard-check"></i> <span>Review Preview to Send</span></a>';
                    }
                }
            }
            $primaryItems .= '<a href="' . e($verifyHref) . '" target="_blank" class="action-dropdown-item"><i class="fas fa-shield-check"></i> <span>Public Verification</span></a>';
        } elseif (!empty($elig['can_verify_student'])) {
            $primaryItems .= '<a href="verify_student.php?request_id=' . $reqId . '" class="action-dropdown-item view"><i class="fas fa-user-check"></i> <span>Verify Student Details</span></a>';
        } elseif (!empty($elig['can_generate_numbers'])) {
            $primaryItems .= '<button type="button" class="action-dropdown-item success js-generate-numbers" data-req-id="' . $reqId . '" data-req="' . $escapedJson . '"><i class="fas fa-hashtag"></i> <span>Generate Reg. &amp; Enroll. No.</span></button>';
        } elseif (!empty($elig['can_issue'])) {
            $primaryItems .= '<a href="generate.php?request_id=' . $reqId . '" class="action-dropdown-item success"><i class="fas fa-award"></i> <span>Generate Certificate</span></a>';
        } else {
            // Payment incomplete or awaiting correction / rejected
            if (($elig['primary_action_key'] ?? '') === 'verify_payment' && $canPayMgr) {
                $primaryItems .= '<a href="verify_payment.php?request_id=' . $reqId . '" class="action-dropdown-item view"><i class="fas fa-receipt"></i> <span>Verify Payment</span></a>';
            }
            if (!empty($elig['can_authorize_issue'])) {
                $primaryItems .= '<button type="button" class="action-dropdown-item" style="color:#6d28d9;" data-req="' . $escapedJson . '" onclick="return false;">';
                // Replace cleanly with class hook
                $primaryItems = preg_replace('/<button type="button" class="action-dropdown-item"[^>]+>.*?$/s', '', $primaryItems);
                $primaryItems .= '<button type="button" class="action-dropdown-item js-open-auth-issue" style="color:#6d28d9;" data-req="' . $escapedJson . '"><i class="fas fa-shield-halved"></i> <span>Special Waiver Authorization</span></button>';
            }
        }

        $itemsHtml = '';
        if ($primaryItems !== '') {
            $itemsHtml .= $primaryItems . '<div class="action-dropdown-divider"></div>';
        }
        $itemsHtml .= '<a href="request_view.php?id=' . $reqId . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Details</span></a>'
                    . '<a href="request_view.php?id=' . $reqId . '&tab=payments" class="action-dropdown-item"><i class="fas fa-rupee-sign"></i> <span>Payment Details</span></a>'
                    . '<a href="request_view.php?id=' . $reqId . '&tab=activity" class="action-dropdown-item"><i class="fas fa-history"></i> <span>Activity History</span></a>';

        if ($st !== 'issued' && (!empty($elig['can_request_correction']) || !empty($elig['can_reject']))) {
            $itemsHtml .= '<div class="action-dropdown-divider"></div>';
            if (!empty($elig['can_request_correction'])) {
                $itemsHtml .= '<button type="button" class="action-dropdown-item warning js-open-correction" data-req="' . $escapedJson . '"><i class="fas fa-edit"></i> <span>Request Correction</span></button>';
            }
            if (!empty($elig['can_reject'])) {
                $itemsHtml .= '<button type="button" class="action-dropdown-item delete js-open-reject" data-req="' . $escapedJson . '"><i class="fas fa-times-circle"></i> <span>Reject Request</span></button>';
            }
        }

        return renderListingActionMenuWrap($itemsHtml);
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
    function getShortCertStatusBadge(string $status, array $elig = [], string $deliveryStatus = 'issued'): string
    {
        if ($status === 'issued') {
            if (strtolower((string)($elig['certificate_stage_key'] ?? '')) === 'revoked') {
                return renderListingStatusPill('Revoked', 'danger');
            }
            return $deliveryStatus === 'delivered'
                ? renderListingStatusPill('Delivered', 'info')
                : renderListingStatusPill('Issued', 'success');
        }
        if ($status === 'rejected') {
            return renderListingStatusPill('Rejected', 'danger');
        }
        if ($status === 'correction_required') {
            return renderListingStatusPill('Correction', 'warning');
        }
        if (!empty($elig['can_issue'])) {
            return renderListingStatusPill('Numbers Ready', 'info');
        }
        if (!empty($elig['can_generate_numbers'])) {
            return renderListingStatusPill('Verified', 'info');
        }
        if (!empty($elig['can_verify_student'])) {
            return renderListingStatusPill('Pay Verified', 'warning');
        }
        return renderListingStatusPill('Pending', 'warning');
    }
}

if (!function_exists('renderCertRequestDesktopRow')) {
    function renderCertRequestDesktopRow(array $r, int $serialNo = 0): string
    {
        $reqId       = (int)$r['id'];
        $elig        = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
        $payloadJson = buildCertRequestPayloadAttr($r, $elig);
        $menuBoxHtml = renderCertRequestMenuBoxHtml($r, $elig, $payloadJson);
        $certColHtml = renderCertColumnHtml($r, $elig, $payloadJson);
        $courseTitle = (string)($r['course_title'] ?? $r['course_name'] ?? '');
        $regDisplay  = trim((string)($r['generated_registration_no'] ?? $r['effective_reg_no'] ?? ''));
        $enrDisplay  = trim((string)($r['generated_enrollment_no'] ?? $r['effective_enroll_no'] ?? ''));
        $reqTitleTip = trim($r['request_no'] . ' | Submitted: ' . date('d M Y', strtotime((string)$r['created_at'])) . ($regDisplay !== '' ? ' | Reg: ' . $regDisplay : '') . ($enrDisplay !== '' ? ' | Enroll: ' . $enrDisplay : '') . (!empty($r['official_certificate_id']) ? ' | Cert: ' . $r['official_certificate_id'] : ''));
        $stuTip      = trim(($r['student_name'] ?? '') . (!empty($r['student_code']) ? ' (' . $r['student_code'] . ')' : '') . ($regDisplay !== '' ? ' | Reg: ' . $regDisplay : ''));
        $instTip     = trim(($r['centre_name'] ?? '') . (!empty($r['centre_code']) ? ' (' . $r['centre_code'] . ')' : ''));
        $courseTip   = trim($courseTitle . (!empty($r['completion_date']) ? ' | Comp: ' . $r['completion_date'] : '') . (!empty($r['grade']) ? ' | Grade: ' . $r['grade'] : '') . ($enrDisplay !== '' ? ' | Enroll: ' . $enrDisplay : ''));

        ob_start();
        ?>
        <tr data-req-id="<?= $reqId ?>">
            <td class="col-priority-1 col-sr-no font-mono font-bold text-[#082038] text-xs" style="width:68px;" title="<?= e($reqTitleTip) ?>"><?= $serialNo > 0 ? $serialNo : e($r['request_no']) ?></td>
            <td class="col-priority-1 font-semibold text-[#082038]" title="<?= e($stuTip) ?>"><?= e($r['student_name']) ?></td>
            <td class="col-priority-2" data-column-priority="secondary" title="<?= e($instTip) ?>">
                <a href="../centres/details.php?id=<?= (int)$r['centre_id'] ?>" class="text-[#082038] no-underline hover:text-sky-700"><?= e($r['centre_name']) ?></a>
            </td>
            <td class="col-priority-3 col-optional" data-column-priority="optional" title="<?= e($courseTip) ?>"><?= e($courseTitle) ?></td>
            <td class="col-priority-1" title="Fee: &#8377;<?= e($elig['certification_fee']) ?> | Verified: &#8377;<?= e($elig['verified_paid_amount']) ?> | Outstanding: &#8377;<?= e($elig['outstanding_amount']) ?>"><?= getShortCertPayBadge((string)$elig['effective_payment_status']) ?></td>
            <td class="col-priority-1"><?= getShortCertStatusBadge((string)$r['status'], $elig, (string)($r['cert_delivery_status'] ?? 'issued')) ?></td>
            <td class="col-priority-1"><?= $certColHtml ?></td>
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
        $certColHtml = renderCertColumnHtml($r, $elig, $payloadJson);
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
                        <?= getShortCertStatusBadge((string)$r['status'], $elig, (string)($r['cert_delivery_status'] ?? 'issued')) ?>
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
                    <div class="mv-meta-item" style="grid-column:1 / -1;">
                        <span class="mv-meta-label">Certificate</span>
                        <span class="mv-meta-val"><?= $certColHtml ?></span>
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
