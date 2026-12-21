<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if (!isset($form) || !is_array($form)) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isEdit           = !empty($isEdit);
$courseId         = (int)($id ?? 0);
$currentThumbUrl  = (string)($currentThumbUrl ?? '');
$error            = (string)($error ?? '');
$errors           = is_array($errors ?? null) ? $errors : ($error !== '' ? [$error] : []);
$fieldErrors      = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$errorStep        = max(1, min(5, (int)($errorStep ?? 1)));
$initialStep      = !empty($errors) ? $errorStep : 1;
$hadUploadAttempt = !empty($hadUploadAttempt);

$allCategories      = function_exists('getCourseCategories') ? getCourseCategories(false) : [];
$globalEnrollPrefix = function_exists('getGlobalEnrollPrefix') ? getGlobalEnrollPrefix() : '';
$currentYear        = date('Y');
$needsShortCode     = $isEdit && function_exists('isPlaceholderCourseCode') && isPlaceholderCourseCode((string)($form['course_code'] ?? ''));

$nextCourseSample = 1;
if ($isEdit && $courseId > 0 && function_exists('getCourseEnrollSafeLastUsed')) {
    $nextCourseSample = getCourseEnrollSafeLastUsed(getPdo(), $courseId, (string)($form['course_code'] ?? '')) + 1;
}

$syllabusMode    = (($form['syllabus_mode'] ?? 'visual') === 'text') ? 'text' : 'visual';
$syllabusModules = is_array($form['syllabus_modules'] ?? null) ? $form['syllabus_modules'] : [];
$submittedRoad   = is_array($form['roadmap'] ?? null) ? $form['roadmap'] : [];
$submittedIncs   = is_array($form['includes'] ?? null) && !empty($form['includes']) ? array_values($form['includes']) : [''];
$existingPdf     = ($isEdit && !empty($course['syllabus'])) ? (string)$course['syllabus'] : '';
$showFeesVal     = (string)($form['show_fees'] ?? '1');

$pageHeading = $isEdit ? ('Edit Course: ' . e((string)($course['title'] ?? ''))) : 'Add New Course';
$submitLabel = $isEdit ? 'Update Course' : 'Create Course';

