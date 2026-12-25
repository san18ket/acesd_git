<?php
declare(strict_types=1);

/**
 * Public Authorized Training Partner & Two-Tab Registration JSON API.
 */
require_once __DIR__ . '/../config/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');

$jsonOk = static function (array $data = [], string $message = 'OK', int $status = 200): never {
    http_response_code($status);
    echo json_encode(['success' => true, 'message' => $message, 'data' => $data], JSON_UNESCAPED_SLASHES);
    exit;
};

$jsonErr = static function (string $message, int $status = 400, array $errors = []): never {
    http_response_code($status);
    $payload = ['success' => false, 'message' => $message];
    if (!empty($errors)) {
        $payload['errors'] = $errors;
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
};

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string)($_GET['action'] ?? ''));

if ($method === 'GET') {
    switch ($action) {
        case 'authorized_courses':
            $centreId = (int)($_GET['centre_id'] ?? 0);
            if ($centreId <= 0) {
                $jsonErr('Valid institute identifier is required.', 422);
            }
            $centre = getCentreById($centreId);
            if (
                !$centre
                || ($centre['centre_type'] ?? '') !== 'authorised_centre'
                || ($centre['ownership_type'] ?? '') !== 'external_partner'
                || ($centre['auth_status'] ?? '') !== 'active'
                || (int)($centre['status'] ?? 0) !== 1
            ) {
                $jsonErr('Selected training institute is not currently active.', 404);
            }
            $courses = getInstituteAuthorizedCourses($centreId, true);
            $formatted = array_map(static fn(array $c): array => [
                'id'           => (int)$c['id'],
                'title'        => (string)$c['title'],
                'course_code'  => (string)($c['course_code'] ?? ''),
                'duration'     => (string)($c['duration'] ?? ''),
                'syllabus_url' => appUrl('download_syllabus.php?id=' . (int)$c['id']),
            ], $courses);

            $jsonOk([
                'centre_id'   => (int)$centre['id'],
                'centre_code' => (string)($centre['centre_code'] ?? ''),
                'centre_name' => (string)$centre['centre_name'],
                'city'        => (string)($centre['city'] ?? ''),
                'state'       => (string)($centre['state'] ?? ''),
                'courses'     => $formatted,
            ]);
            break;

        case 'directory':
            $filters = [
                'search'    => trim((string)($_GET['search'] ?? '')),
                'city'      => trim((string)($_GET['city'] ?? '')),
                'state'     => trim((string)($_GET['state'] ?? '')),
                'course_id' => (int)($_GET['course_id'] ?? 0),
            ];
            $institutes = listPublicAuthorisedInstitutes($filters);
            $jsonOk(['institutes' => $institutes]);
            break;

        case 'verify_institute':
            $query = trim((string)($_GET['code'] ?? $_GET['q'] ?? ''));
            if ($query === '') {
                $jsonErr('Centre code or authorization reference is required.', 422);
            }
            $result = verifyInstitutePublic($query);
            $jsonOk($result);
            break;

        default:
            $jsonErr('Unknown GET action.', 400);
    }
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    if (is_string($raw) && strlen($raw) > 65536) {
        $jsonErr('Request payload exceeds maximum allowed size.', 413);
    }
    $body        = [];
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            if (str_contains($contentType, 'application/json')) {
                $jsonErr('Malformed JSON request body.', 400);
            }
        } elseif (is_array($decoded)) {
            $body = $decoded;
        }
    }
    if (empty($body)) {
        $body = $_POST;
    }

    if ($action === '') {
        $action = trim((string)($body['action'] ?? ''));
    }

    $csrfToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $body['csrf_token'] ?? '');
    if (!verifyCsrfToken($csrfToken)) {
        $jsonErr('Invalid or expired CSRF security token. Please refresh the page and try again.', 403);
    }

    switch ($action) {
        case 'partner_inquiry':
            if (trim((string)($body['website_hp'] ?? '')) !== '') {
                $jsonErr('Invalid form submission detected.', 422);
            }
            $partnerEmail = strtolower(trim((string)($body['email'] ?? '')));
            $rlCheck = consumeRateLimit('api_partner_inquiry', 50, 600, $partnerEmail, 10, false);
            if (!empty($rlCheck['limited'])) {
                header('Retry-After: ' . max(1, (int)$rlCheck['retry_after']));
                $jsonErr('Too many partnership applications submitted recently. Please wait before trying again.', 429);
            }
            if (empty($body['declaration_consent'])) {
                $jsonErr('Please confirm the authorization declaration and consent before submitting.', 422, [
                    'declaration_consent' => 'You must confirm the declaration and consent.',
                ]);
            }

            $uploadRes = uploadProtectedPhoto('owner_photo', 'institute_owners', 2097152);
            if (empty($uploadRes['success'])) {
                $jsonErr((string)$uploadRes['error'], 422, ['owner_photo' => (string)$uploadRes['error']]);
            }
            $ownerPhoto = $uploadRes['filename'];

            $res = createInstituteInquiry($body, $ownerPhoto);
            if (empty($res['success'])) {
                if ($ownerPhoto !== null) {
                    safeUnlinkUpload('institute_owners', $ownerPhoto);
                }
                $jsonErr(
                    (string)($res['message'] ?? 'Unable to submit partner application.'),
                    (int)($res['code'] ?? 422),
                    (array)($res['errors'] ?? [])
                );
            }
            consumeRateLimit('api_partner_inquiry', 50, 600, $partnerEmail, 10, true);

            $jsonOk([
                'inquiry_id'     => (int)$res['inquiry_id'],
                'inquiry_no'     => (string)$res['inquiry_no'],
                'institute_name' => (string)$res['institute_name'],
            ], 'Partner application submitted successfully.', 201);
            break;

        case 'self_registration':
            if (trim((string)($body['website_hp'] ?? '')) !== '') {
                $jsonErr('Invalid form submission detected.', 422);
            }
            $rlCheck = consumeRateLimit('api_stu_inquiry', 100, 300, strtolower(trim((string)($body['email'] ?? ''))), 12, false);
            if (!empty($rlCheck['limited'])) {
                header('Retry-After: ' . max(1, (int)$rlCheck['retry_after']));
                $jsonErr('Too many registration attempts. Please wait a few minutes before trying again.', 429);
            }

            $errors = [];
            $rawCentre = trim((string)($body['centre_id'] ?? ''));
            $centreId  = ($rawCentre !== '' && ctype_digit($rawCentre)) ? (int)$rawCentre : -1;
            $courseId  = (int)($body['course_id'] ?? 0);
            $fullName  = trim((string)($body['full_name'] ?? ''));
            $email     = strtolower(trim((string)($body['email'] ?? '')));
            $mobile    = (string)preg_replace('/[^0-9]/', '', (string)($body['mobile'] ?? ''));
            if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
                $mobile = substr($mobile, 2);
            } elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) {
                $mobile = substr($mobile, 1);
            }
            $dob     = trim((string)($body['date_of_birth'] ?? ''));
            $gender  = trim((string)($body['gender'] ?? ''));
            $address = trim((string)($body['address'] ?? ''));
            $city    = trim((string)($body['city'] ?? ''));
            $state   = trim((string)($body['state'] ?? ''));
            $pincode = trim((string)($body['pincode'] ?? ''));
            $consent = !empty($body['declaration_consent']);

            $isDirectAcesd = false;
            if ($rawCentre === '' || $centreId < 0) {
                $errors['centre_id'] = 'Please select Direct Registration — ACESD or an Authorized Training Institute.';
            } elseif ($centreId === 0) {
                $isDirectAcesd = true;
            } else {
                $centre = getCentreById($centreId);
                if (
                    !$centre
                    || ($centre['centre_type'] ?? '') !== 'authorised_centre'
                    || ($centre['auth_status'] ?? 'active') !== 'active'
                    || (int)($centre['status'] ?? 0) !== 1
                ) {
                    $errors['centre_id'] = 'The selected training institute is not active or authorized.';
                }
            }

            if ($courseId <= 0) {
                $errors['course_id'] = 'Please select a valid course.';
            } elseif (!$isDirectAcesd && $centreId > 0 && empty($errors['centre_id']) && !isCourseAuthorizedForInstitute($centreId, $courseId)) {
                $errors['course_id'] = 'This course is not authorized for the selected institute.';
            }

            if ($fullName === '') {
                $errors['full_name'] = 'Student full name is required.';
            }
            if ($email === '' || !validateEmail($email)) {
                $errors['email'] = 'Please enter a valid email address.';
            }
            if (!validatePhone($mobile)) {
                $errors['mobile'] = 'Please enter a valid 10-digit Indian mobile number.';
            }
            if ($dob === '' || !isValidDate($dob)) {
                $errors['date_of_birth'] = 'Please enter a valid date of birth.';
            }
            if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
                $errors['gender'] = 'Please select gender.';
            }
            if ($address === '') {
                $errors['address'] = 'Complete address is required.';
            }
            if ($city === '') {
                $errors['city'] = 'City is required.';
            }
            if ($state === '') {
                $errors['state'] = 'State is required.';
            }
            if ($pincode === '' || !preg_match('/^\d{6}$/', $pincode)) {
                $errors['pincode'] = 'Please enter a valid 6-digit PIN code.';
            }
            if (!$consent) {
                $errors['declaration_consent'] = 'Please confirm the student declaration and consent.';
            }

            if (!empty($errors)) {
                $jsonErr('Please correct the highlighted fields.', 422, $errors);
            }

            consumeRateLimit('api_stu_inquiry', 100, 300, $email, 12, true);

            $res = createInquiry([
                'full_name'           => $fullName,
                'email'               => $email,
                'mobile'              => $mobile,
                'date_of_birth'       => $dob,
                'gender'              => $gender,
                'address'             => $address,
                'city'                => $city,
                'state'               => $state,
                'pincode'             => $pincode,
                'centre_id'           => $isDirectAcesd ? 0 : $centreId,
                'registration_source' => 'self',
                'course_ids'          => [$courseId],
                'idempotency_key'     => (string)($body['idempotency_key'] ?? ''),
            ]);

            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Unable to submit student registration.'), (int)($res['code'] ?? 422));
            }

            $jsonOk([
                'application_no'      => (string)$res['application_no'],
                'inquiry_id'          => (int)$res['inquiry_id'],
                'registration_source' => 'self',
                'centre_id'           => $isDirectAcesd ? 0 : $centreId,
                'is_direct'           => $isDirectAcesd,
                'idempotent'          => !empty($res['idempotent']),
                'duplicate_warning'   => (string)($res['duplicate_warning'] ?? ''),
            ], $isDirectAcesd ? 'Direct student registration inquiry submitted to ACESD Main Admin.' : 'Student registration inquiry submitted to the selected institute.', 201);
            break;

        case 'institute_registration':
            $instAccId = (int)($_SESSION['institute_account_id'] ?? 0);
            $instAcc   = $instAccId > 0 ? getInstituteAccountById($instAccId) : null;
            if (!$instAcc || (int)$instAcc['is_active'] !== 1) {
                $jsonErr('Institute authentication is required for Institute Registration. Please sign in via Institute Login.', 401);
            }
            if ((int)$instAcc['must_change_password'] === 1) {
                $jsonErr('Please complete your first-login password change in the Institute Portal before registering students.', 403);
            }
            $authStatus = (string)($instAcc['auth_status'] ?? '');
            if ($authStatus !== 'active' || (int)($instAcc['centre_status'] ?? 0) !== 1 || ($instAcc['ownership_type'] ?? '') !== 'external_partner') {
                $jsonErr('Your institute authorization is not currently active.', 403);
            }

            // Strictly derive centre_id from authenticated account; never trust submitted centre_id or registration_source
            $authCentreId = (int)$instAcc['centre_id'];

            $errors   = [];
            $courseId = (int)($body['course_id'] ?? 0);
            $fullName = trim((string)($body['full_name'] ?? ''));
            $email    = strtolower(trim((string)($body['email'] ?? '')));
            $mobile   = (string)preg_replace('/[^0-9]/', '', (string)($body['mobile'] ?? ''));
            if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
                $mobile = substr($mobile, 2);
            } elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) {
                $mobile = substr($mobile, 1);
            }
            $dob     = trim((string)($body['date_of_birth'] ?? ''));
            $gender  = trim((string)($body['gender'] ?? ''));
            $address = trim((string)($body['address'] ?? ''));
            $city    = trim((string)($body['city'] ?? ''));
            $state   = trim((string)($body['state'] ?? ''));
            $pincode = trim((string)($body['pincode'] ?? ''));
            $batch   = trim((string)($body['batch_name'] ?? ''));
            $consent = !empty($body['declaration_consent']);

            if ($courseId <= 0) {
                $errors['course_id'] = 'Please select an authorized course.';
            } elseif (!isCourseAuthorizedForInstitute($authCentreId, $courseId)) {
                $errors['course_id'] = 'This course is not authorized for your institute.';
            }
            if ($fullName === '') {
                $errors['full_name'] = 'Student full name is required.';
            }
            if ($email === '' || !validateEmail($email)) {
                $errors['email'] = 'Please enter a valid email address.';
            }
            if (!validatePhone($mobile)) {
                $errors['mobile'] = 'Please enter a valid 10-digit Indian mobile number.';
            }
            if ($dob === '' || !isValidDate($dob)) {
                $errors['date_of_birth'] = 'Please enter a valid date of birth.';
            }
            if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
                $errors['gender'] = 'Please select gender.';
            }
            if ($address === '') {
                $errors['address'] = 'Complete address is required.';
            }
            if (!$consent) {
                $errors['declaration_consent'] = 'Please confirm institute verification & student declaration.';
            }

            if (!empty($errors)) {
                $jsonErr('Please correct the highlighted fields.', 422, $errors);
            }

            consumeRateLimit('api_stu_inquiry', 100, 300, $email, 12, true);

            $res = registerInstituteStudentDirect($authCentreId, [
                'full_name'     => $fullName,
                'email'         => $email,
                'mobile'        => $mobile,
                'date_of_birth' => $dob,
                'gender'        => $gender,
                'address'       => $address,
                'city'          => $city,
                'state'         => $state,
                'pincode'       => $pincode,
                'course_id'     => $courseId,
                'batch_name'    => $batch,
            ], null, $instAccId, null);

            if (empty($res['success'])) {
                $jsonErr((string)($res['message'] ?? 'Unable to register student.'), (int)($res['code'] ?? 422));
            }

            $jsonOk([
                'student_db_id'       => (int)($res['student_db_id'] ?? 0),
                'student_id'          => (string)($res['student_id'] ?? ''),
                'enrollment_no'       => (string)($res['enrollment_no'] ?? ''),
                'registration_source' => 'institute',
                'centre_code'         => (string)($instAcc['centre_code'] ?? ''),
                'centre_name'         => (string)($instAcc['centre_name'] ?? ''),
            ], 'Student registered successfully under your Authorized Training Institute.', 201);
            break;

        default:
            $jsonErr('Unknown POST action.', 400);
    }
}

$jsonErr('Method not allowed.', 405);
