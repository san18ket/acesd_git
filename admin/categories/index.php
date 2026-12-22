<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$error   = '';
$editCat = null;
$editId  = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $editCat = getCourseCategoryById($editId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'save_category') {
            $catId    = (int)($_POST['category_id'] ?? 0);
            $existing = $catId > 0 ? getCourseCategoryById($catId) : null;
            $res      = saveCourseCategory([
                'name'          => (string)($_POST['name'] ?? ''),
                'display_order' => $existing ? (string)$existing['display_order'] : '0',
                'status'        => $existing ? (string)$existing['status'] : '1',
            ], $catId);
            if (!empty($res['success'])) {
                flashSet('categories_success', $catId > 0 ? 'Category updated successfully.' : 'Category created successfully.');
                redirect('index.php');
            }
            $error = (string)($res['message'] ?? 'Unable to save category.');
        } elseif ($action === 'toggle_category') {
            $catId  = (int)($_POST['category_id'] ?? 0);
            $status = (int)($_POST['status'] ?? 0) === 1 ? 1 : 0;
            if (toggleCourseCategoryStatus($catId, $status)) {
                flashSet('categories_success', 'Category visibility updated.');
                redirect('index.php');
            }
            $error = 'Unable to update category visibility.';
        } elseif ($action === 'delete_category') {
            $catId = (int)($_POST['category_id'] ?? 0);
            $actor = currentAdminDeleteActor();
            $auth  = canDeleteRecord('course_categories', $actor, $catId);
            if (!$auth['allowed']) {
                logDeniedDeletionAttempt('course_categories', $catId, $auth['reason'], $actor);
                $error = $auth['reason'];
            } else {
                $res = deleteCourseCategory($catId);
                if (!empty($res['success'])) {
                    flashSet('categories_success', (string)$res['message']);
                    redirect('index.php');
                }
                $error = (string)($res['message'] ?? 'Unable to delete category.');
            }
        }
    }
}

$categories         = getCourseCategories(false);
$canDeleteCategory  = isMainAdminDeleteEnabled('course_categories') && userCanAccess('courses_manage');
$flashSuccess       = flashGet('categories_success');
$formName     = $editCat ? (string)$editCat['name'] : '';
$csrf         = ensureCsrfToken();

