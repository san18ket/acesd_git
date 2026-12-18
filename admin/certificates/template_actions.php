<?php
declare(strict_types=1);

$requiredPermission = 'certificate_manage';
require_once __DIR__ . '/../includes/auth_check.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
header('X-Content-Type-Options: nosniff');

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$method  = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// Original unaltered certificate.html stream for visual comparison inside admin panel only
if ($method === 'GET' && ($_GET['mode'] ?? '') === 'original_html') {
    $origPath = getCertificateTemplateOriginalHtmlPath();
    if (!is_file($origPath)) {
        http_response_code(404);
        exit('Original master certificate template missing.');
    }
    header('Content-Type: text/html; charset=utf-8');
    readfile($origPath);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Security token invalid or expired. Please reload the page.']);
    exit;
}

$action = trim((string)($_POST['action'] ?? ''));

$parseSettingsPayload = static function (): array {
    $rawJson = (string)($_POST['settings_json'] ?? '');
    if ($rawJson !== '') {
        $decoded = json_decode($rawJson, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return $_POST;
};

$extractSampleData = static function (): array {
    return [
        'certificate_id'  => trim((string)($_POST['sample_certificate_id'] ?? 'ACESD-CERT-2026-0001')) ?: 'ACESD-CERT-2026-0001',
        'student_name'    => trim((string)($_POST['sample_student_name'] ?? 'Sanket Sidurkar')) ?: 'Sanket Sidurkar',
        'course_name'     => trim((string)($_POST['sample_course_name'] ?? 'PYTHON')) ?: 'PYTHON',
        'course_code'     => trim((string)($_POST['sample_course_code'] ?? 'PY')) ?: 'PY',
        'grade'           => trim((string)($_POST['sample_grade'] ?? 'A')),
        'registration_no' => trim((string)($_POST['sample_reg_no'] ?? 'E-3864')) ?: 'E-3864',
        'enrollment_no'   => trim((string)($_POST['sample_enroll_no'] ?? 'ACE/2024/PY/07')) ?: 'ACE/2024/PY/07',
        'issue_date'      => trim((string)($_POST['sample_issue_date'] ?? '2024-11-12')) ?: '2024-11-12',
        'place'           => trim((string)($_POST['sample_place'] ?? '')),
        'institute_name'  => trim((string)($_POST['sample_institute_name'] ?? 'ACESD')),
    ];
};

if ($action === 'upload_asset') {
    header('Content-Type: application/json; charset=utf-8');
    $assetType = trim((string)($_POST['asset_type'] ?? ''));
    $file      = $_FILES['asset_file'] ?? [];
    $res       = uploadCertificateTemplateAsset($assetType, is_array($file) ? $file : [], $adminId);
    if (!empty($res['success'])) {
        $res['preview_url'] = adminUrl('certificates/asset.php?uuid=' . urlencode((string)$res['asset_uuid']));
    } else {
        http_response_code(422);
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'preview_html' || $action === 'test_print') {
    $raw     = $parseSettingsPayload();
    $current = getDraftCertificateTemplate();
    $check   = sanitizeAndValidateCertificateTemplateSettings($raw, $current['settings'] ?? null);
    if (empty($check['valid'])) {
        http_response_code(422);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html><body style="font-family:system-ui,sans-serif;padding:24px;color:#991b1b;background:#fef2f2;"><h3>Template Validation Warning</h3><p>'
            . e(implode(' ', $check['errors'])) . '</p></body></html>';
        exit;
    }

    $sampleData  = $extractSampleData();
    $isPrint     = ($action === 'test_print');
    $artworkHtml = renderCertificateArtworkHtml($check['settings'], $sampleData, ['sample_qr' => true]);
    $docHtml     = renderIsolatedCertificateDocument($artworkHtml, [
        'title'            => $isPrint ? 'Test Print — ACESD Certificate Template' : 'Live Certificate Preview',
        'auto_print'       => $isPrint,
        'for_print'        => true,
        'embed_font'       => true,
        'no_stage_padding' => false,
    ]);
    header('Content-Type: text/html; charset=utf-8');
    echo $docHtml;
    exit;
}

header('Content-Type: application/json; charset=utf-8');

if ($action === 'save_draft') {
    $raw   = $parseSettingsPayload();
    $label = trim((string)($_POST['version_label'] ?? 'Draft Template'));
    $notes = trim((string)($_POST['notes'] ?? ''));
    $res   = saveCertificateTemplateDraft($raw, $adminId, $label, $notes);
    if (empty($res['success'])) {
        http_response_code(422);
    } else {
        $res['versions'] = listCertificateTemplateVersions(30);
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'publish') {
    $raw   = $parseSettingsPayload();
    $label = trim((string)($_POST['version_label'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));
    $res   = publishCertificateTemplate($raw, $adminId, $label, $notes);
    if (empty($res['success'])) {
        http_response_code(422);
    } else {
        $res['versions'] = listCertificateTemplateVersions(30);
        $res['published'] = getPublishedCertificateTemplate();
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'reset_original') {
    $publishNow = !empty($_POST['publish_immediately']) && (string)$_POST['publish_immediately'] !== '0';
    $res = resetCertificateTemplateToOriginal($adminId, $publishNow);
    if (empty($res['success'])) {
        http_response_code(422);
    } else {
        $res['versions'] = listCertificateTemplateVersions(30);
        $res['published'] = getPublishedCertificateTemplate();
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'restore_version') {
    $vid        = (int)($_POST['version_id'] ?? 0);
    $publishNow = !empty($_POST['publish_immediately']) && (string)$_POST['publish_immediately'] !== '0';
    $res        = restoreCertificateTemplateVersion($vid, $adminId, $publishNow);
    if (empty($res['success'])) {
        http_response_code(422);
    } else {
        $res['versions'] = listCertificateTemplateVersions(30);
        $res['published'] = getPublishedCertificateTemplate();
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown template action.']);
