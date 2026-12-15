<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if (!isset($form) || !is_array($form)) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isEdit             = !empty($isEdit);
$courseId           = (int)($id ?? 0);
$currentThumbUrl    = (string)($currentThumbUrl ?? '');
$existingLmsModules = (array)($existingLmsModules ?? []);
$submittedLmsMods   = (array)($form['lms_modules'] ?? []);
$submittedRoadmap   = (array)($form['roadmap'] ?? []);
$allCategories      = function_exists('getCourseCategories') ? getCourseCategories(false) : [];
$pageHeading        = $isEdit ? ('Edit Course: ' . e((string)($course['title'] ?? ''))) : 'Add New Course';
$submitLabel        = $isEdit ? 'Save Changes' : 'Create Course';
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?php
    $cFormAct = $isEdit ? '<a href="view.php?id=' . $courseId . '" class="btn btn-outline"><i class="fas fa-eye"></i><span>View</span></a>' : '';
    $cFormAct .= '<a href="index.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back' . ($isEdit ? '' : ' to Courses') . '</span></a>';
    echo renderListingPageHeader([
        'title'       => $pageHeading,
        'description' => 'Configure course metadata, fees, syllabus details, and LMS visibility.',
        'icon'        => 'fas fa-book-open',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Courses', 'url' => adminUrl('courses/index.php')],
            ['label' => $pageHeading],
        ],
        'actions'     => $cFormAct,
    ]);
    echo renderListingMobileHeader([
        'title'       => $pageHeading,
        'back_url'    => adminUrl('courses/index.php'),
        'show_search' => false,
    ]);
    ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger rounded-2xl"><i class="fas fa-exclamation-circle mr-1"></i> <?= e($error) ?></div>
    <?php endif; ?>

    <div class="glass-card admin-form-card">
        <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $courseId ?>" />
            <?php endif; ?>
            <div class="space-y-6">
                <!-- 1. Course Hero & Metadata (syllabus.php Top Card) -->
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2 mb-4">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider">1. Course Hero &amp; Batch Metadata</h2>
                            <p class="text-xs text-slate-500">Populates the header badges, overview, and key metadata pills on <code>syllabus.php</code>.</p>
                        </div>
                        <span class="badge bg-slate-100 text-slate-700 border border-slate-200">Hero Card</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <div class="md:col-span-4">
                            <label class="form-label">Course Code <span class="text-red-600">*</span></label>
                            <input type="text" name="course_code" class="form-control" required maxlength="50" pattern="[A-Za-z0-9\-]{1,50}" title="Alphanumeric characters and hyphens only (max 50 characters)" value="<?= e($form['course_code']) ?>" placeholder="e.g. ACESD-CSE-101" />
                        </div>
                        <div class="md:col-span-5">
                            <label class="form-label">Course Title <span class="text-red-600">*</span></label>
                            <input type="text" name="title" class="form-control" required maxlength="200" value="<?= e($form['title']) ?>" placeholder="e.g. Data Structures & Algorithms Mastery" />
                        </div>
                        <div class="md:col-span-3">
                            <label class="form-label">Course Category</label>
                            <select name="category_id" class="form-select">
                                <option value="">Uncategorized</option>
                                <?php foreach ($allCategories as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>" <?= (string)($form['category_id'] ?? '') === (string)$cat['id'] ? 'selected' : '' ?>>
                                        <?= e((string)$cat['name']) ?><?= (int)$cat['status'] === 0 ? ' (Hidden)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="md:col-span-12">
                            <div class="flex justify-between items-center mb-1">
                                <label class="form-label !mb-0">Course Overview / Short Description (Max 500 chars) <span class="text-red-600">*</span></label>
                                <small class="text-xs text-slate-500 font-semibold" id="shortDescCounter">0 / 500</small>
                            </div>
                            <textarea name="short_description" id="shortDescInput" class="form-control" rows="2" required maxlength="500" placeholder="Shown on homepage course cards &amp; directly beneath the title on syllabus.php"><?= e($form['short_description']) ?></textarea>
                        </div>

                        <div class="md:col-span-3">
                            <label class="form-label">Duration <span class="text-red-600">*</span></label>
                            <input type="text" name="duration" class="form-control" required maxlength="100" value="<?= e($form['duration']) ?>" placeholder="e.g. 16 Weeks / 6 Months" />
                        </div>
                        <div class="md:col-span-3">
                            <label class="form-label">Eligibility</label>
                            <input type="text" name="eligibility" class="form-control" maxlength="255" value="<?= e($form['eligibility']) ?>" placeholder="e.g. B.Tech / BCA / MCA / Diploma" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="form-label">Batch Starts Date</label>
                            <input type="date" name="start_date" class="form-control" value="<?= e($form['start_date']) ?>" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="form-label">Display Order</label>
                            <input type="number" name="display_order" class="form-control" value="<?= e($form['display_order']) ?>" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="form-label">Visibility Status</label>
                            <select name="status" class="form-select">
                                <option value="1" <?= (string)$form['status'] === '1' ? 'selected' : '' ?>>Active (Visible)</option>
                                <option value="0" <?= (string)$form['status'] === '0' ? 'selected' : '' ?>>Draft / Hidden</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 2. Fee Summary Card, Thumbnail & Syllabus PDF (syllabus.php Sticky Sidebar) -->
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2 mb-4">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider">2. Fee Card, Thumbnail &amp; Syllabus PDF</h2>
                            <p class="text-xs text-slate-500">Populates the sticky summary sidebar card &amp; download button on <code>syllabus.php</code>.</p>
                        </div>
                        <span class="badge bg-slate-100 text-slate-700 border border-slate-200">Summary Sidebar</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <div class="md:col-span-4">
                            <label class="form-label">Original Fee (₹)</label>
                            <input type="number" step="0.01" min="0" name="original_price" id="origPriceInput" class="form-control" value="<?= e($form['original_price']) ?>" placeholder="e.g. 9999.00" />
                        </div>
                        <div class="md:col-span-4">
                            <label class="form-label">Discounted Fee (₹)</label>
                            <input type="number" step="0.01" min="0" name="discount_price" id="discPriceInput" class="form-control" value="<?= e($form['discount_price']) ?>" placeholder="e.g. 5999.00" />
                        </div>
                        <div class="md:col-span-4 flex items-end">
                            <div id="feePreviewBox" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                <div class="font-semibold text-slate-700">Sidebar Fee Badge Preview</div>
                                <div id="feePreviewText" class="mt-0.5 text-slate-500">Enter fees to preview savings % badge</div>
                            </div>
                        </div>

                        <div class="md:col-span-6">
                            <label class="form-label" for="courseThumbInput">Course Thumbnail (<?= $isEdit ? 'Optional &bull; Leave empty to keep existing' : 'Optional &bull; JPG/JPEG/PNG/WebP, max 2 MB' ?>)</label>
                            <div class="acesd-upload-box p-3" id="courseThumbDropZone">
                                <input type="file" name="thumbnail" id="courseThumbInput" class="form-control mb-2"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    data-existing-src="<?= e($currentThumbUrl) ?>" />
                                <div class="flex items-center gap-3 flex-wrap">
                                    <div id="courseThumbPreviewWrap" class="<?= $currentThumbUrl !== '' ? '' : 'd-none' ?>" style="<?= $currentThumbUrl !== '' ? '' : 'display:none;' ?>">
                                        <img id="courseThumbPreview" src="<?= e($currentThumbUrl) ?>" alt="Course thumbnail preview"
                                            style="width:120px;height:78px;border-radius:10px;border:1px solid #cbd5e1;object-fit:contain;background:#142630;display:block;" />
                                    </div>
                                    <div id="courseThumbPlaceholder" class="flex flex-col items-center justify-center text-slate-400<?= $currentThumbUrl !== '' ? ' d-none' : '' ?>"
                                        style="<?= $currentThumbUrl !== '' ? 'display:none!important;' : '' ?>width:120px;height:78px;border-radius:10px;border:1.5px dashed #cbd5e1;background:#fff;flex-shrink:0;">
                                        <i class="fas fa-image opacity-50 mb-1"></i>
                                        <span style="font-size:.66rem;font-weight:700;">No Image</span>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <span id="courseThumbStatus" class="acesd-preview-status <?= $currentThumbUrl !== '' ? 'acesd-preview-status--saved' : 'd-none' ?>" style="<?= $currentThumbUrl === '' ? 'display:none;' : '' ?>">
                                            <?= $currentThumbUrl !== '' ? 'Saved Thumbnail' : '' ?>
                                        </span>
                                        <div id="courseThumbMeta" class="acesd-preview-meta mt-1 d-none" style="display:none;">
                                            <div id="courseThumbName" class="acesd-preview-filename"></div>
                                            <div id="courseThumbSize" class="acesd-preview-filesize"></div>
                                        </div>
                                        <div class="text-xs text-slate-500 mt-1" id="courseThumbHint">
                                            JPG, JPEG, PNG, WebP &middot; max 2 MB<?= $isEdit && $currentThumbUrl !== '' ? ' &bull; Retained if omitted' : '' ?>
                                        </div>
                                        <div id="courseThumbActions" class="acesd-preview-actions mt-2<?= $currentThumbUrl === '' ? ' d-none' : '' ?>" style="<?= $currentThumbUrl === '' ? 'display:none;' : '' ?>">
                                            <button type="button" id="courseThumbChangeBtn" class="acesd-btn-change">
                                                <i class="fas fa-sync-alt"></i> Change
                                            </button>
                                            <button type="button" id="courseThumbRemoveBtn" class="acesd-btn-remove d-none" style="display:none;">
                                                <i class="fas fa-times"></i> Remove
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div id="courseThumbErr" class="acesd-preview-error d-none" style="display:none;" role="alert"></div>
                            </div>
                        </div>

                        <div class="md:col-span-6">
                            <label class="form-label">Official Syllabus PDF (Optional, max 10 MB)</label>
                            <input type="file" name="syllabus" class="form-control" accept="application/pdf,.pdf" />
                            <p class="text-xs text-slate-500 mt-1.5">
                                When uploaded, <code>syllabus.php</code> shows a direct <strong>Download Syllabus PDF</strong> button; otherwise it generates a printable summary PDF automatically.
                            </p>
                            <?php if ($isEdit && !empty($course['syllabus'])): ?>
                                <div class="text-xs text-slate-600 font-medium mt-1.5"><i class="fas fa-file-pdf text-red-600 mr-1"></i> Existing PDF: <?= e((string)$course['syllabus']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- 3. Structured LMS Modules & Lessons (syllabus.php Structured Curriculum) -->
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2 mb-4">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider">3. Structured Curriculum — Modules &amp; Lessons</h2>
                            <p class="text-xs text-slate-500">Creates interactive accordion modules &amp; lessons in the <strong>Course Modules &amp; Lessons</strong> section of <code>syllabus.php</code> and Student LMS.</p>
                        </div>
                        <button type="button" id="addLmsModuleBtn" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-plus mr-1"></i> Add Structured Module
                        </button>
                    </div>

                    <?php if ($isEdit && !empty($existingLmsModules)): ?>
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2.5 text-xs text-sky-900">
                            <div>
                                <strong><?= count($existingLmsModules) ?> existing LMS module(s)</strong> are already published for this course. Any modules added below will be appended safely without modifying existing ones.
                            </div>
                            <a href="<?= e(adminUrl('course-content/index.php?course_id=' . $courseId)) ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-layer-group mr-1"></i> Manage Existing Modules
                            </a>
                        </div>
                    <?php endif; ?>

                    <div id="lmsModulesBuilder" class="space-y-3">
                        <?php foreach ($submittedLmsMods as $mIdx => $modItem):
                            $modLessons = !empty($modItem['lessons']) && is_array($modItem['lessons']) ? $modItem['lessons'] : [];
                        ?>
                            <div class="lms-mod-card rounded-2xl border border-slate-200 bg-slate-50/70 p-4" data-mod-index="<?= (int)$mIdx ?>">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                    <span class="lms-mod-badge text-xs font-bold uppercase tracking-wider text-slate-700">Module <?= (int)$mIdx + 1 ?></span>
                                    <div class="flex items-center gap-2">
                                        <button type="button" class="btn btn-outline-secondary btn-sm add-lms-lesson-btn">
                                            <i class="fas fa-plus mr-1"></i> Add Lesson
                                        </button>
                                        <button type="button" class="btn btn-danger btn-sm remove-lms-mod-btn" aria-label="Remove module">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 mb-3">
                                    <div class="md:col-span-5">
                                        <label class="form-label text-xs">Module Title <span class="text-red-600">*</span></label>
                                        <input type="text" data-field="mod-title" name="lms_modules[<?= (int)$mIdx ?>][title]" class="form-control" maxlength="255" value="<?= e((string)($modItem['title'] ?? '')) ?>" placeholder="e.g. Module 1: Foundations &amp; Asymptotic Analysis" />
                                    </div>
                                    <div class="md:col-span-7">
                                        <label class="form-label text-xs">Module Overview (Optional)</label>
                                        <input type="text" data-field="mod-desc" name="lms_modules[<?= (int)$mIdx ?>][description]" class="form-control" value="<?= e((string)($modItem['description'] ?? '')) ?>" placeholder="Short description shown when this module accordion opens on syllabus.php" />
                                    </div>
                                </div>
                                <div class="lms-lessons-list space-y-2">
                                    <?php foreach ($modLessons as $lIdx => $lsnItem): ?>
                                        <div class="lms-lesson-row grid grid-cols-1 md:grid-cols-12 gap-2 items-center rounded-xl border border-slate-200 bg-white p-2.5">
                                            <div class="md:col-span-6">
                                                <input type="text" data-field="lsn-title" name="lms_modules[<?= (int)$mIdx ?>][lessons][<?= (int)$lIdx ?>][title]" class="form-control" maxlength="255" value="<?= e((string)($lsnItem['title'] ?? '')) ?>" placeholder="Lesson topic title" />
                                            </div>
                                            <div class="md:col-span-3">
                                                <select data-field="lsn-type" name="lms_modules[<?= (int)$mIdx ?>][lessons][<?= (int)$lIdx ?>][content_type]" class="form-select">
                                                    <option value="text" <?= ($lsnItem['content_type'] ?? 'text') === 'text' ? 'selected' : '' ?>>Text / Concept</option>
                                                    <option value="video" <?= ($lsnItem['content_type'] ?? '') === 'video' ? 'selected' : '' ?>>Video Lecture</option>
                                                    <option value="document" <?= ($lsnItem['content_type'] ?? '') === 'document' ? 'selected' : '' ?>>Document / Notes</option>
                                                    <option value="resource_only" <?= ($lsnItem['content_type'] ?? '') === 'resource_only' ? 'selected' : '' ?>>Lab / Resource</option>
                                                </select>
                                            </div>
                                            <div class="md:col-span-2">
                                                <input type="number" min="0" data-field="lsn-dur" name="lms_modules[<?= (int)$mIdx ?>][lessons][<?= (int)$lIdx ?>][duration_minutes]" class="form-control" value="<?= e((string)($lsnItem['duration_minutes'] ?? '')) ?>" placeholder="Min" />
                                            </div>
                                            <div class="md:col-span-1 flex justify-end">
                                                <button type="button" class="btn btn-danger btn-sm remove-lms-lesson-btn" aria-label="Remove lesson"><i class="fas fa-times"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p id="lmsEmptyHint" class="mt-2 text-xs text-slate-500 <?= !empty($submittedLmsMods) ? 'hidden' : '' ?>">
                        Optional: click <strong>Add Structured Module</strong> to define Course Modules &amp; Lessons right now, or use <strong>Detailed Syllabus</strong> below.
                    </p>
                </div>

                <!-- 4. Detailed Syllabus (courses.full_syllabus parsed into accordions on syllabus.php) -->
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2 mb-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider">4. Detailed Syllabus Text (<code>courses.full_syllabus</code>)</h2>
                            <p class="text-xs text-slate-500">
                                Use headings like <code>Module 1: Title</code> (or <code>Unit 1:</code>, <code># Heading</code>) and bullets starting with <code>- </code> to auto-render collapsible accordions on <code>syllabus.php</code>.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" id="insertSylModuleBtn" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-plus mr-1"></i> Insert Module Block
                            </button>
                            <button type="button" id="toggleSylPreviewBtn" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-eye mr-1"></i> Preview Accordions
                            </button>
                        </div>
                    </div>

                    <textarea name="full_syllabus" id="fullSyllabusInput" class="form-control font-mono text-xs" rows="8" placeholder="Module 1: Core Foundations&#10;Brief module summary line.&#10;- Topic 1&#10;- Topic 2&#10;&#10;Module 2: Practical Labs &amp; Assessment&#10;- Hands-on project&#10;- Viva &amp; final assessment"><?= e($form['full_syllabus']) ?></textarea>

                    <div id="fullSyllabusPreview" class="hidden mt-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs"></div>
                </div>

                <!-- 5. Program Highlights & Outcomes (syllabus.php "What You Will Gain") -->
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2 mb-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider">5. Program Highlights &amp; Outcomes (<code>What You Will Gain</code>)</h2>
                            <p class="text-xs text-slate-500">Displayed as homepage card highlights and the 2-column <strong>Program Highlights &amp; Outcomes</strong> grid on <code>syllabus.php</code>.</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-1.5 mb-3">
                        <span class="text-xs text-slate-500 self-center mr-1">Quick add:</span>
                        <button type="button" class="quick-include-chip rounded-full border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:border-sky-600 hover:text-sky-700" data-text="Live Interactive Coding Classes + HD Recordings">+ Live Classes &amp; Recordings</button>
                        <button type="button" class="quick-include-chip rounded-full border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:border-sky-600 hover:text-sky-700" data-text="Hands-On Assignments &amp; Capstone Project">+ Capstone Project</button>
                        <button type="button" class="quick-include-chip rounded-full border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:border-sky-600 hover:text-sky-700" data-text="1-on-1 Doubt Resolution &amp; Code Reviews">+ Doubt &amp; Code Reviews</button>
                        <button type="button" class="quick-include-chip rounded-full border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:border-sky-600 hover:text-sky-700" data-text="Official ACESD Graded Certificate (Reg. No. E-3864)">+ ACESD Certificate</button>
                    </div>

                    <div id="includesContainer">
                        <?php $incs = !empty($form['includes']) ? $form['includes'] : ['']; ?>
                        <?php foreach ($incs as $idx => $val): ?>
                        <div class="flex gap-2 mb-2 include-row">
                            <input type="text" name="includes[]" class="form-control flex-1" value="<?= e($val) ?>" placeholder="e.g. Practical Lab Projects &amp; Assessment" />
                            <?php if ($idx === 0): ?>
                                <button type="button" class="btn btn-outline-secondary" id="addIncludeBtn"><i class="fas fa-plus"></i></button>
                            <?php else: ?>
                                <button type="button" class="btn btn-danger remove-include-btn"><i class="fas fa-times"></i></button>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 6. Course Learning Roadmap (syllabus.php Step-by-Step Roadmap) -->
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2 mb-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider">6. Course Learning Roadmap (<code>syllabus.php</code> Timeline)</h2>
                            <p class="text-xs text-slate-500">
                                Define milestone phases (e.g. <code>Phase 1 / Weeks 1–4</code>) shown in the <strong>Course Learning Roadmap</strong> on <code>syllabus.php</code>. Leave blank to auto-derive from modules.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" id="autoGenRoadmapBtn" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-magic mr-1"></i> Generate from Modules
                            </button>
                            <button type="button" id="toggleRoadmapPreviewBtn" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-sitemap mr-1"></i> Preview Flowchart
                            </button>
                            <button type="button" id="addRoadmapStepBtn" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-plus mr-1"></i> Add Flowchart Stage
                            </button>
                        </div>
                    </div>

                    <div id="roadmapBuilder" class="space-y-2.5">
                        <?php foreach ($submittedRoadmap as $rIdx => $rItem): ?>
                            <div class="roadmap-step-row grid grid-cols-1 md:grid-cols-12 gap-2.5 items-start rounded-2xl border border-slate-200 bg-slate-50/70 p-3">
                                <div class="md:col-span-3">
                                    <label class="form-label text-xs">Phase / Timeline</label>
                                    <input type="text" data-field="rm-phase" name="roadmap[<?= (int)$rIdx ?>][phase]" class="form-control" maxlength="60" value="<?= e((string)($rItem['phase'] ?? '')) ?>" placeholder="e.g. Weeks 1–4" />
                                </div>
                                <div class="md:col-span-4">
                                    <label class="form-label text-xs">Milestone Title <span class="text-red-600">*</span></label>
                                    <input type="text" data-field="rm-title" name="roadmap[<?= (int)$rIdx ?>][title]" class="form-control" maxlength="160" value="<?= e((string)($rItem['title'] ?? '')) ?>" placeholder="e.g. Core Foundations &amp; Syntax" />
                                </div>
                                <div class="md:col-span-3">
                                    <label class="form-label text-xs">Key Focus / Outcome</label>
                                    <input type="text" data-field="rm-summary" name="roadmap[<?= (int)$rIdx ?>][summary]" class="form-control" maxlength="400" value="<?= e((string)($rItem['summary'] ?? '')) ?>" placeholder="What learners build or master at this stage" />
                                </div>
                                <div class="md:col-span-2 flex gap-1 md:justify-end md:pt-6">
                                    <button type="button" class="btn btn-outline-secondary btn-sm move-rm-up-btn" aria-label="Move stage up"><i class="fas fa-arrow-up"></i></button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm move-rm-down-btn" aria-label="Move stage down"><i class="fas fa-arrow-down"></i></button>
                                    <button type="button" class="btn btn-danger btn-sm remove-roadmap-step-btn" aria-label="Remove roadmap step"><i class="fas fa-times"></i></button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p id="roadmapEmptyHint" class="mt-2 text-xs text-slate-500 <?= !empty($submittedRoadmap) ? 'hidden' : '' ?>">
                        No custom roadmap milestones yet — <code>syllabus.php</code> will auto-build a flowchart from your syllabus/modules unless you add custom phases here.
                    </p>
                    <div id="formFlowchartPreview" class="hidden mt-3 overflow-hidden rounded-2xl border border-slate-300 bg-[#fbfaf7]"></div>
                </div>
            </div>

            <div class="mt-5 flex gap-2">
                <button type="submit" name="save_course" value="1" class="btn-primary-grad">
                    <i class="fas fa-save"></i> <?= $submitLabel ?>
                </button>
                <a href="index.php" class="btn-outline-grad">Cancel</a>
            </div>
        </form>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script>
    adminInitCharCounter('shortDescInput', 'shortDescCounter', 500);
    (function() {
        const statusEl = document.getElementById('courseThumbStatus');
        const metaEl   = document.getElementById('courseThumbMeta');
        if (window.AcesdImagePreview) {
            window.AcesdImagePreview.initSingle({
                input: '#courseThumbInput',
                previewImg: '#courseThumbPreview',
                previewContainer: '#courseThumbPreviewWrap',
                placeholder: '#courseThumbPlaceholder',
                dropZone: '#courseThumbDropZone',
                changeBtn: '#courseThumbChangeBtn',
                removeBtn: '#courseThumbRemoveBtn',
                actionsEl: '#courseThumbActions',
                fileNameEl: '#courseThumbName',
                fileSizeEl: '#courseThumbSize',
                statusEl: '#courseThumbStatus',
                errorEl: '#courseThumbErr',
                allowedExtensions: ['jpg', 'jpeg', 'png', 'webp'],
                allowedMimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                formatLabel: 'JPG, JPEG, PNG, WebP',
                maxBytes: 2 * 1024 * 1024,
                previewDisplay: 'block',
                keepActionsVisibleOnSaved: true,
                savedStatusText: 'Saved Thumbnail',
                selectedStatusText: 'Ready to upload',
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
    adminInitDynamicInputList('includesContainer', 'addIncludeBtn', 'remove-include-btn', 'include-row', 'includes[]', 'e.g. Verified Digital Certificate');

    // Fee Savings Preview
    (function() {
        const origEl = document.getElementById('origPriceInput');
        const discEl = document.getElementById('discPriceInput');
        const textEl = document.getElementById('feePreviewText');
        if (!origEl || !discEl || !textEl) return;

        function updateFeePreview() {
            const orig = parseFloat(origEl.value || '0') || 0;
            const disc = parseFloat(discEl.value || '0') || 0;
            if (orig <= 0 && disc <= 0) {
                textEl.textContent = 'Enter fees to preview savings % badge';
                return;
            }
            if (disc > 0 && orig > disc) {
                const pct = Math.round(((orig - disc) / orig) * 100);
                textEl.innerHTML = '<strong>₹' + disc.toLocaleString('en-IN') + '</strong> <span class="line-through text-slate-400">₹' + orig.toLocaleString('en-IN') + '</span> &middot; <span class="text-orange-600 font-semibold">Save ' + pct + '%</span>';
            } else if (disc > orig && orig > 0) {
                textEl.innerHTML = '<span class="text-red-600 font-semibold">Discounted fee cannot exceed Original fee</span>';
            } else {
                const payable = disc > 0 ? disc : orig;
                textEl.innerHTML = '<strong>₹' + payable.toLocaleString('en-IN') + '</strong> (standard fee)';
            }
        }
        origEl.addEventListener('input', updateFeePreview);
        discEl.addEventListener('input', updateFeePreview);
        updateFeePreview();
    })();

    // Quick-add Program Highlights chips
    (function() {
        const container = document.getElementById('includesContainer');
        const addBtn = document.getElementById('addIncludeBtn');
        if (!container || !addBtn) return;

        document.querySelectorAll('.quick-include-chip').forEach(function(chip) {
            chip.addEventListener('click', function() {
                const val = chip.getAttribute('data-text') || '';
                if (!val) return;
                const inputs = Array.from(container.querySelectorAll('input[name="includes[]"]'));
                if (inputs.some(function(inp) { return inp.value.trim().toLowerCase() === val.toLowerCase(); })) {
                    return;
                }
                const emptyInput = inputs.find(function(inp) { return inp.value.trim() === ''; });
                if (emptyInput) {
                    emptyInput.value = val;
                    return;
                }
                addBtn.click();
                const updatedInputs = container.querySelectorAll('input[name="includes[]"]');
                const last = updatedInputs[updatedInputs.length - 1];
                if (last) last.value = val;
            });
        });
    })();

    // Full Syllabus Module Inserter & Live syllabus.php Accordion Preview
    (function() {
        const textarea = document.getElementById('fullSyllabusInput');
        const insertBtn = document.getElementById('insertSylModuleBtn');
        const previewBtn = document.getElementById('toggleSylPreviewBtn');
        const previewBox = document.getElementById('fullSyllabusPreview');
        if (!textarea || !insertBtn || !previewBtn || !previewBox) return;

        function escapeHtml(str) {
            return String(str).replace(/[&<>"']/g, function(ch) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
            });
        }

        function parseSyllabusForPreview(raw) {
            const lines = String(raw || '').replace(/\r\n?/g, '\n').trim().split('\n');
            if (!lines.length || (lines.length === 1 && lines[0].trim() === '')) return [];
            const sections = [];
            let cur = null;
            for (const rawLine of lines) {
                const line = rawLine.trim();
                if (!line) continue;
                const hashMatch = line.match(/^#{1,3}\s+(.+)$/);
                const modMatch = line.match(/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*(.*)$/i);
                if (hashMatch || modMatch) {
                    if (cur) sections.push(cur);
                    cur = { title: hashMatch ? hashMatch[1].trim() : line, items: [], paragraphs: [] };
                    continue;
                }
                if (!cur) cur = { title: 'Detailed Curriculum', items: [], paragraphs: [] };
                const bulMatch = line.match(/^(?:[-*•]|(?:\d+[\.\)]))\s+(.+)$/);
                if (bulMatch) cur.items.push(bulMatch[1].trim());
                else cur.paragraphs.push(line);
            }
            if (cur) sections.push(cur);
            return sections;
        }

        function renderPreview() {
            const secs = parseSyllabusForPreview(textarea.value);
            if (!secs.length) {
                previewBox.innerHTML = '<div class="text-slate-500">Nothing entered yet in Detailed Syllabus.</div>';
                return;
            }
            previewBox.innerHTML = '<div class="font-bold text-slate-700 mb-2">Live <code>syllabus.php</code> Accordion Preview (' + secs.length + ' section' + (secs.length === 1 ? '' : 's') + ')</div>'
                + secs.map(function(s, i) {
                    const itemsHtml = s.items.length
                        ? '<ul class="mt-1.5 space-y-1 list-disc pl-5 text-slate-600">' + s.items.map(function(it) { return '<li>' + escapeHtml(it) + '</li>'; }).join('') + '</ul>'
                        : '';
                    const paraHtml = s.paragraphs.length
                        ? '<p class="mt-1 text-slate-600">' + s.paragraphs.map(escapeHtml).join('<br>') + '</p>'
                        : '';
                    return '<div class="rounded-xl border border-slate-200 bg-white p-3 mb-2">'
                        + '<div class="font-semibold text-slate-800">' + String(i + 1).padStart(2, '0') + '. ' + escapeHtml(s.title) + '</div>'
                        + paraHtml + itemsHtml + '</div>';
                }).join('');
        }

        insertBtn.addEventListener('click', function() {
            const existing = parseSyllabusForPreview(textarea.value);
            const nextNum = existing.length + 1;
            const block = 'Module ' + nextNum + ': Module Title\nBrief overview of what students master in this module.\n- Concept / Theory Topic\n- Practical Coding Lab';
            textarea.value = textarea.value.trim() === '' ? block : (textarea.value.replace(/\s+$/, '') + '\n\n' + block);
            textarea.focus();
            if (!previewBox.classList.contains('hidden')) renderPreview();
        });

        previewBtn.addEventListener('click', function() {
            const willOpen = previewBox.classList.contains('hidden');
            previewBox.classList.toggle('hidden', !willOpen);
            if (willOpen) renderPreview();
        });

        textarea.addEventListener('input', function() {
            if (!previewBox.classList.contains('hidden')) renderPreview();
        });
    })();

    // Structured LMS Modules & Lessons Builder
    (function() {
        const builder = document.getElementById('lmsModulesBuilder');
        const addModBtn = document.getElementById('addLmsModuleBtn');
        const emptyHint = document.getElementById('lmsEmptyHint');
        if (!builder || !addModBtn) return;

        function reIndexAll() {
            const cards = builder.querySelectorAll('.lms-mod-card');
            if (emptyHint) emptyHint.classList.toggle('hidden', cards.length > 0);
            cards.forEach(function(card, mIdx) {
                card.setAttribute('data-mod-index', String(mIdx));
                const badge = card.querySelector('.lms-mod-badge');
                if (badge) badge.textContent = 'Module ' + (mIdx + 1);
                const mTitle = card.querySelector('[data-field="mod-title"]');
                const mDesc  = card.querySelector('[data-field="mod-desc"]');
                if (mTitle) mTitle.name = 'lms_modules[' + mIdx + '][title]';
                if (mDesc)  mDesc.name  = 'lms_modules[' + mIdx + '][description]';

                card.querySelectorAll('.lms-lesson-row').forEach(function(row, lIdx) {
                    const lTitle = row.querySelector('[data-field="lsn-title"]');
                    const lType  = row.querySelector('[data-field="lsn-type"]');
                    const lDur   = row.querySelector('[data-field="lsn-dur"]');
                    if (lTitle) lTitle.name = 'lms_modules[' + mIdx + '][lessons][' + lIdx + '][title]';
                    if (lType)  lType.name  = 'lms_modules[' + mIdx + '][lessons][' + lIdx + '][content_type]';
                    if (lDur)   lDur.name   = 'lms_modules[' + mIdx + '][lessons][' + lIdx + '][duration_minutes]';
                });
            });
        }

        function createLessonRowHtml(mIdx, lIdx) {
            return '<div class="lms-lesson-row grid grid-cols-1 md:grid-cols-12 gap-2 items-center rounded-xl border border-slate-200 bg-white p-2.5">'
                + '<div class="md:col-span-6"><input type="text" data-field="lsn-title" name="lms_modules[' + mIdx + '][lessons][' + lIdx + '][title]" class="form-control" maxlength="255" placeholder="Lesson topic title (e.g. Time &amp; Space Complexity)" /></div>'
                + '<div class="md:col-span-3"><select data-field="lsn-type" name="lms_modules[' + mIdx + '][lessons][' + lIdx + '][content_type]" class="form-select"><option value="text">Text / Concept</option><option value="video">Video Lecture</option><option value="document">Document / Notes</option><option value="resource_only">Lab / Resource</option></select></div>'
                + '<div class="md:col-span-2"><input type="number" min="0" data-field="lsn-dur" name="lms_modules[' + mIdx + '][lessons][' + lIdx + '][duration_minutes]" class="form-control" placeholder="Min" /></div>'
                + '<div class="md:col-span-1 flex justify-end"><button type="button" class="btn btn-danger btn-sm remove-lms-lesson-btn" aria-label="Remove lesson"><i class="fas fa-times"></i></button></div>'
                + '</div>';
        }

        addModBtn.addEventListener('click', function() {
            const mIdx = builder.querySelectorAll('.lms-mod-card').length;
            const wrapper = document.createElement('div');
            wrapper.className = 'lms-mod-card rounded-2xl border border-slate-200 bg-slate-50/70 p-4';
            wrapper.setAttribute('data-mod-index', String(mIdx));
            wrapper.innerHTML = ''
                + '<div class="flex flex-wrap items-center justify-between gap-2 mb-3">'
                + '  <span class="lms-mod-badge text-xs font-bold uppercase tracking-wider text-slate-700">Module ' + (mIdx + 1) + '</span>'
                + '  <div class="flex items-center gap-2">'
                + '    <button type="button" class="btn btn-outline-secondary btn-sm add-lms-lesson-btn"><i class="fas fa-plus mr-1"></i> Add Lesson</button>'
                + '    <button type="button" class="btn btn-danger btn-sm remove-lms-mod-btn" aria-label="Remove module"><i class="fas fa-trash"></i></button>'
                + '  </div>'
                + '</div>'
                + '<div class="grid grid-cols-1 md:grid-cols-12 gap-3 mb-3">'
                + '  <div class="md:col-span-5"><label class="form-label text-xs">Module Title <span class="text-red-600">*</span></label><input type="text" data-field="mod-title" name="lms_modules[' + mIdx + '][title]" class="form-control" maxlength="255" placeholder="e.g. Module ' + (mIdx + 1) + ': Core Foundations" /></div>'
                + '  <div class="md:col-span-7"><label class="form-label text-xs">Module Overview (Optional)</label><input type="text" data-field="mod-desc" name="lms_modules[' + mIdx + '][description]" class="form-control" placeholder="Short description shown when this module accordion opens on syllabus.php" /></div>'
                + '</div>'
                + '<div class="lms-lessons-list space-y-2">' + createLessonRowHtml(mIdx, 0) + '</div>';
            builder.appendChild(wrapper);
            reIndexAll();
        });

        builder.addEventListener('click', function(ev) {
            const addLessonBtn = ev.target.closest('.add-lms-lesson-btn');
            if (addLessonBtn) {
                const card = addLessonBtn.closest('.lms-mod-card');
                const list = card ? card.querySelector('.lms-lessons-list') : null;
                if (card && list) {
                    const mIdx = card.getAttribute('data-mod-index') || '0';
                    const lIdx = list.querySelectorAll('.lms-lesson-row').length;
                    list.insertAdjacentHTML('beforeend', createLessonRowHtml(mIdx, lIdx));
                    reIndexAll();
                }
                return;
            }
            const remModBtn = ev.target.closest('.remove-lms-mod-btn');
            if (remModBtn) {
                const card = remModBtn.closest('.lms-mod-card');
                if (card) card.remove();
                reIndexAll();
                return;
            }
            const remLsnBtn = ev.target.closest('.remove-lms-lesson-btn');
            if (remLsnBtn) {
                const row = remLsnBtn.closest('.lms-lesson-row');
                if (row) row.remove();
                reIndexAll();
            }
        });
    })();

    // Course Learning Roadmap Builder + Live Blueprint Flowchart Preview
    (function() {
        const builder    = document.getElementById('roadmapBuilder');
        const addBtn     = document.getElementById('addRoadmapStepBtn');
        const autoBtn    = document.getElementById('autoGenRoadmapBtn');
        const previewBtn = document.getElementById('toggleRoadmapPreviewBtn');
        const previewBox = document.getElementById('formFlowchartPreview');
        const emptyHint  = document.getElementById('roadmapEmptyHint');
        if (!builder || !addBtn) return;

        function escapeHtml(str) {
            return String(str || '').replace(/[&<>"']/g, function(ch) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
            });
        }

        function renderFlowchartPreview() {
            if (!previewBox || previewBox.classList.contains('hidden')) return;
            const rows = [];
            builder.querySelectorAll('.roadmap-step-row').forEach(function(r, idx) {
                const ph  = (r.querySelector('[data-field="rm-phase"]')?.value || '').trim();
                const ttl = (r.querySelector('[data-field="rm-title"]')?.value || '').trim();
                const sum = (r.querySelector('[data-field="rm-summary"]')?.value || '').trim();
                if (ph || ttl || sum) {
                    rows.push({
                        phase: ph || ('Stage ' + String(idx + 1).padStart(2, '0')),
                        title: ttl || ph || ('Stage ' + (idx + 1)),
                        summary: sum
                    });
                }
            });
            if (!rows.length) {
                previewBox.innerHTML = '<div class="p-4 text-xs text-slate-500">Add flowchart stages (or click Generate from Modules) to preview the Blueprint Flowchart.</div>';
                return;
            }
            let out = '<div class="bg-[#142630] px-4 py-2.5 text-white text-xs font-mono flex justify-between items-center"><span>BLUEPRINT FLOWCHART PREVIEW</span><span>' + rows.length + ' STAGES</span></div>';
            out += '<div class="p-4 grid gap-4 lg:grid-cols-' + Math.min(4, rows.length) + '">';
            rows.forEach(function(st, i) {
                const isLast = i === rows.length - 1;
                const staggered = rows.length > 1 && (i % 2 === 1);
                out += '<div class="' + (staggered ? 'lg:mt-6' : '') + ' rounded-xl border ' + (isLast ? 'border-orange-300' : 'border-slate-300') + ' bg-white p-3 shadow-xs">';
                out += '<div class="flex items-center justify-between gap-2 mb-1.5"><span class="inline-flex size-5 items-center justify-center rounded font-mono text-[10px] font-bold text-white ' + (isLast ? 'bg-orange-500' : 'bg-[#142630]') + '">' + String(i + 1).padStart(2, '0') + '</span><span class="text-[10px] font-semibold text-sky-800">' + escapeHtml(st.phase) + '</span></div>';
                out += '<div class="text-xs font-bold text-slate-900">' + escapeHtml(st.title) + '</div>';
                if (st.summary) out += '<div class="text-[11px] text-slate-600 mt-1">' + escapeHtml(st.summary) + '</div>';
                out += '</div>';
            });
            out += '</div>';
            previewBox.innerHTML = out;
        }

        function reIndexRoadmap() {
            const rows = builder.querySelectorAll('.roadmap-step-row');
            if (emptyHint) emptyHint.classList.toggle('hidden', rows.length > 0);
            rows.forEach(function(row, idx) {
                const ph  = row.querySelector('[data-field="rm-phase"]');
                const ttl = row.querySelector('[data-field="rm-title"]');
                const sum = row.querySelector('[data-field="rm-summary"]');
                if (ph)  ph.name  = 'roadmap[' + idx + '][phase]';
                if (ttl) ttl.name = 'roadmap[' + idx + '][title]';
                if (sum) sum.name = 'roadmap[' + idx + '][summary]';
            });
            renderFlowchartPreview();
        }

        function appendStep(phaseVal, titleVal, summaryVal) {
            const idx = builder.querySelectorAll('.roadmap-step-row').length;
            const row = document.createElement('div');
            row.className = 'roadmap-step-row grid grid-cols-1 md:grid-cols-12 gap-2.5 items-start rounded-2xl border border-slate-200 bg-slate-50/70 p-3';
            row.innerHTML = ''
                + '<div class="md:col-span-3"><label class="form-label text-xs">Phase / Timeline</label><input type="text" data-field="rm-phase" name="roadmap[' + idx + '][phase]" class="form-control" maxlength="60" placeholder="e.g. Phase ' + (idx + 1) + '" /></div>'
                + '<div class="md:col-span-4"><label class="form-label text-xs">Milestone Title <span class="text-red-600">*</span></label><input type="text" data-field="rm-title" name="roadmap[' + idx + '][title]" class="form-control" maxlength="160" placeholder="e.g. Core Module Mastery" /></div>'
                + '<div class="md:col-span-3"><label class="form-label text-xs">Key Focus / Outcome</label><input type="text" data-field="rm-summary" name="roadmap[' + idx + '][summary]" class="form-control" maxlength="400" placeholder="What learners build or master at this stage" /></div>'
                + '<div class="md:col-span-2 flex gap-1 md:justify-end md:pt-6">'
                + '  <button type="button" class="btn btn-outline-secondary btn-sm move-rm-up-btn" aria-label="Move stage up"><i class="fas fa-arrow-up"></i></button>'
                + '  <button type="button" class="btn btn-outline-secondary btn-sm move-rm-down-btn" aria-label="Move stage down"><i class="fas fa-arrow-down"></i></button>'
                + '  <button type="button" class="btn btn-danger btn-sm remove-roadmap-step-btn" aria-label="Remove roadmap step"><i class="fas fa-times"></i></button>'
                + '</div>';
            row.querySelector('[data-field="rm-phase"]').value   = phaseVal || '';
            row.querySelector('[data-field="rm-title"]').value   = titleVal || '';
            row.querySelector('[data-field="rm-summary"]').value = summaryVal || '';
            builder.appendChild(row);
            reIndexRoadmap();
        }

        addBtn.addEventListener('click', function() {
            const next = builder.querySelectorAll('.roadmap-step-row').length + 1;
            appendStep('Stage ' + String(next).padStart(2, '0'), '', '');
        });

        if (previewBtn && previewBox) {
            previewBtn.addEventListener('click', function() {
                const willOpen = previewBox.classList.contains('hidden');
                previewBox.classList.toggle('hidden', !willOpen);
                if (willOpen) renderFlowchartPreview();
            });
        }

        if (autoBtn) {
            autoBtn.addEventListener('click', function() {
                const steps = [];
                document.querySelectorAll('#lmsModulesBuilder .lms-mod-card').forEach(function(card, idx) {
                    const mTitle = (card.querySelector('[data-field="mod-title"]')?.value || '').trim();
                    const mDesc  = (card.querySelector('[data-field="mod-desc"]')?.value || '').trim();
                    if (mTitle) {
                        steps.push({ phase: 'Stage ' + String(idx + 1).padStart(2, '0'), title: mTitle, summary: mDesc });
                    }
                });
                if (!steps.length) {
                    const sylRaw = (document.getElementById('fullSyllabusInput')?.value || '').replace(/\r\n?/g, '\n');
                    let cur = null;
                    sylRaw.split('\n').forEach(function(lineRaw) {
                        const line = lineRaw.trim();
                        if (!line) return;
                        const hm = line.match(/^#{1,3}\s+(.+)$/);
                        const mm = line.match(/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*(.*)$/i);
                        if (hm || mm) {
                            if (cur) steps.push(cur);
                            const cleanTitle = hm ? hm[1].trim() : line.replace(/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*/i, '').trim() || line;
                            cur = { phase: 'Stage ' + String(steps.length + 1).padStart(2, '0'), title: cleanTitle, summary: '' };
                            return;
                        }
                        if (cur && !cur.summary) {
                            const bm = line.match(/^(?:[-*•]|(?:\d+[\.\)]))\s+(.+)$/);
                            cur.summary = bm ? bm[1].trim() : line;
                        }
                    });
                    if (cur) steps.push(cur);
                }
                if (!steps.length) return;
                builder.innerHTML = '';
                steps.forEach(function(st) {
                    appendStep(st.phase, st.title, st.summary);
                });
            });
        }

        builder.addEventListener('click', function(ev) {
            const row = ev.target.closest('.roadmap-step-row');
            if (!row) return;
            if (ev.target.closest('.remove-roadmap-step-btn')) {
                row.remove();
                reIndexRoadmap();
            } else if (ev.target.closest('.move-rm-up-btn') && row.previousElementSibling) {
                builder.insertBefore(row, row.previousElementSibling);
                reIndexRoadmap();
            } else if (ev.target.closest('.move-rm-down-btn') && row.nextElementSibling) {
                builder.insertBefore(row.nextElementSibling, row);
                reIndexRoadmap();
            }
        });
        builder.addEventListener('input', renderFlowchartPreview);
    })();
    </script>
</body>
</html>
