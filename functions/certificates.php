<?php
declare(strict_types=1);

/**
 * Certificate Issuance, Status Synchronization & Public Verification (PDO)
 */

function generateCertificateId(?string $year = null, ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $yr  = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq = nextAtomicSequence(
        $pdo,
        'cert_id:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`certificate_id`, '-', -1) AS UNSIGNED)) FROM `certificates` WHERE `certificate_id` LIKE :prefix");
            $stmt->execute([':prefix' => "ACESD-CERT-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('ACESD-CERT-%s-%04d', $yr, $seq);
}

function recalculateStudentStatus(int $studentId): string
{
    $pdo       = getPdo();
    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM `student_courses` WHERE `student_id` = :sid');
    $totalStmt->execute([':sid' => $studentId]);
    $total = (int)$totalStmt->fetchColumn();

    if ($total === 0) {
        $status = 'Not Certified';
    } else {
        $certStmt = $pdo->prepare('
            SELECT COUNT(DISTINCT COALESCE(cc.`course_id`, c.`course_id`))
            FROM `certificates` c
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            WHERE c.`student_id` = :sid AND c.`status` = "valid" AND COALESCE(cc.`course_id`, c.`course_id`) IS NOT NULL
        ');
        $certStmt->execute([':sid' => $studentId]);
        $certified = (int)$certStmt->fetchColumn();

        if ($certified === 0) {
            $status = 'Not Certified';
        } elseif ($certified >= $total) {
            $status = 'Certified';
        } else {
            $status = 'Partially Certified';
        }
    }

    $upd = $pdo->prepare('UPDATE `students` SET `status` = :status WHERE `id` = :sid');
    $upd->execute([':status' => $status, ':sid' => $studentId]);
    return $status;
}

function getStudentCoursesCertStatus(int $studentId): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT c.`id` AS course_id, COALESCE(NULLIF(c.`title`, ""), c.`name`) AS course_name,
               sc.`id` AS student_course_id,
               sc.`registration_no` AS sc_registration_no,
               sc.`enrollment_no` AS sc_enrollment_no,
               sc.`status` AS sc_status,
               sc.`created_at` AS enrolled_at,
               cert.`certificate_id`, cert.`issue_date`, cert.`status` AS cert_status, cert.`grade`, cert.`id` AS cert_db_id,
               cert.`registration_no` AS cert_registration_no,
               cert.`enrollment_no` AS cert_enrollment_no
        FROM `student_courses` sc
        INNER JOIN `courses` c ON c.`id` = sc.`course_id`
        LEFT JOIN (
            SELECT c2.`id`, c2.`certificate_id`, c2.`issue_date`, c2.`status`, c2.`grade`,
                   c2.`registration_no`, c2.`enrollment_no`, COALESCE(cc.`course_id`, c2.`course_id`) AS course_id
            FROM `certificates` c2
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c2.`id`
            WHERE c2.`student_id` = :sid1 AND c2.`status` = "valid"
        ) cert ON cert.`course_id` = sc.`course_id`
        WHERE sc.`student_id` = :sid2
        ORDER BY course_name ASC
    ');
    $stmt->execute([':sid1' => $studentId, ':sid2' => $studentId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $row['is_certified']    = !empty($row['certificate_id']);
        $row['registration_no'] = !empty($row['sc_registration_no']) ? $row['sc_registration_no'] : (!empty($row['cert_registration_no']) ? $row['cert_registration_no'] : '');
        $row['enrollment_no']   = !empty($row['sc_enrollment_no']) ? $row['sc_enrollment_no'] : (!empty($row['cert_enrollment_no']) ? $row['cert_enrollment_no'] : '');
        $rows[] = $row;
    }
    return $rows;
}

function certifyStudent(int $studentId, ?int $issuedBy = null): array
{
    if ($studentId <= 0) {
        return ['success' => false, 'message' => 'Invalid student.'];
    }
    $student = getStudentById($studentId);
    if (!$student) {
        return ['success' => false, 'message' => 'Student not found.'];
    }

    $pdo      = getPdo();
    $existChk = $pdo->prepare('SELECT `id` FROM `certificates` WHERE `student_id` = :sid LIMIT 1');
    $existChk->execute([':sid' => $studentId]);
    if ($existChk->fetch()) {
        return ['success' => false, 'message' => 'Student already certified.'];
    }

    $courseRows = getVerifiedStudentCourses($studentId);
    if (empty($courseRows)) {
        return ['success' => false, 'message' => 'Add courses before certifying the student.'];
    }

    $pdo->beginTransaction();
    try {
        $certificateId = generateCertificateId();
        $issueDate     = date('Y-m-d');
        $soleCourseId  = count($courseRows) === 1 ? (int)$courseRows[0]['id'] : null;
        $stmt = $pdo->prepare('INSERT INTO `certificates` (`certificate_id`, `student_id`, `course_id`, `registration_no`, `enrollment_no`, `issue_date`, `status`, `issued_by`) VALUES (:cid, :sid, :course_id, :reg, :enr, :idate, "valid", :issued_by)');
        $stmt->execute([
            ':cid'       => $certificateId,
            ':sid'       => $studentId,
            ':course_id' => $soleCourseId,
            ':reg'       => (string)($student['registration_no'] ?? ''),
            ':enr'       => (string)($student['enrollment_no'] ?? ''),
            ':idate'     => $issueDate,
            ':issued_by' => $issuedBy,
        ]);
        $certDbId = (int)$pdo->lastInsertId();

        $ins = $pdo->prepare('INSERT INTO `certificate_courses` (`certificate_id`, `course_id`) VALUES (:cert_id, :course_id)');
        $updSC = $pdo->prepare('UPDATE `student_courses` SET `certification_status` = "certified" WHERE `student_id` = :sid AND `course_id` = :course_id');
        foreach ($courseRows as $course) {
            $cid = (int)$course['id'];
            $ins->execute([':cert_id' => $certDbId, ':course_id' => $cid]);
            $updSC->execute([':sid' => $studentId, ':course_id' => $cid]);
        }

        $upd = $pdo->prepare('UPDATE `students` SET `status` = "Certified" WHERE `id` = :sid');
        $upd->execute([':sid' => $studentId]);

        $pdo->commit();
        return ['success' => true, 'certificate_id' => $certificateId, 'student_id' => $studentId, 'issue_date' => $issueDate];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('certifyStudent failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to certify student.'];
    }
}

function certifyStudentCourse(
    int $studentId,
    int $courseId,
    ?int $issuedBy = null,
    string $grade = '',
    ?string $registrationNo = null,
    ?string $enrollmentNo = null
): array {
    if ($studentId <= 0) {
        return ['success' => false, 'message' => 'Invalid student.'];
    }
    if ($courseId <= 0) {
        return ['success' => false, 'message' => 'Invalid course.'];
    }

    $student = getStudentById($studentId);
    if (!$student) {
        return ['success' => false, 'message' => 'Student not found.'];
    }
    $course = getCourseById($courseId);
    if (!$course) {
        return ['success' => false, 'message' => 'Course not found.'];
    }

    $pdo         = getPdo();
    $enrollCheck = $pdo->prepare('SELECT `id` FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid LIMIT 1');
    $enrollCheck->execute([':sid' => $studentId, ':cid' => $courseId]);
    if (!$enrollCheck->fetch()) {
        return ['success' => false, 'message' => 'Student is not enrolled in this course.'];
    }

    $existCheck = $pdo->prepare('
        SELECT c.`id`
        FROM `certificates` c
        LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
        WHERE c.`student_id` = :sid AND COALESCE(cc.`course_id`, c.`course_id`) = :cid AND c.`status` = "valid"
        LIMIT 1
    ');
    $existCheck->execute([':sid' => $studentId, ':cid' => $courseId]);
    if ($existCheck->fetch()) {
        return ['success' => false, 'message' => 'This course is already certified for this student.'];
    }

    $startedTxn = !$pdo->inTransaction();
    if ($startedTxn) {
        $pdo->beginTransaction();
    }
    try {
        $regVal = mb_substr(trim((string)($registrationNo ?? '')), 0, 100);
        $enrVal = mb_substr(trim((string)($enrollmentNo ?? '')), 0, 100);

        $updSC = $pdo->prepare('UPDATE `student_courses` SET `registration_no` = :reg, `enrollment_no` = :enr, `certification_status` = "certified" WHERE `student_id` = :sid AND `course_id` = :cid');
        $updSC->execute([':reg' => $regVal, ':enr' => $enrVal, ':sid' => $studentId, ':cid' => $courseId]);

        if (empty($student['registration_no']) || empty($student['enrollment_no'])) {
            $newStuReg = !empty($student['registration_no']) ? $student['registration_no'] : $regVal;
            $newStuEnr = !empty($student['enrollment_no']) ? $student['enrollment_no'] : $enrVal;
            $updStu = $pdo->prepare('UPDATE `students` SET `registration_no` = :reg, `enrollment_no` = :enr WHERE `id` = :sid');
            $updStu->execute([':reg' => $newStuReg, ':enr' => $newStuEnr, ':sid' => $studentId]);
        }

        $certificateId = generateCertificateId(null, $pdo);
        $issueDate     = date('Y-m-d');
        $gradeVal      = normalizeText($grade, 10);

        $stmt = $pdo->prepare('
            INSERT INTO `certificates`
            (`certificate_id`, `student_id`, `course_id`, `registration_no`, `enrollment_no`, `issue_date`, `status`, `issued_by`, `grade`)
            VALUES
            (:cert_id, :sid, :course_id, :reg, :enr, :idate, "valid", :issued_by, :grade)
        ');
        $stmt->execute([
            ':cert_id'   => $certificateId,
            ':sid'       => $studentId,
            ':course_id' => $courseId,
            ':reg'       => $regVal,
            ':enr'       => $enrVal,
            ':idate'     => $issueDate,
            ':issued_by' => $issuedBy,
            ':grade'     => $gradeVal !== '' ? $gradeVal : null,
        ]);
        $certDbId = (int)$pdo->lastInsertId();

        $ins = $pdo->prepare('INSERT INTO `certificate_courses` (`certificate_id`, `course_id`) VALUES (:cert_db_id, :cid)');
        $ins->execute([':cert_db_id' => $certDbId, ':cid' => $courseId]);

        recalculateStudentStatus($studentId);
        if ($startedTxn) {
            $pdo->commit();
        }

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'certificate_issued',
                'certificate',
                $certDbId,
                'Issued certificate ' . $certificateId . ' for student ' . ($student['student_id'] ?? ('#' . $studentId)) . ' (' . ($course['title'] ?? '') . ')'
            );
        }

        return [
            'success'        => true,
            'cert_db_id'     => $certDbId,
            'certificate_id' => $certificateId,
            'student_id'     => $studentId,
            'course_id'      => $courseId,
            'course_name'    => $course['title'],
            'issue_date'     => $issueDate,
        ];
    } catch (Throwable $e) {
        if ($startedTxn && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('certifyStudentCourse failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to certify course. Please try again.'];
    }
}

function markCertificateDelivered(int $certDbId, int $adminId): array
{
    if ($certDbId <= 0) {
        return ['success' => false, 'message' => 'Invalid certificate ID.'];
    }
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT `id`, `certificate_id`, `status`, `delivery_status` FROM `certificates` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $certDbId]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Certificate not found.'];
        }
        if (strtolower((string)$row['status']) !== 'valid') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only valid certificates can be marked as delivered.'];
        }
        if (($row['delivery_status'] ?? 'issued') === 'delivered') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Certificate is already marked as delivered.'];
        }
        $pdo->prepare("UPDATE `certificates` SET `delivery_status` = 'delivered', `delivered_at` = NOW(), `delivered_by` = :uid WHERE `id` = :id")
            ->execute([':uid' => $adminId > 0 ? $adminId : null, ':id' => $certDbId]);
        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('certificate_delivered', 'certificate', $certDbId, "Marked physical certificate {$row['certificate_id']} as Delivered.", $adminId > 0 ? $adminId : null);
        }
        if (function_exists('createNotification')) {
            // Get institute and student info for notification
            $certInfo = $pdo->prepare('
                SELECT c.`centre_id`, c.`student_id`, cr.`request_no`, s.`student_id` AS student_code, s.`full_name`, s.`name`
                FROM `certificates` c
                LEFT JOIN `certificate_requests` cr ON cr.`certificate_id` = c.`id`
                LEFT JOIN `students` s ON s.`id` = c.`student_id`
                WHERE c.`id` = :id
                LIMIT 1
            ');
            $certInfo->execute([':id' => $certDbId]);
            $cinfo = $certInfo->fetch();
            if ($cinfo && $cinfo['centre_id']) {
                $studentName = $cinfo['full_name'] ?: $cinfo['name'];
                createNotification(
                    'institute',
                    (int)$cinfo['centre_id'],
                    'certificate_delivered',
                    'Certificate Delivered',
                    "Physical certificate {$row['certificate_id']} for {$studentName} (Student: {$cinfo['student_code']}) has been marked as delivered.",
                    instituteUrl('certificates/requests.php?status=issued&search=' . urlencode((string)$cinfo['request_no'])),
                    'certificate',
                    (int)$cinfo['id']
                );
            }
        }
        return ['success' => true, 'message' => "Certificate {$row['certificate_id']} marked as Delivered."];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('markCertificateDelivered failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to update delivery status.'];
    }
}

