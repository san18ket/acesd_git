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

    if (!empty($filters['institute_scope']) && $filters['institute_scope'] !== 'all') {
        $scope = (string)$filters['institute_scope'];
        if ($scope === 'acetech') {
            $where[] = "UPPER(COALESCE(s.`source_system`, '')) = 'ACETECH'";
        } elseif ($scope === 'external_partners' || $scope === 'external_partner') {
            $where[] = 'EXISTS (SELECT 1 FROM `student_courses` scI WHERE scI.`student_id` = s.`id` AND scI.`centre_id` IS NOT NULL)';
        }
    }

    if (!empty($filters['centre_id']) && (int)$filters['centre_id'] > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM `student_courses` scC WHERE scC.`student_id` = s.`id` AND scC.`centre_id` = :flt_centre_id)';
        $params[':flt_centre_id'] = (int)$filters['centre_id'];
    }

    if (!empty($filters['centre_code'])) {
        $where[] = 'EXISTS (SELECT 1 FROM `student_courses` scCC INNER JOIN `centres` ceCC ON ceCC.`id` = scCC.`centre_id` WHERE scCC.`student_id` = s.`id` AND UPPER(ceCC.`centre_code`) = UPPER(:flt_ccode))';
        $params[':flt_ccode'] = trim((string)$filters['centre_code']);
    }

    if (!empty($filters['registration_source']) && $filters['registration_source'] !== 'all') {
        $rsrc = (string)$filters['registration_source'];
        if ($rsrc === 'self') {
            $where[] = "EXISTS (SELECT 1 FROM `student_courses` scR WHERE scR.`student_id` = s.`id` AND scR.`registration_source` = 'self')";
        } elseif ($rsrc === 'institute') {
            $where[] = "EXISTS (SELECT 1 FROM `student_courses` scR WHERE scR.`student_id` = s.`id` AND scR.`registration_source` = 'institute')";
        } elseif ($rsrc === 'acetech') {
            $where[] = "(UPPER(COALESCE(s.`source_system`, '')) = 'ACETECH' OR EXISTS (SELECT 1 FROM `student_courses` scR WHERE scR.`student_id` = s.`id` AND scR.`registration_source` = 'acetech'))";
        } elseif ($rsrc === 'legacy') {
            $where[] = "UPPER(COALESCE(s.`source_system`, '')) != 'ACETECH' AND NOT EXISTS (SELECT 1 FROM `student_courses` scR WHERE scR.`student_id` = s.`id` AND scR.`registration_source` IN ('self','institute','acetech'))";
        }
    }

    if (!empty($filters['training_status']) && $filters['training_status'] !== 'all') {
        $where[] = 'EXISTS (SELECT 1 FROM `student_courses` scT WHERE scT.`student_id` = s.`id` AND scT.`status` = :tr_status)';
        $params[':tr_status'] = (string)$filters['training_status'];
    }

    if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_from'])) {
        $where[] = 'COALESCE(s.`registration_date`, DATE(s.`created_at`)) >= :flt_df';
        $params[':flt_df'] = (string)$filters['date_from'];
    }
    if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_to'])) {
        $where[] = 'COALESCE(s.`registration_date`, DATE(s.`created_at`)) <= :flt_dt';
        $params[':flt_dt'] = (string)$filters['date_to'];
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

    // Batch-load courses, institutes & sources to prevent N+1 queries
    if (!empty($rows)) {
        $ids          = array_map(static fn($r) => (int)$r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $cStmt        = $pdo->prepare("
            SELECT sc.`student_id`, sc.`status` AS training_status, sc.`registration_source`, sc.`centre_id`,
                   COALESCE(NULLIF(c.`title`, ''), c.`name`) AS name,
                   ce.`centre_code`, ce.`centre_name`
            FROM `student_courses` sc
            INNER JOIN `courses` c ON c.`id` = sc.`course_id`
            LEFT JOIN `centres` ce ON ce.`id` = sc.`centre_id`
            WHERE sc.`student_id` IN ({$placeholders})
            ORDER BY name ASC
        ");
        $cStmt->execute($ids);
        $coursesByStudent = [];
        $metaByStudent    = [];
        foreach ($cStmt->fetchAll() as $cr) {
            $sid = (int)$cr['student_id'];
            $coursesByStudent[$sid][] = $cr['name'];
            if (!isset($metaByStudent[$sid])) {
                $metaByStudent[$sid] = ['institutes' => [], 'sources' => [], 'training_statuses' => []];
            }
            if (!empty($cr['centre_name'])) {
                $metaByStudent[$sid]['institutes'][$cr['centre_code']] = $cr['centre_name'] . ' (' . $cr['centre_code'] . ')';
            }
            if (!empty($cr['registration_source'])) {
                $metaByStudent[$sid]['sources'][$cr['registration_source']] = true;
            }
            if (!empty($cr['training_status'])) {
                $metaByStudent[$sid]['training_statuses'][$cr['training_status']] = true;
            }
        }
        foreach ($rows as &$r) {
            $sid          = (int)$r['id'];
            $r            = hydrateStudentRow($r);
            $r['courses'] = $coursesByStudent[$sid] ?? [];
            $meta         = $metaByStudent[$sid] ?? ['institutes' => [], 'sources' => [], 'training_statuses' => []];
            $isAcetech    = strtoupper(trim((string)($r['source_system'] ?? ''))) === 'ACETECH';
            if (!empty($meta['institutes'])) {
                $r['institute_label'] = implode(', ', array_values($meta['institutes']));
            } elseif ($isAcetech) {
                $r['institute_label'] = 'ACETECH (Own Institute)';
            } else {
                $r['institute_label'] = 'ACESD Direct / Legacy';
            }
            $srcKeys = array_keys($meta['sources']);
            if ($isAcetech && !in_array('acetech', $srcKeys, true)) {
                $srcKeys[] = 'acetech';
            }
            $r['registration_sources'] = !empty($srcKeys) ? $srcKeys : ['legacy'];
            $r['training_statuses']    = array_keys($meta['training_statuses']);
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
        $removePhoto = !empty($data['remove_photo']);
        $photoSql = '';
        if ($photoFile) {
            $photoSql = ', `profile_photo` = :profile_photo, `pfp` = :pfp';
        } elseif ($removePhoto) {
            $photoSql = ', `profile_photo` = "", `pfp` = ""';
        }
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

        if (($photoFile || $removePhoto) && $oldPhoto !== '' && $oldPhoto !== $photoFile) {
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

    if (function_exists('checkRecordDeletionEligibility')) {
        $elig = checkRecordDeletionEligibility('students', $studentId);
        if (!$elig['eligible']) {
            return ['success' => false, 'message' => $elig['reason']];
        }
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

/**
 * Direct student & enrollment registration by an Authorized Institute (single or bulk CSV).
 * Enforces active institute status, course authorization, and preserves `registration_source = 'institute'`.
 */
function registerInstituteStudentDirect(
    int $centreId,
    array $data,
    ?string $photoFile = null,
    ?int $instAccountId = null,
    ?int $adminId = null
): array {
    if ($centreId <= 0) {
        return ['success' => false, 'message' => 'Invalid institute context.'];
    }
    $centre = function_exists('getCentreById') ? getCentreById($centreId) : null;
    if (!$centre || $centre['centre_type'] !== 'authorised_centre' || ($centre['auth_status'] ?? 'active') !== 'active' || (int)$centre['status'] !== 1) {
        return ['success' => false, 'message' => 'Institute authorization is not active.'];
    }

    $fullName   = normalizeText($data['full_name'] ?? '', 255);
    $email      = strtolower(trim((string)($data['email'] ?? '')));
    $mobile     = (string)preg_replace('/[^0-9]/', '', (string)($data['mobile'] ?? ''));
    if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
        $mobile = substr($mobile, 2);
    } elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) {
        $mobile = substr($mobile, 1);
    }
    $dob        = trim((string)($data['date_of_birth'] ?? ''));
    $gender     = trim((string)($data['gender'] ?? ''));
    $address    = normalizeText($data['address'] ?? '', 1000);
    $city       = normalizeText($data['city'] ?? '', 100);
    $state      = normalizeText($data['state'] ?? '', 100);
    $pincode    = normalizeText($data['pincode'] ?? '', 20);
    $regDate    = trim((string)($data['registration_date'] ?? date('Y-m-d')));
    $batchCode  = normalizeText($data['batch_code'] ?? $data['batch_name'] ?? '', 100);
    $regNo      = normalizeText($data['registration_no'] ?? '', 100);
    $enrollNo   = mb_substr(trim((string)($data['enrollment_no'] ?? '')), 0, 100);
    $expComp    = trim((string)($data['expected_completion_date'] ?? ''));
    $rawCids    = $data['course_ids'] ?? (!empty($data['course_id']) ? [$data['course_id']] : []);
    $courseIds  = array_values(array_unique(array_filter(array_map('intval', (array)$rawCids), static fn($v) => $v > 0)));
    $existingStudentId = (int)($data['existing_student_id'] ?? 0);

    if ($existingStudentId <= 0) {
        if ($fullName === '' || !validateEmail($email) || !validatePhone($mobile)) {
            return ['success' => false, 'message' => 'Full name, valid email, and valid 10-digit mobile number are required.'];
        }
        if (($dob !== '' && !isValidDate($dob)) || ($regDate !== '' && !isValidDate($regDate)) || ($expComp !== '' && !isValidDate($expComp))) {
            return ['success' => false, 'message' => 'Invalid date format (expected YYYY-MM-DD).'];
        }
    } elseif ($expComp !== '' && !isValidDate($expComp)) {
        return ['success' => false, 'message' => 'Invalid expected completion date.'];
    }

    if (empty($courseIds)) {
        return ['success' => false, 'message' => 'Please select at least one authorized course.'];
    }

    foreach ($courseIds as $cid) {
        if (!function_exists('isCourseAuthorizedForInstitute') || !isCourseAuthorizedForInstitute($centreId, $cid)) {
            return ['success' => false, 'message' => 'Course #' . $cid . ' is not authorized for this institute.'];
        }
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        if ($existingStudentId > 0) {
            // Verify existing student actually belongs to this institute (multi-tenant isolation)
            $ownChk = $pdo->prepare('
                SELECT s.`id`, s.`student_id`
                FROM `students` s
                WHERE s.`id` = :sid
                  AND EXISTS (SELECT 1 FROM `student_courses` sc WHERE sc.`student_id` = s.`id` AND sc.`centre_id` = :cid)
                LIMIT 1
                FOR UPDATE
            ');
            $ownChk->execute([':sid' => $existingStudentId, ':cid' => $centreId]);
            $ownStu = $ownChk->fetch();
            if (!$ownStu) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Existing student not found in your institute records.'];
            }
            $studentDbId = (int)$ownStu['id'];
            $studentCode = (string)$ownStu['student_id'];
        } else {
            $studentCode = generateStudentId(null, $pdo);
            $insStu      = $pdo->prepare('
                INSERT INTO `students`
                (`student_id`, `name`, `pfp`, `registration_no`, `enrollment_no`, `full_name`, `email`, `mobile`, `date_of_birth`, `gender`, `address`, `city`, `state`, `pincode`, `profile_photo`, `registration_date`, `status`)
                VALUES
                (:sid, :name, :pfp, :reg, :enr, :fname, :email, :mob, :dob, :gender, :addr, :city, :state, :pin, :photo, :rdate, "Not Certified")
            ');
            $insStu->execute([
                ':sid'    => $studentCode,
                ':name'   => $fullName,
                ':pfp'    => $photoFile ?: '',
                ':reg'    => $regNo,
                ':enr'    => $enrollNo,
                ':fname'  => $fullName,
                ':email'  => $email,
                ':mob'    => $mobile,
                ':dob'    => $dob !== '' ? $dob : null,
                ':gender' => $gender !== '' ? $gender : null,
                ':addr'   => $address,
                ':city'   => $city !== '' ? $city : null,
                ':state'  => $state !== '' ? $state : null,
                ':pin'    => $pincode !== '' ? $pincode : null,
                ':photo'  => $photoFile ?: '',
                ':rdate'  => $regDate !== '' ? $regDate : date('Y-m-d'),
            ]);
            $studentDbId = (int)$pdo->lastInsertId();
        }

        $assignedCharge = function_exists('getGlobalCertificationCharge') ? getGlobalCertificationCharge($pdo) : '500.00';
        $chkEnr = $pdo->prepare('SELECT `id` FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid LIMIT 1');
        $insSc  = $pdo->prepare('
            INSERT INTO `student_courses`
            (`student_id`, `course_id`, `centre_id`, `registration_no`, `enrollment_no`, `batch_code`, `expected_completion_date`, `status`, `enrollment_source`, `registration_source`, `registered_by_institute_id`, `certification_charge`)
            VALUES
            (:sid, :cid, :centre_id, :reg, :enr, :batch, :exp, "active", "manual", "institute", :inst_id, :cert_charge)
        ');
        foreach ($courseIds as $cid) {
            $chkEnr->execute([':sid' => $studentDbId, ':cid' => $cid]);
            if ($chkEnr->fetch()) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Student is already enrolled in one of the selected courses.'];
            }
            $insSc->execute([
                ':sid'         => $studentDbId,
                ':cid'         => $cid,
                ':centre_id'   => $centreId,
                ':reg'         => $regNo,
                ':enr'         => $enrollNo,
                ':batch'       => $batchCode !== '' ? $batchCode : null,
                ':exp'         => $expComp !== '' ? $expComp : null,
                ':inst_id'     => $instAccountId,
                ':cert_charge' => $assignedCharge,
            ]);
        }

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_student_registered',
                'student',
                $studentDbId,
                "Institute {$centre['centre_code']} registered student {$studentCode} (" . count($courseIds) . " course(s), source=institute).",
                $adminId
            );
        }
        return [
            'success'         => true,
            'student_db_id'   => $studentDbId,
            'student_id'      => $studentCode,
            'registration_no' => $regNo,
            'enrollment_no'   => $enrollNo,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('registerInstituteStudentDirect failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to register student. Please check input details.'];
    }
}

function listInstituteEnrollments(int $centreId, array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['sc.`centre_id` = :centre_id'];
    $params = [':centre_id' => $centreId];

    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(s.`student_id` LIKE :s1 OR COALESCE(NULLIF(s.`full_name`, ""), s.`name`) LIKE :s2 OR s.`email` LIKE :s3 OR s.`mobile` LIKE :s4 OR sc.`enrollment_no` LIKE :s5 OR sc.`registration_no` LIKE :s6 OR COALESCE(sc.`batch_code`, "") LIKE :s7)';
        for ($i = 1; $i <= 7; $i++) {
            $params[":s{$i}"] = $s;
        }
    }
    if (!empty($filters['status']) && $filters['status'] !== 'all') {
        $where[] = 'sc.`status` = :st';
        $params[':st'] = (string)$filters['status'];
    }
    if (!empty($filters['cert_status']) && $filters['cert_status'] !== 'all') {
        $where[] = 'sc.`certification_status` = :cst';
        $params[':cst'] = (string)$filters['cert_status'];
    }
    $regSrcFilter = $filters['registration_source'] ?? $filters['source'] ?? '';
    if (!empty($regSrcFilter) && $regSrcFilter !== 'all') {
        $where[] = 'sc.`registration_source` = :rsrc';
        $params[':rsrc'] = (string)$regSrcFilter;
    }
    if (!empty($filters['course_id']) && (int)$filters['course_id'] > 0) {
        $where[] = 'sc.`course_id` = :cid';
        $params[':cid'] = (int)$filters['course_id'];
    }
    $compDate = trim((string)($filters['completion_date'] ?? ''));
    if ($compDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $compDate)) {
        $where[] = 'DATE(sc.`completed_at`) = :comp_date';
        $params[':comp_date'] = $compDate;
    }
    $dateFrom = trim((string)($filters['date_from'] ?? ''));
    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[] = 'DATE(sc.`completed_at`) >= :comp_from';
        $params[':comp_from'] = $dateFrom;
    }
    $dateTo = trim((string)($filters['date_to'] ?? ''));
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[] = 'DATE(sc.`completed_at`) <= :comp_to';
        $params[':comp_to'] = $dateTo;
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `student_courses` sc INNER JOIN `students` s ON s.`id` = sc.`student_id` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "
        SELECT sc.*, sc.`id` AS student_course_id, sc.`status` AS sc_status, sc.`batch_code` AS batch_name,
               s.`id` AS student_db_id, s.`student_id` AS student_code,
               COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS full_name,
               COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS student_name,
               s.`email`, s.`mobile`, COALESCE(NULLIF(s.`profile_photo`, ''), s.`pfp`) AS profile_photo,
               s.`registration_date`, s.`registration_date` AS enrollment_date,
               COALESCE(NULLIF(co.`title`, ''), co.`name`) AS course_name,
               COALESCE(NULLIF(co.`title`, ''), co.`name`) AS course_title,
               co.`course_code`, co.`certification_fee`,
               cr.`id` AS cert_req_id, cr.`request_no` AS cert_req_no, cr.`status` AS cert_req_status, cr.`payment_status` AS cert_req_payment_status,
               cr.`fee_waived` AS cert_req_fee_waived,
               COALESCE(cr.`certification_fee`, co.`certification_fee`, 0) AS req_fee_effective,
               COALESCE((SELECT SUM(ipa.`allocated_amount`) FROM `institute_payment_allocations` ipa INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id` WHERE ipa.`certificate_request_id` = cr.`id` AND ip.`status` = 'verified'), 0) AS req_verified_paid,
               COALESCE((SELECT SUM(ipa.`allocated_amount`) FROM `institute_payment_allocations` ipa INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id` WHERE ipa.`certificate_request_id` = cr.`id` AND ip.`status` = 'pending_verification'), 0) AS req_pending_paid,
               cert.`id` AS issued_cert_db_id,
               cert.`certificate_id` AS issued_cert_code, cert.`certificate_id` AS issued_certificate_id,
               cert.`status` AS cert_status,
               COALESCE(cert.`shared_with_institute`, 0) AS cert_shared_with_institute,
               cert.`shared_centre_id` AS cert_shared_centre_id,
               cert.`shared_at` AS cert_shared_at
        FROM `student_courses` sc
        INNER JOIN `students` s ON s.`id` = sc.`student_id`
        INNER JOIN `courses` co ON co.`id` = sc.`course_id`
        LEFT JOIN `certificate_requests` cr ON cr.`student_course_id` = sc.`id` AND cr.`active_student_course_id` = sc.`id`
        LEFT JOIN `certificates` cert ON cert.`id` = COALESCE(
            cr.`certificate_id`,
            (SELECT c2.`id` FROM `certificates` c2 WHERE c2.`student_course_id` = sc.`id` ORDER BY c2.`id` DESC LIMIT 1)
        )
        WHERE {$whereSql}
        ORDER BY sc.`id` DESC
        LIMIT :limit OFFSET :offset
    ";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function getInstituteStudentScoped(int $centreId, int $studentDbId): ?array
{
    if ($centreId <= 0 || $studentDbId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT s.*
        FROM `students` s
        WHERE s.`id` = :sid
          AND EXISTS (SELECT 1 FROM `student_courses` sc WHERE sc.`student_id` = s.`id` AND sc.`centre_id` = :cid)
        LIMIT 1
    ');
    $stmt->execute([':sid' => $studentDbId, ':cid' => $centreId]);
    $student = $stmt->fetch();
    if (!$student) {
        return null;
    }
    $student = hydrateStudentRow($student);

    // Strictly load ONLY enrollments belonging to this institute ($centreId)
    $eStmt = $pdo->prepare('
        SELECT sc.*, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name, co.`course_code`, co.`certification_fee`,
               cr.`id` AS cert_req_id, cr.`request_no` AS cert_req_no, cr.`status` AS cert_req_status, cr.`payment_status` AS cert_req_payment_status,
               cr.`fee_waived` AS cert_req_fee_waived,
               COALESCE(cr.`certification_fee`, co.`certification_fee`, 0) AS req_fee_effective,
               COALESCE((SELECT SUM(ipa.`allocated_amount`) FROM `institute_payment_allocations` ipa INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id` WHERE ipa.`certificate_request_id` = cr.`id` AND ip.`status` = "verified"), 0) AS req_verified_paid,
               COALESCE((SELECT SUM(ipa.`allocated_amount`) FROM `institute_payment_allocations` ipa INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id` WHERE ipa.`certificate_request_id` = cr.`id` AND ip.`status` = "pending_verification"), 0) AS req_pending_paid,
               cert.`id` AS issued_cert_db_id,
               cert.`certificate_id` AS issued_cert_code, cert.`certificate_id` AS issued_certificate_id,
               cert.`issue_date` AS cert_issue_date, cert.`grade` AS cert_grade,
               cert.`status` AS cert_status,
               COALESCE(cert.`shared_with_institute`, 0) AS cert_shared_with_institute,
               cert.`shared_centre_id` AS cert_shared_centre_id,
               cert.`shared_at` AS cert_shared_at
        FROM `student_courses` sc
        INNER JOIN `courses` co ON co.`id` = sc.`course_id`
        LEFT JOIN `certificate_requests` cr ON cr.`student_course_id` = sc.`id` AND cr.`active_student_course_id` = sc.`id`
        LEFT JOIN `certificates` cert ON cert.`id` = COALESCE(
            cr.`certificate_id`,
            (SELECT c2.`id` FROM `certificates` c2 WHERE c2.`student_course_id` = sc.`id` ORDER BY c2.`id` DESC LIMIT 1)
        )
        WHERE sc.`student_id` = :sid AND sc.`centre_id` = :cid
        ORDER BY sc.`id` DESC
    ');
    $eStmt->execute([':sid' => $studentDbId, ':cid' => $centreId]);
    $student['institute_enrollments'] = $eStmt->fetchAll();
    return $student;
}

/**
 * Authoritative institute enrollment certificate column state for Student Records.
 */
function getInstituteEnrollmentCertificateState(array $r, int $centreId): array
{
    $certCode   = trim((string)($r['issued_cert_code'] ?? $r['issued_certificate_id'] ?? ''));
    $certStatus = strtolower((string)($r['cert_status'] ?? ''));
    $shared     = (int)($r['cert_shared_with_institute'] ?? 0) === 1 && (int)($r['cert_shared_centre_id'] ?? 0) === $centreId;

    if ($certCode !== '' && $certStatus === 'revoked') {
        return ['key' => 'revoked', 'label' => 'Revoked', 'tone' => 'danger', 'can_preview' => false, 'cert_code' => $certCode];
    }
    if ($certCode !== '' && $certStatus === 'valid' && $shared) {
        return ['key' => 'received', 'label' => 'Received', 'tone' => 'success', 'can_preview' => true, 'cert_code' => $certCode];
    }

    $reqNo = trim((string)($r['cert_req_no'] ?? ''));
    $reqSt = (string)($r['cert_req_status'] ?? '');
    if ($reqNo === '' || $reqSt === 'rejected') {
        return ['key' => 'not_requested', 'label' => 'Not Requested', 'tone' => 'muted', 'can_preview' => false, 'cert_code' => ''];
    }

    $feeMinor      = moneyToMinorUnits((string)($r['req_fee_effective'] ?? $r['certification_fee'] ?? '0'));
    $verifiedMinor = moneyToMinorUnits((string)($r['req_verified_paid'] ?? '0'));
    $pendingMinor  = moneyToMinorUnits((string)($r['req_pending_paid'] ?? '0'));
    $waived        = (int)($r['cert_req_fee_waived'] ?? 0) === 1;
    $settled       = $waived || $verifiedMinor >= $feeMinor;

    if ($certCode !== '' && $certStatus === 'valid' && !$shared) {
        return ['key' => 'awaiting_certificate', 'label' => 'Awaiting Certificate', 'tone' => 'info', 'can_preview' => false, 'cert_code' => ''];
    }
    if ($settled) {
        return ['key' => 'awaiting_certificate', 'label' => 'Awaiting Certificate', 'tone' => 'info', 'can_preview' => false, 'cert_code' => ''];
    }
    if ($pendingMinor > 0 || $verifiedMinor > 0) {
        return ['key' => 'processing', 'label' => 'Processing', 'tone' => 'warning', 'can_preview' => false, 'cert_code' => ''];
    }
    return ['key' => 'payment_pending', 'label' => 'Payment Pending', 'tone' => 'danger', 'can_preview' => false, 'cert_code' => ''];
}
