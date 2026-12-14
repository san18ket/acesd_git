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
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Course Categories — Admin Console</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center flex-wrap gap-3">
        <div>
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Courses Management</div>
            <h1 class="page-title">Course Categories (<?= count($categories) ?>)</h1>
        </div>
        <a href="<?= e(adminUrl('courses/index.php')) ?>" class="btn-outline-grad">
            <i class="fas fa-arrow-left"></i> Back to Courses
        </a>
    </div>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl" role="alert">
            <i class="fas fa-check-circle mr-1"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger rounded-2xl"><i class="fas fa-exclamation-circle mr-1"></i> <?= e($error) ?></div>
    <?php endif; ?>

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
            <div class="glass-card">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Slug</th>
                                <th>Order</th>
                                <th>Active Courses</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($categories)): ?>
                                <tr><td colspan="6" class="text-center py-6 text-slate-500">No course categories configured yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($categories as $cat): ?>
                                    <tr>
                                        <td class="font-semibold text-slate-800"><?= e((string)$cat['name']) ?></td>
                                        <td><code class="text-xs text-slate-600"><?= e((string)$cat['slug']) ?></code></td>
                                        <td><?= (int)$cat['display_order'] ?></td>
                                        <td><?= (int)$cat['active_courses_count'] ?></td>
                                        <td>
                                            <span class="badge <?= (int)$cat['status'] === 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-700' ?>">
                                                <?= (int)$cat['status'] === 1 ? 'Active' : 'Hidden' ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <div class="inline-flex gap-1.5">
                                                <a href="index.php?edit=<?= (int)$cat['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                                <form method="POST" class="inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="toggle_category" />
                                                    <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>" />
                                                    <input type="hidden" name="status" value="<?= (int)$cat['status'] === 1 ? 0 : 1 ?>" />
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                                        <?= (int)$cat['status'] === 1 ? 'Hide' : 'Activate' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" class="inline" onsubmit="return confirm('Delete this category? Linked courses will become Uncategorized without data loss.');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="delete_category" />
                                                    <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>" />
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
</body>
</html>
