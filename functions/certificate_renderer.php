<?php
declare(strict_types=1);

/**
 * Single Authoritative Reusable ACESD Certificate Renderer
 * Preserves exact approved certificate (1).html SVG geometry, coordinates, margins, A4 portrait dimensions (210mm x 297mm),
 * isolated styling, dynamic placeholder resolution, local approved Cormorant Garamond Bold Italic typography
 * (plus legacy Almendra / MedievalSharp for historical snapshot compatibility), and local QR codes.
 */

function escapeCertificateSvgText(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function formatCertificateIssueDate(string $rawDate, string $format): string
{
    $rawDate = trim($rawDate);
    if ($rawDate === '') {
        return '';
    }
    $ts = strtotime($rawDate);
    if ($ts === false) {
        return $rawDate;
    }
    $allowed = getAllowedCertificateDateFormats();
    $fmt = array_key_exists($format, $allowed) ? $format : 'd F Y';
    return date($fmt, $ts);
}

function resolveCertificatePlaceholders(string $template, array $data, bool $escapeValues = true): string
{
    $map = [
        '{{student_name}}'    => (string)($data['student_name'] ?? ''),
        '{{registration_no}}' => (string)($data['registration_no'] ?? ''),
        '{{enrollment_no}}'   => (string)($data['enrollment_no'] ?? ''),
        '{{course_name}}'     => (string)($data['course_name'] ?? ''),
        '{{course_code}}'     => (string)($data['course_code'] ?? ''),
        '{{grade}}'           => (string)($data['grade'] ?? ''),
        '{{issue_date}}'      => (string)($data['issue_date_formatted'] ?? ($data['issue_date'] ?? '')),
        '{{place}}'           => (string)($data['place'] ?? ''),
        '{{certificate_id}}'  => (string)($data['certificate_id'] ?? ''),
        '{{institute_name}}'  => (string)($data['institute_name'] ?? ''),
    ];

    $result = strtr($template, $map);
    // Collapse double spaces cleanly if an optional placeholder (like grade) is empty
    $result = (string)preg_replace('/\s{2,}/u', ' ', trim($result));
    return $escapeValues ? escapeCertificateSvgText($result) : $result;
}

/**
 * Normalize dynamic student/course/certificate fields into standard renderer payload.
 */
function buildCertificateRenderData(array $source, array $tplSettings): array
{
    $dateFmt   = (string)($tplSettings['date_format'] ?? 'd F Y');
    $rawDate   = trim((string)($source['issue_date'] ?? date('Y-m-d')));
    $formatted = formatCertificateIssueDate($rawDate, $dateFmt);
    $place     = trim((string)($source['place'] ?? ''));
    if ($place === '') {
        $place = trim((string)($tplSettings['default_place'] ?? 'Nagpur, Maharashtra'));
    }

    $certId      = trim((string)($source['certificate_id'] ?? 'ACESD-CERT-SAMPLE'));
    $verifyToken = strtolower(trim((string)($source['verification_token'] ?? '')));
    $verifyUrl   = '';
    if ($verifyToken !== '' && function_exists('isValidVerificationTokenFormat') && isValidVerificationTokenFormat($verifyToken)) {
        $verifyUrl = buildCertificateVerificationUrl($verifyToken, true);
    } else {
        $candidateUrl = trim((string)($source['verification_url'] ?? ''));
        if ($candidateUrl !== '' && preg_match('#/verify/c/([a-f0-9]{64})$#', $candidateUrl, $vm)) {
            $verifyUrl = buildCertificateVerificationUrl($vm[1], true);
        } else {
            $verifyUrl = function_exists('qrVerificationFullUrl')
                ? qrVerificationFullUrl('verify-certificate.php')
                : appFullUrl('verify-certificate.php');
        }
    }

    return [
        'certificate_id'       => $certId,
        'verification_token'   => $verifyToken,
        'student_name'         => trim((string)($source['student_name'] ?? $source['full_name'] ?? '')),
        'registration_no'      => trim((string)($source['registration_no'] ?? '')),
        'enrollment_no'        => trim((string)($source['enrollment_no'] ?? '')),
        'course_name'          => trim((string)($source['course_name'] ?? '')),
        'course_code'          => trim((string)($source['course_code'] ?? '')),
        'grade'                => trim((string)($source['grade'] ?? '')),
        'issue_date'           => $rawDate,
        'issue_date_formatted' => $formatted,
        'place'                => $place,
        'institute_name'       => trim((string)($source['institute_name'] ?? $source['centre_name'] ?? 'ACESD')),
        'verification_url'     => $verifyUrl,
    ];
}

/**
 * Build isolated CSS for the certificate sheet + local @font-face (zero external CDN dependencies).
 */
function getCertificateRendererCss(bool $forPrintPage = false, bool $embedFontBase64 = false, string $artworkHtml = ''): string
{
    $needCormorant = ($artworkHtml === '') || str_contains($artworkHtml, 'ACESDCormorantGaramond');
    $needMedieval  = ($artworkHtml === '') || str_contains($artworkHtml, 'ACESDMedievalSharp');
    $needAlmendra  = ($artworkHtml === '') || str_contains($artworkHtml, 'ACESDAlmendra');

    $fontFaces = [];

    if ($needCormorant) {
        $cgSrc = "url('" . htmlspecialchars(appUrl('assets/fonts/CormorantGaramond-BoldItalic.ttf'), ENT_QUOTES, 'UTF-8') . "') format('truetype')";
        if ($embedFontBase64) {
            $cgDisk = ASSETS_PATH . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'CormorantGaramond-BoldItalic.ttf';
            if (is_file($cgDisk)) {
                $bin = @file_get_contents($cgDisk);
                if ($bin !== false) {
                    $cgSrc = "url('data:font/ttf;base64," . base64_encode($bin) . "') format('truetype')";
                }
            }
        }
        $fontFaces[] = "@font-face {\n    font-family: 'ACESDCormorantGaramond';\n    src: {$cgSrc};\n    font-weight: 700;\n    font-style: italic;\n    font-display: block;\n}";
    }

    if ($needAlmendra) {
        $almSrc = "url('" . htmlspecialchars(appUrl('assets/fonts/Almendra-BoldItalic.ttf'), ENT_QUOTES, 'UTF-8') . "') format('truetype')";
        if ($embedFontBase64) {
            $almDisk = ASSETS_PATH . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'Almendra-BoldItalic.ttf';
            if (is_file($almDisk)) {
                $bin = @file_get_contents($almDisk);
                if ($bin !== false) {
                    $almSrc = "url('data:font/ttf;base64," . base64_encode($bin) . "') format('truetype')";
                }
            }
        }
        $fontFaces[] = "@font-face {\n    font-family: 'ACESDAlmendra';\n    src: {$almSrc};\n    font-weight: 700;\n    font-style: italic;\n    font-display: block;\n}";
    }

    if ($needMedieval) {
        $medSrc = "url('" . htmlspecialchars(appUrl('assets/fonts/MedievalSharp.ttf'), ENT_QUOTES, 'UTF-8') . "') format('truetype')";
        if ($embedFontBase64) {
            $medDisk = ASSETS_PATH . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'MedievalSharp.ttf';
            if (is_file($medDisk)) {
                $bin = @file_get_contents($medDisk);
                if ($bin !== false) {
                    $medSrc = "url('data:font/ttf;base64," . base64_encode($bin) . "') format('truetype')";
                }
            }
        }
        $fontFaces[] = "@font-face {\n    font-family: 'ACESDMedievalSharp';\n    src: {$medSrc};\n    font-weight: 400 900;\n    font-style: normal;\n    font-display: block;\n}";
    }

    $fontFaceCss = implode("\n", $fontFaces);

    $css = "
{$fontFaceCss}
@page {
    size: A4 portrait;
    margin: 0;
}
.acesd-cert-stage {
    margin: 0;
    padding: 0;
    display: flex;
    justify-content: center;
    align-items: flex-start;
    width: 100%;
    max-width: 100%;
    font-family: 'Times New Roman', Georgia, serif;
}
.acesd-cert-sheet {
    position: relative;
    width: min(210mm, 100%);
    max-width: 100%;
    aspect-ratio: 210 / 297;
    background: #ffffff;
    box-shadow: 0 3px 18px rgba(0, 0, 0, 0.14);
    flex-shrink: 1;
    line-height: normal;
    text-align: initial;
}
.acesd-cert-sheet *, .acesd-cert-sheet *::before, .acesd-cert-sheet *::after {
    box-sizing: border-box;
}
.acesd-cert-svg {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    display: block;
}
";

    if ($forPrintPage) {
        $css .= "
@media print {
    html, body {
        width: 210mm !important;
        height: 297mm !important;
        min-width: 210mm !important;
        min-height: 297mm !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #ffffff !important;
        display: block !important;
        overflow: hidden !important;
    }
    .acesd-cert-stage {
        display: block !important;
        width: 210mm !important;
        height: 297mm !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .acesd-cert-sheet {
        position: relative !important;
        display: block !important;
        width: 210mm !important;
        height: 297mm !important;
        min-width: 210mm !important;
        min-height: 297mm !important;
        max-width: none !important;
        max-height: none !important;
        aspect-ratio: auto !important;
        flex: none !important;
        margin: 0 !important;
        padding: 0 !important;
        box-shadow: none !important;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
        break-after: avoid !important;
        page-break-after: avoid !important;
        print-color-adjust: exact !important;
        -webkit-print-color-adjust: exact !important;
    }
    .acesd-cert-svg {
        position: absolute !important;
        top: 0 !important;
        left: 0 !important;
        width: 210mm !important;
        height: 297mm !important;
        display: block !important;
    }
}
";
    }

    return $css;
}

/**
 * Render exact canonical certificate artwork SVG wrapped in `.acesd-cert-sheet`.
 * All coordinates, dimensions, colors, and typography are sourced directly from the
 * approved v2 template settings (or v1 settings ONLY for locked historical v1 snapshots).
 */
function renderCertificateArtworkHtml(array $tplSettings, array $certData, array $options = []): string
{
    $s = mergeCertificateTemplateSettingsWithBase($tplSettings, (string)($tplSettings['base_design'] ?? ''));
    $isV1Layout = ((int)($s['layout_version'] ?? 2) === 1);
    $defaults = $isV1Layout ? getCertificateTemplateV1Defaults() : getDefaultCertificateTemplateSettings();
    $d = buildCertificateRenderData($certData, $s);
    $uidSuffix = substr(md5((string)$d['certificate_id'] . '|' . microtime(true) . '|' . mt_rand()), 0, 8);
    $patternId = 'acesd-microtext-' . $uidSuffix;
    $grayFilterId = 'acesd-wm-gray-' . $uidSuffix;

    // Assets (base64 data URIs resolved from built-ins or private asset storage)
    $borderUri   = !empty($s['border_visible']) ? resolveCertificateAssetDataUri((string)$s['border_asset'], 'border') : '';
    $wmLogoUri   = !empty($s['logo_watermark_enabled']) ? resolveCertificateAssetDataUri((string)$s['logo_watermark_asset'], 'watermark_logo') : '';
    $headerUri   = !empty($s['header_logo_visible']) ? resolveCertificateAssetDataUri((string)$s['header_logo_asset'], 'header_logo') : '';
    $showSig     = array_key_exists('include_signature', $options) ? (bool)$options['include_signature'] : true;
    $sigUri      = ($showSig && !empty($s['signature_enabled']) && !empty($s['signature_asset']))
        ? resolveCertificateAssetDataUri((string)$s['signature_asset'], 'signature')
        : '';

    // Static / Placeholder-substituted texts
    $orgEngEsc   = resolveCertificatePlaceholders((string)$s['org_name_english'], $d);
    $orgHindiEsc = resolveCertificatePlaceholders((string)$s['org_name_hindi'], $d);
    $regL1Esc    = resolveCertificatePlaceholders((string)$s['org_reg_line_1'], $d);
    $regL2Esc    = resolveCertificatePlaceholders((string)$s['org_reg_line_2'], $d);

    $regNoFull   = trim((string)$s['label_reg_no'] . ' ' . $d['registration_no']);
    $enrNoFull   = trim((string)$s['label_enroll_no'] . ' ' . $d['enrollment_no']);
    $dateFull    = trim((string)$s['label_date'] . ' ' . $d['issue_date_formatted']);
    $placeFull   = trim((string)$s['label_place'] . ' ' . $d['place']);

    $accredEsc   = resolveCertificatePlaceholders((string)$s['accreditation_heading'], $d);
    $introEsc    = resolveCertificatePlaceholders((string)$s['intro_sentence'], $d);
    $stuNameRaw  = resolveCertificatePlaceholders((string)$s['student_name_tpl'], $d, false);
    $stuNameEsc  = escapeCertificateSvgText($stuNameRaw);

    $courseLineRaw = resolveCertificatePlaceholders((string)$s['course_completion_line'], $d, false);
    $gradeLineRaw  = resolveCertificatePlaceholders((string)$s['grade_line'], $d, false);
    if ($d['grade'] === '' && trim((string)$s['grade_line']) === '{{grade}} Grade.') {
        $gradeLineRaw = 'Grade.';
    }

    $award1Raw   = resolveCertificatePlaceholders((string)$s['award_wording_line_1'], $d, false);
    $award2Raw   = resolveCertificatePlaceholders((string)$s['award_wording_line_2'], $d, false);
    $qrLabelRaw  = resolveCertificatePlaceholders((string)$s['qr_label'], $d, false);
    $dirDesigEsc = resolveCertificatePlaceholders((string)$s['director_designation'], $d);
    $footerRaw   = resolveCertificatePlaceholders((string)$s['grading_footer_text'], $d, false);

    // Exact textLength preservation when matching original lengths (prevents visual drift vs certificate.html,
    // while avoiding ugly stretch if an admin customizes with very short text or overflows on very long text!)
    $useExactOrgStretch = (trim((string)$s['org_name_english']) === trim((string)$defaults['org_name_english']));
    $useExactIntroStretch = (trim((string)$s['intro_sentence']) === trim((string)$defaults['intro_sentence']));
    $useExactAward1Stretch = ($award1Raw === $defaults['award_wording_line_1']);
    $useExactAward2Stretch = ($award2Raw === $defaults['award_wording_line_2']);
    $useExactFooterStretch = ($footerRaw === $defaults['grading_footer_text']);
    $useExactQrLblStretch = ($qrLabelRaw === $defaults['qr_label']);

    // Compute safe student name font sizing + align X coordinate
    $stuAlign = (string)($s['student_name_align'] ?? 'middle');
    $stuX = match ($stuAlign) {
        'start' => $isV1Layout ? '24' : '23.5',
        'end'   => $isV1Layout ? '186' : '186.5',
        default => '105',
    };
    $baseStuFont = (float)($s['student_name_font_size'] ?? ($isV1Layout ? 11.2 : 13.4));
    $stuLen = mb_strlen($stuNameRaw);
    $calcStuFont = $baseStuFont;
    $shrinkThreshold = $isV1Layout ? 24 : 21;
    if ($stuLen > $shrinkThreshold) {
        $calcStuFont = max(6.0, $baseStuFont * ($shrinkThreshold / $stuLen));
    }
    $calcStuFontStr = rtrim(rtrim(number_format($calcStuFont, 2, '.', ''), '0'), '.');

    // Course completion line smart fitting / wrapping so very long course names never overlap grade or border
    $courseFontBase = (float)($s['course_font_size'] ?? ($isV1Layout ? 5.4 : 6.4));
    $courseY = (float)($s['course_y'] ?? ($isV1Layout ? 160.0 : 176.0));
    $gradeY  = (float)($s['grade_y'] ?? ($isV1Layout ? 169.0 : 185.5));
    $courseTextLen = escapeCertificateSvgText((string)($s['course_text_length'] ?? ($isV1Layout ? '150' : '151')));
    $courseLines = [];
    $courseSingleLineFitAttr = '';
    if ($courseLineRaw === 'has completed training in PYTHON and passed with') {
        $courseLines[] = $courseLineRaw;
        $courseSingleLineFitAttr = " textLength=\"{$courseTextLen}\" lengthAdjust=\"spacingAndGlyphs\"";
    } elseif (mb_strlen($courseLineRaw) <= 56) {
        $courseLines[] = $courseLineRaw;
        $courseSingleLineFitAttr = ' data-max-width="156"';
    } else {
        // Wrap long course sentence gracefully within 2 balanced lines inside the course slot without moving grade/name
        $wrapped = wordwrap($courseLineRaw, 54, "\n", false);
        $parts = explode("\n", $wrapped);
        if (count($parts) === 2 && mb_strlen($parts[0]) <= 64 && mb_strlen($parts[1]) <= 64) {
            $courseLines = $parts;
        } else {
            $courseLines[] = $courseLineRaw;
            $courseSingleLineFitAttr = ' data-max-width="156"';
        }
    }

    // Footer divider geometry centered at x = 105
    $divW  = (float)($s['footer_divider_width'] ?? 120);
    $divX1 = 105.0 - ($divW / 2.0);
    $divX2 = 105.0 + ($divW / 2.0);
    $divY  = escapeCertificateSvgText((string)($s['footer_divider_y'] ?? ($isV1Layout ? '267' : '272.5')));
    $footerTextY  = escapeCertificateSvgText((string)($s['footer_text_y'] ?? ($isV1Layout ? '273.5' : '277.5')));
    $footerTextFs = escapeCertificateSvgText((string)($s['footer_text_font_size'] ?? '3.15'));
    $footerTextLn = escapeCertificateSvgText((string)($s['footer_text_length'] ?? ($isV1Layout ? '150' : '154')));

    // QR Code Generation (local vector QR SVG matching approved certificate geometry)
    $qrX = (string)($s['qr_x'] ?? ($isV1Layout ? '24' : '23.5'));
    $qrY = (string)($s['qr_y'] ?? ($isV1Layout ? '222' : '226.5'));
    $qrSz = (string)($s['qr_size'] ?? ($isV1Layout ? '31' : '38'));
    $qrColor = (string)($s['qr_color'] ?? ($isV1Layout ? '#111111' : '#101014'));
    $qrLabelOffsetY = (float)($s['qr_label_offset_y'] ?? ($isV1Layout ? 3.0 : 0.0));
    $qrLabelLen = escapeCertificateSvgText((string)($s['qr_label_text_length'] ?? ($isV1Layout ? '24.297' : '30')));
    $qrLabelX = (string)((float)$qrX + ((float)$qrSz / 2.0));
    $qrLabelY = (string)((float)$qrY + (float)$qrSz + $qrLabelOffsetY);

    $qrSvg = '';
    if (!empty($options['use_original_sample_qr'])) {
        // STRICTLY for isolated static reference parity comparison — never used on official certificates
        $origHtmlDisk = getCertificateTemplateOriginalHtmlPath();
        if (is_file($origHtmlDisk) && preg_match('/<g id="verification-qr"[^>]*>\s*(<svg[\s\S]*?<\/svg>)/i', (string)file_get_contents($origHtmlDisk), $qm)) {
            $qrSvg = $qm[1];
        }
    }
    if ($qrSvg === '') {
        if (!empty($options['sample_qr'])) {
            $qrPayload = function_exists('qrVerificationFullUrl')
                ? qrVerificationFullUrl('verify-certificate.php')
                : appFullUrl('verify-certificate.php');
        } else {
            $qrPayload = $d['verification_url'];
        }
        $qrSvg = renderLocalCertificateQrSvg($qrPayload, $qrX, $qrY, $qrSz, $qrSz, $qrColor, '#ffffff');
    }

    $bodyFont  = escapeCertificateSvgText((string)$s['body_font_family']);
    $hindiFont = escapeCertificateSvgText((string)$s['hindi_font_family']);
    $stuFont   = escapeCertificateSvgText((string)$s['student_name_font_family']);
    $wmFont    = escapeCertificateSvgText((string)$s['text_watermark_font_family']);

    $svg = [];
    $svg[] = '<div class="acesd-cert-stage">';
    $svg[] = '<main class="acesd-cert-sheet" aria-label="ACESD official certificate preview">';
    $svg[] = '<svg class="acesd-cert-svg" viewBox="0 0 210 297" xmlns="http://www.w3.org/2000/svg">';

    // Layer 1: Decorative Border
    if ($borderUri !== '') {
        $bx = escapeCertificateSvgText((string)($s['border_x'] ?? ($isV1Layout ? '4.8' : '2')));
        $by = escapeCertificateSvgText((string)($s['border_y'] ?? ($isV1Layout ? '4.8' : '2')));
        $bw = escapeCertificateSvgText((string)($s['border_width'] ?? ($isV1Layout ? '200.4' : '206')));
        $bh = escapeCertificateSvgText((string)($s['border_height'] ?? ($isV1Layout ? '287.4' : '293')));
        $svg[] = "<image x=\"{$bx}\" y=\"{$by}\" width=\"{$bw}\" height=\"{$bh}\" preserveAspectRatio=\"none\" href=\"" . escapeCertificateSvgText($borderUri) . '" />';
    }

    // Layer 2: Pattern / Filter Defs + Repeating Text Watermark
    $svg[] = '<defs>';
    if (!empty($s['text_watermark_enabled']) && trim((string)$s['text_watermark_text']) !== '') {
        $wmText = escapeCertificateSvgText((string)$s['text_watermark_text']);
        $wmW    = escapeCertificateSvgText((string)$s['text_watermark_spacing_x']);
        $wmH    = escapeCertificateSvgText((string)$s['text_watermark_spacing_y']);
        $wmX    = escapeCertificateSvgText((string)$s['text_watermark_pos_x']);
        $wmY    = escapeCertificateSvgText((string)$s['text_watermark_pos_y']);
        $wmFs   = escapeCertificateSvgText((string)$s['text_watermark_font_size']);
        $wmFw   = escapeCertificateSvgText((string)$s['text_watermark_font_weight']);
        $wmClr  = escapeCertificateSvgText((string)$s['text_watermark_color']);
        $wmOp   = escapeCertificateSvgText((string)$s['text_watermark_opacity']);
        $wmBaseY = number_format(max(1.2, ((float)$s['text_watermark_font_size']) * 0.95), 2, '.', '');
        $svg[] = "<pattern id=\"{$patternId}\" width=\"{$wmW}\" height=\"{$wmH}\" patternUnits=\"userSpaceOnUse\" x=\"{$wmX}\" y=\"{$wmY}\">"
            . "<text x=\"0\" y=\"{$wmBaseY}\" font-family=\"{$wmFont}\" font-size=\"{$wmFs}\" font-weight=\"{$wmFw}\" fill=\"{$wmClr}\" opacity=\"{$wmOp}\">{$wmText}</text>"
            . "</pattern>";
    }
    if (!empty($s['logo_watermark_grayscale'])) {
        $svg[] = "<filter id=\"{$grayFilterId}\"><feColorMatrix type=\"saturate\" values=\"0\"/></filter>";
    }
    $svg[] = '</defs>';

    if (!empty($s['text_watermark_enabled']) && trim((string)$s['text_watermark_text']) !== '') {
        $wrx = escapeCertificateSvgText((string)($s['text_watermark_rect_x'] ?? ($isV1Layout ? '18.8' : '16.4')));
        $wry = escapeCertificateSvgText((string)($s['text_watermark_rect_y'] ?? ($isV1Layout ? '18.8' : '17.5')));
        $wrw = escapeCertificateSvgText((string)($s['text_watermark_rect_w'] ?? ($isV1Layout ? '172.4' : '177.2')));
        $wrh = escapeCertificateSvgText((string)($s['text_watermark_rect_h'] ?? ($isV1Layout ? '259.4' : '262.5')));
        $svg[] = "<rect x=\"{$wrx}\" y=\"{$wry}\" width=\"{$wrw}\" height=\"{$wrh}\" fill=\"url(#{$patternId})\" />";
    }

    // Layer 3: Inner Dotted Border
    if (!empty($s['inner_border_visible'])) {
        $ibx    = escapeCertificateSvgText((string)($s['inner_border_x'] ?? ($isV1Layout ? '18.2' : '16')));
        $iby    = escapeCertificateSvgText((string)($s['inner_border_y'] ?? ($isV1Layout ? '18.2' : '17')));
        $ibwBox = escapeCertificateSvgText((string)($s['inner_border_w'] ?? ($isV1Layout ? '173.6' : '178')));
        $ibhBox = escapeCertificateSvgText((string)($s['inner_border_h'] ?? ($isV1Layout ? '260.6' : '263.5')));
        $ibClr  = escapeCertificateSvgText((string)$s['inner_border_color']);
        $ibW    = escapeCertificateSvgText((string)$s['inner_border_width']);
        $ibDash = escapeCertificateSvgText((string)$s['inner_border_dash']);
        $svg[] = "<rect x=\"{$ibx}\" y=\"{$iby}\" width=\"{$ibwBox}\" height=\"{$ibhBox}\" fill=\"none\" stroke=\"{$ibClr}\" stroke-width=\"{$ibW}\" stroke-linecap=\"round\" stroke-dasharray=\"{$ibDash}\"/>";
    }

    // Layer 4: Central Logo Watermark
    if ($wmLogoUri !== '') {
        $wlX = escapeCertificateSvgText((string)$s['logo_watermark_pos_x']);
        $wlY = escapeCertificateSvgText((string)$s['logo_watermark_pos_y']);
        $wlW = escapeCertificateSvgText((string)$s['logo_watermark_width']);
        $wlH = escapeCertificateSvgText((string)$s['logo_watermark_height']);
        $wlO = escapeCertificateSvgText((string)$s['logo_watermark_opacity']);
        $fltAttr = !empty($s['logo_watermark_grayscale']) ? " filter=\"url(#{$grayFilterId})\"" : '';
        $svg[] = "<image x=\"{$wlX}\" y=\"{$wlY}\" width=\"{$wlW}\" height=\"{$wlH}\" opacity=\"{$wlO}\"{$fltAttr} href=\"" . escapeCertificateSvgText($wmLogoUri) . "\"/>";
    }

    // Layer 5: Header Logo
    if ($headerUri !== '') {
        $hlX = escapeCertificateSvgText((string)$s['header_logo_x']);
        $hlY = escapeCertificateSvgText((string)$s['header_logo_y']);
        $hlW = escapeCertificateSvgText((string)$s['header_logo_width']);
        $hlH = escapeCertificateSvgText((string)$s['header_logo_height']);
        $svg[] = "<image id=\"header-logo\" x=\"{$hlX}\" y=\"{$hlY}\" width=\"{$hlW}\" height=\"{$hlH}\" preserveAspectRatio=\"xMidYMid meet\" href=\"" . escapeCertificateSvgText($headerUri) . "\"/>";
    }

    // Layer 6: Organization Ribbon + English Name
    $ribBg  = escapeCertificateSvgText((string)$s['org_ribbon_bg']);
    $ribTxt = escapeCertificateSvgText((string)$s['org_ribbon_text_color']);
    $ribFs  = escapeCertificateSvgText((string)$s['org_heading_font_size']);
    $orgLen = escapeCertificateSvgText((string)($s['org_text_length'] ?? '147'));
    $orgFitAttr = $useExactOrgStretch ? " textLength=\"{$orgLen}\" lengthAdjust=\"spacingAndGlyphs\"" : ' data-max-width="156"';
    $svg[] = '<g id="organization-ribbon">';
    $svg[] = "  <path d=\"M22 43 H188 L186 47.2 L188 51.4 H22 L24 47.2 Z\" fill=\"{$ribBg}\"/>";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"48.9\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-weight=\"700\" font-size=\"{$ribFs}\" fill=\"{$ribTxt}\"{$orgFitAttr}>{$orgEngEsc}</text>";
    $svg[] = '</g>';

    // Layer 7: Hindi Organization Heading
    if ($orgHindiEsc !== '') {
        $hiFs  = escapeCertificateSvgText((string)$s['org_hindi_font_size']);
        $hiClr = escapeCertificateSvgText((string)$s['org_hindi_color']);
        $svg[] = "<text id=\"organization-hindi\" class=\"acesd-cert-fit-text\" data-max-width=\"164\" x=\"105\" y=\"58.1\" text-anchor=\"middle\" font-family=\"{$hindiFont}\" font-size=\"{$hiFs}\" font-weight=\"700\" fill=\"{$hiClr}\">{$orgHindiEsc}</text>";
    }

    // Layer 8: Organization Registration Info
    $regClr = escapeCertificateSvgText((string)$s['org_reg_color']);
    $regFs  = escapeCertificateSvgText((string)$s['org_reg_font_size']);
    $svg[] = "<g id=\"organization-registration\" fill=\"{$regClr}\" font-family=\"{$bodyFont}\" font-weight=\"700\" font-size=\"{$regFs}\" text-anchor=\"middle\">";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"164\" x=\"105\" y=\"64.1\">{$regL1Esc}</text>";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"164\" x=\"105\" y=\"69.6\">{$regL2Esc}</text>";
    $svg[] = '</g>';

    // Layer 9: Reg No, Enroll No, Date, Place (explicit font-size enables accurate SVG fit clamping without shifting siblings)
    $metaClr = escapeCertificateSvgText((string)$s['meta_color']);
    $metaFs  = escapeCertificateSvgText((string)$s['meta_font_size']);
    $regNoX  = escapeCertificateSvgText((string)($s['reg_no_x'] ?? ($isV1Layout ? '24' : '23.5')));
    $regNoY  = escapeCertificateSvgText((string)($s['reg_no_y'] ?? ($isV1Layout ? '82' : '88.7')));
    $enrNoX  = escapeCertificateSvgText((string)($s['enroll_no_x'] ?? ($isV1Layout ? '24' : '23.5')));
    $enrNoY  = escapeCertificateSvgText((string)($s['enroll_no_y'] ?? ($isV1Layout ? '89' : '96')));
    $dateX   = escapeCertificateSvgText((string)($s['date_x'] ?? '128'));
    $dateY   = escapeCertificateSvgText((string)($s['date_y'] ?? ($isV1Layout ? '82' : '89.2')));
    $placeX  = escapeCertificateSvgText((string)($s['place_x'] ?? ($isV1Layout ? '128' : '125')));
    $placeY  = escapeCertificateSvgText((string)($s['place_y'] ?? ($isV1Layout ? '89' : '97')));
    $svg[] = "<g id=\"certificate-registration-details\" fill=\"{$metaClr}\" font-family=\"{$bodyFont}\" font-weight=\"700\" font-size=\"{$metaFs}\">";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"96\" font-size=\"{$metaFs}\" x=\"{$regNoX}\" y=\"{$regNoY}\">" . escapeCertificateSvgText($regNoFull) . '</text>';
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"96\" font-size=\"{$metaFs}\" x=\"{$enrNoX}\" y=\"{$enrNoY}\">" . escapeCertificateSvgText($enrNoFull) . '</text>';
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"58\" font-size=\"{$metaFs}\" x=\"{$dateX}\" y=\"{$dateY}\">" . escapeCertificateSvgText($dateFull) . '</text>';
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"61\" font-size=\"{$metaFs}\" x=\"{$placeX}\" y=\"{$placeY}\">" . escapeCertificateSvgText($placeFull) . '</text>';
    $svg[] = '</g>';

    // Layer 10: ACCREDITATION Heading
    $accFs     = escapeCertificateSvgText((string)$s['accreditation_font_size']);
    $accClr    = escapeCertificateSvgText((string)$s['accreditation_color']);
    $accStroke = escapeCertificateSvgText((string)($s['accreditation_stroke'] ?? ($isV1Layout ? $s['accreditation_color'] : '#111111')));
    $accSw     = escapeCertificateSvgText((string)($s['accreditation_stroke_w'] ?? ($isV1Layout ? '0.14' : '0.22')));
    $accY      = escapeCertificateSvgText((string)($s['accreditation_y'] ?? ($isV1Layout ? '112' : '118.5')));
    $svg[] = "<text id=\"accreditation-heading\" class=\"acesd-cert-fit-text\" data-max-width=\"160\" x=\"105\" y=\"{$accY}\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$accFs}\" font-weight=\"900\" fill=\"{$accClr}\" stroke=\"{$accStroke}\" stroke-width=\"{$accSw}\" paint-order=\"stroke fill\">{$accredEsc}</text>";

    // Layer 11: Intro Sentence
    $inFs  = escapeCertificateSvgText((string)$s['intro_font_size']);
    $inClr = escapeCertificateSvgText((string)$s['intro_color']);
    $inY   = escapeCertificateSvgText((string)($s['intro_y'] ?? ($isV1Layout ? '129' : '149')));
    $inLen = escapeCertificateSvgText((string)($s['intro_text_length'] ?? ($isV1Layout ? '132' : '124')));
    $introFitAttr = $useExactIntroStretch ? " textLength=\"{$inLen}\" lengthAdjust=\"spacingAndGlyphs\"" : ' data-max-width="156"';
    $svg[] = "<text id=\"certificate-introduction\" class=\"acesd-cert-fit-text\" x=\"105\" y=\"{$inY}\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$inFs}\" font-weight=\"700\" fill=\"{$inClr}\"{$introFitAttr}>{$introEsc}</text>";

    // Layer 12: Dynamic Student Name (uses approved self-hosted Cormorant Garamond Bold Italic, pure black #000000, subtle boldness stroke)
    $stuClr   = escapeCertificateSvgText((string)$s['student_name_color']);
    $stuFw    = escapeCertificateSvgText((string)$s['student_name_font_weight']);
    $stuStyle = escapeCertificateSvgText((string)($s['student_name_font_style'] ?? (
        (str_contains((string)$s['student_name_font_family'], 'CormorantGaramond') || str_contains((string)$s['student_name_font_family'], 'Almendra'))
            ? 'italic'
            : 'normal'
    )));
    $stuY     = escapeCertificateSvgText((string)$s['student_name_y']);
    $stuSw    = (float)($s['student_name_stroke_w'] ?? ($isV1Layout ? 0.24 : 0.24));
    $stuLs    = (float)($s['student_name_letter_spacing'] ?? 0);
    if (!empty($options['use_original_sample_png'])) {
        // STRICTLY for isolated static reference parity comparison — never used on official certificates
        $samplePngDisk = getCertificateTemplateOriginalHtmlPath();
        if (is_file($samplePngDisk) && preg_match('/<image id="student-name"([^>]+)href="(data:image\/png;base64,[^"]+)"/', (string)file_get_contents($samplePngDisk), $sm)) {
            $attrs = trim($sm[1]);
            $svg[] = "<image id=\"student-name\" {$attrs} href=\"" . escapeCertificateSvgText($sm[2]) . '"/>';
        }
    } else {
        $stuStroke = ($stuSw > 0) ? " stroke=\"{$stuClr}\" stroke-width=\"" . escapeCertificateSvgText((string)$stuSw) . '" paint-order="stroke fill"' : '';
        $stuLsAttr = ($stuLs != 0.0) ? ' letter-spacing="' . escapeCertificateSvgText((string)$stuLs) . '"' : '';
        $svg[] = "<text id=\"student-name\" class=\"acesd-cert-fit-text\" data-max-width=\"154\" x=\"{$stuX}\" y=\"{$stuY}\" text-anchor=\"" . escapeCertificateSvgText($stuAlign) . "\" font-family=\"{$stuFont}\" font-size=\"{$calcStuFontStr}\" font-weight=\"{$stuFw}\" font-style=\"{$stuStyle}\"{$stuLsAttr} fill=\"{$stuClr}\"{$stuStroke}>{$stuNameEsc}</text>";
    }

    // Layer 13: Course & Grade
    $cClr = escapeCertificateSvgText((string)$s['course_color']);
    $cFs  = rtrim(rtrim(number_format($courseFontBase, 2, '.', ''), '0'), '.');
    $svg[] = "<g id=\"course-and-grade\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$cFs}\" font-weight=\"700\" fill=\"{$cClr}\">";
    if (count($courseLines) === 2) {
        $wrapFs = rtrim(rtrim(number_format(min($courseFontBase, $isV1Layout ? 4.8 : 4.9), 2, '.', ''), '0'), '.');
        $y1 = $isV1Layout ? '158.5' : number_format($courseY - 2.4, 1, '.', '');
        $y2 = $isV1Layout ? '164.0' : number_format($courseY + 3.0, 1, '.', '');
        $gY = $isV1Layout ? '171.0' : number_format($gradeY, 1, '.', '');
        $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"156\" x=\"105\" y=\"{$y1}\" font-size=\"{$wrapFs}\">" . escapeCertificateSvgText($courseLines[0]) . '</text>';
        $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"156\" x=\"105\" y=\"{$y2}\" font-size=\"{$wrapFs}\">" . escapeCertificateSvgText($courseLines[1]) . '</text>';
        $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"156\" x=\"105\" y=\"{$gY}\">" . escapeCertificateSvgText($gradeLineRaw) . '</text>';
    } else {
        $cyStr = rtrim(rtrim(number_format($courseY, 2, '.', ''), '0'), '.');
        $gyStr = rtrim(rtrim(number_format($gradeY, 2, '.', ''), '0'), '.');
        $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"{$cyStr}\"{$courseSingleLineFitAttr}>" . escapeCertificateSvgText($courseLines[0] ?? '') . '</text>';
        $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"156\" x=\"105\" y=\"{$gyStr}\">" . escapeCertificateSvgText($gradeLineRaw) . '</text>';
    }
    $svg[] = '</g>';

    // Layer 14: Certificate Award Wording
    $awLen   = escapeCertificateSvgText((string)($s['award_text_length'] ?? ($isV1Layout ? '158' : '160')));
    $aw1Y    = escapeCertificateSvgText((string)($s['award_line_1_y'] ?? ($isV1Layout ? '180' : '195')));
    $aw2Y    = escapeCertificateSvgText((string)($s['award_line_2_y'] ?? ($isV1Layout ? '189' : '204')));
    $aw1Attr = $useExactAward1Stretch ? " textLength=\"{$awLen}\" lengthAdjust=\"spacingAndGlyphs\"" : ' data-max-width="160"';
    $aw2Attr = $useExactAward2Stretch ? " textLength=\"{$awLen}\" lengthAdjust=\"spacingAndGlyphs\"" : ' data-max-width="160"';
    $svg[] = "<g id=\"certificate-award-wording\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$cFs}\" font-weight=\"700\" fill=\"{$cClr}\">";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"{$aw1Y}\"{$aw1Attr}>" . escapeCertificateSvgText($award1Raw) . '</text>';
    $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"{$aw2Y}\"{$aw2Attr}>" . escapeCertificateSvgText($award2Raw) . '</text>';
    $svg[] = '</g>';

    // Layer 15: Verification QR Code + Label
    $qrLblAttr = $useExactQrLblStretch ? " textLength=\"{$qrLabelLen}\" lengthAdjust=\"spacingAndGlyphs\"" : ' data-max-width="38"';
    $svg[] = '<g id="verification-qr" aria-label="Certificate Verification QR Code">';
    $svg[] = $qrSvg;
    if ($qrLabelRaw !== '') {
        $svg[] = "<text class=\"acesd-cert-fit-text\" x=\"" . escapeCertificateSvgText($qrLabelX) . "\" y=\"" . escapeCertificateSvgText($qrLabelY) . "\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"3.3\" font-weight=\"700\" fill=\"{$cClr}\"{$qrLblAttr}>" . escapeCertificateSvgText($qrLabelRaw) . '</text>';
    }
    $svg[] = '</g>';

    // Layer 16: Director Signature Area (never invents/generates a fake signature)
    $sigLineClr = escapeCertificateSvgText((string)$s['signature_line_color']);
    $slX1 = escapeCertificateSvgText((string)($s['signature_line_x1'] ?? ($isV1Layout ? '135' : '139')));
    $slX2 = escapeCertificateSvgText((string)($s['signature_line_x2'] ?? ($isV1Layout ? '185' : '182')));
    $slY  = escapeCertificateSvgText((string)($s['signature_line_y'] ?? ($isV1Layout ? '251' : '253.5')));
    $dlX  = escapeCertificateSvgText((string)($s['director_label_x'] ?? ($isV1Layout ? '160' : '160.5')));
    $dlY  = escapeCertificateSvgText((string)($s['director_label_y'] ?? ($isV1Layout ? '257' : '260')));
    $dlFs = escapeCertificateSvgText((string)($s['director_label_font_size'] ?? ($isV1Layout ? '4' : '4.8')));
    $svg[] = '<g id="director-signature" aria-label="Director signature area">';
    if ($sigUri !== '') {
        $sx = escapeCertificateSvgText((string)$s['signature_x']);
        $sy = escapeCertificateSvgText((string)$s['signature_y']);
        $sw = escapeCertificateSvgText((string)$s['signature_width']);
        $sh = escapeCertificateSvgText((string)$s['signature_height']);
        $svg[] = "  <image id=\"director-signature-img\" x=\"{$sx}\" y=\"{$sy}\" width=\"{$sw}\" height=\"{$sh}\" preserveAspectRatio=\"xMidYMid meet\" href=\"" . escapeCertificateSvgText($sigUri) . "\"/>";
    }
    $svg[] = "  <line x1=\"{$slX1}\" y1=\"{$slY}\" x2=\"{$slX2}\" y2=\"{$slY}\" stroke=\"{$sigLineClr}\" stroke-width=\"0.35\"/>";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"52\" x=\"{$dlX}\" y=\"{$dlY}\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$dlFs}\" font-weight=\"700\" fill=\"{$cClr}\">{$dirDesigEsc}</text>";
    $svg[] = '</g>';

    // Layer 17: Grading Footer
    $fClr  = escapeCertificateSvgText((string)$s['footer_divider_color']);
    $fTh   = escapeCertificateSvgText((string)$s['footer_divider_thickness']);
    $fX1   = number_format($divX1, 2, '.', '');
    $fX2   = number_format($divX2, 2, '.', '');
    $fAttr = $useExactFooterStretch ? " textLength=\"{$footerTextLn}\" lengthAdjust=\"spacingAndGlyphs\"" : ' data-max-width="158"';
    $svg[] = '<g id="grading-footer">';
    $svg[] = "  <line x1=\"{$fX1}\" y1=\"{$divY}\" x2=\"{$fX2}\" y2=\"{$divY}\" stroke=\"{$fClr}\" stroke-width=\"{$fTh}\"/>";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"{$footerTextY}\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$footerTextFs}\" font-weight=\"700\" fill=\"{$cClr}\"{$fAttr}>" . escapeCertificateSvgText($footerRaw) . '</text>';
    $svg[] = '</g>';

    $svg[] = '</svg>';
    $svg[] = '</main>';
    $svg[] = '</div>';

    // Pure client SVG auto-fit guard (resolves inherited parent <g font-size> in SVG user units so long dynamic text never overlaps or clips)
    $svg[] = '<script>(function(){try{function resolveFs(el){var v=el.getAttribute("data-orig-fs");if(v)return parseFloat(v);var cur=el;while(cur&&cur.nodeType===1){var a=cur.getAttribute("font-size");if(a)return parseFloat(a);cur=cur.parentElement;}return 0;}function fit(){document.querySelectorAll(".acesd-cert-fit-text[data-max-width]").forEach(function(el){var maxW=parseFloat(el.getAttribute("data-max-width")||"0");if(!maxW||typeof el.getComputedTextLength!=="function")return;var orig=resolveFs(el);if(!orig||isNaN(orig))return;el.setAttribute("data-orig-fs",String(orig));el.setAttribute("font-size",String(orig));var len=el.getComputedTextLength();if(len>maxW){var fs=Math.max(2.3,orig*(maxW/len));el.setAttribute("font-size",fs.toFixed(2));}});}window.__acesdFitCertificateText=fit;if(document.fonts&&document.fonts.ready){document.fonts.ready.then(fit);}fit();}catch(e){}})();</script>';

    return implode("\n", $svg);
}

/**
 * Wrap rendered certificate artwork in an isolated standalone HTML5 document
 * (immune to Tailwind/Bootstrap global CSS rules) for iframe preview or A4 printing.
 */
function renderIsolatedCertificateDocument(string $artworkHtml, array $options = []): string
{
    $title      = htmlspecialchars((string)($options['title'] ?? 'ACESD Certificate'), ENT_QUOTES, 'UTF-8');
    $autoPrint  = !empty($options['auto_print']);
    $forPrint   = array_key_exists('for_print', $options) ? (bool)$options['for_print'] : true;
    $embedFont  = !empty($options['embed_font']);
    $screenBodyCss = !empty($options['no_stage_padding'])
        ? 'html, body { margin:0; padding:0; background:#ffffff; }'
        : 'html, body { margin:0; padding:0; background:#e5e5e5; } body { padding:20px; display:grid; place-items:center; }';

    $css = getCertificateRendererCss($forPrint, $embedFont, $artworkHtml);

    $printScript = '';
    if ($autoPrint) {
        $printScript = "
<script>
window.addEventListener('load', function() {
    var imgs = Array.prototype.slice.call(document.images || []);
    var imgReady = Promise.all(imgs.map(function(im) {
        if (im.complete) return Promise.resolve();
        return new Promise(function(res) { im.onload = res; im.onerror = res; });
    }));
    var fontReady = (document.fonts && document.fonts.ready) ? document.fonts.ready : Promise.resolve();
    Promise.all([imgReady, fontReady]).then(function() {
        if (typeof window.__acesdFitCertificateText === 'function') {
            window.__acesdFitCertificateText();
        }
        setTimeout(function() {
            window.focus();
            window.print();
        }, 250);
    });
});
</script>";
    }

    return "<!doctype html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n<title>{$title}</title>\n<style>\n@media screen {\n{$screenBodyCss}\n}\n{$css}\n</style>\n</head>\n<body>\n{$artworkHtml}\n{$printScript}\n</body>\n</html>";
}

/**
 * Load rendering parameters & template settings for any official certificate row.
 * Uses immutable snapshot when present; falls back safely and flags historical legacy certs cleanly.
 */
function resolveOfficialCertificateForRender(array $certRow): array
{
    $verifyToken = strtolower(trim((string)($certRow['verification_token'] ?? '')));
    if (
        function_exists('isValidVerificationTokenFormat')
        && !isValidVerificationTokenFormat($verifyToken)
        && !empty($certRow['id'])
        && function_exists('ensureCertificateVerificationToken')
    ) {
        $verifyToken = ensureCertificateVerificationToken(getPdo(), (int)$certRow['id']);
    }
    $tokenUrl = ($verifyToken !== '' && function_exists('buildCertificateVerificationUrl') && isValidVerificationTokenFormat($verifyToken))
        ? buildCertificateVerificationUrl($verifyToken, true)
        : '';

    $isSnapshot = !empty($certRow['content_snapshot_json']) && !empty($certRow['template_snapshot_json']);
    if ($isSnapshot) {
        $contentSnap  = json_decode((string)$certRow['content_snapshot_json'], true);
        $templateSnap = json_decode((string)$certRow['template_snapshot_json'], true);
        if (is_array($contentSnap) && is_array($templateSnap)) {
            if ($verifyToken !== '' && $tokenUrl !== '') {
                $contentSnap['verification_token'] = $verifyToken;
                $contentSnap['verification_url']   = $tokenUrl;
            }
            $verNo = (int)($certRow['template_version_no'] ?? 1);
            $rowBase = (string)($templateSnap['base_design'] ?? ($verNo === 1 ? 'original_certificate_html_v1' : 'approved_certificate_html_v2'));
            return [
                'is_snapshot'        => true,
                'is_legacy_fallback' => false,
                'template_settings'  => mergeCertificateTemplateSettingsWithBase($templateSnap, $rowBase),
                'render_data'        => $contentSnap,
                'version_no'         => $verNo,
            ];
        }
    }

    // Explicit safe fallback ONLY for legacy certificates issued before Migration 015
    // If Migration 017 attached a locked template_snapshot_json without touching content_snapshot_json, honor it!
    $published = getPublishedCertificateTemplate();
    $fallbackTpl = $published['settings'] ?? getDefaultCertificateTemplateSettings();
    $verNo = (int)($published['version_number'] ?? 2);
    if (!empty($certRow['template_snapshot_json'])) {
        $tplSnapOnly = json_decode((string)$certRow['template_snapshot_json'], true);
        if (is_array($tplSnapOnly)) {
            $rowBase = (string)($tplSnapOnly['base_design'] ?? 'approved_certificate_html_v2');
            $fallbackTpl = mergeCertificateTemplateSettingsWithBase($tplSnapOnly, $rowBase);
            $verNo = (int)($certRow['template_version_no'] ?? $verNo);
        }
    }
    return [
        'is_snapshot'        => !empty($certRow['template_snapshot_json']),
        'is_legacy_fallback' => empty($certRow['content_snapshot_json']),
        'template_settings'  => $fallbackTpl,
        'render_data'        => [
            'certificate_id'     => (string)($certRow['certificate_id'] ?? ''),
            'verification_token' => $verifyToken,
            'verification_url'   => $tokenUrl,
            'student_name'       => (string)($certRow['full_name'] ?? $certRow['student_name'] ?? ''),
            'registration_no'    => (string)($certRow['registration_no'] ?? ''),
            'enrollment_no'      => (string)($certRow['enrollment_no'] ?? ''),
            'course_name'        => (string)($certRow['course_name'] ?? ''),
            'course_code'        => (string)($certRow['course_code'] ?? ''),
            'grade'              => (string)($certRow['grade'] ?? ''),
            'issue_date'         => (string)($certRow['issue_date'] ?? ''),
            'institute_name'     => (string)($certRow['centre_name'] ?? 'ACESD'),
        ],
        'version_no'         => $verNo,
    ];
}

/**
 * Render an admin/institute preview warning OUTSIDE the printable A4 certificate
 * whenever the effective QR verification URL points to localhost / 127.0.0.1 / ::1.
 * Returns empty string in production or when a LAN IPv4/public domain is configured.
 */
function renderLocalQrHostWarningBanner(): string
{
    if (!function_exists('qrVerificationUrlUsesLocalLoopback') || !qrVerificationUrlUsesLocalLoopback()) {
        return '';
    }
    $effBase = htmlspecialchars(qrVerificationBaseUrl(), ENT_QUOTES, 'UTF-8');
    $basePath = htmlspecialchars(appBaseUrl(), ENT_QUOTES, 'UTF-8');
    $exampleUrl = 'http://&lt;YOUR-LOCAL-IPv4&gt;' . $basePath;
    return '<div role="alert" class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 mb-4 text-xs text-amber-950">'
        . '<div class="font-bold text-amber-900 flex items-center gap-1.5">'
        . '<i class="fas fa-triangle-exclamation text-amber-600"></i>'
        . '<span>Mobile scanning requires your computer\'s local network address.</span>'
        . '</div>'
        . '<p class="mt-1 mb-0 leading-relaxed text-amber-900/90">'
        . 'The QR code currently encodes <code>' . $effBase . '</code>, which resolves to the phone itself and causes <code>ERR_CONNECTION_REFUSED</code>. '
        . 'To test with a mobile phone on the same Wi-Fi, find your computer\'s IPv4 address (e.g., <code>ipconfig</code> on Windows), set '
        . '<code>QR_VERIFICATION_BASE_URL="' . $exampleUrl . '"</code> in your local <code>.env</code> (keeping <code>APP_URL</code> as localhost), '
        . 'and ensure Apache/Firewall allows port 80 on your local network. In production, leave it unset and set <code>APP_URL="https://acesd.in"</code>.'
        . '</p>'
        . '</div>';
}
