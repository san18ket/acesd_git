<?php
declare(strict_types=1);

$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$centreId = (int)($_GET['id'] ?? 0);
$centre   = $centreId > 0 ? getCentreById($centreId) : null;
if (!$centre) {
    flashSet('centres_error', 'Training institute not found.');
    header('Location: index.php?type=authorised_centre');
    exit;
}

$tab = trim((string)($_GET['tab'] ?? 'overview'));
$allowedTabs = ['overview', 'students', 'courses', 'certificates', 'payments', 'account', 'activity'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'overview';
}

$pdo     = getPdo();
$adminId = (int)($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_det_err', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'update_auth_status') {
            $newSt  = (string)($_POST['new_status'] ?? '');
            $reason = trim((string)($_POST['reason'] ?? ''));
            $res    = updateInstituteAuthStatus($centreId, $newSt, $adminId, $reason);
            flashSet(!empty($res['success']) ? 'inst_det_ok' : 'inst_det_err', (string)($res['message'] ?? 'Status updated.'));
        } elseif ($act === 'sync_courses') {
            $courseIds = array_map('intval', (array)($_POST['course_ids'] ?? []));
            $res       = syncInstituteAuthorizedCourses($centreId, $courseIds, $adminId);
            flashSet(!empty($res['success']) ? 'inst_det_ok' : 'inst_det_err', !empty($res['success']) ? 'Authorized courses updated.' : 'Unable to update courses.');
            $tab = 'courses';
        } elseif ($act === 'toggle_public_listing') {
            $isListed = !empty($_POST['is_public_listed']) ? 1 : 0;
            $pdo->prepare('UPDATE `centres` SET `is_public_listed` = :l WHERE `id` = :id')->execute([':l' => $isListed, ':id' => $centreId]);
            flashSet('inst_det_ok', $isListed === 1 ? 'Institute enabled in Public Directory.' : 'Institute hidden from Public Directory.');
        } elseif ($act === 'create_account') {
            $res = createInstituteAccountForCentre($centreId, $_POST, $adminId);
            if (!empty($res['success'])) {
                flashSet('inst_det_ok', 'Created portal account "' . $res['username'] . '" with temporary password: ' . $res['temp_password']);
            } else {
                flashSet('inst_det_err', (string)($res['message'] ?? 'Unable to create account.'));
            }
            $tab = 'account';
        } elseif ($act === 'reset_account_pwd') {
            $aid = (int)($_POST['account_id'] ?? 0);
            $res = resetInstituteAccountPassword($aid, $adminId);
            flashSet(!empty($res['success']) ? 'inst_det_ok' : 'inst_det_err',
                !empty($res['success'])
                    ? 'Temporary password for ' . $res['username'] . ': ' . $res['temp_password']
                    : (string)($res['message'] ?? 'Failed to reset password.')
            );
            $tab = 'account';
        } elseif ($act === 'toggle_account_active') {
            $aid = (int)($_POST['account_id'] ?? 0);
            $actVal = (int)($_POST['is_active'] ?? 0);
            $res = toggleInstituteAccountActive($aid, $actVal, $adminId);
            flashSet(!empty($res['success']) ? 'inst_det_ok' : 'inst_det_err', !empty($res['success']) ? 'Account status updated.' : (string)($res['message'] ?? 'Failed.'));
            $tab = 'account';
        }
    }
    header('Location: details.php?id=' . $centreId . '&tab=' . urlencode($tab));
    exit;
}

$metrics   = getInstituteDashboardMetrics($centreId);
$allCourses = $pdo->query("SELECT `id`, COALESCE(NULLIF(`title`, ''), `name`) AS `title`, `course_code`, `certification_fee`, `status` FROM `courses` WHERE `status` = 1 AND `is_active` = 1 ORDER BY `title` ASC")->fetchAll();
$authCourses = getInstituteAuthorizedCourses($centreId, true);
$authCourseIds = array_map(static fn($r) => (int)$r['id'], $authCourses);

$accounts  = getInstituteAccountsByCentre($centreId);
$students  = $tab === 'students' ? listInstituteEnrollments($centreId, ['search' => trim((string)($_GET['search'] ?? ''))], 1, 50) : ['rows' => []];
$certReqs  = $tab === 'certificates' ? listCertificateRequests(['centre_id' => $centreId], 1, 50) : ['rows' => []];
$payments  = $tab === 'payments' ? listInstitutePayments(['centre_id' => $centreId], 1, 50) : ['rows' => []];

