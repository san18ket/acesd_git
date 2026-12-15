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

    <div class="bookings-page-view">
    <?= renderListingMobileHeader([
        'title'       => 'Sandbox Tester',
        'back_url'    => adminUrl('payments/index.php'),
        'action_html' => '<a href="index.php" class="mv-add-btn"><i class="fa-solid fa-credit-card"></i><span>Transactions</span></a>',
        'show_search' => false,
    ]) ?>

    <?= renderListingPageHeader([
        'title'       => 'Sandbox Payment Workflow Tester',
        'description' => 'Internal simulation tool for test orders and payment outcomes — isolated from live production revenue.',
        'badge'       => $sandboxEnabled ? 'TEST MODE: ENABLED' : 'TEST MODE: DISABLED',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Payments', 'url' => adminUrl('payments/index.php')],
            ['label' => 'Sandbox Tester'],
        ],
        'actions'     => '<a href="index.php" class="btn btn-outline"><i class="fa-solid fa-credit-card"></i><span>Transactions Log</span></a>',
    ]) ?>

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

    <section class="table-card">
        <?= renderListingSectionHeader('Recent Sandbox Orders (TEST MODE)', count($sandboxOrders)) ?>
        <?php if (empty($sandboxOrders)): ?>
            <?= renderListingEmptyState('No Sandbox Orders Yet', 'Create a synthetic sandbox order above to simulate payment attempts.', '', 'fas fa-flask') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Order Ref</th>
                            <th>Student Account</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th class="col-priority-3">Fulfilled At</th>
                            <th class="table-col-actions text-right">Inspect</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sandboxOrders as $ord):
                            $st = (string)$ord['status'];
                            $pillCls = $st === 'paid' ? 'is-active' : (in_array($st, ['failed', 'cancelled', 'expired'], true) ? 'is-inactive' : 'is-warning');
                        ?>
                            <tr>
                                <td><code class="tbl-code-pill font-bold"><?= e($ord['order_ref']) ?></code></td>
                                <td><span class="tbl-primary-text"><?= e($ord['account_name']) ?></span> <span class="tbl-sub-text">(<?= e($ord['account_code']) ?>)</span></td>
                                <td class="font-mono font-bold text-xs"><?= e($ord['currency']) ?> <?= e($ord['total_amount']) ?></td>
                                <td><span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span></td>
                                <td class="col-priority-3 text-xs text-slate-500"><?= e($ord['fulfilled_at'] ?: '-') ?></td>
                                <td class="table-col-actions text-right">
                                    <?php ob_start(); ?>
                                    <a href="<?= e(adminUrl('orders/view.php?id=' . (int)$ord['id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Order Details</span></a>
                                    <?php if ($ord['status'] === 'pending' && $sandboxEnabled): ?>
                                        <div class="action-dropdown-divider"></div>
                                        <form method="POST">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="cancel_order" />
                                            <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>" />
                                            <button type="submit" class="action-dropdown-item danger"><i class="fas fa-times-circle"></i> <span>Cancel Order</span></button>
                                        </form>
                                    <?php endif; ?>
                                    <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards -->
            <div class="cards-grid">
                <?php foreach ($sandboxOrders as $ord):
                    $st = (string)$ord['status'];
                    $pillCls = $st === 'paid' ? 'is-active' : (in_array($st, ['failed', 'cancelled', 'expired'], true) ? 'is-inactive' : 'is-warning');
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($ord['order_ref']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($ord['account_name']) ?> &bull; <?= e($ord['currency']) ?> <?= e($ord['total_amount']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <a href="<?= e(adminUrl('orders/view.php?id=' . (int)$ord['id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Order Details</span></a>
                            <?php if ($ord['status'] === 'pending' && $sandboxEnabled): ?>
                                <div class="action-dropdown-divider"></div>
                                <form method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="cancel_order" />
                                    <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>" />
                                    <button type="submit" class="action-dropdown-item danger"><i class="fas fa-times-circle"></i> <span>Cancel Order</span></button>
                                </form>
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

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