$wizardSteps = [
    1 => ['title' => 'Basic Information', 'short' => 'Basics', 'desc' => 'Name, code & duration'],
    2 => ['title' => 'Course Details', 'short' => 'Details', 'desc' => 'Overview & thumbnail'],
    3 => ['title' => 'Course Syllabus', 'short' => 'Syllabus', 'desc' => 'Modules & highlights'],
    4 => ['title' => 'Fees & Settings', 'short' => 'Fees', 'desc' => 'Pricing & visibility'],
    5 => ['title' => 'Review & Save', 'short' => 'Review', 'desc' => 'Confirm & publish'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= $isEdit ? 'Edit Course' : 'Add New Course' ?> — ACESD Admin</title>
    <style>
        /* ACESD Multi-Step Course Wizard */
        .cw-shell {
            width: 100%;
            max-width: none;
            margin: 0;
        }
        .cw-stepper-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            padding: 18px 20px;
            box-shadow: 0 4px 20px -10px rgba(11, 31, 58, 0.12);
            margin-bottom: 18px;
        }
        .cw-steps-desktop {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 8px;
        }
        .cw-step-tab {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 10px;
            border-radius: 13px;
            border: 1.5px solid transparent;
            background: transparent;
            text-align: left;
            cursor: default;
            transition: all 0.18s ease;
            min-width: 0;
        }
        .cw-step-tab.is-clickable { cursor: pointer; }
        .cw-step-tab.is-clickable:hover { background: #f1f5f9; }
        .cw-step-tab.is-active {
            background: rgba(11, 31, 58, 0.05);
            border-color: rgba(11, 31, 58, 0.18);
        }
        .cw-step-tab.is-error .cw-step-num {
            background: #e11d48;
            border-color: #e11d48;
            color: #ffffff;
        }
        .cw-step-num {
            width: 32px;
            height: 32px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.78rem;
            font-weight: 800;
            border: 2px solid #cbd5e1;
            background: #ffffff;
            color: #64748b;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }
        .cw-step-tab.is-active .cw-step-num {
            background: #0B1F3A;
            border-color: #0B1F3A;
            color: #ffffff;
            box-shadow: 0 0 0 4px rgba(11, 31, 58, 0.14);
        }
        .cw-step-tab.is-done .cw-step-num {
            background: #059669;
            border-color: #059669;
            color: #ffffff;
        }
        .cw-step-label {
            font-size: 0.76rem;
            font-weight: 700;
            color: #64748b;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .cw-step-tab.is-active .cw-step-label { color: #0B1F3A; }
        .cw-step-tab.is-done .cw-step-label { color: #0f172a; }
        .cw-step-sub {
            font-size: 0.67rem;
            color: #94a3b8;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .cw-progress-track {
            height: 5px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
            margin-top: 14px;
        }
        .cw-progress-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #0B1F3A 0%, #1C5973 100%);
            transition: width 0.28s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .cw-steps-mobile { display: none; }
        @media (max-width: 767px) {
            .cw-stepper-card { padding: 14px 15px; border-radius: 16px; }
            .cw-steps-desktop { display: none; }
            .cw-steps-mobile { display: block; }
            .cw-progress-track { margin-top: 10px; }
        }
        .cw-mob-dots {
            display: flex;
            gap: 6px;
            margin-top: 10px;
        }
        .cw-mob-dot {
            flex: 1;
            height: 6px;
            border-radius: 999px;
            background: #e2e8f0;
            border: 0;
            padding: 0;
            cursor: default;
            transition: background 0.2s ease;
        }
        .cw-mob-dot.is-done { background: #059669; cursor: pointer; }
        .cw-mob-dot.is-active { background: #0B1F3A; }

        .cw-step-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            padding: 24px 26px;
            box-shadow: 0 8px 28px -16px rgba(11, 31, 58, 0.14);
        }
        @media (max-width: 640px) {
            .cw-step-card { padding: 18px 16px; border-radius: 16px; }
        }
        .cw-step-heading {
            font-size: 1.15rem;
            font-weight: 800;
            color: #0B1F3A;
            margin: 0;
            line-height: 1.3;
        }
        .cw-field-error {
            display: block;
            margin-top: 5px;
            font-size: 0.76rem;
            font-weight: 600;
            color: #be123c;
        }
        .cw-invalid {
            border-color: #e11d48 !important;
            background-color: #fff1f2 !important;
            box-shadow: 0 0 0 3px rgba(225, 29, 72, 0.12) !important;
        }
        .cw-quick-chip {
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #334155;
            border-radius: 999px;
            padding: 4px 11px;
            font-size: 0.72rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .cw-quick-chip:hover {
            border-color: #0B1F3A;
            background: #0B1F3A;
            color: #ffffff;
        }
        .cw-mode-switch {
            display: inline-flex;
            padding: 3px;
            border-radius: 12px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            gap: 3px;
        }
        .cw-mode-btn {
            border: 0;
            background: transparent;
            color: #475569;
            font-size: 0.76rem;
            font-weight: 700;
            padding: 6px 12px;
            border-radius: 9px;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }
        .cw-mode-btn.is-active {
            background: #0B1F3A;
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(11, 31, 58, 0.18);
        }
        .cw-mod-card {
            border: 1px solid #cbd5e1;
            border-radius: 16px;
            background: #f8fafc;
            padding: 15px;
            transition: border-color 0.15s ease;
        }
        .cw-mod-card:hover { border-color: #94a3b8; }
        .cw-status-option {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 14px 15px;
            border-radius: 14px;
            border: 1.5px solid #cbd5e1;
            background: #ffffff;
            cursor: pointer;
            transition: all 0.16s ease;
        }
        .cw-status-option:hover { border-color: #94a3b8; background: #f8fafc; }
        .cw-status-option.is-selected {
            border-color: #0B1F3A;
            background: rgba(11, 31, 58, 0.04);
            box-shadow: 0 0 0 3px rgba(11, 31, 58, 0.08);
        }
        .cw-details-box {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #f8fafc;
            overflow: hidden;
        }
        .cw-details-box > summary {
            list-style: none;
            cursor: pointer;
            padding: 13px 16px;
            font-size: 0.84rem;
            font-weight: 700;
            color: #0B1F3A;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            user-select: none;
        }
        .cw-details-box > summary::-webkit-details-marker { display: none; }
        .cw-details-box > summary::after {
            content: "\f078";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            font-size: 0.72rem;
            color: #64748b;
            transition: transform 0.2s ease;
        }
        .cw-details-box[open] > summary::after { transform: rotate(180deg); }
        .cw-details-body {
            padding: 0 16px 16px;
            border-top: 1px solid #e2e8f0;
            padding-top: 14px;
        }
        .cw-review-card {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            background: #f8fafc;
            padding: 16px;
        }
        .cw-review-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 10px;
            margin-bottom: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        .cw-nav-footer {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 14px 18px;
            margin-top: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            box-shadow: 0 6px 24px -14px rgba(11, 31, 58, 0.14);
        }
        .cw-btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 46px;
            padding: 10px 22px;
            border-radius: 12px;
            border: 0;
            background: #0B1F3A;
            color: #ffffff;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.16s ease, opacity 0.16s ease;
        }
        .cw-btn-primary:hover { background: #14335c; }
        .cw-btn-primary:disabled { opacity: 0.65; cursor: not-allowed; }
        .cw-btn-success {
            background: #047857;
        }
        .cw-btn-success:hover { background: #065f46; }
        .cw-btn-ghost {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 44px;
            padding: 10px 16px;
            border-radius: 12px;
            border: 1.5px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
            font-size: 0.85rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .cw-btn-ghost:hover { border-color: #0B1F3A; color: #0B1F3A; background: #f8fafc; }
        @media (max-width: 640px) {
            .cw-shell { padding-bottom: 84px; }
            .cw-nav-footer {
                padding: 12px;
                gap: 8px;
            }
            .cw-nav-right {
                display: flex;
                flex: 1 1 100%;
                gap: 8px;
            }
            .cw-nav-right > button { flex: 1 1 0; }
            .cw-nav-left {
                display: flex;
                flex: 1 1 100%;
                justify-content: space-between;
            }
        }
        .cw-step-panel[hidden] { display: none !important; }
    </style>
    <noscript>
        <style>
            .cw-stepper-card, .cw-js-only-nav { display: none !important; }
            .cw-step-panel[hidden] { display: block !important; margin-bottom: 18px; }
            .cw-noscript-submit { display: inline-flex !important; }
        </style>
    </noscript>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?php
    $cFormAct = $isEdit ? '<a href="view.php?id=' . $courseId . '" class="btn btn-outline"><i class="fas fa-eye"></i><span>View Course</span></a>' : '';
    $cFormAct .= '<a href="index.php" class="btn btn-outline js-cw-cancel"><i class="fas fa-arrow-left"></i><span>Back to Courses</span></a>';
    echo renderListingPageHeader([
        'title'       => $pageHeading,
        'description' => 'Follow the 5 simple steps below to configure course info, syllabus, fees, and publish.',
        'icon'        => 'fas fa-wand-magic-sparkles',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Courses', 'url' => adminUrl('courses/index.php')],
            ['label' => $isEdit ? 'Edit Course' : 'Add Course'],
        ],
        'actions'     => $cFormAct,
    ]);
    echo renderListingMobileHeader([
        'title'       => $isEdit ? 'Edit Course' : 'Add Course',
        'back_url'    => adminUrl('courses/index.php'),
        'show_search' => false,
    ]);
    ?>

    <div class="cw-shell">
        <?php if (!empty($errors)): ?>
            <div id="cwServerErrorBanner" class="mb-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3.5 text-sm text-rose-900 shadow-xs" role="alert">
                <div class="flex items-start gap-2.5">
                    <i class="fas fa-circle-exclamation text-rose-600 mt-0.5 shrink-0"></i>
                    <div class="min-w-0 flex-1">
                        <div class="font-bold">Please check the highlighted details (opened Step <?= (int)$initialStep ?> of 5)</div>
                        <ul class="mt-1 mb-0 pl-4 list-disc space-y-0.5 text-xs font-medium">
                            <?php foreach ($errors as $errMsg): ?>
                                <li><?= e((string)$errMsg) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($hadUploadAttempt): ?>
                            <div class="mt-2 rounded-lg bg-white/80 border border-rose-200 px-2.5 py-1.5 text-xs font-semibold text-rose-800">
                                <i class="fas fa-info-circle mr-1"></i> For security, please re-select any new thumbnail image or syllabus PDF before saving again.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Progress Stepper -->
        <div class="cw-stepper-card" id="cwStepper" aria-label="Course setup progress">
            <div class="cw-steps-desktop" role="tablist">
                <?php foreach ($wizardSteps as $sNum => $sMeta): ?>
                    <button
                        type="button"
                        role="tab"
                        class="cw-step-tab<?= $sNum === $initialStep ? ' is-active' : '' ?>"
                        data-step-tab="<?= $sNum ?>"
                        aria-selected="<?= $sNum === $initialStep ? 'true' : 'false' ?>"
                        aria-controls="cwStep<?= $sNum ?>"
                    >
                        <span class="cw-step-num" data-step-badge="<?= $sNum ?>"><?= $sNum ?></span>
                        <span class="min-w-0">
                            <span class="block cw-step-label"><?= e($sMeta['short']) ?></span>
                            <span class="block cw-step-sub"><?= e($sMeta['desc']) ?></span>
                        </span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="cw-steps-mobile">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            Step <span id="cwMobStepNum"><?= $initialStep ?></span> of 5
                        </div>
                        <div id="cwMobStepTitle" class="text-sm font-extrabold text-[#0B1F3A]">
                            <?= e($wizardSteps[$initialStep]['title']) ?>
                        </div>
                    </div>
                    <span id="cwMobPct" class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-[#0B1F3A] font-mono">
                        <?= (int)round(($initialStep / 5) * 100) ?>%
                    </span>
                </div>
                <div class="cw-mob-dots">
                    <?php foreach ($wizardSteps as $sNum => $sMeta): ?>
                        <button type="button" class="cw-mob-dot<?= $sNum === $initialStep ? ' is-active' : '' ?>" data-mob-dot="<?= $sNum ?>" aria-label="Go to step <?= $sNum ?>: <?= e($sMeta['title']) ?>"></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="cw-progress-track" role="progressbar" aria-valuemin="1" aria-valuemax="5" aria-valuenow="<?= $initialStep ?>" id="cwProgressBarWrap">
                <div class="cw-progress-fill" id="cwProgressFill" style="width: <?= (int)round(($initialStep / 5) * 100) ?>%;"></div>
            </div>
        </div>

        <form method="POST" enctype="multipart/form-data" id="courseWizardForm" novalidate data-is-edit="<?= $isEdit ? '1' : '0' ?>" data-initial-step="<?= (int)$initialStep ?>" data-has-server-errors="<?= !empty($errors) ? '1' : '0' ?>" data-enroll-prefix="<?= e($globalEnrollPrefix) ?>" data-enroll-year="<?= e($currentYear) ?>" data-enroll-serial="<?= (int)$nextCourseSample ?>">
            <?= csrfField() ?>
            <input type="hidden" name="save_course" value="1" />
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $courseId ?>" />
            <?php endif; ?>
            <input type="hidden" name="show_fees" value="<?= e($showFeesVal) ?>" />
            <input type="hidden" name="syllabus_mode" id="cwSyllabusModeInput" value="<?= e($syllabusMode) ?>" />

            <!-- Client-side step validation banner -->
            <div id="cwClientAlert" class="hidden mb-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800" role="alert"></div>

            <!-- ══════════════════ STEP 1: BASIC INFORMATION ══════════════════ -->
            <section class="cw-step-panel cw-step-card" id="cwStep1" data-step="1" <?= $initialStep === 1 ? '' : 'hidden' ?>>
                <div class="mb-5 pb-3 border-b border-slate-100">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-sky-700 mb-0.5">Step 1 of 5</div>
                    <h2 class="cw-step-heading">Basic Information</h2>
                    <p class="text-xs text-slate-500 mt-1 mb-0">Enter the course name, category, short code for enrollment numbers, and duration.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                    <div class="md:col-span-7">
                        <label class="form-label" for="courseTitleInput">Course Name <span class="text-rose-600">*</span></label>
                        <input
                            type="text"
                            id="courseTitleInput"
                            name="title"
                            class="form-control<?= isset($fieldErrors['title']) ? ' cw-invalid' : '' ?>"
                            required
                            maxlength="200"
                            value="<?= e($form['title']) ?>"
                            placeholder="e.g. Python Programming Mastery"
                        />
                        <p class="mt-1 text-[11px] text-slate-500 mb-0">Displayed on course cards, the syllabus page, and certificates.</p>
                        <span class="cw-field-error<?= isset($fieldErrors['title']) ? '' : ' hidden' ?>" data-error-for="title"><?= e((string)($fieldErrors['title'] ?? '')) ?></span>
                    </div>

                    <div class="md:col-span-5">
                        <label class="form-label" for="courseCategoryInput">Course Category <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <select id="courseCategoryInput" name="category_id" class="form-select<?= isset($fieldErrors['category_id']) ? ' cw-invalid' : '' ?>">
                            <option value="">Uncategorized</option>
                            <?php foreach ($allCategories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= (string)($form['category_id'] ?? '') === (string)$cat['id'] ? 'selected' : '' ?>>
                                    <?= e((string)$cat['name']) ?><?= (int)$cat['status'] === 0 ? ' (Hidden)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-[11px] text-slate-500 mb-0">Helps students filter courses on the website.</p>
                        <span class="cw-field-error<?= isset($fieldErrors['category_id']) ? '' : ' hidden' ?>" data-error-for="category_id"><?= e((string)($fieldErrors['category_id'] ?? '')) ?></span>
                    </div>

                    <div class="md:col-span-6">
                        <label class="form-label flex items-center justify-between gap-2" for="courseShortCodeInput">
                            <span>Course Short Code <span class="text-rose-600">*</span></span>
                            <?php if ($needsShortCode): ?>
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Needs short code</span>
                            <?php endif; ?>
                        </label>
                        <input
                            type="text"
                            id="courseShortCodeInput"
                            name="course_code"
                            class="form-control font-mono uppercase font-bold<?= isset($fieldErrors['course_code']) ? ' cw-invalid' : '' ?>"
                            required
                            maxlength="50"
                            pattern="[A-Za-z0-9\-]{1,50}"
                            value="<?= e($form['course_code']) ?>"
                            placeholder="e.g. PY, CPP, C, JAVA, WD, FSD"
                            data-prefix="<?= e($globalEnrollPrefix) ?>"
                            data-year="<?= e($currentYear) ?>"
                            data-next-serial="<?= (int)$nextCourseSample ?>"
                        />
                        <p class="mt-1 text-[11px] leading-snug text-slate-500 mb-0">
                            Enter a short code for enrollment numbers. Example: Python = <strong>PY</strong>, C++ = <strong>CPP</strong>.
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50/80 px-3 py-2 text-xs text-[#0B1F3A]">
                            <i class="fas fa-hashtag text-sky-600"></i>
                            <span>Next enrollment preview:</span>
                            <strong id="courseCodePreview" class="font-mono text-sky-900">
                                <?php
                                    $previewCode = (!$needsShortCode && trim((string)$form['course_code']) !== '')
                                        ? strtoupper(trim((string)$form['course_code']))
                                        : 'CODE';
                                    $pfxLabel = $globalEnrollPrefix !== '' ? $globalEnrollPrefix : 'PREFIX';
                                    echo e($pfxLabel . '/' . $currentYear . '/' . $previewCode . '/' . $nextCourseSample);
                                ?>
                            </strong>
                        </div>
                        <p class="mt-1 text-[10.5px] text-slate-400 mb-0">
                            <?= $isEdit
                                ? 'Changing this code will not affect previously generated enrollment numbers or reset this course counter.'
                                : 'Uses your configured enrollment prefix. Starting serial can be adjusted anytime under Certificate Number Settings.' ?>
                        </p>
                        <span class="cw-field-error<?= isset($fieldErrors['course_code']) ? '' : ' hidden' ?>" data-error-for="course_code"><?= e((string)($fieldErrors['course_code'] ?? '')) ?></span>
                    </div>

                    <div class="md:col-span-6">
                        <label class="form-label" for="courseDurationInput">Course Duration <span class="text-rose-600">*</span></label>
                        <input
                            type="text"
                            id="courseDurationInput"
                            name="duration"
                            class="form-control<?= isset($fieldErrors['duration']) ? ' cw-invalid' : '' ?>"
                            required
                            maxlength="100"
                            value="<?= e($form['duration']) ?>"
                            placeholder="e.g. 16 Weeks / 6 Months"
                        />
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <?php foreach (['4 Weeks', '8 Weeks', '3 Months', '6 Months', '1 Year'] as $durPreset): ?>
                                <button type="button" class="cw-quick-chip js-dur-chip" data-value="<?= e($durPreset) ?>"><?= e($durPreset) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <span class="cw-field-error<?= isset($fieldErrors['duration']) ? '' : ' hidden' ?>" data-error-for="duration"><?= e((string)($fieldErrors['duration'] ?? '')) ?></span>
                    </div>
                </div>
            </section>

            <!-- ══════════════════ STEP 2: COURSE DETAILS ══════════════════ -->
            <section class="cw-step-panel cw-step-card" id="cwStep2" data-step="2" <?= $initialStep === 2 ? '' : 'hidden' ?>>
                <div class="mb-5 pb-3 border-b border-slate-100">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-sky-700 mb-0.5">Step 2 of 5</div>
                    <h2 class="cw-step-heading">Course Details</h2>
                    <p class="text-xs text-slate-500 mt-1 mb-0">Write a clear short summary, specify who can join, and upload a course thumbnail image.</p>
                </div>

                <div class="space-y-5">
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                            <label class="form-label !mb-0" for="shortDescInput">Short Description <span class="text-rose-600">*</span></label>
                            <small id="shortDescCounter" class="text-xs font-semibold text-slate-500 font-mono">0 / 500</small>
                        </div>
                        <textarea
                            name="short_description"
                            id="shortDescInput"
                            rows="4"
                            required
                            maxlength="500"
                            class="form-control<?= isset($fieldErrors['short_description']) ? ' cw-invalid' : '' ?>"
                            placeholder="Briefly explain what students will learn and build in this course (2–3 sentences work best)."
                        ><?= e($form['short_description']) ?></textarea>
                        <p class="mt-1 text-[11px] text-slate-500 mb-0">Shown on homepage course cards and directly under the title on the syllabus page.</p>
                        <span class="cw-field-error<?= isset($fieldErrors['short_description']) ? '' : ' hidden' ?>" data-error-for="short_description"><?= e((string)($fieldErrors['short_description'] ?? '')) ?></span>
                    </div>

                    <div>
                        <label class="form-label" for="courseEligibilityInput">Eligibility <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <input
                            type="text"
                            id="courseEligibilityInput"
                            name="eligibility"
                            maxlength="255"
                            class="form-control<?= isset($fieldErrors['eligibility']) ? ' cw-invalid' : '' ?>"
                            value="<?= e($form['eligibility']) ?>"
                            placeholder="e.g. Any graduate, B.Tech / BCA / MCA / Diploma students, or beginners"
                        />
                        <p class="mt-1 text-[11px] text-slate-500 mb-0">Helps students quickly see if this course is right for them.</p>
                        <span class="cw-field-error<?= isset($fieldErrors['eligibility']) ? '' : ' hidden' ?>" data-error-for="eligibility"><?= e((string)($fieldErrors['eligibility'] ?? '')) ?></span>
                    </div>

                    <div>
                        <label class="form-label" for="courseThumbInput">
                            Course Thumbnail <span class="text-slate-400 font-normal">(Optional &bull; <?= $isEdit ? 'Leave unchanged to keep current image' : 'JPG, PNG, or WEBP, max 2 MB' ?>)</span>
                        </label>
                        <input
                            type="file"
                            name="thumbnail"
                            id="courseThumbInput"
                            class="sr-only"
                            tabindex="-1"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            data-existing-src="<?= e($currentThumbUrl) ?>"
                        />
                        <div
                            id="courseThumbDropZone"
                            class="acesd-dz<?= $currentThumbUrl !== '' ? ' has-file' : '' ?><?= isset($fieldErrors['thumbnail']) ? ' is-invalid' : '' ?>"
                            role="button"
                            tabindex="0"
                            aria-label="Drag and drop course thumbnail here or press Enter to browse"
                        >
                            <div id="courseThumbEmpty" class="<?= $currentThumbUrl !== '' ? 'hidden' : '' ?>">
                                <div class="acesd-dz-icon">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                </div>
                                <p id="courseThumbDropTitle" class="acesd-dz-title">Drag &amp; drop course thumbnail here</p>
                                <p class="acesd-dz-sub">or <span class="acesd-dz-browse">browse from your device</span></p>
                                <div class="acesd-dz-chips">
                                    <span class="acesd-dz-chip acesd-dz-chip--rec">JPG</span>
                                    <span class="acesd-dz-chip">PNG</span>
                                    <span class="acesd-dz-chip">WEBP</span>
                                    <span class="acesd-dz-chip">Max 2 MB</span>
                                </div>
                            </div>

                            <div id="courseThumbPreviewWrap" class="<?= $currentThumbUrl !== '' ? '' : 'hidden' ?>">
                                <div class="acesd-dz-stage">
                                    <img id="courseThumbPreview" src="<?= e($currentThumbUrl) ?>" alt="Course thumbnail preview" class="is-cover-photo" />
                                </div>
                                <div class="acesd-dz-meta">
                                    <div class="min-w-0 flex-1">
                                        <div id="courseThumbName" class="acesd-dz-filename"><?= $currentThumbUrl !== '' ? 'Current Course Thumbnail' : '' ?></div>
                                        <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                            <span id="courseThumbStatus" class="acesd-dz-badge <?= $currentThumbUrl !== '' ? 'acesd-dz-badge--saved' : 'acesd-dz-badge--ready' ?>">
                                                <?= $currentThumbUrl !== '' ? 'Saved Thumbnail' : 'Ready to upload' ?>
                                            </span>
                                            <span id="courseThumbSize" class="acesd-dz-fileinfo<?= $currentThumbUrl !== '' ? ' hidden' : '' ?>"></span>
                                        </div>
                                    </div>
                                    <div class="acesd-dz-actions">
                                        <button type="button" id="courseThumbChangeBtn" class="acesd-dz-act">
                                            <i class="fas fa-sync-alt"></i><span>Change</span>
                                        </button>
                                        <button type="button" id="courseThumbRemoveBtn" class="acesd-dz-act acesd-dz-act--remove<?= $currentThumbUrl !== '' ? ' hidden' : '' ?>">
                                            <i class="fas fa-times"></i><span>Remove</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p id="courseThumbErr" class="<?= isset($fieldErrors['thumbnail']) ? '' : 'hidden ' ?>mt-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 mb-0" role="alert"><?= e((string)($fieldErrors['thumbnail'] ?? '')) ?></p>
                    </div>
                </div>
            </section>

            <!-- ══════════════════ STEP 3: COURSE SYLLABUS ══════════════════ -->
            <section class="cw-step-panel cw-step-card" id="cwStep3" data-step="3" <?= $initialStep === 3 ? '' : 'hidden' ?>>
                <div class="mb-5 pb-3 border-b border-slate-100 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-sky-700 mb-0.5">Step 3 of 5</div>
                        <h2 class="cw-step-heading">Course Syllabus</h2>
                        <p class="text-xs text-slate-500 mt-1 mb-0">Build your modules and topics visually — no special formatting or coding needed.</p>
                    </div>
                    <div class="cw-mode-switch" role="tablist" aria-label="Syllabus editing mode">
                        <button type="button" class="cw-mode-btn<?= $syllabusMode === 'visual' ? ' is-active' : '' ?>" id="cwModeVisualBtn" data-mode="visual">
                            <i class="fas fa-layer-group mr-1"></i> Visual Builder
                        </button>
                        <button type="button" class="cw-mode-btn<?= $syllabusMode === 'text' ? ' is-active' : '' ?>" id="cwModeTextBtn" data-mode="text">
                            <i class="fas fa-align-left mr-1"></i> Plain Text
                        </button>
                    </div>
                </div>

                <!-- Visual Module Builder -->
                <div id="cwVisualSyllabusWrap" class="<?= $syllabusMode === 'visual' ? '' : 'hidden' ?> space-y-3">
                    <div id="cwModulesContainer" class="space-y-3">
                        <?php foreach ($syllabusModules as $mIdx => $mod):
                            $mTitle  = (string)($mod['title'] ?? '');
                            $mDesc   = (string)($mod['description'] ?? '');
                            $mTopics = is_array($mod['topics'] ?? null) && !empty($mod['topics']) ? array_values($mod['topics']) : [''];
                        ?>
                        <div class="cw-mod-card" data-mod-index="<?= (int)$mIdx ?>">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <span class="cw-mod-badge inline-flex items-center gap-1.5 rounded-full bg-[#0B1F3A] px-2.5 py-1 text-[11px] font-bold text-white">
                                    Module <?= (int)$mIdx + 1 ?>
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <button type="button" class="acesd-dz-act js-mod-up" title="Move module up" aria-label="Move module up"><i class="fas fa-arrow-up"></i></button>
                                    <button type="button" class="acesd-dz-act js-mod-down" title="Move module down" aria-label="Move module down"><i class="fas fa-arrow-down"></i></button>
                                    <button type="button" class="acesd-dz-act acesd-dz-act--remove js-mod-remove" title="Remove module" aria-label="Remove module"><i class="fas fa-trash"></i><span class="hidden sm:inline">Remove</span></button>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 mb-3">
                                <div class="md:col-span-5">
                                    <label class="form-label text-[11px]">Module Name</label>
                                    <input type="text" data-field="mod-title" name="syllabus_modules[<?= (int)$mIdx ?>][title]" value="<?= e($mTitle) ?>" class="form-control" placeholder="e.g. Python Basics" />
                                </div>
                                <div class="md:col-span-7">
                                    <label class="form-label text-[11px]">Short Description <span class="text-slate-400 font-normal">(Optional)</span></label>
                                    <input type="text" data-field="mod-desc" name="syllabus_modules[<?= (int)$mIdx ?>][description]" value="<?= e($mDesc) ?>" class="form-control" placeholder="Brief summary of what students learn here" />
                                </div>
                            </div>
                            <div>
                                <label class="form-label text-[11px] mb-1.5">Topics / Lessons</label>
                                <div class="cw-topics-list space-y-2">
                                    <?php foreach ($mTopics as $tVal): ?>
                                    <div class="cw-topic-row flex items-center gap-2">
                                        <i class="fas fa-grip-lines text-slate-300 text-xs shrink-0"></i>
                                        <input type="text" data-field="mod-topic" name="syllabus_modules[<?= (int)$mIdx ?>][topics][]" value="<?= e((string)$tVal) ?>" class="form-control flex-1" placeholder="e.g. Variables, Data Types &amp; Loops" />
                                        <button type="button" class="acesd-dz-act acesd-dz-act--remove js-topic-remove" aria-label="Remove topic"><i class="fas fa-times"></i></button>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button" class="mt-2 inline-flex items-center gap-1.5 rounded-lg border border-dashed border-sky-300 bg-sky-50/60 px-3 py-1.5 text-xs font-bold text-sky-800 hover:bg-sky-100 js-topic-add">
                                    <i class="fas fa-plus"></i> Add Topic
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div id="cwModulesEmptyHint" class="<?= empty($syllabusModules) ? '' : 'hidden ' ?>rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/80 p-6 text-center">
                        <i class="fas fa-layer-group text-2xl text-slate-300 mb-2 block"></i>
                        <div class="text-sm font-bold text-slate-700">No modules added yet</div>
                        <p class="text-xs text-slate-500 mt-0.5 mb-3">Click below to add your first module and topics.</p>
                        <button type="button" class="cw-btn-primary text-xs !min-h-[40px] !py-2 !px-4 js-mod-add">
                            <i class="fas fa-plus"></i> Add First Module
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <button type="button" class="btn btn-outline-primary btn-sm js-mod-add" style="min-height:40px;">
                            <i class="fas fa-plus mr-1"></i> Add Another Module
                        </button>
                        <button type="button" id="cwToggleSylPreviewBtn" class="btn btn-outline-secondary btn-sm" style="min-height:40px;">
                            <i class="fas fa-eye mr-1"></i> Live Syllabus Preview
                        </button>
                    </div>
                </div>

                <!-- Plain Text Syllabus Fallback / Direct Edit Mode (preserves legacy content safely) -->
                <div id="cwTextSyllabusWrap" class="<?= $syllabusMode === 'text' ? '' : 'hidden' ?> space-y-2.5">
                    <?php if ($syllabusMode === 'text' && trim((string)$form['full_syllabus']) !== ''): ?>
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                            <i class="fas fa-shield-alt mr-1"></i>
                            <strong>Existing syllabus preserved safely.</strong> Your current syllabus text does not use module headings, so it is shown in Plain Text mode so nothing is lost.
                        </div>
                    <?php endif; ?>
                    <textarea
                        name="full_syllabus"
                        id="fullSyllabusInput"
                        class="form-control text-xs font-mono<?= isset($fieldErrors['full_syllabus']) ? ' cw-invalid' : '' ?>"
                        rows="8"
                        placeholder="Module 1: Core Foundations&#10;Brief overview of this module.&#10;- Topic 1&#10;- Topic 2"
                    ><?= e($form['full_syllabus']) ?></textarea>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] text-slate-500">Use lines like <code>Module 1: Title</code> and <code>- Topic</code> to auto-build accordions on the syllabus page.</span>
                        <button type="button" id="cwToggleSylPreviewBtnText" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-eye mr-1"></i> Live Syllabus Preview
                        </button>
                    </div>
                </div>

                <span class="cw-field-error<?= isset($fieldErrors['full_syllabus']) ? '' : ' hidden' ?>" data-error-for="full_syllabus"><?= e((string)($fieldErrors['full_syllabus'] ?? '')) ?></span>

                <!-- Live Syllabus Accordion Preview -->
                <div id="fullSyllabusPreview" class="hidden mt-4 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs"></div>

                <!-- Program Highlights -->
                <div class="mt-6 pt-5 border-t border-slate-200">
                    <div class="mb-2">
                        <h3 class="text-sm font-bold text-[#0B1F3A] m-0">Program Highlights ("What You Will Gain")</h3>
                        <p class="text-xs text-slate-500 mt-0.5 mb-0">Optional bullet points displayed on the syllabus page.</p>
                    </div>
                    <div class="flex flex-wrap gap-1.5 mb-3">
                        <span class="text-xs text-slate-400 self-center mr-0.5">Quick add:</span>
                        <button type="button" class="cw-quick-chip quick-include-chip" data-text="Live Interactive Coding Classes + HD Recordings">+ Live Classes</button>
                        <button type="button" class="cw-quick-chip quick-include-chip" data-text="Hands-On Assignments &amp; Capstone Project">+ Capstone Project</button>
                        <button type="button" class="cw-quick-chip quick-include-chip" data-text="1-on-1 Doubt Resolution &amp; Code Reviews">+ Doubt Reviews</button>
                        <button type="button" class="cw-quick-chip quick-include-chip" data-text="Official ACESD Graded Certificate">+ ACESD Certificate</button>
                    </div>
                    <div id="includesContainer" class="space-y-2">
                        <?php foreach ($submittedIncs as $idx => $val): ?>
                        <div class="flex gap-2 include-row">
                            <input type="text" name="includes[]" class="form-control flex-1" value="<?= e((string)$val) ?>" placeholder="e.g. Practical Lab Projects &amp; Assessment" />
                            <?php if ($idx === 0): ?>
                                <button type="button" class="btn btn-outline-secondary" id="addIncludeBtn" aria-label="Add highlight"><i class="fas fa-plus"></i></button>
                            <?php else: ?>
                                <button type="button" class="btn btn-danger remove-include-btn" aria-label="Remove highlight"><i class="fas fa-times"></i></button>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Advanced Syllabus Options (Expandable) -->
                <div class="mt-5 space-y-3">
                    <details class="cw-details-box" <?= !empty($submittedRoad) ? 'open' : '' ?>>
                        <summary>
                            <span><i class="fas fa-diagram-project text-sky-700 mr-1.5"></i> Optional: Learning Roadmap Flowchart</span>
                        </summary>
                        <div class="cw-details-body space-y-3">
                            <p class="text-xs text-slate-500 mb-0">Add milestone stages to show a visual learning flowchart on the syllabus page. Leave empty to auto-derive from your modules.</p>
                            <div id="roadmapBuilder" class="space-y-2.5">
                                <?php foreach ($submittedRoad as $rIdx => $rStep): ?>
                                <div class="roadmap-step-row grid grid-cols-1 md:grid-cols-12 gap-2.5 items-start rounded-2xl border border-slate-200 bg-white p-3">
                                    <div class="md:col-span-3">
                                        <label class="form-label text-[11px]">Stage / Phase</label>
                                        <input type="text" data-field="rm-phase" name="roadmap[<?= (int)$rIdx ?>][phase]" class="form-control" maxlength="60" value="<?= e((string)($rStep['phase'] ?? '')) ?>" placeholder="Stage 01" />
                                    </div>
                                    <div class="md:col-span-4">
                                        <label class="form-label text-[11px]">Milestone Title</label>
                                        <input type="text" data-field="rm-title" name="roadmap[<?= (int)$rIdx ?>][title]" class="form-control" maxlength="160" value="<?= e((string)($rStep['title'] ?? '')) ?>" placeholder="Core Foundations" />
                                    </div>
                                    <div class="md:col-span-3">
                                        <label class="form-label text-[11px]">Key Outcome</label>
                                        <input type="text" data-field="rm-summary" name="roadmap[<?= (int)$rIdx ?>][summary]" class="form-control" maxlength="400" value="<?= e((string)($rStep['summary'] ?? '')) ?>" placeholder="What learners build" />
                                    </div>
                                    <div class="md:col-span-2 flex gap-1 md:justify-end md:pt-6">
                                        <button type="button" class="btn btn-outline-secondary btn-sm move-rm-up-btn" aria-label="Move stage up"><i class="fas fa-arrow-up"></i></button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm move-rm-down-btn" aria-label="Move stage down"><i class="fas fa-arrow-down"></i></button>
                                        <button type="button" class="btn btn-danger btn-sm remove-roadmap-step-btn" aria-label="Remove stage"><i class="fas fa-times"></i></button>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div id="roadmapEmptyHint" class="<?= empty($submittedRoad) ? '' : 'hidden ' ?>text-xs text-slate-500 italic">No custom roadmap stages added.</div>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" id="addRoadmapStepBtn" class="btn btn-outline-primary btn-sm"><i class="fas fa-plus mr-1"></i> Add Stage</button>
                                <button type="button" id="autoGenRoadmapBtn" class="btn btn-outline-secondary btn-sm"><i class="fas fa-wand-magic-sparkles mr-1"></i> Generate from Modules</button>
                                <button type="button" id="toggleRoadmapPreviewBtn" class="btn btn-outline-secondary btn-sm"><i class="fas fa-eye mr-1"></i> Preview Flowchart</button>
                            </div>
                            <div id="formFlowchartPreview" class="hidden rounded-2xl border border-slate-200 bg-slate-50 overflow-hidden"></div>
                        </div>
                    </details>

                    <details class="cw-details-box" <?= ($existingPdf !== '' || isset($fieldErrors['syllabus'])) ? 'open' : '' ?>>
                        <summary>
                            <span><i class="fas fa-file-pdf text-rose-600 mr-1.5"></i> Optional: Official Syllabus PDF Upload</span>
                        </summary>
                        <div class="cw-details-body">
                            <input type="file" name="syllabus" id="courseSyllabusPdfInput" class="form-control<?= isset($fieldErrors['syllabus']) ? ' cw-invalid' : '' ?>" accept="application/pdf,.pdf" />
                            <p class="text-[11px] text-slate-500 mt-1.5 mb-0">Max 10 MB PDF. If omitted, the website automatically provides a printable syllabus summary.</p>
                            <?php if ($existingPdf !== ''): ?>
                                <div class="mt-2 text-xs font-semibold text-slate-700"><i class="fas fa-check-circle text-emerald-600 mr-1"></i> Current PDF: <?= e($existingPdf) ?></div>
                            <?php endif; ?>
                            <span class="cw-field-error<?= isset($fieldErrors['syllabus']) ? '' : ' hidden' ?>" data-error-for="syllabus"><?= e((string)($fieldErrors['syllabus'] ?? '')) ?></span>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ══════════════════ STEP 4: FEES & SETTINGS ══════════════════ -->
            <section class="cw-step-panel cw-step-card" id="cwStep4" data-step="4" <?= $initialStep === 4 ? '' : 'hidden' ?>>
                <div class="mb-5 pb-3 border-b border-slate-100">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-sky-700 mb-0.5">Step 4 of 5</div>
                    <h2 class="cw-step-heading">Fees &amp; Settings</h2>
                    <p class="text-xs text-slate-500 mt-1 mb-0">Set optional course fees, choose whether the course is Active or Inactive, and configure start date.</p>
                </div>

                <div class="mb-5 rounded-xl border border-sky-200 bg-sky-50/70 px-3.5 py-2.5 text-xs text-[#0B1F3A]">
                    <i class="fas fa-info-circle text-sky-600 mr-1"></i>
                    <strong>Note:</strong> These are <strong>course fees</strong> only. Certificate fees are managed separately under Institute &amp; Certificate Payment rules.
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                    <div class="md:col-span-6">
                        <label class="form-label" for="origPriceInput">Original Course Fee (&#8377;) <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <input
                            type="number"
                            id="origPriceInput"
                            name="original_price"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            class="form-control font-mono font-semibold<?= isset($fieldErrors['original_price']) ? ' cw-invalid' : '' ?>"
                            value="<?= e($form['original_price']) ?>"
                            placeholder="0.00"
                        />
                        <span class="cw-field-error<?= isset($fieldErrors['original_price']) ? '' : ' hidden' ?>" data-error-for="original_price"><?= e((string)($fieldErrors['original_price'] ?? '')) ?></span>
                    </div>

                    <div class="md:col-span-6">
                        <label class="form-label" for="discPriceInput">Discounted Course Fee (&#8377;) <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <input
                            type="number"
                            id="discPriceInput"
                            name="discount_price"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            class="form-control font-mono font-semibold<?= isset($fieldErrors['discount_price']) ? ' cw-invalid' : '' ?>"
                            value="<?= e($form['discount_price']) ?>"
                            placeholder="0.00"
                        />
                        <p class="mt-1 text-[11px] text-slate-500 mb-0">Leave blank or 0 if no discount applies.</p>
                        <span class="cw-field-error<?= isset($fieldErrors['discount_price']) ? '' : ' hidden' ?>" data-error-for="discount_price"><?= e((string)($fieldErrors['discount_price'] ?? '')) ?></span>
                    </div>

                    <div class="md:col-span-12">
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Live Fee Preview</span>
                            <div id="feePreviewText" class="text-sm text-[#0B1F3A]">Enter fees above to preview savings</div>
                        </div>
                    </div>

                    <div class="md:col-span-12 pt-1">
                        <label class="form-label mb-2">Course Status <span class="text-rose-600">*</span></label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" id="cwStatusCards">
                            <label class="cw-status-option<?= (string)$form['status'] === '1' ? ' is-selected' : '' ?>">
                                <input type="radio" name="status" value="1" class="mt-1" <?= (string)$form['status'] === '1' ? 'checked' : '' ?> />
                                <span>
                                    <span class="block text-sm font-bold text-[#0B1F3A]"><i class="fas fa-circle-check text-emerald-600 mr-1"></i> Active</span>
                                    <span class="block text-xs text-slate-500 mt-0.5">Visible to students on the website and open for enrollment.</span>
                                </span>
                            </label>
                            <label class="cw-status-option<?= (string)$form['status'] === '0' ? ' is-selected' : '' ?>">
                                <input type="radio" name="status" value="0" class="mt-1" <?= (string)$form['status'] === '0' ? 'checked' : '' ?> />
                                <span>
                                    <span class="block text-sm font-bold text-[#0B1F3A]"><i class="fas fa-eye-slash text-amber-600 mr-1"></i> Inactive (Hidden)</span>
                                    <span class="block text-xs text-slate-500 mt-0.5">Saved safely as a draft and hidden from public pages.</span>
                                </span>
                            </label>
                        </div>
                        <span class="cw-field-error<?= isset($fieldErrors['status']) ? '' : ' hidden' ?>" data-error-for="status"><?= e((string)($fieldErrors['status'] ?? '')) ?></span>
                    </div>

                    <div class="md:col-span-6">
                        <label class="form-label" for="courseStartDateInput">Batch Start Date <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <input
                            type="date"
                            id="courseStartDateInput"
                            name="start_date"
                            class="form-control<?= isset($fieldErrors['start_date']) ? ' cw-invalid' : '' ?>"
                            value="<?= e($form['start_date']) ?>"
                        />
                        <span class="cw-field-error<?= isset($fieldErrors['start_date']) ? '' : ' hidden' ?>" data-error-for="start_date"><?= e((string)($fieldErrors['start_date'] ?? '')) ?></span>
                    </div>

                    <div class="md:col-span-12 pt-1">
                        <details class="cw-details-box" <?= isset($fieldErrors['display_order']) ? 'open' : '' ?>>
                            <summary>
                                <span><i class="fas fa-sliders text-slate-600 mr-1.5"></i> Advanced Settings</span>
                            </summary>
                            <div class="cw-details-body">
                                <div class="max-w-xs">
                                    <label class="form-label" for="courseDisplayOrderInput">Display Order</label>
                                    <input
                                        type="number"
                                        id="courseDisplayOrderInput"
                                        name="display_order"
                                        step="1"
                                        class="form-control font-mono<?= isset($fieldErrors['display_order']) ? ' cw-invalid' : '' ?>"
                                        value="<?= e($form['display_order']) ?>"
                                    />
                                    <p class="mt-1 text-[11px] text-slate-500 mb-0">Lower numbers appear first on the courses page (default: 0).</p>
                                    <span class="cw-field-error<?= isset($fieldErrors['display_order']) ? '' : ' hidden' ?>" data-error-for="display_order"><?= e((string)($fieldErrors['display_order'] ?? '')) ?></span>
                                </div>
                            </div>
                        </details>
                    </div>
                </div>
            </section>

            <!-- ══════════════════ STEP 5: REVIEW & SAVE ══════════════════ -->
            <section class="cw-step-panel cw-step-card" id="cwStep5" data-step="5" <?= $initialStep === 5 ? '' : 'hidden' ?>>
                <div class="mb-5 pb-3 border-b border-slate-100">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 mb-0.5">Step 5 of 5</div>
                    <h2 class="cw-step-heading">Review &amp; Save</h2>
                    <p class="text-xs text-slate-500 mt-1 mb-0">Double-check everything below before clicking <strong><?= e($submitLabel) ?></strong>. Nothing is saved until you confirm.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Review 1: Basic Info -->
                    <div class="cw-review-card">
                        <div class="cw-review-head">
                            <h3 class="text-sm font-bold text-[#0B1F3A] m-0"><i class="fas fa-circle-info text-sky-600 mr-1.5"></i> Basic Information</h3>
                            <button type="button" class="acesd-dz-act js-cw-jump" data-jump-step="1"><i class="fas fa-pen"></i><span>Edit</span></button>
                        </div>
                        <dl class="space-y-2 text-xs mb-0">
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Course Name</dt><dd id="revTitle" class="font-bold text-[#0B1F3A] text-right"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Category</dt><dd id="revCategory" class="text-slate-700 text-right"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Short Code</dt><dd id="revCode" class="font-mono font-bold text-[#0B1F3A] text-right"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Enrollment Preview</dt><dd id="revEnroll" class="font-mono text-sky-800 text-right"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Duration</dt><dd id="revDuration" class="text-slate-700 text-right"></dd></div>
                        </dl>
                    </div>

                    <!-- Review 2: Details & Thumbnail -->
                    <div class="cw-review-card">
                        <div class="cw-review-head">
                            <h3 class="text-sm font-bold text-[#0B1F3A] m-0"><i class="fas fa-image text-sky-600 mr-1.5"></i> Course Details</h3>
                            <button type="button" class="acesd-dz-act js-cw-jump" data-jump-step="2"><i class="fas fa-pen"></i><span>Edit</span></button>
                        </div>
                        <div class="flex items-start gap-3">
                            <div class="w-24 h-16 shrink-0 rounded-xl border border-slate-200 bg-white overflow-hidden flex items-center justify-center">
                                <img id="revThumbImg" src="<?= e($currentThumbUrl) ?>" alt="Course thumbnail" class="<?= $currentThumbUrl !== '' ? '' : 'hidden ' ?>w-full h-full object-cover" />
                                <i id="revThumbEmpty" class="fas fa-image text-slate-300 text-lg<?= $currentThumbUrl !== '' ? ' hidden' : '' ?>"></i>
                            </div>
                            <div class="min-w-0 flex-1 space-y-1.5 text-xs">
                                <div><span class="font-semibold text-slate-500 block">Description</span><p id="revDesc" class="text-slate-800 mb-0 line-clamp-3"></p></div>
                                <div><span class="font-semibold text-slate-500">Eligibility:</span> <span id="revEligibility" class="text-slate-700"></span></div>
                            </div>
                        </div>
                    </div>

                    <!-- Review 3: Syllabus -->
                    <div class="cw-review-card">
                        <div class="cw-review-head">
                            <h3 class="text-sm font-bold text-[#0B1F3A] m-0"><i class="fas fa-list-check text-sky-600 mr-1.5"></i> Syllabus &amp; Highlights</h3>
                            <button type="button" class="acesd-dz-act js-cw-jump" data-jump-step="3"><i class="fas fa-pen"></i><span>Edit</span></button>
                        </div>
                        <div class="space-y-2 text-xs">
                            <div id="revSyllabusSummary" class="font-semibold text-[#0B1F3A]"></div>
                            <ul id="revModuleList" class="pl-4 list-disc text-slate-600 space-y-0.5 mb-0"></ul>
                            <div class="pt-1 border-t border-slate-200 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-600">
                                <span id="revHighlightsCount"></span>
                                <span id="revRoadmapCount"></span>
                                <span id="revPdfInfo"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Review 4: Fees & Settings -->
                    <div class="cw-review-card">
                        <div class="cw-review-head">
                            <h3 class="text-sm font-bold text-[#0B1F3A] m-0"><i class="fas fa-indian-rupee-sign text-sky-600 mr-1.5"></i> Fees &amp; Settings</h3>
                            <button type="button" class="acesd-dz-act js-cw-jump" data-jump-step="4"><i class="fas fa-pen"></i><span>Edit</span></button>
                        </div>
                        <dl class="space-y-2 text-xs mb-0">
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Course Fee</dt><dd id="revFees" class="text-right font-bold text-[#0B1F3A]"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Status</dt><dd id="revStatus" class="text-right"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Batch Start Date</dt><dd id="revStartDate" class="text-right text-slate-700"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500 font-semibold">Display Order</dt><dd id="revOrder" class="text-right font-mono text-slate-700"></dd></div>
                        </dl>
                    </div>
                </div>

                <div class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50/80 px-4 py-3 text-xs text-emerald-900 flex items-center gap-2.5">
                    <i class="fas fa-check-circle text-emerald-600 text-base shrink-0"></i>
                    <span>Ready to save! Click <strong><?= e($submitLabel) ?></strong> below to store all course details safely.</span>
                </div>
            </section>

            <!-- Wizard Navigation Footer -->
            <div class="cw-nav-footer cw-js-only-nav">
                <div class="cw-nav-left flex items-center gap-2">
                    <a href="index.php" class="cw-btn-ghost js-cw-cancel">Cancel</a>
                    <button type="button" id="cwPrevBtn" class="cw-btn-ghost" <?= $initialStep <= 1 ? 'hidden' : '' ?>>
                        <i class="fas fa-arrow-left"></i><span>Previous</span>
                    </button>
                </div>
                <div class="cw-nav-right flex items-center gap-2">
                    <button type="button" id="cwNextBtn" class="cw-btn-primary" <?= $initialStep >= 5 ? 'hidden' : '' ?>>
                        <span>Next Step</span><i class="fas fa-arrow-right"></i>
                    </button>
                    <button type="submit" id="cwSubmitBtn" class="cw-btn-primary cw-btn-success" <?= $initialStep < 5 ? 'hidden' : '' ?>>
                        <i class="fas fa-check"></i><span><?= e($submitLabel) ?></span>
                    </button>
                </div>
            </div>

            <noscript>
                <div class="mt-4 flex gap-2">
                    <button type="submit" class="cw-btn-primary cw-btn-success cw-noscript-submit">
                        <i class="fas fa-save"></i><span><?= e($submitLabel) ?></span>
                    </button>
                    <a href="index.php" class="cw-btn-ghost">Cancel</a>
                </div>
            </noscript>
        </form>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script>
    (function() {
        const TOTAL_STEPS = 5;
        const STEP_META = <?= json_encode($wizardSteps, JSON_UNESCAPED_SLASHES) ?>;
        const EXISTING_THUMB_URL = <?= json_encode($currentThumbUrl, JSON_UNESCAPED_SLASHES) ?>;
        const EXISTING_PDF_NAME = <?= json_encode($existingPdf, JSON_UNESCAPED_SLASHES) ?>;

        const form = document.getElementById('courseWizardForm');
        if (!form) return;

        const IS_EDIT = form.dataset.isEdit === '1';
        const ENROLL_PREFIX = form.dataset.enrollPrefix || '';
        const ENROLL_YEAR = form.dataset.enrollYear || String(new Date().getFullYear());
        const ENROLL_SERIAL = form.dataset.enrollSerial || '1';

        const panels = Array.from(form.querySelectorAll('.cw-step-panel'));
        const tabBtns = Array.from(document.querySelectorAll('[data-step-tab]'));
        const mobDots = Array.from(document.querySelectorAll('[data-mob-dot]'));
        const mobStepNum = document.getElementById('cwMobStepNum');
        const mobStepTitle = document.getElementById('cwMobStepTitle');
        const mobPct = document.getElementById('cwMobPct');
        const progressFill = document.getElementById('cwProgressFill');
        const progressWrap = document.getElementById('cwProgressBarWrap');
        const prevBtn = document.getElementById('cwPrevBtn');
        const nextBtn = document.getElementById('cwNextBtn');
        const submitBtn = document.getElementById('cwSubmitBtn');
        const clientAlert = document.getElementById('cwClientAlert');

        let currentStep = parseInt(form.dataset.initialStep || '1', 10) || 1;
        let maxUnlocked = form.dataset.hasServerErrors === '1' ? Math.max(currentStep, 1) : 1;
        if (IS_EDIT) maxUnlocked = TOTAL_STEPS;
        let isDirty = false;
        let isSubmitting = false;
        let currentThumbPreviewUrl = EXISTING_THUMB_URL;

        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

        // Live character counter
        if (typeof adminInitCharCounter === 'function') {
            adminInitCharCounter('shortDescInput', 'shortDescCounter', 500);
        }

        // Dirty tracking
        const markDirty = () => { isDirty = true; };
        form.addEventListener('input', markDirty);
        form.addEventListener('change', markDirty);
        window.addEventListener('beforeunload', (e) => {
            if (isDirty && !isSubmitting) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
        document.querySelectorAll('.js-cw-cancel').forEach((link) => {
            link.addEventListener('click', (e) => {
                if (isDirty && !isSubmitting && !confirm('You have unsaved changes. Leave this page without saving?')) {
                    e.preventDefault();
                }
            });
        });

        // Prevent accidental submit on Enter in Steps 1–4
        form.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && currentStep < TOTAL_STEPS) {
                const tag = (e.target.tagName || '').toLowerCase();
                if (tag === 'input' && e.target.type !== 'submit' && e.target.type !== 'button') {
                    e.preventDefault();
                    goNext();
                }
            }
        });

        // ─── Enrollment Short Code Preview ───
        const codeInput = document.getElementById('courseShortCodeInput');
        const codePreview = document.getElementById('courseCodePreview');
        const getEnrollmentPreview = () => {
            const pfx = ENROLL_PREFIX || 'PREFIX';
            const raw = (codeInput?.value || '').toUpperCase().replace(/[^A-Z0-9\-]/g, '');
            return `${pfx}/${ENROLL_YEAR}/${raw || 'CODE'}/${ENROLL_SERIAL}`;
        };
        const syncShortCode = () => {
            if (!codeInput) return;
            const raw = codeInput.value.toUpperCase().replace(/[^A-Z0-9\-]/g, '');
            if (codeInput.value !== raw) {
                const pos = codeInput.selectionStart;
                codeInput.value = raw;
                if (typeof pos === 'number') { try { codeInput.setSelectionRange(pos, pos); } catch {} }
            }
            if (codePreview) codePreview.textContent = getEnrollmentPreview();
        };
        codeInput?.addEventListener('input', syncShortCode);
        codeInput?.addEventListener('blur', syncShortCode);
        syncShortCode();

        // Duration quick chips
        document.querySelectorAll('.js-dur-chip').forEach((btn) => {
            btn.addEventListener('click', () => {
                const durEl = document.getElementById('courseDurationInput');
                if (durEl) {
                    durEl.value = btn.getAttribute('data-value') || '';
                    durEl.dispatchEvent(new Event('input', { bubbles: true }));
                    clearFieldError('duration');
                }
            });
        });

        // Status card highlight sync
        const syncStatusCards = () => {
            document.querySelectorAll('#cwStatusCards .cw-status-option').forEach((lbl) => {
                const r = lbl.querySelector('input[type="radio"]');
                lbl.classList.toggle('is-selected', Boolean(r && r.checked));
            });
        };
        document.querySelectorAll('#cwStatusCards input[type="radio"]').forEach((r) => r.addEventListener('change', syncStatusCards));
        syncStatusCards();

        // ─── Drag & Drop Thumbnail Upload ───
        const thumbInput = document.getElementById('courseThumbInput');
        const thumbZone = document.getElementById('courseThumbDropZone');
        const thumbEmpty = document.getElementById('courseThumbEmpty');
        const thumbDropTitle = document.getElementById('courseThumbDropTitle');
        const thumbPreviewWrap = document.getElementById('courseThumbPreviewWrap');
        const thumbImg = document.getElementById('courseThumbPreview');
        const thumbName = document.getElementById('courseThumbName');
        const thumbSize = document.getElementById('courseThumbSize');
        const thumbStatus = document.getElementById('courseThumbStatus');
        const thumbChangeBtn = document.getElementById('courseThumbChangeBtn');
        const thumbRemoveBtn = document.getElementById('courseThumbRemoveBtn');
        const thumbErr = document.getElementById('courseThumbErr');
        let thumbObjUrl = null;
        let thumbDragDepth = 0;

        const fmtBytes = (b) => b < 1024 ? `${b} B` : (b < 1048576 ? `${(b / 1024).toFixed(1)} KB` : `${(b / 1048576).toFixed(2)} MB`);
        const showThumbErr = (m) => { if (thumbErr) { thumbErr.textContent = m; thumbErr.classList.remove('hidden'); } thumbZone?.classList.add('is-invalid'); };
        const clearThumbErr = () => { if (thumbErr) { thumbErr.textContent = ''; thumbErr.classList.add('hidden'); } thumbZone?.classList.remove('is-invalid'); };

        const restoreThumb = () => {
            if (thumbObjUrl) { URL.revokeObjectURL(thumbObjUrl); thumbObjUrl = null; }
            if (thumbInput) thumbInput.value = '';
            currentThumbPreviewUrl = EXISTING_THUMB_URL;
            if (EXISTING_THUMB_URL) {
                if (thumbImg) { thumbImg.onload = null; thumbImg.src = EXISTING_THUMB_URL; }
                if (thumbName) thumbName.textContent = 'Current Course Thumbnail';
                if (thumbStatus) { thumbStatus.textContent = 'Saved Thumbnail'; thumbStatus.className = 'acesd-dz-badge acesd-dz-badge--saved'; }
                thumbSize?.classList.add('hidden');
                thumbRemoveBtn?.classList.add('hidden');
                thumbEmpty?.classList.add('hidden');
                thumbPreviewWrap?.classList.remove('hidden');
                thumbZone?.classList.add('has-file');
            } else {
                if (thumbImg) { thumbImg.onload = null; thumbImg.removeAttribute('src'); }
                if (thumbName) thumbName.textContent = '';
                thumbSize?.classList.add('hidden');
                if (thumbDropTitle) thumbDropTitle.textContent = 'Drag & drop course thumbnail here';
                thumbPreviewWrap?.classList.add('hidden');
                thumbEmpty?.classList.remove('hidden');
                thumbZone?.classList.remove('has-file');
            }
            thumbZone?.classList.remove('is-dragover');
        };

        const handleThumbFile = (file, assign) => {
            clearThumbErr();
            if (!file) { restoreThumb(); return; }
            const okTypes = ['image/jpeg', 'image/png', 'image/webp'];
            const extOk = /\.(jpe?g|png|webp)$/i.test(file.name || '');
            if (!okTypes.includes((file.type || '').toLowerCase()) && !((file.type || '') === '' && extOk)) {
                restoreThumb();
                showThumbErr('Please upload a valid JPG, PNG, or WEBP thumbnail image.');
                return;
            }
            if (file.size <= 0 || file.size > 2 * 1024 * 1024) {
                restoreThumb();
                showThumbErr('Course thumbnail must be 2 MB or smaller.');
                return;
            }
            if (assign && thumbInput) {
                try { const dt = new DataTransfer(); dt.items.add(file); thumbInput.files = dt.files; } catch {}
            }
            if (thumbObjUrl) URL.revokeObjectURL(thumbObjUrl);
            thumbObjUrl = URL.createObjectURL(file);
            currentThumbPreviewUrl = thumbObjUrl;
            markDirty();
            if (thumbName) thumbName.textContent = file.name || 'thumbnail.jpg';
            if (thumbStatus) { thumbStatus.textContent = 'Ready to upload'; thumbStatus.className = 'acesd-dz-badge acesd-dz-badge--ready'; }
            if (thumbSize) { thumbSize.textContent = fmtBytes(file.size); thumbSize.classList.remove('hidden'); }
            if (thumbImg) {
                thumbImg.onload = () => {
                    if (thumbSize && thumbImg.naturalWidth && thumbImg.naturalHeight) {
                        thumbSize.textContent = `${fmtBytes(file.size)} · ${thumbImg.naturalWidth} × ${thumbImg.naturalHeight} px`;
                    }
                };
                thumbImg.src = thumbObjUrl;
            }
            thumbRemoveBtn?.classList.remove('hidden');
            thumbEmpty?.classList.add('hidden');
            thumbPreviewWrap?.classList.remove('hidden');
            thumbZone?.classList.add('has-file');
        };

        thumbInput?.addEventListener('change', () => handleThumbFile(thumbInput.files?.[0], false));
        thumbZone?.addEventListener('click', (e) => {
            if (e.target.closest('#courseThumbChangeBtn') || e.target.closest('#courseThumbRemoveBtn')) return;
            if (!thumbZone.classList.contains('has-file')) thumbInput?.click();
        });
        thumbZone?.addEventListener('keydown', (e) => {
            if ((e.key === 'Enter' || e.key === ' ') && !thumbZone.classList.contains('has-file')) { e.preventDefault(); thumbInput?.click(); }
        });
        thumbChangeBtn?.addEventListener('click', (e) => { e.stopPropagation(); thumbInput?.click(); });
        thumbRemoveBtn?.addEventListener('click', (e) => { e.stopPropagation(); clearThumbErr(); restoreThumb(); });
        ['dragenter', 'dragover'].forEach((evt) => thumbZone?.addEventListener(evt, (e) => {
            e.preventDefault(); e.stopPropagation();
            if (evt === 'dragenter') thumbDragDepth++;
            thumbZone.classList.add('is-dragover');
            if (thumbDropTitle && !thumbZone.classList.contains('has-file')) thumbDropTitle.textContent = 'Drop thumbnail image here';
        }));
        ['dragleave', 'dragend'].forEach((evt) => thumbZone?.addEventListener(evt, (e) => {
            e.preventDefault(); e.stopPropagation();
            if (evt === 'dragleave') thumbDragDepth = Math.max(0, thumbDragDepth - 1);
            if (thumbDragDepth === 0 || evt === 'dragend') {
                thumbZone.classList.remove('is-dragover');
                if (thumbDropTitle && !thumbZone.classList.contains('has-file')) thumbDropTitle.textContent = 'Drag & drop course thumbnail here';
            }
        }));
        thumbZone?.addEventListener('drop', (e) => {
            e.preventDefault(); e.stopPropagation();
            thumbDragDepth = 0; thumbZone.classList.remove('is-dragover');
            const f = e.dataTransfer?.files?.[0];
            if (f) handleThumbFile(f, true);
        });
        ['dragover', 'drop'].forEach((evt) => window.addEventListener(evt, (e) => {
            if (e.target !== thumbZone && !thumbZone?.contains(e.target)) e.preventDefault();
        }));

        // ─── Visual Syllabus Builder + Auto-Serialization ───
        const modeInput = document.getElementById('cwSyllabusModeInput');
        const modeVisualBtn = document.getElementById('cwModeVisualBtn');
        const modeTextBtn = document.getElementById('cwModeTextBtn');
        const visualWrap = document.getElementById('cwVisualSyllabusWrap');
        const textWrap = document.getElementById('cwTextSyllabusWrap');
        const modContainer = document.getElementById('cwModulesContainer');
        const modEmptyHint = document.getElementById('cwModulesEmptyHint');
        const sylTextarea = document.getElementById('fullSyllabusInput');
        const sylPreviewBox = document.getElementById('fullSyllabusPreview');

        const collectModules = () => {
            if (!modContainer) return [];
            const out = [];
            modContainer.querySelectorAll('.cw-mod-card').forEach((card) => {
                const title = (card.querySelector('[data-field="mod-title"]')?.value || '').trim();
                const desc = (card.querySelector('[data-field="mod-desc"]')?.value || '').trim();
                const topics = [];
                card.querySelectorAll('[data-field="mod-topic"]').forEach((tInp) => {
                    const tv = (tInp.value || '').trim();
                    if (tv) topics.push(tv);
                });
                if (title || desc || topics.length) {
                    out.push({ title, description: desc, topics });
                }
            });
            return out;
        };

        const serializeModules = (mods) => {
            return mods.map((m, idx) => {
                const num = idx + 1;
                const head = m.title
                    ? (/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?/i.test(m.title) ? m.title : `Module ${num}: ${m.title}`)
                    : `Module ${num}`;
                const lines = [head];
                if (m.description) lines.push(m.description);
                m.topics.forEach((t) => lines.push(`- ${t}`));
                return lines.join('\n');
            }).join('\n\n');
        };

        const syncSyllabusToTextarea = () => {
            if ((modeInput?.value || 'visual') === 'visual' && sylTextarea) {
                sylTextarea.value = serializeModules(collectModules());
            }
        };

        const reindexModules = () => {
            if (!modContainer) return;
            const cards = Array.from(modContainer.querySelectorAll('.cw-mod-card'));
            modEmptyHint?.classList.toggle('hidden', cards.length > 0);
            cards.forEach((card, idx) => {
                card.dataset.modIndex = String(idx);
                const badge = card.querySelector('.cw-mod-badge');
                if (badge) badge.textContent = `Module ${idx + 1}`;
                const t = card.querySelector('[data-field="mod-title"]');
                const d = card.querySelector('[data-field="mod-desc"]');
                if (t) t.name = `syllabus_modules[${idx}][title]`;
                if (d) d.name = `syllabus_modules[${idx}][description]`;
                card.querySelectorAll('[data-field="mod-topic"]').forEach((tp) => {
                    tp.name = `syllabus_modules[${idx}][topics][]`;
                });
            });
            syncSyllabusToTextarea();
            if (sylPreviewBox && !sylPreviewBox.classList.contains('hidden')) renderSylPreview();
        };

        const createTopicRow = (mIdx, val = '') => {
            const div = document.createElement('div');
            div.className = 'cw-topic-row flex items-center gap-2';
            div.innerHTML = `<i class="fas fa-grip-lines text-slate-300 text-xs shrink-0"></i>`
                + `<input type="text" data-field="mod-topic" name="syllabus_modules[${mIdx}][topics][]" class="form-control flex-1" placeholder="e.g. Variables, Data Types & Loops" />`
                + `<button type="button" class="acesd-dz-act acesd-dz-act--remove js-topic-remove" aria-label="Remove topic"><i class="fas fa-times"></i></button>`;
            div.querySelector('input').value = val;
            return div;
        };

        const addModuleCard = (titleVal = '', descVal = '', topicsArr = ['']) => {
            if (!modContainer) return;
            const mIdx = modContainer.querySelectorAll('.cw-mod-card').length;
            const card = document.createElement('div');
            card.className = 'cw-mod-card';
            card.dataset.modIndex = String(mIdx);
            card.innerHTML = `
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <span class="cw-mod-badge inline-flex items-center gap-1.5 rounded-full bg-[#0B1F3A] px-2.5 py-1 text-[11px] font-bold text-white">Module ${mIdx + 1}</span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" class="acesd-dz-act js-mod-up" title="Move module up" aria-label="Move module up"><i class="fas fa-arrow-up"></i></button>
                        <button type="button" class="acesd-dz-act js-mod-down" title="Move module down" aria-label="Move module down"><i class="fas fa-arrow-down"></i></button>
                        <button type="button" class="acesd-dz-act acesd-dz-act--remove js-mod-remove" title="Remove module" aria-label="Remove module"><i class="fas fa-trash"></i><span class="hidden sm:inline">Remove</span></button>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 mb-3">
                    <div class="md:col-span-5">
                        <label class="form-label text-[11px]">Module Name</label>
                        <input type="text" data-field="mod-title" name="syllabus_modules[${mIdx}][title]" class="form-control" placeholder="e.g. Python Basics" />
                    </div>
                    <div class="md:col-span-7">
                        <label class="form-label text-[11px]">Short Description <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <input type="text" data-field="mod-desc" name="syllabus_modules[${mIdx}][description]" class="form-control" placeholder="Brief summary of what students learn here" />
                    </div>
                </div>
                <div>
                    <label class="form-label text-[11px] mb-1.5">Topics / Lessons</label>
                    <div class="cw-topics-list space-y-2"></div>
                    <button type="button" class="mt-2 inline-flex items-center gap-1.5 rounded-lg border border-dashed border-sky-300 bg-sky-50/60 px-3 py-1.5 text-xs font-bold text-sky-800 hover:bg-sky-100 js-topic-add">
                        <i class="fas fa-plus"></i> Add Topic
                    </button>
                </div>`;
            card.querySelector('[data-field="mod-title"]').value = titleVal;
            card.querySelector('[data-field="mod-desc"]').value = descVal;
            const tList = card.querySelector('.cw-topics-list');
            (topicsArr.length ? topicsArr : ['']).forEach((t) => tList.appendChild(createTopicRow(mIdx, t)));
            modContainer.appendChild(card);
            reindexModules();
            card.querySelector('[data-field="mod-title"]')?.focus();
        };

        document.querySelectorAll('.js-mod-add').forEach((b) => b.addEventListener('click', () => {
            markDirty();
            addModuleCard();
        }));

        modContainer?.addEventListener('click', (e) => {
            const card = e.target.closest('.cw-mod-card');
            if (!card) return;
            if (e.target.closest('.js-topic-add')) {
                markDirty();
                const list = card.querySelector('.cw-topics-list');
                const mIdx = card.dataset.modIndex || '0';
                const row = createTopicRow(mIdx, '');
                list?.appendChild(row);
                row.querySelector('input')?.focus();
                reindexModules();
            } else if (e.target.closest('.js-topic-remove')) {
                markDirty();
                const row = e.target.closest('.cw-topic-row');
                const list = card.querySelector('.cw-topics-list');
                if (list && list.querySelectorAll('.cw-topic-row').length > 1) {
                    row?.remove();
                } else if (row) {
                    row.querySelector('input').value = '';
                }
                reindexModules();
            } else if (e.target.closest('.js-mod-remove')) {
                markDirty();
                card.remove();
                reindexModules();
            } else if (e.target.closest('.js-mod-up') && card.previousElementSibling) {
                markDirty();
                modContainer.insertBefore(card, card.previousElementSibling);
                reindexModules();
            } else if (e.target.closest('.js-mod-down') && card.nextElementSibling) {
                markDirty();
                modContainer.insertBefore(card.nextElementSibling, card);
                reindexModules();
            }
        });
        modContainer?.addEventListener('input', () => {
            syncSyllabusToTextarea();
            if (sylPreviewBox && !sylPreviewBox.classList.contains('hidden')) renderSylPreview();
        });

        const setSyllabusMode = (mode) => {
            if (!modeInput) return;
            if (mode === 'text' && modeInput.value === 'visual') {
                syncSyllabusToTextarea();
            }
            modeInput.value = mode;
            modeVisualBtn?.classList.toggle('is-active', mode === 'visual');
            modeTextBtn?.classList.toggle('is-active', mode === 'text');
            visualWrap?.classList.toggle('hidden', mode !== 'visual');
            textWrap?.classList.toggle('hidden', mode !== 'text');
            if (sylPreviewBox && !sylPreviewBox.classList.contains('hidden')) renderSylPreview();
        };
        modeVisualBtn?.addEventListener('click', () => setSyllabusMode('visual'));
        modeTextBtn?.addEventListener('click', () => setSyllabusMode('text'));

        const parseSylForPreview = (raw) => {
            const lines = String(raw || '').replace(/\r\n?/g, '\n').trim().split('\n');
            if (!lines.length || (lines.length === 1 && lines[0].trim() === '')) return [];
            const secs = [];
            let cur = null;
            for (const rawLine of lines) {
                const line = rawLine.trim();
                if (!line) continue;
                const hm = line.match(/^#{1,3}\s+(.+)$/);
                const mm = line.match(/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*(.*)$/i);
                if (hm || mm) {
                    if (cur) secs.push(cur);
                    cur = { title: hm ? hm[1].trim() : line, items: [], paras: [] };
                    continue;
                }
                if (!cur) cur = { title: 'Detailed Curriculum', items: [], paras: [] };
                const bm = line.match(/^(?:[-*•]|(?:\d+[\.\)]))\s+(.+)$/);
                if (bm) cur.items.push(bm[1].trim());
                else cur.paras.push(line);
            }
            if (cur) secs.push(cur);
            return secs;
        };

        const renderSylPreview = () => {
            if (!sylPreviewBox) return;
            syncSyllabusToTextarea();
            const secs = parseSylForPreview(sylTextarea?.value || '');
            if (!secs.length) {
                sylPreviewBox.innerHTML = '<div class="text-slate-500">Add modules or syllabus text to preview how it will appear on the syllabus page.</div>';
                return;
            }
            sylPreviewBox.innerHTML = `<div class="font-bold text-[#0B1F3A] mb-2">Live Syllabus Preview (${secs.length} section${secs.length === 1 ? '' : 's'})</div>`
                + secs.map((s, i) => {
                    const p = s.paras.length ? `<p class="mt-1 text-slate-600 mb-0">${s.paras.map(esc).join('<br>')}</p>` : '';
                    const ul = s.items.length ? `<ul class="mt-1.5 space-y-1 list-disc pl-5 text-slate-600 mb-0">${s.items.map((it) => `<li>${esc(it)}</li>`).join('')}</ul>` : '';
                    return `<div class="rounded-xl border border-slate-200 bg-white p-3 mb-2 last:mb-0"><div class="font-bold text-[#0B1F3A]">${String(i + 1).padStart(2, '0')}. ${esc(s.title)}</div>${p}${ul}</div>`;
                }).join('');
        };

        ['cwToggleSylPreviewBtn', 'cwToggleSylPreviewBtnText'].forEach((id) => {
            document.getElementById(id)?.addEventListener('click', () => {
                if (!sylPreviewBox) return;
                const open = sylPreviewBox.classList.contains('hidden');
                sylPreviewBox.classList.toggle('hidden', !open);
                if (open) renderSylPreview();
            });
        });
        sylTextarea?.addEventListener('input', () => {
            if (sylPreviewBox && !sylPreviewBox.classList.contains('hidden')) renderSylPreview();
        });

        // Program Highlights dynamic list + chips
        if (typeof adminInitDynamicInputList === 'function') {
            adminInitDynamicInputList('includesContainer', 'addIncludeBtn', 'remove-include-btn', 'include-row', 'includes[]', 'e.g. Official Physical Certificate');
        }
        document.querySelectorAll('.quick-include-chip').forEach((chip) => {
            chip.addEventListener('click', () => {
                const container = document.getElementById('includesContainer');
                const addBtn = document.getElementById('addIncludeBtn');
                const val = chip.getAttribute('data-text') || '';
                if (!container || !addBtn || !val) return;
                const inputs = Array.from(container.querySelectorAll('input[name="includes[]"]'));
                if (inputs.some((i) => i.value.trim().toLowerCase() === val.toLowerCase())) return;
                const empty = inputs.find((i) => i.value.trim() === '');
                if (empty) { empty.value = val; markDirty(); return; }
                addBtn.click();
                const updated = container.querySelectorAll('input[name="includes[]"]');
                if (updated.length) updated[updated.length - 1].value = val;
                markDirty();
            });
        });

        // Roadmap Builder
        (function initRoadmap() {
            const builder = document.getElementById('roadmapBuilder');
            const addBtn = document.getElementById('addRoadmapStepBtn');
            const autoBtn = document.getElementById('autoGenRoadmapBtn');
            const prevRmBtn = document.getElementById('toggleRoadmapPreviewBtn');
            const prevRmBox = document.getElementById('formFlowchartPreview');
            const emptyHint = document.getElementById('roadmapEmptyHint');
            if (!builder || !addBtn) return;

            const renderFlow = () => {
                if (!prevRmBox || prevRmBox.classList.contains('hidden')) return;
                const rows = [];
                builder.querySelectorAll('.roadmap-step-row').forEach((r, i) => {
                    const ph = (r.querySelector('[data-field="rm-phase"]')?.value || '').trim();
                    const ttl = (r.querySelector('[data-field="rm-title"]')?.value || '').trim();
                    const sum = (r.querySelector('[data-field="rm-summary"]')?.value || '').trim();
                    if (ph || ttl || sum) rows.push({ phase: ph || `Stage ${String(i + 1).padStart(2, '0')}`, title: ttl || ph || `Stage ${i + 1}`, summary: sum });
                });
                if (!rows.length) {
                    prevRmBox.innerHTML = '<div class="p-4 text-xs text-slate-500">Add stages or click Generate from Modules to preview the flowchart.</div>';
                    return;
                }
                prevRmBox.innerHTML = `<div class="bg-[#0B1F3A] px-4 py-2 text-white text-[11px] font-mono flex justify-between"><span>ROADMAP PREVIEW</span><span>${rows.length} STAGES</span></div>`
                    + `<div class="p-3 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">`
                    + rows.map((st, i) => `<div class="rounded-xl border border-slate-200 bg-white p-3"><div class="flex items-center gap-2 mb-1"><span class="inline-flex size-5 items-center justify-center rounded bg-[#0B1F3A] text-white text-[10px] font-bold">${i + 1}</span><span class="text-[10px] font-semibold text-sky-800">${esc(st.phase)}</span></div><div class="text-xs font-bold text-slate-900">${esc(st.title)}</div>${st.summary ? `<div class="text-[11px] text-slate-500 mt-0.5">${esc(st.summary)}</div>` : ''}</div>`).join('')
                    + `</div>`;
            };
            const reindexRm = () => {
                const rows = builder.querySelectorAll('.roadmap-step-row');
                emptyHint?.classList.toggle('hidden', rows.length > 0);
                rows.forEach((row, idx) => {
                    const p = row.querySelector('[data-field="rm-phase"]');
                    const t = row.querySelector('[data-field="rm-title"]');
                    const s = row.querySelector('[data-field="rm-summary"]');
                    if (p) p.name = `roadmap[${idx}][phase]`;
                    if (t) t.name = `roadmap[${idx}][title]`;
                    if (s) s.name = `roadmap[${idx}][summary]`;
                });
                renderFlow();
            };
            const appendRm = (ph = '', ttl = '', sum = '') => {
                const idx = builder.querySelectorAll('.roadmap-step-row').length;
                const row = document.createElement('div');
                row.className = 'roadmap-step-row grid grid-cols-1 md:grid-cols-12 gap-2.5 items-start rounded-2xl border border-slate-200 bg-white p-3';
                row.innerHTML = `<div class="md:col-span-3"><label class="form-label text-[11px]">Stage / Phase</label><input type="text" data-field="rm-phase" class="form-control" maxlength="60" placeholder="Stage ${idx + 1}" /></div>`
                    + `<div class="md:col-span-4"><label class="form-label text-[11px]">Milestone Title</label><input type="text" data-field="rm-title" class="form-control" maxlength="160" placeholder="Core Foundations" /></div>`
                    + `<div class="md:col-span-3"><label class="form-label text-[11px]">Key Outcome</label><input type="text" data-field="rm-summary" class="form-control" maxlength="400" placeholder="What learners build" /></div>`
                    + `<div class="md:col-span-2 flex gap-1 md:justify-end md:pt-6"><button type="button" class="btn btn-outline-secondary btn-sm move-rm-up-btn" aria-label="Move stage up"><i class="fas fa-arrow-up"></i></button><button type="button" class="btn btn-outline-secondary btn-sm move-rm-down-btn" aria-label="Move stage down"><i class="fas fa-arrow-down"></i></button><button type="button" class="btn btn-danger btn-sm remove-roadmap-step-btn" aria-label="Remove stage"><i class="fas fa-times"></i></button></div>`;
                row.querySelector('[data-field="rm-phase"]').value = ph;
                row.querySelector('[data-field="rm-title"]').value = ttl;
                row.querySelector('[data-field="rm-summary"]').value = sum;
                builder.appendChild(row);
                reindexRm();
            };
            addBtn.addEventListener('click', () => { markDirty(); appendRm(`Stage ${String(builder.querySelectorAll('.roadmap-step-row').length + 1).padStart(2, '0')}`, '', ''); });
            prevRmBtn?.addEventListener('click', () => { prevRmBox?.classList.toggle('hidden'); renderFlow(); });
            autoBtn?.addEventListener('click', () => {
                syncSyllabusToTextarea();
                const secs = parseSylForPreview(sylTextarea?.value || '');
                if (!secs.length) return;
                markDirty();
                builder.innerHTML = '';
                secs.forEach((sc, i) => appendRm(`Stage ${String(i + 1).padStart(2, '0')}`, sc.title.replace(/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*/i, '') || sc.title, sc.paras[0] || sc.items[0] || ''));
            });
            builder.addEventListener('click', (e) => {
                const row = e.target.closest('.roadmap-step-row');
                if (!row) return;
                if (e.target.closest('.remove-roadmap-step-btn')) { markDirty(); row.remove(); reindexRm(); }
                else if (e.target.closest('.move-rm-up-btn') && row.previousElementSibling) { markDirty(); builder.insertBefore(row, row.previousElementSibling); reindexRm(); }
                else if (e.target.closest('.move-rm-down-btn') && row.nextElementSibling) { markDirty(); builder.insertBefore(row.nextElementSibling, row); reindexRm(); }
            });
            builder.addEventListener('input', renderFlow);
        })();

        // ─── Live Fee Preview ───
        const origEl = document.getElementById('origPriceInput');
        const discEl = document.getElementById('discPriceInput');
        const feePreviewText = document.getElementById('feePreviewText');
        const formatFeeHtml = () => {
            const orig = parseFloat(origEl?.value || '0') || 0;
            const disc = parseFloat(discEl?.value || '0') || 0;
            if (orig < 0 || disc < 0) return '<span class="text-rose-600 font-semibold">Fees cannot be negative</span>';
            if (orig === 0 && disc === 0) return 'Free / Not listed';
            if (disc > orig && orig > 0) return '<span class="text-rose-600 font-semibold">Discounted fee cannot exceed original fee</span>';
            if (disc > 0 && orig > disc) {
                const pct = Math.round(((orig - disc) / orig) * 100);
                return `<strong>₹${disc.toLocaleString('en-IN')}</strong> <span class="line-through text-slate-400 font-normal">₹${orig.toLocaleString('en-IN')}</span> <span class="ml-1 rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[11px] font-bold">Save ${pct}%</span>`;
            }
            const payable = disc > 0 ? disc : orig;
            return `<strong>₹${payable.toLocaleString('en-IN')}</strong> <span class="text-xs text-slate-500 font-normal">(Standard fee)</span>`;
        };
        const updateFeePreview = () => { if (feePreviewText) feePreviewText.innerHTML = formatFeeHtml(); };
        origEl?.addEventListener('input', updateFeePreview);
        discEl?.addEventListener('input', updateFeePreview);
        updateFeePreview();

        // ─── Validation Helpers ───
        const FIELD_ELEMENT_MAP = {
            title: 'courseTitleInput',
            category_id: 'courseCategoryInput',
            course_code: 'courseShortCodeInput',
            duration: 'courseDurationInput',
            short_description: 'shortDescInput',
            eligibility: 'courseEligibilityInput',
            original_price: 'origPriceInput',
            discount_price: 'discPriceInput',
            start_date: 'courseStartDateInput',
            display_order: 'courseDisplayOrderInput',
        };
        const setFieldError = (field, msg) => {
            const el = document.getElementById(FIELD_ELEMENT_MAP[field] || '');
            el?.classList.add('cw-invalid');
            const errSpan = form.querySelector(`[data-error-for="${field}"]`);
            if (errSpan) { errSpan.textContent = msg; errSpan.classList.remove('hidden'); }
        };
        const clearFieldError = (field) => {
            const el = document.getElementById(FIELD_ELEMENT_MAP[field] || '');
            el?.classList.remove('cw-invalid');
            const errSpan = form.querySelector(`[data-error-for="${field}"]`);
            if (errSpan) { errSpan.textContent = ''; errSpan.classList.add('hidden'); }
        };
        Object.keys(FIELD_ELEMENT_MAP).forEach((f) => {
            document.getElementById(FIELD_ELEMENT_MAP[f])?.addEventListener('input', () => clearFieldError(f));
        });

        const validateStep = (step) => {
            const errs = [];
            if (clientAlert) { clientAlert.textContent = ''; clientAlert.classList.add('hidden'); }

            if (step === 1) {
                ['title', 'course_code', 'duration'].forEach(clearFieldError);
                const title = (document.getElementById('courseTitleInput')?.value || '').trim();
                const code = (codeInput?.value || '').trim().toUpperCase();
                const dur = (document.getElementById('courseDurationInput')?.value || '').trim();
                if (!title) { setFieldError('title', 'Please enter a course name.'); errs.push(['title', 'Course name is required.']); }
                if (!code || !/^[A-Za-z0-9\-]{1,50}$/.test(code)) {
                    setFieldError('course_code', 'Enter a valid short code (letters, numbers, or hyphens only, e.g. PY, CPP).');
                    errs.push(['course_code', 'Valid course short code is required.']);
                }
                if (!dur) { setFieldError('duration', 'Please enter the course duration (e.g. 16 Weeks, 6 Months).'); errs.push(['duration', 'Course duration is required.']); }
            } else if (step === 2) {
                clearFieldError('short_description');
                const desc = (document.getElementById('shortDescInput')?.value || '').trim();
                if (!desc) {
                    setFieldError('short_description', 'Please write a short description for this course.');
                    errs.push(['short_description', 'Short description is required.']);
                } else if (desc.length > 500) {
                    setFieldError('short_description', 'Short description must be 500 characters or fewer.');
                    errs.push(['short_description', 'Short description exceeds 500 characters.']);
                }
                if (thumbErr && !thumbErr.classList.contains('hidden')) {
                    errs.push(['thumbnail', thumbErr.textContent]);
                }
            } else if (step === 3) {
                syncSyllabusToTextarea();
                const pdfEl = document.getElementById('courseSyllabusPdfInput');
                const pdfFile = pdfEl?.files?.[0];
                if (pdfFile && pdfFile.size > 10 * 1024 * 1024) {
                    setFieldError('syllabus', 'Syllabus PDF must be 10 MB or smaller.');
                    errs.push(['syllabus', 'Syllabus PDF exceeds 10 MB.']);
                } else {
                    clearFieldError('syllabus');
                }
            } else if (step === 4) {
                ['original_price', 'discount_price', 'display_order', 'start_date'].forEach(clearFieldError);
                const origRaw = (origEl?.value || '').trim();
                const discRaw = (discEl?.value || '').trim();
                const orig = origRaw === '' ? 0 : Number(origRaw);
                const disc = discRaw === '' ? 0 : Number(discRaw);
                if (!Number.isFinite(orig) || orig < 0) {
                    setFieldError('original_price', 'Enter a valid non-negative original course fee.');
                    errs.push(['original_price', 'Invalid original course fee.']);
                }
                if (!Number.isFinite(disc) || disc < 0) {
                    setFieldError('discount_price', 'Enter a valid non-negative discounted fee.');
                    errs.push(['discount_price', 'Invalid discounted fee.']);
                } else if (orig > 0 && disc > orig) {
                    setFieldError('discount_price', 'Discounted fee cannot be greater than the original fee.');
                    errs.push(['discount_price', 'Discounted fee cannot exceed original fee.']);
                }
                const ordRaw = (document.getElementById('courseDisplayOrderInput')?.value || '').trim();
                if (ordRaw !== '' && !/^-?\d+$/.test(ordRaw)) {
                    setFieldError('display_order', 'Display order must be a whole number (e.g. 0, 1, 2).');
                    errs.push(['display_order', 'Display order must be a whole number.']);
                }
            }

            if (errs.length > 0) {
                if (clientAlert) {
                    clientAlert.innerHTML = `<i class="fas fa-circle-exclamation mr-1.5"></i> ${esc(errs[0][1])}`;
                    clientAlert.classList.remove('hidden');
                }
                const focusEl = document.getElementById(FIELD_ELEMENT_MAP[errs[0][0]] || '');
                if (focusEl) {
                    const parentDetails = focusEl.closest('details');
                    if (parentDetails) parentDetails.open = true;
                    focusEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    setTimeout(() => focusEl.focus(), 120);
                }
                return false;
            }
            return true;
        };

        // ─── Review Step Population ───
        const populateReview = () => {
            syncSyllabusToTextarea();
            const titleVal = (document.getElementById('courseTitleInput')?.value || '').trim();
            const catSel = document.getElementById('courseCategoryInput');
            const catLabel = catSel && catSel.selectedIndex > 0 ? catSel.options[catSel.selectedIndex].text : 'Uncategorized';
            const codeVal = (codeInput?.value || '').trim().toUpperCase();
            const durVal = (document.getElementById('courseDurationInput')?.value || '').trim();
            const descVal = (document.getElementById('shortDescInput')?.value || '').trim();
            const eligVal = (document.getElementById('courseEligibilityInput')?.value || '').trim();
            const startVal = (document.getElementById('courseStartDateInput')?.value || '').trim();
            const orderVal = (document.getElementById('courseDisplayOrderInput')?.value || '0').trim() || '0';
            const statusVal = form.querySelector('input[name="status"]:checked')?.value === '0' ? '0' : '1';

            document.getElementById('revTitle').textContent = titleVal || '—';
            document.getElementById('revCategory').textContent = catLabel;
            document.getElementById('revCode').textContent = codeVal || '—';
            document.getElementById('revEnroll').textContent = getEnrollmentPreview();
            document.getElementById('revDuration').textContent = durVal || '—';
            document.getElementById('revDesc').textContent = descVal || '—';
            document.getElementById('revEligibility').textContent = eligVal || 'Open to all eligible learners';

            const revImg = document.getElementById('revThumbImg');
            const revEmpty = document.getElementById('revThumbEmpty');
            if (currentThumbPreviewUrl) {
                revImg.src = currentThumbPreviewUrl;
                revImg.classList.remove('hidden');
                revEmpty.classList.add('hidden');
            } else {
                revImg.removeAttribute('src');
                revImg.classList.add('hidden');
                revEmpty.classList.remove('hidden');
            }

            const secs = parseSylForPreview(sylTextarea?.value || '');
            const totalTopics = secs.reduce((sum, s) => sum + s.items.length, 0);
            document.getElementById('revSyllabusSummary').textContent = secs.length
                ? `${secs.length} module${secs.length === 1 ? '' : 's'} · ${totalTopics} topic${totalTopics === 1 ? '' : 's'}`
                : 'No syllabus modules entered yet';
            document.getElementById('revModuleList').innerHTML = secs.slice(0, 6).map((s) => `<li>${esc(s.title)}</li>`).join('')
                + (secs.length > 6 ? `<li class="italic text-slate-400">+${secs.length - 6} more…</li>` : '');

            const incCount = Array.from(form.querySelectorAll('input[name="includes[]"]')).filter((i) => i.value.trim() !== '').length;
            const rmCount = document.querySelectorAll('#roadmapBuilder .roadmap-step-row').length;
            const pdfFile = document.getElementById('courseSyllabusPdfInput')?.files?.[0];
            document.getElementById('revHighlightsCount').textContent = `Highlights: ${incCount}`;
            document.getElementById('revRoadmapCount').textContent = `Roadmap stages: ${rmCount}`;
            document.getElementById('revPdfInfo').textContent = pdfFile ? `PDF: ${pdfFile.name}` : (EXISTING_PDF_NAME ? `PDF: ${EXISTING_PDF_NAME}` : 'PDF: Auto-generated');

            document.getElementById('revFees').innerHTML = formatFeeHtml();
            document.getElementById('revStatus').innerHTML = statusVal === '1'
                ? '<span class="rounded-full bg-emerald-100 text-emerald-800 px-2.5 py-0.5 text-[11px] font-bold">Active (Visible)</span>'
                : '<span class="rounded-full bg-amber-100 text-amber-800 px-2.5 py-0.5 text-[11px] font-bold">Inactive (Hidden)</span>';
            document.getElementById('revStartDate').textContent = startVal || 'Not scheduled';
            document.getElementById('revOrder').textContent = orderVal;
        };

        // ─── Step Switching ───
        const showStep = (step, scrollTop = true) => {
            currentStep = Math.max(1, Math.min(TOTAL_STEPS, step));
            if (currentStep > maxUnlocked) maxUnlocked = currentStep;

            panels.forEach((p) => {
                p.hidden = (parseInt(p.dataset.step || '0', 10) !== currentStep);
            });

            tabBtns.forEach((tab) => {
                const n = parseInt(tab.dataset.stepTab || '0', 10);
                const badge = tab.querySelector('[data-step-badge]');
                const isActive = n === currentStep;
                const isDone = n < currentStep || (n <= maxUnlocked && n !== currentStep && n < TOTAL_STEPS);
                tab.classList.toggle('is-active', isActive);
                tab.classList.toggle('is-done', isDone);
                tab.classList.toggle('is-clickable', n <= maxUnlocked && !isActive);
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                if (badge) {
                    badge.innerHTML = (n < currentStep) ? '<i class="fas fa-check text-[11px]"></i>' : String(n);
                }
            });

            mobDots.forEach((dot) => {
                const n = parseInt(dot.dataset.mobDot || '0', 10);
                dot.classList.toggle('is-active', n === currentStep);
                dot.classList.toggle('is-done', n < currentStep);
            });

            const pct = Math.round((currentStep / TOTAL_STEPS) * 100);
            if (mobStepNum) mobStepNum.textContent = String(currentStep);
            if (mobStepTitle) mobStepTitle.textContent = STEP_META[currentStep]?.title || '';
            if (mobPct) mobPct.textContent = `${pct}%`;
            if (progressFill) progressFill.style.width = `${pct}%`;
            progressWrap?.setAttribute('aria-valuenow', String(currentStep));

            if (prevBtn) prevBtn.hidden = currentStep <= 1;
            if (nextBtn) nextBtn.hidden = currentStep >= TOTAL_STEPS;
            if (submitBtn) submitBtn.hidden = currentStep < TOTAL_STEPS;

            if (clientAlert) { clientAlert.textContent = ''; clientAlert.classList.add('hidden'); }
            if (currentStep === TOTAL_STEPS) populateReview();

            if (scrollTop) {
                document.getElementById('cwStepper')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };

        const goNext = () => {
            if (!validateStep(currentStep)) return;
            if (currentStep < TOTAL_STEPS) showStep(currentStep + 1);
        };

        nextBtn?.addEventListener('click', goNext);
        prevBtn?.addEventListener('click', () => {
            if (currentStep > 1) showStep(currentStep - 1);
        });

        tabBtns.forEach((tab) => {
            tab.addEventListener('click', () => {
                const target = parseInt(tab.dataset.stepTab || '0', 10);
                if (!target || target === currentStep || target > maxUnlocked) return;
                if (target > currentStep && !validateStep(currentStep)) return;
                showStep(target);
            });
        });
        mobDots.forEach((dot) => {
            dot.addEventListener('click', () => {
                const target = parseInt(dot.dataset.mobDot || '0', 10);
                if (!target || target === currentStep || target > maxUnlocked) return;
                if (target > currentStep && !validateStep(currentStep)) return;
                showStep(target);
            });
        });
        document.querySelectorAll('.js-cw-jump').forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = parseInt(btn.dataset.jumpStep || '1', 10);
                showStep(target);
            });
        });

        // Final submission validation across all steps + double-submit guard
        form.addEventListener('submit', (e) => {
            if (isSubmitting) {
                e.preventDefault();
                return;
            }
            syncSyllabusToTextarea();
            for (let s = 1; s <= 4; s++) {
                if (!validateStep(s)) {
                    e.preventDefault();
                    showStep(s, false);
                    return;
                }
            }
            isSubmitting = true;
            isDirty = false;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = `<i class="fas fa-spinner fa-spin"></i><span>${IS_EDIT ? 'Updating Course...' : 'Creating Course...'}</span>`;
            }
        });

        // Initialize starting step
        showStep(currentStep, false);
    })();
    </script>
</body>
</html>
