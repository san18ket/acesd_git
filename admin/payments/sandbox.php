<?php
$requiredPermission = 'sandbox_test';
require_once __DIR__ . '/../includes/auth_check.php';

$sandboxEnabled = isSandboxPaymentsEnabled();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('sbx_error', 'Invalid CSRF security token.');
        redirect('sandbox.php');
    }

    if (!$sandboxEnabled) {
        flashSet('sbx_error', 'Sandbox payment simulation is disabled by environment configuration.');
        redirect('sandbox.php');
    }

    $action  = trim((string)($_POST['action'] ?? ''));
    $adminId = (int)($_SESSION['admin_id'] ?? 0);

    if ($action === 'create_order') {
        $accountId = (int)($_POST['account_id'] ?? 0);
        $courseIds = (array)($_POST['course_ids'] ?? []);
        $notes     = trim((string)($_POST['notes'] ?? '[TEST MODE Admin Sandbox]'));
        $res = createCourseOrder($accountId, $courseIds, true, $notes);
        if (!empty($res['success'])) {
            flashSet('sbx_success', "Sandbox order {$res['order_ref']} created ({$res['currency']} {$res['total_amount']}).");
        } else {
            flashSet('sbx_error', (string)($res['message'] ?? 'Order creation failed.'));
        }
    } elseif ($action === 'simulate_payment') {
        $orderId   = (int)($_POST['order_id'] ?? 0);
        $orderInfo = getOrderWithDetails($orderId);
        $accountId = (int)($orderInfo['account_id'] ?? 0);
        $outcome   = trim((string)($_POST['outcome'] ?? 'succeeded'));
        $idemKey   = trim((string)($_POST['idempotency_key'] ?? ''));
        $tamperRaw = trim((string)($_POST['tamper_amount_minor'] ?? ''));
        $tamperMin = $tamperRaw !== '' ? (int)$tamperRaw : null;

        $res = processSandboxPaymentAttempt(
            $orderId,
            $accountId,
            $outcome,
            $idemKey !== '' ? $idemKey : null,
            trim((string)($_POST['failure_reason'] ?? '')),
            $tamperMin,
            $adminId
        );
        flashSet($res['success'] ? 'sbx_success' : 'sbx_error', (string)($res['message'] ?? 'Simulation finished.'));
    } elseif ($action === 'cancel_order') {
        $orderId   = (int)($_POST['order_id'] ?? 0);
        $orderInfo = getOrderWithDetails($orderId);
        $res = cancelPendingOrder($orderId, (int)($orderInfo['account_id'] ?? 0));
        if (!empty($res['success']) && function_exists('logAdminActivity')) {
            logAdminActivity('sandbox_order_cancelled', 'order', $orderId, "[TEST MODE] Cancelled pending sandbox order {$res['order_ref']}.", $adminId);
        }
        flashSet($res['success'] ? 'sbx_success' : 'sbx_error', (string)($res['message'] ?? 'Order cancellation processed.'));
    }

    redirect('sandbox.php');
}

$activeAccounts = listStudentAccounts(['status' => 'active'], 1, 50)['rows'];
$allCourses     = getAllCourses();
$sandboxOrders  = listOrdersAdmin(['is_sandbox' => '1'], 1, 20)['rows'];

