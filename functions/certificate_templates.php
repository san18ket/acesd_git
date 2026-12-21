<?php
declare(strict_types=1);

/**
 * Certificate Template Management, Versioning, Validation & Asset Storage
 */

function getCertificateTemplateOriginalHtmlPath(): string
{
    return STORAGE_PATH . DIRECTORY_SEPARATOR . 'certificate_templates' . DIRECTORY_SEPARATOR . 'original_certificate.html';
}

function getCertificatePrivateAssetsDir(): string
{
    $dir = STORAGE_PATH . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'certificate_assets';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Order Allow,Deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
    }
    return $dir;
}

/**
 * Exact historical v1 settings (from original_certificate_v1_archive.html).
 * Used ONLY when rendering locked historical v1 certificate snapshots so issued
 * records remain visually unchanged.
 */
function getCertificateTemplateV1Defaults(): array
{
    return [
        'layout_version'           => 1,
        'base_design'              => 'original_certificate_html_v1',
        // A. Branding & Organization
        'header_logo_asset'        => 'builtin',
        'header_logo_visible'      => true,
        'header_logo_x'            => '92.250',
        'header_logo_y'            => '20.5',
        'header_logo_width'        => '25.5',
        'header_logo_height'       => '20.053',
        'org_name_english'         => 'Association for Computer Education and Skill Development',
        'org_name_hindi'           => 'संगणक शिक्षा एवं कौशल विकास समिती',
        'org_ribbon_bg'            => '#0070A3',
        'org_ribbon_text_color'    => '#ffffff',
        'org_heading_font_size'    => '5.5',
        'org_hindi_font_size'      => '5.15',
        'org_hindi_color'          => '#0070A3',
        'org_reg_line_1'           => 'An autonomous technical training institute registered under Indian trust act 1950 article 29.',
        'org_reg_line_2'           => 'Incorporated under the Ministry of Corporate Affairs, Govt. of India.',
        'org_reg_color'            => '#00638e',
        'org_reg_font_size'        => '3.85',
        // B. Repeating Text Watermark
        'text_watermark_enabled'     => true,
        'text_watermark_text'        => 'ACESD',
        'text_watermark_font_family' => 'Arial, sans-serif',
        'text_watermark_font_size'   => '2.05',
        'text_watermark_font_weight' => '700',
        'text_watermark_color'       => '#536c65',
        'text_watermark_opacity'     => '0.09',
        'text_watermark_spacing_x'   => '9.5',
        'text_watermark_spacing_y'   => '2.65',
        'text_watermark_pos_x'       => '17',
        'text_watermark_pos_y'       => '17',
        'text_watermark_rect_x'      => '18.8',
        'text_watermark_rect_y'      => '18.8',
        'text_watermark_rect_w'      => '172.4',
        'text_watermark_rect_h'      => '259.4',
        // C. Central Logo Watermark
        'logo_watermark_asset'     => 'builtin',
        'logo_watermark_enabled'   => true,
        'logo_watermark_width'     => '108',
        'logo_watermark_height'    => '87.882',
        'logo_watermark_opacity'   => '0.13',
        'logo_watermark_pos_x'     => '51.0',
        'logo_watermark_pos_y'     => '104.559',
        'logo_watermark_grayscale' => false,
        // D. Certificate Static Content & Placeholders
        'label_reg_no'           => 'Reg No. :',
        'label_enroll_no'        => 'Enroll. No. :',
        'label_date'             => 'Date :',
        'label_place'            => 'Place :',
        'default_place'          => 'Nagpur, Maharashtra',
        'date_format'            => 'd F Y',
        'accreditation_heading'  => 'ACCREDITATION',
        'intro_sentence'         => 'The Training Institute ACESD has Examined',
        'student_name_tpl'       => '{{student_name}}',
        'course_completion_line' => 'has completed training in {{course_name}} and passed with',
        'grade_line'             => '{{grade}} Grade.',
        'award_wording_line_1'   => 'Hereby, The Association of Computer Education and Skill',
        'award_wording_line_2'   => 'Development awards this Diploma/Certificate to the ward.',
        'qr_label'               => 'Verify Student Details',
        'director_designation'   => 'Director of ACESD',
        'grading_footer_text'    => 'A+, A indicates excellent performance. B+, B indicates good performance. C+, C indicates satisfactory performance.',
        // E & F. Typography
        'body_font_family'          => "'Times New Roman', Georgia, serif",
        'hindi_font_family'         => "'Nirmala UI', 'Mangal', 'Noto Sans Devanagari', sans-serif",
        'accreditation_font_size'   => '8.2',
        'accreditation_color'       => '#454545',
        'accreditation_stroke'      => '#454545',
        'accreditation_stroke_w'    => '0.14',
        'accreditation_y'           => '112',
        'intro_font_size'           => '5.1',
        'intro_font_weight'         => '700',
        'intro_color'               => '#111111',
        'intro_y'                   => '129',
        'intro_text_length'         => '132',
        'student_name_font_family'  => "'ACESDMedievalSharp', 'MedievalSharp', Georgia, serif",
        'student_name_font_size'    => '11.2',
        'student_name_font_weight'  => '700',
        'student_name_font_style'   => 'normal',
        'student_name_color'        => '#2c2c2c',
        'student_name_align'        => 'middle',
        'student_name_y'            => '146.5',
        'student_name_stroke_w'     => '0.24',
        'student_name_letter_spacing' => '0',
        'course_font_size'          => '5.4',
        'course_color'              => '#111111',
        'course_y'                  => '160',
        'course_text_length'        => '150',
        'grade_y'                   => '169',
        'award_line_1_y'            => '180',
        'award_line_2_y'            => '189',
        'award_text_length'         => '158',
        'meta_font_size'            => '4.1',
        'meta_color'                => '#111111',
        'reg_no_x'                  => '24',
        'reg_no_y'                  => '82',
        'enroll_no_x'               => '24',
        'enroll_no_y'               => '89',
        'date_x'                    => '128',
        'date_y'                    => '82',
        'place_x'                   => '128',
        'place_y'                   => '89',
        // G. Director Signature
        'signature_asset'           => '',
        'signature_enabled'         => true,
        'signature_x'               => '142',
        'signature_y'               => '232',
        'signature_width'           => '36',
        'signature_height'          => '17',
        'signature_line_x1'         => '135',
        'signature_line_x2'         => '185',
        'signature_line_y'          => '251',
        'signature_line_color'      => '#454545',
        'director_label_x'          => '160',
        'director_label_y'          => '257',
        'director_label_font_size'  => '4',
        // H. Border & Layout
        'border_asset'              => 'builtin',
        'border_visible'            => true,
        'border_x'                  => '4.8',
        'border_y'                  => '4.8',
        'border_width'              => '200.4',
        'border_height'             => '287.4',
        'inner_border_visible'      => true,
        'inner_border_x'            => '18.2',
        'inner_border_y'            => '18.2',
        'inner_border_w'            => '173.6',
        'inner_border_h'            => '260.6',
        'inner_border_color'        => '#0070A3',
        'inner_border_width'        => '.48',
        'inner_border_dash'         => '.05 1.05',
        'footer_divider_width'      => '120',
        'footer_divider_y'          => '267',
        'footer_divider_thickness'  => '1',
        'footer_divider_color'      => '#454545',
        'footer_text_y'             => '273.5',
        'footer_text_font_size'     => '3.15',
        'footer_text_length'        => '150',
        'qr_x'                      => '24',
        'qr_y'                      => '222',
        'qr_size'                   => '31',
        'qr_color'                  => '#111111',
        'qr_label_offset_y'         => '3.0',
        'qr_label_text_length'      => '24.297',
        'org_text_length'           => '147',
        'layout_locked'             => true,
    ];
}

