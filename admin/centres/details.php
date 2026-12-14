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

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase" style="letter-spacing:.08em;">
                <a href="index.php?type=authorised_centre" class="text-sky-700 no-underline">Authorised Centres</a> / <?= e($centre['centre_code'] ?? '') ?>
            </div>
            <h1 class="page-title flex items-center gap-2 flex-wrap">
                <?= e($centre['centre_name']) ?>
                <span class="badge <?= $aSt === 'active' ? 'bg-emerald-100 text-emerald-800' : ($aSt === 'suspended' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') ?>">
                    <?= e(ucfirst($aSt)) ?>
                </span>
            </h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if (userCanAccess('institute_portal_view')): ?>
            <form method="POST" action="open_portal.php" target="_blank" class="inline">
                <?= csrfField() ?>
                <input type="hidden" name="centre_id" value="<?= $centreId ?>" />
                <button type="submit" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                    <i class="fas fa-external-link-alt mr-1"></i> Open Institute Portal
                </button>
            </form>
            <?php endif; ?>
            <a href="edit.php?id=<?= $centreId ?>" class="btn btn-outline-secondary"><i class="fas fa-pen mr-1"></i> Edit Profile</a>
        </div>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <!-- Tab Bar -->
    <div class="flex flex-wrap gap-2 mb-4">
        <?php foreach ($allowedTabs as $tKey): ?>
        <a href="details.php?id=<?= $centreId ?>&tab=<?= e($tKey) ?>" class="btn btn-sm <?= $tab === $tKey ? 'btn-primary' : 'btn-outline-secondary' ?>" style="<?= $tab === $tKey ? 'background:#002d54;border-color:#002d54;' : '' ?>">
            <?= e(ucfirst($tKey)) ?>
        </a>
        <?php endforeach; ?>
    </div>

    <?php if ($tab === 'overview'): ?>
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-3 mb-4">
            <div class="glass-card p-3"><div class="text-xs text-slate-500">Unique Students</div><div class="text-xl font-bold"><?= (int)$metrics['unique_students'] ?></div></div>
            <div class="glass-card p-3"><div class="text-xs text-slate-500">Enrollments</div><div class="text-xl font-bold text-sky-700"><?= (int)$metrics['total_enrollments'] ?></div></div>
            <div class="glass-card p-3"><div class="text-xs text-slate-500">Self / Institute</div><div class="text-lg font-bold"><?= (int)$metrics['self_registered'] ?> / <?= (int)$metrics['institute_registered'] ?></div></div>
            <div class="glass-card p-3"><div class="text-xs text-slate-500">Certified</div><div class="text-xl font-bold text-emerald-700"><?= (int)$metrics['certified_students'] ?></div></div>
            <div class="glass-card p-3"><div class="text-xs text-slate-500">Verified Payments</div><div class="text-lg font-bold text-emerald-700">&#8377;<?= number_format((float)$metrics['verified_payments'], 2) ?></div></div>
            <div class="glass-card p-3"><div class="text-xs text-slate-500">Outstanding Fees</div><div class="text-lg font-bold text-amber-700">&#8377;<?= number_format((float)$metrics['outstanding_fees'], 2) ?></div></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="glass-card">
                <h5 class="font-bold mb-3">Institute Identity &amp; Authorization Metadata</h5>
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
        <div class="glass-card">
            <h5 class="font-bold mb-3">Institute Course Enrollments</h5>
            <?php if (empty($students['rows'])): ?>
                <p class="text-slate-500 text-sm">No enrollments recorded under this institute yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle text-xs">
                        <thead><tr><th>Student ID</th><th>Name</th><th>Course</th><th>Enrollment No.</th><th>Source</th><th>Status</th><th>Certificate</th></tr></thead>
                        <tbody>
                            <?php foreach ($students['rows'] as $s): ?>
                            <tr>
                                <td class="font-mono font-bold"><?= e($s['student_code']) ?></td>
                                <td><a href="../students/view.php?id=<?= (int)$s['student_db_id'] ?>"><?= e($s['student_name']) ?></a></td>
                                <td><?= e($s['course_title']) ?></td>
                                <td class="font-mono"><?= e($s['enrollment_no'] ?? '') ?></td>
                                <td><span class="badge bg-slate-100 text-slate-800"><?= e(ucfirst((string)($s['registration_source'] ?? 'self'))) ?></span></td>
                                <td><?= e(ucfirst((string)$s['sc_status'])) ?></td>
                                <td><?= !empty($s['issued_certificate_id']) ? '<span class="badge bg-emerald-100 text-emerald-800">' . e($s['issued_certificate_id']) . '</span>' : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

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
        <div class="glass-card">
            <h5 class="font-bold mb-3">Certificate Requests</h5>
            <?php if (empty($certReqs['rows'])): ?>
                <p class="text-slate-500 text-sm">No certificate requests submitted by this institute.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle text-xs">
                        <thead><tr><th>Request No.</th><th>Student</th><th>Course</th><th>Fee / Paid</th><th>Status</th><th>Certificate ID</th></tr></thead>
                        <tbody>
                            <?php foreach ($certReqs['rows'] as $cr): ?>
                            <tr>
                                <td class="font-mono font-bold"><?= e($cr['request_no']) ?></td>
                                <td><?= e($cr['student_name']) ?> (<?= e($cr['student_code']) ?>)</td>
                                <td><?= e($cr['course_title']) ?></td>
                                <td>&#8377;<?= number_format((float)$cr['certification_fee'], 2) ?> / <span class="text-emerald-700">&#8377;<?= number_format((float)$cr['verified_paid'], 2) ?></span></td>
                                <td><?= e(ucwords(str_replace('_', ' ', (string)$cr['status']))) ?></td>
                                <td><?= e($cr['official_certificate_id'] ?: '—') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($tab === 'payments'): ?>
        <div class="glass-card">
            <h5 class="font-bold mb-3">Submitted Certification Payments</h5>
            <?php if (empty($payments['rows'])): ?>
                <p class="text-slate-500 text-sm">No certification payments submitted yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle text-xs">
                        <thead><tr><th>Payment No.</th><th>Amount</th><th>Method / Ref</th><th>Date</th><th>Status</th><th>Receipt</th></tr></thead>
                        <tbody>
                            <?php foreach ($payments['rows'] as $p): ?>
                            <tr>
                                <td class="font-mono font-bold"><?= e($p['payment_no']) ?></td>
                                <td class="font-bold">&#8377;<?= number_format((float)$p['amount'], 2) ?></td>
                                <td><?= e($p['payment_method']) ?> • <?= e($p['transaction_reference'] ?: '—') ?></td>
                                <td><?= e($p['payment_date']) ?></td>
                                <td><?= e(ucfirst((string)$p['status'])) ?></td>
                                <td><?= !empty($p['receipt_no']) ? '<a href="../institute-payments/receipt.php?id=' . (int)$p['id'] . '" target="_blank">' . e($p['receipt_no']) . '</a>' : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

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
        <div class="glass-card">
            <h5 class="font-bold mb-3">Audit &amp; Activity History</h5>
            <?php if (empty($activityRows)): ?>
                <p class="text-slate-500 text-sm">No recent activity logs recorded.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table text-xs">
                        <thead><tr><th>Timestamp</th><th>Action</th><th>Description</th><th>Admin ID</th></tr></thead>
                        <tbody>
                            <?php foreach ($activityRows as $ar): ?>
                            <tr>
                                <td class="whitespace-nowrap"><?= e($ar['created_at']) ?></td>
                                <td class="font-mono font-bold"><?= e($ar['action']) ?></td>
                                <td><?= e($ar['summary']) ?></td>
                                <td><?= $ar['admin_id'] ? '#' . (int)$ar['admin_id'] : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
