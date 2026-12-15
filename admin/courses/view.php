<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$id     = (int)($_GET['id'] ?? 0);
$course = getCourseById($id);
if (!$course) {
    flashSet('courses_error', 'Course not found.');
    redirect('index.php');
}

$thumbUrl = !empty($course['thumbnail_path']) ? resolveUploadUrl('courses_thumbnails', (string)$course['thumbnail_path']) : '';
$sylUrl   = !empty($course['syllabus']) ? resolveUploadUrl('courses_syllabus', (string)$course['syllabus']) : '';
$includes = is_array($course['includes']) ? $course['includes'] : [];
$roadmap  = is_array($course['roadmap'] ?? null) ? $course['roadmap'] : [];
$isActive = (int)$course['status'] === 1;
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?= renderListingPageHeader([
        'title'       => (string)$course['title'],
        'description' => 'Code: ' . (string)$course['course_code'] . ' | Slug: ' . (string)$course['slug'],
        'badge'       => $isActive ? 'Active (Public)' : 'Hidden / Archived',
        'icon'        => 'fas fa-book-open',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Courses', 'url' => adminUrl('courses/index.php')],
            ['label' => 'Course Details'],
        ],
        'actions'     => '<a href="edit.php?id=' . $id . '" class="btn btn-primary"><i class="fas fa-pen"></i><span>Edit</span></a>'
                       . '<a href="index.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back</span></a>',
    ]) ?>
    <?= renderListingMobileHeader([
        'title'       => (string)$course['title'],
        'back_url'    => adminUrl('courses/index.php'),
        'show_search' => false,
        'action_html' => '<a href="edit.php?id=' . $id . '" class="mv-add-btn"><i class="fas fa-pen"></i><span>Edit</span></a>',
    ]) ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-8">
            <div class="glass-card">
                <h6 class="font-bold uppercase text-slate-500 text-xs mb-2">Short Description</h6>
                <p class="mb-5 text-sm leading-relaxed"><?= nl2br(e($course['short_description'])) ?></p>

                <h6 class="font-bold uppercase text-slate-500 text-xs mb-2">Full Syllabus</h6>
                <p class="mb-5 text-sm leading-relaxed"><?= !empty($course['full_syllabus']) ? nl2br(e($course['full_syllabus'])) : '<span class="text-slate-400 italic">No detailed syllabus entered.</span>' ?></p>

                <?php if (!empty($includes)): ?>
                    <h6 class="font-bold uppercase text-slate-500 text-xs mb-2">Learning Modules</h6>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mb-5">
                        <?php foreach ($includes as $item): ?>
                            <div class="p-2.5 bg-slate-50 rounded-lg border border-slate-200 text-xs font-semibold"><i class="fas fa-check text-emerald-600 mr-1"></i> <?= e($item) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h6 class="font-bold uppercase text-slate-500 text-xs mb-2">Roadmap Flowchart Stages</h6>
                <?php if (!empty($roadmap)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <?php foreach ($roadmap as $rIdx => $rm): ?>
                            <div class="p-2.5 bg-sky-50/70 rounded-lg border border-sky-200 text-xs">
                                <span class="font-mono font-bold text-sky-900 mr-1"><?= str_pad((string)($rIdx + 1), 2, '0', STR_PAD_LEFT) ?>.</span>
                                <strong><?= e((string)($rm['title'] ?? '')) ?></strong>
                                <?php if (!empty($rm['phase'])): ?><span class="text-slate-500 ml-1">(<?= e((string)$rm['phase']) ?>)</span><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-xs text-slate-500">Auto-derived from LMS modules / syllabus headings on <code>syllabus.php</code>. <a href="roadmap.php?course_id=<?= $id ?>" class="text-[#0284c7] underline">Customize Flowchart</a></p>
                <?php endif; ?>
            </div>
        </div>
        <div class="lg:col-span-4">
            <div class="glass-card">
                <?php if ($thumbUrl): ?>
                    <img src="<?= e($thumbUrl) ?>" alt="" class="w-full rounded-xl mb-4 border border-slate-200" />
                <?php endif; ?>
                <div class="mb-2 flex justify-between text-sm"><span class="text-slate-500">Duration</span><strong><?= e($course['duration']) ?></strong></div>
                <div class="mb-2 flex justify-between text-sm"><span class="text-slate-500">Eligibility</span><strong><?= e($course['eligibility'] ?: 'Open to All') ?></strong></div>
                <div class="mb-2 flex justify-between text-sm"><span class="text-slate-500">Display Order</span><strong>#<?= (int)$course['display_order'] ?></strong></div>
                <div class="mb-2 flex justify-between text-sm"><span class="text-slate-500">Enrolled Students</span><strong><?= number_format((int)($course['enrolled_students_count'] ?? 0)) ?></strong></div>
                <div class="mb-2 flex justify-between text-sm"><span class="text-slate-500">Original Fee</span><strong>₹<?= number_format((float)$course['original_price'], 2) ?></strong></div>
                <div class="mb-4 flex justify-between text-sm"><span class="text-slate-500">Discounted Fee</span><strong class="text-emerald-600">₹<?= number_format((float)$course['discount_price'], 2) ?></strong></div>

                <div class="grid gap-2">
                    <a href="roadmap.php?course_id=<?= $id ?>" class="btn btn-outline-secondary btn-sm w-full">
                        <i class="fas fa-sitemap mr-1"></i> Manage Roadmap Flowchart
                    </a>
                    <a href="<?= e(adminUrl('course-content/index.php?course_id=' . $id)) ?>" class="btn btn-outline-secondary btn-sm w-full">
                        <i class="fas fa-layer-group mr-1"></i> Manage LMS Modules &amp; Lessons
                    </a>
                    <?php if ($sylUrl): ?>
                        <a href="<?= e($sylUrl) ?>" target="_blank" class="btn btn-outline-secondary btn-sm w-full">
                            <i class="fas fa-file-pdf mr-1"></i> View Uploaded PDF
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
