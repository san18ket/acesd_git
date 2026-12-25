<?php
declare(strict_types=1);

/**
 * Migration 023 — Shared Student Contact Support & Face Verification Settings Defaults
 *
 * Non-destructive, idempotent upgrade:
 * - Audits & removes ONLY accidental UNIQUE indexes on student contact columns
 *   (`email` or `mobile`) on `students` and `student_inquiries`, if any ever existed
 * - NEVER removes unique constraints on registration_no, enrollment_no, student_id,
 *   certificate_id, verification_token, centre_code, authorization_ref, or account usernames
 * - Preserves all existing student, institute, certificate, and payment records
 * - Seeds `app_settings` defaults keeping biometric face verification strictly DISABLED
 *   pending explicit provider, cost, consent, and DPDP Act 2023 approval
 */
return static function (PDO $pdo): void {
    $hasTable = static function (string $table) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM `information_schema`.`TABLES`
             WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = :t"
        );
        $stmt->execute([':t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    };

    // Safely ensure NO unique index exists exclusively on `email` or `mobile` in `students` or `student_inquiries`
    foreach (['students', 'student_inquiries'] as $tbl) {
        if (!$hasTable($tbl)) {
            continue;
        }
        $idxStmt = $pdo->query("SHOW INDEX FROM `{$tbl}` WHERE `Non_unique` = 0");
        $byKey   = [];
        if ($idxStmt) {
            foreach ($idxStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $k = (string)$row['Key_name'];
                if ($k === 'PRIMARY') {
                    continue;
                }
                $byKey[$k][] = strtolower((string)$row['Column_name']);
            }
        }
        foreach ($byKey as $keyName => $cols) {
            // Only drop if the unique key covers solely contact fields (email and/or mobile)
            $isContactOnly = !empty($cols) && count(array_diff($cols, ['email', 'mobile'])) === 0;
            if ($isContactOnly && preg_match('/^[A-Za-z0-9_]+$/', $keyName)) {
                $pdo->exec("ALTER TABLE `{$tbl}` DROP INDEX `{$keyName}`");
            }
        }
    }

    // Seed face verification runtime settings strictly disabled pending owner approval
    if ($hasTable('app_settings')) {
        $defaults = [
            'face_verification_enabled'         => '0',
            'face_verification_provider'        => 'none',
            'face_verification_approval_status' => 'pending_approval',
        ];
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (:k, :v)'
        );
        foreach ($defaults as $k => $v) {
            $ins->execute([':k' => $k, ':v' => $v]);
        }
    }
};
