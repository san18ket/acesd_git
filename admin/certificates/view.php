<?php
$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

// Accept certificate_id (string), id (DB primary key int), or student_id (int)
$certCode  = trim((string)($_GET['certificate_id'] ?? ''));
$certDbId  = (int)($_GET['id'] ?? 0);
$studentId = (int)($_GET['student_id'] ?? 0);

$certificate = getCertificateDataForView($certCode, $studentId, $certDbId);

if (!$certificate) {
    redirect(adminUrl('students/index.php?error=' . urlencode('Certificate not found.')));
}

// Fetch all certificates for this student for course switcher dropdown
$studentAllCerts = !empty($certificate['student_id'])
    ? getStudentAllValidCertificates((int)$certificate['student_id'])
    : [];

// Prepare dynamic certificate details matching reference
$studentName = strtoupper(trim((string)($certificate['full_name'] ?? '')));
$courseName  = strtoupper(trim((string)($certificate['course_name'] ?? '')));
$regNo       = (string)($certificate['registration_no'] ?? '');
$enrollNo    = (string)($certificate['enrollment_no'] ?? '');

$rawDate = !empty($certificate['issue_date']) ? $certificate['issue_date'] : '';
$dateFormatted = $rawDate !== '' ? strtoupper(date('d M Y', strtotime($rawDate))) : '';
$dateFormatted = str_replace('SEP ', 'SEPT ', $dateFormatted);

$rawGrade  = trim((string)($certificate['grade'] ?? ''));
$gradeText = $rawGrade !== '' ? ($rawGrade . ' Grade.') : '';
$placeText = '';

$isValid  = strtolower((string)($certificate['status'] ?? '')) === 'valid';
$csrf     = ensureCsrfToken();

