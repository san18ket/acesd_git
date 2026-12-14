<?php
declare(strict_types=1);

/**
 * LMS Content Hierarchy: Course -> Modules -> Lessons -> Protected Resources (Phase 09)
 */

const VALID_LMS_STATUSES      = ['draft', 'published', 'archived'];
const VALID_LESSON_TYPES      = ['text', 'video', 'document', 'resource_only'];
const VALID_RESOURCE_TYPES    = ['pdf', 'document', 'image', 'video', 'archive', 'code', 'external_link'];

function getCourseModuleById(int $moduleId): ?array
{
    if ($moduleId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT * FROM `course_modules` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $moduleId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getCourseLessonById(int $lessonId): ?array
{
    if ($lessonId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT cl.*, cm.`course_id`, cm.`title` AS module_title, cm.`status` AS module_status
        FROM `course_lessons` cl
        INNER JOIN `course_modules` cm ON cm.`id` = cl.`module_id`
        WHERE cl.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $lessonId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getCourseResourceById(int $resourceId): ?array
{
    if ($resourceId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT cr.*, cl.`module_id`, cl.`status` AS lesson_status,
               cm.`course_id`, cm.`status` AS module_status
        FROM `course_resources` cr
        INNER JOIN `course_lessons` cl ON cl.`id` = cr.`lesson_id`
        INNER JOIN `course_modules` cm ON cm.`id` = cl.`module_id`
        WHERE cr.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $resourceId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getCourseOutlineTree(int $courseId, bool $publishedOnly = false): array
{
    if ($courseId <= 0) {
        return [];
    }
    $pdo       = getPdo();
    $modStatus = $publishedOnly ? " AND `status` = 'published'" : '';
    $mStmt     = $pdo->prepare("SELECT * FROM `course_modules` WHERE `course_id` = :cid{$modStatus} ORDER BY `sort_order` ASC, `id` ASC");
    $mStmt->execute([':cid' => $courseId]);
    $modules = $mStmt->fetchAll();
    if (empty($modules)) {
        return [];
    }

    $modIds        = array_map(static fn($m) => (int)$m['id'], $modules);
    $placeholders  = implode(',', array_fill(0, count($modIds), '?'));
    $lessonStatus  = $publishedOnly ? " AND `status` = 'published'" : '';
    $lStmt         = $pdo->prepare("SELECT * FROM `course_lessons` WHERE `module_id` IN ({$placeholders}){$lessonStatus} ORDER BY `sort_order` ASC, `id` ASC");
    $lStmt->execute($modIds);
    $lessons = $lStmt->fetchAll();

    $resourcesByLesson = [];
    if (!empty($lessons)) {
        $lIds    = array_map(static fn($l) => (int)$l['id'], $lessons);
        $lPlace  = implode(',', array_fill(0, count($lIds), '?'));
        $resStat = $publishedOnly ? " AND `status` = 'active'" : '';
        $rStmt   = $pdo->prepare("SELECT * FROM `course_resources` WHERE `lesson_id` IN ({$lPlace}){$resStat} ORDER BY `sort_order` ASC, `id` ASC");
        $rStmt->execute($lIds);
        foreach ($rStmt->fetchAll() as $res) {
            $resourcesByLesson[(int)$res['lesson_id']][] = $res;
        }
    }

    $lessonsByModule = [];
    foreach ($lessons as $l) {
        $l['resources'] = $resourcesByLesson[(int)$l['id']] ?? [];
        $lessonsByModule[(int)$l['module_id']][] = $l;
    }

    foreach ($modules as &$m) {
        $m['lessons'] = $lessonsByModule[(int)$m['id']] ?? [];
    }
    unset($m);

    return $modules;
}

function createCourseModule(int $courseId, array $data, ?int $adminId = null): array
{
    if ($courseId <= 0 || !getCourseById($courseId)) {
        return ['success' => false, 'message' => 'Parent course not found.'];
    }
    $title     = normalizeText($data['title'] ?? '', 255);
    $desc      = trim((string)($data['description'] ?? ''));
    $order     = max(1, (int)($data['sort_order'] ?? 1));
    $rawStatus = (string)($data['status'] ?? 'published');
    $status    = in_array($rawStatus, VALID_LMS_STATUSES, true) ? $rawStatus : 'published';
    if ($title === '') {
        return ['success' => false, 'message' => 'Module title is required.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('INSERT INTO `course_modules` (`course_id`, `title`, `description`, `sort_order`, `status`) VALUES (:cid, :title, :desc, :ord, :st)');
    $stmt->execute([':cid' => $courseId, ':title' => $title, ':desc' => $desc, ':ord' => $order, ':st' => $status]);
    $mid = (int)$pdo->lastInsertId();
    logAdminActivity('lms_module_created', 'course_module', $mid, "Created module '{$title}' on course #{$courseId}.", $adminId);
    return ['success' => true, 'module_id' => $mid, 'message' => 'Module created.'];
}

function updateCourseModule(int $moduleId, array $data, ?int $adminId = null): array
{
    $mod = getCourseModuleById($moduleId);
    if (!$mod) {
        return ['success' => false, 'message' => 'Module not found.'];
    }
    $title  = normalizeText($data['title'] ?? '', 255);
    $desc   = trim((string)($data['description'] ?? ''));
    $order  = max(1, (int)($data['sort_order'] ?? $mod['sort_order']));
    $status = in_array((string)($data['status'] ?? $mod['status']), VALID_LMS_STATUSES, true) ? (string)$data['status'] : (string)$mod['status'];
    if ($title === '') {
        return ['success' => false, 'message' => 'Module title is required.'];
    }

    $pdo = getPdo();
    $pdo->prepare('UPDATE `course_modules` SET `title` = :t, `description` = :d, `sort_order` = :o, `status` = :s WHERE `id` = :id')
        ->execute([':t' => $title, ':d' => $desc, ':o' => $order, ':s' => $status, ':id' => $moduleId]);
    logAdminActivity('lms_module_updated', 'course_module', $moduleId, "Updated module '{$title}' ({$status}).", $adminId);
    return ['success' => true, 'message' => 'Module updated.'];
}

function createCourseLesson(int $moduleId, array $data, ?int $adminId = null): array
{
    $mod = getCourseModuleById($moduleId);
    if (!$mod) {
        return ['success' => false, 'message' => 'Parent module not found.'];
    }
    $title     = normalizeText($data['title'] ?? '', 255);
    $rawType   = (string)($data['content_type'] ?? 'text');
    $type      = in_array($rawType, VALID_LESSON_TYPES, true) ? $rawType : 'text';
    $summary   = trim((string)($data['summary'] ?? ''));
    $body      = trim((string)($data['lesson_body'] ?? ''));
    $duration  = isset($data['duration_minutes']) && $data['duration_minutes'] !== '' ? max(0, (int)$data['duration_minutes']) : null;
    $order     = max(1, (int)($data['sort_order'] ?? 1));
    $required  = !isset($data['is_required']) || (int)$data['is_required'] === 1 ? 1 : 0;
    $rawStatus = (string)($data['status'] ?? 'published');
    $status    = in_array($rawStatus, VALID_LMS_STATUSES, true) ? $rawStatus : 'published';

    if ($title === '') {
        return ['success' => false, 'message' => 'Lesson title is required.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        INSERT INTO `course_lessons`
        (`module_id`, `title`, `content_type`, `summary`, `lesson_body`, `duration_minutes`, `sort_order`, `is_required`, `status`)
        VALUES (:mid, :t, :ct, :sum, :body, :dur, :ord, :req, :st)
    ');
    $stmt->execute([
        ':mid'  => $moduleId,
        ':t'    => $title,
        ':ct'   => $type,
        ':sum'  => $summary,
        ':body' => $body,
        ':dur'  => $duration,
        ':ord'  => $order,
        ':req'  => $required,
        ':st'   => $status,
    ]);
    $lid = (int)$pdo->lastInsertId();
    logAdminActivity('lms_lesson_created', 'course_lesson', $lid, "Created lesson '{$title}' in module #{$moduleId}.", $adminId);
    return ['success' => true, 'lesson_id' => $lid, 'message' => 'Lesson created.'];
}

function updateCourseLesson(int $lessonId, array $data, ?int $adminId = null): array
{
    $lesson = getCourseLessonById($lessonId);
    if (!$lesson) {
        return ['success' => false, 'message' => 'Lesson not found.'];
    }
    $title     = normalizeText($data['title'] ?? '', 255);
    $rawType   = (string)($data['content_type'] ?? $lesson['content_type']);
    $type      = in_array($rawType, VALID_LESSON_TYPES, true) ? $rawType : (string)$lesson['content_type'];
    $summary   = trim((string)($data['summary'] ?? ''));
    $body     = trim((string)($data['lesson_body'] ?? ''));
    $duration = isset($data['duration_minutes']) && $data['duration_minutes'] !== '' ? max(0, (int)$data['duration_minutes']) : null;
    $order    = max(1, (int)($data['sort_order'] ?? $lesson['sort_order']));
    $required = isset($data['is_required']) && (int)$data['is_required'] === 0 ? 0 : 1;
    $status   = in_array((string)($data['status'] ?? $lesson['status']), VALID_LMS_STATUSES, true) ? (string)$data['status'] : (string)$lesson['status'];

    if ($title === '') {
        return ['success' => false, 'message' => 'Lesson title is required.'];
    }

    $pdo = getPdo();
    $pdo->prepare('
        UPDATE `course_lessons`
        SET `title` = :t, `content_type` = :ct, `summary` = :sum, `lesson_body` = :body,
            `duration_minutes` = :dur, `sort_order` = :ord, `is_required` = :req, `status` = :st
        WHERE `id` = :id
    ')->execute([
        ':t'    => $title,
        ':ct'   => $type,
        ':sum'  => $summary,
        ':body' => $body,
        ':dur'  => $duration,
        ':ord'  => $order,
        ':req'  => $required,
        ':st'   => $status,
        ':id'   => $lessonId,
    ]);
    logAdminActivity('lms_lesson_updated', 'course_lesson', $lessonId, "Updated lesson '{$title}' ({$status}).", $adminId);
    return ['success' => true, 'message' => 'Lesson updated.'];
}

function lmsAllowedResourcePolicy(string $resourceType): array
{
    return match ($resourceType) {
        'pdf'      => ['ext' => ['pdf'], 'mime' => ['application/pdf']],
        'document' => ['ext' => ['pdf', 'txt', 'csv', 'doc', 'docx', 'ppt', 'pptx'], 'mime' => ['application/pdf', 'text/plain', 'text/csv', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation']],
        'image'    => ['ext' => ['jpg', 'jpeg', 'png', 'webp'], 'mime' => ['image/jpeg', 'image/png', 'image/webp']],
        'video'    => ['ext' => ['mp4', 'webm'], 'mime' => ['video/mp4', 'video/webm']],
        'archive'  => ['ext' => ['zip'], 'mime' => ['application/zip', 'application/x-zip-compressed']],
        'code'     => ['ext' => ['txt', 'py', 'js', 'json', 'css', 'html', 'sql', 'c', 'cpp', 'java', 'md'], 'mime' => ['text/plain', 'text/x-python', 'application/json', 'text/css', 'text/html', 'application/sql', 'text/x-c', 'text/markdown', 'application/octet-stream']],
        default    => ['ext' => [], 'mime' => []],
    };
}

/**
 * Store private LMS learning resource inside protected non-public storage using opaque filename.
 */
function addCourseLessonResource(int $lessonId, array $data, ?array $uploadedFile = null, ?int $adminId = null): array
{
    $lesson = getCourseLessonById($lessonId);
    if (!$lesson) {
        return ['success' => false, 'message' => 'Parent lesson not found.'];
    }

    $title = normalizeText($data['title'] ?? '', 255);
    $type  = trim((string)($data['resource_type'] ?? 'pdf'));
    $order = max(1, (int)($data['sort_order'] ?? 1));
    if ($title === '' || !in_array($type, VALID_RESOURCE_TYPES, true)) {
        return ['success' => false, 'message' => 'Resource title and valid type are required.'];
    }

    $storedFile = null;
    $origFile   = null;
    $mimeType   = null;
    $fileSize   = null;
    $extUrl     = null;

    if ($type === 'external_link') {
        $url = trim((string)($data['external_url'] ?? ''));
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || empty($parts['scheme']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return ['success' => false, 'message' => 'External resource URL must be a valid http:// or https:// link.'];
        }
        $extUrl = mb_substr($url, 0, 500);
    } else {
        if (!$uploadedFile || empty($uploadedFile['tmp_name']) || ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Please select a valid file to upload.'];
        }
        $size     = (int)($uploadedFile['size'] ?? 0);
        $maxBytes = defined('LMS_RESOURCE_MAX_BYTES') ? (int)LMS_RESOURCE_MAX_BYTES : (50 * 1024 * 1024);
        if ($size <= 0 || $size > $maxBytes) {
            return ['success' => false, 'message' => 'File exceeds maximum permitted resource size (50 MB).'];
        }
        if (!is_uploaded_file($uploadedFile['tmp_name']) && !defined('ACESD_ALLOW_SYNTHETIC_LMS_UPLOAD')) {
            return ['success' => false, 'message' => 'Invalid upload source.'];
        }

        $origName = basename((string)$uploadedFile['name']);
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        // Strictly reject server-executable extensions
        if (in_array($ext, ['php', 'phtml', 'phar', 'pl', 'py_exec', 'sh', 'cgi', 'exe', 'bat', 'cmd', 'htaccess'], true) && $type !== 'code') {
            return ['success' => false, 'message' => 'Executable scripts are not permitted.'];
        }
        $policy = lmsAllowedResourcePolicy($type);
        if (!in_array($ext, $policy['ext'], true)) {
            return ['success' => false, 'message' => 'File extension does not match selected resource type.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = (string)$finfo->file($uploadedFile['tmp_name']);
        if (!in_array($mime, $policy['mime'], true) && !($type === 'code' && str_starts_with($mime, 'text/'))) {
            return ['success' => false, 'message' => 'File MIME inspection rejected this file for safety.'];
        }

        $dir = PRIVATE_RESOURCES_PATH;
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        // Opaque .res storage filename inside non-public directory prevents server-side execution
        $storedFile = bin2hex(random_bytes(16)) . '.res';
        $dest       = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $storedFile;
        $moved      = is_uploaded_file($uploadedFile['tmp_name'])
            ? @move_uploaded_file($uploadedFile['tmp_name'], $dest)
            : @copy($uploadedFile['tmp_name'], $dest);
        if (!$moved) {
            return ['success' => false, 'message' => 'Failed to save private resource file.'];
        }

        $origFile = mb_substr($origName, 0, 255);
        $mimeType = mb_substr($mime, 0, 120);
        $fileSize = $size;
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        INSERT INTO `course_resources`
        (`lesson_id`, `title`, `resource_type`, `stored_filename`, `original_filename`, `mime_type`, `file_size`, `external_url`, `sort_order`, `status`)
        VALUES (:lid, :t, :rt, :sf, :of, :mime, :sz, :url, :ord, "active")
    ');
    $stmt->execute([
        ':lid'  => $lessonId,
        ':t'    => $title,
        ':rt'   => $type,
        ':sf'   => $storedFile,
        ':of'   => $origFile,
        ':mime' => $mimeType,
        ':sz'   => $fileSize,
        ':url'  => $extUrl,
        ':ord'  => $order,
    ]);
    $rid = (int)$pdo->lastInsertId();
    logAdminActivity('lms_resource_added', 'course_resource', $rid, "Added {$type} resource '{$title}' to lesson #{$lessonId}.", $adminId);
    return ['success' => true, 'resource_id' => $rid, 'message' => 'Resource added cleanly.'];
}

function archiveCourseResource(int $resourceId, ?int $adminId = null): array
{
    $res = getCourseResourceById($resourceId);
    if (!$res) {
        return ['success' => false, 'message' => 'Resource not found.'];
    }
    $pdo = getPdo();
    $pdo->prepare('UPDATE `course_resources` SET `status` = "archived" WHERE `id` = :id')->execute([':id' => $resourceId]);
    logAdminActivity('lms_resource_archived', 'course_resource', $resourceId, "Archived resource #{$resourceId} ({$res['title']}).", $adminId);
    return ['success' => true, 'message' => 'Resource archived.'];
}

function resolvePrivateResourceDiskPath(string $storedFilename): ?string
{
    $safe = basename(str_replace('\\', '/', trim($storedFilename)));
    if ($safe === '' || str_contains($safe, '..') || !preg_match('/^[a-f0-9]{32}\.res$/', $safe)) {
        return null;
    }
    $baseReal = realpath(PRIVATE_RESOURCES_PATH);
    if ($baseReal === false) {
        return null;
    }
    $full = realpath($baseReal . DIRECTORY_SEPARATOR . $safe);
    if ($full === false || !str_starts_with($full, $baseReal . DIRECTORY_SEPARATOR) || !is_file($full)) {
        return null;
    }
    return $full;
}

/**
 * Authorized student-side resource authorization + chunked range streaming.
 */
function canStudentAccessResource(array $studentAccount, int $resourceId): array
{
    if (($studentAccount['status'] ?? '') !== 'active') {
        return ['allowed' => false, 'code' => 403, 'message' => 'Student account is not active.'];
    }
    $res = getCourseResourceById($resourceId);
    if (!$res || $res['status'] !== 'active') {
        return ['allowed' => false, 'code' => 404, 'message' => 'Resource not found or unavailable.'];
    }
    if ($res['lesson_status'] !== 'published' || $res['module_status'] !== 'published') {
        return ['allowed' => false, 'code' => 403, 'message' => 'Lesson content is not published.'];
    }
    $courseId = (int)$res['course_id'];
    if (!studentHasCourseAccess($studentAccount, $courseId)) {
        return ['allowed' => false, 'code' => 403, 'message' => 'Enrollment required to access this course resource.'];
    }
    return ['allowed' => true, 'resource' => $res];
}

function streamProtectedLmsResource(int $resourceId, array $studentAccount): never
{
    $auth = canStudentAccessResource($studentAccount, $resourceId);
    if (empty($auth['allowed'])) {
        http_response_code((int)($auth['code'] ?? 403));
        exit(e($auth['message'] ?? 'Forbidden'));
    }

    $res = $auth['resource'];
    if ($res['resource_type'] === 'external_link') {
        header('Location: ' . (string)$res['external_url']);
        exit;
    }

    $diskPath = resolvePrivateResourceDiskPath((string)($res['stored_filename'] ?? ''));
    if ($diskPath === null) {
        http_response_code(404);
        exit('Resource file unavailable.');
    }

    $size = filesize($diskPath);
    $mime = (string)($res['mime_type'] ?: 'application/octet-stream');
    $safeName = preg_replace('/[^A-Za-z0-9.\-_]/', '_', (string)($res['original_filename'] ?: 'resource'));

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $start = 0;
    $end   = $size - 1;
    $isRange = false;

    if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/i', (string)$_SERVER['HTTP_RANGE'], $m)) {
        $isRange = true;
        if ($m[1] !== '') {
            $start = (int)$m[1];
        }
        if ($m[2] !== '') {
            $end = min($end, (int)$m[2]);
        }
        if ($start > $end || $start >= $size) {
            header('HTTP/1.1 416 Range Not Satisfiable');
            header("Content-Range: bytes */{$size}");
            exit;
        }
    }

    $length = ($end - $start) + 1;
    if ($isRange) {
        http_response_code(206);
        header("Content-Range: bytes {$start}-{$end}/{$size}");
    } else {
        http_response_code(200);
    }

    $disp = in_array($res['resource_type'], ['pdf', 'image', 'video'], true) ? 'inline' : 'attachment';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . $disp . '; filename="' . $safeName . '"');
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . $length);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');

    $fp = fopen($diskPath, 'rb');
    if ($fp === false) {
        http_response_code(500);
        exit('Read error');
    }
    fseek($fp, $start);
    $remaining = $length;
    while ($remaining > 0 && !feof($fp)) {
        $chunk = fread($fp, min(65536, $remaining));
        if ($chunk === false) {
            break;
        }
        echo $chunk;
        $remaining -= strlen($chunk);
    }
    fclose($fp);
    exit;
}
