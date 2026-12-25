<?php
declare(strict_types=1);

$requiredPermission = 'students_manage';
require_once __DIR__ . '/../includes/auth_check.php';
require_once INCLUDES_PATH . '/photo_upload.php';
require_once INCLUDES_PATH . '/registration_progress.php';
require_once INCLUDES_PATH . '/wizard_ui.php';
require_once INCLUDES_PATH . '/success_modal.php';

$id      = (int)($_GET['id'] ?? 0);
$student = $id ? getStudentById($id) : null;
if (!$student) {
    header('Location: index.php');
    exit;
}

$csrf               = ensureCsrfToken();
$courses            = getAllCourses();
$courseCertStatus   = getStudentCoursesCertStatus($id);
$enrolledIds        = array_map(static fn(array $c): int => (int)$c['course_id'], $courseCertStatus);
$certifiedCourseIds = array_map(static fn(array $c): int => (int)$c['course_id'], array_filter($courseCertStatus, static fn(array $c): bool => !empty($c['is_certified'])));
$error              = '';
$updateResult       = null;

if (isset($_SESSION['admin_stu_edit_flash']) && is_array($_SESSION['admin_stu_edit_flash'])) {
    $updateResult = $_SESSION['admin_stu_edit_flash'];
    unset($_SESSION['admin_stu_edit_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_student'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $data = [
            'registration_no'   => trim((string)($_POST['registration_no'] ?? '')),
            'enrollment_no'     => trim((string)($_POST['enrollment_no'] ?? '')),
            'full_name'         => trim((string)($_POST['full_name'] ?? '')),
            'email'             => trim((string)($_POST['email'] ?? '')),
            'mobile'            => trim((string)($_POST['mobile'] ?? '')),
            'date_of_birth'     => trim((string)($_POST['date_of_birth'] ?? '')),
            'gender'            => trim((string)($_POST['gender'] ?? '')),
            'address'           => trim((string)($_POST['address'] ?? '')),
            'registration_date' => trim((string)($_POST['registration_date'] ?? '')),
            'course_ids'        => $_POST['course_ids'] ?? [],
            'course_reg_no'     => $_POST['course_reg_no'] ?? [],
            'course_enr_no'     => $_POST['course_enr_no'] ?? [],
            'remove_photo'      => ((string)($_POST['remove_profile_photo'] ?? '0')) === '1',
        ];

        $photoFile = null;
        $upRes = uploadProtectedPhoto('profile_photo', 'students', 2097152);
        if (empty($upRes['success'])) {
            $error = (string)$upRes['error'];
        } else {
            $photoFile = $upRes['filename'];
        }

        if ($error === '') {
            $result = updateStudent($id, $data, $photoFile);
            if (!empty($result['success'])) {
                $_SESSION['admin_stu_edit_flash'] = [
                    'student_id'      => (string)($student['student_id'] ?? ''),
                    'full_name'       => $data['full_name'],
                    'registration_no' => $data['registration_no'],
                    'enrollment_no'   => $data['enrollment_no'],
                ];
                header('Location: edit.php?id=' . $id, true, 303);
                exit;
            }
            if ($photoFile !== null) {
                safeUnlinkUpload('students', $photoFile);
            }
            $error = (string)($result['message'] ?? 'Unable to update student.');
        } elseif ($photoFile !== null) {
            safeUnlinkUpload('students', $photoFile);
        }
    }
}

$formData      = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $student;
$formCourseIds = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_map('intval', (array)($_POST['course_ids'] ?? []))
    : $enrolledIds;
$stuPhotoUrl   = !empty($student['profile_photo']) ? resolveUploadUrl('students', (string)$student['profile_photo']) : '';
$courseCertMap = [];
foreach ($courseCertStatus as $cs) {
    $courseCertMap[(int)$cs['course_id']] = $cs;
}

$formId = 'admin-edit-student-form';
$wizardSteps = [
    ['num' => 1, 'title' => 'Personal Details', 'short' => 'Personal'],
    ['num' => 2, 'title' => 'Contact & Address', 'short' => 'Contact'],
    ['num' => 3, 'title' => 'IDs & Courses', 'short' => 'Courses'],
    ['num' => 4, 'title' => 'Review & Save', 'short' => 'Review'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Edit Student — <?= e((string)($student['full_name'] ?? 'Student')) ?></title>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Edit Student',
            'back_url'    => adminUrl('students/index.php'),
            'show_search' => false,
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Edit Student',
            'description' => 'Update student profile, photograph, contact details, and course enrollments.',
            'icon'        => 'fa-solid fa-user-pen',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Students', 'url' => adminUrl('students/index.php')],
                ['label' => (string)($student['full_name'] ?? 'Edit Student')],
            ],
            'actions'     => '<a href="view.php?id=' . $id . '" class="btn btn-outline"><i class="fas fa-eye"></i><span>View Student</span></a>'
                           . '<a href="index.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to List</span></a>',
        ]) ?>

        <div class="glass-card" style="padding:1.25rem;">
            <div class="acesd-reg-form-wrap">
                <?= renderRegistrationProgressBar([
                    'form_id'       => $formId,
                    'label'         => 'Form Completion',
                    'complete_text' => 'All required information completed.',
                    'sticky'        => true,
                ]) ?>

                <?= renderWizardStepper($wizardSteps, $formId, 1) ?>

                <?php if ($error !== ''): ?>
                    <div class="acesd-form-alert" role="alert">
                        <i class="fas fa-exclamation-circle mt-0.5"></i>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form
                    id="<?= $formId ?>"
                    method="POST"
                    enctype="multipart/form-data"
                    class="acesd-reg-form"
                    data-reg-form
                    data-wizard-mode="edit"
                    data-no-loading-guard="1"
                    novalidate
                >
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                    <input type="hidden" name="update_student" value="1" />

                    <!-- STEP 1: Personal Details (Student Photograph + Personal Info) -->
                    <div class="acesd-wizard-step is-current" data-wizard-step="1" data-step-title="Personal Details">
                        <section class="acesd-form-section acesd-form-section--combined" aria-labelledby="edit-stu-personal-h">
                            <div class="acesd-section-head">
                                <div class="acesd-section-title-group">
                                    <span class="acesd-section-icon" aria-hidden="true"><i class="fas fa-user"></i></span>
                                    <h2 id="edit-stu-personal-h" class="acesd-section-title">Step 1 — Personal Details</h2>
                                </div>
                                <span class="acesd-section-req-note">Fields marked <span class="acesd-req-star">*</span> are required</span>
                            </div>

                            <div class="acesd-step1-photo-block">
                                <?= renderPhotoUploadComponent([
                                    'input_name'      => 'profile_photo',
                                    'id_prefix'       => 'edit_stu_photo',
                                    'label'           => 'Student Photograph',
                                    'sub_label'       => 'Existing photograph is preserved unless you take a new photo, choose a new image, or remove it.',
                                    'existing_url'    => $stuPhotoUrl,
                                    'is_owner'        => false,
                                    'reselect_notice' => ($error !== ''),
                                ]) ?>
                            </div>

                            <div class="acesd-step1-divider">
                                <span class="acesd-step1-divider__label">Basic Personal Information</span>
                            </div>

                            <div class="acesd-form-grid acesd-form-grid--3">
                                <div class="acesd-field">
                                    <label for="edit_stu_full_name" class="acesd-label">Full Name <span class="acesd-req-star">*</span></label>
                                    <input id="edit_stu_full_name" type="text" name="full_name" required maxlength="255" value="<?= e((string)($formData['full_name'] ?? '')) ?>" class="acesd-input" />
                                </div>
                                <div class="acesd-field">
                                    <label for="edit_stu_dob" class="acesd-label">Date of Birth <span class="acesd-opt-tag">(Optional)</span></label>
                                    <input id="edit_stu_dob" type="date" name="date_of_birth" max="<?= e(date('Y-m-d')) ?>" value="<?= e((string)($formData['date_of_birth'] ?? '')) ?>" class="acesd-input" />
                                </div>
                                <div class="acesd-field">
                                    <label for="edit_stu_gender" class="acesd-label">Gender <span class="acesd-opt-tag">(Optional)</span></label>
                                    <select id="edit_stu_gender" name="gender" class="acesd-input">
                                        <option value="">Select gender</option>
                                        <option value="Male" <?= ($formData['gender'] ?? '') === 'Male' ? 'selected' : '' ?>>Male</option>
                                        <option value="Female" <?= ($formData['gender'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
                                        <option value="Other" <?= ($formData['gender'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
                                    </select>
                                </div>
                            </div>

                            <p class="acesd-step-error" data-step-error role="alert"></p>

                            <div class="acesd-wizard-nav">
                                <a href="index.php" class="acesd-btn-secondary">Cancel</a>
                                <button type="button" class="acesd-btn-submit" data-wizard-next>
                                    <span>Next: Contact &amp; Address</span>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                                </button>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 2: Contact & Address -->
                    <div class="acesd-wizard-step" data-wizard-step="2" data-step-title="Contact & Address">
                        <section class="acesd-form-section" aria-labelledby="edit-stu-contact-h">
                            <div class="acesd-section-head">
                                <div class="acesd-section-title-group">
                                    <span class="acesd-section-icon" aria-hidden="true"><i class="fas fa-phone"></i></span>
                                    <h2 id="edit-stu-contact-h" class="acesd-section-title">Step 2 — Contact &amp; Address</h2>
                                </div>
                            </div>

                            <div class="acesd-form-grid acesd-form-grid--2">
                                <div class="acesd-field">
                                    <label for="edit_stu_mobile" class="acesd-label">Mobile Number <span class="acesd-req-star">*</span></label>
                                    <input id="edit_stu_mobile" type="tel" name="mobile" inputmode="numeric" required maxlength="15" value="<?= e((string)($formData['mobile'] ?? '')) ?>" class="acesd-input" />
                                    <p class="acesd-field-hint">Multiple students (e.g. siblings) may share a parent or guardian’s mobile number.</p>
                                </div>
                                <div class="acesd-field">
                                    <label for="edit_stu_email" class="acesd-label">Email Address <span class="acesd-req-star">*</span></label>
                                    <input id="edit_stu_email" type="email" name="email" inputmode="email" required maxlength="191" value="<?= e((string)($formData['email'] ?? '')) ?>" class="acesd-input" />
                                    <p class="acesd-field-hint">Multiple students (e.g. siblings) may share a parent or guardian’s email address.</p>
                                </div>
                                <div class="acesd-field acesd-col-span-full">
                                    <label for="edit_stu_address" class="acesd-label">Complete Address <span class="acesd-opt-tag">(Optional)</span></label>
                                    <textarea id="edit_stu_address" name="address" rows="2" class="acesd-input" placeholder="Full residential address"><?= e((string)($formData['address'] ?? '')) ?></textarea>
                                </div>
                            </div>

                            <p class="acesd-step-error" data-step-error role="alert"></p>

                            <div class="acesd-wizard-nav">
                                <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                    <span>Previous</span>
                                </button>
                                <button type="button" class="acesd-btn-submit" data-wizard-next>
                                    <span>Next: IDs &amp; Courses</span>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                                </button>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 3: Administrative Identifiers & Course Enrollments -->
                    <div class="acesd-wizard-step" data-wizard-step="3" data-step-title="IDs & Courses">
                        <section class="acesd-form-section" aria-labelledby="edit-stu-id-h">
                            <div class="acesd-section-head">
                                <div class="acesd-section-title-group">
                                    <span class="acesd-section-icon" aria-hidden="true"><i class="fas fa-id-card"></i></span>
                                    <h2 id="edit-stu-id-h" class="acesd-section-title">Step 3 — Student Identifiers &amp; Courses</h2>
                                </div>
                            </div>

                            <div class="acesd-form-grid acesd-form-grid--2">
                                <div class="acesd-field">
                                    <label for="edit_stu_id" class="acesd-label">Student ID</label>
                                    <input id="edit_stu_id" type="text" value="<?= e((string)($student['student_id'] ?? '')) ?>" readonly class="acesd-input font-mono font-semibold" />
                                </div>
                                <div class="acesd-field">
                                    <label for="edit_stu_reg_date" class="acesd-label">Registration Date <span class="acesd-opt-tag">(Optional)</span></label>
                                    <input id="edit_stu_reg_date" type="date" name="registration_date" value="<?= e((string)($formData['registration_date'] ?? '')) ?>" class="acesd-input" />
                                </div>
                                <div class="acesd-field">
                                    <label for="edit_stu_reg_no" class="acesd-label">Registration No. <span class="acesd-opt-tag">(Optional)</span></label>
                                    <input id="edit_stu_reg_no" type="text" name="registration_no" placeholder="e.g. ACE/2026/1" value="<?= e((string)($formData['registration_no'] ?? '')) ?>" class="acesd-input font-mono" />
                                </div>
                                <div class="acesd-field">
                                    <label for="edit_stu_enr_no" class="acesd-label">Enrollment No. <span class="acesd-opt-tag">(Optional)</span></label>
                                    <input id="edit_stu_enr_no" type="text" name="enrollment_no" placeholder="e.g. ACE/2026/PY/1" value="<?= e((string)($formData['enrollment_no'] ?? '')) ?>" class="acesd-input font-mono" />
                                </div>
                            </div>

                            <div class="mt-5 pt-5 border-t border-slate-200/80">
                                <h3 class="text-sm font-bold text-[#0B1F3A] mb-3"><i class="fas fa-book-open mr-1.5 text-[#1C5973]"></i>Course Enrollments</h3>

                                <?php if (!empty($certifiedCourseIds)): ?>
                                    <div class="mb-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-800">
                                        <i class="fas fa-lock mr-1.5"></i>
                                        <strong>Note:</strong> Courses with active certificates cannot be removed.
                                    </div>
                                <?php endif; ?>

                                <?php if (empty($courses)): ?>
                                    <p class="text-xs text-slate-500 m-0">No courses available.</p>
                                <?php else: ?>
                                    <div class="acesd-form-grid acesd-form-grid--2">
                                        <?php foreach ($courses as $course):
                                            $cid         = (int)$course['id'];
                                            $isCertified = in_array($cid, $certifiedCourseIds, true);
                                            $isEnrolled  = in_array($cid, $formCourseIds, true);
                                            $cData       = $courseCertMap[$cid] ?? null;
                                            $cReg        = (string)($cData['registration_no'] ?? ($student['registration_no'] ?? ''));
                                            $cEnr        = (string)($cData['enrollment_no'] ?? ($student['enrollment_no'] ?? ''));
                                        ?>
                                            <div class="rounded-xl border <?= $isCertified ? 'border-emerald-200 bg-emerald-50/50' : 'border-slate-200 bg-white' ?> p-3.5">
                                                <label class="flex cursor-pointer items-center gap-2.5">
                                                    <input
                                                        type="checkbox"
                                                        name="course_ids[]"
                                                        value="<?= $cid ?>"
                                                        class="size-4 accent-[#0B1F3A] js-course-toggle"
                                                        data-course-target="c-inputs-<?= $cid ?>"
                                                        data-course-name="<?= e((string)($course['name'] ?? $course['title'] ?? '')) ?>"
                                                        <?= $isEnrolled ? 'checked' : '' ?>
                                                        <?= $isCertified ? 'disabled checked' : '' ?>
                                                    />
                                                    <?php if ($isCertified): ?>
                                                        <input type="hidden" name="course_ids[]" value="<?= $cid ?>" />
                                                    <?php endif; ?>
                                                    <span class="min-w-0 flex-1 text-sm font-bold text-[#0B1F3A]"><?= e((string)($course['name'] ?? $course['title'] ?? '')) ?></span>
                                                    <?php if ($isCertified): ?>
                                                        <span class="shrink-0 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                                                            <i class="fas fa-certificate mr-1"></i>Certified
                                                        </span>
                                                    <?php endif; ?>
                                                </label>

                                                <div id="c-inputs-<?= $cid ?>" class="<?= $isEnrolled ? '' : 'hidden ' ?>mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2.5 border-t border-dashed <?= $isCertified ? 'border-emerald-200' : 'border-slate-200' ?> pt-3">
                                                    <div>
                                                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Course Reg No.</label>
                                                        <input type="text" name="course_reg_no[<?= $cid ?>]" value="<?= e($cReg) ?>" placeholder="e.g. ACE/2026/1" class="acesd-input font-mono" style="min-height:40px;font-size:0.82rem;" />
                                                    </div>
                                                    <div>
                                                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Course Enroll No.</label>
                                                        <input type="text" name="course_enr_no[<?= $cid ?>]" value="<?= e($cEnr) ?>" placeholder="e.g. ACE/2026/PY/1" class="acesd-input font-mono" style="min-height:40px;font-size:0.82rem;" />
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <p class="acesd-step-error" data-step-error role="alert"></p>

                            <div class="acesd-wizard-nav">
                                <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                    <span>Previous</span>
                                </button>
                                <button type="button" class="acesd-btn-submit" data-wizard-next>
                                    <span>Next: Review &amp; Save</span>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                                </button>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 4: Review & Save -->
                    <div class="acesd-wizard-step" data-wizard-step="4" data-step-title="Review & Save">
                        <section class="acesd-form-section acesd-form-section--submit" aria-labelledby="edit-stu-review-h">
                            <div class="acesd-section-head">
                                <div class="acesd-section-title-group">
                                    <span class="acesd-section-icon" aria-hidden="true"><i class="fas fa-check-double"></i></span>
                                    <h2 id="edit-stu-review-h" class="acesd-section-title">Step 4 — Review &amp; Save Changes</h2>
                                </div>
                            </div>

                            <div class="acesd-review-stack" data-review-summary>
                                <div class="acesd-review-card">
                                    <div class="acesd-review-card__head">
                                        <h3>Personal Details</h3>
                                        <button type="button" class="acesd-review-edit" data-wizard-goto="1">Edit</button>
                                    </div>
                                    <div class="acesd-review-photo-row border-b border-slate-100">
                                        <img class="acesd-review-photo hidden" data-rev-photo-img alt="Student photograph preview" />
                                        <span class="acesd-review-photo-empty" data-rev-photo-empty><i class="fas fa-user"></i></span>
                                        <span class="text-sm font-medium text-slate-600" data-rev-photo-label>No photograph</span>
                                    </div>
                                    <dl class="acesd-review-grid">
                                        <div><dt>Full Name</dt><dd data-rev-field="full_name">—</dd></div>
                                        <div><dt>Date of Birth</dt><dd data-rev-field="date_of_birth">—</dd></div>
                                        <div><dt>Gender</dt><dd data-rev-field="gender">—</dd></div>
                                    </dl>
                                </div>

                                <div class="acesd-review-card">
                                    <div class="acesd-review-card__head">
                                        <h3>Contact &amp; Address</h3>
                                        <button type="button" class="acesd-review-edit" data-wizard-goto="2">Edit</button>
                                    </div>
                                    <dl class="acesd-review-grid">
                                        <div><dt>Mobile Number</dt><dd data-rev-field="mobile">—</dd></div>
                                        <div><dt>Email Address</dt><dd data-rev-field="email">—</dd></div>
                                        <div class="is-wide"><dt>Complete Address</dt><dd data-rev-field="address">—</dd></div>
                                    </dl>
                                </div>

                                <div class="acesd-review-card">
                                    <div class="acesd-review-card__head">
                                        <h3>Identifiers &amp; Courses</h3>
                                        <button type="button" class="acesd-review-edit" data-wizard-goto="3">Edit</button>
                                    </div>
                                    <dl class="acesd-review-grid">
                                        <div><dt>Student ID</dt><dd><?= e((string)($student['student_id'] ?? '—')) ?></dd></div>
                                        <div><dt>Registration No.</dt><dd data-rev-field="registration_no">—</dd></div>
                                        <div><dt>Enrollment No.</dt><dd data-rev-field="enrollment_no">—</dd></div>
                                        <div class="is-wide"><dt>Selected Courses</dt><dd id="rev-edit-courses-list">—</dd></div>
                                    </dl>
                                </div>
                            </div>

                            <div class="acesd-wizard-nav">
                                <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                    <span>Previous</span>
                                </button>
                                <div class="flex flex-wrap items-center gap-2.5 w-full sm:w-auto justify-end">
                                    <a href="index.php" class="acesd-btn-secondary">Cancel</a>
                                    <button type="submit" class="acesd-btn-submit js-reg-submit" data-loading-text="Saving...">
                                        <span>Save Changes</span>
                                    </button>
                                </div>
                            </div>
                        </section>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?= renderRegistrationSuccessModal([
        'id'          => 'admin-stu-edit-modal',
        'open'        => is_array($updateResult),
        'kicker'      => 'Changes Saved',
        'title'       => 'Student Updated Successfully!',
        'message'     => $updateResult
            ? ('The profile for ' . (string)$updateResult['full_name'] . ' has been updated.')
            : '',
        'ref_label'   => 'Student ID',
        'ref_value'   => (string)($updateResult['student_id'] ?? ''),
        'photo_url'   => $stuPhotoUrl,
        'status_text' => 'Updated',
        'status_tone' => 'green',
        'details'     => $updateResult ? [
            ['label' => 'Student Name', 'value' => (string)($updateResult['full_name'] ?? '')],
            ['label' => 'Registration No.', 'value' => (string)($updateResult['registration_no'] ?? ''), 'mono' => true],
            ['label' => 'Enrollment No.', 'value' => (string)($updateResult['enrollment_no'] ?? ''), 'mono' => true, 'wide' => true],
        ] : [],
        'actions'     => [
            ['label' => 'Back to List', 'url' => adminUrl('students/index.php'), 'variant' => 'secondary'],
            ['label' => 'Keep Editing', 'variant' => 'secondary', 'close' => true],
            ['label' => 'View Student', 'url' => adminUrl('students/view.php?id=' . $id), 'variant' => 'primary'],
        ],
    ]) ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>
<script>
(function () {
  function syncEditCoursesSummary() {
    var out = document.getElementById('rev-edit-courses-list');
    if (!out) return;
    var names = [];
    document.querySelectorAll('.js-course-toggle:checked').forEach(function (chk) {
      var n = chk.getAttribute('data-course-name');
      if (n) names.push(n);
    });
    out.textContent = names.length ? names.join(', ') : 'None selected';
  }
  document.querySelectorAll('.js-course-toggle').forEach(function (chk) {
    chk.addEventListener('change', function () {
      var target = document.getElementById(chk.getAttribute('data-course-target'));
      if (target) target.classList.toggle('hidden', !chk.checked);
      syncEditCoursesSummary();
    });
  });
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-wizard-next], [data-step-jump]')) syncEditCoursesSummary();
  });
  syncEditCoursesSummary();
})();
</script>
</body>
</html>
