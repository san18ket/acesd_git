<?php
$requiredPermission = 'lms_content_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$courses = getAllCourses();
$selectedCourseId = (int)($_GET['course_id'] ?? $_POST['course_id'] ?? ($courses[0]['id'] ?? 0));
$selectedCourse   = $selectedCourseId > 0 ? getCourseById($selectedCourseId) : null;
if (!$selectedCourse && !empty($courses)) {
    $selectedCourse   = $courses[0];
    $selectedCourseId = (int)$selectedCourse['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('lms_error', 'Invalid CSRF security token.');
        redirect('index.php?course_id=' . $selectedCourseId);
    }

    $action  = trim((string)($_POST['action'] ?? ''));
    $adminId = (int)($_SESSION['admin_id'] ?? 0);

    if ($action === 'create_module') {
        $res = createCourseModule($selectedCourseId, $_POST, $adminId);
        flashSet($res['success'] ? 'lms_success' : 'lms_error', (string)$res['message']);
    } elseif ($action === 'update_module') {
        $mid = (int)($_POST['module_id'] ?? 0);
        $res = updateCourseModule($mid, $_POST, $adminId);
        flashSet($res['success'] ? 'lms_success' : 'lms_error', (string)$res['message']);
    } elseif ($action === 'create_lesson') {
        $mid = (int)($_POST['module_id'] ?? 0);
        $res = createCourseLesson($mid, $_POST, $adminId);
        flashSet($res['success'] ? 'lms_success' : 'lms_error', (string)$res['message']);
    } elseif ($action === 'update_lesson') {
        $lid = (int)($_POST['lesson_id'] ?? 0);
        $res = updateCourseLesson($lid, $_POST, $adminId);
        flashSet($res['success'] ? 'lms_success' : 'lms_error', (string)$res['message']);
    } elseif ($action === 'add_resource') {
        $lid  = (int)($_POST['lesson_id'] ?? 0);
        $file = $_FILES['resource_file'] ?? null;
        $res  = addCourseLessonResource($lid, $_POST, is_array($file) ? $file : null, $adminId);
        flashSet($res['success'] ? 'lms_success' : 'lms_error', (string)$res['message']);
    } elseif ($action === 'archive_resource') {
        $rid = (int)($_POST['resource_id'] ?? 0);
        $res = archiveCourseResource($rid, $adminId);
        flashSet($res['success'] ? 'lms_success' : 'lms_error', (string)$res['message']);
    }

    redirect('index.php?course_id=' . $selectedCourseId);
}