/**
 * Canonical approved v2 settings (exact measurements from finalized certificate (1).html).
 */
function getDefaultCertificateTemplateSettings(): array
{
    return [
        'layout_version'           => 2,
        'base_design'              => 'approved_certificate_html_v2',
        // A. Branding & Organization
        'header_logo_asset'        => 'builtin',
        'header_logo_visible'      => true,
        'header_logo_x'            => '92.250',
        'header_logo_y'            => '20.5',
        'header_logo_width'        => '25.5',
        'header_logo_height'       => '20.053',
        'org_name_english'         => 'Association for Computer Education and Skill Development',
        'org_name_hindi'           => 'संगणक शिक्षा एवं कौशल विकास समिती',
        'org_ribbon_bg'            => '#0070A3',
        'org_ribbon_text_color'    => '#ffffff',
        'org_heading_font_size'    => '5.5',
        'org_hindi_font_size'      => '5.15',
        'org_hindi_color'          => '#0070A3',
        'org_reg_line_1'           => 'An autonomous technical training institute registered under Indian trust act 1950 article 29.',
        'org_reg_line_2'           => 'Incorporated under the Ministry of Corporate Affairs, Govt. of India.',
        'org_reg_color'            => '#00638e',
        'org_reg_font_size'        => '3.85',

        // B. Repeating Text Watermark
        'text_watermark_enabled'     => true,
        'text_watermark_text'        => 'ACESD',
        'text_watermark_font_family' => 'Arial, sans-serif',
        'text_watermark_font_size'   => '2.05',
        'text_watermark_font_weight' => '700',
        'text_watermark_color'       => '#536c65',
        'text_watermark_opacity'     => '0.09',
        'text_watermark_spacing_x'   => '9.5',
        'text_watermark_spacing_y'   => '2.65',
        'text_watermark_pos_x'       => '17',
        'text_watermark_pos_y'       => '17',
        'text_watermark_rect_x'      => '16.4',
        'text_watermark_rect_y'      => '17.5',
        'text_watermark_rect_w'      => '177.2',
        'text_watermark_rect_h'      => '262.5',

        // C. Central Logo Watermark
        'logo_watermark_asset'     => 'builtin',
        'logo_watermark_enabled'   => true,
        'logo_watermark_width'     => '108',
        'logo_watermark_height'    => '87.882',
        'logo_watermark_opacity'   => '0.13',
        'logo_watermark_pos_x'     => '51.0',
        'logo_watermark_pos_y'     => '104.559',
        'logo_watermark_grayscale' => false,

        // D. Certificate Static Content & Placeholders
        'label_reg_no'           => 'Reg No. :',
        'label_enroll_no'        => 'Enroll. No. :',
        'label_date'             => 'Date :',
        'label_place'            => 'Place :',
        'default_place'          => 'Nagpur, Maharashtra',
        'date_format'            => 'd F Y',
        'accreditation_heading'  => 'ACCREDITATION',
        'intro_sentence'         => 'The Training Institute ACESD has Examined',
        'student_name_tpl'       => '{{student_name}}',
        'course_completion_line' => 'has completed training in {{course_name}} and passed with',
        'grade_line'             => '{{grade}} Grade.',
        'award_wording_line_1'   => 'Hereby, The Association of Computer Education and Skill',
        'award_wording_line_2'   => 'Development awards this Diploma/Certificate to the ward.',
        'qr_label'               => 'Verify Student Details',
        'director_designation'   => 'Director of ACESD',
        'grading_footer_text'    => 'A+, A indicates excellent performance. B+, B indicates good performance. C+, C indicates satisfactory performance.',

        // E & F. Typography
        'body_font_family'          => "'Times New Roman', Georgia, serif",
        'hindi_font_family'         => "'Nirmala UI', 'Mangal', 'Noto Sans Devanagari', sans-serif",
        'accreditation_font_size'   => '8.5',
        'accreditation_color'       => '#101014',
        'accreditation_stroke'      => '#111111',
        'accreditation_stroke_w'    => '0.22',
        'accreditation_y'           => '118.5',
        'intro_font_size'           => '6.4',
        'intro_font_weight'         => '700',
        'intro_color'               => '#101014',
        'intro_y'                   => '149',
        'intro_text_length'         => '124',
        'student_name_font_family'  => "'ACESDCormorantGaramond', 'Cormorant Garamond', Georgia, serif",
        'student_name_font_size'    => '13.4',
        'student_name_font_weight'  => '700',
        'student_name_font_style'   => 'italic',
        'student_name_color'        => '#000000',
        'student_name_align'        => 'middle',
        'student_name_y'            => '163.6',
        'student_name_stroke_w'     => '0.24',
        'student_name_letter_spacing' => '0.1',
        'course_font_size'          => '6.4',
        'course_color'              => '#101014',
        'course_y'                  => '176',
        'course_text_length'        => '151',
        'grade_y'                   => '185.5',
        'award_line_1_y'            => '195',
        'award_line_2_y'            => '204',
        'award_text_length'         => '160',
        'meta_font_size'            => '4.8',
        'meta_color'                => '#101014',
        'reg_no_x'                  => '23.5',
        'reg_no_y'                  => '88.7',
        'enroll_no_x'               => '23.5',
        'enroll_no_y'               => '96',
        'date_x'                    => '128',
        'date_y'                    => '89.2',
        'place_x'                   => '125',
        'place_y'                   => '97',

        // G. Director Signature
        'signature_asset'           => '',
        'signature_enabled'         => true,
        'signature_x'               => '130.5',
        'signature_y'               => '230.5',
        'signature_width'           => '60',
        'signature_height'          => '22',
        'signature_line_x1'         => '139',
        'signature_line_x2'         => '182',
        'signature_line_y'          => '253.5',
        'signature_line_color'      => '#454545',
        'director_label_x'          => '160.5',
        'director_label_y'          => '260',
        'director_label_font_size'  => '4.8',

        // H. Border & Layout
        'border_asset'              => 'builtin',
        'border_visible'            => true,
        'border_x'                  => '2',
        'border_y'                  => '2',
        'border_width'              => '206',
        'border_height'             => '293',
        'inner_border_visible'      => true,
        'inner_border_x'            => '16',
        'inner_border_y'            => '17',
        'inner_border_w'            => '178',
        'inner_border_h'            => '263.5',
        'inner_border_color'        => '#0070A3',
        'inner_border_width'        => '.48',
        'inner_border_dash'         => '.05 1.05',
        'footer_divider_width'      => '120',
        'footer_divider_y'          => '272.5',
        'footer_divider_thickness'  => '1',
        'footer_divider_color'      => '#454545',
        'footer_text_y'             => '277.5',
        'footer_text_font_size'     => '3.15',
        'footer_text_length'        => '154',
        'qr_x'                      => '23.5',
        'qr_y'                      => '226.5',
        'qr_size'                   => '38',
        'qr_color'                  => '#101014',
        'qr_label_offset_y'         => '0',
        'qr_label_text_length'      => '30',
        'org_text_length'           => '147',
        'layout_locked'             => true,
    ];
}

/**
 * Merge stored template settings onto the matching layout baseline (v1 for locked
 * historical v1 snapshots, approved v2 for current and new templates).
 */
