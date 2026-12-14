<?php
$requiredPermission = 'content_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 25;
$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'all'));

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (!userCanAccess('reports_export') && !userCanAccess('content_manage')) {
        http_response_code(403);
        exit('Export permission denied.');
    }
    $all = listNewsletterSubscribers(['search' => $search, 'status' => $status], 1, 200)['rows'];
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="acesd_newsletter_' . date('Ymd_His') . '.csv"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Email', 'Status', 'Consent Given', 'Source', 'Subscribed At', 'Unsubscribed At']);
    foreach ($all as $r) {
        fputcsv($out, [
            (int)$r['id'],
            sanitizeCsvCell((string)$r['email']),
            sanitizeCsvCell((string)$r['status']),
            (int)$r['consent_given'] === 1 ? 'Yes' : 'No',
            sanitizeCsvCell((string)$r['consent_source']),
            sanitizeCsvCell((string)($r['subscribed_at'] ?? '')),
            sanitizeCsvCell((string)($r['unsubscribed_at'] ?? '')),
        ]);
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        flashSet('nl_error', 'Security token expired. Please refresh and try again.');
        redirect('index.php');
    }
    $sid       = (int)($_POST['subscriber_id'] ?? 0);
    $newStatus = trim((string)($_POST['new_status'] ?? ''));
    if (toggleNewsletterSubscriberStatus($sid, $newStatus)) {
        flashSet('nl_success', 'Subscriber status updated.');
    } else {
        flashSet('nl_error', 'Unable to update subscriber status.');
    }
    redirect('index.php?search=' . urlencode($search) . '&status=' . urlencode($status) . '&page=' . $page);
}

$list       = listNewsletterSubscribers(['search' => $search, 'status' => $status], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$flashSuccess = flashGet('nl_success');
$flashError   = flashGet('nl_error');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Newsletter Subscribers — Admin Console</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center flex-wrap gap-3">
        <div>
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Website Content</div>
            <h1 class="page-title">Newsletter Subscribers (<?= number_format($total) ?>)</h1>
        </div>
        <a href="?search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&export=csv" class="btn-primary-grad">
            <i class="fas fa-file-csv mr-1"></i> Export Formula-Safe CSV
        </a>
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

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="md:col-span-6">
                <input type="text" name="search" class="form-control" placeholder="Search by email address..." value="<?= e($search) ?>" />
            </div>
            <div class="md:col-span-3">
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="subscribed" <?= $status === 'subscribed' ? 'selected' : '' ?>>Subscribed</option>
                    <option value="unsubscribed" <?= $status === 'unsubscribed' ? 'selected' : '' ?>>Unsubscribed</option>
                </select>
            </div>
            <div class="md:col-span-3 flex gap-2">
                <button type="submit" class="btn-primary-grad flex-1">Filter</button>
                <a href="index.php" class="btn-outline-grad">Reset</a>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Consent</th>
                        <th>Source</th>
                        <th>Subscribed At</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="6" class="text-center py-6 text-slate-500">No newsletter subscribers recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td class="font-semibold text-slate-800"><?= e((string)$row['email']) ?></td>
                                <td>
                                    <span class="badge <?= $row['status'] === 'subscribed' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-700' ?>">
                                        <?= ucfirst((string)$row['status']) ?>
                                    </span>
                                </td>
                                <td><?= (int)$row['consent_given'] === 1 ? 'Confirmed' : 'No' ?></td>
                                <td class="text-xs text-slate-500"><?= e((string)$row['consent_source']) ?></td>
                                <td class="text-xs text-slate-600"><?= e((string)($row['subscribed_at'] ?: $row['created_at'])) ?></td>
                                <td class="text-end">
                                    <form method="POST" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="subscriber_id" value="<?= (int)$row['id'] ?>" />
                                        <input type="hidden" name="new_status" value="<?= $row['status'] === 'subscribed' ? 'unsubscribed' : 'subscribed' ?>" />
                                        <button type="submit" class="btn btn-sm <?= $row['status'] === 'subscribed' ? 'btn-outline-danger' : 'btn-outline-primary' ?>">
                                            <?= $row['status'] === 'subscribed' ? 'Unsubscribe' : 'Resubscribe' ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="flex justify-between items-center px-6 py-3 border-t border-slate-200 flex-wrap gap-2">
                <div class="text-xs text-slate-500">Page <?= $page ?> of <?= $totalPages ?> (<?= $total ?> subscribers)</div>
                <div class="flex gap-1">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <a href="index.php?search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&page=<?= $p ?>" class="pg-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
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
