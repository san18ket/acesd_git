<?php
declare(strict_types=1);

/**
 * Single Authoritative Reusable ACESD Certificate Renderer
 * Preserves exact certificate.html SVG geometry, coordinates, margins, A4 portrait dimensions (210mm x 297mm),
 * isolated styling, dynamic placeholder resolution, local MedievalSharp typography, and local QR codes.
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
    $enrollNoVal = trim((string)($source['enrollment_no'] ?? ''));
    $verifyUrl   = trim((string)($source['verification_url'] ?? ''));
    if ($verifyUrl === '') {
        $verifyUrl = $enrollNoVal !== ''
            ? appFullUrl('verify-certificate.php?enrollment_no=' . rawurlencode($enrollNoVal))
            : appFullUrl('verify-certificate.php?id=' . rawurlencode($certId));
    }

    return [
        'certificate_id'       => $certId,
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
function getCertificateRendererCss(bool $forPrintPage = false, bool $embedFontBase64 = false): string
{
    $fontSrcCss = "url('" . htmlspecialchars(appUrl('assets/fonts/MedievalSharp.ttf'), ENT_QUOTES, 'UTF-8') . "') format('truetype')";
    if ($embedFontBase64) {
        $fontDisk = ASSETS_PATH . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'MedievalSharp.ttf';
        if (is_file($fontDisk)) {
            $bin = @file_get_contents($fontDisk);
            if ($bin !== false) {
                $fontSrcCss = "url('data:font/ttf;base64," . base64_encode($bin) . "') format('truetype')";
            }
        }
    }

    $css = "
@font-face {
    font-family: 'ACESDMedievalSharp';
    src: {$fontSrcCss};
    font-weight: 400 900;
    font-style: normal;
    font-display: block;
}
.acesd-cert-stage {
    margin: 0;
    padding: 0;
    display: flex;
    justify-content: center;
    align-items: flex-start;
    width: 100%;
    font-family: 'Times New Roman', Georgia, serif;
}
.acesd-cert-sheet {
    position: relative;
    width: min(210mm, 100%);
    aspect-ratio: 210 / 297;
    background: #ffffff;
    box-shadow: 0 3px 18px rgba(0, 0, 0, 0.14);
    overflow: hidden;
    flex-shrink: 0;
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
@page {
    size: A4 portrait;
    margin: 0;
}
";

    if ($forPrintPage) {
        $css .= "
html, body {
    margin: 0;
    padding: 0;
    background: #e5e5e5;
}
@media print {
    html, body {
        margin: 0 !important;
        padding: 0 !important;
        width: 210mm !important;
        height: 297mm !important;
        background: #ffffff !important;
        display: block !important;
        overflow: hidden !important;
    }
    .acesd-cert-stage {
        display: block !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .acesd-cert-sheet {
        width: 210mm !important;
        height: 297mm !important;
        max-width: none !important;
        box-shadow: none !important;
        margin: 0 !important;
        break-inside: avoid;
        page-break-inside: avoid;
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }
}
";
    }

    return $css;
}

/**
 * Render exact certificate artwork SVG wrapped in `.acesd-cert-sheet`.
 * All IDs, viewBox (0 0 210 297), aspect ratio, layers and coordinates match certificate.html.
 */
