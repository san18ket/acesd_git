<?php
declare(strict_types=1);

$requiredPermission = 'institute_payments_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$paymentId = (int)($_GET['id'] ?? 0);
$payment   = $paymentId > 0 ? getInstitutePaymentById($paymentId, null) : null;
if (!$payment || ($payment['status'] ?? '') !== 'verified') {
    http_response_code(404);
    exit('Verified payment receipt not found.');
}

$company  = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$siteName = !empty($company['name']) ? (string)$company['name'] : 'ACESD';
$logoUrl  = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : appUrl('assets/images/acesd-logo.jpg');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Payment Receipt <?= e($payment['receipt_no']) ?> — <?= e($siteName) ?></title>
    <?= renderViteAssets(['assets/src/css/admin.css']) ?>
    <style>
        @media print { .no-print { display: none !important; } body { background: #fff !important; } }
    </style>
</head>
<body class="bg-slate-100 p-4 sm:p-8 text-slate-900">
    <div class="max-w-3xl mx-auto mb-4 flex justify-between no-print">
        <a href="index.php?status=verified" class="btn btn-outline-secondary btn-sm">&larr; Back to Payments</a>
        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm" style="background:#002d54;border-color:#002d54;">Print / Save PDF Receipt</button>
    </div>

    <div class="max-w-3xl mx-auto bg-white border border-slate-200 rounded-2xl p-6 sm:p-10 shadow-sm">
        <div class="flex flex-wrap justify-between items-start gap-4 border-b border-slate-200 pb-6">
            <div class="flex items-center gap-3">
                <img src="<?= e($logoUrl) ?>" alt="Logo" style="width:56px;height:56px;object-fit:contain;border-radius:12px;" />
                <div>
                    <h1 class="text-xl font-bold text-[#1C5973] mb-0"><?= e($siteName) ?></h1>
                    <div class="text-xs text-slate-500"><?= e($company['address'] ?? '') ?></div>
                </div>
            </div>
            <div class="text-end">
                <div class="text-xs uppercase font-bold text-slate-500">Official Payment Receipt</div>
                <div class="font-mono text-lg font-bold text-[#1C5973]"><?= e($payment['receipt_no']) ?></div>
                <span class="badge bg-emerald-100 text-emerald-800">Verified</span>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 my-6 text-sm">
            <div class="p-4 bg-slate-50 rounded-xl">
                <div class="text-xs text-slate-500 uppercase font-semibold">Received From Institute</div>
                <div class="font-bold mt-1"><?= e($payment['centre_name']) ?></div>
                <div class="font-mono text-xs text-sky-700"><?= e($payment['centre_code']) ?></div>
                <div class="text-xs text-slate-600 mt-1"><?= e(($payment['city'] ?? '') . ', ' . ($payment['state'] ?? '')) ?></div>
            </div>
            <div class="p-4 bg-slate-50 rounded-xl">
                <div class="text-xs text-slate-500 uppercase font-semibold">Payment Information</div>
                <div class="mt-1">Payment No.: <strong class="font-mono"><?= e($payment['payment_no']) ?></strong></div>
                <div>Payment Date: <strong><?= e(date('d M Y', strtotime((string)$payment['payment_date']))) ?></strong></div>
                <div>Method / Ref: <strong><?= e($payment['payment_method']) ?></strong> / <span class="font-mono"><?= e($payment['transaction_reference'] ?: 'N/A') ?></span></div>
                <div>Verified Date: <strong><?= !empty($payment['verified_at']) ? e(date('d M Y', strtotime((string)$payment['verified_at']))) : '—' ?></strong></div>
            </div>
        </div>

        <h5 class="text-xs font-bold uppercase text-slate-500 mb-2">Allocated Certificate Requests</h5>
        <table class="table table-bordered text-sm">
            <thead class="table-light">
                <tr>
                    <th style="width:68px;">Sr. No.</th>
                    <th>Request No.</th>
                    <th>Student</th>
                    <th>Course</th>
                    <th class="text-end">Allocated Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ((array)$payment['allocations'] as $idx => $al):
                    $srNo = $idx + 1;
                ?>
                <tr>
                    <td class="font-mono text-xs font-bold"><?= $srNo ?></td>
                    <td class="font-mono font-bold"><?= e($al['request_no']) ?></td>
                    <td><?= e($al['student_name']) ?> (<?= e($al['student_code']) ?>)</td>
                    <td><?= e($al['course_title']) ?></td>
                    <td class="text-end font-mono font-bold">&#8377;<?= number_format((float)$al['allocated_amount'], 2) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="4" class="text-end">Total Verified Payment Amount</th>
                    <th class="text-end font-mono text-base text-[#1C5973]">&#8377;<?= number_format((float)$payment['amount'], 2) ?></th>
                </tr>
            </tfoot>
        </table>

        <div class="mt-6 pt-4 border-t border-slate-200 text-xs text-slate-500 flex justify-between">
            <span>Generated electronically by <?= e($siteName) ?> Finance Administration.</span>
            <span>Receipt Ref: <?= e($payment['receipt_no']) ?></span>
        </div>
    </div>
</body>
</html>
