<?php
$requiredPermission = 'students_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$csrf    = ensureCsrfToken();
$error   = '';
$courses = getAllActiveCourses();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_student'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $data = [
            'student_id'       => trim((string)($_POST['student_id'] ?? '')),
            'registration_no'  => trim((string)($_POST['registration_no'] ?? '')),
            'enrollment_no'    => trim((string)($_POST['enrollment_no'] ?? '')),
            'full_name'        => trim((string)($_POST['full_name'] ?? '')),
            'email'            => trim((string)($_POST['email'] ?? '')),
            'mobile'           => trim((string)($_POST['mobile'] ?? '')),
            'date_of_birth'    => trim((string)($_POST['date_of_birth'] ?? '')),
            'gender'           => trim((string)($_POST['gender'] ?? '')),
            'address'          => trim((string)($_POST['address'] ?? '')),
            'registration_date'=> trim((string)($_POST['registration_date'] ?? '')),
            'course_ids'       => $_POST['course_ids'] ?? []
        ];

        $photoFile = null;
        if (!empty($_FILES['profile_photo']['name']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoFile = uploadImage('profile_photo', uploadDiskDir('students'));
            if ($photoFile === null) {
                $error = 'Profile photo upload failed. Use JPG, PNG, WEBP or GIF under 5MB.';
            }
        }

        if (!$error) {
            $result = addStudent($data, $photoFile);
            if ($result['success']) {
                header('Location: index.php?added=1');
                exit;
            }
            if ($photoFile !== null) {
                safeUnlinkUpload('students', $photoFile);
            }
            $error = $result['message'] ?? 'Unable to save student.';
        } elseif ($photoFile !== null) {
            safeUnlinkUpload('students', $photoFile);
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .form-field label { display:block; font-size:.72rem; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:#002d54; margin-bottom:6px; }
        .form-field input, .form-field select, .form-field textarea { width:100%; border:1px solid #e5e7eb; border-radius:10px; padding:10px 13px; font-size:.88rem; transition:border-color .2s, box-shadow .2s; background:#fff; }
        .form-field input:focus, .form-field select:focus, .form-field textarea:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }
        .form-field textarea { min-height:90px; resize:vertical; }
        .section-heading { color:#002d54; font-size:.8rem; text-transform:uppercase; letter-spacing:.1em; font-weight:800; margin-bottom:1rem; }
        .photo-drop-zone { border:2px dashed #cbd5e1; border-radius:16px; padding:2rem 1.5rem; text-align:center; cursor:pointer; transition:all .25s; background:#fafafa; position:relative; overflow:hidden; }
        .photo-drop-zone:hover,.photo-drop-zone.drag-over { border-color:#0284c7; background:#f0f7ff; }
        .photo-drop-zone input[type=file] { position:absolute; inset:0; opacity:0; cursor:pointer; width:100%; height:100%; }
        .photo-preview-wrap { display:none; text-align:center; }
        .photo-preview-wrap img { width:100px; height:100px; border-radius:50%; object-fit:cover; border:3px solid rgba(2,132,199,.25); margin-bottom:.75rem; }
        .course-search-wrap { position:relative; }
        .course-search-input { width:100%; border:1px solid #e5e7eb; border-radius:10px; padding:10px 13px; font-size:.88rem; transition:border-color .2s,box-shadow .2s; }
        .course-search-input:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }
        .course-dropdown { display:none; position:absolute; top:calc(100% + 4px); left:0; right:0; background:#fff; border:1px solid #e5e7eb; border-radius:12px; max-height:220px; overflow-y:auto; z-index:200; box-shadow:0 8px 24px rgba(0,0,0,.1); }
        .course-dropdown.open { display:block; }
        .course-option { display:flex; align-items:center; gap:10px; padding:9px 14px; cursor:pointer; font-size:.88rem; transition:background .15s; user-select:none; }
        .course-option:hover { background:#f0f7ff; }
        .course-option.selected { background:rgba(2,132,199,0.1); color:#005a9c; }
        .course-option input[type=checkbox] { accent-color:#0284c7; width:15px; height:15px; flex-shrink:0; }
        .chip-container { display:flex; flex-wrap:wrap; gap:6px; margin-top:8px; }
        .chip { display:inline-flex; align-items:center; gap:6px; background:rgba(2,132,199,0.08); border:1px solid rgba(2,132,199,.25); border-radius:999px; padding:4px 10px 4px 12px; font-size:.78rem; font-weight:600; color:#005a9c; }
        .chip-remove { width:16px; height:16px; border-radius:50%; background:rgba(2,132,199,.2); border:none; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:.65rem; color:#005a9c; line-height:1; transition:background .15s; padding:0; }
        .chip-remove:hover { background:rgba(2,132,199,.4); }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="glass-card flex justify-between items-center flex-wrap gap-3 mb-3" style="padding:1.2rem 1.5rem;">
        <div>
            <div style="font-size:.7rem; letter-spacing:.1em; text-transform:uppercase; font-weight:700; color:#94a3b8;">Student Management</div>
            <h4 class="mb-0 mt-1 text-lg" style="font-weight:800;">Add Student</h4>
        </div>
        <a href="index.php" style="padding:9px 18px; border-radius:10px; background:#f3f4f6; color:#374151; text-decoration:none; font-weight:600; font-size:.85rem;">
            <i class="fas fa-arrow-left mr-1"></i> Back
        </a>
    </div>

    <div class="glass-card">
        <?php if ($error): ?>
            <div class="flex items-center gap-2 mb-4" style="padding:12px 16px; background:#fef2f2; border:1px solid #fecaca; color:#991b1b; border-radius:12px; font-weight:600;">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="addStudentForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

            <!-- Profile Photo -->
            <h6 class="section-heading"><i class="fas fa-camera mr-2"></i>Profile Photo</h6>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 mb-4">
                <div class="md:col-span-5">
                    <div class="photo-drop-zone" id="photoDropZone">
                        <input type="file" name="profile_photo" id="profilePhotoInput" accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif">
                        <div id="photoPlaceholder">
                            <div style="width:60px;height:60px;background:rgba(2,132,199,.1);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;">
                                <i class="fas fa-camera" style="font-size:1.3rem;color:#0284c7;"></i>
                            </div>
                            <div style="font-weight:700;color:#002d54;margin-bottom:4px;">Upload Profile Photo</div>
                            <div class="text-xs text-slate-500">Click or drag &amp; drop &middot; JPG, PNG, WEBP, GIF &middot; max 5MB</div>
                        </div>
                        <div class="photo-preview-wrap" id="photoPreviewWrap">
                            <img id="photoPreview" src="" alt="Profile photo preview">
                            <div style="color:#047857;font-weight:700;font-size:.82rem;"><i class="fas fa-check-circle mr-1"></i>Image selected</div>
                            <div id="photoFileName" class="acesd-preview-filename mt-1"></div>
                            <div id="photoFileSize" class="acesd-preview-filesize"></div>
                        </div>
                    </div>
                    <div id="photoActions" style="display:none;" class="acesd-preview-actions justify-center mt-2 d-none">
                        <button type="button" id="changePhotoBtn" class="acesd-btn-change">
                            <i class="fas fa-sync-alt"></i> Change
                        </button>
                        <button type="button" id="removePhotoBtn" class="acesd-btn-remove">
                            <i class="fas fa-times"></i> Remove
                        </button>
                    </div>
                    <div id="photoError" class="acesd-preview-error d-none" style="display:none;" role="alert"></div>
                </div>
            </div>

            <hr style="border-color:#f1f5f9;margin:1.5rem 0;">

            <!-- Student Identification -->
            <h6 class="section-heading"><i class="fas fa-id-card mr-2"></i>Student Identification</h6>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 mb-4">
                <input type="hidden" name="student_id" value="">
                <div class="md:col-span-6 form-field">
                    <label>Registration No.</label>
                    <input type="text" name="registration_no" placeholder="e.g. E-3864" value="<?= htmlspecialchars($_POST['registration_no'] ?? '') ?>">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Enrollment No.</label>
                    <input type="text" name="enrollment_no" placeholder="e.g. ACE/2026/PY/61" value="<?= htmlspecialchars($_POST['enrollment_no'] ?? '') ?>">
                </div>
            </div>

            <hr style="border-color:#f1f5f9;margin:1.5rem 0;">

            <!-- Basic Information -->
            <h6 class="section-heading"><i class="fas fa-user mr-2"></i>Basic Information</h6>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 mb-4">
                <div class="md:col-span-6 form-field">
                    <label>Full Name <span style="color:#ef4444;">*</span></label>
                    <input type="text" name="full_name" required value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Email <span style="color:#ef4444;">*</span></label>
                    <input type="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Mobile <span style="color:#ef4444;">*</span></label>
                    <input type="tel" name="mobile" required value="<?= htmlspecialchars($_POST['mobile'] ?? '') ?>" placeholder="10-digit mobile">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Date of Birth</label>
                    <input type="date" name="date_of_birth" value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>">
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Gender</label>
                    <select name="gender">
                        <option value="">Select Gender</option>
                        <option value="Male"   <?= ($_POST['gender'] ?? '') === 'Male'   ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= ($_POST['gender'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
                        <option value="Other"  <?= ($_POST['gender'] ?? '') === 'Other'  ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                <div class="md:col-span-6 form-field">
                    <label>Registration Date</label>
                    <input type="date" name="registration_date" value="<?= htmlspecialchars($_POST['registration_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="md:col-span-12 form-field">
                    <label>Address</label>
                    <textarea name="address"><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>
                </div>
            </div>

            <hr style="border-color:#f1f5f9;margin:1.5rem 0;">

            <!-- Course Enrollment -->
            <h6 class="section-heading"><i class="fas fa-chalkboard-user mr-2"></i>Course Enrollment</h6>
            <?php if (empty($courses)): ?>
                <div class="text-xs text-slate-500 mb-4">No active courses available. <a href="<?= e(adminUrl('courses/add.php')) ?>" class="text-[#0284c7] underline">Add a course first.</a></div>
            <?php else: ?>
                <div class="mb-4">
                    <div class="chip-container" id="chipContainer"></div>
                    <div class="course-search-wrap mt-2">
                        <input type="text" class="course-search-input" id="courseSearchInput" placeholder="Search and select courses…" autocomplete="off">
                        <div class="course-dropdown" id="courseDropdown">
                            <?php foreach ($courses as $course): ?>
                                <label class="course-option" data-id="<?= (int)$course['id'] ?>" data-name="<?= htmlspecialchars($course['name']) ?>">
                                    <input type="checkbox" name="course_ids[]" value="<?= (int)$course['id'] ?>"
                                        <?= in_array((int)$course['id'], array_map('intval', (array)($_POST['course_ids'] ?? []))) ? 'checked' : '' ?>>
                                    <span><?= htmlspecialchars($course['name']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="text-xs text-slate-500 mt-1"><i class="fas fa-info-circle mr-1"></i>Click to open dropdown, search and select courses</div>
                </div>
            <?php endif; ?>

            <div class="flex gap-2 flex-wrap">
                <button type="submit" name="save_student" value="1" class="btn-primary-grad-sm" style="padding:11px 24px;font-size:.9rem;border-radius:12px;">
                    <i class="fas fa-save mr-1"></i> Save Student
                </button>
                <a href="index.php" style="padding:11px 20px;border-radius:12px;background:#f3f4f6;color:#374151;text-decoration:none;font-weight:600;font-size:.9rem;">Cancel</a>
            </div>
        </form>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>

<script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
<script>
// Photo Preview
if (window.AcesdImagePreview) {
    window.AcesdImagePreview.initSingle({
        input: '#profilePhotoInput',
        previewImg: '#photoPreview',
        previewContainer: '#photoPreviewWrap',
        placeholder: '#photoPlaceholder',
        dropZone: '#photoDropZone',
        changeBtn: '#changePhotoBtn',
        removeBtn: '#removePhotoBtn',
        actionsEl: '#photoActions',
        fileNameEl: '#photoFileName',
        fileSizeEl: '#photoFileSize',
        errorEl: '#photoError',
        allowedExtensions: ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        allowedMimeTypes: ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        formatLabel: 'JPG, PNG, WEBP, GIF',
        maxBytes: 5 * 1024 * 1024,
        previewDisplay: 'inline-block',
        previewContainerDisplay: 'block',
        actionsDisplay: 'flex'
    });
}

// Course Multi-Select
const searchInput   = document.getElementById('courseSearchInput');
const dropdown      = document.getElementById('courseDropdown');
const chipContainer = document.getElementById('chipContainer');
if (searchInput && dropdown) {
    searchInput.addEventListener('focus', () => dropdown.classList.add('open'));
    searchInput.addEventListener('input', () => {
        const q = searchInput.value.toLowerCase();
        dropdown.querySelectorAll('.course-option').forEach(opt => {
            opt.style.display = opt.dataset.name.toLowerCase().includes(q) ? '' : 'none';
        });
    });
    document.addEventListener('click', e => {
        if (!e.target.closest('.course-search-wrap')) dropdown.classList.remove('open');
    });

    function syncChips() {
        chipContainer.innerHTML = '';
        dropdown.querySelectorAll('.course-option').forEach(opt => {
            const cb = opt.querySelector('input[type=checkbox]');
            opt.classList.toggle('selected', cb.checked);
            if (cb.checked) {
                const chip = document.createElement('div');
                chip.className = 'chip';
                chip.innerHTML = '<span>' + opt.dataset.name + '</span><button type="button" class="chip-remove" title="Remove">&times;</button>';
                chip.querySelector('.chip-remove').addEventListener('click', () => {
                    cb.checked = false;
                    syncChips();
                });
                chipContainer.appendChild(chip);
            }
        });
    }

    dropdown.querySelectorAll('.course-option').forEach(opt => {
        const cb = opt.querySelector('input[type=checkbox]');
        if (cb.checked) opt.classList.add('selected');
        opt.addEventListener('click', e => {
            if (e.target.tagName !== 'INPUT') cb.checked = !cb.checked;
            syncChips();
        });
    });
    syncChips();
}
</script>
</body>
</html>