function mergeCertificateTemplateSettingsWithBase(array $stored, string $rowBaseDesign = ''): array
{
    $explicitBase = (string)($stored['base_design'] ?? $rowBaseDesign);
    $explicitVer  = isset($stored['layout_version']) ? (int)$stored['layout_version'] : 0;

    $isLegacyV1 = ($explicitVer === 1)
        || ($explicitBase === 'original_certificate_html_v1' && $explicitVer !== 2)
        || ($explicitVer === 0 && $explicitBase === '' && !isset($stored['border_x']));

    $base = $isLegacyV1 ? getCertificateTemplateV1Defaults() : getDefaultCertificateTemplateSettings();
    return array_merge($base, $stored);
}

function getSupportedCertificatePlaceholders(): array
{
    return [
        '{{student_name}}'   => 'Dynamic Student Full Name',
        '{{registration_no}}' => 'Permanent Registration Number (e.g. E-3865)',
        '{{enrollment_no}}'  => 'Course Enrollment Number (e.g. ACE/2026/PY/08)',
        '{{course_name}}'    => 'Completed Course Title',
        '{{course_code}}'    => 'Configured Course Code (e.g. PY)',
        '{{grade}}'          => 'Approved Assessment Grade (e.g. A+)',
        '{{issue_date}}'     => 'Formatted Certificate Issue Date',
        '{{place}}'          => 'Certificate Issue Place',
        '{{certificate_id}}' => 'Official Certificate ID',
        '{{institute_name}}' => 'Training Institute / Centre Name',
    ];
}

function getAllowedCertificateBodyFonts(): array
{
    return [
        "'Times New Roman', Georgia, serif" => 'Times New Roman / Georgia (Original)',
        'Georgia, serif'                    => 'Georgia Classic Serif',
        'Arial, Helvetica, sans-serif'      => 'Arial Clean Sans',
        "'Palatino Linotype', Georgia, serif" => 'Palatino Linotype',
    ];
}

function getAllowedCertificateStudentFonts(): array
{
    return [
        "'ACESDCormorantGaramond', 'Cormorant Garamond', Georgia, serif" => 'Cormorant Garamond Bold Italic (Approved SIL OFL — Local Host)',
        "'ACESDAlmendra', 'Almendra', Georgia, serif"                    => 'Almendra Bold Italic (Previous SIL OFL Option — Local Host)',
        "'ACESDMedievalSharp', 'MedievalSharp', Georgia, serif"          => 'MedievalSharp (Legacy v1 Snapshot Font — Local Host)',
        "'Times New Roman', Georgia, serif"                              => 'Times New Roman Bold Serif',
        'Georgia, serif'                                                 => 'Georgia Classic Serif',
    ];
}

function getAllowedCertificateWatermarkFonts(): array
{
    return [
        'Arial, sans-serif'                 => 'Arial, sans-serif (Original)',
        "'Times New Roman', Georgia, serif" => 'Times New Roman, serif',
        'monospace'                         => 'Monospace',
    ];
}

function getAllowedCertificateDateFormats(): array
{
    return [
        'd F Y'   => '12 November 2024 (Original)',
        'F d, Y'  => 'November 12, 2024',
        'd M Y'   => '12 Nov 2024',
        'd/m/Y'   => '12/11/2024',
        'd-m-Y'   => '12-11-2024',
        'Y-m-d'   => '2024-11-12',
    ];
}

/**
 * Validate template string contains no HTML/PHP/JS injection or unsupported {{placeholders}}.
 */
function validateCertificateTemplateTextField(string $fieldLabel, string $value): ?string
{
    if (preg_match('/<\?|<script|<\/script|javascript:|on\w+\s*=|[<>]/i', $value)) {
        return "{$fieldLabel} contains disallowed HTML, script, or angle-bracket characters.";
    }
    if (preg_match_all('/\{\{\s*([^}]*)\s*\}\}/', $value, $matches)) {
        $allowed = array_keys(getSupportedCertificatePlaceholders());
        foreach ($matches[0] as $i => $full) {
            $norm = '{{' . trim((string)$matches[1][$i]) . '}}';
            if (!in_array($norm, $allowed, true)) {
                return "{$fieldLabel} uses unsupported placeholder: {$full}";
            }
        }
    }
    if (str_contains($value, '{{') || str_contains($value, '}}')) {
        // Check balanced placeholder syntax
        $stripped = preg_replace('/\{\{\s*[a-z_]+\s*\}\}/', '', $value);
        if (str_contains((string)$stripped, '{{') || str_contains((string)$stripped, '}}')) {
            return "{$fieldLabel} contains malformed placeholder braces.";
        }
    }
    return null;
}

function sanitizeCertColor(mixed $val, string $fallback): string
{
    $v = trim((string)($val ?? ''));
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) ? $v : $fallback;
}

function sanitizeCertFloat(mixed $val, float $min, float $max, string $fallback, int $decimals = 3): string
{
    $raw = trim((string)($val ?? ''));
    if ($raw === '' || !is_numeric($raw)) {
        return $fallback;
    }
    $num = max($min, min($max, (float)$raw));
    $fmt = number_format($num, $decimals, '.', '');
    if (str_contains($fmt, '.')) {
        $fmt = rtrim(rtrim($fmt, '0'), '.');
    }
    return $fmt === '' ? '0' : $fmt;
}

function sanitizeCertAssetRef(mixed $val, string $assetType, string $fallback): string
{
    $v = trim((string)($val ?? ''));
    if ($v === '' || $v === 'builtin') {
        return $v === '' && $assetType === 'signature' ? '' : ($v ?: $fallback);
    }
    if (preg_match('/^asset:([0-9a-f\-]{36})$/i', $v, $m)) {
        $pdo = getPdo();
        $stmt = $pdo->prepare('SELECT `asset_uuid` FROM `certificate_template_assets` WHERE `asset_uuid` = :u AND `asset_type` = :t LIMIT 1');
        $stmt->execute([':u' => strtolower($m[1]), ':t' => $assetType]);
        if ($stmt->fetchColumn()) {
            return 'asset:' . strtolower($m[1]);
        }
    }
    return $fallback;
}

/**
 * Sanitize and validate full template configuration payload.
 * Returns ['valid' => bool, 'settings' => array, 'errors' => string[]].
 */