function revokeCertificateByCode(string $certificateCode): bool
{
    $certCode = trim($certificateCode);
    if ($certCode === '') {
        return false;
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare('SELECT `id`, `student_id`, `course_id` FROM `certificates` WHERE `certificate_id` = :cid LIMIT 1');
        $find->execute([':cid' => $certCode]);
        $certData = $find->fetch();
        if (!$certData) {
            $pdo->rollBack();
            return false;
        }

        $ccStmt = $pdo->prepare('SELECT `course_id` FROM `certificate_courses` WHERE `certificate_id` = :cert_db_id');
        $ccStmt->execute([':cert_db_id' => (int)$certData['id']]);
        $linkedCourseIds = array_map('intval', $ccStmt->fetchAll(PDO::FETCH_COLUMN));
        if (!empty($certData['course_id'])) {
            $linkedCourseIds[] = (int)$certData['course_id'];
        }
        $linkedCourseIds = array_values(array_unique(array_filter($linkedCourseIds, static fn($v) => $v > 0)));
        if (!empty($linkedCourseIds)) {
            $resetSC = $pdo->prepare('UPDATE `student_courses` SET `certification_status` = "not_certified" WHERE `student_id` = :sid AND `course_id` = :cid');
            foreach ($linkedCourseIds as $lcid) {
                $resetSC->execute([':sid' => (int)$certData['student_id'], ':cid' => $lcid]);
            }
        }

        $upd = $pdo->prepare('UPDATE `certificates` SET `status` = "revoked" WHERE `certificate_id` = :cid');
        $upd->execute([':cid' => $certCode]);

        recalculateStudentStatus((int)$certData['student_id']);
        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'certificate_revoked',
                'certificate',
                (int)$certData['id'],
                'Revoked certificate ' . $certCode
            );
        }

        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('revokeCertificateByCode failed: ' . $e->getMessage());
        return false;
    }
}

