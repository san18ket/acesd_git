<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$paymentId = (int)($_GET['id'] ?? 0);
$payment   = $paymentId > 0 ? getInstitutePaymentById($paymentId, INSTITUTE_CENTRE_ID) : null;
if (!$payment || ($payment['status'] ?? '') !== 'verified') {
    http_response_code(403);
    exit('Verified receipt not found or unauthorized for this institute.');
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
    <title>Receipt <?= e($payment['receipt_no']) ?> — <?= e($siteName) ?></title>
    <?= renderViteAssets(['assets/src/css/admin.css']) ?>
    <style>@media print { .no-print { display: none !important; } body { background:#fff !important; } }</style>
</head>
<body class="bg-slate-100 p-4 sm:p-8">
    <div class="max-w-3xl mx-auto mb-4 flex justify-between no-print">
        <a href="<?= e(instituteUrl('payments/index.php?view=receipts')) ?>" class="btn btn-sm btn-outline-secondary">&larr; Back to Receipts</a>
        <button type="button" onclick="window.print()" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Print Receipt</button>
    </div>

    <div class="max-w-3xl mx-auto bg-white border border-slate-200 rounded-2xl p-6 sm:p-10 shadow-sm">
        <div class="flex flex-wrap justify-between items-start gap-4 border-b border-slate-200 pb-6">
            <div class="flex items-center gap-3">
                <img src="<?= e($logoUrl) ?>" alt="Logo" style="width:52px;height:52px;object-fit:contain;border-radius:10px;" />
                <div>
                    <h1 class="text-xl font-bold text-[#1C5973] mb-0"><?= e($siteName) ?></h1>
                    <div class="text-xs text-slate-500">Official Institute Payment Receipt</div>
                </div>
            </div>
            <div class="text-end">
                <div class="font-mono text-lg font-bold text-[#1C5973]"><?= e($payment['receipt_no']) ?></div>
                <span class="badge bg-emerald-100 text-emerald-800">Verified</span>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 my-5 text-sm">
            <div class="p-3 bg-slate-50 rounded-xl">
                <div class="text-xs text-slate-500">Institute</div>
                <div class="font-bold"><?= e($payment['centre_name']) ?></div>
                <div class="font-mono text-xs text-sky-700"><?= e($payment['centre_code']) ?></div>
            </div>
            <div class="p-3 bg-slate-50 rounded-xl text-xs space-y-1">
                <div>Payment No.: <strong class="font-mono"><?= e($payment['payment_no']) ?></strong></div>
                <div>Method / Ref: <strong><?= e($payment['payment_method']) ?></strong> (<?= e($payment['transaction_reference'] ?: '—') ?>)</div>
                <div>Verified At: <strong><?= !empty($payment['verified_at']) ? e(date('d M Y', strtotime((string)$payment['verified_at']))) : '—' ?></strong></div>
            </div>
        </div>

        <table class="table table-bordered text-xs">
            <thead class="table-light"><tr><th style="width:60px;">Sr. No.</th><th>Request No.</th><th>Student</th><th>Course</th><th class="text-end">Allocated</th></tr></thead>
            <tbody>
                <?php foreach ((array)$payment['allocations'] as $idx => $al):
                    $srNo = $idx + 1;
                ?>
                <tr>
                    <td class="font-mono font-bold"><?= $srNo ?></td>
                    <td class="font-mono font-bold"><?= e($al['request_no']) ?></td>
                    <td><?= e($al['student_name']) ?> (<?= e($al['student_code']) ?>)</td>
                    <td><?= e($al['course_title']) ?></td>
                    <td class="text-end font-mono font-bold">&#8377;<?= number_format((float)$al['allocated_amount'], 2) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr><th colspan="4" class="text-end">Total Verified</th><th class="text-end font-mono text-base text-[#1C5973]">&#8377;<?= number_format((float)$payment['amount'], 2) ?></th></tr>
            </tfoot>
        </table>
    </div>
</body>
</html>
