<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authCourses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, true);
$error = '';
$successData = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/register.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security token invalid or expired.';
    } else {
        $photoFile = null;
        if (!empty($_FILES['profile_photo']['name']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoFile = uploadImage('profile_photo', uploadDiskDir('students'), 5242880, false);
            if ($photoFile === null) {
                $error = 'Profile photo upload failed. Please upload a valid JPG, PNG, or WebP image under 5MB.';
            }
        }

        if ($error === '') {
            $res = registerInstituteStudentDirect(
                INSTITUTE_CENTRE_ID,
                $_POST,
                $photoFile,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            if (!empty($res['success'])) {
                $successData = $res;
            } else {
                if ($photoFile !== null) {
                    safeUnlinkUpload('students', $photoFile);
                }
                $error = (string)($res['message'] ?? 'Unable to register student.');
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Register Student — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?= renderListingPageHeader([
        'title'       => 'Register Student',
        'description' => 'Enroll a new student directly under ' . (string)($__instCentre['centre_name'] ?? 'your institute') . '.',
        'icon'        => 'fas fa-user-plus',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
            ['label' => 'Students', 'url' => instituteUrl('students/index.php')],
            ['label' => 'Register Student'],
        ],
        'actions'     => '<a href="' . e(instituteUrl('students/bulk-register.php')) . '" class="btn btn-outline"><i class="fas fa-file-csv"></i><span>Bulk CSV Import</span></a>'
                       . '<a href="' . e(instituteUrl('students/index.php')) . '" class="btn btn-outline"><i class="fas fa-users"></i><span>All Students</span></a>',
    ]) ?>
    <?= renderListingMobileHeader([
        'title'       => 'Register Student',
        'back_url'    => instituteUrl('students/index.php'),
        'show_search' => false,
        'action_html' => '<a href="' . e(instituteUrl('students/bulk-register.php')) . '" class="mv-add-btn"><i class="fas fa-file-csv"></i><span>CSV</span></a>',
    ]) ?>

    <?php if (instituteIsReadOnly()): ?>
    <div class="alert alert-warning rounded-2xl text-xs">
        <strong>Read-Only View Mode Active:</strong> Student registration is disabled until you enable Manage Mode.
    </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?><div class="alert alert-danger rounded-2xl"><?= e($error) ?></div><?php endif; ?>

    <?php if ($successData): ?>
    <div class="glass-card border-2 border-emerald-400 bg-emerald-50 mb-4">
        <h5 class="font-bold text-emerald-900 mb-1"><i class="fas fa-check-circle mr-1"></i> Student Registered Successfully</h5>
        <div class="text-xs text-emerald-800 space-y-1">
            <div>Student ID: <strong class="font-mono"><?= e($successData['student_id']) ?></strong></div>
            <div>Registration No.: <strong class="font-mono"><?= e($successData['registration_no']) ?></strong> | Enrollment No.: <strong class="font-mono"><?= e($successData['enrollment_no']) ?></strong></div>
            <div>Source: <strong>Institute Registration</strong> | Centre Code: <strong class="font-mono"><?= e($__instCentre['centre_code'] ?? '') ?></strong></div>
        </div>
        <div class="mt-3">
            <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$successData['student_db_id'])) ?>" class="btn btn-sm btn-success">View Student Profile</a>
        </div>
    </div>
    <?php endif; ?>

    <div class="glass-card">
        <form method="POST" enctype="multipart/form-data" class="space-y-4">
            <?= instituteCsrfField() ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-200 text-xs">
                <div><span class="text-slate-500 block">Training Institute</span><strong><?= e($__instCentre['centre_name']) ?></strong></div>
                <div><span class="text-slate-500 block">Centre Code (Read-Only)</span><strong class="font-mono text-sky-700"><?= e($__instCentre['centre_code'] ?? '') ?></strong></div>
                <div><span class="text-slate-500 block">Registration Source</span><strong>Institute Registration</strong></div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="form-label text-xs font-bold">Authorized Course *</label>
                    <select name="course_id" required class="form-select">
                        <?php if (empty($authCourses)): ?>
                            <option value="">No authorized courses assigned</option>
                        <?php else: foreach ($authCourses as $ac): ?>
                            <option value="<?= (int)$ac['id'] ?>"><?= e($ac['title']) ?> (<?= e($ac['course_code']) ?>)</option>
                        <?php endforeach; endif; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs font-bold">Batch Name (Optional)</label>
                    <input type="text" name="batch_name" maxlength="100" class="form-control" placeholder="e.g. Morning Batch 2026" />
                </div>
                <div>
                    <label class="form-label text-xs font-bold">Student Full Name *</label>
                    <input type="text" name="full_name" required maxlength="255" class="form-control" />
                </div>
                <div>
                    <label class="form-label text-xs font-bold">Mobile Number *</label>
                    <input type="tel" name="mobile" required maxlength="20" class="form-control" placeholder="10-digit mobile" />
                </div>
                <div>
                    <label class="form-label text-xs font-bold">Email Address *</label>
                    <input type="email" name="email" required maxlength="191" class="form-control" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="form-label text-xs font-bold">Date of Birth *</label>
                        <input type="date" name="date_of_birth" required class="form-control" />
                    </div>
                    <div>
                        <label class="form-label text-xs font-bold">Gender *</label>
                        <select name="gender" required class="form-select">
                            <option value="">-- Select --</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>
            </div>

            <div>
                <label class="form-label text-xs font-bold">Complete Address *</label>
                <textarea name="address" rows="2" required class="form-control"></textarea>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div><label class="form-label text-xs font-bold">City</label><input type="text" name="city" class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">State</label><input type="text" name="state" class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">PIN Code</label><input type="text" name="pincode" class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">Student Photo (Optional)</label><input type="file" name="profile_photo" accept=".jpg,.jpeg,.png,.webp" class="form-control" /></div>
            </div>

            <button type="submit" <?= instituteIsReadOnly() || empty($authCourses) ? 'disabled' : '' ?> class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                <i class="fas fa-check mr-1"></i> Register Student
            </button>
        </form>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
