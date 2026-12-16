<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if (!isset($form) || !is_array($form)) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

require_once __DIR__ . '/../../includes/photo_upload.php';

$isEdit      = !empty($isEdit);
$centreId    = (int)($id ?? 0);
$pageHeading = $isEdit ? ('Edit Location: ' . e((string)($centre['centre_name'] ?? ''))) : 'Add Office / Authorised Centre';
$submitLabel = $isEdit ? 'Save Changes' : 'Save Location';
$existingOwnerPhotoUrl = ($isEdit && !empty($centre['owner_photo']))
    ? adminUrl('centres/photo.php?centre_id=' . $centreId)
    : '';
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?= renderListingPageHeader([
        'title'       => $pageHeading,
        'description' => 'Configure official enrollment office or authorised partner institute details.',
        'icon'        => 'fas fa-building',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Locations', 'url' => adminUrl('centres/index.php')],
            ['label' => $pageHeading],
        ],
        'actions'     => '<a href="index.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Locations</span></a>',
    ]) ?>
    <?= renderListingMobileHeader([
        'title'       => $pageHeading,
        'back_url'    => adminUrl('centres/index.php'),
        'show_search' => false,
    ]) ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger rounded-2xl"><i class="fas fa-exclamation-circle mr-1"></i> <?= e($error) ?></div>
    <?php endif; ?>

    <div class="glass-card admin-form-card">
        <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $centreId ?>" />
            <?php endif; ?>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                <div class="md:col-span-4">
                    <label class="form-label">Location Type <span class="text-red-600">*</span></label>
                    <select name="centre_type" class="form-select" required>
                        <option value="enrollment_office" <?= $form['centre_type'] === 'enrollment_office' ? 'selected' : '' ?>>Official Enrollment Office</option>
                        <option value="authorised_centre" <?= $form['centre_type'] === 'authorised_centre' ? 'selected' : '' ?>>Authorised Centre</option>
                    </select>
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">Centre / Office Code <span class="text-red-600">*</span></label>
                    <input type="text" name="centre_code" class="form-control" required maxlength="50" pattern="[A-Za-z0-9\-]{1,50}" title="Alphanumeric characters and hyphens only (max 50 characters)" value="<?= e($form['centre_code']) ?>" placeholder="e.g. ACESD-HQ-01" />
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">Contact Person / Nodal Officer</label>
                    <input type="text" name="contact_person" class="form-control" maxlength="150" value="<?= e($form['contact_person']) ?>" placeholder="Optional for head office" />
                </div>

                <div class="md:col-span-12">
                    <label class="form-label">Official Name <span class="text-red-600">*</span></label>
                    <input type="text" name="centre_name" class="form-control" required maxlength="200" value="<?= e($form['centre_name']) ?>" placeholder="Official name of the office or authorised partner institute" />
                </div>

                <div class="md:col-span-12">
                    <label class="form-label">Complete Street Address <span class="text-red-600">*</span></label>
                    <textarea name="address_line" class="form-control" rows="2" required placeholder="Building name, street, landmark"><?= e($form['address_line']) ?></textarea>
                </div>

                <div class="md:col-span-4">
                    <label class="form-label">City <span class="text-red-600">*</span></label>
                    <input type="text" name="city" class="form-control" required maxlength="100" value="<?= e($form['city']) ?>" />
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">State <span class="text-red-600">*</span></label>
                    <input type="text" name="state" class="form-control" required maxlength="100" value="<?= e($form['state']) ?>" />
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">Pincode <span class="text-red-600">*</span></label>
                    <input type="text" name="pincode" class="form-control" required maxlength="20" value="<?= e($form['pincode']) ?>" />
                </div>

                <div class="md:col-span-4">
                    <label class="form-label">Official Phone <span class="text-red-600">*</span></label>
                    <input type="text" name="phone" class="form-control" required maxlength="50" value="<?= e($form['phone']) ?>" />
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">Official Email</label>
                    <input type="email" name="email" class="form-control" maxlength="150" value="<?= e($form['email']) ?>" />
                </div>
                <div class="md:col-span-2">
                    <label class="form-label">Display Order</label>
                    <input type="number" name="display_order" class="form-control" value="<?= e($form['display_order']) ?>" />
                </div>
                <div class="md:col-span-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="1" <?= (string)$form['status'] === '1' ? 'selected' : '' ?>>Active</option>
                        <option value="0" <?= (string)$form['status'] === '0' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>

                <div class="md:col-span-12">
                    <?= renderPhotoUploadComponent([
                        'input_name'   => 'owner_photo',
                        'remove_name'  => 'remove_owner_photo',
                        'id_prefix'    => 'centre_owner_photo',
                        'label'        => 'Institute Owner Photograph',
                        'sub_label'    => 'Passport-size photograph of institute owner or nodal head',
                        'existing_url' => $existingOwnerPhotoUrl,
                        'required'     => false,
                        'is_owner'     => true,
                    ]) ?>
                </div>

                <div class="md:col-span-12">
                    <label class="form-label">Google Maps URL (http:// or https://)</label>
                    <input type="url" name="google_map_url" class="form-control" maxlength="500" value="<?= e($form['google_map_url']) ?>" placeholder="https://maps.google.com/?q=..." />
                </div>
            </div>

            <div class="mt-5 flex gap-2">
                <button type="submit" name="save_centre" value="1" class="btn-primary-grad">
                    <i class="fas fa-save"></i> <?= $submitLabel ?>
                </button>
                <a href="index.php" class="btn-outline-grad">Cancel</a>
            </div>
        </form>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