function renderCertificateArtworkHtml(array $tplSettings, array $certData, array $options = []): string
{
    $s = array_merge(getDefaultCertificateTemplateSettings(), $tplSettings);
    $d = buildCertificateRenderData($certData, $s);
    $uidSuffix = substr(md5((string)$d['certificate_id'] . '|' . microtime(true) . '|' . mt_rand()), 0, 8);
    $patternId = 'acesd-microtext-' . $uidSuffix;
    $grayFilterId = 'acesd-wm-gray-' . $uidSuffix;

    $defaults = getDefaultCertificateTemplateSettings();

    // Assets (base64 data URIs resolved from built-ins or private asset storage)
    $borderUri   = !empty($s['border_visible']) ? resolveCertificateAssetDataUri((string)$s['border_asset'], 'border') : '';
    $wmLogoUri   = !empty($s['logo_watermark_enabled']) ? resolveCertificateAssetDataUri((string)$s['logo_watermark_asset'], 'watermark_logo') : '';
    $headerUri   = !empty($s['header_logo_visible']) ? resolveCertificateAssetDataUri((string)$s['header_logo_asset'], 'header_logo') : '';
    $sigUri      = (!empty($s['signature_enabled']) && !empty($s['signature_asset']))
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
        'start' => '24',
        'end'   => '186',
        default => '105',
    };
    $baseStuFont = (float)($s['student_name_font_size'] ?? 11.2);
    $stuLen = mb_strlen($stuNameRaw);
    $calcStuFont = $baseStuFont;
    if ($stuLen > 24) {
        $calcStuFont = max(6.2, $baseStuFont * (24 / $stuLen));
    }
    $calcStuFontStr = rtrim(rtrim(number_format($calcStuFont, 2, '.', ''), '0'), '.');

    // Course completion line smart fitting / wrapping so very long course names never touch borders
    $courseFontBase = (float)($s['course_font_size'] ?? 5.4);
    $courseLines = [];
    $courseSingleLineFitAttr = '';
    if (mb_strlen($courseLineRaw) <= 62) {
        $courseLines[] = $courseLineRaw;
        if ($courseLineRaw === 'has completed training in PYTHON and passed with') {
            $courseSingleLineFitAttr = ' textLength="150" lengthAdjust="spacingAndGlyphs"';
        }
    } else {
        // Wrap long course sentence gracefully within 2 balanced lines if > 62 chars
        $wrapped = wordwrap($courseLineRaw, 58, "\n", false);
        $parts = explode("\n", $wrapped);
        if (count($parts) === 2 && mb_strlen($parts[0]) <= 64 && mb_strlen($parts[1]) <= 64) {
            $courseLines = $parts;
            $courseFontBase = min($courseFontBase, 4.8);
        } else {
            $courseLines[] = $courseLineRaw;
            $courseSingleLineFitAttr = ' data-max-width="156"';
        }
    }

    // Footer divider geometry centered at x = 105
    $divW  = (float)($s['footer_divider_width'] ?? 120);
    $divX1 = 105.0 - ($divW / 2.0);
    $divX2 = 105.0 + ($divW / 2.0);

    // QR Code Generation (local vector QR SVG matching certificate.html geometry)
    $qrX = (string)($s['qr_x'] ?? '24');
    $qrY = (string)($s['qr_y'] ?? '222');
    $qrSz = (string)($s['qr_size'] ?? '31');
    $qrLabelX = (string)((float)$qrX + ((float)$qrSz / 2.0));
    $qrLabelY = (string)((float)$qrY + (float)$qrSz + 3.0);

    if (!empty($options['sample_qr'])) {
        $qrPayload = trim((string)$d['enrollment_no']) !== ''
            ? appFullUrl('verify-certificate.php?enrollment_no=' . rawurlencode((string)$d['enrollment_no']))
            : appFullUrl('verify-certificate.php?id=' . rawurlencode((string)$d['certificate_id']));
    } else {
        $qrPayload = $d['verification_url'];
    }
    $qrSvg = renderLocalCertificateQrSvg($qrPayload, $qrX, $qrY, $qrSz, $qrSz, '#111111', '#ffffff');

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
        $svg[] = '<image x="4.8" y="4.8" width="200.4" height="287.4" preserveAspectRatio="none" href="' . escapeCertificateSvgText($borderUri) . '" />';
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
        $svg[] = "<rect x=\"18.8\" y=\"18.8\" width=\"172.4\" height=\"259.4\" fill=\"url(#{$patternId})\" />";
    }

    // Layer 3: Inner Dotted Border
    if (!empty($s['inner_border_visible'])) {
        $ibClr  = escapeCertificateSvgText((string)$s['inner_border_color']);
        $ibW    = escapeCertificateSvgText((string)$s['inner_border_width']);
        $ibDash = escapeCertificateSvgText((string)$s['inner_border_dash']);
        $svg[] = "<rect x=\"18.2\" y=\"18.2\" width=\"173.6\" height=\"260.6\" fill=\"none\" stroke=\"{$ibClr}\" stroke-width=\"{$ibW}\" stroke-linecap=\"round\" stroke-dasharray=\"{$ibDash}\"/>";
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
    $orgFitAttr = $useExactOrgStretch ? ' textLength="147" lengthAdjust="spacingAndGlyphs"' : ' data-max-width="156"';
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

    // Layer 9: Reg No, Enroll No, Date, Place
    $metaClr = escapeCertificateSvgText((string)$s['meta_color']);
    $metaFs  = escapeCertificateSvgText((string)$s['meta_font_size']);
    $svg[] = "<g id=\"certificate-registration-details\" fill=\"{$metaClr}\" font-family=\"{$bodyFont}\" font-weight=\"700\" font-size=\"{$metaFs}\">";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"98\" x=\"24\" y=\"82\">" . escapeCertificateSvgText($regNoFull) . '</text>';
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"98\" x=\"24\" y=\"89\">" . escapeCertificateSvgText($enrNoFull) . '</text>';
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"59\" x=\"128\" y=\"82\">" . escapeCertificateSvgText($dateFull) . '</text>';
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"59\" x=\"128\" y=\"89\">" . escapeCertificateSvgText($placeFull) . '</text>';
    $svg[] = '</g>';

    // Layer 10: ACCREDITATION Heading
    $accFs  = escapeCertificateSvgText((string)$s['accreditation_font_size']);
    $accClr = escapeCertificateSvgText((string)$s['accreditation_color']);
    $svg[] = "<text id=\"accreditation-heading\" class=\"acesd-cert-fit-text\" data-max-width=\"160\" x=\"105\" y=\"112\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$accFs}\" font-weight=\"900\" fill=\"{$accClr}\" stroke=\"{$accClr}\" stroke-width=\"0.14\" paint-order=\"stroke fill\">{$accredEsc}</text>";

    // Layer 11: Intro Sentence
    $inFs  = escapeCertificateSvgText((string)$s['intro_font_size']);
    $inClr = escapeCertificateSvgText((string)$s['intro_color']);
    $introFitAttr = $useExactIntroStretch ? ' textLength="132" lengthAdjust="spacingAndGlyphs"' : ' data-max-width="156"';
    $svg[] = "<text id=\"certificate-introduction\" class=\"acesd-cert-fit-text\" x=\"105\" y=\"129\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$inFs}\" font-weight=\"700\" fill=\"{$inClr}\"{$introFitAttr}>{$introEsc}</text>";

    // Layer 12: Dynamic Student Name (uses hosted local MedievalSharp / configured font, fallback Hindi/serif, never clips border)
    $stuClr = escapeCertificateSvgText((string)$s['student_name_color']);
    $stuFw  = escapeCertificateSvgText((string)$s['student_name_font_weight']);
    $stuY   = escapeCertificateSvgText((string)$s['student_name_y']);
    if (!empty($options['use_original_sample_png'])) {
        $samplePngDisk = STORAGE_PATH . DIRECTORY_SEPARATOR . 'certificate_templates' . DIRECTORY_SEPARATOR . 'original_certificate.html';
        if (is_file($samplePngDisk) && preg_match('/<image id="student-name"[^>]+href="(data:image\/png;base64,[^"]+)"/', (string)file_get_contents($samplePngDisk), $sm)) {
            $svg[] = '<image id="student-name" aria-label="Sanket Sidurkar" x="53.5" y="137.338" width="103" height="11.550" href="' . escapeCertificateSvgText($sm[1]) . '"/>';
        }
    } else {
        $stuStroke = ((int)$stuFw >= 700) ? " stroke=\"{$stuClr}\" stroke-width=\"0.24\" paint-order=\"stroke fill\"" : '';
        $svg[] = "<text id=\"student-name\" class=\"acesd-cert-fit-text\" data-max-width=\"154\" x=\"{$stuX}\" y=\"{$stuY}\" text-anchor=\"" . escapeCertificateSvgText($stuAlign) . "\" font-family=\"{$stuFont}\" font-size=\"{$calcStuFontStr}\" font-weight=\"{$stuFw}\" fill=\"{$stuClr}\"{$stuStroke}>{$stuNameEsc}</text>";
    }

    // Layer 13: Course & Grade
    $cClr  = escapeCertificateSvgText((string)$s['course_color']);
    $cFs   = rtrim(rtrim(number_format($courseFontBase, 2, '.', ''), '0'), '.');
    $svg[] = "<g id=\"course-and-grade\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$cFs}\" font-weight=\"700\" fill=\"{$cClr}\">";
    if (count($courseLines) === 2) {
        $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"156\" x=\"105\" y=\"158.5\">" . escapeCertificateSvgText($courseLines[0]) . '</text>';
        $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"156\" x=\"105\" y=\"164.0\">" . escapeCertificateSvgText($courseLines[1]) . '</text>';
        $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"156\" x=\"105\" y=\"171.0\">" . escapeCertificateSvgText($gradeLineRaw) . '</text>';
    } else {
        $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"160\"{$courseSingleLineFitAttr}>" . escapeCertificateSvgText($courseLines[0] ?? '') . '</text>';
        $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"156\" x=\"105\" y=\"169\">" . escapeCertificateSvgText($gradeLineRaw) . '</text>';
    }
    $svg[] = '</g>';

    // Layer 14: Certificate Award Wording
    $aw1Attr = $useExactAward1Stretch ? ' textLength="158" lengthAdjust="spacingAndGlyphs"' : ' data-max-width="158"';
    $aw2Attr = $useExactAward2Stretch ? ' textLength="158" lengthAdjust="spacingAndGlyphs"' : ' data-max-width="158"';
    $svg[] = "<g id=\"certificate-award-wording\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"{$cFs}\" font-weight=\"700\" fill=\"{$cClr}\">";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"180\"{$aw1Attr}>" . escapeCertificateSvgText($award1Raw) . '</text>';
    $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"189\"{$aw2Attr}>" . escapeCertificateSvgText($award2Raw) . '</text>';
    $svg[] = '</g>';

    // Layer 15: Verification QR Code + Label
    $qrLblAttr = $useExactQrLblStretch ? ' textLength="24.297" lengthAdjust="spacingAndGlyphs"' : ' data-max-width="38"';
    $svg[] = '<g id="verification-qr" aria-label="Certificate Verification QR Code">';
    $svg[] = $qrSvg;
    if ($qrLabelRaw !== '') {
        $svg[] = "<text class=\"acesd-cert-fit-text\" x=\"" . escapeCertificateSvgText($qrLabelX) . "\" y=\"" . escapeCertificateSvgText($qrLabelY) . "\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"3.3\" font-weight=\"700\" fill=\"{$cClr}\"{$qrLblAttr}>" . escapeCertificateSvgText($qrLabelRaw) . '</text>';
    }
    $svg[] = '</g>';

    // Layer 16: Director Signature Area (never invents/generates a fake signature)
    $sigLineClr = escapeCertificateSvgText((string)$s['signature_line_color']);
    $svg[] = '<g id="director-signature" aria-label="Director signature area">';
    if ($sigUri !== '') {
        $sx = escapeCertificateSvgText((string)$s['signature_x']);
        $sy = escapeCertificateSvgText((string)$s['signature_y']);
        $sw = escapeCertificateSvgText((string)$s['signature_width']);
        $sh = escapeCertificateSvgText((string)$s['signature_height']);
        $svg[] = "  <image x=\"{$sx}\" y=\"{$sy}\" width=\"{$sw}\" height=\"{$sh}\" preserveAspectRatio=\"xMidYMid meet\" href=\"" . escapeCertificateSvgText($sigUri) . "\"/>";
    }
    $svg[] = "  <line x1=\"135\" y1=\"251\" x2=\"185\" y2=\"251\" stroke=\"{$sigLineClr}\" stroke-width=\"0.35\"/>";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" data-max-width=\"52\" x=\"160\" y=\"257\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"4\" font-weight=\"700\" fill=\"{$cClr}\">{$dirDesigEsc}</text>";
    $svg[] = '</g>';

    // Layer 17: Grading Footer
    $fClr  = escapeCertificateSvgText((string)$s['footer_divider_color']);
    $fTh   = escapeCertificateSvgText((string)$s['footer_divider_thickness']);
    $fX1   = number_format($divX1, 2, '.', '');
    $fX2   = number_format($divX2, 2, '.', '');
    $fAttr = $useExactFooterStretch ? ' textLength="150" lengthAdjust="spacingAndGlyphs"' : ' data-max-width="158"';
    $svg[] = '<g id="grading-footer">';
    $svg[] = "  <line x1=\"{$fX1}\" y1=\"267\" x2=\"{$fX2}\" y2=\"267\" stroke=\"{$fClr}\" stroke-width=\"{$fTh}\"/>";
    $svg[] = "  <text class=\"acesd-cert-fit-text\" x=\"105\" y=\"273.5\" text-anchor=\"middle\" font-family=\"{$bodyFont}\" font-size=\"3.15\" font-weight=\"700\" fill=\"{$cClr}\"{$fAttr}>" . escapeCertificateSvgText($footerRaw) . '</text>';
    $svg[] = '</g>';

    $svg[] = '</svg>';
    $svg[] = '</main>';
    $svg[] = '</div>';

    // Pure client SVG auto-fit guard so long dynamic text never exceeds its safe printable boundary
    $svg[] = '<script>(function(){try{function fit(){document.querySelectorAll(".acesd-cert-fit-text[data-max-width]").forEach(function(el){var maxW=parseFloat(el.getAttribute("data-max-width")||"0");if(!maxW||typeof el.getComputedTextLength!=="function")return;var orig=parseFloat(el.getAttribute("data-orig-fs")||el.getAttribute("font-size")||"0");if(!orig)return;el.setAttribute("data-orig-fs",String(orig));el.setAttribute("font-size",String(orig));var len=el.getComputedTextLength();if(len>maxW){var fs=Math.max(2.3,orig*(maxW/len));el.setAttribute("font-size",fs.toFixed(2));}});}if(document.fonts&&document.fonts.ready){document.fonts.ready.then(fit);}fit();}catch(e){}})();</script>';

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
    $paddingCss = !empty($options['no_stage_padding']) ? 'padding:0;background:#ffffff;' : 'padding:20px;background:#e5e5e5;display:grid;place-items:center;';

    $css = getCertificateRendererCss($forPrint, $embedFont);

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
        setTimeout(function() {
            window.focus();
            window.print();
        }, 250);
    });
});
</script>";
    }

    return "<!doctype html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n<title>{$title}</title>\n<style>\n{$css}\nbody { margin:0; {$paddingCss} }\n</style>\n</head>\n<body>\n{$artworkHtml}\n{$printScript}\n</body>\n</html>";
}

