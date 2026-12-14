<?php
declare(strict_types=1);

ob_start();
require_once __DIR__ . '/../config/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));

$jsonOk = static function (array $data = [], string $message = 'OK', int $statusCode = 200): never {
    jsonResponse(true, $message, $data, $statusCode);
};
$jsonErr = static function (string $message, int $statusCode = 400): never {
    jsonResponse(false, $message, [], $statusCode);
};

$allowedGetActions  = ['csrf', 'checkout_status', 'company', 'policies', 'centres', 'categories', 'courses', 'course_detail', 'student_me', 'student_course_content'];
$allowedPostActions = ['student_register', 'student_verify_email', 'student_login', 'student_logout', 'student_request_reset', 'student_complete_reset', 'student_update_profile', 'student_change_password', 'student_link_verified', 'student_inquiry', 'newsletter_subscribe', 'order_create', 'order_cancel', 'sandbox_payment_attempt', 'progress_record'];

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    $jsonErr('Method not allowed.', 405);
}

$resolvePublicImageUrl = static function (string $category, string $filename): ?string {
    $safe = basename(trim($filename));
    if ($safe === '') {
        return null;
    }
    $diskDir = uploadDiskDir($category);
    if ($diskDir === '' || !is_file($diskDir . DIRECTORY_SEPARATOR . $safe)) {
        return null;
    }
    $url = resolveUploadUrl($category, $safe);
    return $url !== '' ? $url : null;
};

$formatPublicCourse = static function (array $c, bool $full = false) use ($resolvePublicImageUrl): array {
    $out = [
        'id'                => (int)$c['id'],
        'course_code'       => (string)$c['course_code'],
        'title'             => (string)$c['title'],
        'category_id'       => !empty($c['category_id']) ? (int)$c['category_id'] : null,
        'category_name'     => !empty($c['category_name']) ? (string)$c['category_name'] : null,
        'category_slug'     => !empty($c['category_slug']) ? (string)$c['category_slug'] : null,
        'slug'              => (string)$c['slug'],
        'short_description' => (string)$c['short_description'],
        'duration'          => (string)$c['duration'],
        'eligibility'       => $c['eligibility'] !== null && $c['eligibility'] !== '' ? (string)$c['eligibility'] : null,
        'start_date'        => !empty($c['start_date']) ? (string)$c['start_date'] : null,
        'includes'          => is_array($c['includes'] ?? null) ? array_values($c['includes']) : [],
        'thumbnail_url'     => !empty($c['thumbnail_path']) ? $resolvePublicImageUrl('courses_thumbnails', (string)$c['thumbnail_path']) : null,
        'pricing'           => resolveCoursePricing($c),
    ];
    if ($full) {
        $out['full_syllabus'] = $c['full_syllabus'] !== null && $c['full_syllabus'] !== '' ? (string)$c['full_syllabus'] : null;
        $out['has_syllabus_pdf'] = !empty($c['syllabus']) && is_file(uploadDiskDir('courses_syllabus') . DIRECTORY_SEPARATOR . basename((string)$c['syllabus']));
        $out['syllabus_url']     = appUrl('download_syllabus.php?id=' . (int)$c['id']);
    }
    return $out;
};