$flashSuccess = flashGet('sbx_success');
$flashError   = flashGet('sbx_error');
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
            <div class="text-xs font-bold uppercase text-amber-700" style="letter-spacing:.08em;">
                <i class="fas fa-flask mr-1"></i> Internal Sandbox Simulator &bull; TEST MODE ONLY
            </div>
            <h1 class="page-title">Sandbox Payment Workflow Tester</h1>
        </div>
        <div class="flex gap-2">
            <span class="badge <?= $sandboxEnabled ? 'bg-amber-100 text-amber-800 border border-amber-300 px-3 py-2' : 'bg-red-100 text-red-700 px-3 py-2' ?>">
                TEST MODE: <?= $sandboxEnabled ? 'ENABLED (NO REAL MONEY)' : 'DISABLED IN ENV' ?>
            </span>
            <a href="index.php" class="btn-outline-grad">Transactions Log</a>
        </div>
    </div>

    <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs mb-5">
        <strong>Strict Sandbox Isolation:</strong> Transactions executed here use fictional sandbox references (<code>SBX-</code> / <code>TXN-SBX-</code>), never collect real card/UPI/banking credentials, and are strictly excluded from verified production revenue. Sandbox execution is automatically blocked when <code>APP_ENV=production</code>.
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
        <div class="lg:col-span-6">
            <div class="glass-card h-full">
                <h6 class="font-bold text-sm text-[#082038] mb-3">1. Create Sandbox Order (Authoritative Server Pricing)</h6>
                <form method="POST" class="space-y-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create_order" />
                    <div>
                        <label class="form-label">Active Student Account <span class="text-red-600">*</span></label>
                        <select name="account_id" class="form-select" required <?= !$sandboxEnabled ? 'disabled' : '' ?>>
                            <option value="">Select verified active student account...</option>
                            <?php foreach ($activeAccounts as $acc): ?>
                                <option value="<?= (int)$acc['id'] ?>"><?= e($acc['account_code']) ?> &mdash; <?= e($acc['full_name']) ?> (<?= e($acc['email']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Select Published Purchasable Courses <span class="text-red-600">*</span></label>
                        <select name="course_ids[]" class="form-select" multiple size="4" required <?= !$sandboxEnabled ? 'disabled' : '' ?>>
                            <?php foreach ($allCourses as $c): ?>
                                <?php $pr = resolveCoursePricing($c); ?>
                                <?php if ($pr['is_purchasable']): ?>
                                    <option value="<?= (int)$c['id'] ?>">
                                        <?= e($c['course_code']) ?> &mdash; <?= e($c['title']) ?> (<?= e($pr['payable_formatted']) ?>)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-xs text-slate-500">Hold Ctrl/Cmd to select multiple purchasable published courses.</small>
                    </div>
                    <div>
                        <label class="form-label">Test Order Note</label>
                        <input type="text" name="notes" class="form-control" value="Sandbox workflow verification test" <?= !$sandboxEnabled ? 'disabled' : '' ?> />
                    </div>
                    <button type="submit" class="btn-primary-grad" <?= !$sandboxEnabled ? 'disabled' : '' ?>>
                        <i class="fas fa-plus mr-1"></i> Create Sandbox Order
                    </button>
                </form>
            </div>
        </div>

        <div class="lg:col-span-6">
            <div class="glass-card h-full">
                <h6 class="font-bold text-sm text-[#082038] mb-3">2. Simulate Payment Attempt / Callback / Idempotency</h6>
                <form method="POST" class="space-y-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="simulate_payment" />
                    <div>
                        <label class="form-label">Select Sandbox Order <span class="text-red-600">*</span></label>
                        <select name="order_id" class="form-select" required <?= !$sandboxEnabled ? 'disabled' : '' ?>>
                            <option value="">Select sandbox order...</option>
                            <?php foreach ($sandboxOrders as $ord): ?>
                                <option value="<?= (int)$ord['id'] ?>">
                                    <?= e($ord['order_ref']) ?> &mdash; <?= e($ord['account_name']) ?> (<?= e($ord['currency']) ?> <?= e($ord['total_amount']) ?> | <?= e(strtoupper($ord['status'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">Simulated Outcome <span class="text-red-600">*</span></label>
                            <select name="outcome" class="form-select" <?= !$sandboxEnabled ? 'disabled' : '' ?>>
                                <option value="succeeded">Succeeded (Auto-Enroll)</option>
                                <option value="failed">Failed (Retry Allowed)</option>
                                <option value="pending">Pending</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="expired">Expired</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Idempotency Key (Optional)</label>
                            <input type="text" name="idempotency_key" class="form-control" placeholder="e.g. sbx-key-101" <?= !$sandboxEnabled ? 'disabled' : '' ?> />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">Failure Reason (If Failed)</label>
                            <input type="text" name="failure_reason" class="form-control" placeholder="Optional reason note" <?= !$sandboxEnabled ? 'disabled' : '' ?> />
                        </div>
                        <div>
                            <label class="form-label">Tamper Amount Test (Paise, Opt)</label>
                            <input type="number" name="tamper_amount_minor" class="form-control" placeholder="Leave empty for exact match" <?= !$sandboxEnabled ? 'disabled' : '' ?> />
                        </div>
                    </div>
                    <button type="submit" class="btn-primary-grad" <?= !$sandboxEnabled ? 'disabled' : '' ?>>
                        <i class="fas fa-bolt mr-1"></i> Execute Sandbox Attempt
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="glass-card">
        <h6 class="font-bold text-sm text-[#082038] mb-3">Recent Sandbox Orders (TEST MODE)</h6>
        <div class="overflow-x-auto">
            <table class="table w-full text-sm">
                <thead>
                    <tr>
                        <th>Order Ref</th>
                        <th>Student Account</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Fulfilled At</th>
                        <th class="text-right">Inspect</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sandboxOrders)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-8 text-slate-400">No sandbox orders created yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sandboxOrders as $ord): ?>
                            <tr>
                                <td class="font-mono font-bold"><?= e($ord['order_ref']) ?></td>
                                <td><?= e($ord['account_name']) ?> (<?= e($ord['account_code']) ?>)</td>
                                <td><?= e($ord['currency']) ?> <?= e($ord['total_amount']) ?></td>
                                <td class="uppercase font-bold text-xs"><?= e($ord['status']) ?></td>
                                <td class="text-xs text-slate-500"><?= e($ord['fulfilled_at'] ?: '-') ?></td>
                                <td class="text-right">
                                    <div class="inline-flex gap-1">
                                        <a href="<?= e(adminUrl('orders/view.php?id=' . (int)$ord['id'])) ?>" class="btn btn-sm btn-outline-secondary">Details</a>
                                        <?php if ($ord['status'] === 'pending' && $sandboxEnabled): ?>
                                            <form method="POST" class="inline" onsubmit="return confirm('Cancel this pending sandbox order?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="cancel_order" />
                                                <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>" />
                                                <button type="submit" class="btn btn-sm bg-red-600 text-white">Cancel</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
</body>
</html>