$activeCatCnt   = count(array_filter($categories, static fn($c) => (int)$c['status'] === 1));
$inactiveCatCnt = max(0, count($categories) - $activeCatCnt);
$catKpiCards = [
    ['kpi_key' => 'total', 'label' => 'Total Categories', 'value' => count($categories), 'sub' => 'Curriculum groups', 'icon' => 'fa-solid fa-tags', 'icon_class' => 'icon-navy', 'tone' => 'navy'],
    ['kpi_key' => 'active', 'label' => 'Active Categories', 'value' => $activeCatCnt, 'sub' => 'Visible in catalog', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
    ['kpi_key' => 'inactive', 'label' => 'Inactive Categories', 'value' => $inactiveCatCnt, 'sub' => 'Hidden from catalog', 'icon' => 'fa-solid fa-eye-slash', 'icon_class' => 'icon-amber', 'tone' => 'amber'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Course Categories — Admin Console</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
    <?= renderListingMobileHeader([
        'title'       => 'Course Categories',
        'back_url'    => adminUrl('courses/index.php'),
        'action_html' => '<a href="' . e(adminUrl('courses/index.php')) . '" class="mv-add-btn"><i class="fa-solid fa-graduation-cap"></i><span>Courses</span></a>',
        'show_search' => false,
    ]) ?>

    <?= renderListingPageHeader([
        'title'       => 'Course Categories',
        'description' => 'Organize courses into structured curriculum categories and manage visibility.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Courses Management', 'url' => adminUrl('courses/index.php')],
            ['label' => 'Categories'],
        ],
        'actions'     => '<a href="' . e(adminUrl('courses/index.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Courses</span></a>',
    ]) ?>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl mb-3" role="alert">
            <i class="fas fa-check-circle mr-1"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger rounded-2xl mb-3"><i class="fas fa-exclamation-circle mr-1"></i> <?= e($error) ?></div>
    <?php endif; ?>

    <?= renderListingKpiGrid($catKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-4">
            <div class="glass-card admin-form-card">
                <h2 class="text-base font-bold text-slate-800 mb-3">
                    <?= $editCat ? 'Edit Category' : 'Add Category' ?>
                </h2>
                <form method="POST" class="space-y-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save_category" />
                    <input type="hidden" name="category_id" value="<?= $editCat ? (int)$editCat['id'] : 0 ?>" />

                    <div>
                        <label class="form-label" for="categoryNameInput">Category Name <span class="text-red-600">*</span></label>
                        <input type="text" id="categoryNameInput" name="name" class="form-control" required maxlength="120" value="<?= e($formName) ?>" placeholder="e.g. Core CSE" />
                        <?php if (!$editCat): ?>
                            <p class="mt-1.5 text-[11px] text-slate-500 mb-0">
                                New categories are set to <strong>Active</strong> automatically. Use the toggle in the table to hide or show anytime.
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="btn-primary-grad flex-1">
                            <i class="fas fa-save mr-1"></i> <?= $editCat ? 'Update' : 'Create Category' ?>
                        </button>
                        <?php if ($editCat): ?>
                            <a href="index.php" class="btn-outline-grad">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="lg:col-span-8">
            <section class="table-card">
                <?= renderListingSectionHeader('Course Categories', count($categories)) ?>

                <?php if (empty($categories)): ?>
                    <?= renderListingEmptyState('No Course Categories Configured', 'Create a category using the form to start grouping courses.', '', 'fas fa-tags') ?>
                <?php else: ?>
                    <div class="modern-table-container">
                        <table class="modern-table">
                            <thead>
                                <tr>
                                    <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                                    <th>Category</th>
                                    <th>Status</th>
                                    <th class="table-col-actions text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $idx => $cat):
                                    $srNo     = $idx + 1;
                                    $catId    = (int)$cat['id'];
                                    $isActive = (int)$cat['status'] === 1;
                                ?>
                                    <tr>
                                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                        <td class="tbl-primary-text"><?= e((string)$cat['name']) ?></td>
                                        <td>
                                            <div class="flex items-center gap-2 whitespace-nowrap">
                                                <label class="toggle-switch" title="Toggle category visibility">
                                                    <input type="checkbox" data-toggle-key="cat-<?= $catId ?>" <?= $isActive ? 'checked' : '' ?> onchange="toggleCategoryStatus(<?= $catId ?>, this)">
                                                    <span class="toggle-slider"></span>
                                                </label>
                                                <span class="text-[11px] font-bold <?= $isActive ? 'text-emerald-600' : 'text-slate-500' ?>" id="cat-status-lbl-<?= $catId ?>" data-toggle-label="cat-<?= $catId ?>">
                                                    <?= $isActive ? 'Active' : 'Hidden' ?>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="table-col-actions text-right">
                                            <?php ob_start(); ?>
                                            <a href="index.php?edit=<?= $catId ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Category</span></a>
                                            <form method="POST">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_category" />
                                                <input type="hidden" name="category_id" value="<?= $catId ?>" />
                                                <input type="hidden" name="status" value="<?= $isActive ? 0 : 1 ?>" />
                                                <button type="submit" class="action-dropdown-item <?= $isActive ? 'warning' : 'success' ?>">
                                                    <i class="fas <?= $isActive ? 'fa-eye-slash' : 'fa-check-circle' ?>"></i>
                                                    <span><?= $isActive ? 'Hide Category' : 'Activate Category' ?></span>
                                                </button>
                                            </form>
                                            <?php if ($canDeleteCategory): ?>
                                            <div class="action-dropdown-divider"></div>
                                            <button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="course_categories" data-id="<?= $catId ?>" data-label="<?= e((string)$cat['name']) ?>" data-mode="detach"><i class="fas fa-trash"></i> <span>Delete Category</span></button>
                                            <?php endif; ?>
                                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile App-Like Cards (<= 768px) -->
                    <div class="cards-grid">
                        <?php foreach ($categories as $idx => $cat):
                            $srNo     = $idx + 1;
                            $catId    = (int)$cat['id'];
                            $isActive = (int)$cat['status'] === 1;
                        ?>
                        <div class="mv-booking-card-wrapper">
                            <div class="mv-booking-card">
                                <div class="mv-card-header">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded shrink-0"><?= $srNo ?></span>
                                        <div class="mv-card-title truncate"><?= e((string)$cat['name']) ?></div>
                                    </div>
                                    <div class="flex items-center gap-2 whitespace-nowrap shrink-0">
                                        <label class="toggle-switch" title="Toggle category visibility">
                                            <input type="checkbox" data-toggle-key="cat-<?= $catId ?>" <?= $isActive ? 'checked' : '' ?> onchange="toggleCategoryStatus(<?= $catId ?>, this)">
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <span class="text-[11px] font-bold <?= $isActive ? 'text-emerald-600' : 'text-slate-500' ?>" id="cat-mob-status-lbl-<?= $catId ?>" data-toggle-label="cat-<?= $catId ?>">
                                            <?= $isActive ? 'Active' : 'Hidden' ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="mv-card-actions justify-end">
                                    <?php ob_start(); ?>
                                    <a href="index.php?edit=<?= $catId ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Category</span></a>
                                    <?php if ($canDeleteCategory): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="course_categories" data-id="<?= $catId ?>" data-label="<?= e((string)$cat['name']) ?>" data-mode="detach"><i class="fas fa-trash"></i> <span>Delete Category</span></button>
                                    <?php endif; ?>
                                    <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script>
    const CAT_CSRF_TOKEN = <?= json_encode($csrf) ?>;

    function toggleCategoryStatus(id, checkbox) {
        const isMobile = Boolean(checkbox.closest('.cards-grid'));
        const labelId  = isMobile ? ('cat-mob-status-lbl-' + id) : ('cat-status-lbl-' + id);
        adminToggleStatus({
            url: 'toggle_status.php',
            id: id,
            checkbox: checkbox,
            labelId: labelId,
            activeText: 'Active',
            inactiveText: 'Hidden',
            csrfToken: CAT_CSRF_TOKEN
        });
    }
    </script>
</body>
</html>
