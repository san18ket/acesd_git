<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$allowedTypes = getInstituteAllowedReportTypes();
$reportType   = trim((string)($_GET['type'] ?? 'institute_students'));
if (!isset($allowedTypes[$reportType])) {
    $reportType = 'institute_students';
}

// Strictly lock centre_id to the authenticated institute's own ID (multi-tenant isolation)
$filters = [
    'search'    => trim((string)($_GET['search'] ?? '')),
    'status'    => trim((string)($_GET['status'] ?? 'all')),
    'course_id' => (int)($_GET['course_id'] ?? 0),
    'centre_id' => INSTITUTE_CENTRE_ID,
    'date_from' => trim((string)($_GET['date_from'] ?? '')),
    'date_to'   => trim((string)($_GET['date_to'] ?? '')),
];

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    streamReportCsv($reportType, $filters);
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = 25;
$dataset    = getReportDataset($reportType, $filters, $page, $limit, false);
$total      = $dataset['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$authCourses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, false);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Reports — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
    <style>@media print { .no-print, .sidebar, .luxury-navbar, .mv-dash-topbar, .mv-bottom-nav { display: none !important; } .main-content { margin-left: 0 !important; padding: 0 !important; } }</style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Institute Reports</div>
            <h1 class="page-title"><?= e($dataset['title']) ?> (<?= (int)$total ?>)</h1>
        </div>
        <div class="flex gap-2 no-print">
            <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-secondary"><i class="fas fa-print mr-1"></i> Print</button>
            <?php $repBase = instituteUrl('reports/index.php'); $sep = str_contains($repBase, '?') ? '&' : '?'; ?>
            <a href="<?= e($repBase . $sep . http_build_query([
                'type'      => $reportType,
                'search'    => $filters['search'],
                'status'    => $filters['status'],
                'course_id' => $filters['course_id'],
                'date_from' => $filters['date_from'],
                'date_to'   => $filters['date_to'],
                'export'    => 'csv',
            ])) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                <i class="fas fa-file-csv mr-1"></i> Export CSV
            </a>
        </div>
    </div>

    <div class="glass-card mb-4 no-print">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <?php if (defined('INSTITUTE_ACTIVE_CONTEXT')): ?>
                <input type="hidden" name="ctx" value="<?= e(INSTITUTE_ACTIVE_CONTEXT) ?>" />
            <?php endif; ?>
            <div class="md:col-span-3">
                <label class="form-label text-xs font-bold">Report Type</label>
                <select name="type" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($allowedTypes as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= $reportType === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="form-label text-xs font-bold">Search</label>
                <input type="text" name="search" class="form-control" value="<?= e($filters['search']) ?>" placeholder="Filter..." />
            </div>
            <div class="md:col-span-2">
                <label class="form-label text-xs font-bold">Course</label>
                <select name="course_id" class="form-select">
                    <option value="0">All Courses</option>
                    <?php foreach ($authCourses as $ac): ?>
                    <option value="<?= (int)$ac['id'] ?>" <?= (int)$filters['course_id'] === (int)$ac['id'] ? 'selected' : '' ?>><?= e($ac['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label text-xs font-bold">From / To</label>
                <div class="flex gap-1">
                    <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>" />
                    <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>" />
                </div>
            </div>
            <div class="md:col-span-2 flex gap-1">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;">Run</button>
                <a href="<?= e(instituteUrl('reports/index.php')) ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <div class="table-responsive">
            <table class="table align-middle text-xs">
                <thead>
                    <tr>
                        <?php foreach ($dataset['columns'] as $col): ?>
                        <th><?= e($col) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($dataset['rows'])): ?>
                    <tr><td colspan="<?= count($dataset['columns']) ?>" class="text-center py-8 text-slate-500">No records found for this institute.</td></tr>
                    <?php else: foreach ($dataset['rows'] as $row): ?>
                    <tr>
                        <?php foreach ($row as $val): ?>
                        <td><?= e((string)($val ?? '—')) ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?= renderInstitutePagination('reports/index.php', ['type' => $reportType, 'search' => $filters['search'], 'status' => $filters['status'], 'course_id' => $filters['course_id'], 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to']], $page, $totalPages) ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
