<?php
$requiredPermission = 'reports_view';
require_once __DIR__ . '/../includes/auth_check.php';

$allowedTypes = getAllowedReportTypes();
$reportType   = trim((string)($_GET['type'] ?? 'students'));
if (!isset($allowedTypes[$reportType])) {
    $reportType = 'students';
}

$filters = [
    'search'        => trim((string)($_GET['search'] ?? '')),
    'status'        => trim((string)($_GET['status'] ?? 'all')),
    'course_id'     => (int)($_GET['course_id'] ?? 0),
    'centre_id'     => (int)($_GET['centre_id'] ?? 0),
    'payment_scope' => trim((string)($_GET['payment_scope'] ?? 'all')),
    'date_from'     => trim((string)($_GET['date_from'] ?? '')),
    'date_to'       => trim((string)($_GET['date_to'] ?? '')),
];

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (!userCanAccess('reports_export')) {
        http_response_code(403);
        exit('CSV export permission denied.');
    }
    streamReportCsv($reportType, $filters);
}

$page        = max(1, (int)($_GET['page'] ?? 1));
$limit       = 25;
$dataset     = getReportDataset($reportType, $filters, $page, $limit, false);
$total       = $dataset['total'];
$totalPages  = max(1, (int)ceil($total / $limit));
$courses     = getAllCourses();
$centresList = getPdo()->query("SELECT `id`, `centre_name`, `centre_code` FROM `centres` WHERE `centre_type` = 'authorised_centre' ORDER BY `centre_name` ASC")->fetchAll();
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
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Reports &amp; Analytics</div>
            <h1 class="page-title"><?= e($dataset['title']) ?> (<?= number_format($total) ?>)</h1>
        </div>
        <div class="flex flex-wrap gap-2 no-print">
            <button type="button" onclick="window.print()" class="btn btn-outline-secondary"><i class="fas fa-print mr-1"></i> Print Report</button>
            <?php if (userCanAccess('reports_export')): ?>
                <a href="?<?= e(http_build_query(array_merge($filters, ['type' => $reportType, 'export' => 'csv']))) ?>" class="btn-primary-grad">
                    <i class="fas fa-file-csv mr-1"></i> Export Formula-Safe CSV
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($dataset['summary'])): ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div class="p-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-sm">
                <div class="flex justify-between items-center">
                    <span><strong>Sandbox Settled Total (TEST ONLY):</strong></span>
                    <strong class="text-lg">₹<?= e($dataset['summary']['sandbox_paid_total']) ?></strong>
                </div>
                <div class="text-xs text-amber-800 mt-1 flex flex-wrap gap-3">
                    <span>Succeeded: <strong><?= (int)($dataset['summary']['sandbox_ok_count'] ?? 0) ?></strong></span>
                    <span>Pending: <strong><?= (int)($dataset['summary']['sandbox_pending_count'] ?? 0) ?></strong></span>
                    <span>Failed: <strong><?= (int)($dataset['summary']['sandbox_failed_count'] ?? 0) ?></strong></span>
                    <span>Cancelled: <strong><?= (int)($dataset['summary']['sandbox_cancel_count'] ?? 0) ?></strong></span>
                </div>
            </div>
            <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-sm flex justify-between items-center">
                <span><strong>Live Verified Revenue (Real Providers Only):</strong></span>
                <strong class="text-lg">₹<?= e($dataset['summary']['real_paid_total']) ?></strong>
            </div>
        </div>
    <?php endif; ?>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-3">
                <label class="form-label">Report Dataset</label>
                <select name="type" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($allowedTypes as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $reportType === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-control" value="<?= e($filters['search']) ?>" placeholder="Filter rows..." />
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Course</label>
                <select name="course_id" class="form-select">
                    <option value="0">All Courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)$filters['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Scope / Mode</label>
                <select name="payment_scope" class="form-select">
                    <option value="all" <?= $filters['payment_scope'] === 'all' ? 'selected' : '' ?>>All</option>
                    <option value="sandbox" <?= $filters['payment_scope'] === 'sandbox' ? 'selected' : '' ?>>Sandbox (TEST)</option>
                    <option value="real" <?= $filters['payment_scope'] === 'real' ? 'selected' : '' ?>>Live Only</option>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-1">
                <button type="submit" class="btn-primary-grad flex-1 justify-center"><i class="fas fa-filter mr-1"></i> Run</button>
                <a href="index.php?type=<?= urlencode($reportType) ?>" class="btn-outline-grad"><i class="fas fa-times"></i></a>
            </div>
            <div class="md:col-span-3">
                <label class="form-label">From Date</label>
                <input type="date" name="date_from" class="form-control" value="<?= e($filters['date_from']) ?>" />
            </div>
            <div class="md:col-span-3">
                <label class="form-label">To Date</label>
                <input type="date" name="date_to" class="form-control" value="<?= e($filters['date_to']) ?>" />
            </div>
            <div class="md:col-span-3">
                <label class="form-label">Status Filter (Optional)</label>
                <input type="text" name="status" class="form-control" value="<?= $filters['status'] === 'all' ? '' : e($filters['status']) ?>" placeholder="e.g. active, valid, paid" />
            </div>
            <div class="md:col-span-3">
                <label class="form-label">Authorized Institute</label>
                <select name="centre_id" class="form-select">
                    <option value="0">All Institutes</option>
                    <?php foreach ($centresList as $cl): ?>
                        <option value="<?= (int)$cl['id'] ?>" <?= (int)$filters['centre_id'] === (int)$cl['id'] ? 'selected' : '' ?>><?= e($cl['centre_name']) ?> (<?= e($cl['centre_code'] ?? '') ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <div class="overflow-x-auto">
            <table class="table w-full text-xs">
                <thead>
                    <tr>
                        <?php foreach ($dataset['columns'] as $colHead): ?>
                            <th><?= e($colHead) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($dataset['rows'])): ?>
                        <tr>
                            <td colspan="<?= count($dataset['columns']) ?>" class="text-center py-10 text-slate-400">No records match the selected filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($dataset['rows'] as $row): ?>
                            <tr>
                                <?php foreach ($row as $val): ?>
                                    <td><?= e((string)($val ?? '-')) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="flex justify-between items-center mt-4 pt-3 border-t border-slate-100 text-xs">
                <span class="text-slate-500">Page <?= $page ?> of <?= $totalPages ?></span>
                <div class="flex gap-1">
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <a href="?<?= e(http_build_query(array_merge($filters, ['type' => $reportType, 'page' => $p]))) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary-grad' : 'btn-outline-secondary' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
