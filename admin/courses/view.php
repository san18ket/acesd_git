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
    <title><?= e($course['title']) ?> — Course Details</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <div class="vapp-pms-wrap">
            <!-- Compact Header Banner -->
            <div class="client-header">
                <div class="header-content">
                    <div class="header-with-actions">
                        <div class="header-title-section">
                            <div class="client-title-row">
                                <h1 class="client-title"><?= e($course['title']) ?></h1>
                                <span class="header-status-pill <?= $isActive ? 'is-success' : 'is-warning' ?>"><?= $isActive ? 'Active (Public)' : 'Hidden / Archived' ?></span>
                            </div>
                            <div class="client-meta">
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-barcode"></i>
                                    <span><?= e($course['course_code']) ?></span>
                                </span>
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-clock"></i>
                                    <span><?= e($course['duration']) ?></span>
                                </span>
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-user-graduate"></i>
                                    <span><?= number_format((int)($course['enrolled_students_count'] ?? 0)) ?> Enrolled</span>
                                </span>
                                <span class="client-meta-item">
                                    <i class="fa-solid fa-link"></i>
                                    <span><?= e($course['slug']) ?></span>
                                </span>
                            </div>
                        </div>
                        <div class="action-buttons">
                            <?php if ($sylUrl): ?>
                                <a href="<?= e($sylUrl) ?>" target="_blank" class="vapp-btn-action">
                                    <i class="fa-solid fa-file-pdf"></i>
                                    <span>View Syllabus PDF</span>
                                </a>
                            <?php endif; ?>
                            <a href="edit.php?id=<?= $id ?>" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-pen-to-square"></i>
                                <span>Edit Course</span>
                            </a>
                            <a href="index.php" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>Back to Courses</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 1: Course Details -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern client">
                            <i class="fa-solid fa-book-open"></i>
                        </div>
                        <h3 class="card-title-modern">Course Overview</h3>
                    </div>
                    <div class="card-badge">ID: #<?= e(str_pad((string)$id, 4, '0', STR_PAD_LEFT)) ?></div>
                </div>
                <div class="card-body-modern">
                    <div class="contact-layout">
                        <?php if ($thumbUrl): ?>
                        <div class="owner-photo-box" style="width:128px;height:96px;">
                            <img src="<?= e($thumbUrl) ?>" alt="Course Thumbnail" />
                        </div>
                        <?php endif; ?>
                        <div class="info-grid">
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-barcode"></i>Course Code</span>
                                <span class="info-value-modern mono"><?= e($course['course_code']) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-clock"></i>Duration</span>
                                <span class="info-value-modern"><?= e($course['duration']) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user-check"></i>Eligibility</span>
                                <span class="info-value-modern"><?= e($course['eligibility'] ?: 'Open to All') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-arrow-up-1-9"></i>Display Order</span>
                                <span class="info-value-modern mono">#<?= (int)$course['display_order'] ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user-graduate"></i>Enrolled Students</span>
                                <span class="info-value-modern mono"><?= number_format((int)($course['enrolled_students_count'] ?? 0)) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-link"></i>Slug</span>
                                <span class="info-value-modern mono"><?= e($course['slug']) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 2: Curriculum & Description -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern contact">
                            <i class="fa-solid fa-align-left"></i>
                        </div>
                        <h3 class="card-title-modern">Description &amp; Syllabus</h3>
                    </div>
                </div>
                <div class="card-body-modern">
                    <div class="address-box">
                        <div class="address-content">
                            <div class="box-subtitle">Short Description</div>
                            <div style="white-space: pre-wrap;"><?= e((string)$course['short_description']) ?></div>
                        </div>
                    </div>
                    <div class="address-box mt-4" style="border-left-color:#002d54;">
                        <div class="address-content">
                            <div class="box-subtitle">Full Syllabus</div>
                            <?php if (!empty($course['full_syllabus'])): ?>
                                <div style="white-space: pre-wrap;"><?= e((string)$course['full_syllabus']) ?></div>
                            <?php else: ?>
                                <span class="text-slate-400 italic">No detailed syllabus entered.</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($includes)): ?>
            <!-- Card 3: Learning Modules -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern address">
                            <i class="fa-solid fa-list-check"></i>
                        </div>
                        <h3 class="card-title-modern">Learning Modules</h3>
                    </div>
                    <div class="card-badge"><?= count($includes) ?> Module(s)</div>
                </div>
                <div class="card-body-modern">
                    <div class="info-grid">
                        <?php foreach ($includes as $mIdx => $item): ?>
                        <div class="info-item-modern">
                            <span class="info-label-modern"><i class="fa-solid fa-circle-check"></i>Module <?= $mIdx + 1 ?></span>
                            <span class="info-value-modern"><?= e($item) ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Card 4: Roadmap Stages -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern projects">
                            <i class="fa-solid fa-diagram-project"></i>
                        </div>
                        <h3 class="card-title-modern">Roadmap Flowchart Stages</h3>
                    </div>
                    <div class="card-badge"><?= count($roadmap) ?> Stage(s)</div>
                </div>
                <div class="card-body-modern">
                    <?php if (!empty($roadmap)): ?>
                        <div class="project-list">
                            <?php foreach ($roadmap as $rIdx => $rm): ?>
                            <div class="project-item">
                                <div>
                                    <div class="project-name"><?= e(str_pad((string)($rIdx + 1), 2, '0', STR_PAD_LEFT) . '. ' . (string)($rm['title'] ?? '')) ?></div>
                                    <?php if (!empty($rm['phase'])): ?>
                                        <div class="project-meta-info">Phase: <?= e((string)$rm['phase']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="project-actions">
                                    <span class="project-status in-progress">Stage <?= $rIdx + 1 ?></span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-sitemap"></i>
                            <h4>Public Syllabus Layout</h4>
                            <p>Course syllabus details are displayed on the public <code>syllabus.php</code> page.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
