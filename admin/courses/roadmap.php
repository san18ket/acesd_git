<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$courses = getAllCourses();
$selectedCourseId = (int)($_GET['course_id'] ?? $_POST['course_id'] ?? ($courses[0]['id'] ?? 0));
$selectedCourse   = $selectedCourseId > 0 ? getCourseById($selectedCourseId) : null;
if (!$selectedCourse && !empty($courses)) {
    $selectedCourse   = $courses[0];
    $selectedCourseId = (int)$selectedCourse['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedCourse) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('roadmap_error', 'Invalid CSRF security token. Please refresh and try again.');
        redirect('roadmap.php?course_id=' . $selectedCourseId);
    }

    $adminId   = (int)($_SESSION['admin_id'] ?? 0);
    $action    = trim((string)($_POST['action'] ?? 'save'));
    $rawStages = $action === 'clear_custom' ? [] : ($_POST['roadmap'] ?? []);
    $res       = saveCourseRoadmap($selectedCourseId, $rawStages, $adminId);

    flashSet($res['success'] ? 'roadmap_success' : 'roadmap_error', (string)$res['message']);
    redirect('roadmap.php?course_id=' . $selectedCourseId);
}

$customStages     = ($selectedCourse && is_array($selectedCourse['roadmap'] ?? null)) ? array_values($selectedCourse['roadmap']) : [];
$suggestedStages  = $selectedCourse ? getCourseRoadmapSuggestions($selectedCourseId, $selectedCourse) : [];
$isUsingCustom    = !empty($customStages);
$flashSuccess     = flashGet('roadmap_success');
$flashError       = flashGet('roadmap_error');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .admin-bp-canvas {
            background-color: #fbfaf7;
            background-image:
                radial-gradient(rgba(28, 89, 115, 0.16) 1px, transparent 1px),
                linear-gradient(to right, rgba(20, 38, 48, 0.03) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(20, 38, 48, 0.03) 1px, transparent 1px);
            background-size: 20px 20px, 80px 80px, 80px 80px;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center flex-wrap gap-3">
        <div>
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Courses Management</div>
            <h1 class="page-title">Course Roadmap Flowchart Builder</h1>
        </div>
        <div class="flex gap-2 items-center flex-wrap">
            <?php if (!empty($courses)): ?>
            <form method="GET" class="flex gap-2 items-center">
                <select name="course_id" class="form-select" onchange="this.form.submit()" aria-label="Select course">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                            <?= e($c['course_code']) ?> &mdash; <?= e($c['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
            <?php if ($selectedCourse): ?>
                <a href="edit.php?id=<?= $selectedCourseId ?>" class="btn-outline-grad"><i class="fas fa-pen"></i> Edit Course</a>
                <a href="<?= e(appUrl('syllabus.php?id=' . $selectedCourseId)) ?>" target="_blank" rel="noopener noreferrer" class="btn-outline-grad">
                    <i class="fas fa-external-link-alt"></i> Live Syllabus
                </a>
            <?php endif; ?>
            <a href="index.php" class="btn-back"><i class="fas fa-arrow-left"></i> All Courses</a>
        </div>
    </div>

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
        <div class="glass-card text-center py-12">
            <i class="fas fa-sitemap text-3xl text-slate-400 mb-3 block"></i>
            <h2 class="text-lg font-bold text-slate-800">No Courses Found</h2>
            <p class="text-sm text-slate-500 mt-1 mb-4">Create a course first before configuring its learning flowchart.</p>
            <a href="add.php" class="btn-primary-grad"><i class="fas fa-plus"></i> Add New Course</a>
        </div>
    <?php else: ?>
        <!-- Stage Editor Card -->
        <div class="glass-card admin-form-card mb-6">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3 mb-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge bg-[#0284c7] text-white"><?= e((string)$selectedCourse['course_code']) ?></span>
                        <h2 class="text-base font-bold text-slate-800 m-0"><?= e((string)$selectedCourse['title']) ?></h2>
                        <span class="badge <?= $isUsingCustom ? 'bg-emerald-600 text-white' : 'bg-amber-100 text-amber-800 border border-amber-200' ?>">
                            <?= $isUsingCustom ? 'Custom Flowchart (' . count($customStages) . ' Stages)' : 'Auto-Derived Mode (' . count($suggestedStages) . ' Stages)' ?>
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">
                        Arrange sequential milestone blocks shown in the blueprint flowchart at the bottom of <code>syllabus.php?id=<?= $selectedCourseId ?></code>.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <?php if (!empty($suggestedStages)): ?>
                        <button type="button" id="importSuggestedBtn" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-magic mr-1"></i> Import from Syllabus / Modules (<?= count($suggestedStages) ?>)
                        </button>
                    <?php endif; ?>
                    <button type="button" id="addRoadmapStageBtn" class="btn btn-primary btn-sm" style="background:#002d54;border-color:#002d54;">
                        <i class="fas fa-plus mr-1"></i> Add Flowchart Stage
                    </button>
                </div>
            </div>

            <form method="POST" id="roadmapForm">
                <?= csrfField() ?>
                <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>" />

                <div id="adminRoadmapBuilder" class="space-y-3">
                    <?php foreach ($customStages as $idx => $st): ?>
                        <div class="roadmap-stage-card rounded-2xl border border-slate-200 bg-slate-50/80 p-3.5">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                                <div class="flex items-center gap-2">
                                    <span class="rm-order-badge inline-flex items-center justify-center rounded-lg bg-[#142630] px-2.5 py-1 font-mono text-xs font-bold text-white">
                                        <?= str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT) ?>
                                    </span>
                                    <span class="rm-role-label text-xs font-semibold uppercase tracking-wider text-slate-500">
                                        <?= $idx === 0 ? 'Entry Gate' : 'Flowchart Stage' ?>
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button type="button" class="btn btn-outline-secondary btn-sm move-stage-up-btn" title="Move Up" aria-label="Move stage up"><i class="fas fa-arrow-up"></i></button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm move-stage-down-btn" title="Move Down" aria-label="Move stage down"><i class="fas fa-arrow-down"></i></button>
                                    <button type="button" class="btn btn-danger btn-sm remove-stage-btn" title="Remove Stage" aria-label="Remove stage"><i class="fas fa-times"></i></button>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                                <div class="md:col-span-3">
                                    <label class="form-label text-xs">Phase / Timeline</label>
                                    <input type="text" data-field="phase" name="roadmap[<?= (int)$idx ?>][phase]" class="form-control" maxlength="60" value="<?= e((string)($st['phase'] ?? '')) ?>" placeholder="e.g. Weeks 1–4" />
                                </div>
                                <div class="md:col-span-4">
                                    <label class="form-label text-xs">Milestone Title <span class="text-red-600">*</span></label>
                                    <input type="text" data-field="title" name="roadmap[<?= (int)$idx ?>][title]" class="form-control" maxlength="160" required value="<?= e((string)($st['title'] ?? '')) ?>" placeholder="e.g. Core Foundations &amp; Syntax" />
                                </div>
                                <div class="md:col-span-5">
                                    <label class="form-label text-xs">Key Focus / Outcome</label>
                                    <input type="text" data-field="summary" name="roadmap[<?= (int)$idx ?>][summary]" class="form-control" maxlength="400" value="<?= e((string)($st['summary'] ?? '')) ?>" placeholder="What learners build or master at this stage" />
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="adminRoadmapEmpty" class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-xs text-slate-600 <?= !empty($customStages) ? 'hidden' : '' ?>">
                    <strong>No custom stages saved yet.</strong> Click <strong>Import from Syllabus / Modules</strong> or <strong>Add Flowchart Stage</strong> to customize this course's roadmap, or leave empty to auto-derive on <code>syllabus.php</code>.
                </div>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" name="action" value="save" class="btn-primary-grad">
                            <i class="fas fa-save"></i> Save Flowchart Roadmap
                        </button>
                        <?php if ($isUsingCustom): ?>
                            <button type="submit" name="action" value="clear_custom" class="btn btn-outline-secondary" onclick="return confirm('Clear custom flowchart stages and let syllabus.php auto-derive from syllabus modules?');">
                                <i class="fas fa-undo mr-1"></i> Reset to Auto-Derived
                            </button>
                        <?php endif; ?>
                    </div>
                    <span class="text-xs text-slate-500">Live Blueprint Preview updates automatically below as you edit.</span>
                </div>
            </form>
        </div>

        <!-- Live Blueprint Flowchart Preview -->
        <div class="overflow-hidden rounded-3xl border border-[#cfc9bc] bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 bg-[#142630] px-6 py-4 text-white">
                <div>
                    <div class="font-mono text-[11px] font-semibold tracking-widest text-[#ffb07c] uppercase">Live Blueprint Preview // syllabus.php</div>
                    <h3 class="text-lg font-semibold m-0 mt-0.5 text-white">Learning Progression Flowchart</h3>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <span id="previewStageCountBadge" class="rounded-full border border-white/20 bg-white/10 px-3 py-1 font-mono text-[11px] text-white">0 STAGES</span>
                    <?php if (!empty($selectedCourse['duration'])): ?>
                        <span class="rounded-full border border-white/20 bg-white/10 px-3 py-1 text-white"><?= e((string)$selectedCourse['duration']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div id="adminFlowchartPreview" class="admin-bp-canvas p-6"></div>
        </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
    <?php if ($selectedCourse): ?>
    <script>
    (function() {
        const SUGGESTED_STAGES = <?= json_encode($suggestedStages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const builder   = document.getElementById('adminRoadmapBuilder');
        const emptyBox  = document.getElementById('adminRoadmapEmpty');
        const addBtn    = document.getElementById('addRoadmapStageBtn');
        const importBtn = document.getElementById('importSuggestedBtn');
        const previewEl = document.getElementById('adminFlowchartPreview');
        const countEl   = document.getElementById('previewStageCountBadge');
        if (!builder || !addBtn || !previewEl) return;

        function escapeHtml(str) {
            return String(str || '').replace(/[&<>"']/g, function(ch) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
            });
        }

        function collectStages() {
            const out = [];
            builder.querySelectorAll('.roadmap-stage-card').forEach(function(card, idx) {
                const phase   = (card.querySelector('[data-field="phase"]')?.value || '').trim();
                const title   = (card.querySelector('[data-field="title"]')?.value || '').trim();
                const summary = (card.querySelector('[data-field="summary"]')?.value || '').trim();
                if (phase || title || summary) {
                    out.push({
                        phase: phase || ('Stage ' + String(idx + 1).padStart(2, '0')),
                        title: title || phase || ('Stage ' + (idx + 1)),
                        summary: summary
                    });
                }
            });
            return out;
        }

        function renderBlueprintPreview() {
            const custom = collectStages();
            const stages = custom.length ? custom : SUGGESTED_STAGES;
            const total  = stages.length;
            if (countEl) {
                countEl.textContent = total + ' ' + (total === 1 ? 'STAGE' : 'STAGES') + (custom.length ? ' (CUSTOM)' : ' (AUTO)');
            }
            if (!total) {
                previewEl.innerHTML = '<div class="rounded-2xl border border-dashed border-slate-300 bg-white/80 p-6 text-center text-xs text-slate-500">Add a stage above to preview the blueprint flowchart diagram.</div>';
                return;
            }

            let html = '';
            for (let start = 0; start < total; start += 4) {
                const chunk = stages.slice(start, start + 4);
                const gridCols = chunk.length === 1 ? 'lg:grid-cols-1 max-w-md mx-auto'
                    : (chunk.length === 2 ? 'lg:grid-cols-2 max-w-4xl mx-auto'
                    : (chunk.length === 3 ? 'lg:grid-cols-3' : 'lg:grid-cols-4'));

                if (start > 0) {
                    html += '<div class="flex justify-center py-3"><span class="text-sky-800 font-bold">&darr;</span></div>';
                }
                html += '<div class="grid gap-4 lg:gap-7 ' + gridCols + '">';
                chunk.forEach(function(st, cIdx) {
                    const gIdx = start + cIdx;
                    const code = String(gIdx + 1).padStart(2, '0');
                    const isFirst = gIdx === 0;
                    const isLast  = gIdx === total - 1;
                    const isStaggered = chunk.length > 1 && (cIdx % 2 === 1);
                    const isRowLast = cIdx === chunk.length - 1;
                    const goesDown = cIdx % 2 === 0;

                    html += '<div class="relative ' + (isStaggered ? 'lg:mt-8' : '') + '">';
                    html += '  <div class="rounded-2xl border ' + (isLast ? 'border-orange-300' : 'border-slate-300') + ' bg-white shadow-sm overflow-hidden">';
                    html += '    <div class="flex items-center justify-between gap-2 border-b px-3.5 py-2 ' + (isLast ? 'border-orange-200 bg-orange-50' : 'border-slate-200 bg-slate-100/80') + '">';
                    html += '      <div class="flex items-center gap-2"><span class="inline-flex size-6 items-center justify-center rounded-md font-mono text-[11px] font-bold text-white ' + (isLast ? 'bg-orange-500' : 'bg-[#142630]') + '">' + code + '</span><span class="font-mono text-[10px] font-bold uppercase text-slate-500">' + (isFirst ? 'Entry' : (isLast ? 'Capstone' : 'Stage ' + code)) + '</span></div>';
                    html += '      <span class="rounded-full border border-sky-200 bg-white px-2 py-0.5 text-[10px] font-semibold text-sky-900">' + escapeHtml(st.phase) + '</span>';
                    html += '    </div>';
                    html += '    <div class="p-3.5">';
                    html += '      <div class="text-sm font-semibold text-slate-900">' + escapeHtml(st.title) + '</div>';
                    if (st.summary) {
                        html += '    <div class="mt-1 text-xs text-slate-600">' + escapeHtml(st.summary) + '</div>';
                    }
                    html += '    </div>';
                    html += '  </div>';
                    if (!isRowLast) {
                        html += '<div aria-hidden="true" class="hidden lg:block pointer-events-none absolute -right-7 ' + (goesDown ? 'top-8' : 'top-2') + '"><svg width="28" height="36" viewBox="0 0 36 44" fill="none"><path d="' + (goesDown ? 'M0 10 H15 V34 H32' : 'M0 34 H15 V10 H32') + '" stroke="#1C5973" stroke-width="2" stroke-linecap="round"/><path d="' + (goesDown ? 'M27 29 L33 34 L27 39' : 'M27 5 L33 10 L27 15') + '" stroke="#ff7a2f" stroke-width="2" stroke-linecap="round"/></svg></div>';
                    }
                    html += '</div>';
                });
                html += '</div>';
            }

            html += '<div class="flex justify-center py-3"><svg width="28" height="32" viewBox="0 0 28 36" fill="none"><path d="M14 0 V28" stroke="#1C5973" stroke-width="2" stroke-dasharray="4 3"/><path d="M8 23 L14 31 L20 23" stroke="#ff7a2f" stroke-width="2" stroke-linecap="round"/></svg></div>';
            html += '<div class="mx-auto max-w-3xl rounded-2xl bg-[#142630] px-5 py-3.5 text-white flex items-center justify-between gap-3"><div class="text-xs font-semibold">Terminal Gate: Practical Assessment, Capstone Viva &amp; Official ACESD Certificate (Reg. No. E-3864)</div><span class="rounded-full bg-orange-500 px-3 py-1 text-[11px] font-bold">CERTIFIED</span></div>';
            previewEl.innerHTML = html;
        }

        function reIndexStages() {
            const cards = builder.querySelectorAll('.roadmap-stage-card');
            if (emptyBox) emptyBox.classList.toggle('hidden', cards.length > 0);
            cards.forEach(function(card, idx) {
                const code = String(idx + 1).padStart(2, '0');
                const badge = card.querySelector('.rm-order-badge');
                const role  = card.querySelector('.rm-role-label');
                if (badge) badge.textContent = code;
                if (role)  role.textContent  = idx === 0 ? 'Entry Gate' : (idx === cards.length - 1 ? 'Capstone Stage' : 'Flowchart Stage');

                const ph  = card.querySelector('[data-field="phase"]');
                const ttl = card.querySelector('[data-field="title"]');
                const sum = card.querySelector('[data-field="summary"]');
                if (ph)  ph.name  = 'roadmap[' + idx + '][phase]';
                if (ttl) ttl.name = 'roadmap[' + idx + '][title]';
                if (sum) sum.name = 'roadmap[' + idx + '][summary]';
            });
            renderBlueprintPreview();
        }

        function createStageCard(phase, title, summary) {
            const card = document.createElement('div');
            card.className = 'roadmap-stage-card rounded-2xl border border-slate-200 bg-slate-50/80 p-3.5';
            card.innerHTML = ''
                + '<div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">'
                + '  <div class="flex items-center gap-2">'
                + '    <span class="rm-order-badge inline-flex items-center justify-center rounded-lg bg-[#142630] px-2.5 py-1 font-mono text-xs font-bold text-white">01</span>'
                + '    <span class="rm-role-label text-xs font-semibold uppercase tracking-wider text-slate-500">Flowchart Stage</span>'
                + '  </div>'
                + '  <div class="flex items-center gap-1.5">'
                + '    <button type="button" class="btn btn-outline-secondary btn-sm move-stage-up-btn" title="Move Up" aria-label="Move stage up"><i class="fas fa-arrow-up"></i></button>'
                + '    <button type="button" class="btn btn-outline-secondary btn-sm move-stage-down-btn" title="Move Down" aria-label="Move stage down"><i class="fas fa-arrow-down"></i></button>'
                + '    <button type="button" class="btn btn-danger btn-sm remove-stage-btn" title="Remove Stage" aria-label="Remove stage"><i class="fas fa-times"></i></button>'
                + '  </div>'
                + '</div>'
                + '<div class="grid grid-cols-1 md:grid-cols-12 gap-3">'
                + '  <div class="md:col-span-3"><label class="form-label text-xs">Phase / Timeline</label><input type="text" data-field="phase" class="form-control" maxlength="60" placeholder="e.g. Weeks 1–4" /></div>'
                + '  <div class="md:col-span-4"><label class="form-label text-xs">Milestone Title <span class="text-red-600">*</span></label><input type="text" data-field="title" class="form-control" maxlength="160" required placeholder="e.g. Core Foundations &amp; Syntax" /></div>'
                + '  <div class="md:col-span-5"><label class="form-label text-xs">Key Focus / Outcome</label><input type="text" data-field="summary" class="form-control" maxlength="400" placeholder="What learners build or master at this stage" /></div>'
                + '</div>';
            card.querySelector('[data-field="phase"]').value   = phase || '';
            card.querySelector('[data-field="title"]').value   = title || '';
            card.querySelector('[data-field="summary"]').value = summary || '';
            builder.appendChild(card);
        }

        addBtn.addEventListener('click', function() {
            const nextNum = builder.querySelectorAll('.roadmap-stage-card').length + 1;
            createStageCard('Stage ' + String(nextNum).padStart(2, '0'), '', '');
            reIndexStages();
        });

        if (importBtn) {
            importBtn.addEventListener('click', function() {
                if (!SUGGESTED_STAGES.length) return;
                if (builder.querySelectorAll('.roadmap-stage-card').length > 0 && !confirm('Replace the current editor stages with stages imported from LMS Modules / Syllabus?')) {
                    return;
                }
                builder.innerHTML = '';
                SUGGESTED_STAGES.forEach(function(st) {
                    createStageCard(st.phase, st.title, st.summary);
                });
                reIndexStages();
            });
        }

        builder.addEventListener('click', function(ev) {
            const card = ev.target.closest('.roadmap-stage-card');
            if (!card) return;
            if (ev.target.closest('.remove-stage-btn')) {
                card.remove();
                reIndexStages();
            } else if (ev.target.closest('.move-stage-up-btn') && card.previousElementSibling) {
                builder.insertBefore(card, card.previousElementSibling);
                reIndexStages();
            } else if (ev.target.closest('.move-stage-down-btn') && card.nextElementSibling) {
                builder.insertBefore(card.nextElementSibling, card);
                reIndexStages();
            }
        });

        builder.addEventListener('input', renderBlueprintPreview);
        reIndexStages();
    })();
    </script>
    <?php endif; ?>
</body>
</html>
