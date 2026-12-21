<?php
declare(strict_types=1);

$requiredPermission = 'certificate_manage';
require_once __DIR__ . '/../includes/auth_check.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
header('X-Content-Type-Options: nosniff');

$adminId   = (int)($_SESSION['admin_id'] ?? 0);
$activeTab = strtolower(trim((string)($_GET['tab'] ?? $_POST['active_tab'] ?? 'enrollment')));
if (!in_array($activeTab, ['enrollment', 'registration'], true)) {
    $activeTab = 'enrollment';
}

$pdo = getPdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('num_set_err', 'Security token invalid or expired. Please reload the page and try again.');
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'save_enrollment') {
            $activeTab    = 'enrollment';
            $prefix       = (string)($_POST['enroll_prefix'] ?? '');
            $courseStarts = is_array($_POST['start_from'] ?? null) ? $_POST['start_from'] : [];
            $res          = saveEnrollmentNumberSettings($prefix, $courseStarts, $adminId);
            flashSet(!empty($res['success']) ? 'num_set_ok' : 'num_set_err', (string)($res['message'] ?? 'Settings updated.'));
        } elseif ($action === 'save_registration') {
            $activeTab = 'registration';
            $prefix    = (string)($_POST['reg_prefix'] ?? '');
            $startFrom = (string)($_POST['reg_start_from'] ?? '');
            $res       = saveRegistrationNumberSettings($prefix, $startFrom, $adminId);
            flashSet(!empty($res['success']) ? 'num_set_ok' : 'num_set_err', (string)($res['message'] ?? 'Settings updated.'));
        } else {
            flashSet('num_set_err', 'Unsupported action.');
        }
    }
    header('Location: number-settings.php?tab=' . urlencode($activeTab));
    exit;
}

$currentYear     = date('Y');
$enrollPrefix    = getGlobalEnrollPrefix($pdo);
$regPrefix       = getGlobalRegPrefix($pdo);
$coursesList     = getAllCoursesNumberingState($pdo, $enrollPrefix, $currentYear);
$regLastUsed     = getRegNumberSafeLastUsed($pdo, $regPrefix);
$regNextStart    = $regLastUsed + 1;
$regNextPreview  = formatRegistrationNumber($regPrefix, $regNextStart);
$missingCodeCnt  = count(array_filter($coursesList, static fn(array $r): bool => !empty($r['needs_code'])));

