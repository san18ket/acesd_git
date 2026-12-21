<?php
declare(strict_types=1);

/**
 * Module A — Courses Management Functions (PDF-Compliant + Legacy Extensions)
 */

function hydrateCourseRow(array $row): array
{
    $row['includes']  = is_array($row['includes'] ?? null)
        ? $row['includes']
        : (json_decode((string)($row['includes'] ?? '[]'), true) ?: []);
    $row['roadmap']   = is_array($row['roadmap'] ?? null)
        ? $row['roadmap']
        : (json_decode((string)($row['roadmap'] ?? '[]'), true) ?: []);
    $row['show_fees'] = isset($row['show_fees']) ? (int)$row['show_fees'] : 1;

    $id = (int)($row['id'] ?? 0);
    $title = trim((string)($row['title'] ?? ''));
    if ($title === '') {
        $title = trim((string)($row['name'] ?? ''));
    }

    $thumb = trim((string)($row['thumbnail_path'] ?? ''));
    if ($thumb === '') {
        $thumb = trim((string)($row['thumb'] ?? ''));
    }

    $shortDesc = trim((string)($row['short_description'] ?? ''));
    $legacyDesc = trim((string)($row['description'] ?? ''));
    if ($shortDesc === '') {
        $shortDesc = $legacyDesc !== '' ? mb_substr($legacyDesc, 0, 500) : mb_substr($title, 0, 500);
    }

    $fullSyllabus = $row['full_syllabus'] ?? null;
    if (($fullSyllabus === null || trim((string)$fullSyllabus) === '') && $legacyDesc !== '') {
        $fullSyllabus = $legacyDesc;
    }

    $courseCode = trim((string)($row['course_code'] ?? ''));
    if ($courseCode === '' && $id > 0) {
        $courseCode = 'ACESD-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
    }

    $slug = trim((string)($row['slug'] ?? ''));
    if ($slug === '' && $id > 0) {
        $slug = 'course-' . $id;
    }

    $isActive = isset($row['status'])
        ? ((int)$row['status'] === 1 && (!isset($row['is_active']) || (int)$row['is_active'] === 1) ? 1 : 0)
        : (int)($row['is_active'] ?? 1);

    $row['course_code']       = $courseCode;
    $row['title']             = $title;
    $row['name']              = $title;
    $row['slug']              = $slug;
    $row['short_description'] = $shortDesc;
    $row['full_syllabus']     = $fullSyllabus;
    $row['description']       = $fullSyllabus ?? ($shortDesc !== '' ? $shortDesc : $legacyDesc);
    $row['thumbnail_path']    = $thumb !== '' ? $thumb : null;
    $row['thumb']             = $thumb;
    $row['status']            = $isActive;
    $row['is_active']         = $isActive;

    return $row;
}

function generateUniqueCourseSlug(string $title, int $excludeId = 0): string
{
    $pdo      = getPdo();
    $baseSlug = generateUrlSlug($title, 200);
    $slug     = $baseSlug;
    $suffix   = 2;

    $stmt = $pdo->prepare('SELECT `id` FROM `courses` WHERE `slug` = :slug AND `id` != :exclude_id LIMIT 1');
    while (true) {
        $stmt->execute([':slug' => $slug, ':exclude_id' => $excludeId]);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = mb_substr($baseSlug, 0, 210) . '-' . $suffix;
        $suffix++;
    }
}

function isCourseCodeUnique(string $courseCode, int $excludeId = 0): bool
{
    return isUniqueColumnValue('courses', 'course_code', $courseCode, $excludeId);
}

function getCourseCategories(bool $activeOnly = false): array
{
    $pdo = getPdo();
    $sql = 'SELECT cc.*, (SELECT COUNT(*) FROM `courses` c WHERE c.`category_id` = cc.`id` AND c.`status` = 1) AS active_courses_count FROM `course_categories` cc';
    if ($activeOnly) {
        $sql .= ' WHERE cc.`status` = 1';
    }
    $sql .= ' ORDER BY cc.`display_order` ASC, cc.`name` ASC, cc.`id` ASC';
    $stmt = $pdo->query($sql);
    return $stmt ? $stmt->fetchAll() : [];
}

