<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if (!isset($form) || !is_array($form)) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isEdit          = !empty($isEdit);
$courseId        = (int)($id ?? 0);
$currentThumbUrl = (string)($currentThumbUrl ?? '');
$allCategories   = function_exists('getCourseCategories') ? getCourseCategories(false) : [];
$pageHeading     = $isEdit ? ('Edit Course: ' . e((string)($course['title'] ?? ''))) : 'Add New Course';
$submitLabel     = $isEdit ? 'Save Changes' : 'Create Course';
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center flex-wrap gap-3">
        <div>
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Courses Management</div>
            <h1 class="page-title"><?= $pageHeading ?></h1>
        </div>
        <div class="flex gap-2">
            <?php if ($isEdit): ?>
                <a href="view.php?id=<?= $courseId ?>" class="btn-outline-grad"><i class="fas fa-eye"></i> View</a>
            <?php endif; ?>
            <a href="index.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back<?= $isEdit ? '' : ' to Courses' ?>
            </a>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger rounded-2xl"><i class="fas fa-exclamation-circle mr-1"></i> <?= e($error) ?></div>
    <?php endif; ?>

    <div class="glass-card admin-form-card">
        <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $courseId ?>" />
            <?php endif; ?>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                <div class="md:col-span-4">
                    <label class="form-label">Course Code <span class="text-red-600">*</span></label>
                    <input type="text" name="course_code" class="form-control" required maxlength="50" pattern="[A-Za-z0-9\-]{1,50}" title="Alphanumeric characters and hyphens only (max 50 characters)" value="<?= e($form['course_code']) ?>" placeholder="e.g. ASESD-101" />
                </div>
                <div class="md:col-span-5">
                    <label class="form-label">Course Title <span class="text-red-600">*</span></label>
                    <input type="text" name="title" class="form-control" required maxlength="200" value="<?= e($form['title']) ?>" placeholder="e.g. Diploma in Full Stack Web Engineering" />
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
                        <label class="form-label !mb-0">Short Description (Max 500 chars) <span class="text-red-600">*</span></label>
                        <small class="text-xs text-slate-500 font-semibold" id="shortDescCounter">0 / 500</small>
                    </div>
                    <textarea name="short_description" id="shortDescInput" class="form-control" rows="2" required maxlength="500" placeholder="Concise summary shown on homepage course cards"><?= e($form['short_description']) ?></textarea>
                </div>

                <div class="md:col-span-12">
                    <label class="form-label">Full Syllabus / Detailed Curriculum</label>
                    <textarea name="full_syllabus" class="form-control" rows="5" placeholder="Detailed curriculum modules shown on Course Details page"><?= e($form['full_syllabus']) ?></textarea>
                </div>

                <div class="md:col-span-4">
                    <label class="form-label">Duration <span class="text-red-600">*</span></label>
                    <input type="text" name="duration" class="form-control" required maxlength="100" value="<?= e($form['duration']) ?>" placeholder="e.g. 6 Months" />
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">Eligibility</label>
                    <input type="text" name="eligibility" class="form-control" maxlength="255" value="<?= e($form['eligibility']) ?>" placeholder="e.g. 10+2 / Any Graduate" />
                </div>
                <div class="md:col-span-2">
                    <label class="form-label">Display Order</label>
                    <input type="number" name="display_order" class="form-control" value="<?= e($form['display_order']) ?>" />
                </div>
                <div class="md:col-span-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="1" <?= (string)$form['status'] === '1' ? 'selected' : '' ?>>Active (Visible)</option>
                        <option value="0" <?= (string)$form['status'] === '0' ? 'selected' : '' ?>>Draft / Hidden</option>
                    </select>
                </div>

                <div class="md:col-span-4">
                    <label class="form-label">Original Fee (₹)</label>
                    <input type="number" step="0.01" min="0" name="original_price" class="form-control" value="<?= e($form['original_price']) ?>" placeholder="0.00" />
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">Discounted Fee (₹)</label>
                    <input type="number" step="0.01" min="0" name="discount_price" class="form-control" value="<?= e($form['discount_price']) ?>" placeholder="0.00" />
                </div>
                <div class="md:col-span-4">
                    <label class="form-label">Batch Start Date (Optional)</label>
                    <input type="date" name="start_date" class="form-control" value="<?= e($form['start_date']) ?>" />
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
                                    style="width:120px;height:78px;border-radius:10px;border:1px solid #cbd5e1;object-fit:cover;background:#fff;display:block;" />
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
                    <?php if ($isEdit && !empty($course['syllabus'])): ?>
                        <div class="text-xs text-slate-500 mt-1"><i class="fas fa-file-pdf text-red-600 mr-1"></i> Existing PDF: <?= e((string)$course['syllabus']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="md:col-span-12">
                    <label class="form-label">Key Learning Modules / Outcomes</label>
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

    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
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
    </script>
</body>
</html>
