<?php
declare(strict_types=1);

$requiredPermission = 'certificate_requests_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$adminId = (int)($_SESSION['admin_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_fees_err', 'Security token invalid or expired.');
    } else {
        $cid = (int)($_POST['course_id'] ?? 0);
        $fee = trim((string)($_POST['certification_fee'] ?? '0'));
        $res = updateCourseCertificationFee($cid, $fee, $adminId);
        flashSet(!empty($res['success']) ? 'cert_fees_ok' : 'cert_fees_err', (string)($res['message'] ?? 'Updated.'));
    }
    header('Location: fees.php');
    exit;
}

$courses  = getPdo()->query('SELECT `id`, `title`, `course_code`, `status`, `certification_fee` FROM `courses` ORDER BY `title` ASC')->fetchAll();
$flashOk  = flashGet('cert_fees_ok');
$flashErr = flashGet('cert_fees_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certification Fees — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase" style="letter-spacing:.08em;">Certificate Management</div>
            <h1 class="page-title">Per-Course Certification Fees</h1>
        </div>
        <a href="requests.php" class="btn btn-outline-primary">Back to Certificate Requests</a>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="glass-card">
        <p class="text-xs text-slate-600 mb-3">
            Configure the certification fee payable by Authorized Training Institutes to ACESD per course. Existing certificate requests lock in the fee captured at submission time so rate updates never alter past invoices.
        </p>
        <div class="table-responsive">
            <table class="table align-middle text-sm">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Code</th>
                        <th>Course Status</th>
                        <th>Certification Fee (&#8377;)</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($courses as $c): ?>
                    <tr>
                        <td class="font-semibold"><?= e($c['title']) ?></td>
                        <td class="font-mono text-xs"><?= e($c['course_code']) ?></td>
                        <td><span class="badge <?= (int)$c['status'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' ?>"><?= (int)$c['status'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                        <td>
                            <form method="POST" class="flex items-center gap-2 max-w-xs">
                                <?= csrfField() ?>
                                <input type="hidden" name="course_id" value="<?= (int)$c['id'] ?>" />
                                <input type="number" name="certification_fee" step="0.01" min="0" required class="form-control form-control-sm font-mono font-bold" value="<?= e(number_format((float)$c['certification_fee'], 2, '.', '')) ?>" />
                                <button type="submit" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Save</button>
                            </form>
                        </td>
                        <td class="text-end font-mono font-bold text-slate-800">&#8377;<?= number_format((float)$c['certification_fee'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