function sanitizeAndValidateCertificateTemplateSettings(array $raw, ?array $base = null): array
{
    $defaults = getDefaultCertificateTemplateSettings();
    $cur      = $base !== null ? array_merge($defaults, $base) : $defaults;
    $errors   = [];
    $out      = $cur;

    $layoutLocked = !isset($raw['layout_locked']) ? (bool)($cur['layout_locked'] ?? true) : (!empty($raw['layout_locked']) && (string)$raw['layout_locked'] !== '0');
    $out['layout_locked'] = $layoutLocked;

    // Asset refs
    if (array_key_exists('header_logo_asset', $raw)) {
        $out['header_logo_asset'] = sanitizeCertAssetRef($raw['header_logo_asset'], 'header_logo', (string)$cur['header_logo_asset']);
    }
    if (array_key_exists('logo_watermark_asset', $raw)) {
        $out['logo_watermark_asset'] = sanitizeCertAssetRef($raw['logo_watermark_asset'], 'watermark_logo', (string)$cur['logo_watermark_asset']);
    }
    if (array_key_exists('border_asset', $raw)) {
        $out['border_asset'] = sanitizeCertAssetRef($raw['border_asset'], 'border', (string)$cur['border_asset']);
    }
    if (array_key_exists('signature_asset', $raw)) {
        $sigRaw = trim((string)$raw['signature_asset']);
        $out['signature_asset'] = $sigRaw === '' ? '' : sanitizeCertAssetRef($sigRaw, 'signature', (string)$cur['signature_asset']);
    }

    // Booleans
    $boolFields = [
        'header_logo_visible', 'text_watermark_enabled', 'logo_watermark_enabled',
        'logo_watermark_grayscale', 'signature_enabled', 'border_visible', 'inner_border_visible',
    ];
    foreach ($boolFields as $bf) {
        if (array_key_exists($bf, $raw)) {
            $out[$bf] = !empty($raw[$bf]) && (string)$raw[$bf] !== '0' && (string)$raw[$bf] !== 'false';
        }
    }

    // Text fields with placeholder + injection validation
    $textFields = [
        'org_name_english'       => ['English Organization Name', 180, true],
        'org_name_hindi'         => ['Hindi Organization Name', 180, false],
        'org_reg_line_1'         => ['Registration Info Line 1', 220, false],
        'org_reg_line_2'         => ['Registration Info Line 2', 220, false],
        'text_watermark_text'    => ['Repeating Watermark Text', 30, false],
        'label_reg_no'           => ['Registration No. Label', 40, false],
        'label_enroll_no'        => ['Enrollment No. Label', 40, false],
        'label_date'             => ['Date Label', 40, false],
        'label_place'            => ['Place Label', 40, false],
        'default_place'          => ['Default Place', 120, false],
        'accreditation_heading'  => ['Accreditation Heading', 80, true],
        'intro_sentence'         => ['Introductory Sentence', 180, true],
        'student_name_tpl'       => ['Student Name Placeholder', 80, true],
        'course_completion_line' => ['Course Completion Sentence', 240, true],
        'grade_line'             => ['Grade Wording', 120, true],
        'award_wording_line_1'   => ['Award Wording Line 1', 220, false],
        'award_wording_line_2'   => ['Award Wording Line 2', 220, false],
        'qr_label'               => ['QR Code Label', 80, false],
        'director_designation'   => ['Director Designation', 100, false],
        'grading_footer_text'    => ['Grading Footer Text', 300, false],
    ];
    foreach ($textFields as $key => [$label, $maxLen, $required]) {
        if (array_key_exists($key, $raw)) {
            $val = trim((string)$raw[$key]);
            if ($required && $val === '') {
                $errors[] = "{$label} is required.";
            }
            if (mb_strlen($val) > $maxLen) {
                $val = mb_substr($val, 0, $maxLen);
            }
            if ($err = validateCertificateTemplateTextField($label, $val)) {
                $errors[] = $err;
            } else {
                // Canonicalize valid {{ placeholder }} spacing
                $val = (string)preg_replace('/\{\{\s*([a-z_]+)\s*\}\}/', '{{$1}}', $val);
                $out[$key] = $val;
            }
        }
    }

    // Colors
    $colorMap = [
        'org_ribbon_bg', 'org_ribbon_text_color', 'org_hindi_color', 'org_reg_color',
        'text_watermark_color', 'accreditation_color', 'intro_color', 'student_name_color',
        'course_color', 'meta_color', 'signature_line_color', 'inner_border_color', 'footer_divider_color',
    ];
    foreach ($colorMap as $ck) {
        if (array_key_exists($ck, $raw)) {
            $out[$ck] = sanitizeCertColor($raw[$ck], (string)$defaults[$ck]);
        }
    }

    // Selects (fonts, date format, align, weight)
    if (array_key_exists('date_format', $raw)) {
        $df = trim((string)$raw['date_format']);
        if (array_key_exists($df, getAllowedCertificateDateFormats())) {
            $out['date_format'] = $df;
        }
    }
    if (array_key_exists('body_font_family', $raw)) {
        $bf = trim((string)$raw['body_font_family']);
        if (array_key_exists($bf, getAllowedCertificateBodyFonts())) {
            $out['body_font_family'] = $bf;
        }
    }
    if (array_key_exists('student_name_font_family', $raw)) {
        $sf = trim((string)$raw['student_name_font_family']);
        if (array_key_exists($sf, getAllowedCertificateStudentFonts())) {
            $out['student_name_font_family'] = $sf;
            if (str_contains($sf, 'CormorantGaramond')) {
                $out['student_name_font_style'] = 'italic';
                $out['student_name_stroke_w'] = '0.24';
                $out['student_name_letter_spacing'] = '0.1';
            } elseif (str_contains($sf, 'Almendra')) {
                $out['student_name_font_style'] = 'italic';
                $out['student_name_stroke_w'] = '0';
                $out['student_name_letter_spacing'] = '0';
            } else {
                $out['student_name_font_style'] = 'normal';
                $out['student_name_stroke_w'] = str_contains($sf, 'MedievalSharp') ? '0.24' : '0';
                $out['student_name_letter_spacing'] = '0';
            }
        }
    }
    if (array_key_exists('text_watermark_font_family', $raw)) {
        $wf = trim((string)$raw['text_watermark_font_family']);
        if (array_key_exists($wf, getAllowedCertificateWatermarkFonts())) {
            $out['text_watermark_font_family'] = $wf;
        }
    }
    if (array_key_exists('text_watermark_font_weight', $raw)) {
        $out['text_watermark_font_weight'] = in_array((string)$raw['text_watermark_font_weight'], ['400', '600', '700', '800'], true)
            ? (string)$raw['text_watermark_font_weight']
            : $defaults['text_watermark_font_weight'];
    }
    if (array_key_exists('student_name_font_weight', $raw)) {
        $out['student_name_font_weight'] = in_array((string)$raw['student_name_font_weight'], ['400', '600', '700', '900'], true)
            ? (string)$raw['student_name_font_weight']
            : $defaults['student_name_font_weight'];
    }
    if (array_key_exists('student_name_align', $raw)) {
        $out['student_name_align'] = in_array((string)$raw['student_name_align'], ['start', 'middle', 'end'], true)
            ? (string)$raw['student_name_align']
            : 'middle';
    }
    if (array_key_exists('inner_border_dash', $raw)) {
        $dash = trim((string)$raw['inner_border_dash']);
        if (preg_match('/^[0-9.\s]{1,24}$/', $dash)) {
            $out['inner_border_dash'] = $dash;
        }
    }

    // Always-editable numeric sizes/opacities/signature dimensions
    $floatBounds = [
        'org_heading_font_size'   => [3.0, 9.0, 2],
        'org_hindi_font_size'     => [3.0, 9.0, 2],
        'org_reg_font_size'       => [2.2, 6.5, 2],
        'text_watermark_font_size' => [1.0, 8.0, 2],
        'text_watermark_opacity'  => [0.02, 0.35, 2],
        'text_watermark_spacing_x' => [4.0, 40.0, 2],
        'text_watermark_spacing_y' => [1.5, 30.0, 2],
        'text_watermark_pos_x'    => [10.0, 50.0, 2],
        'text_watermark_pos_y'    => [10.0, 50.0, 2],
        'logo_watermark_width'    => [20.0, 160.0, 3],
        'logo_watermark_height'   => [20.0, 160.0, 3],
        'logo_watermark_opacity'  => [0.02, 0.45, 2],
        'logo_watermark_pos_x'    => [15.0, 160.0, 3],
        'logo_watermark_pos_y'    => [30.0, 220.0, 3],
        'header_logo_width'       => [10.0, 70.0, 3],
        'header_logo_height'      => [10.0, 50.0, 3],
        'accreditation_font_size' => [5.0, 13.0, 2],
        'intro_font_size'         => [3.5, 8.5, 2],
        'student_name_font_size'  => [7.0, 16.0, 2],
        'course_font_size'        => [3.5, 8.5, 2],
        'meta_font_size'          => [2.8, 6.5, 2],
        'signature_width'         => [14.0, 75.0, 2],
        'signature_height'        => [6.0, 40.0, 2],
        'signature_x'             => [110.0, 175.0, 2],
        'signature_y'             => [210.0, 250.0, 2],
        'inner_border_width'      => [0.1, 2.0, 2],
        'footer_divider_width'    => [40.0, 170.0, 1],
        'footer_divider_thickness' => [0.2, 3.0, 2],
    ];
    foreach ($floatBounds as $fk => [$min, $max, $dec]) {
        if (array_key_exists($fk, $raw)) {
            $out[$fk] = sanitizeCertFloat($raw[$fk], $min, $max, (string)$defaults[$fk], $dec);
        }
    }

    // Coordinates locked by default unless intentionally unlocked
    $lockedBounds = [
        'header_logo_x'   => [20.0, 165.0, 3],
        'header_logo_y'   => [18.5, 36.0, 3],
        'student_name_y'  => [132.0, 170.0, 2],
        'qr_x'            => [20.0, 165.0, 2],
        'qr_y'            => [200.0, 245.0, 2],
        'qr_size'         => [18.0, 46.0, 2],
    ];
    foreach ($lockedBounds as $lk => [$min, $max, $dec]) {
        if ($layoutLocked) {
            // Keep locked value from base/default unless restoring
            $out[$lk] = (string)($cur[$lk] ?? $defaults[$lk]);
        } elseif (array_key_exists($lk, $raw)) {
            $out[$lk] = sanitizeCertFloat($raw[$lk], $min, $max, (string)$defaults[$lk], $dec);
        }
    }

    return [
        'valid'    => empty($errors),
        'settings' => $out,
        'errors'   => $errors,
    ];
}

