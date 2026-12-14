<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authCourses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, true);
$courseByCode = [];
foreach ($authCourses as $ac) {
    $courseByCode[strtoupper(trim((string)$ac['course_code']))] = $ac;
    $courseByCode[strtoupper(trim((string)$ac['title']))]       = $ac;
}

// Download CSV Template
if (isset($_GET['download_template'])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="acesd_institute_bulk_students_template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['full_name', 'mobile', 'email', 'date_of_birth', 'gender', 'address', 'city', 'state', 'pincode', 'course_code', 'batch_name']);
    $sampleCode = !empty($authCourses[0]['course_code']) ? $authCourses[0]['course_code'] : 'COURSE-01';
    fputcsv($out, ['Aarav Sharma', '9876543210', 'aarav@example.com', '2004-05-15', 'Male', '12 MG Road', 'Pune', 'Maharashtra', '411001', $sampleCode, 'Morning-2026']);
    fclose($out);
    exit;
}

$previewRows  = [];
$importResult = null;
$error        = '';

$validateParsedRows = static function (array $rawRows) use ($courseByCode): array {
    $validated = [];
    $seenKeys  = [];
    $pdo       = getPdo();
    foreach ($rawRows as $idx => $r) {
        $errs = [];
        $fullName = trim((string)($r['full_name'] ?? ''));
        $mobile   = preg_replace('/[^0-9]/', '', (string)($r['mobile'] ?? ''));
        if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) $mobile = substr($mobile, 2);
        elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) $mobile = substr($mobile, 1);
        $email    = strtolower(trim((string)($r['email'] ?? '')));
        $dob      = trim((string)($r['date_of_birth'] ?? ''));
        $gender   = ucfirst(strtolower(trim((string)($r['gender'] ?? ''))));
        $address  = trim((string)($r['address'] ?? ''));
        $city     = trim((string)($r['city'] ?? ''));
        $state    = trim((string)($r['state'] ?? ''));
        $pincode  = trim((string)($r['pincode'] ?? ''));
        $cKey     = strtoupper(trim((string)($r['course_code'] ?? '')));
        $batch    = trim((string)($r['batch_name'] ?? ''));

        if ($fullName === '') $errs[] = 'Missing full_name';
        if (!validatePhone($mobile)) $errs[] = 'Invalid 10-digit mobile';
        if ($email === '' || !validateEmail($email)) $errs[] = 'Invalid email';
        if (!isValidDate($dob)) $errs[] = 'Invalid date_of_birth (YYYY-MM-DD)';
        if (!in_array($gender, ['Male', 'Female', 'Other'], true)) $errs[] = 'Invalid gender (Male/Female/Other)';
        if ($address === '') $errs[] = 'Missing address';

        $course = $courseByCode[$cKey] ?? null;
        if (!$course) {
            $errs[] = 'Course "' . ($r['course_code'] ?? '') . '" not authorized for this institute';
        }

        $dupKey = ($course ? (int)$course['id'] : 0) . '|' . $email . '|' . $mobile;
        if (isset($seenKeys[$dupKey])) {
            $errs[] = 'Duplicate row within CSV file';
        }
        $seenKeys[$dupKey] = true;

        if ($course && empty($errs)) {
            $chk = $pdo->prepare('
                SELECT sc.`id` FROM `student_courses` sc
                INNER JOIN `students` s ON s.`id` = sc.`student_id`
                WHERE sc.`course_id` = :cid AND (LOWER(TRIM(s.`email`)) = :em OR s.`mobile` = :mb)
                LIMIT 1
            ');
            $chk->execute([':cid' => (int)$course['id'], ':em' => $email, ':mb' => $mobile]);
            if ($chk->fetch()) {
                $errs[] = 'Student already enrolled in this course';
            }
        }

        $validated[] = [
            'row_no'        => $idx + 2,
            'full_name'     => $fullName,
            'mobile'        => $mobile,
            'email'         => $email,
            'date_of_birth' => $dob,
            'gender'        => $gender,
            'address'       => $address,
            'city'          => $city,
            'state'         => $state,
            'pincode'       => $pincode,
            'course_code'   => (string)($r['course_code'] ?? ''),
            'course_id'     => $course ? (int)$course['id'] : 0,
            'course_title'  => $course ? (string)$course['title'] : '',
            'batch_name'    => $batch,
            'errors'        => $errs,
            'valid'         => empty($errs),
        ];
    }
    return $validated;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/bulk-register.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security token invalid or expired.';
    } else {
        $step = (string)($_POST['step'] ?? 'preview');
        if ($step === 'preview') {
            if (empty($_FILES['csv_file']['tmp_name']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
                $error = 'Please upload a valid CSV file.';
            } else {
                $fh = fopen((string)$_FILES['csv_file']['tmp_name'], 'r');
                $headers = $fh ? fgetcsv($fh) : false;
                if (!$headers || count($headers) < 7) {
                    $error = 'Invalid CSV header row. Please download the official template.';
                } else {
                    $headers = array_map(static fn($h) => strtolower(trim((string)$h)), $headers);
                    $rawRows = [];
                    $count = 0;
                    while ($fh && ($line = fgetcsv($fh)) !== false && $count < 250) {
                        if (count(array_filter($line, static fn($v) => trim((string)$v) !== '')) === 0) continue;
                        $assoc = [];
                        foreach ($headers as $i => $hName) {
                            $assoc[$hName] = (string)($line[$i] ?? '');
                        }
                        $rawRows[] = $assoc;
                        $count++;
                    }
                    if ($fh) fclose($fh);
                    if (empty($rawRows)) {
                        $error = 'No student rows found inside uploaded CSV.';
                    } else {
                        $previewRows = $validateParsedRows($rawRows);
                        $_SESSION['inst_bulk_preview_' . INSTITUTE_CENTRE_ID] = $previewRows;
                    }
                }
            }
        } elseif ($step === 'confirm_import') {
            $stored = $_SESSION['inst_bulk_preview_' . INSTITUTE_CENTRE_ID] ?? null;
            if (!is_array($stored) || empty($stored)) {
                $error = 'Preview session expired. Please upload the CSV file again.';
            } else {
                $imported = 0;
                $skipped  = 0;
                $failed   = [];
                foreach ($stored as $row) {
                    if (empty($row['valid'])) {
                        $skipped++;
                        continue;
                    }
                    $res = registerInstituteStudentDirect(
                        INSTITUTE_CENTRE_ID,
                        $row,
                        null,
                        INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                        INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
                    );
                    if (!empty($res['success'])) {
                        $imported++;
                    } else {
                        $failed[] = 'Row ' . $row['row_no'] . ' (' . $row['full_name'] . '): ' . ($res['message'] ?? 'Failed');
                    }
                }
                unset($_SESSION['inst_bulk_preview_' . INSTITUTE_CENTRE_ID]);
                $importResult = ['imported' => $imported, 'skipped' => $skipped, 'failed' => $failed];
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Bulk Registration — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Student Management</div>
            <h1 class="page-title">Bulk Student Registration (CSV)</h1>
        </div>
        <?php $tplBase = instituteUrl('students/bulk-register.php'); ?>
        <a href="<?= e($tplBase . (str_contains($tplBase, '?') ? '&' : '?') . 'download_template=1') ?>" class="btn btn-sm btn-outline-primary">
            <i class="fas fa-download mr-1"></i> Download CSV Template
        </a>
    </div>

    <?php if ($error !== ''): ?><div class="alert alert-danger rounded-2xl"><?= e($error) ?></div><?php endif; ?>

    <?php if ($importResult): ?>
    <div class="glass-card border-2 border-emerald-400 bg-emerald-50 mb-4">
        <h5 class="font-bold text-emerald-900">Bulk Import Summary</h5>
        <div class="text-sm text-emerald-800">
            Imported: <strong><?= (int)$importResult['imported'] ?></strong> |
            Skipped Invalid/Duplicates: <strong><?= (int)$importResult['skipped'] ?></strong> |
            Errors: <strong><?= count($importResult['failed']) ?></strong>
        </div>
        <?php if (!empty($importResult['failed'])): ?>
            <ul class="mt-2 text-xs text-rose-700 list-disc pl-4">
                <?php foreach ($importResult['failed'] as $fm): ?><li><?= e($fm) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (empty($previewRows)): ?>
    <div class="glass-card">
        <p class="text-xs text-slate-600 mb-3">
            Upload your student roster CSV to validate authorized course codes, duplicate enrollments, and required fields before committing to the database. All imported enrollments automatically carry <strong>Institute Registration</strong> source tracking.
        </p>
        <form method="POST" enctype="multipart/form-data" class="space-y-3 max-w-lg">
            <?= instituteCsrfField() ?>
            <input type="hidden" name="step" value="preview" />
            <div>
                <label class="form-label text-xs font-bold">Select CSV File (max 250 rows)</label>
                <input type="file" name="csv_file" accept=".csv,text/csv" required class="form-control" />
            </div>
            <button type="submit" <?= instituteIsReadOnly() ? 'disabled' : '' ?> class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                <i class="fas fa-upload mr-1"></i> Upload &amp; Preview Validation
            </button>
        </form>
    </div>
    <?php else:
        $validCount = count(array_filter($previewRows, static fn($r) => $r['valid']));
    ?>
    <div class="glass-card">
        <div class="flex flex-wrap justify-between items-center gap-2 mb-3">
            <div>
                <h5 class="font-bold mb-0">Validation Preview (<?= $validCount ?> valid / <?= count($previewRows) ?> total rows)</h5>
                <div class="text-xs text-slate-500">Only valid rows will be imported. Invalid rows are highlighted and automatically skipped.</div>
            </div>
            <div class="flex gap-2">
                <a href="<?= e(instituteUrl('students/bulk-register.php')) ?>" class="btn btn-sm btn-outline-secondary">Upload Different File</a>
                <?php if ($validCount > 0): ?>
                <form method="POST" class="inline">
                    <?= instituteCsrfField() ?>
                    <input type="hidden" name="step" value="confirm_import" />
                    <button type="submit" class="btn btn-sm btn-success font-bold"><i class="fas fa-check mr-1"></i> Confirm Import (<?= $validCount ?> Students)</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table text-xs align-middle">
                <thead><tr><th>Row</th><th>Student</th><th>Mobile / Email</th><th>Course Code</th><th>Validation Status</th></tr></thead>
                <tbody>
                    <?php foreach ($previewRows as $pr): ?>
                    <tr class="<?= $pr['valid'] ? 'bg-emerald-50/40' : 'bg-rose-50/60' ?>">
                        <td class="font-mono">#<?= (int)$pr['row_no'] ?></td>
                        <td class="font-semibold"><?= e($pr['full_name']) ?></td>
                        <td><?= e($pr['mobile']) ?> • <?= e($pr['email']) ?></td>
                        <td class="font-mono"><?= e($pr['course_code']) ?></td>
                        <td>
                            <?php if ($pr['valid']): ?>
                                <span class="badge bg-emerald-100 text-emerald-800">Valid (<?= e($pr['course_title']) ?>)</span>
                            <?php else: ?>
                                <span class="badge bg-rose-100 text-rose-800"><?= e(implode('; ', $pr['errors'])) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