$activityRows = [];
if ($tab === 'activity') {
    $aStmt = $pdo->prepare("SELECT * FROM `admin_activity_logs` WHERE (`entity_type` IN ('centre', 'institute_inquiry', 'institute_account') AND `entity_id` = :cid) OR `summary` LIKE :codeLike ORDER BY `id` DESC LIMIT 60");
    $aStmt->execute([':cid' => $centreId, ':codeLike' => '%' . ($centre['centre_code'] ?: 'NEVER') . '%']);
    $activityRows = $aStmt->fetchAll();
}

$flashOk  = flashGet('inst_det_ok');
$flashErr = flashGet('inst_det_err');
$csrf     = ensureCsrfToken();

$aSt = (string)($centre['auth_status'] ?? 'active');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($centre['centre_name']) ?> — Institute Details</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
    <?= renderListingMobileHeader([
        'title'       => e($centre['centre_name']),
        'back_url'    => adminUrl('centres/index.php?type=authorised_centre'),
        'action_html' => '<a href="edit.php?id=' . $centreId . '" class="mv-add-btn"><i class="fa-solid fa-pen"></i><span>Edit</span></a>',
        'show_search' => false,
    ]) ?>

    <?php
    $hdrActions = '';
    if (userCanAccess('institute_portal_view')) {
        $hdrActions .= '<form method="POST" action="open_portal.php" target="_blank" class="inline">'
            . csrfField()
            . '<input type="hidden" name="centre_id" value="' . $centreId . '" />'
            . '<button type="submit" class="btn btn-primary"><i class="fa-solid fa-arrow-up-right-from-square"></i><span>Open Institute Portal</span></button></form>';
    }
    $hdrActions .= '<a href="edit.php?id=' . $centreId . '" class="btn btn-outline"><i class="fa-solid fa-pen"></i><span>Edit Profile</span></a>';

    echo renderListingPageHeader([
        'title'       => e($centre['centre_name']),
        'description' => 'Centre Code: ' . e($centre['centre_code'] ?? '') . ' • Status: ' . e(ucfirst($aSt)),
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Authorised Centres', 'url' => adminUrl('centres/index.php?type=authorised_centre')],
            ['label' => e($centre['centre_code'] ?? 'Details')],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <!-- Tab Bar -->
    <div class="flex flex-wrap gap-2 mb-4">
        <?php foreach ($allowedTabs as $tKey): ?>
        <a href="details.php?id=<?= $centreId ?>&tab=<?= e($tKey) ?>" class="btn btn-sm <?= $tab === $tKey ? 'btn-primary' : 'btn-outline-secondary' ?>" style="<?= $tab === $tKey ? 'background:#002d54;border-color:#002d54;' : '' ?>">
            <?= e(ucfirst($tKey)) ?>
        </a>
        <?php endforeach; ?>
    </div>

    <?php if ($tab === 'overview'):
        $detKpiCards = [
            ['kpi_key' => 'stu', 'label' => 'Unique Students', 'value' => (int)$metrics['unique_students'], 'sub' => (int)$metrics['self_registered'] . ' self / ' . (int)$metrics['institute_registered'] . ' inst', 'icon' => 'fa-solid fa-user-graduate', 'icon_class' => 'icon-navy', 'tone' => 'navy'],
            ['kpi_key' => 'enr', 'label' => 'Enrollments', 'value' => (int)$metrics['total_enrollments'], 'sub' => 'Total course seats', 'icon' => 'fa-solid fa-book-open', 'icon_class' => 'icon-sky', 'tone' => 'sky'],
            ['kpi_key' => 'cert', 'label' => 'Certified', 'value' => (int)$metrics['certified_students'], 'sub' => 'Credentials issued', 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
            ['kpi_key' => 'pay', 'label' => 'Verified Payments', 'value' => '₹' . number_format((float)$metrics['verified_payments'], 2), 'sub' => 'Outst: ₹' . number_format((float)$metrics['outstanding_fees'], 2), 'icon' => 'fa-solid fa-indian-rupee-sign', 'icon_class' => 'icon-teal', 'tone' => 'teal'],
        ];
    ?>
        <?= renderListingKpiGrid($detKpiCards, 'listingKpiGrid') ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="glass-card">
                <h5 class="font-bold mb-3">Institute Identity &amp; Authorization Metadata</h5>
                <div class="flex items-center gap-3 mb-4 pb-3 border-b border-slate-100">
                    <?php if (!empty($centre['owner_photo'])): ?>
                        <img src="<?= e(adminUrl('centres/photo.php?centre_id=' . $centreId)) ?>" alt="Owner Photograph" class="w-16 h-16 rounded-2xl object-cover border border-slate-200 shadow-sm shrink-0" />
                    <?php else: ?>
                        <div class="w-16 h-16 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 shrink-0">
                            <i class="fas fa-user-tie text-xl"></i>
                        </div>
                    <?php endif; ?>
                    <div class="min-w-0">
                        <div class="font-bold text-slate-900 truncate"><?= e($centre['contact_person'] ?: $centre['centre_name']) ?></div>
                        <div class="text-xs text-slate-500">Institute Owner / Authorized Head</div>
                    </div>
                </div>
                <dl class="grid grid-cols-2 gap-2 text-sm">
                    <dt class="text-slate-500">Centre Code</dt><dd class="font-mono font-bold"><?= e($centre['centre_code'] ?? '') ?></dd>
                    <dt class="text-slate-500">Authorization Ref</dt><dd class="font-mono font-bold"><?= e($centre['authorization_ref'] ?: 'N/A') ?></dd>
                    <dt class="text-slate-500">Authorized Date</dt><dd><?= !empty($centre['authorized_at']) ? e(date('d M Y', strtotime((string)$centre['authorized_at']))) : '—' ?></dd>
                    <dt class="text-slate-500">Institute Type</dt><dd><?= e($centre['institute_type'] ?: 'Authorised Training Centre') ?></dd>
                    <dt class="text-slate-500">Contact Person</dt><dd><?= e($centre['contact_person'] ?: '—') ?></dd>
                    <dt class="text-slate-500">Phone / Email</dt><dd><?= e($centre['phone']) ?> / <?= e($centre['email']) ?></dd>
                    <dt class="text-slate-500">Address</dt><dd><?= e($centre['address_line'] . ', ' . $centre['city'] . ', ' . $centre['state'] . ' - ' . $centre['pincode']) ?></dd>
                    <dt class="text-slate-500">Public Directory</dt>
                    <dd>
                        <form method="POST" class="inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="toggle_public_listing" />
                            <input type="hidden" name="is_public_listed" value="<?= (int)($centre['is_public_listed'] ?? 1) === 1 ? 0 : 1 ?>" />
                            <button type="submit" class="btn btn-sm <?= (int)($centre['is_public_listed'] ?? 1) === 1 ? 'btn-success' : 'btn-outline-secondary' ?>">
                                <?= (int)($centre['is_public_listed'] ?? 1) === 1 ? 'Publicly Listed' : 'Hidden from Directory' ?>
                            </button>
                        </form>
                    </dd>
                </dl>
            </div>

            <div class="glass-card">
                <h5 class="font-bold mb-3">Authorization Lifecycle Controls</h5>
                <p class="text-xs text-slate-600 mb-3">Suspending or deactivating an institute blocks new inquiries, portal access, and new requests while preserving all historical students and valid issued certificates.</p>
                <form method="POST" class="space-y-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="update_auth_status" />
                    <div>
                        <label class="form-label text-xs font-semibold">Set Status</label>
                        <select name="new_status" class="form-select">
                            <option value="active" <?= $aSt === 'active' ? 'selected' : '' ?>>Active (Authorized)</option>
                            <option value="suspended" <?= $aSt === 'suspended' ? 'selected' : '' ?>>Suspended (Temporary Hold)</option>
                            <option value="inactive" <?= $aSt === 'inactive' ? 'selected' : '' ?>>Inactive (Terminated/Archived)</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label text-xs font-semibold">Reason / Administrative Note</label>
                        <textarea name="reason" rows="2" class="form-control" placeholder="Required if suspending or deactivating..."><?= e($centre['suspension_reason'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-warning font-bold">Update Authorization Status</button>
                </form>
            </div>
        </div>

    <?php elseif ($tab === 'students'): ?>
        <section class="table-card">
            <?= renderListingSectionHeader('Institute Course Enrollments', count($students['rows'])) ?>
            <?php if (empty($students['rows'])): ?>
                <?= renderListingEmptyState('No Enrollments Recorded', 'No enrollments recorded under this institute yet.', '', 'fas fa-user-graduate') ?>
            <?php else: ?>
                <div class="modern-table-container">
                    <table class="modern-table">
                        <thead><tr><th class="col-priority-1" style="width:68px;">Sr. No.</th><th>Name</th><th class="col-priority-2">Course</th><th class="col-priority-3">Enrollment No.</th><th class="col-priority-3">Source</th><th>Status</th><th class="col-priority-2">Certificate</th></tr></thead>
                        <tbody>
                            <?php foreach ($students['rows'] as $idx => $s):
                                $srNo = $idx + 1;
                            ?>
                            <tr>
                                <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                <td title="<?= e($s['student_code'] ?? '') ?>"><a href="../students/view.php?id=<?= (int)$s['student_db_id'] ?>" class="tbl-primary-text no-underline text-sky-800 hover:underline"><?= e($s['student_name']) ?></a></td>
                                <td class="col-priority-2 text-xs font-medium"><?= e($s['course_title']) ?></td>
                                <td class="col-priority-3 font-mono text-xs"><?= e($s['enrollment_no'] ?? '—') ?></td>
                                <td class="col-priority-3"><span class="badge bg-slate-100 text-slate-800"><?= e(ucfirst((string)($s['registration_source'] ?? 'self'))) ?></span></td>
                                <td><span class="cust-toggle-pill <?= ($s['sc_status'] ?? '') === 'certified' ? 'is-active' : 'is-info' ?>"><?= e(ucfirst((string)$s['sc_status'])) ?></span></td>
                                <td class="col-priority-2"><?= !empty($s['issued_certificate_id']) ? '<span class="cust-toggle-pill is-active">' . e($s['issued_certificate_id']) . '</span>' : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="cards-grid">
                    <?php foreach ($students['rows'] as $idx => $s):
                        $srNo = $idx + 1;
                    ?>
                    <div class="mv-booking-card-wrapper">
                        <div class="mv-booking-card">
                            <div class="mv-card-header">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                        <a href="../students/view.php?id=<?= (int)$s['student_db_id'] ?>" class="mv-card-title truncate no-underline block"><?= e($s['student_name']) ?></a>
                                    </div>
                                    <div class="mv-card-sub"><?= e($s['course_title']) ?></div>
                                </div>
                                <span class="cust-toggle-pill <?= ($s['sc_status'] ?? '') === 'certified' ? 'is-active' : 'is-info' ?>"><?= e(ucfirst((string)$s['sc_status'])) ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <?php elseif ($tab === 'courses'): ?>
        <div class="glass-card">
            <h5 class="font-bold mb-2">Authorized Courses Management</h5>
            <p class="text-xs text-slate-600 mb-3">Only checked courses will appear in student self-registration and portal enrollment for this institute. Unchecking a course preserves historical enrollments.</p>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="sync_courses" />
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 mb-4">
                    <?php foreach ($allCourses as $c):
                        $checked = in_array((int)$c['id'], $authCourseIds, true);
                    ?>
                    <label class="flex items-start gap-2 p-3 rounded-xl border <?= $checked ? 'border-sky-400 bg-sky-50' : 'border-slate-200 bg-white' ?> cursor-pointer">
                        <input type="checkbox" name="course_ids[]" value="<?= (int)$c['id'] ?>" <?= $checked ? 'checked' : '' ?> class="form-check-input mt-1" />
                        <div>
                            <div class="text-sm font-semibold"><?= e($c['title']) ?></div>
                            <div class="text-xs text-slate-500">Code: <?= e($c['course_code']) ?> • Cert Fee: &#8377;<?= number_format((float)$c['certification_fee'], 2) ?></div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">Save Authorized Courses</button>
            </form>
        </div>

    <?php elseif ($tab === 'certificates'): ?>
        <section class="table-card">
            <?= renderListingSectionHeader('Certificate Requests', count($certReqs['rows'])) ?>
            <?php if (empty($certReqs['rows'])): ?>
                <?= renderListingEmptyState('No Certificate Requests', 'No certificate requests submitted by this institute.', '', 'fas fa-certificate') ?>
            <?php else: ?>
                <div class="modern-table-container">
                    <table class="modern-table">
                        <thead><tr><th class="col-priority-1" style="width:68px;">Sr. No.</th><th>Request No.</th><th>Student</th><th class="col-priority-2">Course</th><th>Fee / Paid</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($certReqs['rows'] as $idx => $cr):
                                $srNo = $idx + 1;
                            ?>
                            <tr>
                                <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                <td><code class="tbl-code-pill font-bold"><?= e($cr['request_no']) ?></code></td>
                                <td><div class="tbl-primary-text"><?= e($cr['student_name']) ?></div></td>
                                <td class="col-priority-2 text-xs font-medium"><?= e($cr['course_title']) ?></td>
                                <td class="font-mono text-xs">&#8377;<?= number_format((float)$cr['certification_fee'], 2) ?> / <span class="text-emerald-700 font-bold">&#8377;<?= number_format((float)$cr['verified_paid'], 2) ?></span></td>
                                <td><span class="cust-toggle-pill is-info"><?= e(ucwords(str_replace('_', ' ', (string)$cr['status']))) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="cards-grid">
                    <?php foreach ($certReqs['rows'] as $idx => $cr):
                        $srNo = $idx + 1;
                    ?>
                    <div class="mv-booking-card-wrapper">
                        <div class="mv-booking-card">
                            <div class="mv-card-header">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                        <div class="mv-card-title truncate"><?= e($cr['student_name']) ?></div>
                                    </div>
                                    <div class="mv-card-sub"><?= e($cr['request_no']) ?> &bull; <?= e($cr['course_title']) ?></div>
                                </div>
                                <span class="cust-toggle-pill is-info"><?= e(ucwords(str_replace('_', ' ', (string)$cr['status']))) ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <?php elseif ($tab === 'payments'): ?>
        <section class="table-card">
            <?= renderListingSectionHeader('Submitted Certification Payments', count($payments['rows'])) ?>
            <?php if (empty($payments['rows'])): ?>
                <?= renderListingEmptyState('No Certification Payments', 'No certification payments submitted yet.', '', 'fas fa-money-bill-wave') ?>
            <?php else: ?>
                <div class="modern-table-container">
                    <table class="modern-table">
                        <thead><tr><th class="col-priority-1" style="width:68px;">Sr. No.</th><th>Payment No.</th><th>Amount</th><th class="col-priority-2">Method / Ref</th><th class="col-priority-3">Date</th><th>Status</th><th class="table-col-actions text-right">Receipt</th></tr></thead>
                        <tbody>
                            <?php foreach ($payments['rows'] as $idx => $p):
                                $srNo = $idx + 1;
                            ?>
                            <tr>
                                <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                <td><code class="tbl-code-pill font-bold"><?= e($p['payment_no']) ?></code></td>
                                <td class="font-bold font-mono text-slate-900">&#8377;<?= number_format((float)$p['amount'], 2) ?></td>
                                <td class="col-priority-2 text-xs"><?= e($p['payment_method']) ?> • <?= e($p['transaction_reference'] ?: '—') ?></td>
                                <td class="col-priority-3 text-xs"><?= e($p['payment_date']) ?></td>
                                <td><span class="cust-toggle-pill <?= $p['status'] === 'verified' ? 'is-active' : ($p['status'] === 'rejected' ? 'is-inactive' : 'is-warning') ?>"><?= e(ucfirst((string)$p['status'])) ?></span></td>
                                <td class="table-col-actions text-right text-xs"><?= !empty($p['receipt_no']) ? '<a href="../institute-payments/receipt.php?id=' . (int)$p['id'] . '" target="_blank" class="text-sky-700 font-semibold">' . e($p['receipt_no']) . '</a>' : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="cards-grid">
                    <?php foreach ($payments['rows'] as $idx => $p):
                        $srNo = $idx + 1;
                    ?>
                    <div class="mv-booking-card-wrapper">
                        <div class="mv-booking-card">
                            <div class="mv-card-header">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                        <div class="mv-card-title">&#8377;<?= number_format((float)$p['amount'], 2) ?></div>
                                    </div>
                                    <div class="mv-card-sub"><?= e($p['payment_no']) ?> &bull; <?= e($p['payment_date']) ?></div>
                                </div>
                                <span class="cust-toggle-pill <?= $p['status'] === 'verified' ? 'is-active' : 'is-warning' ?>"><?= e(ucfirst((string)$p['status'])) ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <?php elseif ($tab === 'account'): ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="glass-card">
                <h5 class="font-bold mb-3">Institute Portal Accounts</h5>
                <?php if (empty($accounts)): ?>
                    <p class="text-slate-500 text-sm">No portal account created yet for this institute.</p>
                <?php else: foreach ($accounts as $acc): ?>
                    <div class="border border-slate-200 rounded-xl p-3 mb-2">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="font-bold"><?= e($acc['full_name']) ?></div>
                                <div class="font-mono text-xs text-slate-600"><?= e($acc['username']) ?> • <?= e($acc['email']) ?></div>
                            </div>
                            <span class="badge <?= (int)$acc['is_active'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>"><?= (int)$acc['is_active'] === 1 ? 'Active' : 'Disabled' ?></span>
                        </div>
                        <div class="flex gap-2 mt-2">
                            <form method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="reset_account_pwd" />
                                <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                <button type="submit" class="btn btn-sm btn-outline-warning">Reset Password</button>
                            </form>
                            <form method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="toggle_account_active" />
                                <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                <input type="hidden" name="is_active" value="<?= (int)$acc['is_active'] === 1 ? 0 : 1 ?>" />
                                <button type="submit" class="btn btn-sm btn-outline-secondary"><?= (int)$acc['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
            <div class="glass-card">
                <h5 class="font-bold mb-3">Add Portal Login Account</h5>
                <form method="POST" class="space-y-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create_account" />
                    <div><label class="form-label text-xs font-semibold">Full Name</label><input type="text" name="full_name" required class="form-control" value="<?= e($centre['contact_person']) ?>" /></div>
                    <div><label class="form-label text-xs font-semibold">Username</label><input type="text" name="username" required class="form-control font-mono" value="<?= e(generateSuggestedInstituteUsername((string)$centre['centre_name'], (string)$centre['centre_code'])) ?>" /></div>
                    <div><label class="form-label text-xs font-semibold">Email</label><input type="email" name="email" required class="form-control" value="<?= e($centre['email']) ?>" /></div>
                    <button type="submit" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">Create Login</button>
                </form>
            </div>
        </div>

    <?php elseif ($tab === 'activity'): ?>
        <section class="table-card">
            <?= renderListingSectionHeader('Audit & Activity History', count($activityRows)) ?>
            <?php if (empty($activityRows)): ?>
                <?= renderListingEmptyState('No Activity Recorded', 'No recent activity logs recorded for this institute.', '', 'fas fa-history') ?>
            <?php else: ?>
                <div class="modern-table-container">
                    <table class="modern-table">
                        <thead><tr><th class="col-priority-1" style="width:68px;">Sr. No.</th><th>Timestamp</th><th>Action</th><th>Description</th></tr></thead>
                        <tbody>
                            <?php foreach ($activityRows as $idx => $ar):
                                $srNo = $idx + 1;
                            ?>
                            <tr>
                                <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                <td class="whitespace-nowrap text-xs text-slate-600"><?= e($ar['created_at']) ?></td>
                                <td><code class="tbl-code-pill font-bold"><?= e($ar['action']) ?></code></td>
                                <td class="text-xs text-slate-800"><?= e($ar['summary']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="cards-grid">
                    <?php foreach ($activityRows as $idx => $ar):
                        $srNo = $idx + 1;
                    ?>
                    <div class="mv-booking-card-wrapper">
                        <div class="mv-booking-card">
                            <div class="mv-card-header">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                        <div class="mv-card-title font-mono text-xs"><?= e($ar['action']) ?></div>
                                    </div>
                                    <div class="mv-card-sub"><?= e($ar['created_at']) ?></div>
                                </div>
                            </div>
                            <div class="text-xs text-slate-700 mt-1"><?= e($ar['summary']) ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