function findCertificateByCode(string $certificateCode): ?array
{
    $normalized = trim($certificateCode);
    if ($normalized === '') {
        return null;
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT c.*, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, s.`student_id` AS student_code,
               s.`registration_no` AS stu_reg_no, s.`enrollment_no` AS stu_enr_no
        FROM `certificates` c
        INNER JOIN `students` s ON s.`id` = c.`student_id`
        WHERE c.`certificate_id` = :cid
        LIMIT 1
    ');
    $stmt->execute([':cid' => $normalized]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $cStmt = $pdo->prepare('
        SELECT COALESCE(NULLIF(co.`title`, ""), co.`name`) AS title, sc.`registration_no` AS sc_reg_no, sc.`enrollment_no` AS sc_enr_no
        FROM `certificate_courses` cc
        INNER JOIN `courses` co ON co.`id` = cc.`course_id`
        LEFT JOIN `student_courses` sc ON sc.`student_id` = :sid AND sc.`course_id` = cc.`course_id`
        WHERE cc.`certificate_id` = :id
        ORDER BY title ASC
    ');
    $cStmt->execute([':sid' => (int)$row['student_id'], ':id' => (int)$row['id']]);
    $courseRows = $cStmt->fetchAll();

    if (empty($courseRows) && !empty($row['course_id'])) {
        $fbStmt = $pdo->prepare('
            SELECT COALESCE(NULLIF(co.`title`, ""), co.`name`) AS title, sc.`registration_no` AS sc_reg_no, sc.`enrollment_no` AS sc_enr_no
            FROM `courses` co
            LEFT JOIN `student_courses` sc ON sc.`student_id` = :sid AND sc.`course_id` = co.`id`
            WHERE co.`id` = :cid
            LIMIT 1
        ');
        $fbStmt->execute([':sid' => (int)$row['student_id'], ':cid' => (int)$row['course_id']]);
        $fbRow = $fbStmt->fetch();
        if ($fbRow) {
            $courseRows = [$fbRow];
        }
    }

    $courses = [];
    $scReg   = '';
    $scEnr   = '';
    foreach ($courseRows as $cr) {
        $courses[] = (string)$cr['title'];
        if ($scReg === '' && !empty($cr['sc_reg_no'])) {
            $scReg = (string)$cr['sc_reg_no'];
        }
        if ($scEnr === '' && !empty($cr['sc_enr_no'])) {
            $scEnr = (string)$cr['sc_enr_no'];
        }
    }
    $courses = array_values(array_unique($courses));
    $row['courses']         = $courses;
    $row['course_name']     = implode(', ', $courses);
    $row['registration_no'] = !empty($row['registration_no']) ? $row['registration_no'] : ($scReg !== '' ? $scReg : (string)($row['stu_reg_no'] ?? ''));
    $row['enrollment_no']   = !empty($row['enrollment_no']) ? $row['enrollment_no'] : ($scEnr !== '' ? $scEnr : (string)($row['stu_enr_no'] ?? ''));
    return $row;
}

function verifyCertificateCode(string $certificateCode): array
{
    $row = findCertificateByCode($certificateCode);
    if (!$row) {
        return ['valid' => false, 'message' => 'Certificate Not Found'];
    }
    if (strtolower((string)$row['status']) === 'revoked') {
        return [
            'valid'          => false,
            'message'        => 'Certificate Revoked',
            'certificate_id' => $row['certificate_id'],
            'student_name'   => $row['full_name'],
            'status'         => $row['status'],
        ];
    }
    return [
        'valid'           => true,
        'message'         => 'Certificate Verified',
        'certificate_id'  => $row['certificate_id'],
        'student_name'    => $row['full_name'],
        'student_id'      => $row['student_code'] ?? '',
        'student_code'    => $row['student_code'] ?? '',
        'registration_no' => $row['registration_no'] ?? '',
        'enrollment_no'   => $row['enrollment_no'] ?? '',
        'course_name'     => $row['course_name'] ?? '',
        'courses'         => $row['courses'],
        'grade'           => $row['grade'] ?? '',
        'issue_date'      => $row['issue_date'],
        'status'          => $row['status'],
        'delivery_status' => $row['delivery_status'] ?? 'issued',
        'delivered_at'    => $row['delivered_at'] ?? null,
    ];
}

function getCertificateDataForView(string $certificateId = '', int $studentId = 0, int $certDbId = 0): ?array
{
    if ($certificateId === '' && $studentId <= 0 && $certDbId <= 0) {
        return null;
    }

    $pdo   = getPdo();
    if ($certificateId !== '') {
        $where = 'c.`certificate_id` = :val';
        $param = $certificateId;
    } elseif ($certDbId > 0) {
        $where = 'c.`id` = :val';
        $param = $certDbId;
    } else {
        $where = 'c.`student_id` = :val';
        $param = $studentId;
    }
    $stmt   = $pdo->prepare("
        SELECT c.`id`, c.`certificate_id`, c.`student_id`, c.`course_id`, c.`issue_date`, c.`status`, c.`grade`, c.`issued_by`, c.`created_at`, c.`updated_at`,
               COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS full_name, s.`student_id` AS student_code, s.`email`, s.`mobile`,
               COALESCE(NULLIF(c.`registration_no`, ''), MAX(NULLIF(sc.`registration_no`, '')), s.`registration_no`) AS registration_no,
               COALESCE(NULLIF(c.`enrollment_no`, ''), MAX(NULLIF(sc.`enrollment_no`, '')), s.`enrollment_no`) AS enrollment_no,
               COALESCE(GROUP_CONCAT(DISTINCT COALESCE(NULLIF(co.`title`, ''), co.`name`) ORDER BY COALESCE(NULLIF(co.`title`, ''), co.`name`) SEPARATOR ', '), '') AS course_name
        FROM `certificates` c
        INNER JOIN `students` s ON s.`id` = c.`student_id`
        LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
        LEFT JOIN `courses` co ON co.`id` = COALESCE(cc.`course_id`, c.`course_id`)
        LEFT JOIN `student_courses` sc ON sc.`student_id` = c.`student_id` AND sc.`course_id` = COALESCE(cc.`course_id`, c.`course_id`)
        WHERE {$where}
        GROUP BY c.`id`, c.`certificate_id`, c.`student_id`, c.`course_id`, c.`registration_no`, c.`enrollment_no`, c.`issue_date`, c.`status`, c.`grade`, c.`issued_by`, c.`created_at`, c.`updated_at`,
                 s.`full_name`, s.`name`, s.`student_id`, s.`email`, s.`mobile`, s.`registration_no`, s.`enrollment_no`
        ORDER BY c.`id` DESC
        LIMIT 1
    ");
    $stmt->bindValue(':val', $param, is_int($param) ? PDO::PARAM_INT : PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch();
    return $row ?: null;
}

function getStudentAllValidCertificates(int $studentId): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT c.`certificate_id`, c.`grade`, c.`issue_date`,
               COALESCE(GROUP_CONCAT(DISTINCT COALESCE(NULLIF(co.`title`, ""), co.`name`) ORDER BY COALESCE(NULLIF(co.`title`, ""), co.`name`) SEPARATOR ", "), "") AS course_name
        FROM `certificates` c
        LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
        LEFT JOIN `courses` co ON co.`id` = COALESCE(cc.`course_id`, c.`course_id`)
        WHERE c.`student_id` = :sid AND c.`status` = "valid"
        GROUP BY c.`id`, c.`certificate_id`, c.`grade`, c.`issue_date`
        ORDER BY c.`id` DESC
    ');
    $stmt->execute([':sid' => $studentId]);
    return $stmt->fetchAll();
}

function listCertifiedStudents(array $filters = [], int $page = 1, int $limit = 25): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = in_array($limit, [10, 25, 50, 100], true) ? $limit : 25;
    $offset = ($page - 1) * $limit;

    $where  = ['EXISTS (SELECT 1 FROM `certificates` cx WHERE cx.`student_id` = s.`id`)'];
    $params = [];

    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(s.`student_id` LIKE :s1 OR s.`full_name` LIKE :s2 OR s.`name` LIKE :s3 OR s.`registration_no` LIKE :s4 OR s.`enrollment_no` LIKE :s5 OR EXISTS (SELECT 1 FROM `certificates` cx WHERE cx.`student_id` = s.`id` AND cx.`certificate_id` LIKE :s6))';
        $params[':s1'] = $s;
        $params[':s2'] = $s;
        $params[':s3'] = $s;
        $params[':s4'] = $s;
        $params[':s5'] = $s;
        $params[':s6'] = $s;
    }
    if (!empty($filters['cert_status']) && $filters['cert_status'] !== 'all') {
        $where[] = 'EXISTS (SELECT 1 FROM `certificates` cx WHERE cx.`student_id` = s.`id` AND cx.`status` = :cstatus)';
        $params[':cstatus'] = (string)$filters['cert_status'];
    }
    if (!empty($filters['course_id']) && (int)$filters['course_id'] > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM `certificates` cx LEFT JOIN `certificate_courses` ccx ON ccx.`certificate_id` = cx.`id` WHERE cx.`student_id` = s.`id` AND COALESCE(ccx.`course_id`, cx.`course_id`) = :cid)';
        $params[':cid'] = (int)$filters['course_id'];
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `students` s WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT s.`id` AS student_db_id, s.`student_id` AS student_code, COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS full_name, s.`email`, COALESCE(NULLIF(s.`profile_photo`, ''), s.`pfp`) AS profile_photo, s.`registration_no`, s.`enrollment_no`
            FROM `students` s
            WHERE {$whereSql}
            ORDER BY s.`id` DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $studentRows = $stmt->fetchAll();

    // Batch-load certificates to prevent N+1 queries
    $rows = [];
    if (!empty($studentRows)) {
        $ids          = array_map(static fn($r) => (int)$r['student_db_id'], $studentRows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $cStmt        = $pdo->prepare("
            SELECT c.`id`, c.`student_id`, c.`certificate_id`, c.`issue_date`, c.`status`, COALESCE(c.`delivery_status`, 'issued') AS delivery_status, c.`delivered_at`, c.`grade`,
                   COALESCE(NULLIF(c.`registration_no`, ''), MAX(NULLIF(sc.`registration_no`, '')), s.`registration_no`) AS registration_no,
                   COALESCE(NULLIF(c.`enrollment_no`, ''), MAX(NULLIF(sc.`enrollment_no`, '')), s.`enrollment_no`) AS enrollment_no,
                   COALESCE(GROUP_CONCAT(DISTINCT COALESCE(NULLIF(co.`title`, ''), co.`name`) ORDER BY COALESCE(NULLIF(co.`title`, ''), co.`name`) SEPARATOR ', '), '') AS course_name
            FROM `certificates` c
            INNER JOIN `students` s ON s.`id` = c.`student_id`
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            LEFT JOIN `courses` co ON co.`id` = COALESCE(cc.`course_id`, c.`course_id`)
            LEFT JOIN `student_courses` sc ON sc.`student_id` = c.`student_id` AND sc.`course_id` = COALESCE(cc.`course_id`, c.`course_id`)
            WHERE c.`student_id` IN ({$placeholders})
            GROUP BY c.`id`, c.`student_id`, c.`certificate_id`, c.`issue_date`, c.`status`, c.`delivery_status`, c.`delivered_at`, c.`grade`, c.`registration_no`, c.`enrollment_no`, s.`registration_no`, s.`enrollment_no`
            ORDER BY c.`id` ASC
        ");
        $cStmt->execute($ids);
        $byStu = [];
        foreach ($cStmt->fetchAll() as $cr) {
            $byStu[(int)$cr['student_id']][] = $cr;
        }
        foreach ($studentRows as $stu) {
            $stu['certs'] = $byStu[(int)$stu['student_db_id']] ?? [];
            $rows[]       = $stu;
        }
    }

    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
}

/**
 * Evaluate certificate eligibility for a student/course without blocking manual certification.
 */
function getStudentCourseCertificationEligibility(int $studentId, int $courseId): array
{
    $result = [
        'enrolled'           => false,
        'enrollment_status'  => '',
        'already_certified'  => false,
        'certificate_id'     => '',
        'has_lms_lessons'    => false,
        'total_required'     => 0,
        'completed_required' => 0,
        'progress_percent'   => 0,
        'lms_completed'      => false,
        'manual_allowed'     => false,
    ];

    if ($studentId <= 0 || $courseId <= 0) {
        return $result;
    }

    $pdo = getPdo();
    $enrStmt = $pdo->prepare('
        SELECT `status`, `certification_status`
        FROM `student_courses`
        WHERE `student_id` = :sid AND `course_id` = :cid
        LIMIT 1
    ');
    $enrStmt->execute([':sid' => $studentId, ':cid' => $courseId]);
    $enr = $enrStmt->fetch();
    if (!$enr) {
        return $result;
    }

    $result['enrolled'] = true;
    $result['enrollment_status'] = (string)$enr['status'];

    $certStmt = $pdo->prepare('
        SELECT c.`certificate_id`
        FROM `certificates` c
        LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
        WHERE c.`student_id` = :sid AND COALESCE(cc.`course_id`, c.`course_id`) = :cid AND c.`status` = "valid"
        LIMIT 1
    ');
    $certStmt->execute([':sid' => $studentId, ':cid' => $courseId]);
    $existingCert = $certStmt->fetchColumn();
    if ($existingCert) {
        $result['already_certified'] = true;
        $result['certificate_id'] = (string)$existingCert;
    }

    $result['manual_allowed'] = !$result['already_certified'];
    return $result;
}
