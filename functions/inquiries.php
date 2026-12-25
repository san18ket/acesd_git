<?php
declare(strict_types=1);

/**
 * Student Registration Inquiry Functions (PDO + Transactions)
 */

function generateApplicationNo(?string $year = null, ?PDO $pdo = null): string
{
    $pdo  = $pdo ?? getPdo();
    $yr   = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq  = nextAtomicSequence(
        $pdo,
        'app_no:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`application_no`, '-', -1) AS UNSIGNED)) FROM `student_inquiries` WHERE `application_no` LIKE :prefix");
            $stmt->execute([':prefix' => "APP-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('APP-%s-%04d', $yr, $seq);
}

function createInquiry(array $data, ?string $photoFile = null): array
{
    $fullName  = normalizeText($data['full_name'] ?? '', 255);
    $email     = strtolower(trim((string)($data['email'] ?? '')));
    $mobile    = (string)preg_replace('/[^0-9]/', '', (string)($data['mobile'] ?? ''));
    if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
        $mobile = substr($mobile, 2);
    } elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) {
        $mobile = substr($mobile, 1);
    }
    $dob       = trim((string)($data['date_of_birth'] ?? ''));
    $gender    = trim((string)($data['gender'] ?? ''));
    $address   = normalizeText($data['address'] ?? '', 500);
    $city      = normalizeText($data['city'] ?? '', 100);
    $state     = normalizeText($data['state'] ?? '', 100);
    $pincode   = normalizeText($data['pincode'] ?? '', 20);
    $centreId  = (int)($data['centre_id'] ?? 0);
    $subInstId = (int)($data['submitted_by_institute_id'] ?? 0);
    $regSource = (($centreId > 0 || $subInstId > 0) && ($data['registration_source'] ?? '') === 'institute') ? 'institute' : 'self';
    $idemRaw   = trim((string)($data['idempotency_key'] ?? ''));
    $idemKey   = ($idemRaw !== '' && preg_match('/^[A-Za-z0-9_\-]{16,64}$/', $idemRaw)) ? $idemRaw : null;
    $regDate   = date('Y-m-d');
    $courseIds = array_values(array_unique(array_filter(array_map('intval', (array)($data['course_ids'] ?? [])), static fn($id) => $id > 0)));
    $publishedCourseIds = [];
    $courseNames        = [];

    if ($centreId > 0) {
        $centre = function_exists('getCentreById') ? getCentreById($centreId) : null;
        if (!$centre || $centre['centre_type'] !== 'authorised_centre' || ($centre['auth_status'] ?? 'active') !== 'active' || (int)$centre['status'] !== 1) {
            return ['success' => false, 'code' => 422, 'message' => 'Please select a valid active Authorized Training Institute.'];
        }
    }

    foreach ($courseIds as $cid) {
        $cRow = getActiveCourseBySlugOrId('', $cid);
        if ($cRow) {
            if ($centreId > 0 && function_exists('isCourseAuthorizedForInstitute') && !isCourseAuthorizedForInstitute($centreId, $cid)) {
                return ['success' => false, 'code' => 422, 'message' => 'The selected course "' . $cRow['title'] . '" is not authorized for the chosen training institute.'];
            }
            $publishedCourseIds[] = $cid;
            $courseNames[]        = (string)$cRow['title'];
        }
    }

    if ($fullName === '') {
        return ['success' => false, 'code' => 422, 'message' => 'Full name is required.'];
    }
    if ($email !== '' && (!validateEmail($email) || mb_strlen($email) > 191)) {
        return ['success' => false, 'code' => 422, 'message' => 'Invalid email address.'];
    }
    if (!validatePhone($mobile)) {
        return ['success' => false, 'code' => 422, 'message' => 'Invalid mobile number.'];
    }
    if ($dob !== '' && !isValidDate($dob)) {
        return ['success' => false, 'code' => 422, 'message' => 'Invalid date of birth.'];
    }
    if (empty($publishedCourseIds)) {
        return ['success' => false, 'code' => 422, 'message' => 'Please select a valid published course.'];
    }

    $pdo          = getPdo();
    $placeholders = implode(',', array_fill(0, count($publishedCourseIds), '?'));
    $maxAttempts  = 3;

    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        $pdo->beginTransaction();
        try {
            if ($idemKey !== null) {
                $idemStmt = $pdo->prepare('SELECT `id`, `application_no`, `full_name` FROM `student_inquiries` WHERE `idempotency_key` = :idem LIMIT 1 FOR UPDATE');
                $idemStmt->execute([':idem' => $idemKey]);
                $existingIdem = $idemStmt->fetch();
                if ($existingIdem) {
                    $pdo->commit();
                    return [
                        'success'        => true,
                        'idempotent'     => true,
                        'application_no' => (string)$existingIdem['application_no'],
                        'inquiry_id'     => (int)$existingIdem['id'],
                        'full_name'      => (string)$existingIdem['full_name'],
                    ];
                }
            }

            // Allow siblings / multiple students to share a parent or guardian's email & mobile number.
            // Detect likely accidental duplicate submission of the EXACT same student (name + DOB + course)
            // as a non-blocking warning while relying on `idempotency_key` to prevent repeat POSTs.
            $duplicateWarning = '';
            if ($dob !== '') {
                $dupExact = $pdo->prepare("
                    SELECT si.`application_no`
                    FROM `student_inquiries` si
                    INNER JOIN `student_inquiry_courses` sic ON sic.`inquiry_id` = si.`id`
                    WHERE si.`status` = 'Pending'
                      AND LOWER(TRIM(si.`full_name`)) = LOWER(TRIM(?))
                      AND si.`date_of_birth` = ?
                      AND sic.`course_id` IN ({$placeholders})
                    LIMIT 1
                ");
                $dupExact->execute(array_merge([$fullName, $dob], $publishedCourseIds));
                $matchedApp = $dupExact->fetchColumn();
                if ($matchedApp) {
                    $duplicateWarning = 'Note: A similar pending application (' . (string)$matchedApp . ') exists with the same name, date of birth, and course.';
                }
            }

            $appNo = generateApplicationNo(null, $pdo);
            $stmt  = $pdo->prepare('
                INSERT INTO `student_inquiries`
                (`application_no`, `centre_id`, `registration_source`, `submitted_by_institute_id`, `idempotency_key`, `full_name`, `email`, `mobile`, `date_of_birth`, `gender`, `address`, `city`, `state`, `pincode`, `profile_photo`, `registration_date`, `status`)
                VALUES
                (:app_no, :centre_id, :reg_source, :sub_inst_id, :idem_key, :full_name, :email, :mobile, :dob, :gender, :address, :city, :state, :pincode, :photo, :reg_date, "Pending")
            ');
            $stmt->execute([
                ':app_no'      => $appNo,
                ':centre_id'   => $centreId > 0 ? $centreId : null,
                ':reg_source'  => $regSource,
                ':sub_inst_id' => $subInstId > 0 ? $subInstId : null,
                ':idem_key'    => $idemKey,
                ':full_name'   => $fullName,
                ':email'       => $email,
                ':mobile'      => $mobile,
                ':dob'         => $dob !== '' ? $dob : null,
                ':gender'      => $gender !== '' ? $gender : null,
                ':address'     => $address,
                ':city'        => $city !== '' ? $city : null,
                ':state'       => $state !== '' ? $state : null,
                ':pincode'     => $pincode !== '' ? $pincode : null,
                ':photo'       => $photoFile ?: '',
                ':reg_date'    => $regDate,
            ]);
            $inquiryId = (int)$pdo->lastInsertId();

            $ins = $pdo->prepare('INSERT INTO `student_inquiry_courses` (`inquiry_id`, `course_id`) VALUES (:iid, :cid)');
            foreach ($publishedCourseIds as $cid) {
                $ins->execute([':iid' => $inquiryId, ':cid' => $cid]);
            }

            $pdo->commit();

            if ($centreId > 0 && function_exists('createNotification')) {
                createNotification(
                    'institute',
                    $centreId,
                    'student_inquiry_received',
                    'New Student Inquiry Received',
                    "Student {$fullName} submitted registration inquiry {$appNo} (" . implode(', ', $courseNames) . ").",
                    instituteUrl('students/inquiries.php?search=' . urlencode($appNo)),
                    'student_inquiry',
                    $inquiryId
                );
            } elseif ($centreId <= 0 && function_exists('createNotification')) {
                createNotification(
                    'admin',
                    null,
                    'student_inquiry_received',
                    'New Direct Student Inquiry',
                    "Direct ACESD registration inquiry {$appNo} submitted by {$fullName} (" . implode(', ', $courseNames) . ").",
                    adminUrl('students/inquiries.php?search=' . urlencode($appNo)),
                    'student_inquiry',
                    $inquiryId
                );
            }

            if ($email !== '' && function_exists('sendSystemMail') && defined('MAIL_DRIVER') && MAIL_DRIVER !== 'disabled') {
                $courseSummary = implode(', ', $courseNames);
                $bodyText      = "Hello {$fullName},\n\n"
                    . "We have received your ACESD course enrollment inquiry.\n"
                    . "Application Reference No.: {$appNo}\n"
                    . "Course: {$courseSummary}\n"
                    . "Status: Pending Admissions Review\n\n"
                    . "Our admissions team will review your request and follow up shortly.\n";
                try {
                    sendSystemMail($email, "Enrollment Inquiry Received ({$appNo}) — " . APP_NAME, $bodyText);
                } catch (Throwable $mailEx) {
                    logAppError('Inquiry confirmation mail error: ' . $mailEx->getMessage(), 'warning');
                }
            }

            return [
                'success'           => true,
                'application_no'    => $appNo,
                'inquiry_id'        => $inquiryId,
                'full_name'         => $fullName,
                'duplicate_warning' => $duplicateWarning,
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $sqlState = (string)$e->getCode();
            $msg      = $e->getMessage();
            $isRetryable = in_array($sqlState, ['40001', 'HY000', '23000'], true)
                && (str_contains($msg, '1213') || str_contains($msg, '1205') || str_contains($msg, '1062') || stripos($msg, 'deadlock') !== false);
            if ($isRetryable && $attempt < $maxAttempts) {
                usleep(25000 * $attempt);
                continue;
            }
            logAppError('createInquiry failed: ' . $msg);
            return ['success' => false, 'code' => 500, 'message' => 'Unable to submit registration. Please try again.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            logAppError('createInquiry failed: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'Unable to submit registration. Please try again.'];
        }
    }

    return ['success' => false, 'code' => 500, 'message' => 'Unable to submit registration. Please try again.'];
}

function getInquiryById(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT i.*, u.`name` AS reviewer_name, ce.`centre_code`, ce.`centre_name`,
               ia.`username` AS reviewer_institute_username
        FROM `student_inquiries` i
        LEFT JOIN `users` u ON u.`id` = i.`reviewed_by`
        LEFT JOIN `centres` ce ON ce.`id` = i.`centre_id`
        LEFT JOIN `institute_accounts` ia ON ia.`id` = i.`reviewed_by_institute_id`
        WHERE i.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getInquiryCourses(int $inquiryId): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT c.`id`, c.`title` AS name FROM `student_inquiry_courses` sic INNER JOIN `courses` c ON c.`id` = sic.`course_id` WHERE sic.`inquiry_id` = :iid ORDER BY c.`title` ASC');
    $stmt->execute([':iid' => $inquiryId]);
    return $stmt->fetchAll();
}

function listInquiries(array $filters = [], int $page = 1, int $limit = 25): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = in_array($limit, [10, 25, 50, 100], true) ? $limit : 25;
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(i.`application_no` LIKE :s1 OR i.`full_name` LIKE :s2 OR i.`email` LIKE :s3 OR i.`mobile` LIKE :s4)';
        $params[':s1'] = $s;
        $params[':s2'] = $s;
        $params[':s3'] = $s;
        $params[':s4'] = $s;
    }
    if (!empty($filters['status']) && $filters['status'] !== 'all') {
        $where[] = 'i.`status` = :status';
        $params[':status'] = (string)$filters['status'];
    }
    if (!empty($filters['centre_id']) && (int)$filters['centre_id'] > 0) {
        $where[] = 'i.`centre_id` = :centre_id';
        $params[':centre_id'] = (int)$filters['centre_id'];
    }
    if (!empty($filters['registration_source']) && $filters['registration_source'] !== 'all') {
        $where[] = 'i.`registration_source` = :rsrc';
        $params[':rsrc'] = (string)$filters['registration_source'];
    }
    if (!empty($filters['course_id']) && (int)$filters['course_id'] > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM `student_inquiry_courses` sic WHERE sic.`inquiry_id` = i.`id` AND sic.`course_id` = :cid)';
        $params[':cid'] = (int)$filters['course_id'];
    }
    if (!empty($filters['date_from'])) {
        $where[] = 'DATE(i.`created_at`) >= :dfrom';
        $params[':dfrom'] = (string)$filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[] = 'DATE(i.`created_at`) <= :dto';
        $params[':dto'] = (string)$filters['date_to'];
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `student_inquiries` i WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT i.*, ce.`centre_code`, ce.`centre_name`
        FROM `student_inquiries` i
        LEFT JOIN `centres` ce ON ce.`id` = i.`centre_id`
        WHERE {$whereSql}
        ORDER BY i.`id` DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Batch-load courses for all inquiries on page
    if (!empty($rows)) {
        $ids          = array_map(static fn($r) => (int)$r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $cStmt        = $pdo->prepare("SELECT sic.`inquiry_id`, c.`id`, c.`title` AS name FROM `student_inquiry_courses` sic INNER JOIN `courses` c ON c.`id` = sic.`course_id` WHERE sic.`inquiry_id` IN ({$placeholders}) ORDER BY c.`title` ASC");
        $cStmt->execute($ids);
        $byInq = [];
        foreach ($cStmt->fetchAll() as $cr) {
            $byInq[(int)$cr['inquiry_id']][] = ['id' => (int)$cr['id'], 'name' => $cr['name']];
        }
        foreach ($rows as &$r) {
            $r['courses'] = $byInq[(int)$r['id']] ?? [];
        }
        unset($r);
    }

    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function acceptInquiry(int $inquiryId, int $adminId, array $extraData = [], ?int $instituteAccountId = null, int $scopeCentreId = 0): array
{
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $lockStmt = $pdo->prepare('SELECT * FROM `student_inquiries` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $lockStmt->execute([':id' => $inquiryId]);
        $inquiry = $lockStmt->fetch();
        if (!$inquiry) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Inquiry not found.'];
        }
        if ($scopeCentreId > 0 && (int)($inquiry['centre_id'] ?? 0) !== $scopeCentreId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Access denied: inquiry does not belong to this institute.'];
        }
        if ($inquiry['status'] !== 'Pending') {
            $pdo->rollBack();
            return [
                'success' => false,
                'message' => $inquiry['status'] === 'Accepted'
                    ? 'This registration has already been accepted.'
                    : 'This registration has been rejected and cannot be accepted.',
            ];
        }

        $inqCentreId = (int)($inquiry['centre_id'] ?? 0);
        if ($inqCentreId > 0) {
            $centre = function_exists('getCentreById') ? getCentreById($inqCentreId) : null;
            if (!$centre || $centre['centre_type'] !== 'authorised_centre' || ($centre['auth_status'] ?? 'active') !== 'active' || (int)$centre['status'] !== 1) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Associated institute is not active.'];
            }
        }

        $courses = getInquiryCourses($inquiryId);
        if (empty($courses)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'No courses found for this inquiry.'];
        }

        if ($inqCentreId > 0 && function_exists('isCourseAuthorizedForInstitute')) {
            foreach ($courses as $cItem) {
                if (!isCourseAuthorizedForInstitute($inqCentreId, (int)$cItem['id'])) {
                    $pdo->rollBack();
                    return ['success' => false, 'message' => 'Course "' . $cItem['name'] . '" is not currently authorized for this institute.'];
                }
            }
        }

        $registrationNo = normalizeText($extraData['registration_no'] ?? '', 100);
        $enrollmentNo   = mb_substr(trim((string)($extraData['enrollment_no'] ?? '')), 0, 100);
        $batchCode      = normalizeText($extraData['batch_code'] ?? '', 100);
        $enrollmentNos  = (array)($extraData['enrollment_nos'] ?? []);
        if ($enrollmentNo === '' && count($courses) === 1) {
            $enrollmentNo = normalizeText($enrollmentNos[(int)$courses[0]['id']] ?? '', 100);
        }

        $reuseStudentId = (int)($extraData['existing_student_id'] ?? 0);
        $studentDbId    = 0;
        $studentCode    = '';

        if ($reuseStudentId > 0) {
            $exStuStmt = $pdo->prepare('SELECT `id`, `student_id` FROM `students` WHERE `id` = :sid LIMIT 1 FOR UPDATE');
            $exStuStmt->execute([':sid' => $reuseStudentId]);
            $exStu = $exStuStmt->fetch();
            if (!$exStu) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Selected existing student record not found.'];
            }
            $studentDbId = (int)$exStu['id'];
            $studentCode = (string)$exStu['student_id'];
        } else {
            $studentCode = generateStudentId(null, $pdo);
            $regDate     = $inquiry['registration_date'] ?: date('Y-m-d');

            $stmt = $pdo->prepare('
                INSERT INTO `students`
                (`student_id`, `name`, `pfp`, `registration_no`, `enrollment_no`, `full_name`, `email`, `mobile`, `date_of_birth`, `gender`, `address`, `city`, `state`, `pincode`, `profile_photo`, `registration_date`, `status`)
                VALUES
                (:student_id, :name, :pfp, :reg_no, :enr_no, :full_name, :email, :mobile, :dob, :gender, :address, :city, :state, :pincode, :photo, :reg_date, "Not Certified")
            ');
            $stmt->execute([
                ':student_id' => $studentCode,
                ':name'       => $inquiry['full_name'] ?? '',
                ':pfp'        => $inquiry['profile_photo'] ?? '',
                ':reg_no'     => $registrationNo,
                ':enr_no'     => $enrollmentNo,
                ':full_name'  => $inquiry['full_name'] ?? '',
                ':email'      => $inquiry['email'] ?? '',
                ':mobile'     => $inquiry['mobile'] ?? '',
                ':dob'        => $inquiry['date_of_birth'] ?: null,
                ':gender'     => $inquiry['gender'] ?: null,
                ':address'    => $inquiry['address'] ?? '',
                ':city'       => $inquiry['city'] ?? null,
                ':state'      => $inquiry['state'] ?? null,
                ':pincode'    => $inquiry['pincode'] ?? null,
                ':photo'      => $inquiry['profile_photo'] ?? '',
                ':reg_date'   => $regDate,
            ]);
            $studentDbId = (int)$pdo->lastInsertId();
        }

        // Preserve original registration source ('self' or 'institute')!
        $origSource = in_array($inquiry['registration_source'] ?? '', ['self', 'institute'], true)
            ? (string)$inquiry['registration_source']
            : ($inqCentreId > 0 ? 'self' : null);

        $assignedCharge = function_exists('getGlobalCertificationCharge') ? getGlobalCertificationCharge($pdo) : '500.00';

        $chkEnr = $pdo->prepare('SELECT `id` FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid LIMIT 1');
        $ins    = $pdo->prepare('
            INSERT INTO `student_courses`
            (`student_id`, `course_id`, `centre_id`, `registration_no`, `enrollment_no`, `batch_code`, `status`, `enrollment_source`, `registration_source`, `registered_by_institute_id`, `certification_charge`)
            VALUES
            (:sid, :cid, :centre_id, :reg_no, :enr_no, :batch_code, "active", "inquiry", :reg_source, :reg_by_inst, :cert_charge)
        ');
        $enrolledScMap = [];
        foreach ($courses as $course) {
            $cid = (int)$course['id'];
            $chkEnr->execute([':sid' => $studentDbId, ':cid' => $cid]);
            if ($chkEnr->fetch()) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'This student is already enrolled in ' . $course['name'] . '.'];
            }
            $ins->execute([
                ':sid'         => $studentDbId,
                ':cid'         => $cid,
                ':centre_id'   => $inqCentreId > 0 ? $inqCentreId : null,
                ':reg_no'      => $registrationNo,
                ':enr_no'      => $enrollmentNo,
                ':batch_code'  => $batchCode !== '' ? $batchCode : null,
                ':reg_source'  => $origSource,
                ':reg_by_inst' => !empty($inquiry['submitted_by_institute_id']) ? (int)$inquiry['submitted_by_institute_id'] : $instituteAccountId,
                ':cert_charge' => $assignedCharge,
            ]);
            $enrolledScMap[] = [
                'course_id'         => $cid,
                'course_name'       => (string)$course['name'],
                'student_course_id' => (int)$pdo->lastInsertId(),
            ];
        }

        // Automatically generate canonical permanent Registration No. ONLY inside the same transaction.
        // Enrollment Numbers are generated strictly during final confirmed certificate generation.
        $finalRegNo = $registrationNo;
        $allocatedEnrollments = [];
        if ($finalRegNo === '' && function_exists('allocateStudentRegistrationNumber')) {
            $regRes = allocateStudentRegistrationNumber($pdo, $studentDbId);
            if (empty($regRes['success'])) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => (string)($regRes['message'] ?? 'Unable to generate registration number automatically.'),
                ];
            }
            $finalRegNo = (string)($regRes['registration_no'] ?? '');
        }
        // Only carry enrollment numbers forward if explicitly supplied by a legacy manual workflow
        if ($enrollmentNo !== '') {
            foreach ($enrolledScMap as $ec) {
                $allocatedEnrollments[] = [
                    'course_id'     => $ec['course_id'],
                    'course_name'   => $ec['course_name'],
                    'enrollment_no' => $enrollmentNo,
                ];
            }
        }

        $upd = $pdo->prepare('
            UPDATE `student_inquiries`
            SET `status` = "Accepted",
                `reviewed_by` = :admin_id,
                `reviewed_by_institute_id` = :inst_acc_id,
                `approved_student_id` = :stu_db_id,
                `reviewed_at` = :now
            WHERE `id` = :iid
        ');
        $upd->execute([
            ':admin_id'    => $adminId > 0 ? $adminId : null,
            ':inst_acc_id' => $instituteAccountId,
            ':stu_db_id'   => $studentDbId,
            ':now'         => date('Y-m-d H:i:s'),
            ':iid'         => $inquiryId,
        ]);

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'inquiry_accepted',
                'student',
                $studentDbId,
                'Accepted registration inquiry #' . $inquiryId . ' into student ' . $studentCode . ($inqCentreId > 0 ? " (Centre #{$inqCentreId}, source={$origSource})" : ''),
                $adminId > 0 ? $adminId : null
            );
        }
        if ($inqCentreId > 0 && function_exists('createNotification')) {
            createNotification(
                'institute',
                $inqCentreId,
                'student_inquiry_accepted',
                'Student Inquiry Approved',
                "Inquiry {$inquiry['application_no']} ({$inquiry['full_name']}) was approved as Student {$studentCode}.",
                instituteUrl('students/view.php?id=' . $studentDbId),
                'student',
                $studentDbId
            );
        }
        $centreLabel = ($inqCentreId > 0 && !empty($centre))
            ? ((string)($centre['centre_name'] ?? 'Institute') . (!empty($centre['centre_code']) ? ' (' . (string)$centre['centre_code'] . ')' : ''))
            : 'Direct Registration — ACESD';

        return [
            'success'         => true,
            'student_id'      => $studentCode,
            'student_db_id'   => $studentDbId,
            'application_no'  => (string)($inquiry['application_no'] ?? ''),
            'full_name'       => (string)($inquiry['full_name'] ?? ''),
            'registration_no' => $finalRegNo,
            'enrollment_nos'  => $allocatedEnrollments,
            'courses'         => array_map(static fn(array $c): string => (string)$c['name'], $courses),
            'centre_label'    => $centreLabel,
            'profile_photo'   => (string)($inquiry['profile_photo'] ?? ''),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('acceptInquiry failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to accept registration. Please try again.'];
    }
}

