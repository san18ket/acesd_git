<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$error      = '';
$editCat    = null;
$editId     = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $editCat = getCourseCategoryById($editId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'save_category') {
            $catId = (int)($_POST['category_id'] ?? 0);
            $res   = saveCourseCategory([
                'name'          => (string)($_POST['name'] ?? ''),
                'display_order' => (string)($_POST['display_order'] ?? '0'),
                'status'        => (string)($_POST['status'] ?? '1'),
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
            $res   = deleteCourseCategory($catId);
            if (!empty($res['success'])) {
                flashSet('categories_success', (string)$res['message']);
                redirect('index.php');
            }
            $error = (string)($res['message'] ?? 'Unable to delete category.');
        }
    }
}

$categories   = getCourseCategories(false);
$flashSuccess = flashGet('categories_success');
$formName     = $editCat ? (string)$editCat['name'] : '';
$formOrder    = $editCat ? (string)$editCat['display_order'] : '0';
$formStatus   = $editCat ? (string)$editCat['status'] : '1';

$activeCatCnt = count(array_filter($categories, static fn($c) => (int)$c['status'] === 1));
$catLinkedCourses = array_sum(array_map(static fn($c) => (int)($c['active_courses_count'] ?? 0), $categories));
$catKpiCards = [
    ['kpi_key' => 'total', 'label' => 'Total Categories', 'value' => count($categories), 'sub' => 'Curriculum groups', 'icon' => 'fa-solid fa-tags', 'icon_class' => 'icon-navy', 'tone' => 'navy'],
    ['kpi_key' => 'active', 'label' => 'Active Categories', 'value' => $activeCatCnt, 'sub' => 'Visible in catalog', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
    ['kpi_key' => 'linked', 'label' => 'Active Courses', 'value' => $catLinkedCourses, 'sub' => 'Categorized active courses', 'icon' => 'fa-solid fa-book', 'icon_class' => 'icon-sky', 'tone' => 'sky'],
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
        'description' => 'Organize courses into structured curriculum categories and control storefront display order.',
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
                        <label class="form-label">Category Name <span class="text-red-600">*</span></label>
                        <input type="text" name="name" class="form-control" required maxlength="120" value="<?= e($formName) ?>" placeholder="e.g. Core CSE" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">Display Order</label>
                            <input type="number" name="display_order" class="form-control" value="<?= e($formOrder) ?>" />
                        </div>
                        <div>
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="1" <?= $formStatus === '1' ? 'selected' : '' ?>>Active</option>
                                <option value="0" <?= $formStatus === '0' ? 'selected' : '' ?>>Hidden</option>
                            </select>
                        </div>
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
                                    <th class="col-priority-2">Slug</th>
                                    <th class="col-priority-3">Order</th>
                                    <th class="col-priority-3">Active Courses</th>
                                    <th>Status</th>
                                    <th class="table-col-actions text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $idx => $cat):
                                    $srNo = $idx + 1;
                                ?>
                                    <tr>
                                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                        <td class="tbl-primary-text"><?= e((string)$cat['name']) ?></td>
                                        <td class="col-priority-2"><code class="tbl-code-pill"><?= e((string)$cat['slug']) ?></code></td>
                                        <td class="col-priority-3 text-xs font-bold"><?= (int)$cat['display_order'] ?></td>
                                        <td class="col-priority-3 text-xs font-bold"><?= (int)$cat['active_courses_count'] ?></td>
                                        <td>
                                            <span class="cust-toggle-pill <?= (int)$cat['status'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                                <?= (int)$cat['status'] === 1 ? 'Active' : 'Hidden' ?>
                                            </span>
                                        </td>
                                        <td class="table-col-actions text-right">
                                            <?php ob_start(); ?>
                                            <a href="index.php?edit=<?= (int)$cat['id'] ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Category</span></a>
                                            <form method="POST">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_category" />
                                                <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>" />
                                                <input type="hidden" name="status" value="<?= (int)$cat['status'] === 1 ? 0 : 1 ?>" />
                                                <button type="submit" class="action-dropdown-item <?= (int)$cat['status'] === 1 ? 'warning' : 'success' ?>">
                                                    <i class="fas <?= (int)$cat['status'] === 1 ? 'fa-eye-slash' : 'fa-check-circle' ?>"></i>
                                                    <span><?= (int)$cat['status'] === 1 ? 'Hide Category' : 'Activate Category' ?></span>
                                                </button>
                                            </form>
                                            <div class="action-dropdown-divider"></div>
                                            <form method="POST">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_category" />
                                                <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>" />
                                                <button type="submit" class="action-dropdown-item danger"><i class="fas fa-trash"></i> <span>Delete Category</span></button>
                                            </form>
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
                            $srNo = $idx + 1;
                        ?>
                        <div class="mv-booking-card-wrapper">
                            <div class="mv-booking-card">
                                <div class="mv-card-header">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                            <div class="mv-card-title truncate"><?= e((string)$cat['name']) ?></div>
                                        </div>
                                        <div class="mv-card-sub"><?= e((string)$cat['slug']) ?> &bull; <?= (int)$cat['active_courses_count'] ?> active course(s)</div>
                                    </div>
                                    <span class="cust-toggle-pill <?= (int)$cat['status'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                        <?= (int)$cat['status'] === 1 ? 'Active' : 'Hidden' ?>
                                    </span>
                                </div>
                                <div class="mv-card-actions justify-end">
                                    <?php ob_start(); ?>
                                    <a href="index.php?edit=<?= (int)$cat['id'] ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Category</span></a>
                                    <form method="POST">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="toggle_category" />
                                        <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>" />
                                        <input type="hidden" name="status" value="<?= (int)$cat['status'] === 1 ? 0 : 1 ?>" />
                                        <button type="submit" class="action-dropdown-item <?= (int)$cat['status'] === 1 ? 'warning' : 'success' ?>">
                                            <i class="fas <?= (int)$cat['status'] === 1 ? 'fa-eye-slash' : 'fa-check-circle' ?>"></i>
                                            <span><?= (int)$cat['status'] === 1 ? 'Hide Category' : 'Activate Category' ?></span>
                                        </button>
                                    </form>
                                    <div class="action-dropdown-divider"></div>
                                    <form method="POST">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete_category" />
                                        <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>" />
                                        <button type="submit" class="action-dropdown-item danger"><i class="fas fa-trash"></i> <span>Delete Category</span></button>
                                    </form>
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
</body>
</html>
