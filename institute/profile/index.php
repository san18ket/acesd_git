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

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="vapp-pms-wrap">
        <!-- Compact Header Banner -->
        <div class="client-header">
            <div class="header-content">
                <div class="header-with-actions">
                    <div class="header-title-section">
                        <div class="client-title-row">
                            <h1 class="client-title"><?= e($__instCentre['centre_name'] ?? 'Institute Profile') ?></h1>
                            <span class="header-status-pill is-success"><?= e(ucfirst((string)($__instCentre['auth_status'] ?? 'active'))) ?></span>
                        </div>
                        <div class="client-meta">
                            <span class="client-meta-item">
                                <i class="fa-solid fa-barcode"></i>
                                <span><?= e($__instCentre['centre_code'] ?? '—') ?></span>
                            </span>
                            <?php if (!empty($__instCentre['authorization_ref'])): ?>
                            <span class="client-meta-item">
                                <i class="fa-solid fa-shield-halved"></i>
                                <span><?= e($__instCentre['authorization_ref']) ?></span>
                            </span>
                            <?php endif; ?>
                            <span class="client-meta-item">
                                <i class="fa-solid fa-book-open"></i>
                                <span><?= count($authCourses) ?> Authorized Course(s)</span>
                            </span>
                        </div>
                    </div>
                    <div class="action-buttons">
                        <a href="<?= e(instituteUrl('profile/authorization-certificate.php')) ?>" class="vapp-btn-action is-approve">
                            <i class="fa-solid fa-file-contract"></i>
                            <span>Authorization Certificate</span>
                        </a>
                        <a href="<?= e(instituteUrl('index.php')) ?>" class="vapp-btn-action">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Dashboard</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 1: Official Authorization Record -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern client"><i class="fa-solid fa-building"></i></div>
                    <h3 class="card-title-modern">Official ACESD Authorization Record (Read-Only)</h3>
                </div>
                <div class="card-badge"><?= e($__instCentre['centre_code'] ?? '') ?></div>
            </div>
            <div class="card-body-modern">
                <div class="contact-layout">
                    <div class="owner-photo-box">
                        <?php if (!empty($__instCentre['owner_photo'])): ?>
                            <img src="<?= e(instituteUrl('profile/photo.php')) ?>" alt="Owner Photograph" />
                        <?php else: ?>
                            <i class="fa-solid fa-user-tie"></i>
                        <?php endif; ?>
                    </div>
                    <div class="info-grid">
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-user"></i>Authorized Head</span>
                            <span class="info-value-modern"><?= e($__instCentre['contact_person'] ?: $__instCentre['centre_name']) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-barcode"></i>Centre Code</span>
                            <span class="info-value-modern mono"><?= e($__instCentre['centre_code'] ?? '—') ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-shield-halved"></i>Authorization Ref</span>
                            <span class="info-value-modern mono"><?= e($__instCentre['authorization_ref'] ?: '—') ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-calendar-check"></i>Authorization Date</span>
                            <span class="info-value-modern"><?= !empty($__instCentre['authorized_at']) ? e(date('d M Y', strtotime((string)$__instCentre['authorized_at']))) : '—' ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-circle-check"></i>Status</span>
                            <span class="info-value-modern"><?= e(ucfirst((string)($__instCentre['auth_status'] ?? 'active'))) ?></span>
                        </div>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-book-open"></i>Authorized Courses</span>
                            <span class="info-value-modern"><?= count($authCourses) ?> Active Course(s)</span>
                        </div>
                    </div>
                </div>
                <div class="address-box mt-4">
                    <div class="address-content">
                        <div class="box-subtitle">Registered Address</div>
                        <?= e($__instCentre['address_line'] . ', ' . $__instCentre['city'] . ', ' . $__instCentre['state'] . ' - ' . $__instCentre['pincode']) ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Contact Details Form -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern contact"><i class="fa-solid fa-address-book"></i></div>
                    <h3 class="card-title-modern">Contact Details</h3>
                </div>
            </div>
            <div class="card-body-modern">
                <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                    <?= instituteCsrfField() ?>
                    <div><label class="form-label text-xs font-bold">Phone Number</label><input type="text" name="phone" class="form-control" value="<?= e($__instCentre['phone'] ?? '') ?>" /></div>
                    <div><label class="form-label text-xs font-bold">Official Email</label><input type="email" name="email" class="form-control" value="<?= e($__instCentre['email'] ?? '') ?>" /></div>
                    <div><label class="form-label text-xs font-bold">Website URL</label><input type="url" name="website" class="form-control" value="<?= e($__instCentre['website'] ?? '') ?>" /></div>
                    <div class="md:col-span-3">
                        <button type="submit" <?= instituteIsReadOnly() ? 'disabled' : '' ?> class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                            <i class="fa-solid fa-floppy-disk me-1"></i> Update Contact Info
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
