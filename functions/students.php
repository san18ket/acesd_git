<?php
declare(strict_types=1);

/**
 * Student Management & Public Profile Lookup Functions (PDO)
 */

function generateStudentId(?string $year = null, ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $yr  = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq = nextAtomicSequence(
        $pdo,
        'student_id:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`student_id`, '-', -1) AS UNSIGNED)) AS max_num FROM `students` WHERE `student_id` LIKE :prefix");
            $stmt->execute([':prefix' => "STU-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('STU-%s-%04d', $yr, $seq);
}

function hydrateStudentRow(array $row): array
{
    $fullName = trim((string)($row['full_name'] ?? ''));
    if ($fullName === '' && isset($row['name'])) {
        $row['full_name'] = trim((string)$row['name']);
    }
    $photo = trim((string)($row['profile_photo'] ?? ''));
    if ($photo === '' && isset($row['pfp'])) {
        $row['profile_photo'] = trim((string)$row['pfp']);
    }
    return $row;
}

function getStudentById(int $studentId): ?array
{
    if ($studentId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT * FROM `students` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $studentId]);
    $row = $stmt->fetch();
    return $row ? hydrateStudentRow($row) : null;
}

function getStudentByStudentCode(string $studentCode): ?array
{
    $code = trim($studentCode);
    if ($code === '') {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT * FROM `students` WHERE `student_id` = :code LIMIT 1');
    $stmt->execute([':code' => $code]);
    $row = $stmt->fetch();
    return $row ? hydrateStudentRow($row) : null;
}

function getStudentByRegistrationNo(string $regNo): ?array
{
    $regNo = trim($regNo);
    if ($regNo === '') {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT s.* FROM `students` s
        WHERE s.`registration_no` = :r1
           OR EXISTS (SELECT 1 FROM `student_courses` sc WHERE sc.`student_id` = s.`id` AND sc.`registration_no` = :r2)
           OR EXISTS (SELECT 1 FROM `certificates` c WHERE c.`student_id` = s.`id` AND c.`registration_no` = :r3)
        LIMIT 1
    ');
    $stmt->execute([':r1' => $regNo, ':r2' => $regNo, ':r3' => $regNo]);
    $row = $stmt->fetch();
    return $row ? hydrateStudentRow($row) : null;
}

function getStudentByEnrollmentNo(string $enrollNo): ?array
{
    $enrollNo = trim($enrollNo);
    if ($enrollNo === '') {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT s.* FROM `students` s
        WHERE s.`enrollment_no` = :e1
           OR EXISTS (SELECT 1 FROM `student_courses` sc WHERE sc.`student_id` = s.`id` AND sc.`enrollment_no` = :e2)
           OR EXISTS (SELECT 1 FROM `certificates` c WHERE c.`student_id` = s.`id` AND c.`enrollment_no` = :e3)
        LIMIT 1
    ');
    $stmt->execute([':e1' => $enrollNo, ':e2' => $enrollNo, ':e3' => $enrollNo]);
    $row = $stmt->fetch();
    return $row ? hydrateStudentRow($row) : null;
}

function findStudentForPublicVerification(string $query): ?array
{
    $q = trim($query);
    if ($q === '') {
        return null;
    }

    $student = getStudentByStudentCode($q)
        ?? getStudentByRegistrationNo($q)
        ?? getStudentByEnrollmentNo($q);

    $pdo = getPdo();
    if (!$student) {
        $cidStmt = $pdo->prepare('SELECT * FROM `students` WHERE `CID` = :cid LIMIT 1');
        $cidStmt->execute([':cid' => $q]);
        $cidRow = $cidStmt->fetch();
        if ($cidRow) {
            $student = hydrateStudentRow($cidRow);
        }
    }

    if (!$student && (is_numeric($q) || (str_starts_with($q, '#') && is_numeric(substr($q, 1))))) {
        $student = getStudentById((int)ltrim($q, '#'));
    }

    if (!$student) {
        $stmt = $pdo->prepare('SELECT `student_id` FROM `certificates` WHERE LOWER(TRIM(`certificate_id`)) = LOWER(TRIM(:cid)) LIMIT 1');
        $stmt->execute([':cid' => $q]);
        $r = $stmt->fetch();
        if ($r && !empty($r['student_id'])) {
            $student = getStudentById((int)$r['student_id']);
        }
    }

    if (!$student) {
        $stmt = $pdo->prepare('SELECT * FROM `students` WHERE LOWER(TRIM(`email`)) = LOWER(TRIM(:q1)) OR TRIM(`mobile`) = TRIM(:q2) OR LOWER(TRIM(`full_name`)) = LOWER(TRIM(:q3)) OR LOWER(TRIM(`name`)) = LOWER(TRIM(:q4)) LIMIT 1');
        $stmt->execute([':q1' => $q, ':q2' => $q, ':q3' => $q, ':q4' => $q]);
        $row = $stmt->fetch();
        $student = $row ? hydrateStudentRow($row) : null;
    }

    return $student;
}

function getVerifiedStudentCourses(int $studentId): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT c.`id`, COALESCE(NULLIF(c.`title`, ""), c.`name`) AS name FROM `student_courses` sc INNER JOIN `courses` c ON c.`id` = sc.`course_id` WHERE sc.`student_id` = :sid ORDER BY name ASC');
    $stmt->execute([':sid' => $studentId]);
    return $stmt->fetchAll();
}

function listStudents(array $filters = [], int $page = 1, int $limit = 10): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(s.`student_id` LIKE :s1 OR s.`full_name` LIKE :s2 OR s.`name` LIKE :s3 OR s.`email` LIKE :s4 OR s.`mobile` LIKE :s5 OR s.`registration_no` LIKE :s6 OR s.`enrollment_no` LIKE :s7 OR s.`CID` LIKE :s8
            OR EXISTS (SELECT 1 FROM `student_courses` scS WHERE scS.`student_id` = s.`id` AND (scS.`registration_no` LIKE :s9 OR scS.`enrollment_no` LIKE :s10))
            OR EXISTS (SELECT 1 FROM `certificates` cS WHERE cS.`student_id` = s.`id` AND (cS.`registration_no` LIKE :s11 OR cS.`enrollment_no` LIKE :s12)))';
        for ($i = 1; $i <= 12; $i++) {
            $params[":s{$i}"] = $s;
        }
    }

    if (!empty($filters['status']) && $filters['status'] !== 'all') {
        $where[] = 's.`status` = :status';
        $params[':status'] = (string)$filters['status'];
    }

    if (!empty($filters['course_id']) && (int)$filters['course_id'] > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM `student_courses` sc WHERE sc.`student_id` = s.`id` AND sc.`course_id` = :cid)';
        $params[':cid'] = (int)$filters['course_id'];
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `students` s WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql  = "SELECT s.* FROM `students` s WHERE {$whereSql} ORDER BY s.`id` DESC LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Batch-load courses to prevent N+1 queries
    if (!empty($rows)) {
        $ids          = array_map(static fn($r) => (int)$r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $cStmt        = $pdo->prepare("SELECT sc.`student_id`, COALESCE(NULLIF(c.`title`, ''), c.`name`) AS name FROM `student_courses` sc INNER JOIN `courses` c ON c.`id` = sc.`course_id` WHERE sc.`student_id` IN ({$placeholders}) ORDER BY name ASC");
        $cStmt->execute($ids);
        $coursesByStudent = [];
        foreach ($cStmt->fetchAll() as $cr) {
            $coursesByStudent[(int)$cr['student_id']][] = $cr['name'];
        }
        foreach ($rows as &$r) {
            $r            = hydrateStudentRow($r);
            $r['courses'] = $coursesByStudent[(int)$r['id']] ?? [];
        }
        unset($r);
    }

    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function addStudent(array $data, ?string $photoFile = null): array
{
    $pdo              = getPdo();
    $studentId        = normalizeText($data['student_id'] ?? '', 50) ?: generateStudentId();
    $registrationNo   = normalizeText($data['registration_no'] ?? '', 100);
    $enrollmentNo     = mb_substr(trim((string)($data['enrollment_no'] ?? '')), 0, 100);
    $fullName         = normalizeText($data['full_name'] ?? '', 255);
    $email            = trim((string)($data['email'] ?? ''));
    $mobile           = (string)preg_replace('/[^0-9]/', '', (string)($data['mobile'] ?? ''));
    if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
        $mobile = substr($mobile, 2);
    } elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) {
        $mobile = substr($mobile, 1);
    }
    $dob              = trim((string)($data['date_of_birth'] ?? ''));
    $gender           = trim((string)($data['gender'] ?? ''));
    $address          = trim((string)($data['address'] ?? ''));
    $registrationDate = trim((string)($data['registration_date'] ?? ''));
    $courseIds        = array_values(array_unique(array_filter(array_map('intval', (array)($data['course_ids'] ?? [])), static fn($id) => $id > 0)));

    if ($fullName === '' || !validateEmail($email) || !validatePhone($mobile) || ($dob !== '' && !isValidDate($dob)) || ($registrationDate !== '' && !isValidDate($registrationDate))) {
        return ['success' => false, 'message' => 'Invalid student data. Please check required fields, email, mobile, and dates.'];
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            INSERT INTO `students`
            (`student_id`, `name`, `pfp`, `registration_no`, `enrollment_no`, `full_name`, `email`, `mobile`, `date_of_birth`, `gender`, `address`, `profile_photo`, `registration_date`, `status`)
            VALUES
            (:student_id, :name, :pfp, :registration_no, :enrollment_no, :full_name, :email, :mobile, :dob, :gender, :address, :profile_photo, :reg_date, :status)
        ');
        $stmt->execute([
            ':student_id'      => $studentId,
            ':name'            => $fullName,
            ':pfp'             => $photoFile ?: '',
            ':registration_no' => $registrationNo,
            ':enrollment_no'   => $enrollmentNo,
            ':full_name'       => $fullName,
            ':email'           => $email,
            ':mobile'          => $mobile,
            ':dob'             => $dob !== '' ? $dob : null,
            ':gender'          => $gender !== '' ? $gender : null,
            ':address'         => $address,
            ':profile_photo'   => $photoFile ?: '',
            ':reg_date'        => $registrationDate !== '' ? $registrationDate : date('Y-m-d'),
            ':status'          => 'Not Certified',
        ]);
        $studentDbId = (int)$pdo->lastInsertId();

        $ins = $pdo->prepare('INSERT INTO `student_courses` (`student_id`, `course_id`, `registration_no`, `enrollment_no`, `status`) VALUES (:sid, :cid, :reg_no, :enr_no, "active")');
        foreach ($courseIds as $cid) {
            if (!getCourseById($cid)) {
                continue;
            }
            $cReg = trim((string)($data['course_reg_no'][$cid] ?? $registrationNo));
            $cEnr = trim((string)($data['course_enr_no'][$cid] ?? $enrollmentNo));
            $ins->execute([
                ':sid'    => $studentDbId,
                ':cid'    => $cid,
                ':reg_no' => mb_substr($cReg, 0, 100),
                ':enr_no' => mb_substr($cEnr, 0, 100),
            ]);
        }

        $pdo->commit();
        return ['success' => true, 'student_id' => $studentDbId, 'student_code' => $studentId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('addStudent failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to save student (check for duplicate Student ID).'];
    }
}

function updateStudent(int $studentId, array $data, ?string $photoFile = null): array
{
    $existing = getStudentById($studentId);
    if (!$existing) {
        return ['success' => false, 'message' => 'Student not found.'];
    }

    $registrationNo   = normalizeText($data['registration_no'] ?? '', 100);
    $enrollmentNo     = mb_substr(trim((string)($data['enrollment_no'] ?? '')), 0, 100);
    $fullName         = normalizeText($data['full_name'] ?? '', 255);
    $email            = trim((string)($data['email'] ?? ''));
    $mobile           = (string)preg_replace('/[^0-9]/', '', (string)($data['mobile'] ?? ''));
    if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
        $mobile = substr($mobile, 2);
    } elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) {
        $mobile = substr($mobile, 1);
    }
    $dob              = trim((string)($data['date_of_birth'] ?? ''));
    $gender           = trim((string)($data['gender'] ?? ''));
    $address          = trim((string)($data['address'] ?? ''));
    $registrationDate = trim((string)($data['registration_date'] ?? ''));
    $courseIds        = array_values(array_unique(array_filter(array_map('intval', (array)($data['course_ids'] ?? [])), static fn($id) => $id > 0)));

    if ($fullName === '' || !validateEmail($email) || !validatePhone($mobile) || ($dob !== '' && !isValidDate($dob)) || ($registrationDate !== '' && !isValidDate($registrationDate))) {
        return ['success' => false, 'message' => 'Invalid student data.'];
    }

    $pdo     = getPdo();
    $oldPhoto = (string)($existing['profile_photo'] ?? '');

    $pdo->beginTransaction();
    try {
        $photoSql = $photoFile ? ', `profile_photo` = :profile_photo, `pfp` = :pfp' : '';
        $sql = 'UPDATE `students` SET `full_name` = :full_name, `name` = :name, `email` = :email, `mobile` = :mobile, `date_of_birth` = :dob, `gender` = :gender, `address` = :address, `registration_date` = :reg_date, `registration_no` = :reg_no, `enrollment_no` = :enr_no' . $photoSql . ' WHERE `id` = :id';
        $stmt = $pdo->prepare($sql);
        $params = [
            ':full_name' => $fullName,
            ':name'      => $fullName,
            ':email'     => $email,
            ':mobile'    => $mobile,
            ':dob'       => $dob !== '' ? $dob : null,
            ':gender'    => $gender !== '' ? $gender : null,
            ':address'   => $address,
            ':reg_date'  => $registrationDate !== '' ? $registrationDate : null,
            ':reg_no'    => $registrationNo,
            ':enr_no'    => $enrollmentNo,
            ':id'        => $studentId,
        ];
        if ($photoFile) {
            $params[':profile_photo'] = $photoFile;
            $params[':pfp']           = $photoFile;
        }
        $stmt->execute($params);

        $ecStmt = $pdo->prepare('SELECT `course_id` FROM `student_courses` WHERE `student_id` = :sid');
        $ecStmt->execute([':sid' => $studentId]);
        $existingCourses = array_map('intval', $ecStmt->fetchAll(PDO::FETCH_COLUMN));

        $certCheckStmt = $pdo->prepare('
            SELECT c.`id`
            FROM `certificates` c
            INNER JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            WHERE c.`student_id` = :sid AND cc.`course_id` = :cid AND c.`status` = "valid"
            LIMIT 1
        ');
        $delCourseStmt = $pdo->prepare('DELETE FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid');

        foreach ($existingCourses as $existingCid) {
            if (!in_array($existingCid, $courseIds, true)) {
                $certCheckStmt->execute([':sid' => $studentId, ':cid' => $existingCid]);
                if ($certCheckStmt->fetch()) {
                    $courseIds[] = $existingCid; // Preserve certified course
                    continue;
                }
                $delCourseStmt->execute([':sid' => $studentId, ':cid' => $existingCid]);
            }
        }

        $insStmt     = $pdo->prepare('INSERT IGNORE INTO `student_courses` (`student_id`, `course_id`, `registration_no`, `enrollment_no`, `status`) VALUES (:sid, :cid, :reg, :enr, "active")');
        $updScStmt   = $pdo->prepare('UPDATE `student_courses` SET `registration_no` = :reg, `enrollment_no` = :enr WHERE `student_id` = :sid AND `course_id` = :cid');
        $updCertStmt = $pdo->prepare('
            UPDATE `certificates` c
            INNER JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            SET c.`registration_no` = :reg, c.`enrollment_no` = :enr
            WHERE c.`student_id` = :sid AND cc.`course_id` = :cid AND c.`status` = "valid"
        ');

        foreach ($courseIds as $cid) {
            if (!getCourseById($cid)) {
                continue;
            }
            $cReg = mb_substr(trim((string)($data['course_reg_no'][$cid] ?? $registrationNo)), 0, 100);
            $cEnr = mb_substr(trim((string)($data['course_enr_no'][$cid] ?? $enrollmentNo)), 0, 100);

            if (!in_array($cid, $existingCourses, true)) {
                $insStmt->execute([':sid' => $studentId, ':cid' => $cid, ':reg' => $cReg, ':enr' => $cEnr]);
            } elseif (isset($data['course_reg_no'][$cid]) || isset($data['course_enr_no'][$cid])) {
                $updScStmt->execute([':reg' => $cReg, ':enr' => $cEnr, ':sid' => $studentId, ':cid' => $cid]);
                $updCertStmt->execute([':reg' => $cReg, ':enr' => $cEnr, ':sid' => $studentId, ':cid' => $cid]);
            }
        }

        recalculateStudentStatus($studentId);
        $pdo->commit();

        if ($photoFile && $oldPhoto !== '' && $oldPhoto !== $photoFile) {
            safeUnlinkUpload('students', $oldPhoto);
        }
        return ['success' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('updateStudent failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to update student.'];
    }
}

function deleteStudent(int $studentId): array
{
    if ($studentId <= 0) {
        return ['success' => false, 'message' => 'Invalid student ID.'];
    }
    $student = getStudentById($studentId);
    if (!$student) {
        return ['success' => false, 'message' => 'Student not found.'];
    }

    $statusLower = strtolower((string)($student['status'] ?? ''));
    if ($statusLower === 'certified' || $statusLower === 'partially certified') {
        return ['success' => false, 'message' => 'Students with certificates cannot be deleted. Certificate records must be preserved.'];
    }

    $pdo       = getPdo();
    $certCheck = $pdo->prepare('SELECT COUNT(*) FROM `certificates` WHERE `student_id` = :sid');
    $certCheck->execute([':sid' => $studentId]);
    if ((int)$certCheck->fetchColumn() > 0) {
        return ['success' => false, 'message' => 'Students with certificates cannot be deleted. Certificate records must be preserved.'];
    }

    $del = $pdo->prepare('DELETE FROM `students` WHERE `id` = :id');
    $ok  = $del->execute([':id' => $studentId]);
    if ($ok && !empty($student['profile_photo'])) {
        safeUnlinkUpload('students', (string)$student['profile_photo']);
    }
    return ['success' => $ok, 'message' => $ok ? 'Student deleted.' : 'Unable to delete student.'];
}

function updateStudentCourseIdentifiers(int $studentId, int $courseId, string $regNo, string $enrollNo): array
{
    $regNo    = mb_substr(trim($regNo), 0, 100);
    $enrollNo = mb_substr(trim($enrollNo), 0, 100);

    if ($studentId <= 0 || $courseId <= 0) {
        return ['success' => false, 'message' => 'Invalid student or course identifier.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('UPDATE `student_courses` SET `registration_no` = :reg, `enrollment_no` = :enr WHERE `student_id` = :sid AND `course_id` = :cid');
        $stmt->execute([':reg' => $regNo, ':enr' => $enrollNo, ':sid' => $studentId, ':cid' => $courseId]);

        $certStmt = $pdo->prepare('
            UPDATE `certificates` c
            INNER JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            SET c.`registration_no` = :reg, c.`enrollment_no` = :enr
            WHERE c.`student_id` = :sid AND cc.`course_id` = :cid AND c.`status` = "valid"
        ');
        $certStmt->execute([':reg' => $regNo, ':enr' => $enrollNo, ':sid' => $studentId, ':cid' => $courseId]);

        $stuCheck = $pdo->prepare('SELECT `registration_no`, `enrollment_no` FROM `students` WHERE `id` = :sid LIMIT 1');
        $stuCheck->execute([':sid' => $studentId]);
        $stuData = $stuCheck->fetch();
        if ($stuData && (empty($stuData['registration_no']) || empty($stuData['enrollment_no']))) {
            $newReg = !empty($stuData['registration_no']) ? $stuData['registration_no'] : $regNo;
            $newEnr = !empty($stuData['enrollment_no']) ? $stuData['enrollment_no'] : $enrollNo;
            $updStu = $pdo->prepare('UPDATE `students` SET `registration_no` = :reg, `enrollment_no` = :enr WHERE `id` = :sid');
            $updStu->execute([':reg' => $newReg, ':enr' => $newEnr, ':sid' => $studentId]);
        }

        $pdo->commit();
        return [
            'success'         => true,
            'message'         => 'Course identifiers updated successfully.',
            'student_id'      => $studentId,
            'course_id'       => $courseId,
            'registration_no' => $regNo,
            'enrollment_no'   => $enrollNo,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('updateStudentCourseIdentifiers failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Database error while updating course identifiers.'];
    }
}