function getPublishedCertificateTemplate(?PDO $pdo = null): array
{
    $pdo = $pdo ?? getPdo();
    try {
        $stmt = $pdo->query("
            SELECT `id`, `version_number`, `version_label`, `status`, `base_design`, `settings_json`, `notes`, `published_at`, `created_at`
            FROM `certificate_template_versions`
            WHERE `status` = 'published'
            ORDER BY `published_at` DESC, `id` DESC
            LIMIT 1
        ");
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if ($row) {
            $decoded = json_decode((string)$row['settings_json'], true);
            $row['settings'] = is_array($decoded)
                ? mergeCertificateTemplateSettingsWithBase($decoded, (string)($row['base_design'] ?? ''))
                : getDefaultCertificateTemplateSettings();
            return $row;
        }
    } catch (Throwable $e) {
        logAppError('getPublishedCertificateTemplate error: ' . $e->getMessage());
    }
    return [
        'id'             => 0,
        'version_number' => 2,
        'version_label'  => 'Approved ACESD Design v2',
        'status'         => 'published',
        'base_design'    => 'approved_certificate_html_v2',
        'settings'       => getDefaultCertificateTemplateSettings(),
        'published_at'   => null,
        'created_at'     => null,
    ];
}

function getDraftCertificateTemplate(?PDO $pdo = null): array
{
    $pdo = $pdo ?? getPdo();
    try {
        $stmt = $pdo->query("
            SELECT `id`, `version_number`, `version_label`, `status`, `base_design`, `settings_json`, `notes`, `created_at`
            FROM `certificate_template_versions`
            WHERE `status` = 'draft'
            ORDER BY `id` DESC
            LIMIT 1
        ");
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if ($row) {
            $decoded = json_decode((string)$row['settings_json'], true);
            $row['settings'] = is_array($decoded)
                ? mergeCertificateTemplateSettingsWithBase($decoded, (string)($row['base_design'] ?? ''))
                : getDefaultCertificateTemplateSettings();
            return $row;
        }
    } catch (Throwable $e) {
        logAppError('getDraftCertificateTemplate error: ' . $e->getMessage());
    }
    return getPublishedCertificateTemplate($pdo);
}

function listCertificateTemplateVersions(int $limit = 30, ?PDO $pdo = null): array
{
    $pdo = $pdo ?? getPdo();
    $limit = max(1, min(100, $limit));
    $stmt = $pdo->prepare("
        SELECT v.`id`, v.`version_number`, v.`version_label`, v.`status`, v.`notes`, v.`published_at`, v.`created_at`,
               c.`name` AS creator_name, p.`name` AS publisher_name
        FROM `certificate_template_versions` v
        LEFT JOIN `users` c ON c.`id` = v.`created_by`
        LEFT JOIN `users` p ON p.`id` = v.`published_by`
        ORDER BY v.`version_number` DESC, v.`id` DESC
        LIMIT :lim
    ");
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function saveCertificateTemplateDraft(array $input, int $adminId, string $label = '', string $notes = ''): array
{
    $pdo = getPdo();
    $current = getDraftCertificateTemplate($pdo);
    $check   = sanitizeAndValidateCertificateTemplateSettings($input, $current['settings'] ?? null);
    if (empty($check['valid'])) {
        return ['success' => false, 'message' => implode(' ', $check['errors']), 'errors' => $check['errors']];
    }

    $json = json_encode($check['settings'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $cleanLabel = mb_substr(trim($label) !== '' ? trim($label) : 'Draft Template', 0, 150);
    $cleanNotes = mb_substr(trim($notes), 0, 500);
    $baseDesign = (string)($check['settings']['base_design'] ?? 'approved_certificate_html_v2');

    $pdo->beginTransaction();
    try {
        // Update existing open draft in-place if unpublished, or insert next version number
        $existingDraft = $pdo->query("SELECT `id`, `version_number` FROM `certificate_template_versions` WHERE `status` = 'draft' ORDER BY `id` DESC LIMIT 1 FOR UPDATE")->fetch(PDO::FETCH_ASSOC);
        if ($existingDraft) {
            $pdo->prepare("
                UPDATE `certificate_template_versions`
                SET `version_label` = :lbl, `base_design` = :bd, `settings_json` = :json, `notes` = :notes, `created_by` = :aid
                WHERE `id` = :id
            ")->execute([
                ':lbl'   => $cleanLabel,
                ':bd'    => $baseDesign,
                ':json'  => $json,
                ':notes' => $cleanNotes !== '' ? $cleanNotes : null,
                ':aid'   => $adminId > 0 ? $adminId : null,
                ':id'    => (int)$existingDraft['id'],
            ]);
            $vid = (int)$existingDraft['id'];
            $vno = (int)$existingDraft['version_number'];
        } else {
            $maxV = (int)$pdo->query("SELECT COALESCE(MAX(`version_number`), 0) FROM `certificate_template_versions` FOR UPDATE")->fetchColumn();
            $vno  = $maxV + 1;
            $pdo->prepare("
                INSERT INTO `certificate_template_versions`
                (`version_number`, `version_label`, `status`, `base_design`, `settings_json`, `notes`, `created_by`)
                VALUES
                (:vno, :lbl, 'draft', :bd, :json, :notes, :aid)
            ")->execute([
                ':vno'   => $vno,
                ':lbl'   => $cleanLabel,
                ':bd'    => $baseDesign,
                ':json'  => $json,
                ':notes' => $cleanNotes !== '' ? $cleanNotes : null,
                ':aid'   => $adminId > 0 ? $adminId : null,
            ]);
            $vid = (int)$pdo->lastInsertId();
        }
        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('certificate_template_draft_saved', 'certificate_template', $vid, "Saved certificate template draft (Version {$vno}).", $adminId);
        }
        return [
            'success'        => true,
            'message'        => "Draft saved (Version v{$vno}). Official certificates remain unaffected until published.",
            'version_id'     => $vid,
            'version_number' => $vno,
            'settings'       => $check['settings'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('saveCertificateTemplateDraft failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to save template draft.'];
    }
}

function publishCertificateTemplate(array $input, int $adminId, string $label = '', string $notes = ''): array
{
    $pdo = getPdo();
    $current = getDraftCertificateTemplate($pdo);
    $check   = sanitizeAndValidateCertificateTemplateSettings($input, $current['settings'] ?? null);
    if (empty($check['valid'])) {
        return ['success' => false, 'message' => implode(' ', $check['errors']), 'errors' => $check['errors']];
    }

    // Ensure essential placeholders remain intact before publishing
    $s = $check['settings'];
    if (!str_contains((string)$s['student_name_tpl'], '{{student_name}}')) {
        return ['success' => false, 'message' => 'Student Name field must include the {{student_name}} placeholder before publishing.'];
    }
    if (!str_contains((string)$s['course_completion_line'], '{{course_name}}')) {
        return ['success' => false, 'message' => 'Course completion line must include {{course_name}} before publishing.'];
    }

    $json = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $cleanLabel = mb_substr(trim($label) !== '' ? trim($label) : 'Published Template', 0, 150);
    $cleanNotes = mb_substr(trim($notes), 0, 500);
    $baseDesign = (string)($s['base_design'] ?? 'approved_certificate_html_v2');

    $pdo->beginTransaction();
    try {
        // Archive previously published & draft versions (keeping full immutable history)
        $pdo->exec("UPDATE `certificate_template_versions` SET `status` = 'archived' WHERE `status` IN ('published','draft')");
        $maxV = (int)$pdo->query("SELECT COALESCE(MAX(`version_number`), 0) FROM `certificate_template_versions` FOR UPDATE")->fetchColumn();
        $vno  = $maxV + 1;

        $pdo->prepare("
            INSERT INTO `certificate_template_versions`
            (`version_number`, `version_label`, `status`, `base_design`, `settings_json`, `notes`, `created_by`, `published_by`, `published_at`)
            VALUES
            (:vno, :lbl, 'published', :bd, :json, :notes, :aid1, :aid2, NOW())
        ")->execute([
            ':vno'   => $vno,
            ':lbl'   => $cleanLabel === 'Published Template' ? "Published Template v{$vno}" : $cleanLabel,
            ':bd'    => $baseDesign,
            ':json'  => $json,
            ':notes' => $cleanNotes !== '' ? $cleanNotes : null,
            ':aid1'  => $adminId > 0 ? $adminId : null,
            ':aid2'  => $adminId > 0 ? $adminId : null,
        ]);
        $vid = (int)$pdo->lastInsertId();

        $pdo->prepare("
            INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_by`)
            VALUES ('cert_template_published_id', :val, :uid)
            ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_by` = VALUES(`updated_by`)
        ")->execute([':val' => (string)$vid, ':uid' => $adminId > 0 ? $adminId : null]);

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('certificate_template_published', 'certificate_template', $vid, "Published certificate template Version {$vno}.", $adminId);
        }
        return [
            'success'        => true,
            'message'        => "Certificate template Version v{$vno} published! New certificates will use this template.",
            'version_id'     => $vid,
            'version_number' => $vno,
            'settings'       => $s,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('publishCertificateTemplate failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to publish certificate template.'];
    }
}

function resetCertificateTemplateToOriginal(int $adminId, bool $publishImmediately = false): array
{
    $defaults = getDefaultCertificateTemplateSettings();
    $label    = 'Approved ACESD Design v2';
    $notes    = 'Reset to final approved certificate (1).html master layout and Almendra Bold Italic student name typography';
    if ($publishImmediately) {
        return publishCertificateTemplate($defaults, $adminId, $label, $notes);
    }
    return saveCertificateTemplateDraft($defaults, $adminId, $label . ' (Draft)', $notes);
}

function restoreCertificateTemplateVersion(int $versionId, int $adminId, bool $publishImmediately = false): array
{
    if ($versionId <= 0) {
        return ['success' => false, 'message' => 'Invalid template version.'];
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare("SELECT * FROM `certificate_template_versions` WHERE `id` = :id LIMIT 1");
    $stmt->execute([':id' => $versionId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['success' => false, 'message' => 'Requested template version was not found.'];
    }
    $decoded = json_decode((string)$row['settings_json'], true);
    if (!is_array($decoded)) {
        return ['success' => false, 'message' => 'Stored template configuration is invalid.'];
    }
    $settings = mergeCertificateTemplateSettingsWithBase($decoded, (string)($row['base_design'] ?? ''));
    $label    = 'Restored from v' . (int)$row['version_number'] . (!empty($row['version_label']) ? (' (' . $row['version_label'] . ')') : '');
    $notes    = 'Restored from template version #' . (int)$row['version_number'];

    if ($publishImmediately) {
        return publishCertificateTemplate($settings, $adminId, $label, $notes);
    }
    return saveCertificateTemplateDraft($settings, $adminId, $label, $notes);
}

/**
 * Store uploaded template asset securely outside webroot HTTP access (never overwrites existing files).
 */
function uploadCertificateTemplateAsset(string $assetType, array $file, int $adminId): array
{
    $allowedTypes = ['header_logo', 'watermark_logo', 'border', 'signature'];
    if (!in_array($assetType, $allowedTypes, true)) {
        return ['success' => false, 'message' => 'Invalid certificate asset category.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name'])) {
        return ['success' => false, 'message' => 'Please select a valid image file to upload.'];
    }

    $maxBytes = ($assetType === 'signature') ? (2 * 1024 * 1024) : (5 * 1024 * 1024);
    $maxLabel = ($assetType === 'signature') ? '2 MB' : '5 MB';
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        return ['success' => false, 'message' => "Image size must be between 1 byte and {$maxLabel}."];
    }

    $origName = basename((string)($file['name'] ?? 'asset'));
    if (preg_match('/\.(php|phtml|phar|exe|js|html?|svg)\b/i', $origName)) {
        return ['success' => false, 'message' => 'Only raster PNG, JPG, or WEBP images are allowed for certificate assets.'];
    }
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $extMap = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];
    if (!isset($extMap[$ext])) {
        return ['success' => false, 'message' => 'Unsupported file type. Allowed formats: PNG, JPG, WEBP.'];
    }

    $tmpPath = (string)$file['tmp_name'];
    $finfo   = new finfo(FILEINFO_MIME_TYPE);
    $mime    = strtolower((string)$finfo->file($tmpPath));
    $mimeToExt = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    if (!isset($mimeToExt[$mime])) {
        return ['success' => false, 'message' => 'Uploaded file MIME type does not match a valid raster image.'];
    }

    $imgInfo = @getimagesize($tmpPath);
    if (!$imgInfo || (int)$imgInfo[0] < 16 || (int)$imgInfo[1] < 16 || (int)$imgInfo[0] > 6000 || (int)$imgInfo[1] > 6000) {
        return ['success' => false, 'message' => 'Image dimensions must be between 16x16 px and 6000x6000 px.'];
    }

    $safeExt  = $mimeToExt[$mime];
    $uuidBytes = random_bytes(16);
    $uuidBytes[6] = chr((ord($uuidBytes[6]) & 0x0f) | 0x40);
    $uuidBytes[8] = chr((ord($uuidBytes[8]) & 0x3f) | 0x80);
    $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($uuidBytes), 4));

    $storageFilename = $assetType . '_' . bin2hex(random_bytes(12)) . '.' . $safeExt;
    $destDir  = getCertificatePrivateAssetsDir();
    $destPath = $destDir . DIRECTORY_SEPARATOR . $storageFilename;

    if (!@move_uploaded_file($tmpPath, $destPath)) {
        return ['success' => false, 'message' => 'Unable to store uploaded certificate image safely.'];
    }
    $sha = (string)hash_file('sha256', $destPath);

    $pdo = getPdo();
    try {
        $pdo->prepare("
            INSERT INTO `certificate_template_assets`
            (`asset_uuid`, `asset_type`, `original_name`, `storage_filename`, `mime_type`, `file_size`, `width`, `height`, `sha256`, `is_active`, `uploaded_by`)
            VALUES
            (:uuid, :type, :orig, :fn, :mime, :sz, :w, :h, :sha, 1, :uid)
        ")->execute([
            ':uuid' => $uuid,
            ':type' => $assetType,
            ':orig' => mb_substr($origName, 0, 250),
            ':fn'   => $storageFilename,
            ':mime' => $mime,
            ':sz'   => $size,
            ':w'    => (int)$imgInfo[0],
            ':h'    => (int)$imgInfo[1],
            ':sha'  => $sha,
            ':uid'  => $adminId > 0 ? $adminId : null,
        ]);
        $assetId = (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        @unlink($destPath);
        logAppError('uploadCertificateTemplateAsset DB insert failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to record uploaded image metadata.'];
    }

    if (function_exists('logAdminActivity')) {
        logAdminActivity('certificate_asset_uploaded', 'certificate_asset', $assetId, "Uploaded {$assetType} asset ({$uuid}).", $adminId);
    }

    return [
        'success'   => true,
        'message'   => 'Image uploaded cleanly.',
        'asset_id'  => $assetId,
        'asset_ref' => 'asset:' . $uuid,
        'asset_uuid' => $uuid,
        'width'      => (int)$imgInfo[0],
        'height'     => (int)$imgInfo[1],
    ];
}

/**
 * Recommended Director signature dimensions (mm) and validation bounds.
 */
const ACESD_SIG_RECOMMENDED_WIDTH  = 60.0;
const ACESD_SIG_RECOMMENDED_HEIGHT = 22.0;
const ACESD_SIG_MIN_WIDTH          = 14.0;
const ACESD_SIG_MAX_WIDTH          = 75.0;
const ACESD_SIG_MIN_HEIGHT         = 6.0;
const ACESD_SIG_MAX_HEIGHT         = 40.0;

/**
 * Calculates safe centered placement of the director signature relative to the signature line.
 * Prevents overlapping the inner border, QR code, award text, signature line, or director label.
 */
function calculateDirectorSignaturePlacement(float $width, float $height, array $tplSettings): array
{
    if (!is_finite($width) || $width < ACESD_SIG_MIN_WIDTH || $width > ACESD_SIG_MAX_WIDTH) {
        return ['valid' => false, 'error' => 'Signature width must be between 14 mm and 75 mm.'];
    }
    if (!is_finite($height) || $height < ACESD_SIG_MIN_HEIGHT || $height > ACESD_SIG_MAX_HEIGHT) {
        return ['valid' => false, 'error' => 'Signature height must be between 6 mm and 40 mm.'];
    }

    $lineX1      = (float)($tplSettings['signature_line_x1'] ?? 139.0);
    $lineX2      = (float)($tplSettings['signature_line_x2'] ?? 182.0);
    $lineY       = (float)($tplSettings['signature_line_y'] ?? 253.5);
    $innerX      = (float)($tplSettings['inner_border_x'] ?? 16.0);
    $innerW      = (float)($tplSettings['inner_border_w'] ?? 178.0);
    $qrX         = (float)($tplSettings['qr_x'] ?? 23.5);
    $qrSize      = (float)($tplSettings['qr_size'] ?? 38.0);
    $awardLine2Y = (float)($tplSettings['award_line_2_y'] ?? 204.0);

    $centerX     = ($lineX1 + $lineX2) / 2.0;
    $rightLimit  = ($innerX + $innerW) - 1.5; // Keep safe margin inside inner border
    $leftLimit   = ($qrX + $qrSize) + 4.0;    // Keep clear gap from QR code
    $topLimit    = $awardLine2Y + 6.0;        // Keep clear gap below award wording
    $bottomLimit = $lineY - 1.0;              // Sit 1 mm cleanly above signature line

    $x = $centerX - ($width / 2.0);
    $clampedRight = false;
    if ($x + $width > $rightLimit) {
        $x = $rightLimit - $width;
        $clampedRight = true;
    }
    if ($x < $leftLimit) {
        return ['valid' => false, 'error' => 'Signature width is too large and would overlap the QR code or border.'];
    }

    $y = $bottomLimit - $height;
    if ($y < $topLimit) {
        return ['valid' => false, 'error' => 'Signature height is too tall and would overlap certificate text above.'];
    }
    if ($y < 210.0 || $y > 250.0) {
        return ['valid' => false, 'error' => 'Signature placement falls outside safe vertical boundaries.'];
    }

    return [
        'valid'         => true,
        'error'         => '',
        'width'         => round($width, 2),
        'height'        => round($height, 2),
        'x'             => round($x, 2),
        'y'             => round($y, 2),
        'center_x'      => round($centerX, 2),
        'line_y'        => round($lineY, 2),
        'clamped_right' => $clampedRight,
    ];
}

/**
 * Safely trims transparent outer padding from a PNG signature in memory (never modifies disk file).
 * Preserves actual ink strokes with a small transparent safety margin and keeps original aspect ratio.
 */
function trimTransparentSignaturePngToBytes(string $diskPath, string $mime): ?string
{
    if ($mime !== 'image/png' || !function_exists('imagecreatefrompng') || !function_exists('imagepng')) {
        return null;
    }
    $src = @imagecreatefrompng($diskPath);
    if (!$src) {
        return null;
    }
    $w = imagesx($src);
    $h = imagesy($src);
    if ($w < 16 || $h < 16) {
        imagedestroy($src);
        return null;
    }

    $minX = $w;
    $minY = $h;
    $maxX = -1;
    $maxY = -1;
    $hasTransparency = false;

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $rgba  = imagecolorat($src, $x, $y);
            $alpha = ($rgba >> 24) & 0x7F; // 0 = opaque, 127 = fully transparent
            if ($alpha >= 122) {
                $hasTransparency = true;
            } else {
                if ($x < $minX) $minX = $x;
                if ($y < $minY) $minY = $y;
                if ($x > $maxX) $maxX = $x;
                if ($y > $maxY) $maxY = $y;
            }
        }
    }

    if (!$hasTransparency || $maxX < $minX || $maxY < $minY) {
        imagedestroy($src);
        return null;
    }

    // Keep 2 px safety margin around actual strokes so anti-aliased edges are never clipped
    $pad  = 2;
    $cropX = max(0, $minX - $pad);
    $cropY = max(0, $minY - $pad);
    $cropW = min($w - $cropX, ($maxX - $minX + 1) + ($pad * 2));
    $cropH = min($h - $cropY, ($maxY - $minY + 1) + ($pad * 2));

    // Skip if negligible padding (< 4 px trimmed on both axes)
    if (($w - $cropW) < 4 && ($h - $cropH) < 4) {
        imagedestroy($src);
        return null;
    }

    $dst = imagecreatetruecolor($cropW, $cropH);
    if (!$dst) {
        imagedestroy($src);
        return null;
    }
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefilledrectangle($dst, 0, 0, $cropW, $cropH, $transparent);
    imagecopy($dst, $src, 0, 0, $cropX, $cropY, $cropW, $cropH);

    ob_start();
    $ok = imagepng($dst, null, 6);
    $bytes = $ok ? (string)ob_get_clean() : '';
    if (!$ok) {
        ob_end_clean();
    }
    imagedestroy($dst);
    imagedestroy($src);

    return ($bytes !== '') ? $bytes : null;
}

