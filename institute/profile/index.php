<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authCourses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, true);
$flashOk     = '';
$flashErr    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('profile/index.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $flashErr = 'Security token invalid or expired.';
    } else {
        $phone   = trim((string)($_POST['phone'] ?? ''));
        $email   = strtolower(trim((string)($_POST['email'] ?? '')));
        $website = trim((string)($_POST['website'] ?? ''));
        if ($email !== '' && !validateEmail($email)) {
            $flashErr = 'Invalid email address.';
        } elseif ($website !== '' && !validateHttpUrl($website)) {
            $flashErr = 'Invalid website URL (must start with http:// or https://).';
        } else {
            getPdo()->prepare('UPDATE `centres` SET `phone` = :ph, `email` = :em, `website` = :wb, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id')
                ->execute([':ph' => $phone, ':em' => $email, ':wb' => $website !== '' ? $website : null, ':id' => INSTITUTE_CENTRE_ID]);
            $__instCentre = getCentreById(INSTITUTE_CENTRE_ID);
            logAdminActivity(
                'institute_profile_update',
                'centre',
                INSTITUTE_CENTRE_ID,
                'Updated contact details for centre ' . $__instCentre['centre_code'],
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            $flashOk = 'Contact details updated successfully.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Institute Profile — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?= renderListingPageHeader([
        'title'       => 'Institute Profile',
        'description' => 'Official ACESD authorization status, registered centre code, and contact details.',
        'icon'        => 'fas fa-id-card',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
            ['label' => 'Institute Profile'],
        ],
        'actions'     => '<a href="' . e(instituteUrl('profile/authorization-certificate.php')) . '" class="btn btn-primary"><i class="fas fa-file-contract"></i><span>Authorization Certificate</span></a>',
    ]) ?>
    <?= renderListingMobileHeader([
        'title'       => 'Institute Profile',
        'back_url'    => instituteUrl('index.php'),
        'show_search' => false,
        'action_html' => '<a href="' . e(instituteUrl('profile/authorization-certificate.php')) . '" class="mv-add-btn"><i class="fas fa-file-contract"></i><span>Auth Cert</span></a>',
    ]) ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="glass-card">
            <h5 class="font-bold text-sm mb-3">Official ACESD Authorization Record (Read-Only)</h5>
            <div class="flex items-center gap-3 mb-4 pb-3 border-b border-slate-100">
                <?php if (!empty($__instCentre['owner_photo'])): ?>
                    <img src="<?= e(instituteUrl('profile/photo.php')) ?>" alt="Owner Photograph" class="w-16 h-16 rounded-2xl object-cover border border-slate-200 shadow-sm shrink-0" />
                <?php else: ?>
                    <div class="w-16 h-16 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 shrink-0">
                        <i class="fas fa-user-tie text-xl"></i>
                    </div>
                <?php endif; ?>
                <div class="min-w-0">
                    <div class="font-bold text-slate-900 truncate"><?= e($__instCentre['contact_person'] ?: $__instCentre['centre_name']) ?></div>
                    <div class="text-xs text-slate-500">Institute Owner / Authorized Head</div>
                </div>
            </div>
            <dl class="grid grid-cols-2 gap-2 text-xs">
                <dt class="text-slate-500">Institute Name</dt><dd class="font-bold"><?= e($__instCentre['centre_name']) ?></dd>
                <dt class="text-slate-500">Centre Code</dt><dd class="font-mono font-bold text-sky-700"><?= e($__instCentre['centre_code'] ?? '') ?></dd>
                <dt class="text-slate-500">Authorization Ref</dt><dd class="font-mono font-bold"><?= e($__instCentre['authorization_ref'] ?: '—') ?></dd>
                <dt class="text-slate-500">Authorization Date</dt><dd><?= !empty($__instCentre['authorized_at']) ? e(date('d M Y', strtotime((string)$__instCentre['authorized_at']))) : '—' ?></dd>
                <dt class="text-slate-500">Authorization Status</dt><dd><span class="badge bg-emerald-100 text-emerald-800"><?= e(ucfirst((string)($__instCentre['auth_status'] ?? 'active'))) ?></span></dd>
                <dt class="text-slate-500">Authorized Courses</dt><dd><strong><?= count($authCourses) ?></strong> active course(s)</dd>
                <dt class="text-slate-500">Registered Address</dt><dd><?= e($__instCentre['address_line'] . ', ' . $__instCentre['city'] . ', ' . $__instCentre['state'] . ' - ' . $__instCentre['pincode']) ?></dd>
            </dl>
        </div>

        <div class="glass-card">
            <h5 class="font-bold text-sm mb-3">Contact Details</h5>
            <form method="POST" class="space-y-3">
                <?= instituteCsrfField() ?>
                <div><label class="form-label text-xs font-bold">Phone Number</label><input type="text" name="phone" class="form-control" value="<?= e($__instCentre['phone'] ?? '') ?>" /></div>
                <div><label class="form-label text-xs font-bold">Official Email</label><input type="email" name="email" class="form-control" value="<?= e($__instCentre['email'] ?? '') ?>" /></div>
                <div><label class="form-label text-xs font-bold">Website URL</label><input type="url" name="website" class="form-control" value="<?= e($__instCentre['website'] ?? '') ?>" /></div>
                <button type="submit" <?= instituteIsReadOnly() ? 'disabled' : '' ?> class="btn btn-primary" style="background:#002d54;border-color:#002d54;">Update Contact Info</button>
            </form>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
