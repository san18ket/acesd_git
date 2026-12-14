<?php
$requiredPermission = 'logs_view';
require_once __DIR__ . '/../includes/auth_check.php';

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 30;
$action = trim((string)($_GET['action_filter'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));

$list       = listAdminActivityLogs(['action' => $action, 'search' => $search], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$actions    = getDistinctLogActions();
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
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">System &amp; Audit</div>
            <h1 class="page-title">Administrator Activity Logs (<?= number_format($total) ?>)</h1>
        </div>
        <a href="index.php" class="btn-outline-grad">Runtime Settings</a>
    </div>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-5">
                <label class="form-label">Search Actor / Summary</label>
                <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Admin name, action summary, entity..." />
            </div>
            <div class="md:col-span-5">
                <label class="form-label">Action Event</label>
                <select name="action_filter" class="form-select">
                    <option value="">All Recorded Events</option>
                    <?php foreach ($actions as $act): ?>
                        <option value="<?= e($act) ?>" <?= $action === $act ? 'selected' : '' ?>><?= e($act) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-1">
                <button type="submit" class="btn-primary-grad flex-1 justify-center"><i class="fas fa-search"></i> Filter</button>
                <?php if ($search !== '' || $action !== ''): ?>
                    <a href="activity_logs.php" class="btn-outline-grad"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <div class="overflow-x-auto">
            <table class="table w-full text-xs">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Administrator</th>
                        <th>Event</th>
                        <th>Entity</th>
                        <th>Summary</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-10 text-slate-400">No audit events recorded yet matching this filter.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td class="text-slate-500 whitespace-nowrap"><?= e($row['created_at']) ?></td>
                                <td class="font-semibold text-slate-800"><?= e($row['admin_name'] ?: 'System') ?></td>
                                <td><span class="badge bg-sky-100 text-sky-800 font-mono"><?= e($row['action']) ?></span></td>
                                <td class="font-mono text-slate-600"><?= e($row['entity_type']) ?><?= !empty($row['entity_id']) ? (' #' . (int)$row['entity_id']) : '' ?></td>
                                <td class="text-slate-700"><?= e($row['summary']) ?></td>
                                <td class="font-mono text-slate-400"><?= e($row['ip_address'] ?: '-') ?></td>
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
                        <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&action_filter=<?= urlencode($action) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary-grad' : 'btn-outline-secondary' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
</body>
</html>
