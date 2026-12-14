<?php
$requiredPermission = 'orders_view';
require_once __DIR__ . '/../includes/auth_check.php';

$orderId = (int)($_GET['id'] ?? $_POST['order_id'] ?? 0);
$order   = getOrderWithDetails($orderId);
if (!$order) {
    flashSet('ord_error', 'Order not found.');
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reconcile') {
    if (!userCanAccess('payments_manage')) {
        http_response_code(403);
        exit('Permission denied.');
    }
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('ord_error', 'Invalid CSRF security token.');
        redirect('view.php?id=' . $orderId);
    }
    $res = reconcilePaidOrderEnrollment($orderId, (int)($_SESSION['admin_id'] ?? 0));
    flashSet($res['success'] ? 'ord_success' : 'ord_error', (string)$res['message']);
    redirect('view.php?id=' . $orderId);
}

$order        = getOrderWithDetails($orderId);
$flashSuccess = flashGet('ord_success');
$flashError   = flashGet('ord_error');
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
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Order Inspection</div>
            <h1 class="page-title font-mono"><?= e($order['order_ref']) ?></h1>
        </div>
        <div class="flex gap-2">
            <?php if ($order['status'] === 'paid' && userCanAccess('payments_manage')): ?>
                <form method="POST" class="inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="order_id" value="<?= $orderId ?>" />
                    <input type="hidden" name="action" value="reconcile" />
                    <button type="submit" class="btn-primary-grad"><i class="fas fa-sync mr-1"></i> Reconcile Enrollment</button>
                </form>
            <?php endif; ?>
            <a href="index.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Orders</a>
        </div>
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

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
        <div class="lg:col-span-5">
            <div class="glass-card h-full text-sm space-y-2">
                <h6 class="font-bold text-sm text-[#082038] mb-3">Order Metadata</h6>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Mode</span><span class="badge <?= (int)$order['is_sandbox'] === 1 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' ?>"><?= (int)$order['is_sandbox'] === 1 ? 'SANDBOX TEST MODE' : 'LIVE' ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Order Status</span><strong class="uppercase"><?= e($order['status']) ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Account</span><span><?= e($order['account_name']) ?> (<code><?= e($order['account_code']) ?></code>)</span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Linked Student</span><span><?= e($order['student_code'] ?: 'Will auto-link on fulfillment') ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Subtotal</span><span><?= e($order['currency']) ?> <?= e($order['subtotal_amount']) ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Discount</span><span>-<?= e($order['currency']) ?> <?= e($order['discount_amount']) ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Authoritative Total</span><strong><?= e($order['currency']) ?> <?= e($order['total_amount']) ?></strong></div>
                <div class="flex justify-between py-1"><span class="text-slate-500">Fulfilled At</span><span><?= e($order['fulfilled_at'] ?: 'Pending fulfillment') ?></span></div>
            </div>
        </div>

        <div class="lg:col-span-7">
            <div class="glass-card h-full">
                <h6 class="font-bold text-sm text-[#082038] mb-3">Order Items (Immutable Price Snapshots)</h6>
                <div class="overflow-x-auto">
                    <table class="table w-full text-sm">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Original Snapshot</th>
                                <th>Payable Snapshot</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($order['items'] as $it): ?>
                                <tr>
                                    <td>
                                        <div class="font-semibold"><?= e($it['course_title_snapshot']) ?></div>
                                        <div class="text-xs font-mono text-slate-500"><?= e($it['course_code_snapshot']) ?></div>
                                    </td>
                                    <td><?= e($order['currency']) ?> <?= e($it['original_price_snapshot']) ?></td>
                                    <td class="font-bold text-emerald-700"><?= e($order['currency']) ?> <?= e($it['unit_price_snapshot']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="glass-card">
        <h6 class="font-bold text-sm text-[#082038] mb-3">Payment Attempts</h6>
        <?php if (empty($order['payments'])): ?>
            <p class="text-xs text-slate-400 italic">No payment attempts recorded for this order yet.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="table w-full text-sm">
                    <thead>
                        <tr>
                            <th>Transaction Ref</th>
                            <th>Provider / Mode</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Verified At</th>
                            <th>Reason / Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order['payments'] as $pay): ?>
                            <tr>
                                <td class="font-mono font-bold"><?= e($pay['transaction_ref']) ?></td>
                                <td><?= e($pay['provider']) ?> (<?= e($pay['payment_mode']) ?>)</td>
                                <td><?= e($pay['currency']) ?> <?= e($pay['amount']) ?></td>
                                <td class="uppercase font-bold text-xs"><?= e($pay['status']) ?></td>
                                <td class="text-xs text-slate-500"><?= e($pay['verified_at'] ?: '-') ?></td>
                                <td class="text-xs text-slate-600"><?= e($pay['failure_reason'] ?: 'Verified') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
</body>
</html>
