<?php
declare(strict_types=1);

/**
 * Enrollment & Course Access Authorization Engine (Phase 11)
 * Authoritatively reuses `student_courses` without duplicating enrollment tables.
 */

function studentHasCourseAccess(array $studentAccount, int $courseId): bool
{
    $studentDbId = (int)($studentAccount['student_id'] ?? 0);
    if ($studentDbId <= 0 || $courseId <= 0 || ($studentAccount['status'] ?? '') !== 'active') {
        return false;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id` FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid AND `status` = "active" LIMIT 1');
    $stmt->execute([':sid' => $studentDbId, ':cid' => $courseId]);
    return (bool)$stmt->fetch();
}

function getStudentEnrolledCoursesByAccount(int $accountId): array
{
    $acc = getStudentAccountById($accountId);
    $sid = (int)($acc['student_id'] ?? 0);
    if ($sid <= 0) {
        return [];
    }
    return getStudentCoursesCertStatus($sid);
}

function grantCourseEnrollment(
    int $studentDbId,
    int $courseId,
    string $source = 'manual',
    ?int $orderId = null,
    string $registrationNo = '',
    string $enrollmentNo = ''
): array {
    $allowedSources = ['manual', 'inquiry', 'sandbox_order', 'order'];
    if (!in_array($source, $allowedSources, true)) {
        $source = 'manual';
    }
    if ($studentDbId <= 0 || $courseId <= 0) {
        return ['success' => false, 'message' => 'Invalid student or course.'];
    }
    $student = getStudentById($studentDbId);
    $course  = getCourseById($courseId);
    if (!$student || !$course) {
        return ['success' => false, 'message' => 'Student or course record not found.'];
    }

    $pdo = getPdo();
    $chk = $pdo->prepare('SELECT `id`, `status` FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid LIMIT 1');
    $chk->execute([':sid' => $studentDbId, ':cid' => $courseId]);
    $existing = $chk->fetch();
    if ($existing) {
        if ($existing['status'] !== 'active') {
            $pdo->prepare('UPDATE `student_courses` SET `status` = "active", `enrollment_source` = :src, `order_id` = COALESCE(`order_id`, :oid) WHERE `id` = :id')
                ->execute([':src' => $source, ':oid' => $orderId, ':id' => (int)$existing['id']]);
            return ['success' => true, 'enrollment_id' => (int)$existing['id'], 'reactivated' => true, 'message' => 'Existing enrollment reactivated.'];
        }
        return ['success' => true, 'enrollment_id' => (int)$existing['id'], 'already_enrolled' => true, 'message' => 'Student is already enrolled in this course.'];
    }

    $ins = $pdo->prepare('
        INSERT INTO `student_courses`
        (`student_id`, `course_id`, `registration_no`, `enrollment_no`, `status`, `enrollment_source`, `order_id`, `certification_status`)
        VALUES (:sid, :cid, :reg, :enr, "active", :src, :oid, "not_certified")
    ');
    $ins->execute([
        ':sid' => $studentDbId,
        ':cid' => $courseId,
        ':reg' => mb_substr(trim($registrationNo), 0, 100),
        ':enr' => mb_substr(trim($enrollmentNo), 0, 100),
        ':src' => $source,
        ':oid' => $orderId,
    ]);
    $eid = (int)$pdo->lastInsertId();
    recalculateStudentStatus($studentDbId);

    return ['success' => true, 'enrollment_id' => $eid, 'message' => 'Enrollment created cleanly.'];
}

function setEnrollmentStatus(int $enrollmentId, string $status, int $adminId): array
{
    if (!in_array($status, ['active', 'suspended', 'revoked'], true)) {
        return ['success' => false, 'message' => 'Invalid enrollment status.'];
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT sc.*, s.`student_id` AS student_code, c.`title` AS course_title FROM `student_courses` sc INNER JOIN `students` s ON s.`id` = sc.`student_id` INNER JOIN `courses` c ON c.`id` = sc.`course_id` WHERE sc.`id` = :id LIMIT 1');
    $stmt->execute([':id' => $enrollmentId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['success' => false, 'message' => 'Enrollment record not found.'];
    }

    $pdo->prepare('UPDATE `student_courses` SET `status` = :st WHERE `id` = :id')->execute([':st' => $status, ':id' => $enrollmentId]);
    logAdminActivity('enrollment_status_changed', 'student_course', $enrollmentId, "Set {$row['student_code']} in '{$row['course_title']}' to {$status}.", $adminId);
    return ['success' => true, 'message' => "Enrollment status updated to {$status}."];
}

function listEnrollmentsAdmin(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['course_id']) && (int)$filters['course_id'] > 0) {
        $where[] = 'sc.`course_id` = :cid';
        $params[':cid'] = (int)$filters['course_id'];
    }
    if (!empty($filters['source']) && in_array($filters['source'], ['manual', 'inquiry', 'sandbox_order', 'order'], true)) {
        $where[] = 'sc.`enrollment_source` = :src';
        $params[':src'] = $filters['source'];
    }
    if (!empty($filters['status']) && in_array($filters['status'], ['active', 'suspended', 'revoked'], true)) {
        $where[] = 'sc.`status` = :st';
        $params[':st'] = $filters['status'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(s.`student_id` LIKE :s1 OR s.`full_name` LIKE :s2 OR s.`name` LIKE :s3 OR c.`title` LIKE :s4 OR c.`name` LIKE :s5 OR sc.`enrollment_no` LIKE :s6)';
        for ($i = 1; $i <= 6; $i++) {
            $params[":s{$i}"] = $s;
        }
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `student_courses` sc INNER JOIN `students` s ON s.`id` = sc.`student_id` INNER JOIN `courses` c ON c.`id` = sc.`course_id` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT sc.*, s.`student_id` AS student_code, COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS full_name, s.`email`,
                   COALESCE(NULLIF(c.`title`, ''), c.`name`) AS course_title, COALESCE(c.`course_code`, CONCAT('ACESD-', LPAD(c.`id`, 3, '0'))) AS course_code,
                   o.`order_ref`, sa.`id` AS account_id, sa.`account_code`
            FROM `student_courses` sc
            INNER JOIN `students` s ON s.`id` = sc.`student_id`
            INNER JOIN `courses` c ON c.`id` = sc.`course_id`
            LEFT JOIN `orders` o ON o.`id` = sc.`order_id`
            LEFT JOIN `student_accounts` sa ON sa.`student_id` = s.`id`
            WHERE {$whereSql}
            ORDER BY sc.`id` DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}
