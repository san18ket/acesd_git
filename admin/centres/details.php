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
                flashSet('inst_det_ok', 'Created portal account "' . $res['username'] . '". Copy the generated credentials below.');
                flashSet('inst_acc_cred_banner', json_encode([
                    'title'       => 'New Portal Account Credentials Created (Shown Once)',
                    'full_name'   => (string)($res['full_name'] ?? ''),
                    'username'    => (string)$res['username'],
                    'email'       => (string)($res['email'] ?? ''),
                    'password'    => (string)$res['temp_password'],
                    'must_change' => (int)($res['must_change_password'] ?? 1),
                ]));
            } else {
                flashSet('inst_det_err', (string)($res['message'] ?? 'Unable to create account.'));
            }
            $tab = 'account';
        } elseif ($act === 'update_account_details') {
            $aid = (int)($_POST['account_id'] ?? 0);
            $res = updateInstituteAccountDetails($centreId, $aid, $_POST, $adminId);
            if (!empty($res['success'])) {
                flashSet('inst_det_ok', 'Updated username and profile for "' . $res['username'] . '".');
                flashSet('inst_acc_cred_banner', json_encode([
                    'title'       => 'Updated Portal Username & Account Details',
                    'full_name'   => (string)($res['full_name'] ?? ''),
                    'username'    => (string)$res['username'],
                    'email'       => (string)($res['email'] ?? ''),
                    'password'    => '',
                    'must_change' => 0,
                ]));
            } else {
                flashSet('inst_det_err', (string)($res['message'] ?? 'Unable to update account details.'));
            }
            $tab = 'account';
        } elseif ($act === 'reset_account_pwd') {
            $aid           = (int)($_POST['account_id'] ?? 0);
            $customPwd     = (string)($_POST['new_password'] ?? '');
            $requireChange = !empty($_POST['must_change_password']);
            $res = resetInstituteAccountPassword(
                $aid,
                $adminId,
                $customPwd !== '' ? $customPwd : null,
                $requireChange,
                $centreId
            );
            if (!empty($res['success'])) {
                flashSet('inst_det_ok', 'Password reset for "' . $res['username'] . '". Deliver the new credentials below.');
                flashSet('inst_acc_cred_banner', json_encode([
                    'title'       => 'Recovered / Reset Institute Password (Shown Once)',
                    'full_name'   => (string)($res['full_name'] ?? ''),
                    'username'    => (string)$res['username'],
                    'email'       => (string)($res['email'] ?? ''),
                    'password'    => (string)$res['temp_password'],
                    'must_change' => (int)($res['must_change_password'] ?? 1),
                ]));
            } else {
                flashSet('inst_det_err', (string)($res['message'] ?? 'Failed to reset password.'));
            }
            $tab = 'account';
        } elseif ($act === 'toggle_account_active') {
            $aid = (int)($_POST['account_id'] ?? 0);
            $actVal = (int)($_POST['is_active'] ?? 0);
            $res = toggleInstituteAccountActive($aid, $actVal, $adminId, $centreId);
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
$accCredBanner = null;
$rawAccBanner = flashGet('inst_acc_cred_banner');
if (is_string($rawAccBanner) && $rawAccBanner !== '') {
    $decAcc = json_decode($rawAccBanner, true);
    if (is_array($decAcc)) {
        $accCredBanner = $decAcc;
    }
}
$csrf     = ensureCsrfToken();

// Compute a collision-free default username for "Add Portal Login Account"
$baseSugUser = generateSuggestedInstituteUsername((string)$centre['centre_name'], (string)$centre['centre_code']);
$suggestedAccountUsername = $baseSugUser;
if (!empty($accounts)) {
    $existingUsers = array_map(static fn($a) => strtolower((string)$a['username']), $accounts);
    $suffixNum = 2;
    while (in_array($suggestedAccountUsername, $existingUsers, true) && $suffixNum < 99) {
        $suggestedAccountUsername = substr($baseSugUser, 0, 56) . '_' . $suffixNum;
        $suffixNum++;
    }
}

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
    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?php
    $statusPillTone = $aSt === 'active' ? 'is-success' : ($aSt === 'suspended' ? 'is-warning' : 'is-danger');
    $tabIcons = [
        'overview'     => 'fa-solid fa-building',
        'students'     => 'fa-solid fa-user-graduate',
        'courses'      => 'fa-solid fa-book-open',
        'certificates' => 'fa-solid fa-certificate',
        'payments'     => 'fa-solid fa-indian-rupee-sign',
        'account'      => 'fa-solid fa-user-shield',
        'activity'     => 'fa-solid fa-clock-rotate-left',
    ];
    ?>

    <div class="vapp-pms-wrap">
        <!-- Compact Header Banner -->
        <div class="client-header">
            <div class="header-content">
                <div class="header-with-actions">
                    <div class="header-title-section">
                        <div class="client-title-row">
                            <h1 class="client-title"><?= e($centre['centre_name']) ?></h1>
                            <span class="header-status-pill <?= $statusPillTone ?>"><?= e(ucfirst($aSt)) ?></span>
                        </div>
                        <div class="client-meta">
                            <span class="client-meta-item">
                                <i class="fa-solid fa-barcode"></i>
                                <span><?= e($centre['centre_code'] ?? '—') ?></span>
                            </span>
                            <?php if (!empty($centre['authorization_ref'])): ?>
                            <span class="client-meta-item">
                                <i class="fa-solid fa-shield-halved"></i>
                                <span><?= e($centre['authorization_ref']) ?></span>
                            </span>
                            <?php endif; ?>
                            <?php if (!empty($centre['email'])): ?>
                            <span class="client-meta-item">
                                <i class="fa-solid fa-envelope"></i>
                                <span><?= e($centre['email']) ?></span>
                            </span>
                            <?php endif; ?>
                            <?php if (!empty($centre['phone'])): ?>
                            <span class="client-meta-item">
                                <i class="fa-solid fa-phone"></i>
                                <span><?= e($centre['phone']) ?></span>
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="action-buttons">
                        <?php if (userCanAccess('institute_portal_view')): ?>
                            <form method="POST" action="open_portal.php" target="_blank">
                                <?= csrfField() ?>
                                <input type="hidden" name="centre_id" value="<?= $centreId ?>" />
                                <button type="submit" class="vapp-btn-action is-approve">
                                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                    <span>Open Portal</span>
                                </button>
                            </form>
                        <?php endif; ?>
                        <a href="edit.php?id=<?= $centreId ?>" class="vapp-btn-action">
                            <i class="fa-solid fa-pen-to-square"></i>
                            <span>Edit Profile</span>
                        </a>
                        <a href="index.php?type=authorised_centre" class="vapp-btn-action">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Back to Institutes</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Unified Tab Bar -->
        <div class="vapp-tabs">
            <?php foreach ($allowedTabs as $tKey): ?>
            <a href="details.php?id=<?= $centreId ?>&amp;tab=<?= e($tKey) ?>" class="vapp-tab-link <?= $tab === $tKey ? 'active' : '' ?>">
                <i class="<?= $tabIcons[$tKey] ?? 'fa-solid fa-circle' ?>"></i>
                <span><?= e(ucfirst($tKey)) ?></span>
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
            <div class="mb-6">
                <?= renderListingKpiGrid($detKpiCards, 'listingKpiGrid') ?>
            </div>

            <!-- Card 1: Institute Identity & Contact Information -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern client">
                            <i class="fa-solid fa-building"></i>
                        </div>
                        <h3 class="card-title-modern">Institute Identity &amp; Authorization Metadata</h3>
                    </div>
                    <div class="card-badge">
                        ID: #<?= e(str_pad((string)$centreId, 5, '0', STR_PAD_LEFT)) ?>
                    </div>
                </div>
                <div class="card-body-modern">
                    <div class="contact-layout">
                        <div class="owner-photo-box">
                            <?php if (!empty($centre['owner_photo'])): ?>
                                <img src="<?= e(adminUrl('centres/photo.php?centre_id=' . $centreId)) ?>" alt="Owner Photograph" />
                            <?php else: ?>
                                <i class="fa-solid fa-user-tie"></i>
                            <?php endif; ?>
                        </div>
                        <div class="info-grid">
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-barcode"></i>Centre Code</span>
                                <span class="info-value-modern mono"><?= e($centre['centre_code'] ?? '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-shield-halved"></i>Authorization Ref</span>
                                <span class="info-value-modern mono"><?= e($centre['authorization_ref'] ?: 'N/A') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-calendar-check"></i>Authorized Date</span>
                                <span class="info-value-modern"><?= !empty($centre['authorized_at']) ? e(date('d M Y', strtotime((string)$centre['authorized_at']))) : '—' ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-layer-group"></i>Institute Type</span>
                                <span class="info-value-modern"><?= e($centre['institute_type'] ?: 'Authorised Training Centre') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user"></i>Contact Person</span>
                                <span class="info-value-modern"><?= e($centre['contact_person'] ?: '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-phone"></i>Phone</span>
                                <span class="info-value-modern mono"><a href="tel:<?= e($centre['phone']) ?>"><?= e($centre['phone'] ?: '—') ?></a></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-envelope"></i>Email</span>
                                <span class="info-value-modern"><?= !empty($centre['email']) ? '<a href="mailto:' . e($centre['email']) . '">' . e($centre['email']) . '</a>' : '—' ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-globe"></i>Public Directory</span>
                                <span class="info-value-modern">
                                    <form method="POST" class="inline m-0">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="toggle_public_listing" />
                                        <input type="hidden" name="is_public_listed" value="<?= (int)($centre['is_public_listed'] ?? 1) === 1 ? 0 : 1 ?>" />
                                        <button type="submit" class="btn btn-sm <?= (int)($centre['is_public_listed'] ?? 1) === 1 ? 'btn-success' : 'btn-outline-secondary' ?>">
                                            <?= (int)($centre['is_public_listed'] ?? 1) === 1 ? 'Publicly Listed' : 'Hidden from Directory' ?>
                                        </button>
                                    </form>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="address-box mt-4">
                        <div class="address-content">
                            <div class="box-subtitle">Registered Address</div>
                            <?= e($centre['address_line'] . ', ' . $centre['city'] . ', ' . $centre['state'] . ' - ' . $centre['pincode']) ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 2: Authorization Lifecycle Controls -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern projects">
                            <i class="fa-solid fa-sliders"></i>
                        </div>
                        <h3 class="card-title-modern">Authorization Lifecycle Controls</h3>
                    </div>
                    <div class="card-badge"><?= e(ucfirst($aSt)) ?></div>
                </div>
                <div class="card-body-modern">
                    <p class="text-xs text-slate-600 mb-3">Suspending or deactivating an institute blocks new inquiries, portal access, and new requests while preserving all historical students and valid issued certificates.</p>
                    <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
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
                            <input type="text" name="reason" value="<?= e($centre['suspension_reason'] ?? '') ?>" class="form-control" placeholder="Required if suspending or deactivating..." />
                        </div>
                        <div class="md:col-span-2">
                            <button type="submit" class="btn btn-warning font-bold">
                                <i class="fa-solid fa-shield-halved me-1"></i> Update Authorization Status
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        <?php elseif ($tab === 'students'): ?>
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern contact"><i class="fa-solid fa-user-graduate"></i></div>
                        <h3 class="card-title-modern">Institute Course Enrollments</h3>
                    </div>
                    <div class="card-badge"><?= count($students['rows']) ?> Record(s)</div>
                </div>
                <div class="card-body-modern">
                    <?php if (empty($students['rows'])): ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-user-graduate"></i>
                            <h4>No Enrollments Recorded</h4>
                            <p>No enrollments recorded under this institute yet.</p>
                        </div>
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
                </div>
            </div>

        <?php elseif ($tab === 'courses'): ?>
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern address"><i class="fa-solid fa-book-open"></i></div>
                        <h3 class="card-title-modern">Authorized Courses Management</h3>
                    </div>
                    <div class="card-badge"><?= count($authCourseIds) ?> Active</div>
                </div>
                <div class="card-body-modern">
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
            </div>

        <?php elseif ($tab === 'certificates'): ?>
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern creds"><i class="fa-solid fa-certificate"></i></div>
                        <h3 class="card-title-modern">Certificate Requests</h3>
                    </div>
                    <div class="card-badge"><?= count($certReqs['rows']) ?> Request(s)</div>
                </div>
                <div class="card-body-modern">
                    <?php if (empty($certReqs['rows'])): ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-certificate"></i>
                            <h4>No Certificate Requests</h4>
                            <p>No certificate requests submitted by this institute.</p>
                        </div>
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
                </div>
            </div>

        <?php elseif ($tab === 'payments'): ?>
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern contact"><i class="fa-solid fa-indian-rupee-sign"></i></div>
                        <h3 class="card-title-modern">Submitted Certification Payments</h3>
                    </div>
                    <div class="card-badge"><?= count($payments['rows']) ?> Payment(s)</div>
                </div>
                <div class="card-body-modern">
                    <?php if (empty($payments['rows'])): ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-money-bill-wave"></i>
                            <h4>No Certification Payments</h4>
                            <p>No certification payments submitted yet.</p>
                        </div>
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
                </div>
            </div>

        <?php elseif ($tab === 'account'): ?>
            <?php if ($accCredBanner): ?>
            <div class="info-card" style="border:1px solid #86efac;">
                <div class="card-header-modern" style="background:linear-gradient(135deg,#ecfdf5 0%,#d1fae5 100%);">
                    <div class="card-title-section">
                        <div class="card-icon-modern creds"><i class="fa-solid fa-key"></i></div>
                        <h3 class="card-title-modern"><?= e((string)($accCredBanner['title'] ?? 'Portal Credentials')) ?></h3>
                    </div>
                    <div class="card-badge"><?= e($centre['centre_code'] ?? '') ?></div>
                </div>
                <div class="card-body-modern space-y-3">
                    <p class="text-xs text-emerald-900 mb-0">
                        Login Portal: <a href="<?= e(appUrl('institute/login.php')) ?>" target="_blank" class="font-mono font-bold text-sky-800 underline"><?= e(appFullUrl('institute/login.php')) ?></a>
                        <?php if ($accCredBanner['password'] !== ''): ?>
                            &bull; <?= !empty($accCredBanner['must_change']) ? 'Partner must set a personal password upon first sign-in.' : 'Partner can sign in immediately with this password.' ?>
                        <?php endif; ?>
                    </p>
                    <div class="info-grid">
                        <div class="info-item-modern" style="border-left-color:#10b981;">
                            <span class="info-label-modern"><i class="fa-solid fa-user" style="color:#10b981;"></i>Full Name</span>
                            <span class="info-value-modern"><?= e((string)($accCredBanner['full_name'] ?: '—')) ?></span>
                        </div>
                        <div class="info-item-modern" style="border-left-color:#0284c7;">
                            <span class="info-label-modern"><i class="fa-solid fa-user-check"></i>Username</span>
                            <span class="info-value-modern mono flex items-center justify-end gap-2">
                                <span id="bannerUsernameVal"><?= e((string)$accCredBanner['username']) ?></span>
                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" onclick="copyTextValue('<?= e((string)$accCredBanner['username']) ?>', 'Username')" title="Copy Username">
                                    <i class="fa-regular fa-copy"></i>
                                </button>
                            </span>
                        </div>
                        <div class="info-item-modern" style="border-left-color:#10b981;">
                            <span class="info-label-modern"><i class="fa-solid fa-envelope" style="color:#10b981;"></i>Email</span>
                            <span class="info-value-modern"><?= e((string)($accCredBanner['email'] ?: '—')) ?></span>
                        </div>
                        <?php if ($accCredBanner['password'] !== ''): ?>
                        <div class="info-item-modern" style="border-left-color:#dc2626;">
                            <span class="info-label-modern"><i class="fa-solid fa-lock" style="color:#dc2626;"></i>Password</span>
                            <span class="info-value-modern mono text-rose-700 flex items-center justify-end gap-2">
                                <span id="bannerPwdVal" data-raw="<?= e((string)$accCredBanner['password']) ?>"><?= e((string)$accCredBanner['password']) ?></span>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="copyTextValue(document.getElementById('bannerPwdVal').dataset.raw, 'Password')" title="Copy Password">
                                    <i class="fa-regular fa-copy"></i>
                                </button>
                            </span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div class="lg:col-span-7 info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern client"><i class="fa-solid fa-user-shield"></i></div>
                            <h3 class="card-title-modern">Institute Portal Accounts</h3>
                        </div>
                        <div class="card-badge"><?= count($accounts) ?> Account(s)</div>
                    </div>
                    <div class="card-body-modern">
                        <?php if (empty($accounts)): ?>
                            <div class="empty-state">
                                <i class="fa-solid fa-user-lock"></i>
                                <h4>No Portal Account</h4>
                                <p>No portal account created yet for this institute.</p>
                            </div>
                        <?php else: ?>
                            <div class="project-list">
                                <?php foreach ($accounts as $acc):
                                    $isAccActive = (int)$acc['is_active'] === 1;
                                    $mustChg     = (int)($acc['must_change_password'] ?? 0) === 1;
                                ?>
                                    <div class="project-item" style="flex-direction:column;align-items:stretch;gap:12px;">
                                        <div class="flex flex-wrap justify-between items-start gap-2">
                                            <div class="min-w-0">
                                                <div class="project-name flex items-center flex-wrap gap-2">
                                                    <span><?= e($acc['full_name']) ?></span>
                                                    <span class="project-status <?= $isAccActive ? 'completed' : 'cancelled' ?>"><?= $isAccActive ? 'Active' : 'Disabled' ?></span>
                                                    <?php if ($mustChg): ?>
                                                        <span class="project-status pending" title="User will be prompted to set a new password on next login">Pwd Reset Pending</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="project-meta-info mt-1 space-y-0.5">
                                                    <div class="flex items-center flex-wrap gap-2">
                                                        <span>Username: <code class="font-mono font-bold text-[#002d54]"><?= e($acc['username']) ?></code></span>
                                                        <button type="button" class="text-xs text-sky-700 hover:underline bg-transparent border-0 p-0 cursor-pointer" onclick="copyTextValue('<?= e($acc['username']) ?>', 'Username')" title="Copy Username">
                                                            <i class="fa-regular fa-copy"></i> Copy
                                                        </button>
                                                        <span>&bull;</span>
                                                        <span>Email: <strong><?= e($acc['email']) ?></strong></span>
                                                    </div>
                                                    <div class="text-xs text-slate-500">
                                                        Last Login: <?= !empty($acc['last_login_at']) ? e(date('d M Y, h:i A', strtotime((string)$acc['last_login_at']))) : 'Never logged in yet' ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="project-actions pt-2 border-t border-slate-200/70">
                                            <button type="button"
                                                class="btn btn-sm btn-outline-primary js-edit-acc-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editAccModal"
                                                data-acc-id="<?= (int)$acc['id'] ?>"
                                                data-full-name="<?= e((string)$acc['full_name']) ?>"
                                                data-username="<?= e((string)$acc['username']) ?>"
                                                data-email="<?= e((string)$acc['email']) ?>">
                                                <i class="fa-solid fa-user-pen"></i> <span>Edit Username / Info</span>
                                            </button>
                                            <button type="button"
                                                class="btn btn-sm btn-warning js-reset-pwd-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#resetAccPwdModal"
                                                data-acc-id="<?= (int)$acc['id'] ?>"
                                                data-full-name="<?= e((string)$acc['full_name']) ?>"
                                                data-username="<?= e((string)$acc['username']) ?>"
                                                data-email="<?= e((string)$acc['email']) ?>">
                                                <i class="fa-solid fa-key"></i> <span>Forgot / Reset Password</span>
                                            </button>
                                            <form method="POST" class="inline m-0">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_account_active" />
                                                <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                                <input type="hidden" name="is_active" value="<?= $isAccActive ? 0 : 1 ?>" />
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                    <i class="fa-solid <?= $isAccActive ? 'fa-ban' : 'fa-circle-check' ?>"></i>
                                                    <span><?= $isAccActive ? 'Disable' : 'Enable' ?></span>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="lg:col-span-5 info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern creds"><i class="fa-solid fa-user-plus"></i></div>
                            <h3 class="card-title-modern">Add Portal Login Account</h3>
                        </div>
                    </div>
                    <div class="card-body-modern">
                        <form method="POST" class="space-y-3">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="create_account" />
                            <div>
                                <label class="form-label text-xs font-semibold">Full Name *</label>
                                <input type="text" name="full_name" required class="form-control" value="<?= e($centre['contact_person'] ?: $centre['centre_name']) ?>" />
                            </div>
                            <div>
                                <label class="form-label text-xs font-semibold">Username * (4–60 chars)</label>
                                <input type="text" name="username" required pattern="[a-z0-9_.\-]{4,60}" class="form-control font-mono" value="<?= e($suggestedAccountUsername) ?>" autocomplete="off" />
                            </div>
                            <div>
                                <label class="form-label text-xs font-semibold">Email *</label>
                                <input type="email" name="email" required class="form-control" value="<?= e($centre['email']) ?>" />
                            </div>
                            <div>
                                <label class="form-label text-xs font-semibold">Temporary / Initial Password (min 8 chars)</label>
                                <div class="flex gap-2">
                                    <div class="relative flex-1">
                                        <input type="password" name="password" id="createAccPwd" minlength="8" class="form-control font-mono pr-10" placeholder="Leave blank to auto-generate" autocomplete="new-password" />
                                        <button type="button" class="absolute inset-y-0 right-0 px-3 text-slate-500 bg-transparent border-0 cursor-pointer" onclick="togglePwdField('createAccPwd', this)" title="Show / Hide password">
                                            <i class="fa-regular fa-eye"></i>
                                        </button>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary shrink-0" onclick="fillRandomPassword('createAccPwd')" title="Generate secure password">
                                        <i class="fa-solid fa-wand-magic-sparkles"></i> Generate
                                    </button>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-1">Leave blank to auto-generate a strong 12-character temporary password.</div>
                            </div>
                            <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer pt-1">
                                <input type="checkbox" name="must_change_password" value="1" checked class="form-check-input" />
                                <span>Require password change on first login</span>
                            </label>
                            <button type="submit" class="btn btn-primary w-100" style="background:#002d54;border-color:#002d54;">
                                <i class="fa-solid fa-user-plus me-1"></i> Create Portal Login
                            </button>
                        </form>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'activity'): ?>
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern projects"><i class="fa-solid fa-clock-rotate-left"></i></div>
                        <h3 class="card-title-modern">Audit &amp; Activity History</h3>
                    </div>
                    <div class="card-badge"><?= count($activityRows) ?> Event(s)</div>
                </div>
                <div class="card-body-modern">
                    <?php if (empty($activityRows)): ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-history"></i>
                            <h4>No Activity Recorded</h4>
                            <p>No recent activity logs recorded for this institute.</p>
                        </div>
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
                </div>
            </div>
        <?php endif; ?>
    </div>
    </div>

    <?php if ($tab === 'account'): ?>
    <!-- Edit Username / Account Details Modal -->
    <div class="modal fade" id="editAccModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_account_details" />
                <input type="hidden" name="account_id" id="editAccId" value="" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-[#002d54]"><i class="fa-solid fa-user-pen text-sky-600 me-2"></i>Edit / Recover Username &amp; Account Info</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-sm">
                    <div>
                        <label class="form-label text-xs font-semibold">Full Name *</label>
                        <input type="text" name="full_name" id="editAccFullName" required maxlength="150" class="form-control" />
                    </div>
                    <div>
                        <label class="form-label text-xs font-semibold">Portal Username * (lowercase, 4–60 chars)</label>
                        <input type="text" name="username" id="editAccUsername" required pattern="[a-z0-9_.\-]{4,60}" class="form-control font-mono" autocomplete="off" />
                    </div>
                    <div>
                        <label class="form-label text-xs font-semibold">Email Address *</label>
                        <input type="email" name="email" id="editAccEmail" required maxlength="150" class="form-control" />
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary font-semibold" style="background:#002d54;border-color:#002d54;">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Forgot / Reset Password Modal -->
    <div class="modal fade" id="resetAccPwdModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reset_account_pwd" />
                <input type="hidden" name="account_id" id="resetAccId" value="" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-[#002d54]"><i class="fa-solid fa-key text-amber-600 me-2"></i>Forgot / Reset Portal Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-1">
                        <div>Account: <strong id="resetAccName" class="text-slate-900"></strong></div>
                        <div>Username: <code id="resetAccUsername" class="font-mono font-bold text-[#002d54]"></code> &bull; Email: <span id="resetAccEmail" class="text-slate-700"></span></div>
                    </div>
                    <div>
                        <label class="form-label text-xs font-semibold">New Password (min 8 chars, or leave blank to auto-generate)</label>
                        <div class="flex gap-2">
                            <div class="relative flex-1">
                                <input type="password" name="new_password" id="resetNewPwdInput" minlength="8" class="form-control font-mono pr-10" placeholder="Leave blank to auto-generate 12-char password" autocomplete="new-password" />
                                <button type="button" class="absolute inset-y-0 right-0 px-3 text-slate-500 bg-transparent border-0 cursor-pointer" onclick="togglePwdField('resetNewPwdInput', this)" title="Show / Hide password">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary shrink-0" onclick="fillRandomPassword('resetNewPwdInput')">
                                <i class="fa-solid fa-wand-magic-sparkles"></i> Generate
                            </button>
                        </div>
                    </div>
                    <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                        <input type="checkbox" name="must_change_password" value="1" checked class="form-check-input" />
                        <span>Require password change on next login</span>
                    </label>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-warning font-bold">
                        <i class="fa-solid fa-rotate-right me-1"></i> Issue New Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function togglePwdField(inputId, btn) {
        const el = document.getElementById(inputId);
        if (!el) return;
        const show = el.type === 'password';
        el.type = show ? 'text' : 'password';
        const icon = btn?.querySelector('i');
        if (icon) icon.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
    }

    function fillRandomPassword(inputId) {
        const el = document.getElementById(inputId);
        if (!el) return;
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789@#$%';
        const arr = new Uint32Array(12);
        crypto.getRandomValues(arr);
        let pwd = '';
        for (let i = 0; i < arr.length; i++) pwd += chars[arr[i] % chars.length];
        el.value = pwd;
        el.type = 'text';
    }

    function copyTextValue(val, label) {
        if (!val) return;
        const done = () => {
            if (window.AcesdToast) AcesdToast.success('Copied', label + ' copied to clipboard.');
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(val).then(done).catch(() => {});
        } else {
            const ta = document.createElement('textarea');
            ta.value = val;
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            ta.remove();
        }
    }

    document.getElementById('editAccModal')?.addEventListener('show.bs.modal', (ev) => {
        const b = ev.detail?.relatedTarget ?? ev.relatedTarget;
        if (!b) return;
        document.getElementById('editAccId').value = b.dataset.accId || '';
        document.getElementById('editAccFullName').value = b.dataset.fullName || '';
        document.getElementById('editAccUsername').value = b.dataset.username || '';
        document.getElementById('editAccEmail').value = b.dataset.email || '';
    });

    document.getElementById('resetAccPwdModal')?.addEventListener('show.bs.modal', (ev) => {
        const b = ev.detail?.relatedTarget ?? ev.relatedTarget;
        if (!b) return;
        document.getElementById('resetAccId').value = b.dataset.accId || '';
        document.getElementById('resetAccName').textContent = b.dataset.fullName || '';
        document.getElementById('resetAccUsername').textContent = b.dataset.username || '';
        document.getElementById('resetAccEmail').textContent = b.dataset.email || '';
        const pwdEl = document.getElementById('resetNewPwdInput');
        if (pwdEl) { pwdEl.value = ''; pwdEl.type = 'password'; }
    });
    </script>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