/**
 * Load rendering parameters & template settings for any official certificate row.
 * Uses immutable snapshot when present; falls back safely and flags historical legacy certs cleanly.
 */
function resolveOfficialCertificateForRender(array $certRow): array
{
    $isSnapshot = !empty($certRow['content_snapshot_json']) && !empty($certRow['template_snapshot_json']);
    if ($isSnapshot) {
        $contentSnap  = json_decode((string)$certRow['content_snapshot_json'], true);
        $templateSnap = json_decode((string)$certRow['template_snapshot_json'], true);
        if (is_array($contentSnap) && is_array($templateSnap)) {
            return [
                'is_snapshot'        => true,
                'is_legacy_fallback' => false,
                'template_settings'  => array_merge(getDefaultCertificateTemplateSettings(), $templateSnap),
                'render_data'        => $contentSnap,
                'version_no'         => (int)($certRow['template_version_no'] ?? 1),
            ];
        }
    }

    // Explicit safe fallback ONLY for legacy certificates issued before Migration 015
    $published = getPublishedCertificateTemplate();
    $fallbackTpl = getDefaultCertificateTemplateSettings();
    return [
        'is_snapshot'        => false,
        'is_legacy_fallback' => true,
        'template_settings'  => $fallbackTpl,
        'render_data'        => [
            'certificate_id'  => (string)($certRow['certificate_id'] ?? ''),
            'student_name'    => (string)($certRow['full_name'] ?? $certRow['student_name'] ?? ''),
            'registration_no' => (string)($certRow['registration_no'] ?? ''),
            'enrollment_no'   => (string)($certRow['enrollment_no'] ?? ''),
            'course_name'     => (string)($certRow['course_name'] ?? ''),
            'course_code'     => (string)($certRow['course_code'] ?? ''),
            'grade'           => (string)($certRow['grade'] ?? ''),
            'issue_date'      => (string)($certRow['issue_date'] ?? ''),
            'institute_name'  => (string)($certRow['centre_name'] ?? 'ACESD'),
        ],
        'version_no'         => (int)($published['version_number'] ?? 1),
    ];
}