function rejectInquiry(int $inquiryId, int $adminId, string $reason = '', ?int $instituteAccountId = null, int $scopeCentreId = 0): array
{
    $inquiry = getInquiryById($inquiryId);
    if (!$inquiry) {
        return ['success' => false, 'message' => 'Inquiry not found.'];
    }
    if ($scopeCentreId > 0 && (int)($inquiry['centre_id'] ?? 0) !== $scopeCentreId) {
        return ['success' => false, 'message' => 'Access denied: inquiry does not belong to this institute.'];
    }
    if ($inquiry['status'] === 'Accepted') {
        return ['success' => false, 'message' => 'Cannot reject an already accepted registration.'];
    }
    if ($scopeCentreId > 0 && trim($reason) === '') {
        return ['success' => false, 'message' => 'Please enter a rejection reason.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        UPDATE `student_inquiries`
        SET `status` = "Rejected",
            `admin_notes` = :notes,
            `reviewed_by` = :admin_id,
            `reviewed_by_institute_id` = :inst_acc_id,
            `reviewed_at` = :now
        WHERE `id` = :iid
    ');
    $ok   = $stmt->execute([
        ':notes'       => mb_substr(trim($reason), 0, 1000),
        ':admin_id'    => $adminId > 0 ? $adminId : null,
        ':inst_acc_id' => $instituteAccountId,
        ':now'         => date('Y-m-d H:i:s'),
        ':iid'         => $inquiryId,
    ]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('inquiry_rejected', 'student_inquiry', $inquiryId, 'Rejected inquiry ' . $inquiry['application_no'] . ($scopeCentreId > 0 ? " by institute #{$scopeCentreId}" : ''), $adminId > 0 ? $adminId : null);
    }
    return $ok ? ['success' => true] : ['success' => false, 'message' => 'Update failed.'];
}

function reopenInquiry(int $inquiryId, int $adminId, ?int $instituteAccountId = null, int $scopeCentreId = 0): array
{
    $inquiry = getInquiryById($inquiryId);
    if (!$inquiry) {
        return ['success' => false, 'message' => 'Inquiry not found.'];
    }
    if ($scopeCentreId > 0 && (int)($inquiry['centre_id'] ?? 0) !== $scopeCentreId) {
        return ['success' => false, 'message' => 'Access denied for this inquiry.'];
    }
    if ($inquiry['status'] !== 'Rejected') {
        return ['success' => false, 'message' => 'Only rejected inquiries can be reopened.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare(
        'UPDATE `student_inquiries`
            SET `status` = "Pending",
                `admin_notes` = NULL,
                `reviewed_by` = NULL,
                `reviewed_by_institute_id` = NULL,
                `reviewed_at` = NULL
          WHERE `id` = :iid'
    );
    $ok   = $stmt->execute([':iid' => $inquiryId]);
    if ($ok && function_exists('logActivity')) {
        $actorType = $adminId > 0 ? 'admin' : 'institute';
        $actorId = $adminId > 0 ? $adminId : (int)($instituteAccountId ?? 0);
        if ($actorId > 0) {
            logActivity('Reopen Inquiry', 'inquiry', $inquiryId, 'Reopened inquiry #' . ($inquiry['application_no'] ?? $inquiryId), $actorId, $actorType);
        }
    }
    return $ok ? ['success' => true] : ['success' => false, 'message' => 'Update failed.'];
}

function getInquiryStats(int $scopeCentreId = 0): array
{
    $pdo  = getPdo();
    if ($scopeCentreId > 0) {
        $stmt = $pdo->prepare('SELECT `status`, COUNT(*) AS cnt FROM `student_inquiries` WHERE `centre_id` = :cid GROUP BY `status`');
        $stmt->execute([':cid' => $scopeCentreId]);
    } else {
        $stmt = $pdo->prepare('SELECT `status`, COUNT(*) AS cnt FROM `student_inquiries` GROUP BY `status`');
        $stmt->execute();
    }
    $rows = $stmt->fetchAll();
    $stats = ['Pending' => 0, 'Accepted' => 0, 'Rejected' => 0];
    foreach ($rows as $r) {
        $stats[(string)$r['status']] = (int)$r['cnt'];
    }
    return $stats;
}

/**
 * Safely delete an eligible unapproved student inquiry (Pending or Rejected only).
 * Accepted inquiries, linked students, and ACETECH records are strictly protected.
 */
function deleteStudentInquiry(int $inquiryId, int $adminId = 0, int $scopeCentreId = 0): array
{
    if ($inquiryId <= 0) {
        return ['success' => false, 'message' => 'Invalid inquiry ID.'];
    }
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT `id`, `application_no`, `centre_id`, `full_name`, `status`, `approved_student_id`, `registration_source`, `profile_photo` FROM `student_inquiries` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $inquiryId]);
        $inq = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$inq) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Student inquiry not found.'];
        }
        if ($scopeCentreId > 0 && (int)($inq['centre_id'] ?? 0) !== $scopeCentreId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Access denied: inquiry does not belong to your institute.'];
        }
        if (($inq['status'] ?? '') === 'Accepted' || !empty($inq['approved_student_id'])) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Accepted inquiries are linked to enrolled student records and cannot be deleted.'];
        }
        if (strtolower((string)($inq['registration_source'] ?? '')) === 'acetech') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'ACETECH-linked inquiries are protected and cannot be deleted.'];
        }

        $pdo->prepare('DELETE FROM `student_inquiry_courses` WHERE `inquiry_id` = :id')->execute([':id' => $inquiryId]);
        $pdo->prepare('DELETE FROM `student_inquiries` WHERE `id` = :id')->execute([':id' => $inquiryId]);
        $pdo->commit();

        if (!empty($inq['profile_photo']) && function_exists('safeUnlinkUpload')) {
            safeUnlinkUpload('students', (string)$inq['profile_photo']);
        }
        if (function_exists('logAdminActivity')) {
            $actorNote = $scopeCentreId > 0 ? "by institute #{$scopeCentreId}" : 'by main admin';
            logAdminActivity(
                'student_inquiry_deleted',
                'student_inquiry',
                $inquiryId,
                "Deleted unapproved student inquiry {$inq['application_no']} ({$inq['full_name']}) {$actorNote}.",
                $adminId > 0 ? $adminId : null
            );
        }
        return ['success' => true, 'message' => 'Student inquiry deleted successfully.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('deleteStudentInquiry failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to delete student inquiry.'];
    }
}
