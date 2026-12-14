<?php
declare(strict_types=1);

/**
 * Institute-Scoped Official Certificate Viewer / Printable View.
 * Enforces strict multi-tenant check: only certificates linked to enrollments owned by INSTITUTE_CENTRE_ID are allowed.
 */
require_once __DIR__ . '/../includes/auth.php';

$certDbId = (int)($_GET['id'] ?? 0);
if ($certDbId <= 0) {
    http_response_code(404);
    exit('Certificate ID missing.');
}

$pdo = getPdo();
// Strict institute ownership check
$ownStmt = $pdo->prepare('
    SELECT c.*, s.`full_name` AS `student_name`, s.`student_id` AS `student_code`, s.`profile_photo`,
           s.`date_of_birth`, s.`father_name`
    FROM `certificates` c
    INNER JOIN `students` s ON s.`id` = c.`student_id`
    WHERE c.`id` = :cid
      AND (
          EXISTS (
              SELECT 1 FROM `certificate_courses` cc
              INNER JOIN `student_courses` sc ON sc.`student_id` = c.`student_id` AND sc.`course_id` = cc.`course_id`
              WHERE cc.`certificate_id` = c.`id` AND sc.`centre_id` = :centre1
          )
          OR EXISTS (
              SELECT 1 FROM `certificate_requests` cr
              WHERE cr.`certificate_id` = c.`id` AND cr.`centre_id` = :centre2
          )
      )
    LIMIT 1
');
$ownStmt->execute([':cid' => $certDbId, ':centre1' => INSTITUTE_CENTRE_ID, ':centre2' => INSTITUTE_CENTRE_ID]);
$cert = $ownStmt->fetch();

if (!$cert) {
    http_response_code(403);
    exit('Access Denied: This certificate does not belong to your Authorized Training Institute.');
}

$cStmt = $pdo->prepare('
    SELECT cc.*, co.`title` AS `course_title`, co.`course_code`, co.`duration`
    FROM `certificate_courses` cc
    INNER JOIN `courses` co ON co.`id` = cc.`course_id`
    WHERE cc.`certificate_id` = :cid
    ORDER BY cc.`id` ASC
');
$cStmt->execute([':cid' => $certDbId]);
$certCourses = $cStmt->fetchAll();

$company   = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$siteName  = !empty($company['name']) ? (string)$company['name'] : 'ACESD';
$logoUrl   = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : appUrl('assets/images/acesd-logo.jpg');
$verifyUrl = appFullUrl('verify-certificate.php?id=' . urlencode((string)$cert['certificate_id']));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Certificate <?= e($cert['certificate_id']) ?> — <?= e($siteName) ?></title>
    <?= renderViteAssets(['assets/src/css/admin.css']) ?>
    <style>
        @media print { .no-print { display: none !important; } body { background: #fff !important; } }
        .cert-frame {
            border: 8px double #1C5973;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border-radius: 18px;
        }
    </style>
</head>
<body class="bg-slate-100 p-4 sm:p-8">
    <div class="max-w-4xl mx-auto mb-4 flex flex-wrap justify-between gap-2 no-print">
        <a href="<?= e(instituteUrl('certificates/requests.php?status=issued')) ?>" class="btn btn-sm btn-outline-secondary">&larr; Back to Issued Certificates</a>
        <div class="flex gap-2">
            <a href="<?= e($verifyUrl) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Open Public Verification</a>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-primary" style="background:#1C5973;border-color:#1C5973;">Print / Download PDF</button>
        </div>
    </div>

    <div class="max-w-4xl mx-auto cert-frame p-6 sm:p-12 shadow-lg">
        <div class="flex flex-wrap justify-between items-center border-b border-slate-200 pb-6 gap-4">
            <div class="flex items-center gap-3">
                <img src="<?= e($logoUrl) ?>" alt="ACESD" style="width:64px;height:64px;object-fit:contain;border-radius:12px;" />
                <div>
                    <div class="text-xs font-bold tracking-widest text-[#1C5973] uppercase"><?= e($siteName) ?></div>
                    <h1 class="text-2xl font-extrabold text-slate-900 mb-0">Official Certificate of Completion</h1>
                </div>
            </div>
            <div class="text-end">
                <div class="text-xs text-slate-500">Certificate ID</div>
                <div class="font-mono text-lg font-extrabold text-[#1C5973]"><?= e($cert['certificate_id']) ?></div>
                <div class="text-xs font-semibold <?= $cert['status'] === 'valid' ? 'text-emerald-700' : 'text-rose-700' ?>">Status: <?= e(strtoupper((string)$cert['status'])) ?></div>
            </div>
        </div>

        <div class="text-center my-8">
            <p class="text-sm text-slate-600 uppercase tracking-widest">This is to certify that</p>
            <h2 class="text-3xl font-extrabold text-slate-900 mt-2 mb-1"><?= e($cert['student_name']) ?></h2>
            <p class="font-mono text-xs text-slate-500">Student ID: <?= e($cert['student_code']) ?></p>

            <p class="text-sm text-slate-700 mt-5 max-w-2xl mx-auto">
                has successfully completed the prescribed training and evaluation requirements conducted via Authorized Training Partner
                <strong><?= e($__instCentre['centre_name']) ?></strong> (Centre Code: <span class="font-mono"><?= e($__instCentre['centre_code']) ?></span>) for:
            </p>
        </div>

        <div class="max-w-2xl mx-auto mb-8">
            <table class="table table-bordered text-sm bg-white">
                <thead class="table-light">
                    <tr><th>Course Title</th><th>Duration</th><th>Grade</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($certCourses)): ?>
                    <tr><td colspan="3" class="text-center"><?= e($cert['course_name'] ?? 'Certified Program') ?> (Grade: <?= e($cert['grade'] ?? 'Pass') ?>)</td></tr>
                    <?php else: foreach ($certCourses as $cc): ?>
                    <tr>
                        <td class="font-semibold"><?= e($cc['course_title']) ?> (<?= e($cc['course_code']) ?>)</td>
                        <td><?= e($cc['duration'] ?? '—') ?></td>
                        <td class="font-bold"><?= e($cc['grade'] ?: ($cert['grade'] ?? 'Pass')) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php $qrApiUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=140x140&data=' . urlencode($verifyUrl); ?>
        <div class="flex flex-wrap justify-between items-end pt-6 border-t border-slate-200 text-xs text-slate-600 gap-4">
            <div class="flex items-center gap-3">
                <img src="<?= e($qrApiUrl) ?>" alt="Verify Certificate QR" style="width:80px;height:80px;border:1px solid #cbd5e1;border-radius:8px;padding:3px;background:#fff;" />
                <div>
                    <div>Issue Date: <strong><?= e(date('d M Y', strtotime((string)$cert['issue_date']))) ?></strong></div>
                    <div class="mt-1">Verify Online:<br><a href="<?= e($verifyUrl) ?>" target="_blank" class="font-mono text-[#1C5973]"><?= e($verifyUrl) ?></a></div>
                </div>
            </div>
            <div class="text-end">
                <div class="font-bold text-slate-900"><?= e($siteName) ?> Certification Authority</div>
                <div>Authorized Signatory</div>
            </div>
        </div>
    </div>
</body>
</html>