$outline      = $selectedCourse ? getCourseOutlineTree($selectedCourseId, false) : [];
$flashSuccess = flashGet('lms_success');
$flashError   = flashGet('lms_error');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?php
    $ccActions = '<form method="GET" class="inline-flex items-center"><select name="course_id" class="form-select form-select-sm" onchange="this.form.submit()">';
    if (empty($courses)) {
        $ccActions .= '<option value="0">No courses created yet</option>';
    } else {
        foreach ($courses as $c) {
            $ccActions .= '<option value="' . (int)$c['id'] . '"' . ((int)$c['id'] === $selectedCourseId ? ' selected' : '') . '>' . e($c['course_code']) . ' — ' . e($c['title']) . '</option>';
        }
    }
    $ccActions .= '</select></form><a href="' . e(adminUrl('courses/index.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>All Courses</span></a>';
    echo renderListingPageHeader([
        'title'       => 'LMS Course Content Builder',
        'description' => 'Organize course modules, video/text lessons, and downloadable student study resources.',
        'icon'        => 'fas fa-cubes',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Courses', 'url' => adminUrl('courses/index.php')],
            ['label' => 'LMS Content'],
        ],
        'actions'     => $ccActions,
    ]);
    echo renderListingMobileHeader([
        'title'       => 'LMS Content',
        'back_url'    => adminUrl('courses/index.php'),
        'show_search' => false,
    ]);
    ?>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl" role="alert">
            <i class="fas fa-check-circle mr-1"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible rounded-2xl" role="alert">
            <i class="fas fa-exclamation-circle mr-1"></i> <?= e($flashError) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (!$selectedCourse): ?>
        <div class="glass-card text-center py-12 text-slate-500">
            Create at least one course before building modules, lessons, and protected resources.
        </div>
    <?php else: ?>
        <div class="glass-card mb-6">
            <div class="flex justify-between items-center flex-wrap gap-2 mb-3">
                <h6 class="font-bold text-sm text-[#082038] mb-0">
                    <i class="fas fa-folder-plus mr-2 text-[#0284c7]"></i> Add New Module to <?= e($selectedCourse['title']) ?>
                </h6>
                <span class="text-xs text-slate-500">Private files stored outside public root in <code>PRIVATE_RESOURCES_PATH</code></span>
            </div>
            <form method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                <?= csrfField() ?>
                <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>" />
                <input type="hidden" name="action" value="create_module" />
                <div class="md:col-span-4">
                    <label class="form-label">Module Title <span class="text-red-600">*</span></label>
                    <input type="text" name="title" class="form-control" required maxlength="255" placeholder="e.g. Module 1: Core Foundations" />
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">Short Description</label>
                    <input type="text" name="description" class="form-control" placeholder="Optional module summary" />
                </div>
                <div class="md:col-span-1">
                    <label class="form-label">Order</label>
                    <input type="number" name="sort_order" class="form-control" value="<?= count($outline) + 1 ?>" min="1" />
                </div>
                <div class="md:col-span-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="published">Published</option>
                        <option value="draft">Draft</option>
                    </select>
                </div>
                <div class="md:col-span-1">
                    <button type="submit" class="btn-primary-grad w-full justify-center"><i class="fas fa-plus"></i></button>
                </div>
            </form>
        </div>

        <?php if (empty($outline)): ?>
            <div class="glass-card text-center py-10 text-slate-400">
                <i class="fas fa-layer-group text-3xl mb-2 block"></i>
                No modules yet for this course. Use the form above to add the first module.
            </div>
        <?php else: ?>
            <div class="space-y-5">
                <?php foreach ($outline as $mod): ?>
                    <?php
                    $mid = (int)$mod['id'];
                    $mStatus = (string)$mod['status'];
                    $mBadge = match ($mStatus) {
                        'published' => 'bg-emerald-100 text-emerald-700',
                        'archived' => 'bg-slate-200 text-slate-600',
                        default => 'bg-amber-100 text-amber-800',
                    };
                    ?>
                    <div class="glass-card">
                        <div class="flex justify-between items-start flex-wrap gap-3 pb-3 border-b border-slate-100">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="badge bg-slate-100 text-slate-700">#<?= (int)$mod['sort_order'] ?></span>
                                    <h5 class="font-extrabold text-[#082038] text-base mb-0"><?= e($mod['title']) ?></h5>
                                    <span class="badge <?= $mBadge ?>"><?= e($mStatus) ?></span>
                                </div>
                                <?php if (!empty($mod['description'])): ?>
                                    <p class="text-xs text-slate-500 mt-1 mb-0"><?= e($mod['description']) ?></p>
                                <?php endif; ?>
                            </div>
                            <details class="text-xs">
                                <summary class="cursor-pointer font-bold text-[#0284c7]">Edit Module Settings</summary>
                                <form method="POST" class="mt-2 p-3 rounded-xl bg-slate-50 border border-slate-200 grid grid-cols-1 md:grid-cols-12 gap-2 items-end w-full md:min-w-[300px]">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>" />
                                    <input type="hidden" name="action" value="update_module" />
                                    <input type="hidden" name="module_id" value="<?= $mid ?>" />
                                    <div class="md:col-span-5">
                                        <label class="form-label">Title</label>
                                        <input type="text" name="title" class="form-control" required value="<?= e($mod['title']) ?>" />
                                    </div>
                                    <div class="md:col-span-3">
                                        <label class="form-label">Description</label>
                                        <input type="text" name="description" class="form-control" value="<?= e($mod['description'] ?? '') ?>" />
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="form-label">Order</label>
                                        <input type="number" name="sort_order" class="form-control" min="1" value="<?= (int)$mod['sort_order'] ?>" />
                                    </div>
                                    <div class="md:col-span-2 flex gap-1">
                                        <select name="status" class="form-select">
                                            <option value="published" <?= $mStatus === 'published' ? 'selected' : '' ?>>Published</option>
                                            <option value="draft" <?= $mStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                                            <option value="archived" <?= $mStatus === 'archived' ? 'selected' : '' ?>>Archived</option>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-primary-grad">Save</button>
                                    </div>
                                </form>
                            </details>
                        </div>

                        <!-- Lessons inside this module -->
                        <div class="mt-4 space-y-3">
                            <?php foreach ($mod['lessons'] as $lesson): ?>
                                <?php
                                $lid = (int)$lesson['id'];
                                $lStatus = (string)$lesson['status'];
                                $lBadge = match ($lStatus) {
                                    'published' => 'bg-emerald-100 text-emerald-700',
                                    'archived' => 'bg-slate-200 text-slate-600',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                                ?>
                                <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60">
                                    <div class="flex justify-between items-start flex-wrap gap-2">
                                        <div>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="text-xs font-mono font-bold text-slate-500">L<?= (int)$lesson['sort_order'] ?></span>
                                                <strong class="text-sm text-[#082038]"><?= e($lesson['title']) ?></strong>
                                                <span class="badge bg-sky-100 text-sky-800"><?= e($lesson['content_type']) ?></span>
                                                <span class="badge <?= $lBadge ?>"><?= e($lStatus) ?></span>
                                                <?php if ((int)$lesson['is_required'] === 1): ?>
                                                    <span class="badge bg-slate-100 text-slate-600">Required</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($lesson['summary'])): ?>
                                                <div class="text-xs text-slate-600 mt-1"><?= e($lesson['summary']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <details class="text-xs">
                                            <summary class="cursor-pointer font-semibold text-[#0284c7]">Edit Lesson</summary>
                                            <form method="POST" class="mt-2 p-3 rounded-xl bg-white border border-slate-200 grid grid-cols-1 md:grid-cols-12 gap-2">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>" />
                                                <input type="hidden" name="action" value="update_lesson" />
                                                <input type="hidden" name="lesson_id" value="<?= $lid ?>" />
                                                <div class="md:col-span-5">
                                                    <label class="form-label">Lesson Title</label>
                                                    <input type="text" name="title" class="form-control" required value="<?= e($lesson['title']) ?>" />
                                                </div>
                                                <div class="md:col-span-3">
                                                    <label class="form-label">Type</label>
                                                    <select name="content_type" class="form-select">
                                                        <?php foreach (VALID_LESSON_TYPES as $lt): ?>
                                                            <option value="<?= e($lt) ?>" <?= $lesson['content_type'] === $lt ? 'selected' : '' ?>><?= e($lt) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="md:col-span-2">
                                                    <label class="form-label">Order</label>
                                                    <input type="number" name="sort_order" class="form-control" min="1" value="<?= (int)$lesson['sort_order'] ?>" />
                                                </div>
                                                <div class="md:col-span-2">
                                                    <label class="form-label">Status</label>
                                                    <select name="status" class="form-select">
                                                        <option value="published" <?= $lStatus === 'published' ? 'selected' : '' ?>>Published</option>
                                                        <option value="draft" <?= $lStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                                                        <option value="archived" <?= $lStatus === 'archived' ? 'selected' : '' ?>>Archived</option>
                                                    </select>
                                                </div>
                                                <div class="md:col-span-6">
                                                    <label class="form-label">Summary</label>
                                                    <input type="text" name="summary" class="form-control" value="<?= e($lesson['summary'] ?? '') ?>" />
                                                </div>
                                                <div class="md:col-span-3">
                                                    <label class="form-label">Duration (min)</label>
                                                    <input type="number" name="duration_minutes" class="form-control" min="0" value="<?= e((string)($lesson['duration_minutes'] ?? '')) ?>" />
                                                </div>
                                                <div class="md:col-span-3">
                                                    <label class="form-label">Required for Completion?</label>
                                                    <select name="is_required" class="form-select">
                                                        <option value="1" <?= (int)$lesson['is_required'] === 1 ? 'selected' : '' ?>>Yes (Required)</option>
                                                        <option value="0" <?= (int)$lesson['is_required'] === 0 ? 'selected' : '' ?>>Optional</option>
                                                    </select>
                                                </div>
                                                <div class="md:col-span-10">
                                                    <label class="form-label">Lesson Notes / Content</label>
                                                    <textarea name="lesson_body" class="form-control" rows="2"><?= e($lesson['lesson_body'] ?? '') ?></textarea>
                                                </div>
                                                <div class="md:col-span-2 flex items-end">
                                                    <button type="submit" class="btn-primary-grad w-full justify-center">Update</button>
                                                </div>
                                            </form>
                                        </details>
                                    </div>

                                    <!-- Resources for this lesson -->
                                    <div class="mt-2 pl-4 border-l-2 border-slate-200 space-y-1.5">
                                        <?php foreach ($lesson['resources'] as $res): ?>
                                            <?php $rActive = ($res['status'] === 'active'); ?>
                                            <div class="flex justify-between items-center text-xs bg-white px-2.5 py-1.5 rounded-lg border border-slate-200/80">
                                                <div>
                                                    <i class="fas fa-paperclip text-slate-400 mr-1"></i>
                                                    <span class="font-semibold <?= $rActive ? 'text-slate-700' : 'line-through text-slate-400' ?>"><?= e($res['title']) ?></span>
                                                    <span class="badge bg-slate-100 text-slate-600 ml-1"><?= e($res['resource_type']) ?></span>
                                                    <?php if (!empty($res['original_filename'])): ?>
                                                        <span class="text-slate-400 ml-1">(<?= e($res['original_filename']) ?>)</span>
                                                    <?php elseif (!empty($res['external_url'])): ?>
                                                        <span class="text-sky-600 ml-1">(External URL)</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($rActive): ?>
                                                    <form method="POST" class="inline">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>" />
                                                        <input type="hidden" name="action" value="archive_resource" />
                                                        <input type="hidden" name="resource_id" value="<?= (int)$res['id'] ?>" />
                                                        <button type="submit" class="text-red-600 hover:underline font-semibold">Archive</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-slate-400 italic">Archived</span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>

                                        <details class="text-xs pt-1">
                                            <summary class="cursor-pointer font-semibold text-emerald-700">+ Attach Resource (Private File / Link)</summary>
                                            <form method="POST" enctype="multipart/form-data" class="mt-2 p-2.5 bg-white rounded-xl border border-slate-200 grid grid-cols-1 md:grid-cols-12 gap-2 items-end">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>" />
                                                <input type="hidden" name="action" value="add_resource" />
                                                <input type="hidden" name="lesson_id" value="<?= $lid ?>" />
                                                <div class="md:col-span-3">
                                                    <label class="form-label">Resource Title</label>
                                                    <input type="text" name="title" class="form-control" required placeholder="e.g. Lecture PDF Notes" />
                                                </div>
                                                <div class="md:col-span-2">
                                                    <label class="form-label">Type</label>
                                                    <select name="resource_type" class="form-select">
                                                        <?php foreach (VALID_RESOURCE_TYPES as $rt): ?>
                                                            <option value="<?= e($rt) ?>"><?= e($rt) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="md:col-span-3">
                                                    <label class="form-label">File Upload (Max 50 MB)</label>
                                                    <input type="file" name="resource_file" class="form-control" />
                                                </div>
                                                <div class="md:col-span-3">
                                                    <label class="form-label">Or External HTTPS URL</label>
                                                    <input type="url" name="external_url" class="form-control" placeholder="https://..." />
                                                </div>
                                                <div class="md:col-span-1">
                                                    <button type="submit" class="btn btn-sm btn-primary-grad w-full">Add</button>
                                                </div>
                                            </form>
                                        </details>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <!-- Quick Add Lesson form inside this module -->
                            <details class="pt-1 text-xs">
                                <summary class="cursor-pointer font-bold text-[#0284c7]"><i class="fas fa-plus-circle mr-1"></i> Add Lesson to <?= e($mod['title']) ?></summary>
                                <form method="POST" class="mt-2 p-3 rounded-xl bg-slate-50 border border-slate-200 grid grid-cols-1 md:grid-cols-12 gap-2 items-end">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>" />
                                    <input type="hidden" name="action" value="create_lesson" />
                                    <input type="hidden" name="module_id" value="<?= $mid ?>" />
                                    <div class="md:col-span-4">
                                        <label class="form-label">Lesson Title <span class="text-red-600">*</span></label>
                                        <input type="text" name="title" class="form-control" required placeholder="e.g. Getting Started" />
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="form-label">Type</label>
                                        <select name="content_type" class="form-select">
                                            <?php foreach (VALID_LESSON_TYPES as $lt): ?>
                                                <option value="<?= e($lt) ?>"><?= e($lt) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="md:col-span-3">
                                        <label class="form-label">Summary</label>
                                        <input type="text" name="summary" class="form-control" placeholder="Brief overview" />
                                    </div>
                                    <div class="md:col-span-1">
                                        <label class="form-label">Order</label>
                                        <input type="number" name="sort_order" class="form-control" value="<?= count($mod['lessons']) + 1 ?>" min="1" />
                                    </div>
                                    <div class="md:col-span-2">
                                        <button type="submit" class="btn-primary-grad w-full justify-center">Create Lesson</button>
                                    </div>
                                </form>
                            </details>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
