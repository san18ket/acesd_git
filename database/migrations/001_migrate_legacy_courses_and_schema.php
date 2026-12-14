<?php
declare(strict_types=1);

/**
 * Migration 001: Upgrade legacy schemas (about, company_details, courses, students, certificates)
 * while preserving all original tables, columns, historical data, and signedness.
 */
return static function (PDO $pdo): void {
    $getColumns = static function (string $table) use ($pdo): array {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
        $cols = [];
        foreach ($stmt->fetchAll() as $row) {
            $cols[$row['Field']] = $row;
        }
        return $cols;
    };

    $getIndexes = static function (string $table) use ($pdo): array {
        $stmt = $pdo->query("SHOW INDEX FROM `{$table}`");
        $idx  = [];
        foreach ($stmt->fetchAll() as $row) {
            $idx[$row['Key_name']] = true;
        }
        return $idx;
    };

    $resolveIdType = static function (string $table) use ($pdo): string {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'id'");
        if ($stmt && ($col = $stmt->fetch())) {
            if (stripos((string)$col['Type'], 'unsigned') !== false) {
                return 'INT UNSIGNED';
            }
        }
        return 'INT';
    };

    // 1. Ensure company_details.website is TEXT
    $compCols = $getColumns('company_details');
    if (isset($compCols['website']) && stripos((string)$compCols['website']['Type'], 'varchar') !== false) {
        $pdo->exec("ALTER TABLE `company_details` MODIFY `website` TEXT NOT NULL");
    }

    // 2. Ensure about table has all required columns
    $aboutCols = $getColumns('about');
    if (isset($aboutCols['content']) && !isset($aboutCols['description'])) {
        $pdo->exec("ALTER TABLE `about` CHANGE `content` `description` TEXT NULL");
        $aboutCols = $getColumns('about');
    }
    if (!isset($aboutCols['title2'])) {
        $pdo->exec("ALTER TABLE `about` ADD `title2` VARCHAR(255) NOT NULL DEFAULT '' AFTER `title`");
    }
    if (!isset($aboutCols['features'])) {
        $pdo->exec("ALTER TABLE `about` ADD `features` JSON NULL AFTER `description`");
    }
    if (!isset($aboutCols['stats'])) {
        $pdo->exec("ALTER TABLE `about` ADD `stats` JSON NULL AFTER `features`");
    }
    if (!isset($aboutCols['section_badge'])) {
        $pdo->exec("ALTER TABLE `about` ADD `section_badge` VARCHAR(255) DEFAULT NULL");
    }
    if (!isset($aboutCols['section_title'])) {
        $pdo->exec("ALTER TABLE `about` ADD `section_title` VARCHAR(255) DEFAULT NULL");
    }
    if (!isset($aboutCols['section_subtitle'])) {
        $pdo->exec("ALTER TABLE `about` ADD `section_subtitle` TEXT NULL");
    }
    if (!isset($aboutCols['partners_title'])) {
        $pdo->exec("ALTER TABLE `about` ADD `partners_title` VARCHAR(255) DEFAULT NULL");
    }
    if (!isset($aboutCols['partners'])) {
        $pdo->exec("ALTER TABLE `about` ADD `partners` LONGTEXT NULL");
    }

    // 3. Add new course columns alongside legacy fields without altering original values or breaking legacy INSERTs
    $courseCols      = $getColumns('courses');
    $hadStatusBefore = isset($courseCols['status']);

    if (!isset($courseCols['course_code'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `course_code` VARCHAR(50) NULL DEFAULT NULL AFTER `id`");
    }
    if (!isset($courseCols['title'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `title` VARCHAR(255) NOT NULL DEFAULT '' AFTER `course_code`");
    }
    if (!isset($courseCols['slug'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `slug` VARCHAR(220) NULL DEFAULT NULL AFTER `title`");
    }
    if (!isset($courseCols['short_description'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `short_description` VARCHAR(500) NOT NULL DEFAULT '' AFTER `slug`");
    }
    if (!isset($courseCols['full_syllabus'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `full_syllabus` TEXT NULL AFTER `short_description`");
    }
    if (!isset($courseCols['duration'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `duration` VARCHAR(100) NOT NULL DEFAULT '' AFTER `full_syllabus`");
    }
    if (!isset($courseCols['eligibility'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `eligibility` VARCHAR(255) NULL DEFAULT NULL AFTER `duration`");
    }
    if (!isset($courseCols['thumbnail_path'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `thumbnail_path` VARCHAR(255) NULL DEFAULT NULL AFTER `eligibility`");
    }
    if (!isset($courseCols['display_order'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `display_order` INT NOT NULL DEFAULT 0 AFTER `thumbnail_path`");
    }
    if (!isset($courseCols['status'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `status` TINYINT(1) NOT NULL DEFAULT 1 AFTER `display_order`");
    }
    if (!isset($courseCols['students'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `students` VARCHAR(100) NOT NULL DEFAULT ''");
    }
    if (!isset($courseCols['start_date'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `start_date` DATE NULL DEFAULT NULL");
    }
    if (!isset($courseCols['original_price'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `original_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    }
    if (!isset($courseCols['discount_price'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `discount_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    }
    if (!isset($courseCols['includes'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `includes` JSON NULL");
    }
    if (!isset($courseCols['syllabus'])) {
        $pdo->exec("ALTER TABLE `courses` ADD `syllabus` VARCHAR(255) NOT NULL DEFAULT ''");
    }

    // Backfill only new/empty compatibility fields without modifying any original column or timestamp (`duration`, `updated_at`, etc.)
    $rows = $pdo->query("SELECT * FROM `courses` ORDER BY `id` ASC")->fetchAll();
    $usedCodes = [];
    $usedSlugs = [];

    $updStmt = $pdo->prepare("
        UPDATE `courses`
        SET `course_code` = :course_code,
            `title` = :title,
            `slug` = :slug,
            `short_description` = :short_description,
            `full_syllabus` = :full_syllabus,
            `thumbnail_path` = :thumbnail_path,
            `status` = :status,
            `updated_at` = `updated_at`
        WHERE `id` = :id
    ");

    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $title = trim((string)($r['title'] ?? ''));
        if ($title === '' && isset($r['name'])) {
            $title = trim((string)$r['name']);
        }
        $title = mb_substr($title, 0, 255);

        $rawCode = strtoupper(trim((string)($r['course_code'] ?? '')));
        if ($rawCode === '') {
            $n = $id;
            do {
                $candidate = 'ACESD-' . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
                $n++;
            } while (isset($usedCodes[strtoupper($candidate)]));
            $code = $candidate;
        } elseif (isset($usedCodes[$rawCode])) {
            $suffix = 2;
            do {
                $candidate = mb_substr($rawCode, 0, 42) . '-' . $suffix;
                $suffix++;
            } while (isset($usedCodes[strtoupper($candidate)]));
            $code = $candidate;
        } else {
            $code = mb_substr($rawCode, 0, 50);
        }
        $usedCodes[strtoupper($code)] = true;

        $rawSlug = strtolower(trim((string)($r['slug'] ?? '')));
        if ($rawSlug === '') {
            $slugSource = $title !== '' ? $title : $code;
            $baseSlug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $slugSource), '-'));
            if ($baseSlug === '') {
                $baseSlug = 'course-' . $id;
            }
            $baseSlug = mb_substr($baseSlug, 0, 200);
            $candidateSlug = $baseSlug;
            $suffix = 2;
            while (isset($usedSlugs[$candidateSlug])) {
                $candidateSlug = mb_substr($baseSlug, 0, 210) . '-' . $suffix;
                $suffix++;
            }
            $slug = $candidateSlug;
        } elseif (isset($usedSlugs[$rawSlug])) {
            $baseSlug = mb_substr($rawSlug, 0, 210);
            $suffix = 2;
            do {
                $candidateSlug = $baseSlug . '-' . $suffix;
                $suffix++;
            } while (isset($usedSlugs[$candidateSlug]));
            $slug = $candidateSlug;
        } else {
            $slug = mb_substr($rawSlug, 0, 220);
        }
        $usedSlugs[strtolower($slug)] = true;

        $legacyDesc = trim((string)($r['description'] ?? ''));
        $shortDesc  = trim((string)($r['short_description'] ?? ''));
        if ($shortDesc === '') {
            $shortDesc = $legacyDesc !== '' ? mb_substr($legacyDesc, 0, 500) : mb_substr($title, 0, 500);
        } else {
            $shortDesc = mb_substr($shortDesc, 0, 500);
        }

        $fullSyllabus = $r['full_syllabus'] ?? null;
        if (($fullSyllabus === null || trim((string)$fullSyllabus) === '') && $legacyDesc !== '') {
            $fullSyllabus = $legacyDesc;
        }

        $thumbPath = $r['thumbnail_path'] ?? null;
        if (($thumbPath === null || trim((string)$thumbPath) === '') && !empty($r['thumb'])) {
            $thumbPath = trim((string)$r['thumb']);
        }

        $status = (!$hadStatusBefore && isset($r['is_active']))
            ? ((int)$r['is_active'] ? 1 : 0)
            : (isset($r['status']) ? ((int)$r['status'] ? 1 : 0) : 1);

        $updStmt->execute([
            ':course_code'       => $code,
            ':title'             => $title,
            ':slug'              => $slug,
            ':short_description' => $shortDesc,
            ':full_syllabus'     => $fullSyllabus,
            ':thumbnail_path'    => $thumbPath ?: null,
            ':status'            => $status,
            ':id'                => $id,
        ]);
    }

    // Keep course_code & slug nullable with UNIQUE constraints so direct legacy INSERTs never fail on missing defaults
    $pdo->exec("ALTER TABLE `courses` MODIFY `course_code` VARCHAR(50) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `courses` MODIFY `slug` VARCHAR(220) NULL DEFAULT NULL");

    $courseIdx = $getIndexes('courses');
    if (!isset($courseIdx['uq_courses_course_code']) && !isset($courseIdx['course_code'])) {
        $pdo->exec("ALTER TABLE `courses` ADD UNIQUE KEY `uq_courses_course_code` (`course_code`)");
    }
    if (!isset($courseIdx['uq_courses_slug']) && !isset($courseIdx['slug'])) {
        $pdo->exec("ALTER TABLE `courses` ADD UNIQUE KEY `uq_courses_slug` (`slug`)");
    }
    if (!isset($courseIdx['idx_status_order'])) {
        $pdo->exec("ALTER TABLE `courses` ADD INDEX `idx_status_order` (`status`, `display_order`)");
    }

    // 4. Ensure students / student_courses / certificates required columns exist (without removing legacy fields)
    $stuCols = $getColumns('students');
    if (!isset($stuCols['registration_no'])) {
        $pdo->exec("ALTER TABLE `students` ADD `registration_no` VARCHAR(100) NOT NULL DEFAULT '' AFTER `student_id`");
    }
    if (!isset($stuCols['enrollment_no'])) {
        $pdo->exec("ALTER TABLE `students` ADD `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '' AFTER `registration_no`");
    }

    $scCols = $getColumns('student_courses');
    if (!isset($scCols['registration_no'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD `registration_no` VARCHAR(100) NOT NULL DEFAULT '' AFTER `course_id`");
    }
    if (!isset($scCols['enrollment_no'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '' AFTER `registration_no`");
    }
    if (!isset($scCols['certification_status'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD `certification_status` VARCHAR(20) NOT NULL DEFAULT 'not_certified' AFTER `status`");
    }

    $coursesIdType = $resolveIdType('courses');
    $certCols = $getColumns('certificates');
    if (!isset($certCols['course_id'])) {
        $pdo->exec("ALTER TABLE `certificates` ADD `course_id` {$coursesIdType} DEFAULT NULL AFTER `student_id`");
    }
    if (!isset($certCols['registration_no'])) {
        $pdo->exec("ALTER TABLE `certificates` ADD `registration_no` VARCHAR(100) NOT NULL DEFAULT '' AFTER `course_id`");
    }
    if (!isset($certCols['enrollment_no'])) {
        $pdo->exec("ALTER TABLE `certificates` ADD `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '' AFTER `registration_no`");
    }
    if (!isset($certCols['grade'])) {
        $pdo->exec("ALTER TABLE `certificates` ADD `grade` VARCHAR(10) DEFAULT NULL AFTER `status`");
    }
};
