<?php
declare(strict_types=1);

/**
 * Learning Progress Backend (Phase 12)
 * Calculates deterministic progress from published required course lessons only.
 */

function getCourseProgressSummary(int $accountId, int $courseId): array
{
    $empty = [
        'account_id'                 => $accountId,
        'course_id'                  => $courseId,
        'total_required_lessons'     => 0,
        'completed_required_lessons' => 0,
        'total_published_lessons'    => 0,
        'started_lessons'            => 0,
        'progress_percent'           => 0,
        'is_completed'               => false,
        'last_accessed_lesson_id'    => null,
        'last_accessed_lesson_title' => '',
        'last_accessed_at'           => null,
        'lesson_states'              => [],
    ];

    if ($accountId <= 0 || $courseId <= 0) {
        return $empty;
    }

    $pdo = getPdo();
    $lessonStmt = $pdo->prepare('
        SELECT cl.`id`, cl.`module_id`, cl.`title`, cl.`is_required`, cl.`sort_order`,
               cm.`title` AS module_title, cm.`sort_order` AS module_sort
        FROM `course_lessons` cl
        INNER JOIN `course_modules` cm ON cm.`id` = cl.`module_id`
        WHERE cm.`course_id` = :cid
          AND cm.`status` = "published"
          AND cl.`status` = "published"
        ORDER BY cm.`sort_order` ASC, cm.`id` ASC, cl.`sort_order` ASC, cl.`id` ASC
    ');
    $lessonStmt->execute([':cid' => $courseId]);
    $lessons = $lessonStmt->fetchAll();

    $progStmt = $pdo->prepare('
        SELECT `lesson_id`, `status`, `started_at`, `completed_at`, `last_accessed_at`
        FROM `student_lesson_progress`
        WHERE `account_id` = :aid AND `course_id` = :cid
    ');
    $progStmt->execute([':aid' => $accountId, ':cid' => $courseId]);
    $progressByLesson = [];
    foreach ($progStmt->fetchAll() as $pRow) {
        $progressByLesson[(int)$pRow['lesson_id']] = $pRow;
    }

    $totalRequired = 0;
    $completedRequired = 0;
    $startedCount = 0;
    $lastLessonId = null;
    $lastLessonTitle = '';
    $lastAccessedAt = null;
    $lessonStates = [];

    foreach ($lessons as $lesson) {
        $lid = (int)$lesson['id'];
        $isReq = (int)$lesson['is_required'] === 1;
        $p = $progressByLesson[$lid] ?? null;
        $status = $p ? (string)$p['status'] : 'not_started';

        if ($isReq) {
            $totalRequired++;
            if ($status === 'completed') {
                $completedRequired++;
            }
        }
        if ($p !== null) {
            $startedCount++;
            $accAt = (string)($p['last_accessed_at'] ?? $p['completed_at'] ?? $p['started_at'] ?? '');
            if ($accAt !== '' && ($lastAccessedAt === null || strcmp($accAt, $lastAccessedAt) > 0)) {
                $lastAccessedAt = $accAt;
                $lastLessonId = $lid;
                $lastLessonTitle = (string)$lesson['title'];
            }
        }

        $lessonStates[$lid] = [
            'lesson_id'        => $lid,
            'module_id'        => (int)$lesson['module_id'],
            'module_title'     => (string)$lesson['module_title'],
            'title'            => (string)$lesson['title'],
            'is_required'      => $isReq,
            'status'           => $status,
            'started_at'       => $p['started_at'] ?? null,
            'completed_at'     => $p['completed_at'] ?? null,
            'last_accessed_at' => $p['last_accessed_at'] ?? null,
        ];
    }

    $percent = $totalRequired > 0
        ? (int)min(100, round(($completedRequired / $totalRequired) * 100))
        : 0;

    return [
        'account_id'                 => $accountId,
        'course_id'                  => $courseId,
        'total_required_lessons'     => $totalRequired,
        'completed_required_lessons' => $completedRequired,
        'total_published_lessons'    => count($lessons),
        'started_lessons'            => $startedCount,
        'progress_percent'           => $percent,
        'is_completed'               => $totalRequired > 0 && $completedRequired >= $totalRequired,
        'last_accessed_lesson_id'    => $lastLessonId,
        'last_accessed_lesson_title' => $lastLessonTitle,
        'last_accessed_at'           => $lastAccessedAt,
        'lesson_states'              => $lessonStates,
    ];
}

function recordStudentLessonActivity(int $accountId, int $lessonId, string $action = 'started'): array
{
    if ($accountId <= 0 || $lessonId <= 0) {
        return ['success' => false, 'code' => 400, 'message' => 'Invalid account or lesson reference.'];
    }
    if (!in_array($action, ['started', 'completed'], true)) {
        return ['success' => false, 'code' => 422, 'message' => 'Unsupported progress action.'];
    }

    $account = getStudentAccountById($accountId);
    if (!$account || (string)$account['status'] !== 'active') {
        return ['success' => false, 'code' => 403, 'message' => 'Active student account required.'];
    }

    $pdo = getPdo();
    $lessonStmt = $pdo->prepare('
        SELECT cl.`id`, cl.`status` AS lesson_status, cm.`course_id`, cm.`status` AS module_status, co.`status` AS course_status
        FROM `course_lessons` cl
        INNER JOIN `course_modules` cm ON cm.`id` = cl.`module_id`
        INNER JOIN `courses` co ON co.`id` = cm.`course_id`
        WHERE cl.`id` = :lid
        LIMIT 1
    ');
    $lessonStmt->execute([':lid' => $lessonId]);
    $lesson = $lessonStmt->fetch();

    if (!$lesson || (string)$lesson['lesson_status'] !== 'published' || (string)$lesson['module_status'] !== 'published') {
        return ['success' => false, 'code' => 404, 'message' => 'Published lesson not found.'];
    }

    $courseId = (int)$lesson['course_id'];
    if (!studentHasCourseAccess($account, $courseId)) {
        return ['success' => false, 'code' => 403, 'message' => 'Active course enrollment required to track lesson progress.'];
    }

    $studentDbId = !empty($account['student_id']) ? (int)$account['student_id'] : null;

    $existingStmt = $pdo->prepare('
        SELECT `id`, `status`, `started_at`, `completed_at`
        FROM `student_lesson_progress`
        WHERE `account_id` = :aid AND `lesson_id` = :lid
        LIMIT 1
    ');
    $existingStmt->execute([':aid' => $accountId, ':lid' => $lessonId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        $ins = $pdo->prepare('
            INSERT INTO `student_lesson_progress`
            (`account_id`, `student_id`, `course_id`, `lesson_id`, `status`, `started_at`, `completed_at`, `last_accessed_at`)
            VALUES
            (:aid, :sid, :cid, :lid, :st, NOW(), :cat, NOW())
        ');
        $ins->execute([
            ':aid' => $accountId,
            ':sid' => $studentDbId,
            ':cid' => $courseId,
            ':lid' => $lessonId,
            ':st'  => $action,
            ':cat' => $action === 'completed' ? date('Y-m-d H:i:s') : null,
        ]);
    } else {
        $nextStatus = ((string)$existing['status'] === 'completed' || $action === 'completed') ? 'completed' : 'started';
        $upd = $pdo->prepare('
            UPDATE `student_lesson_progress`
            SET `student_id` = COALESCE(`student_id`, :sid),
                `status` = :st,
                `started_at` = COALESCE(`started_at`, NOW()),
                `completed_at` = CASE WHEN :st2 = "completed" THEN COALESCE(`completed_at`, NOW()) ELSE `completed_at` END,
                `last_accessed_at` = NOW()
            WHERE `id` = :id
        ');
        $upd->execute([
            ':sid' => $studentDbId,
            ':st'  => $nextStatus,
            ':st2' => $nextStatus,
            ':id'  => (int)$existing['id'],
        ]);
    }

    return [
        'success'  => true,
        'code'     => 200,
        'message'  => $action === 'completed' ? 'Lesson marked completed.' : 'Lesson access recorded.',
        'progress' => getCourseProgressSummary($accountId, $courseId),
    ];
}

function adminUpdateLessonProgress(int $accountId, int $lessonId, string $targetState, int $adminId): array
{
    if ($accountId <= 0 || $lessonId <= 0) {
        return ['success' => false, 'message' => 'Invalid student account or lesson ID.'];
    }
    if (!in_array($targetState, ['started', 'completed', 'not_started'], true)) {
        return ['success' => false, 'message' => 'Invalid progress state selected.'];
    }

    $account = getStudentAccountById($accountId);
    if (!$account) {
        return ['success' => false, 'message' => 'Student account not found.'];
    }

    $pdo = getPdo();
    $lessonStmt = $pdo->prepare('
        SELECT cl.`id`, cl.`title`, cm.`course_id`
        FROM `course_lessons` cl
        INNER JOIN `course_modules` cm ON cm.`id` = cl.`module_id`
        WHERE cl.`id` = :lid
        LIMIT 1
    ');
    $lessonStmt->execute([':lid' => $lessonId]);
    $lesson = $lessonStmt->fetch();
    if (!$lesson) {
        return ['success' => false, 'message' => 'Lesson not found.'];
    }

    $courseId = (int)$lesson['course_id'];
    $studentDbId = !empty($account['student_id']) ? (int)$account['student_id'] : null;

    if ($targetState === 'not_started') {
        $del = $pdo->prepare('DELETE FROM `student_lesson_progress` WHERE `account_id` = :aid AND `lesson_id` = :lid');
        $del->execute([':aid' => $accountId, ':lid' => $lessonId]);
    } else {
        $existingStmt = $pdo->prepare('SELECT `id` FROM `student_lesson_progress` WHERE `account_id` = :aid AND `lesson_id` = :lid LIMIT 1');
        $existingStmt->execute([':aid' => $accountId, ':lid' => $lessonId]);
        $existingId = $existingStmt->fetchColumn();

        if ($existingId) {
            $upd = $pdo->prepare('
                UPDATE `student_lesson_progress`
                SET `student_id` = COALESCE(`student_id`, :sid),
                    `status` = :st,
                    `started_at` = COALESCE(`started_at`, NOW()),
                    `completed_at` = :cat,
                    `last_accessed_at` = NOW(),
                    `updated_by_admin_id` = :adm
                WHERE `id` = :id
            ');
            $upd->execute([
                ':sid' => $studentDbId,
                ':st'  => $targetState,
                ':cat' => $targetState === 'completed' ? date('Y-m-d H:i:s') : null,
                ':adm' => $adminId > 0 ? $adminId : null,
                ':id'  => (int)$existingId,
            ]);
        } else {
            $ins = $pdo->prepare('
                INSERT INTO `student_lesson_progress`
                (`account_id`, `student_id`, `course_id`, `lesson_id`, `status`, `started_at`, `completed_at`, `last_accessed_at`, `updated_by_admin_id`)
                VALUES
                (:aid, :sid, :cid, :lid, :st, NOW(), :cat, NOW(), :adm)
            ');
            $ins->execute([
                ':aid' => $accountId,
                ':sid' => $studentDbId,
                ':cid' => $courseId,
                ':lid' => $lessonId,
                ':st'  => $targetState,
                ':cat' => $targetState === 'completed' ? date('Y-m-d H:i:s') : null,
                ':adm' => $adminId > 0 ? $adminId : null,
            ]);
        }
    }

    if (function_exists('logAdminActivity')) {
        logAdminActivity(
            'progress_updated',
            'learning_progress',
            $lessonId,
            'Updated lesson "' . (string)$lesson['title'] . '" state to ' . $targetState . ' for account ' . (string)$account['account_code'],
            $adminId > 0 ? $adminId : null
        );
    }

    return [
        'success'  => true,
        'message'  => 'Lesson progress updated.',
        'progress' => getCourseProgressSummary($accountId, $courseId),
    ];
}

function listLearningProgressAdmin(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo = getPdo();
    $page = max(1, $page);
    $limit = in_array($limit, [10, 20, 25, 50, 100], true) ? $limit : 20;
    $offset = ($page - 1) * $limit;

    $where = ['sc.`status` IN ("active","suspended","revoked")'];
    $params = [];

    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(s.`full_name` LIKE :s1 OR s.`student_id` LIKE :s2 OR sa.`email` LIKE :s3 OR co.`title` LIKE :s4 OR co.`course_code` LIKE :s5)';
        $params[':s1'] = $s;
        $params[':s2'] = $s;
        $params[':s3'] = $s;
        $params[':s4'] = $s;
        $params[':s5'] = $s;
    }

    if (!empty($filters['course_id']) && (int)$filters['course_id'] > 0) {
        $where[] = 'sc.`course_id` = :cid';
        $params[':cid'] = (int)$filters['course_id'];
    }

    $completionState = (string)($filters['completion_state'] ?? 'all');
    if ($completionState === 'completed') {
        $where[] = 'COALESCE(req_agg.`required_count`, 0) > 0 AND COALESCE(prog_agg.`completed_count`, 0) >= COALESCE(req_agg.`required_count`, 0)';
    } elseif ($completionState === 'in_progress') {
        $where[] = 'COALESCE(prog_agg.`started_count`, 0) > 0 AND (COALESCE(req_agg.`required_count`, 0) = 0 OR COALESCE(prog_agg.`completed_count`, 0) < COALESCE(req_agg.`required_count`, 0))';
    } elseif ($completionState === 'not_started') {
        $where[] = 'COALESCE(prog_agg.`started_count`, 0) = 0';
    }

    $baseJoins = '
        FROM `student_courses` sc
        INNER JOIN `students` s ON s.`id` = sc.`student_id`
        INNER JOIN `courses` co ON co.`id` = sc.`course_id`
        LEFT JOIN `student_accounts` sa ON sa.`student_id` = s.`id`
        LEFT JOIN (
            SELECT cm.`course_id`, COUNT(cl.`id`) AS required_count
            FROM `course_modules` cm
            INNER JOIN `course_lessons` cl ON cl.`module_id` = cm.`id`
            WHERE cm.`status` = "published" AND cl.`status` = "published" AND cl.`is_required` = 1
            GROUP BY cm.`course_id`
        ) req_agg ON req_agg.`course_id` = sc.`course_id`
        LEFT JOIN (
            SELECT slp.`account_id`, slp.`course_id`,
                   COUNT(*) AS started_count,
                   SUM(CASE WHEN slp.`status` = "completed" AND cm.`status` = "published" AND cl.`status` = "published" AND cl.`is_required` = 1 THEN 1 ELSE 0 END) AS completed_count,
                   MAX(slp.`last_accessed_at`) AS last_activity_at
            FROM `student_lesson_progress` slp
            INNER JOIN `course_lessons` cl ON cl.`id` = slp.`lesson_id`
            INNER JOIN `course_modules` cm ON cm.`id` = cl.`module_id`
            GROUP BY slp.`account_id`, slp.`course_id`
        ) prog_agg ON prog_agg.`account_id` = sa.`id` AND prog_agg.`course_id` = sc.`course_id`
    ';

    $whereSql = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) {$baseJoins} WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "
        SELECT sc.`id` AS enrollment_id, sc.`student_id` AS student_db_id, sc.`course_id`,
               sc.`status` AS enrollment_status, sc.`enrollment_source`, sc.`certification_status`,
               s.`student_id` AS student_code, s.`full_name`,
               sa.`id` AS account_id, sa.`account_code`, sa.`email` AS account_email, sa.`status` AS account_status,
               co.`title` AS course_title, co.`course_code`,
               COALESCE(req_agg.`required_count`, 0) AS total_required,
               COALESCE(prog_agg.`completed_count`, 0) AS completed_required,
               COALESCE(prog_agg.`started_count`, 0) AS started_lessons,
               prog_agg.`last_activity_at`
        {$baseJoins}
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
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $req = (int)$r['total_required'];
        $comp = (int)$r['completed_required'];
        $r['progress_percent'] = $req > 0 ? (int)min(100, round(($comp / $req) * 100)) : 0;
        $r['is_lms_completed'] = ($req > 0 && $comp >= $req);
    }
    unset($r);

    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
}
