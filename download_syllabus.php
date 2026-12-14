<?php
require_once __DIR__ . '/config/bootstrap.php';

$id     = (int)($_GET['id'] ?? 0);
$slug   = trim((string)($_GET['slug'] ?? ''));
if ($id <= 0 && $slug === '') {
    http_response_code(400);
    exit('Invalid request.');
}

$course = getActiveCourseBySlugOrId($slug, $id);
if (!$course) {
    http_response_code(404);
    exit('Course not found.');
}

// Serve uploaded syllabus PDF directly when available
if (!empty($course['syllabus'])) {
    $safeFile = basename((string)$course['syllabus']);
    $pdfPath  = uploadDiskDir('courses_syllabus') . DIRECTORY_SEPARATOR . $safeFile;
    if (!is_file($pdfPath)) {
        $altPath = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'courses' . DIRECTORY_SEPARATOR . $safeFile;
        if (is_file($altPath)) {
            $pdfPath = $altPath;
        }
    }
    if (is_file($pdfPath)) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9\-_]/', '_', (string)$course['course_code']) . '_syllabus.pdf"');
        header('Content-Length: ' . filesize($pdfPath));
        header('X-Content-Type-Options: nosniff');
        readfile($pdfPath);
        exit;
    }
}

$company  = getCompanyDetails();
$cName    = !empty($company['name']) ? e($company['name']) : 'ACESD';
$includes = $course['includes'] ?? [];
$name     = e($course['title']);
$code     = e($course['course_code']);
$shortD   = e($course['short_description'] ?? '');
$fullSyl  = e($course['full_syllabus'] ?? '');
$duration = e($course['duration'] ?? '');
$elig     = e($course['eligibility'] ?? '');
$start    = !empty($course['start_date']) ? date('d M Y', strtotime((string)$course['start_date'])) : '';
$pricing  = resolveCoursePricing($course);
$price         = $pricing['payable_formatted'];
$originalPrice = !empty($pricing['has_valid_discount']) ? $pricing['original_formatted'] : '';
$lmsOutline    = function_exists('getCourseOutlineTree') ? getCourseOutlineTree((int)$course['id'], true) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title><?= $name ?> &mdash; Official Syllabus</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Onest', ui-sans-serif, system-ui, sans-serif; background: #fff; color: #171717; font-size: 13px; line-height: 1.6; }
    @media screen {
      body { background: #f8f7f3; padding: 30px 16px; padding-top: 68px; }
      .page { max-width: 780px; margin: 0 auto; background: #fff; border: 1px solid #d9d6d0; border-radius: 20px; box-shadow: 0 14px 36px -18px rgba(23,23,23,0.18); overflow: hidden; }
      .print-bar {
        position: fixed; top: 0; left: 0; right: 0; z-index: 999;
        background: #1C5973; color: #fff; display: flex; align-items: center; justify-content: space-between;
        padding: 10px 24px; font-size: 13px; font-weight: 600;
      }
      .print-actions { display: flex; gap: 10px; align-items: center; }
      .print-bar a { color: #fff; text-decoration: none; font-size: 12px; opacity: 0.9; }
      .print-bar a:hover { text-decoration: underline; }
      .print-bar button { background: #ff7a2f; color: #fff; border: none; padding: 8px 20px; border-radius: 50px; font-weight: 600; cursor: pointer; font-family: inherit; }
      .print-bar button:hover { background: #e86920; }
    }
    @media print { .print-bar { display: none; } body { padding: 0; } .page { box-shadow: none; border-radius: 0; border: none; } }
    .header { background: linear-gradient(135deg, #1C5973 0%, #144257 100%); color: #fff; padding: 36px 40px 28px; }
    .header-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 20px; margin-bottom: 18px; }
    .brand { font-size: 11px; font-weight: 600; letter-spacing: 0.14em; text-transform: uppercase; color: #ffb07c; margin-bottom: 6px; }
    .course-title { font-size: 26px; font-weight: 700; line-height: 1.2; }
    .badge-row { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
    .badge { background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.28); border-radius: 50px; padding: 4px 14px; font-size: 11px; font-weight: 500; }
    .price-block { text-align: right; flex-shrink: 0; }
    .price-val { font-size: 26px; font-weight: 700; line-height: 1.1; }
    .price-orig { font-size: 13px; opacity: 0.72; text-decoration: line-through; }
    .body { padding: 32px 40px; }
    .section { margin-bottom: 24px; }
    .section-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.12em; color: #1C5973; margin-bottom: 10px; }
    .meta-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
    .meta-item { background: #f8f7f3; border: 1px solid #d9d6d0; border-radius: 12px; padding: 12px 14px; }
    .mi-label { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #74716c; }
    .mi-val { font-size: 13px; font-weight: 600; color: #171717; }
    .outcomes-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .outcome-item { background: #f8f7f3; border: 1px solid #d9d6d0; border-radius: 10px; padding: 9px 12px; font-size: 12px; }
    .mod-box { background: #f8f7f3; border: 1px solid #d9d6d0; border-radius: 12px; padding: 12px 16px; margin-bottom: 10px; }
    .mod-title { font-weight: 700; color: #171717; margin-bottom: 6px; }
    .mod-lessons { list-style: disc; margin-left: 18px; color: #4a4845; font-size: 12px; }
    .footer { border-top: 1px solid #d9d6d0; padding: 16px 40px; display: flex; align-items: center; justify-content: space-between; background: #f8f7f3; font-size: 11px; color: #74716c; }
  </style>
</head>
<body>
<div class="print-bar">
  <span><?= $code ?> &bull; <?= $name ?> &mdash; Syllabus Preview</span>
  <div class="print-actions">
    <a href="<?= e(appUrl('syllabus.php?id=' . (int)$course['id'])) ?>">&larr; Back to Syllabus</a>
    <button type="button" onclick="window.print()">Save / Print PDF</button>
  </div>
</div>
<div class="page">
  <div class="header">
    <div class="header-top">
      <div>
        <div class="brand"><?= $cName !== '' ? ($cName . ' &bull; ') : '' ?><?= $code ?></div>
        <div class="course-title"><?= $name ?></div>
      </div>
      <div class="price-block">
        <div class="price-val"><?= e($price) ?></div>
        <?php if ($originalPrice): ?><div class="price-orig"><?= e($originalPrice) ?></div><?php endif; ?>
      </div>
    </div>
    <div class="badge-row">
      <?php if ($duration): ?><span class="badge">Duration: <?= $duration ?></span><?php endif; ?>
      <?php if ($elig): ?><span class="badge">Eligibility: <?= $elig ?></span><?php endif; ?>
      <?php if ($start): ?><span class="badge">Starts <?= e($start) ?></span><?php endif; ?>
      <span class="badge">Official ACESD Certificate</span>
    </div>
  </div>
  <div class="body">
    <?php if ($shortD): ?>
    <div class="section">
      <div class="section-title">Course Overview</div>
      <p><?= nl2br($shortD) ?></p>
    </div>
    <?php endif; ?>

    <?php if (!empty($lmsOutline)): ?>
    <div class="section">
      <div class="section-title">Curriculum Modules</div>
      <?php foreach ($lmsOutline as $mIdx => $mod): ?>
        <div class="mod-box">
          <div class="mod-title"><?= ($mIdx + 1) . '. ' . e((string)$mod['title']) ?></div>
          <?php if (!empty($mod['lessons'])): ?>
            <ul class="mod-lessons">
              <?php foreach ($mod['lessons'] as $les): ?>
                <li><?= e((string)$les['title']) ?><?= !empty($les['duration_minutes']) ? ' (' . (int)$les['duration_minutes'] . ' min)' : '' ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($fullSyl && $fullSyl !== $shortD): ?>
    <div class="section">
      <div class="section-title">Detailed Curriculum</div>
      <p><?= nl2br($fullSyl) ?></p>
    </div>
    <?php endif; ?>

    <div class="section">
      <div class="section-title">Program Specifications</div>
      <div class="meta-grid">
        <div class="meta-item"><div class="mi-label">Course Code</div><div class="mi-val"><?= $code ?></div></div>
        <div class="meta-item"><div class="mi-label">Duration</div><div class="mi-val"><?= $duration ?: 'Flexible' ?></div></div>
        <div class="meta-item"><div class="mi-label">Eligibility</div><div class="mi-val"><?= $elig ?: 'Open to All' ?></div></div>
      </div>
    </div>

    <?php if (!empty($includes)): ?>
    <div class="section">
      <div class="section-title">Key Learning Outcomes</div>
      <div class="outcomes-grid">
        <?php foreach ($includes as $item): ?>
        <div class="outcome-item">&check; <?= e($item) ?></div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <div class="footer">
    <strong><?= $cName ?></strong>
    <span>Official Course Syllabus &bull; Reg. No. E-3864</span>
  </div>
</div>
</body>
</html>