$parseBody = static function () use ($jsonErr): array {
    $rawCt = trim((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    $ct    = strtolower(trim(explode(';', $rawCt, 2)[0]));
    if ($ct === 'application/json') {
        $maxBytes = 1048576; // 1 MB JSON payload guard
        $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if (!is_string($raw)) {
            $jsonErr('Unable to read JSON request body.', 400);
        }
        if (strlen($raw) > $maxBytes) {
            $jsonErr('Request payload exceeds maximum permitted size (1 MB).', 413);
        }
        if (trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            $jsonErr('Malformed JSON payload.', 400);
        }
        return $decoded;
    }
    if ($ct !== '' && !in_array($ct, ['application/x-www-form-urlencoded', 'multipart/form-data'], true)) {
        $jsonErr('Unsupported Content-Type. Expected application/json.', 415);
    }
    return $_POST;
};

/**
 * Sanitize LMS outline before returning to authenticated student payloads:
 * never expose internal stored_filename paths on disk.
 */
$sanitizeOutline = static function (array $outline): array {
    foreach ($outline as &$mod) {
        if (!empty($mod['lessons']) && is_array($mod['lessons'])) {
            foreach ($mod['lessons'] as &$les) {
                $cleanRes = [];
                foreach ((array)($les['resources'] ?? []) as $res) {
                    $cleanRes[] = [
                        'id'                => (int)$res['id'],
                        'title'             => (string)$res['title'],
                        'resource_type'     => (string)$res['resource_type'],
                        'original_filename' => $res['original_filename'] ?: null,
                        'mime_type'         => $res['mime_type'] ?: null,
                        'file_size'         => $res['file_size'] !== null ? (int)$res['file_size'] : null,
                        'external_url'      => $res['resource_type'] === 'external_link' ? (string)$res['external_url'] : null,
                        'download_url'      => appUrl('student_resource.php?id=' . (int)$res['id']),
                    ];
                }
                $les['resources'] = $cleanRes;
            }
            unset($les);
        }
    }
    unset($mod);
    return $outline;
};

if ($method === 'GET') {
    if (in_array($action, $allowedPostActions, true)) {
        header('Allow: POST');
        $jsonErr('Method not allowed. Use POST for this action.', 405);
    }
    switch ($action) {
        case 'csrf':
            $jsonOk(['csrf_token' => ensureCsrfToken()]);
            break;

        case 'categories':
            $cats = function_exists('getCourseCategories') ? getCourseCategories(true) : [];
            $jsonOk(['categories' => array_map(static fn($r) => [
                'id'   => (int)$r['id'],
                'name' => (string)$r['name'],
                'slug' => (string)$r['slug'],
            ], $cats)]);
            break;

        case 'checkout_status':
            $jsonOk(['checkout' => getCheckoutAvailability()]);
            break;

        case 'company':
            $rawCompany = getCompanyDetails();
            $company = !empty($rawCompany) ? [
                'name'     => (string)($rawCompany['name'] ?? ''),
                'email'    => (string)($rawCompany['email'] ?? ''),
                'mobile'   => (string)($rawCompany['mobile'] ?? ''),
                'address'  => (string)($rawCompany['address'] ?? ''),
                'websites' => is_array($rawCompany['websites'] ?? null) ? array_values($rawCompany['websites']) : [],
                'logo_url' => !empty($rawCompany['logo']) ? $resolvePublicImageUrl('company', (string)$rawCompany['logo']) : null,
            ] : null;

            $rawHero = getHeroSection();
            $hero = !empty($rawHero) ? [
                'heading'     => (string)($rawHero['heading'] ?? ''),
                'subheading'  => (string)($rawHero['subheading'] ?? ''),
                'description' => (string)($rawHero['description'] ?? ''),
                'image_url'   => !empty($rawHero['image']) ? $resolvePublicImageUrl('hero', (string)$rawHero['image']) : null,
            ] : null;

            $rawAbout = getAbout();
            $about = !empty($rawAbout) ? [
                'title'            => (string)($rawAbout['title'] ?? ''),
                'title2'           => (string)($rawAbout['title2'] ?? ''),
                'description'      => (string)($rawAbout['description'] ?? ''),
                'section_badge'    => (string)($rawAbout['section_badge'] ?? ''),
                'section_title'    => (string)($rawAbout['section_title'] ?? ''),
                'section_subtitle' => (string)($rawAbout['section_subtitle'] ?? ''),
                'features'         => is_array($rawAbout['features'] ?? null) ? $rawAbout['features'] : [],
                'stats'            => is_array($rawAbout['stats'] ?? null) ? $rawAbout['stats'] : [],
                'partners_title'   => (string)($rawAbout['partners_title'] ?? ''),
                'partners'         => is_array($rawAbout['partners'] ?? null) ? $rawAbout['partners'] : [],
            ] : null;

            $rawGallery = getGalleryImages(true);
            $gallery = [];
            foreach ($rawGallery as $g) {
                $imgUrl = !empty($g['image']) ? $resolvePublicImageUrl('gallery', (string)$g['image']) : null;
                if ($imgUrl === null) {
                    continue;
                }
                $gallery[] = [
                    'id'        => (int)$g['id'],
                    'caption'   => (string)($g['caption'] ?? ''),
                    'image_url' => $imgUrl,
                ];
            }

            $jsonOk([
                'company' => $company,
                'hero'    => $hero,
                'about'   => $about,
                'gallery' => $gallery,
            ]);
            break;

        case 'policies':
            require_once FUNCTIONS_PATH . DIRECTORY_SEPARATOR . 'policies.php';
            $jsonOk(['policies' => getApprovedInstitutionalPolicies()]);
            break;

        case 'centres':
            $rawCentres = getActiveCentres([
                'centre_type' => trim((string)($_GET['centre_type'] ?? '')),
                'state'       => trim((string)($_GET['state'] ?? '')),
                'city'        => trim((string)($_GET['city'] ?? '')),
                'search'      => trim((string)($_GET['search'] ?? '')),
            ]);
            $centres = array_map(static fn($ce) => [
                'id'             => (int)$ce['id'],
                'centre_type'    => (string)$ce['centre_type'],
                'centre_code'    => (string)$ce['centre_code'],
                'centre_name'    => (string)$ce['centre_name'],
                'contact_person' => $ce['contact_person'] !== null ? (string)$ce['contact_person'] : null,
                'address_line'   => (string)$ce['address_line'],
                'city'           => (string)$ce['city'],
                'state'          => (string)$ce['state'],
                'pincode'        => (string)$ce['pincode'],
                'phone'          => (string)$ce['phone'],
                'email'          => $ce['email'] !== null ? (string)$ce['email'] : null,
                'google_map_url' => $ce['google_map_url'] !== null ? (string)$ce['google_map_url'] : null,
            ], $rawCentres);
            $jsonOk(['centres' => $centres]);
            break;

        case 'courses':
            $page    = max(1, (int)($_GET['page'] ?? 1));
            $perPage = max(1, min(36, (int)($_GET['per_page'] ?? 9)));
            $sort    = trim((string)($_GET['sort'] ?? 'featured'));
            $res     = listPublicActiveCourses([
                'q'           => trim((string)($_GET['q'] ?? '')),
                'category'    => trim((string)($_GET['category'] ?? '')),
                'duration'    => trim((string)($_GET['duration'] ?? '')),
                'eligibility' => trim((string)($_GET['eligibility'] ?? '')),
                'price'       => trim((string)($_GET['price'] ?? '')),
            ], $sort, $page, $perPage);
            $res['rows'] = array_map(static fn($r) => $formatPublicCourse($r, false), $res['rows']);
            $jsonOk($res);
            break;

        case 'course_detail':
            $cid  = (int)($_GET['id'] ?? 0);
            $slug = trim((string)($_GET['slug'] ?? ''));
            $course = ($slug !== '' || $cid > 0) ? getActiveCourseBySlugOrId($slug, $cid) : null;
            if (!$course) {
                $jsonErr('Published course not found.', 404);
            }
            $rawOutline = getCourseOutlineTree((int)$course['id'], true);
            $outlineSummary = array_map(static function ($mod) {
                return [
                    'id'          => (int)$mod['id'],
                    'title'       => (string)$mod['title'],
                    'description' => (string)($mod['description'] ?? ''),
                    'lessons'     => array_map(static fn($l) => [
                        'id'               => (int)$l['id'],
                        'title'            => (string)$l['title'],
                        'content_type'     => (string)$l['content_type'],
                        'duration_minutes' => $l['duration_minutes'] !== null ? (int)$l['duration_minutes'] : null,
                        'is_required'      => (int)$l['is_required'] === 1,
                    ], (array)$mod['lessons']),
                ];
            }, $rawOutline);

            $related = array_map(
                static fn($r) => $formatPublicCourse($r, false),
                getRelatedActiveCourses((int)$course['id'], 3)
            );

            $jsonOk([
                'course'          => $formatPublicCourse($course, true),
                'curriculum'      => $outlineSummary,
                'related_courses' => $related,
            ]);
            break;

        case 'student_me':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $aid = (int)$acc['id'];
            $enrollments = getStudentEnrolledCoursesByAccount($aid);
            foreach ($enrollments as &$enr) {
                $enr['progress'] = getCourseProgressSummary($aid, (int)$enr['course_id']);
            }
            unset($enr);

            $pdo = getPdo();
            $oStmt = $pdo->prepare('SELECT `id`, `order_ref`, `currency`, `total_amount`, `status`, `is_sandbox`, `fulfilled_at`, `created_at` FROM `orders` WHERE `account_id` = :aid ORDER BY `id` DESC LIMIT 25');
            $oStmt->execute([':aid' => $aid]);
            $orders = $oStmt->fetchAll();

            $certs = !empty($acc['student_id']) ? getStudentAllValidCertificates((int)$acc['student_id']) : [];

            $jsonOk([
                'account' => [
                    'id'                => $aid,
                    'account_code'      => (string)$acc['account_code'],
                    'student_id'        => !empty($acc['student_id']) ? (int)$acc['student_id'] : null,
                    'full_name'         => (string)$acc['full_name'],
                    'email'             => (string)$acc['email'],
                    'mobile'            => (string)$acc['mobile'],
                    'status'            => (string)$acc['status'],
                    'email_verified_at' => $acc['email_verified_at'],
                ],
                'enrollments'  => $enrollments,
                'orders'       => $orders,
                'certificates' => $certs,
            ]);
            break;

        case 'student_course_content':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $courseId = (int)($_GET['course_id'] ?? 0);
            if ($courseId <= 0 || !studentHasCourseAccess($acc, $courseId)) {
                $jsonErr('Active course enrollment is required to view learning materials.', 403);
            }
            $outline  = $sanitizeOutline(getCourseOutlineTree($courseId, true));
            $progress = getCourseProgressSummary((int)$acc['id'], $courseId);
            $jsonOk([
                'course_id' => $courseId,
                'outline'   => $outline,
                'progress'  => $progress,
            ]);
            break;

        default:
            $jsonErr('Unknown API GET action.', 400);
    }
}

if ($method === 'POST') {
    $body = $parseBody();
    if ($action === '') {
        $action = trim((string)($body['action'] ?? ''));
    }

    if (in_array($action, $allowedGetActions, true)) {
        header('Allow: GET');
        $jsonErr('Method not allowed. Use GET for this action.', 405);
    }

    $csrfToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $body['csrf_token'] ?? '');
    if (!verifyCsrfToken($csrfToken)) {
        $jsonErr('Invalid or expired CSRF security token.', 403);
    }

    switch ($action) {
        case 'student_register':
            $retryWait = 0;
            if (isAuthRateLimited('api_stu_register', 'student_register', 20, 40, 300, $retryWait)) {
                header('Retry-After: ' . $retryWait);
                $jsonErr('Too many registration attempts. Please try again later.', 429);
            }
            $res = registerStudentAccount($body);
            if (empty($res['success'])) {
                recordAuthFailure('api_stu_register', 'student_register', 300);
                jsonValidationError((string)($res['message'] ?? 'Registration failed.'), (array)($res['errors'] ?? []), 422);
            }
            resetAuthFailures('api_stu_register', 'student_register');
            $jsonOk([
                'account_id'   => $res['account_id'] ?? null,
                'account_code' => $res['account_code'] ?? '',
            ], (string)($res['message'] ?? 'Account registered.'), 201);
            break;

        case 'student_verify_email':
            $retryWait = 0;
            if (isAuthRateLimited('api_stu_token', 'student_token', 8, 16, 300, $retryWait)) {
                header('Retry-After: ' . $retryWait);
                $jsonErr('Too many verification attempts. Please wait before retrying.', 429);
            }
            $res = verifyStudentEmailToken((string)($body['token'] ?? ''));
            if (empty($res['success'])) {
                recordAuthFailure('api_stu_token', 'student_token', 300);
                $jsonErr((string)($res['message'] ?? 'Verification failed.'), 422);
            }
            $jsonOk([], (string)($res['message'] ?? 'Email verified cleanly.'));
            break;

        case 'student_login':
            $res = attemptStudentLogin((string)($body['email'] ?? ''), (string)($body['password'] ?? ''));
            if (empty($res['success'])) {
                if (!empty($res['limited'])) {
                    header('Retry-After: ' . max(1, (int)($res['retry_after'] ?? 300)));
                    $jsonErr((string)($res['message'] ?? 'Too many sign-in attempts.'), 429);
                }
                $jsonErr((string)($res['message'] ?? 'Authentication failed.'), 401);
            }
            $jsonOk([
                'account_id'   => $res['account_id'],
                'account_code' => $res['account_code'],
                'csrf_token'   => ensureCsrfToken(),
            ], 'Signed in successfully.');
            break;

        case 'student_logout':
            logoutStudent();
            $jsonOk([], 'Signed out.');
            break;

        case 'student_request_reset':
            $retryWait = 0;
            $rlReset   = consumeRateLimit('api_stu_reset', 10, 300, (string)($body['email'] ?? ''), 5, true);
            if (!empty($rlReset['limited'])) {
                header('Retry-After: ' . max(1, (int)$rlReset['retry_after']));
                $jsonErr('Too many password reset requests. Please wait before trying again.', 429);
            }
            $res = requestStudentPasswordReset((string)($body['email'] ?? ''));
            $jsonOk([], (string)($res['message'] ?? 'If an active student account matches that email address, reset instructions have been issued.'));
            break;

        case 'student_complete_reset':
            $retryWait = 0;
            if (isAuthRateLimited('api_stu_token', 'student_token', 8, 16, 300, $retryWait)) {
                header('Retry-After: ' . $retryWait);
                $jsonErr('Too many password reset attempts. Please wait before retrying.', 429);
            }
            $res = completeStudentPasswordReset((string)($body['token'] ?? ''), (string)($body['password'] ?? ''));
            if (empty($res['success'])) {
                recordAuthFailure('api_stu_token', 'student_token', 300);
                $jsonErr((string)($res['message'] ?? 'Password reset failed.'), 422);
            }
            $jsonOk([], (string)($res['message'] ?? 'Password updated.'));
            break;

        case 'student_update_profile':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $res = updateStudentAccountProfile((int)$acc['id'], $body);
            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Update failed.'), 422);
            }
            $jsonOk([], (string)($res['message'] ?? 'Profile updated.'));
            break;

        case 'student_change_password':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $res = changeStudentPassword((int)$acc['id'], (string)($body['current_password'] ?? ''), (string)($body['new_password'] ?? ''));
            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Password update failed.'), 422);
            }
            $jsonOk([], (string)($res['message'] ?? 'Password changed.'));
            break;

        case 'student_link_verified':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $res = linkStudentAccountByVerifiedMatch((int)$acc['id'], (string)($body['student_code'] ?? ''));
            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Verification match failed.'), 422);
            }
            $jsonOk([], (string)($res['message'] ?? 'Student record linked.'));
            break;

        case 'student_inquiry':
            $rlInq = consumeRateLimit('api_stu_inquiry', 15, 300, strtolower(trim((string)($body['email'] ?? ''))), 8, true);
            if (!empty($rlInq['limited'])) {
                header('Retry-After: ' . max(1, (int)$rlInq['retry_after']));
                $jsonErr('Too many inquiry submissions. Please wait before trying again.', 429);
            }
            unset($body['submitted_by_institute_id'], $body['registration_source']);
            $body['registration_source'] = 'self';
            $res = createInquiry($body);
            if (empty($res['success'])) {
                $code = !empty($res['code']) ? (int)$res['code'] : 422;
                $jsonErr((string)($res['message'] ?? 'Inquiry validation failed.'), $code);
            }
            $jsonOk([
                'application_no' => $res['application_no'],
                'inquiry_id'     => $res['inquiry_id'],
                'idempotent'     => !empty($res['idempotent']),
            ], !empty($res['idempotent']) ? 'Existing registration inquiry retrieved.' : 'Registration inquiry submitted.');
            break;

        case 'newsletter_subscribe':
            $rlNl = consumeRateLimit('newsletter_subscribe', 15, 300, strtolower(trim((string)($body['email'] ?? ''))), 6, true);
            if (!empty($rlNl['limited'])) {
                header('Retry-After: ' . max(1, (int)$rlNl['retry_after']));
                $jsonErr('Too many subscription attempts. Please wait a few minutes.', 429);
            }
            $res = subscribeToNewsletter(
                (string)($body['email'] ?? ''),
                array_key_exists('consent', $body) ? (bool)$body['consent'] : false,
                'footer_form'
            );
            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Subscription failed.'), (int)($res['code'] ?? 422));
            }
            $jsonOk(
                ['duplicate' => !empty($res['duplicate'])],
                (string)$res['message'],
                (int)($res['code'] ?? 200)
            );
            break;

        case 'order_create':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $checkout = getCheckoutAvailability();
            if (empty($checkout['available']) || ($checkout['mode'] ?? '') !== 'sandbox') {
                $jsonErr((string)($checkout['reason'] ?? 'Online checkout is currently unavailable.'), 403);
            }
            $courseIds = (array)($body['course_ids'] ?? []);
            $notes     = (string)($body['notes'] ?? '');
            $res = createCourseOrder((int)$acc['id'], $courseIds, true, $notes);
            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Unable to create order.'), (int)($res['code'] ?? 422));
            }
            $jsonOk($res, (string)($res['message'] ?? 'Order created.'));
            break;

        case 'order_cancel':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $orderId = (int)($body['order_id'] ?? 0);
            $res = cancelPendingOrder($orderId, (int)$acc['id']);
            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Unable to cancel order.'), (int)($res['code'] ?? 422));
            }
            $jsonOk(['order_ref' => $res['order_ref']], (string)$res['message']);
            break;

        case 'sandbox_payment_attempt':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $checkout = getCheckoutAvailability();
            if (empty($checkout['available']) || ($checkout['mode'] ?? '') !== 'sandbox') {
                $jsonErr((string)($checkout['reason'] ?? 'Sandbox payments are disabled in this environment.'), 403);
            }
            $orderId   = (int)($body['order_id'] ?? 0);
            $outcome   = trim((string)($body['outcome'] ?? 'succeeded'));
            $idemKey   = isset($body['idempotency_key']) ? trim((string)$body['idempotency_key']) : null;
            $reason    = trim((string)($body['failure_reason'] ?? ''));
            $submitted = isset($body['submitted_amount_minor']) ? (int)$body['submitted_amount_minor'] : null;

            $res = processSandboxPaymentAttempt($orderId, (int)$acc['id'], $outcome, $idemKey, $reason, $submitted, null);
            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Sandbox attempt rejected.'), (int)($res['code'] ?? 422));
            }
            $jsonOk($res, (string)($res['message'] ?? 'Sandbox payment processed.'));
            break;

        case 'progress_record':
            $acc = getCurrentStudentAccount();
            if (!$acc) {
                $jsonErr('Authentication required.', 401);
            }
            $lessonId   = (int)($body['lesson_id'] ?? 0);
            $progAction = trim((string)($body['progress_action'] ?? 'started'));
            $res = recordStudentLessonActivity((int)$acc['id'], $lessonId, $progAction);
            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Unable to record progress.'), (int)($res['code'] ?? 422));
            }
            $jsonOk(['progress' => $res['progress']], (string)$res['message']);
            break;

        default:
            $jsonErr('Unknown API POST action.', 400);
    }
}

$jsonErr('Method not allowed.', 405);