/**
 * Publishes a new template version updating ONLY the Director Signature asset & flag.
 * Archives the prior version and never deletes historical asset files or alters issued snapshots.
 */
function updateDirectorSignatureSettings(string $assetRefOrUuid, bool $enabled, int $adminId, string $note = ''): array
{
    $published = getPublishedCertificateTemplate();
    $settings  = is_array($published['settings'] ?? null) ? $published['settings'] : getDefaultCertificateTemplateSettings();

    $raw = trim($assetRefOrUuid);
    if ($raw !== '') {
        $uuid = str_starts_with($raw, 'asset:') ? substr($raw, 6) : $raw;
        $asset = getCertificateTemplateAssetByUuid($uuid);
        if (!$asset || ($asset['asset_type'] ?? '') !== 'signature') {
            return ['success' => false, 'message' => 'Please upload a valid signature image.'];
        }
        $settings['signature_asset']   = 'asset:' . (string)$asset['asset_uuid'];
        $settings['signature_enabled'] = $enabled;
        // Re-center signature using existing dimensions safely
        $curW = (float)($settings['signature_width'] ?? ACESD_SIG_RECOMMENDED_WIDTH);
        $curH = (float)($settings['signature_height'] ?? ACESD_SIG_RECOMMENDED_HEIGHT);
        $pos  = calculateDirectorSignaturePlacement($curW, $curH, $settings);
        if (!empty($pos['valid'])) {
            $settings['signature_width']  = (string)$pos['width'];
            $settings['signature_height'] = (string)$pos['height'];
            $settings['signature_x']      = (string)$pos['x'];
            $settings['signature_y']      = (string)$pos['y'];
        }
    } else {
        $settings['signature_asset']   = '';
        $settings['signature_enabled'] = false;
    }

    $label = $raw !== '' ? 'Director Signature Updated' : 'Director Signature Removed';
    $auditNote = $note !== '' ? $note : ($raw !== '' ? 'Updated authorized director facsimile signature.' : 'Removed active director signature from future certificates.');
    $res = publishCertificateTemplate($settings, $adminId, $label, $auditNote);
    if (!empty($res['success']) && function_exists('logAdminActivity')) {
        logAdminActivity(
            $raw !== '' ? 'director_signature_updated' : 'director_signature_removed',
            'certificate_template',
            (int)($res['version_id'] ?? 0),
            $auditNote . ' Historical snapshots remain preserved.',
            $adminId > 0 ? $adminId : null
        );
    }
    return $res;
}

