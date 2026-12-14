<?php
$requiredPermission = 'orders_view';
require_once __DIR__ . '/../includes/auth_check.php';

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'all'));
$scope  = trim((string)($_GET['is_sandbox'] ?? 'all'));

$list = listPaymentsAdmin([
    'search'     => $search,
    'status'     => $status === 'all' ? '' : $status,
    'is_sandbox' => $scope === 'all' ? '' : $scope,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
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
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Orders &amp; Payments</div>
            <h1 class="page-title">Payment Transactions (<?= number_format($total) ?>)</h1>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(adminUrl('orders/index.php')) ?>" class="btn-outline-grad">Orders</a>
            <?php if (userCanAccess('sandbox_test')): ?>
                <a href="sandbox.php" class="btn-primary-grad"><i class="fas fa-flask mr-1"></i> Sandbox Tester</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-5">
                <label class="form-label">Search Transaction / Order Ref / Student</label>
                <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Transaction ref, order ref, student name..." />
            </div>
            <div class="md:col-span-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <?php foreach (['pending', 'succeeded', 'failed', 'cancelled', 'expired', 'refunded'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Scope</label>
                <select name="is_sandbox" class="form-select">
                    <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All Transactions</option>
                    <option value="1" <?= $scope === '1' ? 'selected' : '' ?>>Sandbox Only (TEST)</option>
                    <option value="0" <?= $scope === '0' ? 'selected' : '' ?>>Live Only</option>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-1">
                <button type="submit" class="btn-primary-grad flex-1 justify-center"><i class="fas fa-search"></i> Filter</button>
                <?php if ($search !== '' || $status !== 'all' || $scope !== 'all'): ?>
                    <a href="index.php" class="btn-outline-grad"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <div class="overflow-x-auto">
            <table class="table w-full text-sm">
                <thead>
                    <tr>
                        <th>Transaction Ref</th>
                        <th>Order Ref</th>
                        <th>Student</th>
                        <th>Mode</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-10 text-slate-400">No payment attempts logged yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $st = (string)$row['status'];
                            $stClass = match ($st) {
                                'succeeded' => 'bg-emerald-100 text-emerald-700',
                                'failed', 'cancelled', 'expired' => 'bg-red-100 text-red-700',
                                default => 'bg-amber-100 text-amber-800',
                            };
                            ?>
                            <tr>
                                <td class="font-mono font-bold text-[#082038]"><?= e($row['transaction_ref']) ?></td>
                                <td class="font-mono"><a href="<?= e(adminUrl('orders/view.php?id=' . (int)$row['order_id'])) ?>" class="text-[#0284c7] hover:underline"><?= e($row['order_ref']) ?></a></td>
                                <td>
                                    <div class="font-semibold"><?= e($row['account_name']) ?></div>
                                    <div class="text-xs text-slate-500"><?= e($row['account_email']) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= (int)$row['is_sandbox'] === 1 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' ?>">
                                        <?= (int)$row['is_sandbox'] === 1 ? 'SANDBOX TEST' : strtoupper((string)$row['payment_mode']) ?>
                                    </span>
                                </td>
                                <td><strong><?= e($row['currency']) ?> <?= e($row['amount']) ?></strong></td>
                                <td><span class="badge <?= $stClass ?>"><?= e($st) ?></span></td>
                                <td class="text-xs text-slate-500"><?= e($row['created_at']) ?></td>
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
                        <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&is_sandbox=<?= urlencode($scope) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary-grad' : 'btn-outline-secondary' ?>"><?= $p ?></a>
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