// Verification link for QR code
$qrData   = appFullUrl('studentverification.php?query=' . urlencode($certificate['certificate_id'] ?? $regNo));
$qrApiUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . urlencode($qrData);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate — <?= htmlspecialchars($studentName) ?> (<?= htmlspecialchars($courseName) ?>)</title>
    <!-- Fonts matching reference image: MedievalSharp for student name, Noto Sans Devanagari for Hindi title -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=MedievalSharp&family=Noto+Sans+Devanagari:wght@700;800;900&display=swap" rel="stylesheet">
    <style>
        @font-face {
            font-family: 'MedievalSharpLocal';
            src: url('<?= e(adminUrl('assets/fonts/MedievalSharp.ttf')) ?>') format('truetype');
            font-weight: normal;
            font-style: normal;
        }

        :root {
            --cert-navy: #084c78;
            --cert-text: #000000;
        }

        body {
            background: #e2e8f0;
            font-family: "Times New Roman", Times, serif;
        }

        /* ── Screen Page Layout ── */
        .cert-viewer-wrap {
            max-width: 900px;
            margin: 0 auto 3rem;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        /* ── Top Admin Controls Toolbar ── */
        .cert-toolbar {
            width: 100%;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 14px;
            padding: 12px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, .05);
            font-family: system-ui, -apple-system, sans-serif;
        }

        .cert-switcher-select {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 6px 12px;
            font-size: .85rem;
            font-weight: 600;
            color: #1e293b;
            background: #f8fafc;
            outline: none;
        }

        /* ══════════════════════════════════════════════════════
           THE PHYSICAL CERTIFICATE SHEET
           Exact matching aspect ratio & dimensions as reference
        ══════════════════════════════════════════════════════ */
        .cert-sheet {
            width: 100%;
            max-width: 794px; /* Standard A4 screen width */
            min-height: 1190px;
            background: #ffffff;
            box-shadow: 0 16px 48px rgba(0, 0, 0, 0.18), 0 2px 10px rgba(0, 0, 0, 0.08);
            position: relative;
            box-sizing: border-box;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* ── EXACT BORDER DESIGN FROM ORIGINAL REFERENCE IMAGE ── */
        .cert-border-layer {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 10;
            background-image: url('<?= e(adminUrl('assets/images/cert_border_perfect.png')) ?>');
            background-size: 100% 100%;
            background-repeat: no-repeat;
        }

        /* ── EXACT REPEATING ACESD SECURITY WATERMARK ── */
        .cert-watermark-pattern {
            position: absolute;
            top: 48px;
            bottom: 48px;
            left: 48px;
            right: 48px;
            pointer-events: none;
            z-index: 1;
            opacity: 0.22;
            overflow: hidden;
            background-repeat: repeat;
            background-size: 260px 17px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='260' height='17' viewBox='0 0 260 17'%3E%3Ctext x='0' y='12' font-family='Arial, sans-serif' font-size='8.5' font-weight='800' fill='%235b7582' letter-spacing='2.5'%3EACESD ACESD ACESD ACESD%3C/text%3E%3C/svg%3E");
        }

        /* ── EXACT CENTER EMBLEM WATERMARK ── */
        .cert-center-watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 390px;
            height: auto;
            opacity: 0.12;
            pointer-events: none;
            z-index: 2;
            filter: contrast(1.1);
        }

        /* ── INNER CERTIFICATE CONTENT ── */
        /* Exact margins and padding matching the reference image */
        .cert-inner-content {
            position: relative;
            z-index: 5;
            padding: 56px 58px 48px;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 1190px;
            text-align: center;
            color: #000000;
        }

        /* ── Top Section ── */
        .cert-top-logo {
            width: 104px;
            height: auto;
            display: inline-block;
            margin-bottom: 8px;
        }

        /* ── Blue Ribbon Banner ── */
        .cert-ribbon-bar {
            position: relative;
            background: var(--cert-navy);
            color: #ffffff;
            font-family: "Times New Roman", Times, serif;
            font-size: 15.5px;
            font-weight: 700;
            letter-spacing: .3px;
            padding: 6px 26px;
            margin: 0 auto 9px;
            display: inline-block;
            box-shadow: 0 2px 4px rgba(0,0,0,.15);
        }
        /* Ribbon notched cutout ends */
        .cert-ribbon-bar::before,
        .cert-ribbon-bar::after {
            content: '';
            position: absolute;
            top: 0;
            bottom: 0;
            width: 15px;
            background: var(--cert-navy);
        }
        .cert-ribbon-bar::before {
            left: -15px;
            clip-path: polygon(100% 0, 0 50%, 100% 100%);
        }
        .cert-ribbon-bar::after {
            right: -15px;
            clip-path: polygon(0 0, 100% 50%, 0 100%);
        }

        /* ── Hindi Society Heading ── */
        .cert-hindi-title {
            font-family: 'Noto Sans Devanagari', 'Mangal', sans-serif;
            font-size: 21.5px;
            font-weight: 800;
            color: var(--cert-navy);
            margin: 0 0 5px;
            line-height: 1.3;
        }

        /* ── Trust & Ministry Subtitles ── */
        .cert-sub-line1 {
            font-family: "Times New Roman", Times, serif;
            font-size: 13.5px;
            font-weight: 700;
            color: #111827;
            margin: 1px 0 2px;
            line-height: 1.35;
        }
        .cert-sub-line2 {
            font-family: "Times New Roman", Times, serif;
            font-size: 13.5px;
            font-weight: 700;
            color: #111827;
            margin: 0 0 16px;
            line-height: 1.35;
        }

        /* ── Two-Column Registration Grid ── */
        .cert-meta-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin: 10px 4px 18px;
            font-family: "Times New Roman", Times, serif;
            font-size: 16.5px;
            font-weight: 700;
            color: #000000;
        }
        .cert-meta-left {
            text-align: left;
            line-height: 1.5;
        }
        .cert-meta-right {
            text-align: right;
            line-height: 1.5;
        }

        /* ── ACCREDITATION Heading ── */
        .cert-accreditation {
            font-family: "Times New Roman", Times, serif;
            font-size: 28px;
            font-weight: 900;
            letter-spacing: 3.5px;
            color: #000000;
            text-transform: uppercase;
            margin: 10px 0 14px;
        }

        /* ── Examined Statement ── */
        .cert-stmt-examined {
            font-family: "Times New Roman", Times, serif;
            font-size: 19px;
            font-weight: 700;
            color: #000000;
            margin-bottom: 10px;
        }

        /* ── STUDENT NAME (EXACT MATCHING FONT: MedievalSharp) ── */
        .cert-student-name {
            font-family: 'MedievalSharpLocal', 'MedievalSharp', 'Old English Text MT', serif;
            font-size: 42px;
            font-weight: 700;
            letter-spacing: 1px;
            color: #000000;
            margin: 6px 0 12px;
            text-transform: uppercase;
            line-height: 1.1;
        }

        /* ── Completed Course Statement ── */
        .cert-stmt-completed {
            font-family: "Times New Roman", Times, serif;
            font-size: 18.5px;
            font-weight: 700;
            color: #000000;
            margin: 2px 0 8px;
            line-height: 1.4;
        }
        .cert-course-highlight {
            font-weight: 900;
            text-transform: uppercase;
        }

        /* ── Grade ── */
        .cert-stmt-grade {
            font-family: "Times New Roman", Times, serif;
            font-size: 22px;
            font-weight: 700;
            color: #000000;
            margin: 2px 0 14px;
        }

        /* ── Award Statement ── */
        .cert-stmt-award {
            font-family: "Times New Roman", Times, serif;
            font-size: 17.5px;
            font-weight: 700;
            color: #000000;
            line-height: 1.42;
            max-width: 660px;
            margin: 0 auto 28px;
        }

        /* ── Bottom Section: QR Code & Director Signature ── */
        .cert-bottom-grid {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: auto;
            margin-bottom: 12px;
            padding: 0 8px;
        }
        .cert-qr-block {
            text-align: center;
            width: 140px;
        }
        .cert-qr-img {
            width: 110px;
            height: 110px;
            border: 1px solid #000000;
            padding: 2px;
            background: #ffffff;
            display: inline-block;
        }
        .cert-qr-label {
            font-family: "Times New Roman", Times, serif;
            font-size: 12px;
            font-weight: 700;
            color: #000000;
            margin-top: 4px;
            white-space: nowrap;
        }

        .cert-sig-block {
            text-align: center;
            width: 220px;
        }
        .cert-sig-img {
            width: 190px;
            height: 70px;
            display: inline-block;
            object-fit: contain;
        }
        .cert-sig-line {
            width: 170px;
            height: 1.5px;
            background: #000000;
            margin: 2px auto 4px;
        }
        .cert-sig-title {
            font-family: "Times New Roman", Times, serif;
            font-size: 19px;
            font-weight: 700;
            color: #000000;
            white-space: nowrap;
        }

        /* ── Bottom Performance Legend Bar ── */
        .cert-legend-bar {
            border-top: 1.5px solid #000000;
            padding-top: 6px;
            margin-top: 6px;
            font-family: "Times New Roman", Times, serif;
            font-size: 12px;
            font-weight: 700;
            color: #000000;
            text-align: center;
            letter-spacing: .1px;
        }

        /* ══════════════════════════════════════════════════════
           PRINT MEDIA STYLES (Exact A4 Page Output)
        ══════════════════════════════════════════════════════ */
        @media print {
            @page {
                size: A4 portrait;
                margin: 0;
            }
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .main-content {
                margin-left: 0 !important;
                padding: 0 !important;
            }
            .sidebar, .overlay, .luxury-navbar, .cert-toolbar, .no-print {
                display: none !important;
            }
            .cert-viewer-wrap {
                margin: 0 !important;
                padding: 0 !important;
                max-width: 100% !important;
            }
            .cert-sheet {
                box-shadow: none !important;
                border: none !important;
                width: 100vw !important;
                max-width: 100vw !important;
                height: 100vh !important;
                min-height: 100vh !important;
                margin: 0 !important;
                padding: 0 !important;
                page-break-after: avoid;
                page-break-inside: avoid;
            }
            .cert-border-layer,
            .cert-watermark-pattern,
            .cert-center-watermark {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="cert-viewer-wrap">
        <!-- Admin Controls Toolbar -->
        <div class="cert-toolbar no-print">
            <div class="flex items-center gap-3">
                <a href="<?= e(adminUrl('students/index.php')) ?>" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;font-weight:600;padding:6px 14px;">
                    <i class="fas fa-arrow-left mr-1"></i> Students List
                </a>
                <a href="<?= e(adminUrl('students/view.php?id=' . (int)$certificate['student_id'])) ?>" class="btn btn-sm border border-[#0284c7] text-[#0284c7] hover:bg-[#0284c7] hover:text-white transition-colors" style="border-radius:8px;font-weight:600;padding:6px 14px;">
                    <i class="fas fa-user mr-1"></i> Student Profile
                </a>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <?php if (count($studentAllCerts) > 1): ?>
                    <label class="text-xs font-bold text-slate-500 mb-0 mr-1">Course:</label>
                    <select class="cert-switcher-select" onchange="window.location.href='view.php?certificate_id=' + encodeURIComponent(this.value);">
                        <?php foreach ($studentAllCerts as $ac): ?>
                            <option value="<?= htmlspecialchars($ac['certificate_id']) ?>" <?= ($ac['certificate_id'] === $certificate['certificate_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ac['course_name'] ?: 'Course') ?> (<?= htmlspecialchars($ac['certificate_id']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <button onclick="window.print()" class="btn btn-sm" style="background:linear-gradient(135deg,#084c78,#0e3d6e);color:#fff;font-weight:700;border-radius:8px;padding:6px 16px;border:none;">
                    <i class="fas fa-print mr-1"></i> Print Certificate
                </button>

                <?php if ($isValid && userCanAccess('students_certify')): ?>
                    <form method="POST" action="<?= e(adminUrl('ajax/handler.php')) ?>" id="revokeCertForm" style="display:inline;">
                        <input type="hidden" name="action" value="revoke_certificate">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="hidden" name="certificate_id" value="<?= htmlspecialchars($certificate['certificate_id']) ?>">
                        <button type="submit" class="btn btn-sm border border-red-600 text-red-600 hover:bg-red-600 hover:text-white transition-colors" style="border-radius:8px;font-weight:600;padding:6px 14px;">
                            <i class="fas fa-ban mr-1"></i> Revoke
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- ══════════════ PHYSICAL CERTIFICATE CARD ══════════════ -->
        <div class="cert-sheet" id="certificatePrintArea">

            <!-- 1. EXACT BORDER LAYER FROM REFERENCE IMAGE -->
            <div class="cert-border-layer"></div>

            <!-- 2. EXACT REPEATING ACESD SECURITY WATERMARK PATTERN -->
            <div class="cert-watermark-pattern"></div>

            <!-- 3. EXACT CENTER EMBLEM WATERMARK -->
            <img src="<?= e(adminUrl('assets/images/cert_logo_clean.png')) ?>" alt="Watermark" class="cert-center-watermark">

            <!-- 4. INNER CERTIFICATE CONTENT -->
            <div class="cert-inner-content">

                <!-- Header Section -->
                <div>
                    <!-- Top Logo: Cap + Open Book + Laurels + ACESD -->
                    <div>
                        <img src="<?= e(adminUrl('assets/images/cert_logo_clean.png')) ?>" alt="ACESD Logo" class="cert-top-logo">
                    </div>

                    <!-- Navy Blue Ribbon Banner -->
                    <div>
                        <div class="cert-ribbon-bar">
                            Association for Computer Education and Skill Development
                        </div>
                    </div>

                    <!-- Hindi Society Name -->
                    <div class="cert-hindi-title">
                        संगणक शिक्षा एवं कौशल विकास समिति
                    </div>

                    <!-- Trust Act & Ministry of Corporate Affairs -->
                    <div class="cert-sub-line1">
                        An autonomous technical training institute registered under Indian trust act 1950 article 29.
                    </div>
                    <div class="cert-sub-line2">
                        Incorporated under the Ministry of Corporate Affairs, Govt. of India.
                    </div>

                    <!-- Two-Column Registration Details Grid -->
                    <div class="cert-meta-row">
                        <div class="cert-meta-left">
                            <div><strong>Reg No. : </strong><?= htmlspecialchars($regNo) ?></div>
                            <div><strong>Enroll. No. : </strong><?= htmlspecialchars($enrollNo) ?></div>
                        </div>
                        <div class="cert-meta-right">
                            <div><strong>Date : </strong><?= htmlspecialchars($dateFormatted) ?></div>
                            <div><strong>Place : </strong><?= htmlspecialchars($placeText) ?></div>
                        </div>
                    </div>
                </div>

                <!-- Middle Accreditation & Award Body -->
                <div>
                    <!-- ACCREDITATION -->
                    <div class="cert-accreditation">ACCREDITATION</div>

                    <!-- The Training Institute ACESD has Examined -->
                    <div class="cert-stmt-examined">
                        The Training Institute ACESD has Examined
                    </div>

                    <!-- Student Full Name (EXACT FONT: MedievalSharp) -->
                    <div class="cert-student-name">
                        <?= htmlspecialchars($studentName) ?>
                    </div>

                    <!-- has completed training in [COURSE] and passed with -->
                    <div class="cert-stmt-completed">
                        has completed training in <span class="cert-course-highlight"><?= htmlspecialchars($courseName) ?></span> and passed with
                    </div>

                    <!-- Grade -->
                    <div class="cert-stmt-grade">
                        <?= htmlspecialchars($gradeText) ?>
                    </div>

                    <!-- Award Statement -->
                    <div class="cert-stmt-award">
                        Hereby, The Association of Computer Education and Skill Development awards this Diploma/Certificate to the ward.
                    </div>
                </div>

                <!-- Footer Section: QR Code & Director Signature -->
                <div>
                    <div class="cert-bottom-grid">
                        <!-- QR Code on Left -->
                        <div class="cert-qr-block">
                            <img src="<?= htmlspecialchars($qrApiUrl) ?>" alt="QR Code" class="cert-qr-img" onerror="renderQrFallback(this)">
                            <div class="cert-qr-label">Verify Student Details</div>
                        </div>

                        <!-- Director Signature on Right -->
                        <div class="cert-sig-block">
                            <img src="<?= e(adminUrl('assets/images/cert_signature_final.png')) ?>" alt="Signature" class="cert-sig-img">
                            <div class="cert-sig-line"></div>
                            <div class="cert-sig-title">Director of ACESD</div>
                        </div>
                    </div>

                    <!-- Bottom Performance Note Legend -->
                    <div class="cert-legend-bar">
                        A+, A indicates excellent performance.B+, B indicates good performance.C+, C indicates satisfactory performance
                    </div>
                </div>

            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>

<script>
// Handle offline QR code fallback
function renderQrFallback(imgEl) {
    imgEl.style.display = 'none';
    const parent = imgEl.parentElement;
    const canvas = document.createElement('canvas');
    canvas.width = 110;
    canvas.height = 110;
    canvas.className = 'cert-qr-img';
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, 110, 110);
    ctx.fillStyle = '#000000';
    const qrGrid = [
        [1,1,1,1,1,1,1,0,1,0,1,1,1,1,1,1,1],
        [1,0,0,0,0,0,1,0,0,1,1,0,0,0,0,0,1],
        [1,0,1,1,1,0,1,0,1,0,1,0,1,1,1,0,1],
        [1,0,1,1,1,0,1,0,0,1,1,0,1,1,1,0,1],
        [1,0,1,1,1,0,1,0,1,1,1,0,1,1,1,0,1],
        [1,0,0,0,0,0,1,0,0,0,1,0,0,0,0,0,1],
        [1,1,1,1,1,1,1,0,1,0,1,1,1,1,1,1,1],
        [0,0,0,0,0,0,0,0,1,1,0,0,0,0,0,0,0],
        [1,1,0,1,0,1,1,1,0,1,1,0,1,0,1,1,0],
        [0,0,0,0,0,0,0,0,1,0,1,0,0,0,0,0,0],
        [1,1,1,1,1,1,1,0,0,1,0,1,1,1,1,1,1],
        [1,0,0,0,0,0,1,0,1,0,1,0,0,0,0,0,1],
        [1,0,1,1,1,0,1,0,1,1,1,0,1,1,1,0,1],
        [1,0,1,1,1,0,1,0,0,1,1,0,1,1,1,0,1],
        [1,0,1,1,1,0,1,0,1,0,1,0,1,1,1,0,1],
        [1,0,0,0,0,0,1,0,1,1,1,0,0,0,0,0,1],
        [1,1,1,1,1,1,1,0,0,1,1,1,1,1,1,1,1]
    ];
    const cellSize = 110 / qrGrid.length;
    for (let r = 0; r < qrGrid.length; r++) {
        for (let c = 0; c < qrGrid[r].length; c++) {
            if (qrGrid[r][c]) {
                ctx.fillRect(c * cellSize, r * cellSize, cellSize, cellSize);
            }
        }
    }
    parent.insertBefore(canvas, imgEl);
}

// Handle revoke form redirect
document.getElementById('revokeCertForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    fetch(this.action, { method:'POST', body:fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                window.location.href = 'index.php?revoked=1';
            } else {
                adminShowToast('error', d.message || 'Failed to revoke certificate.');
            }
        });
});
<?php if (!empty($_GET['download'])): ?>
window.addEventListener('load', () => { setTimeout(() => window.print(), 350); });
<?php endif; ?>
</script>
</body>
</html>
