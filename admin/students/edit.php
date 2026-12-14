<?php
$requiredPermission = 'students_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$id      = (int)($_GET['id'] ?? 0);
$student = $id ? getStudentById($id) : null;
if (!$student) {
    header('Location: index.php');
    exit;
}

$csrf           = ensureCsrfToken();
$courses        = getAllCourses();
$courseCertStatus = getStudentCoursesCertStatus($id); // per-course cert status
$enrolledIds    = array_map(fn($c) => (int)$c['course_id'], $courseCertStatus);
$certifiedCourseIds = array_map(fn($c) => (int)$c['course_id'], array_filter($courseCertStatus, fn($c) => $c['is_certified']));
$error          = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_student'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $data = [
            'registration_no'  => trim((string)($_POST['registration_no'] ?? '')),
            'enrollment_no'    => trim((string)($_POST['enrollment_no'] ?? '')),
            'full_name'        => trim((string)($_POST['full_name'] ?? '')),
            'email'            => trim((string)($_POST['email'] ?? '')),
            'mobile'           => trim((string)($_POST['mobile'] ?? '')),
            'date_of_birth'    => trim((string)($_POST['date_of_birth'] ?? '')),
            'gender'           => trim((string)($_POST['gender'] ?? '')),
            'address'          => trim((string)($_POST['address'] ?? '')),
            'registration_date'=> trim((string)($_POST['registration_date'] ?? '')),
            'course_ids'       => $_POST['course_ids'] ?? [],
            'course_reg_no'    => $_POST['course_reg_no'] ?? [],
            'course_enr_no'    => $_POST['course_enr_no'] ?? []
        ];

        $photoFile = null;
        if (!empty($_FILES['profile_photo']['name']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoFile = uploadImage('profile_photo', uploadDiskDir('students'));
            if ($photoFile === null) {
                $error = 'Profile photo upload failed. Use JPG, PNG, WEBP or GIF under 5MB.';
            }
        }

        if (!$error) {
            $result = updateStudent($id, $data, $photoFile);
            if ($result['success']) {
                header('Location: index.php?updated=1');
                exit;
            }
            if ($photoFile !== null) {
                safeUnlinkUpload('students', $photoFile);
            }
            $error = $result['message'] ?? 'Unable to update student.';
        } elseif ($photoFile !== null) {
            safeUnlinkUpload('students', $photoFile);
        }
    }
}

// Re-fetch after failed POST
$formData = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $student;
$formCourseIds = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_map('intval', (array)($_POST['course_ids'] ?? []))
    : $enrolledIds;

