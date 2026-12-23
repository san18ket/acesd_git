<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

/**
 * Returns SSR theme attribute for <html> from cookie (CSP-safe, zero FOUC).
 */
function getPublicThemeAttr(): string
{
    $theme = isset($_COOKIE['acesd_theme']) ? strtolower(trim((string)$_COOKIE['acesd_theme'])) : '';
    return $theme === 'dark' ? ' data-theme="dark"' : '';
}

/**
 * Shared public state loader for all public pages.
 */
function getPublicShellState(?int $enrollCourseId = null): array
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data:; connect-src 'self'; frame-src 'self' https://www.google.com https://maps.google.com; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
    }

    $company  = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
    $siteName = !empty($company['name']) ? trim((string)$company['name']) : 'ACESD';
    $compLogo = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
    $logoUrl  = $compLogo !== '' ? $compLogo : appUrl('assets/images/acesd-logo.jpg');

    $rawWebsites = is_array($company['websites'] ?? null) ? $company['websites'] : [];
    $websites    = [];
    foreach ($rawWebsites as $w) {
        $w = trim((string)$w);
        if ($w === '') {
            continue;
        }
        if (!preg_match('#^https?://#i', $w)) {
            $w = 'https://' . ltrim($w, '/');
        }
        if (filter_var($w, FILTER_VALIDATE_URL)) {
            $websites[] = $w;
        }
    }

    $currentStudent = function_exists('getCurrentStudentAccount') ? getCurrentStudentAccount() : null;
    $studentMe      = null;
    if ($currentStudent) {
        $aid         = (int)$currentStudent['id'];
        $enrollments = function_exists('getStudentEnrolledCoursesByAccount') ? getStudentEnrolledCoursesByAccount($aid) : [];
        $certs       = !empty($currentStudent['student_id']) && function_exists('getStudentAllValidCertificates')
            ? getStudentAllValidCertificates((int)$currentStudent['student_id'])
            : [];
        $studentMe = [
            'account' => [
                'id'           => $aid,
                'account_code' => (string)$currentStudent['account_code'],
                'student_id'   => !empty($currentStudent['student_id']) ? (int)$currentStudent['student_id'] : null,
                'full_name'    => (string)$currentStudent['full_name'],
                'email'        => (string)($currentStudent['email'] ?? ''),
                'mobile'       => (string)($currentStudent['mobile'] ?? ''),
                'status'       => (string)($currentStudent['status'] ?? 'active'),
            ],
            'enrollments' => array_map(static function ($eRow) {
                $cid = (int)($eRow['course_id'] ?? 0);
                return [
                    'course_id'   => $cid,
                    'course_name' => (string)($eRow['course_name'] ?? ''),
                    'sc_status'   => (string)($eRow['sc_status'] ?? 'active'),
                ];
            }, $enrollments),
            'certificates' => array_map(static fn($cRow) => [
                'certificate_id' => (string)($cRow['certificate_id'] ?? ''),
                'grade'          => (string)($cRow['grade'] ?? ''),
                'course_name'    => (string)($cRow['course_name'] ?? ''),
                'issue_date'     => (string)($cRow['issue_date'] ?? ''),
            ], $certs),
        ];
    }

    $enrollHref = $enrollCourseId && $enrollCourseId > 0
        ? appUrl('enroll.php?id=' . $enrollCourseId)
        : appUrl('enroll.php');

    return [
        'siteName'       => $siteName,
        'logoAssetUrl'   => $logoUrl,
        'certAssetUrl'   => appUrl('assets/images/acesd-certificate.webp'),
        'enrollHref'     => $enrollHref,
        'company'        => [
            'name'     => $siteName,
            'email'    => trim((string)($company['email'] ?? '')),
            'mobile'   => trim((string)($company['mobile'] ?? '')),
            'address'  => trim((string)($company['address'] ?? '')),
            'websites' => $websites,
        ],
        'currentStudent' => $currentStudent,
        'publicConfig'   => [
            'apiUrl'          => appUrl('api/lms.php'),
            'verifyUrl'       => appUrl('verify_certificate.php'),
            'verifyPageUrl'   => appUrl('verify-certificate.php'),
            'studentLoginUrl' => appUrl('student-login.php'),
            'syllabusBaseUrl' => appUrl('download_syllabus.php'),
            'csrfToken'       => ensureCsrfToken(),
            'isAuthenticated' => $currentStudent !== null,
            'studentMe'       => $studentMe,
        ],
    ];
}