function getCourseCategoryById(int $categoryId): ?array
{
    if ($categoryId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT * FROM `course_categories` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $categoryId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function generateUniqueCategorySlug(string $name, int $excludeId = 0): string
{
    $base = generateUrlSlug($name, 120);
    $pdo  = getPdo();
    $slug = $base;
    $n    = 2;
    while (true) {
        $stmt = $pdo->prepare('SELECT `id` FROM `course_categories` WHERE `slug` = :s AND `id` != :ex LIMIT 1');
        $stmt->execute([':s' => $slug, ':ex' => $excludeId]);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $n;
        $n++;
    }
}

function saveCourseCategory(array $data, int $categoryId = 0): array
{
    $name         = normalizeText($data['name'] ?? '', 120);
    $displayOrder = parseStrictInt($data['display_order'] ?? '0') ?? 0;
    $status       = array_key_exists('status', $data) ? parseStrictStatus($data['status']) : 1;

    if ($name === '') {
        return ['success' => false, 'message' => 'Category name is required.'];
    }
    if ($status === null) {
        return ['success' => false, 'message' => 'Status must be 0 or 1.'];
    }

    $pdo = getPdo();
    $dup = $pdo->prepare('SELECT `id` FROM `course_categories` WHERE LOWER(`name`) = LOWER(:n) AND `id` != :ex LIMIT 1');
    $dup->execute([':n' => $name, ':ex' => $categoryId]);
    if ($dup->fetch()) {
        return ['success' => false, 'message' => 'A course category with this name already exists.'];
    }

    $slug = generateUniqueCategorySlug($name, $categoryId);
    if ($categoryId > 0) {
        $existing = getCourseCategoryById($categoryId);
        if (!$existing) {
            return ['success' => false, 'message' => 'Category not found.'];
        }
        $stmt = $pdo->prepare('UPDATE `course_categories` SET `name` = :n, `slug` = :s, `display_order` = :o, `status` = :st WHERE `id` = :id');
        $ok   = $stmt->execute([':n' => $name, ':s' => $slug, ':o' => $displayOrder, ':st' => $status, ':id' => $categoryId]);
        if ($ok && function_exists('logAdminActivity')) {
            logAdminActivity('category_updated', 'course_category', $categoryId, "Updated course category '{$name}'.");
        }
        return ['success' => $ok, 'id' => $categoryId, 'slug' => $slug];
    }

    $stmt = $pdo->prepare('INSERT INTO `course_categories` (`name`, `slug`, `display_order`, `status`) VALUES (:n, :s, :o, :st)');
    $ok   = $stmt->execute([':n' => $name, ':s' => $slug, ':o' => $displayOrder, ':st' => $status]);
    $newId = (int)$pdo->lastInsertId();
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('category_created', 'course_category', $newId, "Created course category '{$name}'.");
    }
    return ['success' => $ok, 'id' => $newId, 'slug' => $slug];
}

function toggleCourseCategoryStatus(int $categoryId, int $status): bool
{
    if ($categoryId <= 0 || ($status !== 0 && $status !== 1)) {
        return false;
    }
    $pdo = getPdo();
    $ok  = $pdo->prepare('UPDATE `course_categories` SET `status` = :st WHERE `id` = :id')->execute([':st' => $status, ':id' => $categoryId]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('category_status_changed', 'course_category', $categoryId, 'Category #' . $categoryId . ' set to ' . ($status ? 'active' : 'hidden'));
    }
    return $ok;
}

function deleteCourseCategory(int $categoryId): array
{
    $existing = getCourseCategoryById($categoryId);
    if (!$existing) {
        return ['success' => false, 'message' => 'Category not found.'];
    }
    $pdo = getPdo();
    $ok  = $pdo->prepare('DELETE FROM `course_categories` WHERE `id` = :id')->execute([':id' => $categoryId]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('category_deleted', 'course_category', $categoryId, "Deleted course category '{$existing['name']}'.");
    }
    return ['success' => $ok, 'message' => $ok ? 'Category deleted. Associated courses were preserved as Uncategorized.' : 'Unable to delete category.'];
}

function getCourseById(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare(
        'SELECT c.*, cc.`name` AS category_name, cc.`slug` AS category_slug,
                (SELECT COUNT(*) FROM `student_courses` sc WHERE sc.`course_id` = c.`id`) AS enrolled_students_count
         FROM `courses` c
         LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id`
         WHERE c.`id` = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ? hydrateCourseRow($row) : null;
}

function getActiveCourseBySlugOrId(string $slug = '', int $id = 0): ?array
{
    $pdo = getPdo();
    if ($slug !== '') {
        $trimmedSlug = trim($slug);
        $stmt = $pdo->prepare(
            'SELECT c.*, cc.`name` AS category_name, cc.`slug` AS category_slug,
                    (SELECT COUNT(*) FROM `student_courses` sc WHERE sc.`course_id` = c.`id`) AS enrolled_students_count
             FROM `courses` c
             LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id` AND cc.`status` = 1
             WHERE (c.`slug` = :slug1 OR CONCAT("course-", c.`id`) = :slug2)
               AND c.`status` = 1 AND c.`is_active` = 1
             LIMIT 1'
        );
        $stmt->execute([':slug1' => $trimmedSlug, ':slug2' => $trimmedSlug]);
        $row = $stmt->fetch();
        return $row ? hydrateCourseRow($row) : null;
    }
    if ($id > 0) {
        $stmt = $pdo->prepare(
            'SELECT c.*, cc.`name` AS category_name, cc.`slug` AS category_slug,
                    (SELECT COUNT(*) FROM `student_courses` sc WHERE sc.`course_id` = c.`id`) AS enrolled_students_count
             FROM `courses` c
             LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id` AND cc.`status` = 1
             WHERE c.`id` = :id AND c.`status` = 1 AND c.`is_active` = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? hydrateCourseRow($row) : null;
    }
    return null;
}

/**
 * Authoritative PDF homepage/public query:
 * WHERE status = 1 ORDER BY display_order ASC, id DESC
 */
function getAllActiveCourses(): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare(
        'SELECT c.id, c.course_code, c.title, c.name, c.category_id, c.slug, c.short_description, c.description, c.full_syllabus, c.duration, c.eligibility, c.thumb, c.thumbnail_path, c.display_order, c.status, c.is_active, c.start_date, c.original_price, c.discount_price, c.show_fees, c.includes, c.roadmap, c.syllabus, c.created_at, c.updated_at,
                cc.`name` AS category_name, cc.`slug` AS category_slug,
                (SELECT COUNT(*) FROM `student_courses` sc WHERE sc.`course_id` = c.`id`) AS enrolled_students_count
         FROM `courses` c
         LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id` AND cc.`status` = 1
         WHERE c.`status` = 1 AND c.`is_active` = 1
         ORDER BY c.`display_order` ASC, c.`id` DESC'
    );
    $stmt->execute();
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = hydrateCourseRow($row);
    }
    return $rows;
}

function getAllCourses(): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare(
        'SELECT c.*, cc.`name` AS category_name, cc.`slug` AS category_slug,
                (SELECT COUNT(*) FROM `student_courses` sc WHERE sc.`course_id` = c.`id`) AS enrolled_students_count
         FROM `courses` c
         LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id`
         ORDER BY c.`display_order` ASC, c.`id` DESC'
    );
    $stmt->execute();
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = hydrateCourseRow($row);
    }
    return $rows;
}

function listCoursesAdmin(array $filters = [], int $page = 1, int $limit = 15): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['search'])) {
        $q = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(c.`title` LIKE :q1 OR c.`name` LIKE :q2 OR c.`course_code` LIKE :q3 OR c.`short_description` LIKE :q4)';
        $params[':q1'] = $q;
        $params[':q2'] = $q;
        $params[':q3'] = $q;
        $params[':q4'] = $q;
    }

    if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all') {
        $where[] = 'c.`status` = :status';
        $params[':status'] = ((string)$filters['status'] === '1' || $filters['status'] === 'active') ? 1 : 0;
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `courses` c WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT c.*, cc.`name` AS category_name,
                   (SELECT COUNT(*) FROM `student_courses` sc WHERE sc.`course_id` = c.`id`) AS enrolled_students_count
            FROM `courses` c
            LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id`
            WHERE {$whereSql}
            ORDER BY c.`display_order` ASC, c.`id` DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = hydrateCourseRow($r);
    }

    $stats    = ['total' => 0, 'active' => 0, 'hidden' => 0];
    $statsStmt = $pdo->query('SELECT `status`, COUNT(*) AS cnt FROM `courses` GROUP BY `status`');
    foreach ($statsStmt->fetchAll() as $sRow) {
        $cnt = (int)$sRow['cnt'];
        $stats['total'] += $cnt;
        if ((int)$sRow['status'] === 1) {
            $stats['active'] += $cnt;
        } else {
            $stats['hidden'] += $cnt;
        }
    }

    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit, 'stats' => $stats];
}

