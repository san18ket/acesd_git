<?php
declare(strict_types=1);

/**
 * Migration 019 — Numbering Settings Defaults & Safe Course-Wise Sequence Seeding
 *
 * Non-destructive, idempotent upgrade:
 * - Reuses existing `app_settings` and `reference_sequences` tables (zero new tables).
 * - Seeds default prefixes (`enroll_number_prefix = 'ACE'`, `reg_number_prefix = 'ACE'`) via INSERT IGNORE.
 * - Pre-seeds global registration counter (`student_reg_no:global`) and independent per-course
 *   enrollment counters (`course_enroll_no:course:{course_id}`) strictly from existing records
 *   without modifying any student, enrollment, certificate, or ACETECH legacy identity.
 */
return static function (PDO $pdo): void {
    $tableExists = static function (string $name) use ($pdo): bool {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM `information_schema`.`TABLES`
            WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = :t
        ");
        $stmt->execute([':t' => $name]);
        return (int)$stmt->fetchColumn() > 0;
    };

    if ($tableExists('app_settings')) {
        $seedSetting = $pdo->prepare("
            INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`)
            VALUES (:k, :v)
        ");
        $seedSetting->execute([':k' => 'enroll_number_prefix', ':v' => 'ACE']);
        $seedSetting->execute([':k' => 'reg_number_prefix', ':v' => 'ACE']);
    }

    if (!$tableExists('reference_sequences')) {
        return;
    }

    // 1. Seed global registration counter floor from existing ACE<digits> numbers (preserving legacy E-* untouched)
    $regPrefix = 'ACE';
    if ($tableExists('app_settings')) {
        $pStmt = $pdo->prepare("SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = 'reg_number_prefix' LIMIT 1");
        $pStmt->execute();
        $rawP = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', (string)($pStmt->fetchColumn() ?: 'ACE')));
        if ($rawP !== '') {
            $regPrefix = substr($rawP, 0, 12);
        }
    }

    $regMax = 0;
    $regRegex = '^' . $regPrefix . '[0-9]+$';
    $regLen   = strlen($regPrefix) + 1;
    foreach ([
        ['students', 'registration_no'],
        ['student_courses', 'registration_no'],
        ['certificates', 'registration_no'],
        ['certificate_requests', 'generated_registration_no'],
    ] as [$tbl, $col]) {
        if (!$tableExists($tbl)) {
            continue;
        }
        try {
            $s = $pdo->prepare("
                SELECT COALESCE(MAX(CAST(SUBSTRING(`{$col}`, :pos) AS UNSIGNED)), 0)
                FROM `{$tbl}`
                WHERE `{$col}` REGEXP :re
            ");
            $s->execute([':pos' => $regLen, ':re' => $regRegex]);
            $regMax = max($regMax, (int)$s->fetchColumn());
        } catch (Throwable $e) {
            // Skip safely if legacy column absent
        }
    }

    $pdo->prepare("INSERT IGNORE INTO `reference_sequences` (`sequence_key`, `current_value`) VALUES ('student_reg_no:global', :v)")
        ->execute([':v' => $regMax]);

    // 2. Seed independent per-course enrollment counters keyed by stable course_id
    if (!$tableExists('courses')) {
        return;
    }
    $coursesStmt = $pdo->query("SELECT `id`, `course_code` FROM `courses`");
    $courses = $coursesStmt ? $coursesStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $hasSC    = $tableExists('student_courses');
    $hasCerts = $tableExists('certificates');
    $hasCC    = $tableExists('certificate_courses');
    $hasReq   = $tableExists('certificate_requests');

    $insSeq = $pdo->prepare("INSERT IGNORE INTO `reference_sequences` (`sequence_key`, `current_value`) VALUES (:k, :v)");
    $legacySeqStmt = $pdo->prepare("
        SELECT COALESCE(MAX(`current_value`), 0)
        FROM `reference_sequences`
        WHERE `sequence_key` LIKE :pat
    ");

    foreach ($courses as $co) {
        $cid = (int)($co['id'] ?? 0);
        if ($cid <= 0) {
            continue;
        }
        $maxVal = 0;

        if ($hasSC) {
            $s = $pdo->prepare("
                SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`enrollment_no`, '/', -1) AS UNSIGNED)), 0)
                FROM `student_courses`
                WHERE `course_id` = :cid AND `enrollment_no` REGEXP '^[^/]+/[0-9]{4}/[^/]+/[0-9]+$'
            ");
            $s->execute([':cid' => $cid]);
            $maxVal = max($maxVal, (int)$s->fetchColumn());
        }
        if ($hasCerts) {
            if ($hasCC) {
                $s = $pdo->prepare("
                    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(c.`enrollment_no`, '/', -1) AS UNSIGNED)), 0)
                    FROM `certificates` c
                    WHERE (c.`course_id` = :cid1 OR EXISTS (
                        SELECT 1 FROM `certificate_courses` cc WHERE cc.`certificate_id` = c.`id` AND cc.`course_id` = :cid2
                    ))
                    AND c.`enrollment_no` REGEXP '^[^/]+/[0-9]{4}/[^/]+/[0-9]+$'
                ");
                $s->execute([':cid1' => $cid, ':cid2' => $cid]);
            } else {
                $s = $pdo->prepare("
                    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`enrollment_no`, '/', -1) AS UNSIGNED)), 0)
                    FROM `certificates`
                    WHERE `course_id` = :cid AND `enrollment_no` REGEXP '^[^/]+/[0-9]{4}/[^/]+/[0-9]+$'
                ");
                $s->execute([':cid' => $cid]);
            }
            $maxVal = max($maxVal, (int)$s->fetchColumn());
        }
        if ($hasReq) {
            $s = $pdo->prepare("
                SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`generated_enrollment_no`, '/', -1) AS UNSIGNED)), 0)
                FROM `certificate_requests`
                WHERE `course_id` = :cid AND `generated_enrollment_no` REGEXP '^[^/]+/[0-9]{4}/[^/]+/[0-9]+$'
            ");
            $s->execute([':cid' => $cid]);
            $maxVal = max($maxVal, (int)$s->fetchColumn());
        }

        $cleanCode = strtoupper((string)preg_replace('/[^A-Z0-9\-]/', '', trim((string)($co['course_code'] ?? ''))));
        if ($cleanCode !== '' && !preg_match('/^AC-[A-F0-9]{12}$/', $cleanCode)) {
            $legacySeqStmt->execute([':pat' => 'course_enroll_no:%:' . $cleanCode]);
            $maxVal = max($maxVal, (int)$legacySeqStmt->fetchColumn());
        }

        $insSeq->execute([
            ':k' => 'course_enroll_no:course:' . $cid,
            ':v' => $maxVal,
        ]);
    }
};