?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .form-field label { display:block; font-size:.72rem; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:#002d54; margin-bottom:6px; }
        .form-field input, .form-field select, .form-field textarea { width:100%; border:1px solid #e5e7eb; border-radius:10px; padding:10px 13px; font-size:.88rem; transition:border-color .2s, box-shadow .2s; background:#fff; }
        .form-field input:focus, .form-field select:focus, .form-field textarea:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }
        .form-field input[readonly] { background:#f8fafc; color:#64748b; }
        .form-field textarea { min-height:100px; resize:vertical; }
        .section-heading { color:#002d54; font-size:.8rem; text-transform:uppercase; letter-spacing:.1em; font-weight:800; margin-bottom:1rem; }
        .photo-drop-zone { border:2px dashed #cbd5e1; border-radius:14px; padding:1.5rem; text-align:center; cursor:pointer; transition:all .25s; background:#fafafa; position:relative; overflow:hidden; }
        .photo-drop-zone:hover,.photo-drop-zone.drag-over { border-color:#0284c7; background:#f0f7ff; }
        .photo-drop-zone input[type=file] { position:absolute; inset:0; opacity:0; cursor:pointer; width:100%; height:100%; }
        .photo-preview-img { width:90px; height:90px; border-radius:50%; object-fit:cover; border:3px solid rgba(2,132,199,.25); }
        .course-chk { display:flex; align-items:center; gap:8px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:9px 12px; cursor:pointer; transition:all .2s; }
        .course-chk:hover { border-color:#0284c7; background:#f0f7ff; }
        .course-chk input[type=checkbox] { width:auto; accent-color:#0284c7; }
        .cert-badge-sm { display:inline-block; background:rgba(16,185,129,.12); color:#047857; border-radius:6px; padding:1px 7px; font-size:.68rem; font-weight:700; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <!-- Page Header -->
    <div class="glass-card flex justify-between items-center flex-wrap gap-3 mb-3" style="padding:1.2rem 1.5rem;">
        <div>
            <div style="font-size:.7rem; letter-spacing:.1em; text-transform:uppercase; font-weight:700; color:#94a3b8;">Student Management</div>
            <h4 class="mb-0 mt-1 text-lg" style="font-weight:800;">Edit Student</h4>
            <div class="text-xs text-slate-500 mt-1"><?= htmlspecialchars($student['full_name'] ?? '') ?></div>
        </div>
        <div class="flex gap-2">
            <a href="view.php?id=<?= $id ?>" style="padding:9px 16px; border-radius:10px; background:rgba(2,132,199,0.1); color:#005a9c; text-decoration:none; font-weight:600; font-size:.85rem;">
                <i class="fas fa-eye mr-1"></i> View
            </a>
            <a href="index.php" style="padding:9px 16px; border-radius:10px; background:#f3f4f6; color:#374151; text-decoration:none; font-weight:600; font-size:.85rem;">
                <i class="fas fa-arrow-left mr-1"></i> Back
            </a>
        </div>
    </div>

    <div class="glass-card">
        <?php if ($error): ?>
            <div class="flex items-center gap-2 mb-4" style="padding:12px 16px; background:#fef2f2; border:1px solid #fecaca; color:#991b1b; border-radius:12px; font-weight:600;">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Student Photo Lookup -->
        <?php $stuPhotoUrl = !empty($student['profile_photo']) ? resolveUploadUrl('students', (string)$student['profile_photo']) : ''; ?>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

            <!-- Student Identification -->
            <h6 class="section-heading"><i class="fas fa-id-card mr-2"></i>Student Identification</h6>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 mb-4">
                <div class="md:col-span-4 form-field">
                    <label>Student ID</label>
                    <input type="text" value="<?= htmlspecialchars($student['student_id'] ?? '') ?>" readonly>
                </div>
                <div class="md:col-span-4 form-field">
                    <label>Registration No.</label>
                    <input type="text" name="registration_no" placeholder="e.g. E-3864" value="<?= htmlspecialchars($formData['registration_no'] ?? '') ?>">
                </div>
                <div class="md:col-span-4 form-field">
                    <label>Enrollment No.</label>
                    <input type="text" name="enrollment_no" placeholder="e.g. ACE/2026/PY/61" value="<?= htmlspecialchars($formData['enrollment_no'] ?? '') ?>">
                </div>
            </div>

            <hr style="border-color:#f1f5f9;margin:1.5rem 0;">

            <!-- Profile Photo -->
            <h6 class="section-heading"><i class="fas fa-camera mr-2"></i>Profile Photo</h6>
            <div class="mb-4" style="max-width:420px;">
                <div class="photo-drop-zone" id="editPhotoZone">
                    <input type="file" name="profile_photo" id="editPhotoInput"
                        accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif"
                        data-existing-src="<?= e($stuPhotoUrl) ?>">
                    <div id="editPhotoPlaceholder" class="<?= $stuPhotoUrl !== '' ? 'd-none' : '' ?>" style="<?= $stuPhotoUrl !== '' ? 'display:none!important;' : '' ?>">
                        <div style="width:56px;height:56px;background:rgba(2,132,199,.1);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
                            <i class="fas fa-upload" style="font-size:1.2rem;color:#0284c7;"></i>
                        </div>
                        <div style="font-weight:700;color:#002d54;font-size:.88rem;">Upload New Photo</div>
                        <div class="text-xs text-slate-500">Click or drag &amp; drop &middot; JPG, PNG, WEBP, GIF &middot; max 5MB</div>
                    </div>
                    <div id="editPhotoPreviewWrap" class="<?= $stuPhotoUrl !== '' ? '' : 'd-none' ?>" style="<?= $stuPhotoUrl !== '' ? '' : 'display:none;' ?>">
                        <img id="editPhotoPreview" src="<?= e($stuPhotoUrl) ?>" alt="Student Profile Photo" class="photo-preview-img" style="margin-bottom:8px;">
                        <div>
                            <span id="editPhotoStatus" class="acesd-preview-status <?= $stuPhotoUrl !== '' ? 'acesd-preview-status--saved' : 'd-none' ?>">
                                <?= $stuPhotoUrl !== '' ? 'Saved Photo' : '' ?>
                            </span>
                        </div>
                        <div id="editPhotoMeta" class="acesd-preview-meta mt-1 d-none" style="display:none;">
                            <div id="editPhotoName" class="acesd-preview-filename"></div>
                            <div id="editPhotoSize" class="acesd-preview-filesize"></div>
                        </div>
                        <div class="text-xs text-slate-500 mt-1">Click or drag &amp; drop to replace</div>
                    </div>
                </div>
                <div id="editPhotoActions" class="acesd-preview-actions justify-center mt-2<?= $stuPhotoUrl === '' ? ' d-none' : '' ?>" style="<?= $stuPhotoUrl === '' ? 'display:none;' : '' ?>">
                    <button type="button" id="editPhotoChangeBtn" class="acesd-btn-change">
                        <i class="fas fa-sync-alt"></i> Change Photo
                    </button>
                    <button type="button" id="editPhotoRemoveBtn" class="acesd-btn-remove d-none" style="display:none;">
                        <i class="fas fa-times"></i> Remove Selection
                    </button>
                </div>
                <div id="editPhotoError" class="acesd-preview-error d-none" style="display:none;" role="alert"></div>
            </div>

            <hr style="border-color:#f1f5f9;margin:1.5rem 0;">

            <!-- Basic Information -->
            <h6 class="section-heading"><i class="fas fa-user mr-2"></i>Basic Information</h6>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 mb-4">
                <div class="md:col-span-6 form-field">
                    <label>Student ID</label>
                    <input type="text" value="<?= htmlspecialchars($student['student_id'] ?? '') ?>" readonly>
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Full Name <span style="color:#ef4444;">*</span></label>
                    <input type="text" name="full_name" required value="<?= htmlspecialchars($formData['full_name'] ?? '') ?>">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Email <span style="color:#ef4444;">*</span></label>
                    <input type="email" name="email" required value="<?= htmlspecialchars($formData['email'] ?? '') ?>">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Mobile <span style="color:#ef4444;">*</span></label>
                    <input type="tel" name="mobile" required value="<?= htmlspecialchars($formData['mobile'] ?? '') ?>">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Date of Birth</label>
                    <input type="date" name="date_of_birth" value="<?= htmlspecialchars($formData['date_of_birth'] ?? '') ?>">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Gender</label>
                    <select name="gender">
                        <option value="">Select Gender</option>
                        <option value="Male" <?= ($formData['gender'] ?? '') === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= ($formData['gender'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= ($formData['gender'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Registered</label>
                    <input type="date" name="registration_date" value="<?= htmlspecialchars($formData['registration_date'] ?? '') ?>">
                </div>
                <div class="md:col-span-12 form-field">
                    <label>Address</label>
                    <textarea name="address"><?= htmlspecialchars($formData['address'] ?? '') ?></textarea>
                </div>
            </div>

            <hr style="border-color:#f1f5f9; margin:1.5rem 0;">

            <!-- Course Enrollment -->
            <h6 class="section-heading"><i class="fas fa-chalkboard-user mr-2"></i>Course Enrollment</h6>
            <?php if (!empty($certifiedCourseIds)): ?>
            <div class="flex items-center gap-2 mb-3 p-3" style="background:#fffbeb;border:1px solid #fde68a;border-radius:12px;font-size:.83rem;color:#92400e;">
                <i class="fas fa-lock"></i>
                <span><strong>Note:</strong> Courses with active certificates cannot be removed.</span>
            </div>
            <?php endif; ?>
            <?php if (empty($courses)): ?>
                <div class="text-xs text-slate-500 mb-3">No courses available.</div>
            <?php else:
                $courseCertMap = [];
                foreach ($courseCertStatus as $cs) { $courseCertMap[(int)$cs['course_id']] = $cs; }
            ?>
                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 mb-4">
                    <?php foreach ($courses as $course):
                        $cid = (int)$course['id'];
                        $isCertified = in_array($cid, $certifiedCourseIds, true);
                        $isEnrolled  = in_array($cid, $formCourseIds, true);
                        $cData = $courseCertMap[$cid] ?? null;
                        $cReg = $cData['registration_no'] ?? ($student['registration_no'] ?? '');
                        $cEnr = $cData['enrollment_no'] ?? ($student['enrollment_no'] ?? '');
                    ?>
                        <div class="md:col-span-6">
                            <div style="border:1px solid <?= $isCertified ? '#bbf7d0' : '#e2e8f0' ?>;border-radius:12px;background:<?= $isCertified ? '#f0fdf4' : '#fff' ?>;padding:12px 14px;">
                                <label class="course-chk mb-2" style="border:none;padding:0;background:transparent;margin-bottom:6px;">
                                    <input type="checkbox" name="course_ids[]" value="<?= $cid ?>"
                                        onchange="document.getElementById('c-inputs-<?= $cid ?>').style.display = this.checked ? 'block' : 'none';"
                                        <?= $isEnrolled ? 'checked' : '' ?>
                                        <?= $isCertified ? 'disabled checked' : '' ?>>
                                    <?php if ($isCertified): ?>
                                        <input type="hidden" name="course_ids[]" value="<?= $cid ?>">
                                    <?php endif; ?>
                                    <span style="font-size:.88rem; font-weight:700; color:#002d54;"><?= htmlspecialchars($course['name']) ?></span>
                                    <?php if ($isCertified): ?>
                                        <span class="cert-badge-sm ml-auto"><i class="fas fa-certificate mr-1"></i>Certified</span>
                                    <?php endif; ?>
                                </label>
                                <div id="c-inputs-<?= $cid ?>" style="<?= $isEnrolled ? '' : 'display:none;' ?>;margin-top:6px;padding-top:8px;border-top:1px dashed <?= $isCertified ? '#86efac' : '#e2e8f0' ?>;">
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="text-[10px] text-slate-500 font-bold block mb-1 uppercase">Course Reg No.</label>
                                            <input type="text" name="course_reg_no[<?= $cid ?>]" value="<?= htmlspecialchars($cReg) ?>" placeholder="e.g. E-3864" style="font-size:.82rem;padding:6px 9px;border-radius:8px;border:1px solid #cbd5e1;width:100%;">
                                        </div>
                                        <div>
                                            <label class="text-[10px] text-slate-500 font-bold block mb-1 uppercase">Course Enroll No.</label>
                                            <input type="text" name="course_enr_no[<?= $cid ?>]" value="<?= htmlspecialchars($cEnr) ?>" placeholder="e.g. ACE/2026/PY/61" style="font-size:.82rem;padding:6px 9px;border-radius:8px;border:1px solid #cbd5e1;width:100%;font-family:monospace;">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="flex gap-2 flex-wrap">
                <button type="submit" name="update_student" value="1" class="btn-primary-grad-sm" style="padding:11px 24px; font-size:.9rem; border-radius:12px;">
                    <i class="fas fa-save mr-1"></i> Update Student
                </button>
                <a href="index.php" style="padding:11px 20px; border-radius:12px; background:#f3f4f6; color:#374151; text-decoration:none; font-weight:600; font-size:.9rem;">
                    Cancel
                </a>
            </div>
        </form>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>

<script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
<script>
// Edit photo preview
(function() {
    const statusEl = document.getElementById('editPhotoStatus');
    const metaEl   = document.getElementById('editPhotoMeta');
    if (window.AcesdImagePreview) {
        window.AcesdImagePreview.initSingle({
            input: '#editPhotoInput',
            previewImg: '#editPhotoPreview',
            previewContainer: '#editPhotoPreviewWrap',
            placeholder: '#editPhotoPlaceholder',
            dropZone: '#editPhotoZone',
            changeBtn: '#editPhotoChangeBtn',
            removeBtn: '#editPhotoRemoveBtn',
            actionsEl: '#editPhotoActions',
            fileNameEl: '#editPhotoName',
            fileSizeEl: '#editPhotoSize',
            statusEl: '#editPhotoStatus',
            errorEl: '#editPhotoError',
            allowedExtensions: ['jpg', 'jpeg', 'png', 'webp', 'gif'],
            allowedMimeTypes: ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            formatLabel: 'JPG, PNG, WEBP, GIF',
            maxBytes: 5 * 1024 * 1024,
            previewDisplay: 'inline-block',
            previewContainerDisplay: 'block',
            actionsDisplay: 'flex',
            keepActionsVisibleOnSaved: true,
            savedStatusText: 'Saved Photo',
            selectedStatusText: 'New photo ready',
            emptyStatusText: '',
            onSelect: function() {
                if (statusEl) statusEl.className = 'acesd-preview-status acesd-preview-status--ready';
                if (metaEl) window.AcesdImagePreview.setVisible(metaEl, true, 'block');
            },
            onRemove: function(info) {
                if (metaEl) window.AcesdImagePreview.setVisible(metaEl, false);
                if (statusEl) {
                    statusEl.className = info.hasExisting
                        ? 'acesd-preview-status acesd-preview-status--saved'
                        : 'acesd-preview-status d-none';
                }
            },
            onReset: function(info) {
                if (metaEl) window.AcesdImagePreview.setVisible(metaEl, false);
                if (statusEl) {
                    statusEl.className = info.hasExisting
                        ? 'acesd-preview-status acesd-preview-status--saved'
                        : 'acesd-preview-status d-none';
                }
            }
        });
    }
})();
</script>
</body>
</html>