function validateCoursePayload(array $data, int $excludeId = 0): array
{
    $errors      = [];
    $fieldErrors = [];
    $addErr = static function (string $field, string $msg) use (&$errors, &$fieldErrors): void {
        $errors[] = $msg;
        if (!isset($fieldErrors[$field])) {
            $fieldErrors[$field] = $msg;
        }
    };

    $rawCourseCode       = $data['course_code'] ?? '';
    $rawTitle            = $data['title'] ?? '';
    $rawShortDescription = $data['short_description'] ?? '';
    $rawFullSyllabus     = $data['full_syllabus'] ?? '';
    $rawDuration         = $data['duration'] ?? '';
    $rawEligibility      = $data['eligibility'] ?? '';

    // 1. Validate original input lengths BEFORE trimming/normalization (no silent truncation)
    if (!checkInputMaxLength($rawCourseCode, 50)) {
        $addErr('course_code', 'Course short code must not exceed 50 characters.');
    }
    if (!checkInputMaxLength($rawTitle, 200)) {
        $addErr('title', 'Course name must not exceed 200 characters.');
    }
    if (!checkInputMaxLength($rawShortDescription, 500)) {
        $addErr('short_description', 'Short description must not exceed 500 characters.');
    }
    if (!checkInputMaxLength($rawFullSyllabus, 65535)) {
        $addErr('full_syllabus', 'Full syllabus exceeds maximum allowed text length.');
    }
    if (!checkInputMaxLength($rawDuration, 100)) {
        $addErr('duration', 'Course duration must not exceed 100 characters.');
    }
    if (!checkInputMaxLength($rawEligibility, 255)) {
        $addErr('eligibility', 'Eligibility must not exceed 255 characters.');
    }

    // 2. Apply normalization only after original length validation
    $courseCode       = is_scalar($rawCourseCode) ? strtoupper(trim((string)$rawCourseCode)) : '';
    $title            = is_scalar($rawTitle) ? trim((string)$rawTitle) : '';
    $shortDescription = is_scalar($rawShortDescription) ? trim((string)$rawShortDescription) : '';
    $fullSyllabus     = is_scalar($rawFullSyllabus) ? trim((string)$rawFullSyllabus) : '';
    $duration         = is_scalar($rawDuration) ? trim((string)$rawDuration) : '';
    $eligibility      = is_scalar($rawEligibility) ? trim((string)$rawEligibility) : '';

    // 3. Strictly validate numeric display_order and binary status
    $displayOrder = parseStrictInt($data['display_order'] ?? null, 0);
    if ($displayOrder === null) {
        $addErr('display_order', 'Display order must be a valid whole number (e.g. 0, 1, 2).');
    }

    $status = array_key_exists('status', $data) ? parseStrictStatus($data['status']) : 1;
    if ($status === null) {
        $addErr('status', 'Please choose Active or Inactive for course status.');
    }

    // 4. Field format & required checks
    if ($courseCode === '' || !validateCourseCode($courseCode)) {
        if (checkInputMaxLength($rawCourseCode, 50)) {
            $addErr('course_code', 'Course short code is required (letters, numbers, and hyphens only, e.g. PY, CPP, JAVA).');
        }
    } elseif (!isCourseCodeUnique($courseCode, $excludeId)) {
        $addErr('course_code', 'Course short code "' . $courseCode . '" is already used by another course. Please enter a unique short code.');
    }

    if ($title === '') {
        $addErr('title', 'Course name is required.');
    }
    if ($shortDescription === '') {
        $addErr('short_description', 'Short description is required (max 500 characters).');
    }
    if ($duration === '') {
        $addErr('duration', 'Course duration is required (e.g., 16 Weeks, 6 Months).');
    }

    $rawStartDate = $data['start_date'] ?? '';
    $startDate = is_scalar($rawStartDate) ? trim((string)$rawStartDate) : '';
    if (!is_scalar($rawStartDate) || ($startDate !== '' && !isValidDate($startDate))) {
        $addErr('start_date', 'Start date must be a valid YYYY-MM-DD date.');
    }

    $originalPrice = parseStrictDecimalAmount($data['original_price'] ?? null);
    if ($originalPrice === null) {
        $addErr('original_price', 'Original course fee must be a valid non-negative amount.');
    }
    $discountPrice = parseStrictDecimalAmount($data['discount_price'] ?? null);
    if ($discountPrice === null) {
        $addErr('discount_price', 'Discounted course fee must be a valid non-negative amount.');
    } elseif ($originalPrice !== null && moneyToMinorUnits((string)$originalPrice) > 0 && moneyToMinorUnits((string)$discountPrice) > moneyToMinorUnits((string)$originalPrice)) {
        $addErr('discount_price', 'Discounted course fee cannot be greater than the original course fee.');
    }

    $rawCatId   = $data['category_id'] ?? '';
    $categoryId = null;
    if ($rawCatId !== '' && $rawCatId !== null && (string)$rawCatId !== '0') {
        $parsedCat = parseStrictInt($rawCatId, 1);
        if ($parsedCat === null || !getCourseCategoryById($parsedCat)) {
            $addErr('category_id', 'Selected course category is invalid.');
        } else {
            $categoryId = $parsedCat;
        }
    }

    $includesRaw = $data['includes'] ?? [];
    if (is_string($includesRaw)) {
        $decoded = json_decode($includesRaw, true);
        $includesArr = is_array($decoded) ? $decoded : [];
    } else {
        $includesArr = is_array($includesRaw) ? $includesRaw : [$includesRaw];
    }
    $includesArr = array_values(array_filter(
        array_map(static fn($v) => is_scalar($v) ? trim((string)$v) : '', $includesArr),
        static fn(string $v): bool => $v !== ''
    ));
    $includesJson = json_encode($includesArr, JSON_UNESCAPED_SLASHES) ?: '[]';

    $roadmapArr  = normalizeSubmittedCourseRoadmap($data['roadmap'] ?? []);
    $roadmapJson = json_encode($roadmapArr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';

    $showFeesVal = array_key_exists('show_fees', $data) ? parseStrictStatus($data['show_fees']) : 1;
    if ($showFeesVal === null) {
        $showFeesVal = 1;
    }

    $clean = [
        'course_code'       => $courseCode,
        'title'             => $title,
        'category_id'       => $categoryId,
        'short_description' => $shortDescription,
        'full_syllabus'     => $fullSyllabus !== '' ? $fullSyllabus : null,
        'duration'          => $duration,
        'eligibility'       => $eligibility !== '' ? $eligibility : null,
        'display_order'     => $displayOrder ?? 0,
        'status'            => $status ?? 1,
        'start_date'        => $startDate !== '' ? $startDate : null,
        'original_price'    => $originalPrice ?? 0.0,
        'discount_price'    => $discountPrice ?? 0.0,
        'show_fees'         => $showFeesVal,
        'includes'          => $includesJson,
        'roadmap'           => $roadmapJson,
    ];

    return [
        'errors'       => $errors,
        'field_errors' => $fieldErrors,
        'error_step'   => getFirstCourseWizardErrorStep($fieldErrors),
        'data'         => $clean,
    ];
}

function addCourse(array $data, ?string $thumbPath = null, ?string $syllabusFile = null): array
{
    $validated = validateCoursePayload($data, 0);
    if (!empty($validated['errors'])) {
        return ['success' => false, 'message' => implode(' ', $validated['errors'])];
    }

    $clean = $validated['data'];
    $slug  = generateUniqueCourseSlug($clean['title'], 0);
    $pdo   = getPdo();

    $legacyDesc = $clean['full_syllabus'] !== null && $clean['full_syllabus'] !== ''
        ? $clean['full_syllabus']
        : $clean['short_description'];

    $stmt = $pdo->prepare('
        INSERT INTO `courses`
        (`course_code`, `title`, `name`, `category_id`, `slug`, `short_description`, `description`, `full_syllabus`, `duration`, `eligibility`, `thumb`, `thumbnail_path`, `display_order`, `status`, `is_active`, `start_date`, `original_price`, `discount_price`, `show_fees`, `includes`, `roadmap`, `syllabus`)
        VALUES
        (:course_code, :title, :name, :category_id, :slug, :short_description, :description, :full_syllabus, :duration, :eligibility, :thumb, :thumbnail_path, :display_order, :status, :is_active, :start_date, :original_price, :discount_price, :show_fees, :includes, :roadmap, :syllabus)
    ');

    $stmt->execute([
        ':course_code'       => $clean['course_code'],
        ':title'             => $clean['title'],
        ':name'              => mb_substr($clean['title'], 0, 255),
        ':category_id'       => $clean['category_id'],
        ':slug'              => $slug,
        ':short_description' => $clean['short_description'],
        ':description'       => $legacyDesc,
        ':full_syllabus'     => $clean['full_syllabus'],
        ':duration'          => $clean['duration'],
        ':eligibility'       => $clean['eligibility'],
        ':thumb'             => $thumbPath ?: '',
        ':thumbnail_path'    => $thumbPath ?: null,
        ':display_order'     => $clean['display_order'],
        ':status'            => $clean['status'],
        ':is_active'         => $clean['status'],
        ':start_date'        => $clean['start_date'],
        ':original_price'    => $clean['original_price'],
        ':discount_price'    => $clean['discount_price'],
        ':show_fees'         => $clean['show_fees'],
        ':includes'          => $clean['includes'],
        ':roadmap'           => $clean['roadmap'],
        ':syllabus'          => $syllabusFile ?: '',
    ]);

    $newId = (int)$pdo->lastInsertId();
    if (function_exists('logAdminActivity')) {
        logAdminActivity('course_created', 'course', $newId, 'Created course ' . $clean['course_code'] . ' (' . $clean['title'] . ')');
    }

    return ['success' => true, 'id' => $newId, 'slug' => $slug];
}

function updateCourse(int $id, array $data, ?string $thumbPath = null, ?string $syllabusFile = null): array
{
    $existing = getCourseById($id);
    if (!$existing) {
        return ['success' => false, 'message' => 'Course not found.'];
    }

    $validated = validateCoursePayload($data, $id);
    if (!empty($validated['errors'])) {
        return ['success' => false, 'message' => implode(' ', $validated['errors'])];
    }

    $clean    = $validated['data'];
    $slug     = generateUniqueCourseSlug($clean['title'], $id);
    $oldThumb = (string)($existing['thumbnail_path'] ?? '');
    $oldSyl   = (string)($existing['syllabus'] ?? '');

    $finalThumb = $thumbPath !== null && $thumbPath !== '' ? $thumbPath : ($oldThumb !== '' ? $oldThumb : null);
    $finalSyl   = $syllabusFile !== null && $syllabusFile !== '' ? $syllabusFile : $oldSyl;
    $showFees   = array_key_exists('show_fees', $data) ? $clean['show_fees'] : (int)($existing['show_fees'] ?? 1);

    $legacyDesc = $clean['full_syllabus'] !== null && $clean['full_syllabus'] !== ''
        ? $clean['full_syllabus']
        : $clean['short_description'];

    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        UPDATE `courses`
        SET `course_code` = :course_code,
            `title` = :title,
            `name` = :name,
            `category_id` = :category_id,
            `slug` = :slug,
            `short_description` = :short_description,
            `description` = :description,
            `full_syllabus` = :full_syllabus,
            `duration` = :duration,
            `eligibility` = :eligibility,
            `thumb` = :thumb,
            `thumbnail_path` = :thumbnail_path,
            `display_order` = :display_order,
            `status` = :status,
            `is_active` = :is_active,
            `start_date` = :start_date,
            `original_price` = :original_price,
            `discount_price` = :discount_price,
            `show_fees` = :show_fees,
            `includes` = :includes,
            `roadmap` = :roadmap,
            `syllabus` = :syllabus
        WHERE `id` = :id
    ');

    $ok = $stmt->execute([
        ':course_code'       => $clean['course_code'],
        ':title'             => $clean['title'],
        ':name'              => mb_substr($clean['title'], 0, 255),
        ':category_id'       => $clean['category_id'],
        ':slug'              => $slug,
        ':short_description' => $clean['short_description'],
        ':description'       => $legacyDesc,
        ':full_syllabus'     => $clean['full_syllabus'],
        ':duration'          => $clean['duration'],
        ':eligibility'       => $clean['eligibility'],
        ':thumb'             => $finalThumb ?? '',
        ':thumbnail_path'    => $finalThumb,
        ':display_order'     => $clean['display_order'],
        ':status'            => $clean['status'],
        ':is_active'         => $clean['status'],
        ':start_date'        => $clean['start_date'],
        ':original_price'    => $clean['original_price'],
        ':discount_price'    => $clean['discount_price'],
        ':show_fees'         => $showFees,
        ':includes'          => $clean['includes'],
        ':roadmap'           => $clean['roadmap'],
        ':syllabus'          => $finalSyl,
        ':id'                => $id,
    ]);

    if ($ok) {
        if ($thumbPath !== null && $oldThumb !== '' && $oldThumb !== $thumbPath) {
            safeUnlinkUpload('courses_thumbnails', $oldThumb);
        }
        if ($syllabusFile !== null && $oldSyl !== '' && $oldSyl !== $syllabusFile) {
            safeUnlinkUpload('courses_syllabus', $oldSyl);
        }
        if (function_exists('logAdminActivity')) {
            $pubNote = ((int)$existing['status'] !== (int)$clean['status'])
                ? (' [status: ' . ((int)$clean['status'] === 1 ? 'published' : 'draft') . ']')
                : '';
            logAdminActivity('course_updated', 'course', $id, 'Updated course ' . $clean['course_code'] . ' (' . $clean['title'] . ')' . $pubNote);
        }
    }

    return ['success' => $ok, 'slug' => $slug];
}

function toggleCourseStatus(int $id, int $status): bool
{
    if ($id <= 0 || ($status !== 0 && $status !== 1)) {
        return false;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('UPDATE `courses` SET `status` = :st, `is_active` = :ia WHERE `id` = :id');
    $ok   = $stmt->execute([':st' => $status, ':ia' => $status, ':id' => $id]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('course_status_changed', 'course', $id, 'Changed course #' . $id . ' visibility to ' . ($status === 1 ? 'published' : 'draft'));
    }
    return $ok;
}

function toggleCourseFees(int $id, int $showFees): bool
{
    if ($id <= 0 || ($showFees !== 0 && $showFees !== 1)) {
        return false;
    }
    $pdo = getPdo();
    $ok  = $pdo->prepare('UPDATE `courses` SET `show_fees` = :sf WHERE `id` = :id')->execute([
        ':sf' => $showFees,
        ':id' => $id,
    ]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('course_fees_visibility_changed', 'course', $id, 'Set card fees display for course #' . $id . ' to ' . ($showFees === 1 ? 'shown' : 'hidden'));
    }
    return $ok;
}

function toggleAllCoursesFees(int $showFees): bool
{
    if ($showFees !== 0 && $showFees !== 1) {
        return false;
    }
    $pdo = getPdo();
    $ok  = $pdo->prepare('UPDATE `courses` SET `show_fees` = :sf')->execute([':sf' => $showFees]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('course_fees_bulk_toggled', 'course', 0, 'Set card fees display for all courses to ' . ($showFees === 1 ? 'shown' : 'hidden'));
    }
    return $ok;
}

function countCourseReferences(int $courseId): int
{
    $pdo    = getPdo();
    $tables = ['student_courses', 'certificate_courses', 'student_inquiry_courses'];
    $total  = 0;
    foreach ($tables as $t) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$t}` WHERE `course_id` = :cid");
        $stmt->execute([':cid' => $courseId]);
        $total += (int)$stmt->fetchColumn();
    }
    return $total;
}

/**
 * Archive course (status = 0) according to PDF specification.
 * Courses are never permanently deleted through admin delete actions.
 */
function deleteOrArchiveCourse(int $id, bool $forceArchiveOnly = true): array
{
    if ($id <= 0) {
        return ['success' => false, 'message' => 'Invalid course ID.'];
    }
    $course = getCourseById($id);
    if (!$course) {
        return ['success' => false, 'message' => 'Course not found.'];
    }

    $refs = countCourseReferences($id);
    $ok   = toggleCourseStatus($id, 0);
    return [
        'success'  => $ok,
        'archived' => $ok,
        'message'  => $ok
            ? ($refs > 0
                ? 'Course has historical student/certificate records and was safely archived (set to Hidden/Inactive).'
                : 'Course archived safely (status set to Draft/Hidden).')
            : 'Unable to archive course.',
    ];
}

/**
 * Normalize structured LMS module + lesson rows submitted from admin/courses/form.php.
 *
 * @return array<int, array{title: string, description: string, lessons: array<int, array{title: string, content_type: string, duration_minutes: string}>}>
 */
function normalizeSubmittedLmsModules(mixed $rawModules): array
{
    if (!is_array($rawModules)) {
        return [];
    }

    $validTypes = defined('VALID_LESSON_TYPES') ? VALID_LESSON_TYPES : ['text', 'video', 'document', 'resource_only'];
    $normalized = [];

    foreach ($rawModules as $mod) {
        if (!is_array($mod)) {
            continue;
        }
        $mTitle = normalizeText($mod['title'] ?? '', 255);
        $mDesc  = trim((string)($mod['description'] ?? ''));

        $lessons = [];
        if (!empty($mod['lessons']) && is_array($mod['lessons'])) {
            foreach ($mod['lessons'] as $lsn) {
                if (!is_array($lsn)) {
                    continue;
                }
                $lTitle = normalizeText($lsn['title'] ?? '', 255);
                $lType  = (string)($lsn['content_type'] ?? 'text');
                if (!in_array($lType, $validTypes, true)) {
                    $lType = 'text';
                }
                $lDurRaw = trim((string)($lsn['duration_minutes'] ?? ''));
                $lDur    = ($lDurRaw !== '' && ctype_digit($lDurRaw)) ? (string)(int)$lDurRaw : '';
                if ($lTitle === '' && $lDur === '') {
                    continue;
                }
                $lessons[] = [
                    'title'            => $lTitle,
                    'content_type'     => $lType,
                    'duration_minutes' => $lDur,
                ];
            }
        }

        if ($mTitle === '' && $mDesc === '' && empty($lessons)) {
            continue;
        }

        $normalized[] = [
            'title'       => $mTitle,
            'description' => $mDesc,
            'lessons'     => $lessons,
        ];
    }

    return $normalized;
}

/**
 * Persist structured modules and lessons submitted from admin/courses/form.php.
 */
function saveCourseFormLmsModules(int $courseId, array $modules): void
{
    // LMS module editing has been retired in the simplified certification workflow.
}

/**
 * Normalize course roadmap milestone rows submitted from admin/courses/form.php or stored JSON.
 *
 * @return array<int, array{phase: string, title: string, summary: string}>
 */
function normalizeSubmittedCourseRoadmap(mixed $rawRoadmap): array
{
    if (is_string($rawRoadmap)) {
        $decoded = json_decode($rawRoadmap, true);
        $rawRoadmap = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($rawRoadmap)) {
        return [];
    }

    $normalized = [];
    foreach ($rawRoadmap as $step) {
        if (!is_array($step)) {
            continue;
        }
        $phase   = normalizeText($step['phase'] ?? '', 60);
        $title   = normalizeText($step['title'] ?? '', 160);
        $summary = normalizeText($step['summary'] ?? '', 400);
        if ($title === '' && $phase === '' && $summary === '') {
            continue;
        }
        $normalized[] = [
            'phase'   => $phase !== '' ? $phase : ('Step ' . (count($normalized) + 1)),
            'title'   => $title !== '' ? $title : $phase,
            'summary' => $summary,
        ];
    }
    return $normalized;
}

/**
 * Save only the course learning roadmap JSON directly from admin/courses/roadmap.php.
 *
 * @return array{success: bool, count: int, message: string}
 */
function saveCourseRoadmap(int $courseId, mixed $rawRoadmap, ?int $adminId = null): array
{
    $existing = getCourseById($courseId);
    if (!$existing) {
        return ['success' => false, 'count' => 0, 'message' => 'Course not found.'];
    }

    $normalized  = normalizeSubmittedCourseRoadmap($rawRoadmap);
    $roadmapJson = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';

    $pdo  = getPdo();
    $stmt = $pdo->prepare('UPDATE `courses` SET `roadmap` = :roadmap WHERE `id` = :id');
    $ok   = $stmt->execute([
        ':roadmap' => $roadmapJson,
        ':id'      => $courseId,
    ]);

    if ($ok && function_exists('logAdminActivity')) {
        $count = count($normalized);
        $note  = $count > 0
            ? "Updated course roadmap flowchart ({$count} stage" . ($count === 1 ? '' : 's') . ") for {$existing['course_code']}."
            : "Cleared custom roadmap flowchart (auto-derive mode) for {$existing['course_code']}.";
        logAdminActivity('course_roadmap_updated', 'course', $courseId, $note, $adminId);
    }

    return [
        'success' => $ok,
        'count'   => count($normalized),
        'message' => $ok
            ? (count($normalized) > 0
                ? 'Course roadmap flowchart saved (' . count($normalized) . ' stages).'
                : 'Custom roadmap cleared — syllabus.php will auto-derive stages from modules.')
            : 'Unable to save course roadmap.',
    ];
}

/**
 * Derive initial roadmap stage suggestions for a course from its LMS modules or full_syllabus headings.
 *
 * @return array<int, array{phase: string, title: string, summary: string}>
 */
function getCourseRoadmapSuggestions(int $courseId, ?array $course = null): array
{
    $course = $course ?? getCourseById($courseId);
    if (!$course) {
        return [];
    }

    $steps      = [];

    $raw = str_replace(["\r\n", "\r"], "\n", trim((string)($course['full_syllabus'] ?? '')));
    if ($raw === '') {
        return [];
    }

    $cur = null;
    foreach (explode("\n", $raw) as $lineRaw) {
        $line = trim($lineRaw);
        if ($line === '') {
            continue;
        }
        if (preg_match('/^#{1,3}\s+(.+)$/', $line, $hm)) {
            if ($cur !== null) {
                $steps[] = $cur;
            }
            $cur = [
                'phase'   => 'Stage ' . str_pad((string)(count($steps) + 1), 2, '0', STR_PAD_LEFT),
                'title'   => normalizeText($hm[1], 160),
                'summary' => '',
            ];
            continue;
        }
        if (preg_match('/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*(.*)$/i', $line)) {
            if ($cur !== null) {
                $steps[] = $cur;
            }
            $cleanTitle = preg_replace('/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*/i', '', $line) ?? $line;
            $cur = [
                'phase'   => 'Stage ' . str_pad((string)(count($steps) + 1), 2, '0', STR_PAD_LEFT),
                'title'   => normalizeText(trim($cleanTitle) !== '' ? $cleanTitle : $line, 160),
                'summary' => '',
            ];
            continue;
        }
        if ($cur !== null && $cur['summary'] === '') {
            $cleanLine      = preg_replace('/^(?:[-*•]|(?:\d+[\.\)]))\s+/', '', $line) ?? $line;
            $cur['summary'] = normalizeText($cleanLine, 400);
        }
    }
    if ($cur !== null) {
        $steps[] = $cur;
    }

    return $steps;
}

function getFirstCourseWizardErrorStep(array $fieldErrors): int
{
    $stepMap = [
        'title'             => 1,
        'category_id'       => 1,
        'course_code'       => 1,
        'duration'          => 1,
        'short_description' => 2,
        'eligibility'       => 2,
        'thumbnail'         => 2,
        'full_syllabus'     => 3,
        'syllabus'          => 3,
        'includes'          => 3,
        'roadmap'           => 3,
        'original_price'    => 4,
        'discount_price'    => 4,
        'status'            => 4,
        'start_date'        => 4,
        'display_order'     => 4,
    ];
    $min = 5;
    foreach (array_keys($fieldErrors) as $field) {
        if (isset($stepMap[$field]) && $stepMap[$field] < $min) {
            $min = $stepMap[$field];
        }
    }
    return $min <= 4 ? $min : 1;
}

/**
 * Normalize visual syllabus modules submitted from the course creation wizard.
 *
 * @return array<int, array{title: string, description: string, topics: array<int, string>}>
 */
function normalizeSubmittedSyllabusModules(mixed $rawModules): array
{
    if (!is_array($rawModules)) {
        return [];
    }
    $modules = [];
    foreach ($rawModules as $mod) {
        if (!is_array($mod)) {
            continue;
        }
        $title = is_scalar($mod['title'] ?? null) ? trim((string)$mod['title']) : '';
        $desc  = is_scalar($mod['description'] ?? null) ? trim((string)$mod['description']) : '';
        $rawTopics = $mod['topics'] ?? [];
        if (is_string($rawTopics)) {
            $rawTopics = preg_split('/\r\n|\r|\n/', $rawTopics) ?: [];
        }
        $topics = [];
        if (is_array($rawTopics)) {
            foreach ($rawTopics as $tp) {
                $t = is_scalar($tp) ? trim((string)$tp) : '';
                if ($t !== '') {
                    $topics[] = $t;
                }
            }
        }
        if ($title === '' && $desc === '' && empty($topics)) {
            continue;
        }
        $modules[] = [
            'title'       => $title,
            'description' => $desc,
            'topics'      => $topics,
        ];
    }
    return $modules;
}

/**
 * Serialize visual syllabus modules into the canonical full_syllabus format
 * understood by syllabus.php and download_syllabus.php.
 */
function serializeModulesToSyllabus(array $modules): string
{
    $blocks = [];
    $num    = 1;
    foreach ($modules as $mod) {
        if (!is_array($mod)) {
            continue;
        }
        $title  = trim((string)($mod['title'] ?? ''));
        $desc   = trim((string)($mod['description'] ?? ''));
        $topics = array_values(array_filter(array_map(
            static fn($t) => is_scalar($t) ? trim((string)$t) : '',
            (array)($mod['topics'] ?? [])
        ), static fn(string $t): bool => $t !== ''));

        if ($title === '' && $desc === '' && empty($topics)) {
            continue;
        }

        $heading = $title !== ''
            ? (preg_match('/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?/i', $title)
                ? $title
                : 'Module ' . $num . ': ' . $title)
            : ('Module ' . $num);

        $lines = [$heading];
        if ($desc !== '') {
            $lines[] = $desc;
        }
        foreach ($topics as $t) {
            $lines[] = '- ' . $t;
        }
        $blocks[] = implode("\n", $lines);
        $num++;
    }
    return implode("\n\n", $blocks);
}

/**
 * Parse existing full_syllabus text safely into visual builder modules.
 * Sets convertible=false when legacy plain text has no module headings so nothing is lost.
 *
 * @return array{convertible: bool, modules: array<int, array{title: string, description: string, topics: array<int, string>}>, raw: string}
 */
function parseSyllabusToModules(string $raw): array
{
    $normalized = str_replace(["\r\n", "\r"], "\n", trim($raw));
    if ($normalized === '') {
        return ['convertible' => true, 'modules' => [], 'raw' => ''];
    }

    $lines          = explode("\n", $normalized);
    $modules        = [];
    $current        = null;
    $foundHeading   = false;
    $orphanContent  = false;

    foreach ($lines as $lineRaw) {
        $line = trim($lineRaw);
        if ($line === '') {
            continue;
        }

        if (preg_match('/^#{1,3}\s+(.+)$/', $line, $hm)) {
            if ($current !== null) {
                $modules[] = $current;
            }
            $foundHeading = true;
            $current = [
                'title'       => trim($hm[1]),
                'description' => '',
                'topics'      => [],
            ];
            continue;
        }

        if (preg_match('/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*(.*)$/i', $line, $mm)) {
            if ($current !== null) {
                $modules[] = $current;
            }
            $foundHeading = true;
            $cleanTitle   = trim((string)$mm[1]);
            $current = [
                'title'       => $cleanTitle !== '' ? $cleanTitle : $line,
                'description' => '',
                'topics'      => [],
            ];
            continue;
        }

        if ($current === null) {
            $orphanContent = true;
            continue;
        }

        if (preg_match('/^(?:[-*•]|(?:\d+[\.\)]))\s+(.+)$/', $line, $bm)) {
            $current['topics'][] = trim($bm[1]);
        } else {
            $current['description'] = $current['description'] === ''
                ? $line
                : ($current['description'] . ' ' . $line);
        }
    }

    if ($current !== null) {
        $modules[] = $current;
    }

    $convertible = $foundHeading && !$orphanContent && !empty($modules);

    return [
        'convertible' => $convertible,
        'modules'     => $convertible ? $modules : [],
        'raw'         => $normalized,
    ];
}

/**
 * Extract course fields from a POST submission, preserving raw strings for strict pre-trim length checks.
 */
function extractCourseFormInput(array $post): array
{
    $syllabusMode = (($post['syllabus_mode'] ?? 'visual') === 'text') ? 'text' : 'visual';
    $sylModules   = normalizeSubmittedSyllabusModules($post['syllabus_modules'] ?? []);
    $rawFullSyl   = (string)($post['full_syllabus'] ?? '');

    if ($syllabusMode === 'visual' && !empty($sylModules)) {
        $effectiveSyllabus = serializeModulesToSyllabus($sylModules);
    } else {
        $effectiveSyllabus = $rawFullSyl;
    }

    $out = [
        'course_code'       => (string)($post['course_code'] ?? ''),
        'title'             => (string)($post['title'] ?? ''),
        'category_id'       => trim((string)($post['category_id'] ?? '')),
        'short_description' => (string)($post['short_description'] ?? ''),
        'full_syllabus'     => $effectiveSyllabus,
        'syllabus_mode'     => $syllabusMode,
        'syllabus_modules'  => $sylModules,
        'duration'          => (string)($post['duration'] ?? ''),
        'eligibility'       => (string)($post['eligibility'] ?? ''),
        'display_order'     => (string)($post['display_order'] ?? '0'),
        'status'            => array_key_exists('status', $post) ? (string)$post['status'] : '1',
        'start_date'        => trim((string)($post['start_date'] ?? '')),
        'original_price'    => trim((string)($post['original_price'] ?? '')),
        'discount_price'    => trim((string)($post['discount_price'] ?? '')),
        'includes'          => array_values(array_filter(array_map(
            static fn($v) => is_scalar($v) ? trim((string)$v) : '',
            (array)($post['includes'] ?? [])
        ), static fn(string $v): bool => $v !== '')),
        'roadmap'           => normalizeSubmittedCourseRoadmap($post['roadmap'] ?? []),
        'lms_modules'       => normalizeSubmittedLmsModules($post['lms_modules'] ?? []),
    ];

    if (array_key_exists('show_fees', $post)) {
        $out['show_fees'] = (string)$post['show_fees'];
    }

    return $out;
}

/**
 * Centralized handler for admin/courses/add.php & admin/courses/edit.php.
 * Prevents orphan upload files when validation or save fails.
 *
 * @return array{form: array, error: string, errors: array<int, string>, field_errors: array<string, string>, error_step: int, had_upload_attempt: bool}
 */
function handleCourseFormRequest(int $courseId, array $initialForm): array
{
    $form  = $initialForm;
    $error = '';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['save_course'])) {
        return [
            'form'               => $form,
            'error'              => '',
            'errors'             => [],
            'field_errors'       => [],
            'error_step'         => 1,
            'had_upload_attempt' => false,
        ];
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $msg = 'Security token expired. Please refresh and try again.';
        return [
            'form'               => $form,
            'error'              => $msg,
            'errors'             => [$msg],
            'field_errors'       => [],
            'error_step'         => 1,
            'had_upload_attempt' => false,
        ];
    }

    $form             = extractCourseFormInput($_POST);
    $thumbPath        = null;
    $syllabusFile     = null;
    $errors           = [];
    $fieldErrors      = [];
    $hadThumbAttempt  = !empty($_FILES['thumbnail']['name']) && (int)($_FILES['thumbnail']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hadSylAttempt    = !empty($_FILES['syllabus']['name']) && (int)($_FILES['syllabus']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hadUploadAttempt = $hadThumbAttempt || $hadSylAttempt;

    if ($hadThumbAttempt) {
        $thumbPath = uploadCourseThumbnail('thumbnail');
        if ($thumbPath === null) {
            $msg = 'Invalid course thumbnail. Only JPG, JPEG, PNG, or WebP images up to 2 MB are allowed.';
            $errors[] = $msg;
            $fieldErrors['thumbnail'] = $msg;
        }
    }

    if ($hadSylAttempt) {
        $syllabusFile = uploadPdf('syllabus', uploadDiskDir('courses_syllabus'));
        if ($syllabusFile === null) {
            $msg = 'Invalid syllabus PDF. Only PDF files up to 10 MB are allowed.';
            $errors[] = $msg;
            $fieldErrors['syllabus'] = $msg;
        }
    }

    $validated = validateCoursePayload($form, $courseId);
    if (!empty($validated['errors'])) {
        $errors      = array_merge($validated['errors'], $errors);
        $fieldErrors = array_merge($validated['field_errors'], $fieldErrors);
    }

    if (empty($errors)) {
        try {
            $res = $courseId > 0
                ? updateCourse($courseId, $form, $thumbPath, $syllabusFile)
                : addCourse($form, $thumbPath, $syllabusFile);

            if (!empty($res['success'])) {
                $savedCourseId = $courseId > 0 ? $courseId : (int)($res['id'] ?? 0);
                if ($savedCourseId > 0 && !empty($form['lms_modules'])) {
                    saveCourseFormLmsModules($savedCourseId, (array)$form['lms_modules']);
                }
                flashSet('courses_success', $courseId > 0 ? 'Course updated successfully.' : 'Course added successfully.');
                redirect('index.php');
            }
            $errors[] = (string)($res['message'] ?? ($courseId > 0 ? 'Unable to update course. Please try again.' : 'Unable to add course. Please try again.'));
        } catch (Throwable $ex) {
            error_log('[ACESD Course Wizard Save Error] ' . $ex->getMessage());
            $errors[] = $courseId > 0
                ? 'Unable to update the course right now. Please review your entries and try again.'
                : 'Unable to create the course right now. Please review your entries and try again.';
        }
    }

    // Roll back any newly uploaded files if validation or save failed
    if ($thumbPath !== null) {
        safeUnlinkUpload('courses_thumbnails', $thumbPath);
    }
    if ($syllabusFile !== null) {
        safeUnlinkUpload('courses_syllabus', $syllabusFile);
    }

    $error = implode(' ', $errors);
    return [
        'form'               => $form,
        'error'              => $error,
        'errors'             => $errors,
        'field_errors'       => $fieldErrors,
        'error_step'         => getFirstCourseWizardErrorStep($fieldErrors),
        'had_upload_attempt' => $hadUploadAttempt,
    ];
}

/**
 * Return distinct active course filter options (durations & eligibilities) from real database rows.
 *
 * @return array{durations: array<int, string>, eligibilities: array<int, string>}
 */
function getPublicCourseFilterOptions(): array
{
    $pdo = getPdo();
    $durStmt = $pdo->prepare("SELECT DISTINCT `duration` FROM `courses` WHERE `status` = 1 AND `duration` IS NOT NULL AND TRIM(`duration`) != '' ORDER BY `duration` ASC");
    $durStmt->execute();
    $durations = array_values(array_filter(array_map('trim', $durStmt->fetchAll(PDO::FETCH_COLUMN))));

    $eligStmt = $pdo->prepare("SELECT DISTINCT `eligibility` FROM `courses` WHERE `status` = 1 AND `eligibility` IS NOT NULL AND TRIM(`eligibility`) != '' ORDER BY `eligibility` ASC");
    $eligStmt->execute();
    $eligibilities = array_values(array_filter(array_map('trim', $eligStmt->fetchAll(PDO::FETCH_COLUMN))));

    return ['durations' => $durations, 'eligibilities' => $eligibilities];
}

/**
 * Paginated, filtered, and sorted public active courses using strictly validated ORDER BY allowlists.
 *
 * @return array{rows: array<int, array>, total: int, page: int, per_page: int, total_pages: int, sort: string}
 */
function listPublicActiveCourses(array $filters = [], string $sort = 'featured', int $page = 1, int $perPage = 9): array
{
    $pdo     = getPdo();
    $page    = max(1, $page);
    $perPage = max(1, min(36, $perPage));

    $effectiveExpr = 'CASE WHEN c.`discount_price` > 0 AND c.`discount_price` < c.`original_price` THEN c.`discount_price` ELSE c.`original_price` END';

    $sortAllowlist = [
        'featured'   => 'c.`display_order` ASC, c.`id` DESC',
        'latest'     => 'c.`created_at` DESC, c.`id` DESC',
        'name_asc'   => 'c.`title` ASC, c.`id` DESC',
        'price_asc'  => "({$effectiveExpr}) ASC, c.`id` DESC",
        'price_desc' => "({$effectiveExpr}) DESC, c.`id` DESC",
    ];
    if (!isset($sortAllowlist[$sort])) {
        $sort = 'featured';
    }
    $orderBySql = $sortAllowlist[$sort];

    $where  = ['c.`status` = 1', 'c.`is_active` = 1'];
    $params = [];

    $search = trim((string)($filters['q'] ?? ''));
    if ($search !== '') {
        $like = '%' . $search . '%';
        $where[]        = '(c.`title` LIKE :q1 OR c.`name` LIKE :q2 OR c.`course_code` LIKE :q3 OR c.`short_description` LIKE :q4)';
        $params[':q1']  = $like;
        $params[':q2']  = $like;
        $params[':q3']  = $like;
        $params[':q4']  = $like;
    }

    $duration = trim((string)($filters['duration'] ?? ''));
    if ($duration !== '') {
        $where[]             = 'c.`duration` = :duration';
        $params[':duration'] = $duration;
    }

    $eligibility = trim((string)($filters['eligibility'] ?? ''));
    if ($eligibility !== '') {
        $where[]                = 'c.`eligibility` = :eligibility';
        $params[':eligibility'] = $eligibility;
    }

    $categoryFilter = trim((string)($filters['category'] ?? ''));
    if ($categoryFilter !== '' && strtolower($categoryFilter) !== 'all') {
        if (ctype_digit($categoryFilter)) {
            $where[]               = 'c.`category_id` = :cat_id AND cc.`status` = 1';
            $params[':cat_id']     = (int)$categoryFilter;
        } else {
            $where[]               = 'cc.`slug` = :cat_slug AND cc.`status` = 1';
            $params[':cat_slug']   = $categoryFilter;
        }
    }

    $priceRange = trim((string)($filters['price'] ?? ''));
    if ($priceRange === 'under_5000') {
        $where[] = "({$effectiveExpr}) > 0 AND ({$effectiveExpr}) < 5000";
    } elseif ($priceRange === '5000_15000') {
        $where[] = "({$effectiveExpr}) >= 5000 AND ({$effectiveExpr}) <= 15000";
    } elseif ($priceRange === 'above_15000') {
        $where[] = "({$effectiveExpr}) > 15000";
    } elseif ($priceRange === 'unlisted') {
        $where[] = "({$effectiveExpr}) <= 0";
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `courses` c LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT c.id, c.course_code, c.title, c.name, c.category_id, c.slug, c.short_description, c.description, c.full_syllabus, c.duration, c.eligibility, c.thumb, c.thumbnail_path, c.display_order, c.status, c.is_active, c.start_date, c.original_price, c.discount_price, c.show_fees, c.includes, c.roadmap, c.syllabus, c.created_at, c.updated_at,
                   cc.`name` AS category_name, cc.`slug` AS category_slug
            FROM `courses` c
            LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id` AND cc.`status` = 1
            WHERE {$whereSql}
            ORDER BY {$orderBySql}
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = hydrateCourseRow($r);
    }

    return [
        'rows'        => $rows,
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => $totalPages,
        'sort'        => $sort,
    ];
}

/**
 * Return other active published courses excluding the current course.
 *
 * @return array<int, array>
 */
function getRelatedActiveCourses(int $excludeId, int $limit = 3): array
{
    $pdo   = getPdo();
    $limit = max(1, min(6, $limit));
    $stmt  = $pdo->prepare(
        'SELECT c.id, c.course_code, c.title, c.name, c.slug, c.short_description, c.description, c.duration, c.eligibility, c.thumb, c.thumbnail_path, c.display_order, c.status, c.is_active, c.start_date, c.original_price, c.discount_price, c.show_fees, c.includes, c.roadmap, c.syllabus
         FROM `courses` c
         WHERE c.`status` = 1 AND c.`is_active` = 1 AND c.`id` != :exclude_id
         ORDER BY c.`display_order` ASC, c.`id` DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':exclude_id', $excludeId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = hydrateCourseRow($r);
    }
    return $rows;
}