/**
 * Publishes a new template version updating ONLY signature width, height, and auto-centered x/y.
 * Preserves the uploaded signature asset, all unrelated template settings, and historical snapshots.
 */
function saveDirectorSignatureSize(float $width, float $height, int $adminId): array
{
    $published = getPublishedCertificateTemplate();
    $settings  = is_array($published['settings'] ?? null) ? $published['settings'] : getDefaultCertificateTemplateSettings();

    $pos = calculateDirectorSignaturePlacement($width, $height, $settings);
    if (empty($pos['valid'])) {
        return ['success' => false, 'message' => (string)$pos['error']];
    }

    $settings['signature_width']  = (string)$pos['width'];
    $settings['signature_height'] = (string)$pos['height'];
    $settings['signature_x']      = (string)$pos['x'];
    $settings['signature_y']      = (string)$pos['y'];

    $auditNote = sprintf(
        'Updated director signature size to %s mm × %s mm (auto-positioned at x=%s, y=%s).',
        $pos['width'],
        $pos['height'],
        $pos['x'],
        $pos['y']
    );
    $res = publishCertificateTemplate($settings, $adminId, 'Director Signature Size Updated', $auditNote);
    if (!empty($res['success']) && function_exists('logAdminActivity')) {
        logAdminActivity(
            'director_signature_size_updated',
            'certificate_template',
            (int)($res['version_id'] ?? 0),
            $auditNote . ' Historical snapshots remain preserved.',
            $adminId > 0 ? $adminId : null
        );
    }
    return $res;
}