$csrf     = ensureCsrfToken();
$flashOk  = flashGet('num_set_ok');
$flashErr = flashGet('num_set_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Number Settings — ACESD Admin</title>
    <style>
        .ns-tabs {
            display: inline-flex;
            gap: 6px;
            padding: 5px;
            border-radius: 14px;
            background: #eef2f6;
            border: 1px solid #d7e0ea;
            flex-wrap: wrap;
        }
        .ns-tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: 10px;
            font-size: 0.86rem;
            font-weight: 700;
            color: #334155;
            text-decoration: none;
            transition: all 0.16s ease;
            border: 0;
            background: transparent;
            cursor: pointer;
        }
        .ns-tab-btn:hover { color: #0B1F3A; background: rgba(255, 255, 255, 0.7); }
        .ns-tab-btn.is-active {
            background: #0B1F3A;
            color: #ffffff;
            box-shadow: 0 4px 12px -4px rgba(11, 31, 58, 0.4);
        }
        .ns-course-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 14px 16px;
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }
        .ns-course-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 6px 18px -12px rgba(11, 31, 58, 0.25);
        }
        .ns-preview-box {
            background: linear-gradient(135deg, #0B1F3A 0%, #15365e 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 22px;
        }
        .ns-save-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 46px;
            padding: 12px 24px;
            border-radius: 12px;
            border: 0;
            background: #0B1F3A;
            color: #ffffff;
            font-size: 0.9rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.16s ease, transform 0.16s ease;
        }
        .ns-save-btn:hover { background: #14335c; transform: translateY(-1px); }
        .ns-save-btn:disabled { opacity: 0.65; cursor: not-allowed; transform: none; }
        @media (max-width: 640px) {
            .ns-tabs { width: 100%; display: grid; grid-template-columns: 1fr 1fr; }
            .ns-tab-btn { justify-content: center; padding: 10px 10px; font-size: 0.8rem; }
            .ns-save-btn { width: 100%; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Number Settings',
            'back_url'    => adminUrl('certificates/requests.php'),
            'show_search' => false,
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Certificate Number Settings',
            'description' => 'Customize prefixes and starting numbers so certificates continue smoothly from previously issued records.',
            'icon'        => 'fa-solid fa-hashtag',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Certificates', 'url' => adminUrl('certificates/requests.php')],
                ['label' => 'Number Settings'],
            ],
            'actions'     => '<a href="signature.php" class="btn btn-outline"><i class="fas fa-signature"></i><span>Director Signature</span></a>'
                           . '<a href="requests.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Certificate Requests</span></a>',
        ]) ?>

        <?php if ($flashOk !== ''): ?>
            <div class="alert alert-success flex items-center gap-2 rounded-2xl mb-4" role="alert">
                <i class="fas fa-check-circle"></i>
                <span><?= e($flashOk) ?></span>
            </div>
        <?php endif; ?>
        <?php if ($flashErr !== ''): ?>
            <div class="alert alert-danger flex items-center gap-2 rounded-2xl mb-4" role="alert">
                <i class="fas fa-exclamation-triangle"></i>
                <span><?= e($flashErr) ?></span>
            </div>
        <?php endif; ?>

        <div class="mb-5">
            <div class="ns-tabs" role="tablist" aria-label="Numbering Settings Tabs">
                <a
                    href="number-settings.php?tab=enrollment"
                    role="tab"
                    aria-selected="<?= $activeTab === 'enrollment' ? 'true' : 'false' ?>"
                    class="ns-tab-btn <?= $activeTab === 'enrollment' ? 'is-active' : '' ?>"
                >
                    <i class="fas fa-list-ol"></i>
                    <span>Enrollment Number</span>
                </a>
                <a
                    href="number-settings.php?tab=registration"
                    role="tab"
                    aria-selected="<?= $activeTab === 'registration' ? 'true' : 'false' ?>"
                    class="ns-tab-btn <?= $activeTab === 'registration' ? 'is-active' : '' ?>"
                >
                    <i class="fas fa-id-card"></i>
                    <span>Registration Number</span>
                </a>
            </div>
        </div>

        <?php if ($activeTab === 'enrollment'): ?>
            <form method="POST" id="enrollSettingsForm" class="space-y-5">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="save_enrollment" />
                <input type="hidden" name="active_tab" value="enrollment" />

                <!-- Prefix & Format Info Card -->
                <div class="glass-card p-5 sm:p-6">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
                        <div class="lg:col-span-5">
                            <label for="enrollPrefixInput" class="form-label font-bold text-[#0B1F3A]">Enrollment Prefix</label>
                            <input
                                type="text"
                                id="enrollPrefixInput"
                                name="enroll_prefix"
                                value="<?= e($enrollPrefix) ?>"
                                required
                                maxlength="12"
                                pattern="[A-Za-z0-9]{1,12}"
                                class="form-control font-mono uppercase font-bold text-base"
                                placeholder="ACE"
                                style="min-height:46px;"
                            />
                            <p class="mt-1.5 text-xs text-slate-500 mb-0">
                                Letters and numbers only (no spaces or slashes). Default is <strong>ACE</strong>.
                            </p>
                        </div>

                        <div class="lg:col-span-7">
                            <div class="ns-preview-box">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-semibold uppercase tracking-wider text-sky-200">
                                    <span>Enrollment Number Format</span>
                                    <span>Automatic Year: <?= e($currentYear) ?></span>
                                </div>
                                <div class="mt-2 font-mono text-2xl sm:text-3xl font-bold tracking-wide text-white" id="globalEnrollPreview">
                                    <?= e($enrollPrefix . '/' . $currentYear . '/CPP/300') ?>
                                </div>
                                <p class="mt-2 text-xs text-slate-200 mb-0">
                                    Every course keeps its own separate counter. Python and C++ can both use number <strong>300</strong> independently, and counters continue when the year changes.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($missingCodeCnt > 0): ?>
                    <div class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-exclamation-triangle text-amber-600"></i>
                            <span><strong><?= $missingCodeCnt ?> <?= $missingCodeCnt === 1 ? 'course needs' : 'courses need' ?> a short code</strong> (like PY or CPP) before enrollment numbers can be generated.</span>
                        </div>
                        <a href="<?= e(adminUrl('courses/index.php')) ?>" class="btn btn-sm btn-warning font-semibold">Open Courses</a>
                    </div>
                <?php endif; ?>

                <!-- Searchable Course Counters Card -->
                <div class="glass-card p-5 sm:p-6">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
                        <div>
                            <h2 class="text-base font-bold text-[#0B1F3A] m-0">Course-Wise Starting Numbers</h2>
                            <p class="text-xs text-slate-500 mt-1 mb-0">
                                Enter the exact next number you want to issue for each course. Example: enter <strong>300</strong> so the next certificate gets <strong>300</strong>.
                            </p>
                        </div>
                        <div class="relative w-full sm:w-72">
                            <i class="fas fa-search pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input
                                type="search"
                                id="nsCourseSearch"
                                placeholder="Search courses..."
                                aria-label="Search courses"
                                class="form-control pl-9"
                                style="min-height:42px;"
                            />
                        </div>
                    </div>

                    <?php if (empty($coursesList)): ?>
                        <div class="py-10 text-center text-sm text-slate-500">
                            <i class="fas fa-book-open text-2xl opacity-40 mb-2"></i>
                            <p class="mb-2">No courses found yet.</p>
                            <a href="<?= e(adminUrl('courses/add.php')) ?>" class="btn btn-sm btn-primary" style="background:#0B1F3A;border-color:#0B1F3A;">Add First Course</a>
                        </div>
                    <?php else: ?>
                        <!-- Desktop & Tablet Table -->
                        <div class="hidden md:block overflow-x-auto mt-4">
                            <table class="table align-middle mb-0" style="min-width:680px;">
                                <thead>
                                    <tr class="text-xs uppercase tracking-wider text-slate-500">
                                        <th>Course Name</th>
                                        <th>Short Code</th>
                                        <th>Last Used</th>
                                        <th style="width:150px;">Start From</th>
                                        <th>Next Enrollment Number</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($coursesList as $co): ?>
                                        <tr class="ns-course-row" data-search="<?= e(strtolower($co['course_name'] . ' ' . $co['course_code'])) ?>">
                                            <td>
                                                <div class="font-semibold text-slate-900 text-sm"><?= e($co['course_name']) ?></div>
                                                <?php if (empty($co['is_active'])): ?>
                                                    <span class="text-[11px] text-slate-400">Draft / Hidden</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($co['needs_code'])): ?>
                                                    <a href="<?= e(adminUrl('courses/edit.php?id=' . (int)$co['id'])) ?>" class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-800 no-underline hover:bg-amber-200">
                                                        <i class="fas fa-plus-circle"></i> Set Short Code
                                                    </a>
                                                <?php else: ?>
                                                    <span class="inline-flex rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-xs font-bold text-[#0B1F3A]">
                                                        <?= e($co['course_code']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="font-mono text-sm font-semibold text-slate-600"><?= (int)$co['last_used'] ?></td>
                                            <td>
                                                <input
                                                    type="number"
                                                    name="start_from[<?= (int)$co['id'] ?>]"
                                                    value="<?= (int)$co['start_from'] ?>"
                                                    min="<?= (int)$co['start_from'] ?>"
                                                    step="1"
                                                    required
                                                    data-course-start
                                                    data-course-id="<?= (int)$co['id'] ?>"
                                                    data-course-code="<?= e($co['needs_code'] ? '' : $co['course_code']) ?>"
                                                    class="form-control font-mono font-semibold"
                                                    style="min-height:42px;"
                                                    aria-label="Start From for <?= e($co['course_name']) ?>"
                                                />
                                            </td>
                                            <td>
                                                <?php if (!empty($co['needs_code'])): ?>
                                                    <span class="text-xs font-medium text-amber-700">Please add a course short code first</span>
                                                <?php else: ?>
                                                    <span
                                                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 border border-emerald-200 px-2.5 py-1 font-mono text-xs font-bold text-emerald-800"
                                                        data-course-preview="<?= (int)$co['id'] ?>"
                                                    >
                                                        <?= e($co['next_preview']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Mobile Card List (Zero Horizontal Scroll) -->
                        <div class="md:hidden mt-4 space-y-3">
                            <?php foreach ($coursesList as $co): ?>
                                <div class="ns-course-card ns-course-row" data-search="<?= e(strtolower($co['course_name'] . ' ' . $co['course_code'])) ?>">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="font-bold text-sm text-slate-900"><?= e($co['course_name']) ?></div>
                                            <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                                <?php if (!empty($co['needs_code'])): ?>
                                                    <a href="<?= e(adminUrl('courses/edit.php?id=' . (int)$co['id'])) ?>" class="rounded-full bg-amber-100 px-2 py-0.5 font-bold text-amber-800 no-underline">Set Short Code</a>
                                                <?php else: ?>
                                                    <span class="rounded bg-slate-100 px-2 py-0.5 font-mono font-bold text-[#0B1F3A]">Code: <?= e($co['course_code']) ?></span>
                                                <?php endif; ?>
                                                <span class="text-slate-500">Last Used: <strong class="font-mono text-slate-700"><?= (int)$co['last_used'] ?></strong></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-3 grid grid-cols-1 gap-2">
                                        <div>
                                            <label class="text-[11px] font-bold uppercase text-slate-500 block mb-1">Start From</label>
                                            <input
                                                type="number"
                                                value="<?= (int)$co['start_from'] ?>"
                                                min="<?= (int)$co['start_from'] ?>"
                                                step="1"
                                                data-course-start-mobile
                                                data-course-id="<?= (int)$co['id'] ?>"
                                                data-course-code="<?= e($co['needs_code'] ? '' : $co['course_code']) ?>"
                                                class="form-control font-mono font-semibold"
                                                style="min-height:44px;"
                                            />
                                        </div>
                                        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-xs">
                                            <span class="text-emerald-700 font-medium">Next Enrollment: </span>
                                            <?php if (!empty($co['needs_code'])): ?>
                                                <span class="text-amber-700 font-semibold">Add short code first</span>
                                            <?php else: ?>
                                                <strong class="font-mono text-emerald-900" data-course-preview-mobile="<?= (int)$co['id'] ?>"><?= e($co['next_preview']) ?></strong>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <p id="nsCourseEmpty" class="hidden py-6 text-center text-sm text-slate-500">No courses match your search.</p>

                        <div class="mt-6 pt-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <p class="text-xs text-slate-500 mb-0">
                                <i class="fas fa-shield-alt text-[#0B1F3A] mr-1"></i>
                                Existing enrollment numbers are never modified. Starting numbers cannot be lowered below previously issued numbers.
                            </p>
                            <button type="submit" class="ns-save-btn">
                                <i class="fas fa-save"></i>
                                <span>Save Settings</span>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </form>
        <?php else: ?>
            <!-- Registration Number Tab -->
            <form method="POST" id="regSettingsForm" class="glass-card p-5 sm:p-6">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="save_registration" />
                <input type="hidden" name="active_tab" value="registration" />

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <div class="lg:col-span-7 space-y-5">
                        <div>
                            <h2 class="text-base font-bold text-[#0B1F3A] m-0">Registration Number Format</h2>
                            <p class="text-xs text-slate-500 mt-1 mb-0">
                                Every student receives one permanent registration number. If a student completes multiple courses, the same registration number is reused automatically.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="regPrefixInput" class="form-label font-bold text-[#0B1F3A]">Registration Prefix</label>
                                <input
                                    type="text"
                                    id="regPrefixInput"
                                    name="reg_prefix"
                                    value="<?= e($regPrefix) ?>"
                                    required
                                    maxlength="12"
                                    pattern="[A-Za-z0-9]{1,12}"
                                    class="form-control font-mono uppercase font-bold text-base"
                                    style="min-height:46px;"
                                    placeholder="ACE"
                                />
                                <p class="mt-1 text-xs text-slate-500 mb-0">Letters and numbers only (no separator).</p>
                            </div>

                            <div>
                                <label class="form-label font-bold text-slate-600">Last Used Number</label>
                                <div class="flex items-center rounded-xl border border-slate-200 bg-slate-50 px-3.5 font-mono text-base font-bold text-slate-700" style="min-height:46px;">
                                    <?= (int)$regLastUsed ?>
                                </div>
                                <p class="mt-1 text-xs text-slate-500 mb-0">Highest issued or reserved serial so far.</p>
                            </div>
                        </div>

                        <div>
                            <label for="regStartFromInput" class="form-label font-bold text-[#0B1F3A]">Start From (Next Registration Number)</label>
                            <input
                                type="number"
                                id="regStartFromInput"
                                name="reg_start_from"
                                value="<?= (int)$regNextStart ?>"
                                min="<?= (int)$regNextStart ?>"
                                step="1"
                                required
                                class="form-control font-mono font-bold text-base"
                                style="min-height:46px; max-width:260px;"
                            />
                            <p class="mt-1.5 text-xs text-slate-500 mb-0">
                                Enter the exact next number to issue (minimum allowed: <strong><?= (int)$regNextStart ?></strong>). Example: enter <strong>16</strong> so the next new student gets <strong><?= e($regPrefix . '16') ?></strong>.
                            </p>
                        </div>

                        <div class="pt-2 flex flex-col sm:flex-row sm:items-center gap-3">
                            <button type="submit" class="ns-save-btn">
                                <i class="fas fa-save"></i>
                                <span>Save Settings</span>
                            </button>
                            <span class="text-xs text-slate-500">Existing student registration numbers remain unchanged.</span>
                        </div>
                    </div>

                    <div class="lg:col-span-5">
                        <div class="ns-preview-box">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-sky-200">Live Preview</div>
                            <div class="mt-2 font-mono text-4xl font-bold tracking-wide text-white" id="regLivePreview">
                                <?= e($regNextPreview) ?>
                            </div>
                            <p class="mt-2.5 text-xs text-slate-200 mb-0">
                                Next new student who does not already have a registration number will receive <strong id="regLivePreviewInline"><?= e($regNextPreview) ?></strong>.
                            </p>
                            <div class="mt-4 pt-3 border-t border-white/15 space-y-1.5 text-xs text-slate-200">
                                <div class="flex justify-between"><span>Example Student 1 (Python):</span><strong class="font-mono text-white" id="regEx1"><?= e($regNextPreview) ?></strong></div>
                                <div class="flex justify-between"><span>Example Student 1 (C++):</span><strong class="font-mono text-white" id="regEx2"><?= e($regNextPreview) ?></strong></div>
                                <div class="flex justify-between"><span>Example Student 2 (Python):</span><strong class="font-mono text-white" id="regEx3"><?= e($regPrefix . ($regNextStart + 1)) ?></strong></div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script>
    (function() {
        const year = <?= json_encode($currentYear) ?>;
        const enrollPrefixInput = document.getElementById('enrollPrefixInput');
        const globalPreview = document.getElementById('globalEnrollPreview');

        const sanitizePrefix = (val) => val.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 12);

        const refreshEnrollPreviews = () => {
            if (!enrollPrefixInput) return;
            const clean = sanitizePrefix(enrollPrefixInput.value);
            if (enrollPrefixInput.value !== clean) enrollPrefixInput.value = clean;
            const p = clean || 'ACE';
            if (globalPreview) globalPreview.textContent = `${p}/${year}/CPP/300`;

            document.querySelectorAll('[data-course-start]').forEach((inp) => {
                const cid = inp.getAttribute('data-course-id');
                const code = inp.getAttribute('data-course-code') || '';
                const val = Math.max(1, parseInt(inp.value || '1', 10) || 1);
                if (code) {
                    const out = `${p}/${year}/${code}/${val}`;
                    const dEl = document.querySelector(`[data-course-preview="${cid}"]`);
                    const mEl = document.querySelector(`[data-course-preview-mobile="${cid}"]`);
                    if (dEl) dEl.textContent = out;
                    if (mEl) mEl.textContent = out;
                }
            });
        };

        if (enrollPrefixInput) {
            enrollPrefixInput.addEventListener('input', refreshEnrollPreviews);
            // Sync desktop & mobile Start From inputs
            document.querySelectorAll('[data-course-start]').forEach((inp) => {
                inp.addEventListener('input', () => {
                    const cid = inp.getAttribute('data-course-id');
                    const mob = document.querySelector(`[data-course-start-mobile][data-course-id="${cid}"]`);
                    if (mob) mob.value = inp.value;
                    refreshEnrollPreviews();
                });
            });
            document.querySelectorAll('[data-course-start-mobile]').forEach((mob) => {
                mob.addEventListener('input', () => {
                    const cid = mob.getAttribute('data-course-id');
                    const desk = document.querySelector(`[data-course-start][data-course-id="${cid}"]`);
                    if (desk) desk.value = mob.value;
                    refreshEnrollPreviews();
                });
            });
        }

        // Course search filter
        const searchInp = document.getElementById('nsCourseSearch');
        const emptyMsg = document.getElementById('nsCourseEmpty');
        if (searchInp) {
            searchInp.addEventListener('input', () => {
                const q = searchInp.value.trim().toLowerCase();
                let visibleRows = 0;
                document.querySelectorAll('.ns-course-row').forEach((el) => {
                    const show = !q || (el.getAttribute('data-search') || '').includes(q);
                    el.style.display = show ? '' : 'none';
                    if (show) visibleRows++;
                });
                if (emptyMsg) emptyMsg.classList.toggle('hidden', visibleRows > 0);
            });
        }

        // Registration live preview
        const regPfx = document.getElementById('regPrefixInput');
        const regStart = document.getElementById('regStartFromInput');
        const regPrev = document.getElementById('regLivePreview');
        const regPrevIn = document.getElementById('regLivePreviewInline');
        const ex1 = document.getElementById('regEx1');
        const ex2 = document.getElementById('regEx2');
        const ex3 = document.getElementById('regEx3');

        const refreshReg = () => {
            if (!regPfx || !regStart) return;
            const clean = sanitizePrefix(regPfx.value);
            if (regPfx.value !== clean) regPfx.value = clean;
            const p = clean || 'ACE';
            const n = Math.max(1, parseInt(regStart.value || '1', 10) || 1);
            const txt = `${p}${n}`;
            if (regPrev) regPrev.textContent = txt;
            if (regPrevIn) regPrevIn.textContent = txt;
            if (ex1) ex1.textContent = txt;
            if (ex2) ex2.textContent = txt;
            if (ex3) ex3.textContent = `${p}${n + 1}`;
        };
        regPfx?.addEventListener('input', refreshReg);
        regStart?.addEventListener('input', refreshReg);
        refreshReg();

        // Save directly without confirmation popup & prevent double-submit
        document.querySelectorAll('#enrollSettingsForm, #regSettingsForm').forEach((form) => {
            form.addEventListener('submit', () => {
                const btn = form.querySelector('button[type="submit"]');
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Saving...</span>';
                }
            });
        });
    })();
    </script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>
</body>
</html>
