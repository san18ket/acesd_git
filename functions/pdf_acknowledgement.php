<?php
declare(strict_types=1);

/**
 * Pure-PHP, zero-dependency, cPanel-compatible Official A4 Portrait PDF Generator
 * for ACESD Application Acknowledgements.
 *
 * - Embeds actual ACESD JPEG logo via /DCTDecode (converts PNG/WebP in-memory via GD if needed).
 * - Uses standard PDF Type1 fonts (Helvetica / Helvetica-Bold / Courier-Bold) — zero external font files.
 * - Uses exact institutional layout matching application-acknowledgement.php?print=1.
 * - Always renders a clean white A4 portrait document (210 x 297 mm) regardless of website dark mode.
 */

if (!function_exists('pdfAckCleanText')) {
    function pdfAckCleanText(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(
            ['—', '–', '•', '‘', '’', '“', '”', '₹', "\r\n", "\r", "\n", "\t"],
            ['-', '-', '-', "'", "'", '"', '"', 'Rs. ', ' ', ' ', ' ', ' '],
            $text
        );
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', trim($text));
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '', trim($text)) ?? '';
        }
        return $converted;
    }

    function pdfAckEscape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], pdfAckCleanText($text));
    }

    function pdfAckWrapLines(string $text, int $maxChars): array
    {
        $clean = pdfAckCleanText($text);
        if ($clean === '') {
            return [];
        }
        return explode("\n", wordwrap($clean, max(10, $maxChars), "\n", true));
    }

    function pdfAckHexToRgb(string $hex): array
    {
        $h = ltrim(trim($hex), '#');
        if (strlen($h) !== 6) {
            return [0.0431, 0.1216, 0.2275];
        }
        return [
            round(hexdec(substr($h, 0, 2)) / 255, 4),
            round(hexdec(substr($h, 2, 2)) / 255, 4),
            round(hexdec(substr($h, 4, 2)) / 255, 4),
        ];
    }

    function pdfAckFill(string $hex): string
    {
        [$r, $g, $b] = pdfAckHexToRgb($hex);
        return "{$r} {$g} {$b} rg\n";
    }

    function pdfAckStroke(string $hex): string
    {
        [$r, $g, $b] = pdfAckHexToRgb($hex);
        return "{$r} {$g} {$b} RG\n";
    }

    function pdfAckRect(float $x, float $y, float $w, float $h, ?string $fill = null, ?string $stroke = null, float $lw = 0.6): string
    {
        $out = '';
        if ($fill !== null) {
            $out .= pdfAckFill($fill);
        }
        if ($stroke !== null) {
            $out .= sprintf("%.2F w\n", $lw) . pdfAckStroke($stroke);
        }
        $op = ($fill !== null && $stroke !== null) ? 'B' : ($fill !== null ? 'f' : 'S');
        return $out . sprintf("%.2F %.2F %.2F %.2F re %s\n", $x, $y, $w, $h, $op);
    }

    function pdfAckLine(float $x1, float $y1, float $x2, float $y2, string $color = '#cbd5e1', float $lw = 0.6): string
    {
        return sprintf("%.2F w\n", $lw)
            . pdfAckStroke($color)
            . sprintf("%.2F %.2F m %.2F %.2F l S\n", $x1, $y1, $x2, $y2);
    }

    function pdfAckText(float $x, float $y, string $text, string $font = 'F1', float $size = 10.0, string $color = '#0f172a'): string
    {
        $esc = pdfAckEscape($text);
        return "BT\n/{$font} " . sprintf('%.2F', $size) . " Tf\n"
            . pdfAckFill($color)
            . sprintf("1 0 0 1 %.2F %.2F Tm\n", $x, $y)
            . "({$esc}) Tj\nET\n";
    }

    /**
     * Loads a local image (JPEG natively, or PNG/WebP converted to JPEG via GD with white background)
     * strictly from verified local filesystem paths (never remote URLs).
     */
    function pdfAckLoadLogo(string $path): ?array
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $info = @getimagesize($path);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return null;
        }
        $type = (int)($info[2] ?? 0);
        if ($type === IMAGETYPE_JPEG) {
            $data = @file_get_contents($path);
            if ($data === false || $data === '') {
                return null;
            }
            $channels = (int)($info['channels'] ?? 3);
            $bits = (int)($info['bits'] ?? 8);
            return [
                'w'          => (int)$info[0],
                'h'          => (int)$info[1],
                'bits'       => $bits > 0 ? $bits : 8,
                'colorspace' => $channels === 1 ? '/DeviceGray' : ($channels === 4 ? '/DeviceCMYK' : '/DeviceRGB'),
                'data'       => $data,
            ];
        }

        // Convert PNG/WebP/GIF company logo cleanly to RGB JPEG on white background using GD
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
            return null;
        }
        $src = match ($type) {
            IMAGETYPE_PNG  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            IMAGETYPE_GIF  => function_exists('imagecreatefromgif') ? @imagecreatefromgif($path) : false,
            default        => false,
        };
        if (!$src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $src, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($canvas, null, 92);
        $jpegBytes = (string)ob_get_clean();
        imagedestroy($src);
        imagedestroy($canvas);

        if ($jpegBytes === '') {
            return null;
        }
        return [
            'w'          => $w,
            'h'          => $h,
            'bits'       => 8,
            'colorspace' => '/DeviceRGB',
            'data'       => $jpegBytes,
        ];
    }

    /**
     * Generates the official ACESD A4 Portrait Application Acknowledgement PDF.
     * Supports multi-page overflow gracefully if unusually long content is submitted.
     *
     * @param array<string,mixed> $ack
     * @param array<string,mixed> $meta Keys: site_name, logo_path, tracking_url, contact_email, contact_phone, contact_address
     */
    function buildApplicationAcknowledgementPdf(array $ack, array $meta = []): string
    {
        $pageW    = 595.28; // A4 portrait: 210 mm
        $pageH    = 841.89; // A4 portrait: 297 mm
        $marginL  = 40.0;   // ~14.1 mm
        $marginR  = 40.0;   // ~14.1 mm
        $contentW = $pageW - $marginL - $marginR; // 515.28 pt
        $bottomSafeY = 92.0; // reserves space for official footer

        $siteName       = trim((string)($meta['site_name'] ?? 'ACESD'));
        $trackingUrl    = trim((string)($meta['tracking_url'] ?? 'https://acesd.in/track-application.php'));
        $contactEmail   = trim((string)($meta['contact_email'] ?? ''));
        $contactPhone   = trim((string)($meta['contact_phone'] ?? ''));
        $contactAddress = trim((string)($meta['contact_address'] ?? ''));
        $logoImg        = pdfAckLoadLogo(trim((string)($meta['logo_path'] ?? '')));

        $refNo       = trim((string)($ack['reference_no'] ?? ''));
        $appType     = (string)($ack['app_type'] ?? 'student');
        $isInstitute = ($appType === 'institute');
        $typeLabel   = trim((string)($ack['type_label'] ?? ($isInstitute ? 'Institute Partner Application' : 'Student Registration Application')));
        $applicant   = trim((string)($ack['applicant_name'] ?? ''));
        $institute   = trim((string)($ack['institute_name'] ?? ''));
        $course      = trim((string)($ack['course_title'] ?? ''));
        $submittedTo = trim((string)($ack['submitted_to'] ?? ''));
        $submittedAt = trim((string)($ack['submitted_at'] ?? date('d M Y, h:i A')));
        $statusText  = trim((string)($ack['status_text'] ?? 'Pending Review'));

        $pages = [];
        $stream = '';
        $newPage = static function () use (&$stream, &$pages, $pageW, $pageH): void {
            if ($stream !== '') {
                $pages[] = $stream;
            }
            $stream = '';
            // Crisp white A4 page background + slim navy top accent rule
            $stream .= pdfAckRect(0, 0, $pageW, $pageH, '#ffffff');
            $stream .= pdfAckRect(0, $pageH - 7, $pageW, 7, '#0B1F3A');
            $stream .= pdfAckRect(0, $pageH - 9.5, $pageW, 2.5, '#1C5973');
        };
        $drawFooter = static function () use (&$stream, $pageW, $marginL, $marginR, $siteName, $contactEmail, $contactPhone): void {
            $fy = 64.0;
            $stream .= pdfAckLine($marginL, $fy + 16, $pageW - $marginR, $fy + 16, '#0B1F3A', 1.0);
            $disclaimer = 'This is an application acknowledgement, not a certificate or proof of admission.';
            $discW = strlen($disclaimer) * 4.28;
            $stream .= pdfAckText(max($marginL, ($pageW - $discW) / 2), $fy, $disclaimer, 'F2', 8.8, '#0B1F3A');

            $subParts = ['System-generated acknowledgement - ' . pdfAckCleanText($siteName)];
            if ($contactEmail !== '') {
                $subParts[] = $contactEmail;
            }
            if ($contactPhone !== '') {
                $subParts[] = $contactPhone;
            }
            $subLine = implode('  |  ', $subParts);
            $subW = strlen($subLine) * 3.65;
            $stream .= pdfAckText(max($marginL, ($pageW - $subW) / 2), $fy - 14, $subLine, 'F1', 7.6, '#64748b');
        };

        $newPage();

        // ── 1. Official Header (Logo + Company Name + Reference No.) ─────────
        $y = $pageH - 36.0;
        $brandX = $marginL;
        if ($logoImg !== null) {
            $maxDim = 48.0;
            $ratio = $logoImg['w'] / max(1, $logoImg['h']);
            if ($ratio >= 1) {
                $drawW = $maxDim;
                $drawH = $maxDim / $ratio;
            } else {
                $drawH = $maxDim;
                $drawW = $maxDim * $ratio;
            }
            $imgY = $y - $drawH - 2;
            $stream .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q\n", $drawW, $drawH, $marginL, $imgY);
            $brandX = $marginL + $drawW + 12.0;
        }

        $brandLines = array_slice(pdfAckWrapLines($siteName, 34), 0, 2);
        $by = $metaLinePartsEmpty = (empty($contactEmail) && empty($contactPhone) && empty($contactAddress)) ? ($y - 29.0) : ($y - 16.0);
        foreach ($brandLines as $bl) {
            $stream .= pdfAckText($brandX, $by, $bl, 'F2', 16.5, '#0B1F3A');
            $by -= 17.5;
        }
        $metaLineParts = [];
        if ($contactEmail !== '') {
            $metaLineParts[] = $contactEmail;
        }
        if ($contactPhone !== '') {
            $metaLineParts[] = $contactPhone;
        }
        if (!empty($metaLineParts)) {
            $stream .= pdfAckText($brandX, $by, implode('  |  ', $metaLineParts), 'F1', 8.2, '#475569');
            $by -= 11.5;
        }
        if ($contactAddress !== '') {
            $addrShort = array_slice(pdfAckWrapLines($contactAddress, 46), 0, 1);
            if (!empty($addrShort)) {
                $stream .= pdfAckText($brandX, $by, $addrShort[0], 'F1', 8.0, '#64748b');
            }
        }

        // Right-aligned Reference Number block (strictly flush right)
        $refLabel = 'REFERENCE NUMBER';
        $refDisplay = $refNo !== '' ? $refNo : '-';
        $rightX = $pageW - $marginR;
        $stream .= pdfAckText($rightX - (strlen($refLabel) * 4.45), $y - 16, $refLabel, 'F2', 7.4, '#64748b');
        $stream .= pdfAckText($rightX - (strlen($refDisplay) * 7.1), $y - 33, $refDisplay, 'F4', 11.8, '#0B1F3A');

        // Navy header rule
        $y = min($y - 58.0, $by - 12.0);
        $stream .= pdfAckLine($marginL, $y, $pageW - $marginR, $y, '#0B1F3A', 1.6);

        // ── 2. Document Title & Subtitle ─────────────────────────────────────
        $y -= 28.0;
        $stream .= pdfAckText($marginL, $y, 'Application Acknowledgement', 'F2', 17.5, '#0B1F3A');
        $y -= 16.0;
        $stream .= pdfAckText($marginL, $y, $typeLabel, 'F1', 10.5, '#1C5973');

        // ── 3. Compact Status Banner (Flat institutional strip) ──────────────
        $y -= 22.0;
        $bannerH = 38.0;
        $stream .= pdfAckRect($marginL, $y - $bannerH, $contentW, $bannerH, '#fffbeb', '#fde68a', 0.7);
        $stream .= pdfAckRect($marginL, $y - $bannerH, 3.5, $bannerH, '#d97706');
        $stream .= pdfAckText($marginL + 13, $y - 15.5, 'Application Received Successfully - ' . $statusText, 'F2', 10.2, '#78350f');
        $stream .= pdfAckText($marginL + 13, $y - 29.0, 'Historical status at the time of submission. This does not confirm approval or admission.', 'F1', 8.2, '#92400e');
        $y -= ($bannerH + 24.0);

        // ── 4. Application Details Label-Value Table ─────────────────────────
        $stream .= pdfAckText($marginL, $y, 'APPLICATION DETAILS', 'F2', 10.0, '#0B1F3A');
        $y -= 6.0;
        $stream .= pdfAckLine($marginL, $y, $pageW - $marginR, $y, '#0B1F3A', 1.0);

        $tableRows = [];
        if ($isInstitute) {
            $tableRows[] = ['Application Reference Number', $refDisplay, true];
            if ($applicant !== '') {
                $tableRows[] = ['Owner Name', $applicant, false];
            }
            if ($institute !== '') {
                $tableRows[] = ['Institute Name', $institute, false];
            }
            $tableRows[] = ['Application Type', $typeLabel, false];
            if ($submittedTo !== '') {
                $tableRows[] = ['Submitted To', $submittedTo, false];
            }
            $tableRows[] = ['Submission Date and Time', $submittedAt, false];
            $tableRows[] = ['Application Status at Submission', $statusText, false];
        } else {
            $tableRows[] = ['Application Reference Number', $refDisplay, true];
            if ($applicant !== '') {
                $tableRows[] = ['Applicant Name', $applicant, false];
            }
            $tableRows[] = ['Application Type', $typeLabel, false];
            if ($course !== '') {
                $tableRows[] = ['Selected Course(s)', $course, false];
            }
            if ($submittedTo !== '') {
                $tableRows[] = ['Submitted To', $submittedTo, false];
            }
            $tableRows[] = ['Submission Date and Time', $submittedAt, false];
            $tableRows[] = ['Application Status at Submission', $statusText, false];
        }

        $labelColW = 190.0;
        $valX = $marginL + $labelColW + 14.0;
        $maxValChars = 48;

        foreach ($tableRows as [$lbl, $val, $isMono]) {
            $lines = pdfAckWrapLines($val, $maxValChars);
            if (empty($lines)) {
                $lines = ['-'];
            }
            $rowH = max(25.0, 12.0 + (count($lines) * 13.5));

            if (($y - $rowH) < $bottomSafeY) {
                $drawFooter();
                $newPage();
                $y = $pageH - 46.0;
            }

            $stream .= pdfAckRect($marginL, $y - $rowH, $labelColW, $rowH, '#f8fafc');
            $stream .= pdfAckText($marginL + 10, $y - 16.5, $lbl, 'F2', 9.0, '#475569');

            $vy = $y - 16.5;
            foreach ($lines as $vl) {
                $stream .= pdfAckText($valX, $vy, $vl, $isMono ? 'F4' : 'F2', 9.6, '#0B1F3A');
                $vy -= 13.5;
            }
            $y -= $rowH;
            $stream .= pdfAckLine($marginL, $y, $pageW - $marginR, $y, '#e2e8f0', 0.6);
        }

        // ── 5. What Happens Next ─────────────────────────────────────────────
        $steps = $isInstitute
            ? [
                '1. Your institute partner application has been received for review.',
                '2. The ACESD authorization team will verify your submitted institute details.',
                '3. Submitting this form does not automatically approve an institute or issue a Centre Code.',
                '4. Use your Application Reference Number to track your application status anytime.',
            ]
            : [
                '1. Your application has been received for review.',
                '2. The concerned ACESD administrator or authorized institute will review your application.',
                '3. Your Student Registration Number will be assigned after successful approval.',
                '4. Use your Application Reference Number to track your application status.',
            ];

        $neededNext = 40.0 + (count($steps) * 17.5);
        if (($y - $neededNext) < $bottomSafeY) {
            $drawFooter();
            $newPage();
            $y = $pageH - 46.0;
        } else {
            $y -= 28.0;
        }

        $stream .= pdfAckText($marginL, $y, 'WHAT HAPPENS NEXT', 'F2', 10.0, '#0B1F3A');
        $y -= 6.0;
        $stream .= pdfAckLine($marginL, $y, $pageW - $marginR, $y, '#0B1F3A', 1.0);
        $y -= 18.0;

        foreach ($steps as $stLine) {
            $wrapped = pdfAckWrapLines($stLine, 98);
            foreach ($wrapped as $wl) {
                $stream .= pdfAckText($marginL + 4, $y, $wl, 'F1', 9.6, '#1e293b');
                $y -= 15.0;
            }
            $y -= 2.5;
        }

        // ── 6. Track Your Application ────────────────────────────────────────
        $trackBoxH = 66.0;
        if (($y - $trackBoxH - 28.0) < $bottomSafeY) {
            $drawFooter();
            $newPage();
            $y = $pageH - 46.0;
        } else {
            $y -= 20.0;
        }

        $stream .= pdfAckText($marginL, $y, 'TRACK YOUR APPLICATION', 'F2', 10.0, '#0B1F3A');
        $y -= 6.0;
        $stream .= pdfAckLine($marginL, $y, $pageW - $marginR, $y, '#0B1F3A', 1.0);
        $y -= 12.0;

        $stream .= pdfAckRect($marginL, $y - $trackBoxH, $contentW, $trackBoxH, '#f1f5f9', '#cbd5e1', 0.7);
        $stream .= pdfAckRect($marginL, $y - $trackBoxH, 3.5, $trackBoxH, '#0B1F3A');
        $stream .= pdfAckText($marginL + 14, $y - 19, 'Official Tracking URL:  ' . $trackingUrl, 'F2', 9.4, '#1C5973');
        $stream .= pdfAckText($marginL + 14, $y - 36, 'Application Reference Number:  ' . $refDisplay, 'F4', 9.6, '#0B1F3A');
        $stream .= pdfAckText($marginL + 14, $y - 52, 'Open the tracking page and enter your reference number manually to check live status.', 'F1', 8.8, '#475569');

        $drawFooter();
        $pages[] = $stream;

        // ── Assemble PDF 1.4 Objects ─────────────────────────────────────────
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[6] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
        $objects[7] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>';

        $xObjectRef = '';
        $nextObj = 8;
        if ($logoImg !== null) {
            $imgObjId = $nextObj++;
            $imgData  = $logoImg['data'];
            $imgLen   = strlen($imgData);
            $objects[$imgObjId] = "<< /Type /XObject /Subtype /Image /Width {$logoImg['w']} /Height {$logoImg['h']} /ColorSpace {$logoImg['colorspace']} /BitsPerComponent {$logoImg['bits']} /Filter /DCTDecode /Length {$imgLen} >>\nstream\n{$imgData}\nendstream";
            $xObjectRef = " /XObject << /Im1 {$imgObjId} 0 R >>";
        }

        $pageKids = [];
        foreach ($pages as $pgStream) {
            $contentObjId = $nextObj++;
            $compressed = function_exists('gzcompress') ? @gzcompress($pgStream, 6) : false;
            if ($compressed !== false) {
                $cLen = strlen($compressed);
                $objects[$contentObjId] = "<< /Filter /FlateDecode /Length {$cLen} >>\nstream\n{$compressed}\nendstream";
            } else {
                $cLen = strlen($pgStream);
                $objects[$contentObjId] = "<< /Length {$cLen} >>\nstream\n{$pgStream}\nendstream";
            }
            $pageObjId = $nextObj++;
            $objects[$pageObjId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageW} {$pageH}] /Resources << /Font << /F1 4 0 R /F2 5 0 R /F3 6 0 R /F4 7 0 R >>{$xObjectRef} >> /Contents {$contentObjId} 0 R >>";
            $pageKids[] = "{$pageObjId} 0 R";
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageKids) . '] /Count ' . count($pageKids) . ' >>';
        ksort($objects);
        $maxObjId = max(array_keys($objects));

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];
        for ($id = 1; $id <= $maxObjId; $id++) {
            if (!isset($objects[$id])) {
                continue;
            }
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$objects[$id]}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . ($maxObjId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $maxObjId; $id++) {
            $pdf .= isset($offsets[$id])
                ? sprintf("%010d 00000 n \n", $offsets[$id])
                : "0000000000 65535 f \n";
        }
        $pdf .= "trailer\n<< /Size " . ($maxObjId + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