function getCertificateTemplateAssetByUuid(string $assetUuid): ?array
{
    $uuid = strtolower(trim($assetUuid));
    if (!preg_match('/^[0-9a-f\-]{36}$/', $uuid)) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare("SELECT * FROM `certificate_template_assets` WHERE `asset_uuid` = :u LIMIT 1");
    $stmt->execute([':u' => $uuid]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    $safeName = basename((string)$row['storage_filename']);
    $disk = getCertificatePrivateAssetsDir() . DIRECTORY_SEPARATOR . $safeName;
    if (!is_file($disk)) {
        return null;
    }
    $row['disk_path'] = $disk;
    return $row;
}

/**
 * Resolve built-in original PNGs or immutable uploaded assets into data URIs
 * so rendered A4 certificates print with zero broken image timing glitches and zero public URL leakage.
 */
function resolveCertificateAssetDataUri(string $assetRef, string $role): string
{
    static $cache = [];
    $key = $role . '|' . $assetRef;
    if (isset($cache[$key])) {
        return $cache[$key];
    }

    if (preg_match('/^asset:([0-9a-f\-]{36})$/i', trim($assetRef), $m)) {
        $asset = getCertificateTemplateAssetByUuid($m[1]);
        if ($asset && !empty($asset['disk_path'])) {
            $mime = (string)($asset['mime_type'] ?: 'image/png');
            $bin  = null;
            if ($role === 'signature' && $mime === 'image/png') {
                // Trim outer transparent padding strictly in memory; original uploaded file stays untouched
                $bin = trimTransparentSignaturePngToBytes((string)$asset['disk_path'], $mime);
            }
            if ($bin === null) {
                $rawBin = @file_get_contents((string)$asset['disk_path']);
                $bin    = ($rawBin !== false) ? $rawBin : null;
            }
            if ($bin !== null) {
                $cache[$key] = 'data:' . $mime . ';base64,' . base64_encode($bin);
                return $cache[$key];
            }
        }
    }

    if ($role === 'signature') {
        // Never invent or fall back to a fake signature
        $cache[$key] = '';
        return '';
    }

    $builtinFileMap = [
        'border'         => 'builtin_border.png',
        'watermark_logo' => 'builtin_watermark.png',
        'header_logo'    => 'builtin_header_logo.png',
    ];
    if (isset($builtinFileMap[$role])) {
        $disk = STORAGE_PATH . DIRECTORY_SEPARATOR . 'certificate_templates' . DIRECTORY_SEPARATOR . $builtinFileMap[$role];
        if (is_file($disk)) {
            $bin = @file_get_contents($disk);
            if ($bin !== false) {
                $cache[$key] = 'data:image/png;base64,' . base64_encode($bin);
                return $cache[$key];
            }
        }
    }

    $cache[$key] = '';
    return '';
}

function listRecentCertificateAssetsByType(string $assetType, int $limit = 10): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare("
        SELECT `id`, `asset_uuid`, `asset_type`, `original_name`, `width`, `height`, `created_at`
        FROM `certificate_template_assets`
        WHERE `asset_type` = :t AND `is_active` = 1
        ORDER BY `id` DESC
        LIMIT :lim
    ");
    $stmt->bindValue(':t', $assetType, PDO::PARAM_STR);
    $stmt->bindValue(':lim', max(1, min(50, $limit)), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
