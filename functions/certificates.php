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

/**
 * Generate a cryptographically secure 256-bit opaque verification token (64 lowercase hex chars).
 */
function generateCertificateVerificationToken(): string
{
    return bin2hex(random_bytes(32));
}

/**
 * Strict validation for public certificate verification tokens (64 lowercase hex characters).
 */
function isValidVerificationTokenFormat(string $token): bool
{
    return strlen($token) === 64 && preg_match('/^[a-f0-9]{64}$/', $token) === 1;
}

/**
 * Allocate a unique opaque verification token checking the certificates table to guard against collisions.
 */
function allocateUniqueVerificationToken(PDO $pdo): string
{
    $chk = $pdo->prepare('SELECT `id` FROM `certificates` WHERE `verification_token` = :tok LIMIT 1');
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $candidate = generateCertificateVerificationToken();
        $chk->execute([':tok' => $candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
    }
    throw new RuntimeException('Unable to allocate a unique certificate verification token.');
}

/**
 * Build the official clean token-based verification URL using trusted QR_VERIFICATION_BASE_URL / APP_URL.
 * When $absolute=true, uses qrVerificationFullUrl() so local Wi-Fi IPv4 testing works while APP_URL stays localhost.
 * When $absolute=false, returns a root-relative appUrl() path for safe internal redirects on the current origin.
 */
function buildCertificateVerificationUrl(string $token, bool $absolute = true): string
{
    $tok = strtolower(trim($token));
    if (!isValidVerificationTokenFormat($tok)) {
        return $absolute
            ? (function_exists('qrVerificationFullUrl') ? qrVerificationFullUrl('verify-certificate.php') : appFullUrl('verify-certificate.php'))
            : appUrl('verify-certificate.php');
    }
    $path = 'verify/c/' . $tok;
    if ($absolute) {
        return function_exists('qrVerificationFullUrl') ? qrVerificationFullUrl($path) : appFullUrl($path);
    }
    return appUrl($path);
}

/**
 * Safely retrieve or lazily backfill a certificate's permanent opaque verification token.
 * Never regenerates an existing valid token. Safe under concurrent requests.
 */
function ensureCertificateVerificationToken(PDO $pdo, int $certDbId): string
{
    if ($certDbId <= 0) {
        return '';
    }
    try {
        $sel = $pdo->prepare('SELECT `verification_token` FROM `certificates` WHERE `id` = :id LIMIT 1');
        $sel->execute([':id' => $certDbId]);
        $existing = strtolower(trim((string)($sel->fetchColumn() ?: '')));
        if (isValidVerificationTokenFormat($existing)) {
            return $existing;
        }

        $startedTxn = !$pdo->inTransaction();
        if ($startedTxn) {
            $pdo->beginTransaction();
        }
        try {
            $lock = $pdo->prepare('SELECT `verification_token` FROM `certificates` WHERE `id` = :id LIMIT 1 FOR UPDATE');
            $lock->execute([':id' => $certDbId]);
            $lockedVal = $lock->fetchColumn();
            if ($lockedVal === false) {
                if ($startedTxn && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return '';
            }
            $lockedTok = strtolower(trim((string)$lockedVal));
            if (isValidVerificationTokenFormat($lockedTok)) {
                if ($startedTxn && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return $lockedTok;
            }

            $upd = $pdo->prepare('UPDATE `certificates` SET `verification_token` = :tok WHERE `id` = :id AND (`verification_token` IS NULL OR TRIM(`verification_token`) = "")');
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $candidate = allocateUniqueVerificationToken($pdo);
                try {
                    $upd->execute([':tok' => $candidate, ':id' => $certDbId]);
                    if ($startedTxn && $pdo->inTransaction()) {
                        $pdo->commit();
                    }
                    // Confirm winning value in case of race
                    $sel->execute([':id' => $certDbId]);
                    $finalTok = strtolower(trim((string)($sel->fetchColumn() ?: '')));
                    return isValidVerificationTokenFormat($finalTok) ? $finalTok : $candidate;
                } catch (PDOException $e) {
                    if ((string)$e->getCode() === '23000') {
                        continue;
                    }
                    throw $e;
                }
            }
            if ($startedTxn && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return '';
        } catch (Throwable $e) {
            if ($startedTxn && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (Throwable $e) {
        if (function_exists('logAppError')) {
            logAppError('ensureCertificateVerificationToken failed: ' . $e->getMessage());
        }
        return '';
    }
}

/**
 * Look up a certificate strictly by its opaque verification token for the public digital portal.
 * Returns ONLY approved public credential fields — never private student data, internal IDs, or revocation notes.
 *
 * @return array{state:string,http_code:int,certificate?:array<string,string>}
 */
function findCertificateByVerificationToken(string $rawToken): array
{
    $token = trim($rawToken);
    if ($token === '' || !isValidVerificationTokenFormat($token)) {
        return ['state' => 'malformed', 'http_code' => 400];
    }

    try {
        $pdo = getPdo();
        $stmt = $pdo->prepare('
            SELECT c.`certificate_id`, c.`verification_token`, c.`registration_no`, c.`enrollment_no`,
                   c.`issue_date`, c.`status`, c.`grade`, c.`content_snapshot_json`,
                   COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS student_name,
                   COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name,
                   COALESCE(co.`duration`, "") AS course_duration,
                   sc.`registration_no` AS sc_registration_no,
                   sc.`enrollment_no` AS sc_enrollment_no,
                   COALESCE(ce.`centre_name`, "") AS centre_name,
                   (
                       SELECT GROUP_CONCAT(DISTINCT COALESCE(NULLIF(co2.`title`, ""), co2.`name`) ORDER BY COALESCE(NULLIF(co2.`title`, ""), co2.`name`) SEPARATOR ", ")
                       FROM `certificate_courses` cc2
                       INNER JOIN `courses` co2 ON co2.`id` = cc2.`course_id`
                       WHERE cc2.`certificate_id` = c.`id`
                   ) AS multi_course_name,
                   (
                       SELECT MAX(NULLIF(co3.`duration`, ""))
                       FROM `certificate_courses` cc3
                       INNER JOIN `courses` co3 ON co3.`id` = cc3.`course_id`
                       WHERE cc3.`certificate_id` = c.`id`
                   ) AS multi_course_duration
            FROM `certificates` c
            INNER JOIN `students` s ON s.`id` = c.`student_id`
            LEFT JOIN `courses` co ON co.`id` = c.`course_id`
            LEFT JOIN `student_courses` sc ON sc.`id` = c.`student_course_id`
            LEFT JOIN `certificate_requests` cr ON cr.`id` = c.`certificate_request_id`
            LEFT JOIN `centres` ce ON ce.`id` = COALESCE(c.`shared_centre_id`, cr.`centre_id`, sc.`centre_id`)
            WHERE c.`verification_token` = :tok
            LIMIT 1
        ');
        $stmt->execute([':tok' => $token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return ['state' => 'not_found', 'http_code' => 404];
        }

        $statusRaw = strtolower(trim((string)($row['status'] ?? '')));
        if ($statusRaw === 'revoked') {
            return [
                'state'       => 'revoked',
                'http_code'   => 410,
                'certificate' => [
                    'status' => 'Revoked',
                ],
            ];
        }

        if ($statusRaw !== 'valid') {
            // Unissued, draft, pending, or deleted/archived records never verify as valid
            return ['state' => 'unissued', 'http_code' => 404];
        }

        $company   = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
        $issuerOrg = !empty($company['name']) ? trim((string)$company['name']) : 'ACESD';

        $studentName    = trim((string)($row['student_name'] ?? ''));
        $courseName     = trim((string)($row['course_name'] ?? ''));
        if ($courseName === '') {
            $courseName = trim((string)($row['multi_course_name'] ?? ''));
        }
        $courseDuration = trim((string)($row['course_duration'] ?? ''));
        if ($courseDuration === '') {
            $courseDuration = trim((string)($row['multi_course_duration'] ?? ''));
        }
        $regNo     = trim((string)($row['registration_no'] ?? '')) ?: trim((string)($row['sc_registration_no'] ?? ''));
        $enrNo     = trim((string)($row['enrollment_no'] ?? '')) ?: trim((string)($row['sc_enrollment_no'] ?? ''));
        $grade     = trim((string)($row['grade'] ?? ''));
        $issueDate = trim((string)($row['issue_date'] ?? ''));
        $institute = trim((string)($row['centre_name'] ?? ''));

        // Prioritize immutable issued snapshot so later edits cannot alter historical credentials
        if (!empty($row['content_snapshot_json'])) {
            $snap = json_decode((string)$row['content_snapshot_json'], true);
            if (is_array($snap)) {
                if (!empty($snap['student_name'])) $studentName = trim((string)$snap['student_name']);
                if (!empty($snap['course_name'])) $courseName = trim((string)$snap['course_name']);
                if (!empty($snap['course_duration'])) $courseDuration = trim((string)$snap['course_duration']);
                if (!empty($snap['registration_no'])) $regNo = trim((string)$snap['registration_no']);
                if (!empty($snap['enrollment_no'])) $enrNo = trim((string)$snap['enrollment_no']);
                if (array_key_exists('grade', $snap) && trim((string)$snap['grade']) !== '') $grade = trim((string)$snap['grade']);
                if (!empty($snap['issue_date'])) $issueDate = trim((string)$snap['issue_date']);
                if (!empty($snap['institute_name'])) $institute = trim((string)$snap['institute_name']);
            }
        }

        if ($institute === '') {
            $institute = $issuerOrg;
        }

        return [
            'state'       => 'valid',
            'http_code'   => 200,
            'certificate' => [
                'student_name'    => $studentName,
                'course_name'     => $courseName !== '' ? $courseName : 'Certified Programme',
                'course_duration' => $courseDuration,
                'grade'           => $grade,
                'registration_no' => $regNo,
                'enrollment_no'   => $enrNo,
                'institute_name'  => $institute,
                'issue_date'      => $issueDate,
                'issued_by_org'   => $issuerOrg,
                'status'          => 'Authentic & Valid',
            ],
        ];
    } catch (Throwable $e) {
        if (function_exists('logAppError')) {
            logAppError('Token verification lookup failed: ' . $e->getMessage());
        }
        return ['state' => 'unavailable', 'http_code' => 503];
    }
}

const DEFAULT_ENROLL_NUMBER_PREFIX = 'ACE';
const DEFAULT_REG_NUMBER_PREFIX    = 'ACE';

function sanitizeNumberPrefix(string $raw, string $fallback = 'ACE'): string
{
    $clean = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', trim($raw)));
    if ($clean === '') {
        return $fallback;
    }
    return substr($clean, 0, 12);
}

function isPlaceholderCourseCode(string $code): bool
{
    $clean = strtoupper(trim($code));
    if ($clean === '') {
        return true;
    }
    if (preg_match('/^AC-[A-F0-9]{12}$/', $clean)) {
        return true;
    }
    return !preg_match('/^[A-Z0-9\-]+$/', $clean);
}

function getNumberingSetting(string $key, string $default = '', ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    try {
        $stmt = $pdo->prepare('SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== null && trim((string)$val) !== '') ? trim((string)$val) : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function saveNumberingSetting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare("
        INSERT INTO `app_settings` (`setting_key`, `setting_value`)
        VALUES (:k, :v)
        ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
    ");
    $stmt->execute([':k' => $key, ':v' => $value]);
}

function getGlobalRegPrefix(?PDO $pdo = null): string
{
    return sanitizeNumberPrefix(getNumberingSetting('reg_number_prefix', DEFAULT_REG_NUMBER_PREFIX, $pdo), DEFAULT_REG_NUMBER_PREFIX);
}

function getGlobalEnrollPrefix(?PDO $pdo = null): string
{
    return sanitizeNumberPrefix(getNumberingSetting('enroll_number_prefix', DEFAULT_ENROLL_NUMBER_PREFIX, $pdo), DEFAULT_ENROLL_NUMBER_PREFIX);
}

function formatRegistrationNumber(string $prefix, int $serial): string
{
    return sanitizeNumberPrefix($prefix, DEFAULT_REG_NUMBER_PREFIX) . max(1, $serial);
}

function formatEnrollmentNumber(string $prefix, string $year, string $courseCode, int $serial): string
{
    $p = sanitizeNumberPrefix($prefix, DEFAULT_ENROLL_NUMBER_PREFIX);
    $y = preg_match('/^\d{4}$/', $year) ? $year : date('Y');
    $c = strtoupper((string)preg_replace('/[^A-Z0-9\-]/', '', trim($courseCode)));
    return $p . '/' . $y . '/' . $c . '/' . max(1, $serial);
}

/**
 * Computes the safe highest used registration serial number from ALL tables + stored counter.
 * Ensures deleted, cancelled, revoked, and legacy records' numbers are never reused.
 */
function getRegNumberSafeLastUsed(PDO $pdo, ?string $prefix = null): int
{
    $p     = sanitizeNumberPrefix($prefix ?? getGlobalRegPrefix($pdo), DEFAULT_REG_NUMBER_PREFIX);
    $regex = '^' . $p . '[0-9]+$';
    $pos   = strlen($p) + 1;

    $maxVal = 0;
    try {
        $seqStmt = $pdo->prepare("SELECT COALESCE(`current_value`, 0) FROM `reference_sequences` WHERE `sequence_key` = 'student_reg_no:global' LIMIT 1");
        $seqStmt->execute();
        $maxVal = max($maxVal, (int)($seqStmt->fetchColumn() ?: 0));
    } catch (Throwable $e) {
        // Ignore if table unavailable during bootstrap
    }

    foreach ([
        ['students', 'registration_no'],
        ['student_courses', 'registration_no'],
        ['certificates', 'registration_no'],
        ['certificate_requests', 'generated_registration_no'],
    ] as [$tbl, $col]) {
        try {
            $s = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(`{$col}`, :pos) AS UNSIGNED)), 0) FROM `{$tbl}` WHERE `{$col}` REGEXP :re");
            $s->execute([':pos' => $pos, ':re' => $regex]);
            $maxVal = max($maxVal, (int)$s->fetchColumn());
        } catch (Throwable $e) {
            // Safely continue
        }
    }
    return $maxVal;
}

/**
 * Computes the safe highest used enrollment serial number for a single course using its stable course_id.
 */
function getCourseEnrollSafeLastUsed(PDO $pdo, int $courseId, string $courseCode = ''): int
{
    if ($courseId <= 0) {
        return 0;
    }
    $maxVal = 0;
    $seqKey = 'course_enroll_no:course:' . $courseId;
    try {
        $seqStmt = $pdo->prepare('SELECT COALESCE(`current_value`, 0) FROM `reference_sequences` WHERE `sequence_key` = :k LIMIT 1');
        $seqStmt->execute([':k' => $seqKey]);
        $maxVal = max($maxVal, (int)($seqStmt->fetchColumn() ?: 0));
    } catch (Throwable $e) {
        // Ignore
    }

    // Legacy year/code counter floor if present
    $cleanCode = strtoupper((string)preg_replace('/[^A-Z0-9\-]/', '', trim($courseCode)));
    if ($cleanCode !== '' && !isPlaceholderCourseCode($cleanCode)) {
        try {
            $ls = $pdo->prepare('SELECT COALESCE(MAX(`current_value`), 0) FROM `reference_sequences` WHERE `sequence_key` LIKE :p');
            $ls->execute([':p' => 'course_enroll_no:%:' . $cleanCode]);
            $maxVal = max($maxVal, (int)$ls->fetchColumn());
        } catch (Throwable $e) {
            // Ignore
        }
    }

    try {
        $s1 = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`enrollment_no`, '/', -1) AS UNSIGNED)), 0) FROM `student_courses` WHERE `course_id` = :cid AND `enrollment_no` REGEXP '^[^/]+/[0-9]{4}/[^/]+/[0-9]+$'");
        $s1->execute([':cid' => $courseId]);
        $maxVal = max($maxVal, (int)$s1->fetchColumn());
    } catch (Throwable $e) {
        // Ignore
    }

    try {
        $s2 = $pdo->prepare("
            SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(c.`enrollment_no`, '/', -1) AS UNSIGNED)), 0)
            FROM `certificates` c
            WHERE (c.`course_id` = :cid1 OR EXISTS (
                SELECT 1 FROM `certificate_courses` cc WHERE cc.`certificate_id` = c.`id` AND cc.`course_id` = :cid2
            ))
            AND c.`enrollment_no` REGEXP '^[^/]+/[0-9]{4}/[^/]+/[0-9]+$'
        ");
        $s2->execute([':cid1' => $courseId, ':cid2' => $courseId]);
        $maxVal = max($maxVal, (int)$s2->fetchColumn());
    } catch (Throwable $e) {
        // Ignore
    }

    try {
        $s3 = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`generated_enrollment_no`, '/', -1) AS UNSIGNED)), 0) FROM `certificate_requests` WHERE `course_id` = :cid AND `generated_enrollment_no` REGEXP '^[^/]+/[0-9]{4}/[^/]+/[0-9]+$'");
        $s3->execute([':cid' => $courseId]);
        $maxVal = max($maxVal, (int)$s3->fetchColumn());
    } catch (Throwable $e) {
        // Ignore
    }

    return $maxVal;
}

function getAllCoursesNumberingState(PDO $pdo, ?string $enrollPrefix = null, ?string $year = null): array
{
    $prefix = sanitizeNumberPrefix($enrollPrefix ?? getGlobalEnrollPrefix($pdo), DEFAULT_ENROLL_NUMBER_PREFIX);
    $yr     = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $stmt   = $pdo->query("
        SELECT `id`, `course_code`, COALESCE(NULLIF(`title`, ''), `name`) AS course_name, `status`
        FROM `courses`
        ORDER BY `display_order` ASC, `course_name` ASC
    ");
    $rows = [];
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $co) {
        $cid       = (int)$co['id'];
        $rawCode   = strtoupper(trim((string)($co['course_code'] ?? '')));
        $needsCode = isPlaceholderCourseCode($rawCode);
        $lastUsed  = getCourseEnrollSafeLastUsed($pdo, $cid, $rawCode);
        $nextStart = $lastUsed + 1;
        $rows[] = [
            'id'           => $cid,
            'course_name'  => (string)$co['course_name'],
            'course_code'  => $rawCode,
            'needs_code'   => $needsCode,
            'is_active'    => ((int)($co['status'] ?? 0) === 1),
            'last_used'    => $lastUsed,
            'start_from'   => $nextStart,
            'next_preview' => $needsCode ? '' : formatEnrollmentNumber($prefix, $yr, $rawCode, $nextStart),
        ];
    }
    return $rows;
}

function saveRegistrationNumberSettings(string $rawPrefix, string $rawStartFrom, int $adminId): array
{
    $cleanInput = trim($rawPrefix);
    if ($cleanInput === '' || !preg_match('/^[A-Za-z0-9]{1,12}$/', $cleanInput)) {
        return ['success' => false, 'message' => 'Registration prefix must be 1 to 12 letters or numbers (no spaces or symbols).'];
    }
    $prefix = strtoupper($cleanInput);

    $startTrim = trim($rawStartFrom);
    if ($startTrim === '' || !ctype_digit($startTrim) || (int)$startTrim < 1) {
        return ['success' => false, 'message' => 'Please enter a valid positive starting number.'];
    }
    $startFrom = (int)$startTrim;

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT IGNORE INTO `reference_sequences` (`sequence_key`, `current_value`) VALUES ('student_reg_no:global', 0)")->execute();
        $pdo->prepare("SELECT `current_value` FROM `reference_sequences` WHERE `sequence_key` = 'student_reg_no:global' LIMIT 1 FOR UPDATE")->execute();

        $oldPrefix  = getGlobalRegPrefix($pdo);
        $safeOld    = getRegNumberSafeLastUsed($pdo, $oldPrefix);
        $safeNew    = getRegNumberSafeLastUsed($pdo, $prefix);
        $safeLast   = max($safeOld, $safeNew);
        $minAllowed = $safeLast + 1;

        if ($startFrom < $minAllowed) {
            $pdo->rollBack();
            return [
                'success' => false,
                'message' => "Please enter a higher starting number. Minimum safe starting number is {$minAllowed}.",
            ];
        }

        saveNumberingSetting($pdo, 'reg_number_prefix', $prefix);
        $pdo->prepare("UPDATE `reference_sequences` SET `current_value` = :v WHERE `sequence_key` = 'student_reg_no:global'")
            ->execute([':v' => $startFrom - 1]);

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            $nextPreview = formatRegistrationNumber($prefix, $startFrom);
            logAdminActivity(
                'reg_number_settings_updated',
                'settings',
                0,
                "Updated Registration Number settings: prefix '{$prefix}', next number '{$nextPreview}' (last used {$safeLast}).",
                $adminId > 0 ? $adminId : null
            );
        }
        return [
            'success'      => true,
            'message'      => 'Settings saved successfully. Next registration number will be ' . formatRegistrationNumber($prefix, $startFrom) . '.',
            'prefix'       => $prefix,
            'start_from'   => $startFrom,
            'last_used'    => $startFrom - 1,
            'next_preview' => formatRegistrationNumber($prefix, $startFrom),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('saveRegistrationNumberSettings failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to save registration number settings. Please try again.'];
    }
}

function saveEnrollmentNumberSettings(string $rawPrefix, array $courseStarts, int $adminId): array
{
    $cleanInput = trim($rawPrefix);
    if ($cleanInput === '' || !preg_match('/^[A-Za-z0-9]{1,12}$/', $cleanInput)) {
        return ['success' => false, 'message' => 'Enrollment prefix must be 1 to 12 letters or numbers (no spaces or symbols).'];
    }
    $prefix = strtoupper($cleanInput);

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        saveNumberingSetting($pdo, 'enroll_number_prefix', $prefix);

        $updatedCount = 0;
        $errors       = [];

        foreach ($courseStarts as $cidRaw => $startRaw) {
            $cid = (int)$cidRaw;
            if ($cid <= 0) {
                continue;
            }
            $sTrim = trim((string)$startRaw);
            if ($sTrim === '') {
                continue;
            }
            if (!ctype_digit($sTrim) || (int)$sTrim < 1) {
                $errors[] = 'Please enter a valid positive starting number for each course.';
                continue;
            }
            $startFrom = (int)$sTrim;

            $cStmt = $pdo->prepare("SELECT `id`, `course_code`, COALESCE(NULLIF(`title`, ''), `name`) AS course_name FROM `courses` WHERE `id` = :cid LIMIT 1 FOR UPDATE");
            $cStmt->execute([':cid' => $cid]);
            $co = $cStmt->fetch(PDO::FETCH_ASSOC);
            if (!$co) {
                continue;
            }

            $seqKey = 'course_enroll_no:course:' . $cid;
            $pdo->prepare('INSERT IGNORE INTO `reference_sequences` (`sequence_key`, `current_value`) VALUES (:k, 0)')
                ->execute([':k' => $seqKey]);
            $pdo->prepare('SELECT `current_value` FROM `reference_sequences` WHERE `sequence_key` = :k LIMIT 1 FOR UPDATE')
                ->execute([':k' => $seqKey]);

            $safeLast   = getCourseEnrollSafeLastUsed($pdo, $cid, (string)$co['course_code']);
            $minAllowed = $safeLast + 1;
            if ($startFrom < $minAllowed) {
                $errors[] = "For '{$co['course_name']}', please enter a higher starting number (minimum {$minAllowed}).";
                continue;
            }
            if ($startFrom > $minAllowed) {
                $pdo->prepare('UPDATE `reference_sequences` SET `current_value` = :v WHERE `sequence_key` = :k')
                    ->execute([':v' => $startFrom - 1, ':k' => $seqKey]);
                $updatedCount++;
            }
        }

        if (!empty($errors)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => implode(' ', array_unique($errors))];
        }

        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'enroll_number_settings_updated',
                'settings',
                0,
                "Updated Enrollment Number settings: prefix '{$prefix}', updated {$updatedCount} course starting counter(s).",
                $adminId > 0 ? $adminId : null
            );
        }
        return [
            'success' => true,
            'message' => 'Settings saved successfully.',
            'prefix'  => $prefix,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('saveEnrollmentNumberSettings failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to save enrollment number settings. Please try again.'];
    }
}

/**
 * Allocates ONLY the permanent Student Registration Number (does NOT generate Enrollment Number).
 * Enrollment Numbers are assigned strictly during final confirmed certificate generation.
 */
function allocateStudentRegistrationNumber(PDO $pdo, int $studentId): array
{
    if ($studentId <= 0) {
        return ['success' => false, 'message' => 'Invalid student reference.'];
    }

    $startedTxn = !$pdo->inTransaction();
    if ($startedTxn) {
        $pdo->beginTransaction();
    }
    try {
        $stuStmt = $pdo->prepare("SELECT `id`, `student_id`, `registration_no` FROM `students` WHERE `id` = :sid LIMIT 1 FOR UPDATE");
        $stuStmt->execute([':sid' => $studentId]);
        $student = $stuStmt->fetch(PDO::FETCH_ASSOC);
        if (!$student) {
            if ($startedTxn && $pdo->inTransaction()) $pdo->rollBack();
            return ['success' => false, 'message' => 'Student record not found.'];
        }

        // Reuse any existing permanent registration number (including legacy formats)
        $regNo = trim((string)($student['registration_no'] ?? ''));
        if ($regNo === '') {
            $altRegStmt = $pdo->prepare("SELECT `registration_no` FROM `student_courses` WHERE `student_id` = :sid AND TRIM(COALESCE(`registration_no`, '')) != '' ORDER BY `id` ASC LIMIT 1");
            $altRegStmt->execute([':sid' => $studentId]);
            $regNo = trim((string)($altRegStmt->fetchColumn() ?: ''));
        }
        if ($regNo === '') {
            $altCertReg = $pdo->prepare("SELECT `registration_no` FROM `certificates` WHERE `student_id` = :sid AND TRIM(COALESCE(`registration_no`, '')) != '' ORDER BY `id` ASC LIMIT 1");
            $altCertReg->execute([':sid' => $studentId]);
            $regNo = trim((string)($altCertReg->fetchColumn() ?: ''));
        }
        $regReused = ($regNo !== '');

        if ($regNo === '') {
            $regPrefix = getGlobalRegPrefix($pdo);
            $dupStuReg = $pdo->prepare("SELECT `id` FROM `students` WHERE `registration_no` = :r AND `id` != :sid LIMIT 1");
            $dupScReg  = $pdo->prepare("SELECT `id` FROM `student_courses` WHERE `registration_no` = :r AND `student_id` != :sid LIMIT 1");
            $dupCtReg  = $pdo->prepare("SELECT `id` FROM `certificates` WHERE `registration_no` = :r AND `student_id` != :sid LIMIT 1");
            $dupRqReg  = $pdo->prepare("SELECT `id` FROM `certificate_requests` WHERE `generated_registration_no` = :r AND `student_id` != :sid LIMIT 1");
            do {
                $regSeq = nextAtomicSequence(
                    $pdo,
                    'student_reg_no:global',
                    static fn(PDO $db): int => getRegNumberSafeLastUsed($db, $regPrefix)
                );
                $cand = formatRegistrationNumber($regPrefix, $regSeq);
                $dupStuReg->execute([':r' => $cand, ':sid' => $studentId]);
                $dupScReg->execute([':r' => $cand, ':sid' => $studentId]);
                $dupCtReg->execute([':r' => $cand, ':sid' => $studentId]);
                $dupRqReg->execute([':r' => $cand, ':sid' => $studentId]);
                $collision = (bool)($dupStuReg->fetchColumn() || $dupScReg->fetchColumn() || $dupCtReg->fetchColumn() || $dupRqReg->fetchColumn());
            } while ($collision);
            $regNo = $cand;
        }

        // Persist Registration No. only — NEVER touch enrollment_no or enr_no_unique
        $stuUpdSql = "UPDATE `students` SET `registration_no` = :reg";
        $stuParams = [':reg' => $regNo, ':sid' => $studentId];
        $dupRegUniq = $pdo->prepare("SELECT `id` FROM `students` WHERE (`registration_no` = :r1 OR `reg_no_unique` = :r2) AND `id` != :sid LIMIT 1");
        $dupRegUniq->execute([':r1' => $regNo, ':r2' => $regNo, ':sid' => $studentId]);
        if (!$dupRegUniq->fetchColumn()) {
            $stuUpdSql .= ", `reg_no_unique` = :reg_u";
            $stuParams[':reg_u'] = $regNo;
        }
        $stuUpdSql .= " WHERE `id` = :sid";
        $pdo->prepare($stuUpdSql)->execute($stuParams);

        $pdo->prepare("UPDATE `student_courses` SET `registration_no` = :reg WHERE `student_id` = :sid AND TRIM(COALESCE(`registration_no`, '')) = ''")
            ->execute([':reg' => $regNo, ':sid' => $studentId]);

        if ($startedTxn) {
            $pdo->commit();
        }
        return [
            'success'         => true,
            'registration_no' => $regNo,
            'reg_reused'      => $regReused,
        ];
    } catch (Throwable $e) {
        if ($startedTxn && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('allocateStudentRegistrationNumber failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to generate student registration number automatically.'];
    }
}

/**
 * Atomic, race-safe canonical Student Registration Number (default: ACE300)
 * and independent per-course Enrollment Number generator (default: ACE/2026/PY/300).
 * One permanent registration number per student across multiple courses.
 * Preserves all existing legacy numbers untouched.
 */
function allocateStudentAndEnrollmentNumbers(PDO $pdo, int $studentId, int $courseId, int $studentCourseId = 0): array
{
    if ($studentId <= 0 || $courseId <= 0) {
        return ['success' => false, 'message' => 'Invalid student or course reference.'];
    }

    $startedTxn = !$pdo->inTransaction();
    if ($startedTxn) {
        $pdo->beginTransaction();
    }
    try {
        $stuStmt = $pdo->prepare("SELECT `id`, `student_id`, `registration_no`, `enrollment_no`, COALESCE(NULLIF(`full_name`, ''), `name`) AS full_name FROM `students` WHERE `id` = :sid LIMIT 1 FOR UPDATE");
        $stuStmt->execute([':sid' => $studentId]);
        $student = $stuStmt->fetch(PDO::FETCH_ASSOC);
        if (!$student) {
            if ($startedTxn && $pdo->inTransaction()) $pdo->rollBack();
            return ['success' => false, 'message' => 'Student record not found.'];
        }

        if ($studentCourseId > 0) {
            $scStmt = $pdo->prepare("SELECT * FROM `student_courses` WHERE `id` = :scid AND `student_id` = :sid AND `course_id` = :cid LIMIT 1 FOR UPDATE");
            $scStmt->execute([':scid' => $studentCourseId, ':sid' => $studentId, ':cid' => $courseId]);
        } else {
            $scStmt = $pdo->prepare("SELECT * FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid LIMIT 1 FOR UPDATE");
            $scStmt->execute([':sid' => $studentId, ':cid' => $courseId]);
        }
        $sc = $scStmt->fetch(PDO::FETCH_ASSOC);
        if (!$sc) {
            if ($startedTxn && $pdo->inTransaction()) $pdo->rollBack();
            return ['success' => false, 'message' => 'Student is not enrolled in this course.'];
        }
        $studentCourseId = (int)$sc['id'];

        $coStmt = $pdo->prepare("SELECT `id`, `course_code`, COALESCE(NULLIF(`title`, ''), `name`) AS course_name FROM `courses` WHERE `id` = :cid LIMIT 1");
        $coStmt->execute([':cid' => $courseId]);
        $course = $coStmt->fetch(PDO::FETCH_ASSOC);
        if (!$course) {
            if ($startedTxn && $pdo->inTransaction()) $pdo->rollBack();
            return ['success' => false, 'message' => 'Course record not found.'];
        }

        // 1. Permanent Registration No. (Reuse existing registration number, including legacy formats)
        $regNo = trim((string)($student['registration_no'] ?? ''));
        if ($regNo === '') {
            $altRegStmt = $pdo->prepare("SELECT `registration_no` FROM `student_courses` WHERE `student_id` = :sid AND TRIM(COALESCE(`registration_no`, '')) != '' ORDER BY `id` ASC LIMIT 1");
            $altRegStmt->execute([':sid' => $studentId]);
            $regNo = trim((string)($altRegStmt->fetchColumn() ?: ''));
        }
        if ($regNo === '') {
            $altCertReg = $pdo->prepare("SELECT `registration_no` FROM `certificates` WHERE `student_id` = :sid AND TRIM(COALESCE(`registration_no`, '')) != '' ORDER BY `id` ASC LIMIT 1");
            $altCertReg->execute([':sid' => $studentId]);
            $regNo = trim((string)($altCertReg->fetchColumn() ?: ''));
        }
        $regReused = ($regNo !== '');

        if ($regNo === '') {
            $regPrefix = getGlobalRegPrefix($pdo);
            $dupStuReg = $pdo->prepare("SELECT `id` FROM `students` WHERE `registration_no` = :r AND `id` != :sid LIMIT 1");
            $dupScReg  = $pdo->prepare("SELECT `id` FROM `student_courses` WHERE `registration_no` = :r AND `student_id` != :sid LIMIT 1");
            $dupCtReg  = $pdo->prepare("SELECT `id` FROM `certificates` WHERE `registration_no` = :r AND `student_id` != :sid LIMIT 1");
            $dupRqReg  = $pdo->prepare("SELECT `id` FROM `certificate_requests` WHERE `generated_registration_no` = :r AND `student_id` != :sid LIMIT 1");
            do {
                $regSeq = nextAtomicSequence(
                    $pdo,
                    'student_reg_no:global',
                    static fn(PDO $db): int => getRegNumberSafeLastUsed($db, $regPrefix)
                );
                $cand = formatRegistrationNumber($regPrefix, $regSeq);
                $dupStuReg->execute([':r' => $cand, ':sid' => $studentId]);
                $dupScReg->execute([':r' => $cand, ':sid' => $studentId]);
                $dupCtReg->execute([':r' => $cand, ':sid' => $studentId]);
                $dupRqReg->execute([':r' => $cand, ':sid' => $studentId]);
                $collision = (bool)($dupStuReg->fetchColumn() || $dupScReg->fetchColumn() || $dupCtReg->fetchColumn() || $dupRqReg->fetchColumn());
            } while ($collision);
            $regNo = $cand;
        }

        // 2. Independent Course-Specific Enrollment No.: {PREFIX}/{YEAR}/{COURSE_CODE}/{SERIAL}
        $enrollNo = trim((string)($sc['enrollment_no'] ?? ''));
        $enrollReused = ($enrollNo !== '');

        if ($enrollNo === '') {
            $rawCode   = strtoupper(trim((string)($course['course_code'] ?? '')));
            $cleanCode = (string)preg_replace('/[^A-Z0-9\-]/', '', $rawCode);
            if (isPlaceholderCourseCode($cleanCode)) {
                if ($startedTxn && $pdo->inTransaction()) $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => "Please add a course short code first for '{$course['course_name']}' (e.g., PY, C, CPP, JAVA) before generating numbers.",
                ];
            }

            $enrolledRaw = trim((string)($sc['enrolled_at'] ?? $sc['created_at'] ?? ''));
            $enrTs       = $enrolledRaw !== '' ? strtotime($enrolledRaw) : false;
            $enrYear     = ($enrTs !== false) ? date('Y', $enrTs) : date('Y');
            $enrPrefix   = getGlobalEnrollPrefix($pdo);
            // Stable course_id counter: never resets on year change or course code edit
            $seqKey      = 'course_enroll_no:course:' . $courseId;

            $dupScEnr = $pdo->prepare("SELECT `id` FROM `student_courses` WHERE `enrollment_no` = :e AND `id` != :scid LIMIT 1");
            $dupCtEnr = $pdo->prepare("SELECT `id` FROM `certificates` WHERE `enrollment_no` = :e LIMIT 1");
            $dupRqEnr = $pdo->prepare("SELECT `id` FROM `certificate_requests` WHERE `generated_enrollment_no` = :e AND `student_course_id` != :scid LIMIT 1");

            do {
                $enrSeq = nextAtomicSequence(
                    $pdo,
                    $seqKey,
                    static fn(PDO $db): int => getCourseEnrollSafeLastUsed($db, $courseId, $cleanCode)
                );
                $candEnr = formatEnrollmentNumber($enrPrefix, $enrYear, $cleanCode, $enrSeq);
                $dupScEnr->execute([':e' => $candEnr, ':scid' => $studentCourseId]);
                $dupCtEnr->execute([':e' => $candEnr]);
                $dupRqEnr->execute([':e' => $candEnr, ':scid' => $studentCourseId]);
                $enrCollision = (bool)($dupScEnr->fetchColumn() || $dupCtEnr->fetchColumn() || $dupRqEnr->fetchColumn());
            } while ($enrCollision);
            $enrollNo = $candEnr;
        }

        // Persist safely onto students & student_courses (checking unique guard cols without breaking legacy duplicate rows)
        $stuUpdSql = "UPDATE `students` SET `registration_no` = :reg";
        $stuParams = [':reg' => $regNo, ':sid' => $studentId];
        $dupRegUniq = $pdo->prepare("SELECT `id` FROM `students` WHERE (`registration_no` = :r1 OR `reg_no_unique` = :r2) AND `id` != :sid LIMIT 1");
        $dupRegUniq->execute([':r1' => $regNo, ':r2' => $regNo, ':sid' => $studentId]);
        if (!$dupRegUniq->fetchColumn()) {
            $stuUpdSql .= ", `reg_no_unique` = :reg_u";
            $stuParams[':reg_u'] = $regNo;
        }
        if (trim((string)($student['enrollment_no'] ?? '')) === '') {
            $stuUpdSql .= ", `enrollment_no` = :enr";
            $stuParams[':enr'] = $enrollNo;
        }
        $stuUpdSql .= " WHERE `id` = :sid";
        $pdo->prepare($stuUpdSql)->execute($stuParams);

        $scUpdSql = "UPDATE `student_courses` SET `registration_no` = :reg, `enrollment_no` = :enr";
        $scParams = [':reg' => $regNo, ':enr' => $enrollNo, ':scid' => $studentCourseId];
        $dupEnrUniq = $pdo->prepare("SELECT `id` FROM `student_courses` WHERE (`enrollment_no` = :e1 OR `enr_no_unique` = :e2) AND `id` != :scid LIMIT 1");
        $dupEnrUniq->execute([':e1' => $enrollNo, ':e2' => $enrollNo, ':scid' => $studentCourseId]);
        if (!$dupEnrUniq->fetchColumn()) {
            $scUpdSql .= ", `enr_no_unique` = :enr_u";
            $scParams[':enr_u'] = $enrollNo;
        }
        $scUpdSql .= " WHERE `id` = :scid";
        $pdo->prepare($scUpdSql)->execute($scParams);

        if ($startedTxn) {
            $pdo->commit();
        }
        return [
            'success'             => true,
            'student_course_id'   => $studentCourseId,
            'registration_no'     => $regNo,
            'enrollment_no'       => $enrollNo,
            'registration_reused' => $regReused,
            'enrollment_reused'   => $enrollReused,
        ];
    } catch (Throwable $e) {
        if ($startedTxn && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('allocateStudentAndEnrollmentNumbers failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to generate numbers. Please try again.'];
    }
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
               cert.`certificate_id`, cert.`verification_token`, cert.`issue_date`, cert.`status` AS cert_status, cert.`grade`, cert.`id` AS cert_db_id,
               cert.`registration_no` AS cert_registration_no,
               cert.`enrollment_no` AS cert_enrollment_no
        FROM `student_courses` sc
        INNER JOIN `courses` c ON c.`id` = sc.`course_id`
        LEFT JOIN (
            SELECT c2.`id`, c2.`certificate_id`, c2.`verification_token`, c2.`issue_date`, c2.`status`, c2.`grade`,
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
        $verifyToken   = allocateUniqueVerificationToken($pdo);
        $issueDate     = date('Y-m-d');
        $soleCourseId  = count($courseRows) === 1 ? (int)$courseRows[0]['id'] : null;
        $stmt = $pdo->prepare('INSERT INTO `certificates` (`certificate_id`, `verification_token`, `student_id`, `course_id`, `registration_no`, `enrollment_no`, `issue_date`, `status`, `issued_by`) VALUES (:cid, :vtok, :sid, :course_id, :reg, :enr, :idate, "valid", :issued_by)');
        $stmt->execute([
            ':cid'       => $certificateId,
            ':vtok'      => $verifyToken,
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
        return ['success' => true, 'certificate_id' => $certificateId, 'verification_token' => $verifyToken, 'student_id' => $studentId, 'issue_date' => $issueDate];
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
    ?string $enrollmentNo = null,
    ?int $centreId = null,
    ?int $studentCourseId = null,
    ?int $certificateRequestId = null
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

    $pdo = getPdo();
    $startedTxn = !$pdo->inTransaction();
    if ($startedTxn) {
        $pdo->beginTransaction();
    }
    try {
        $enrollCheck = $pdo->prepare('SELECT `id`, `centre_id`, `registration_no`, `enrollment_no`, `status` FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid LIMIT 1 FOR UPDATE');
        $enrollCheck->execute([':sid' => $studentId, ':cid' => $courseId]);
        $scRow = $enrollCheck->fetch(PDO::FETCH_ASSOC);
        if (!$scRow) {
            if ($startedTxn) $pdo->rollBack();
            return ['success' => false, 'message' => 'Student is not enrolled in this course.'];
        }
        $studentCourseId = $studentCourseId ?: (int)$scRow['id'];
        $centreId        = $centreId ?: (!empty($scRow['centre_id']) ? (int)$scRow['centre_id'] : null);

        $existCheck = $pdo->prepare('
            SELECT c.`id`
            FROM `certificates` c
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            WHERE c.`student_id` = :sid AND COALESCE(cc.`course_id`, c.`course_id`) = :cid AND c.`status` = "valid"
            LIMIT 1
            FOR UPDATE
        ');
        $existCheck->execute([':sid' => $studentId, ':cid' => $courseId]);
        if ($existCheck->fetch()) {
            if ($startedTxn) $pdo->rollBack();
            return ['success' => false, 'message' => 'This course is already certified for this student.'];
        }

        $regVal = mb_substr(trim((string)($registrationNo ?: $scRow['registration_no'] ?: ($student['registration_no'] ?? ''))), 0, 100);
        $enrVal = mb_substr(trim((string)($enrollmentNo ?: $scRow['enrollment_no'] ?: ($student['enrollment_no'] ?? ''))), 0, 100);
        if ($regVal === '' || $enrVal === '') {
            if ($startedTxn) $pdo->rollBack();
            return ['success' => false, 'message' => 'Both Registration No. and Enrollment No. must be generated before issuing a certificate.'];
        }

        $updSC = $pdo->prepare('UPDATE `student_courses` SET `registration_no` = :reg, `enrollment_no` = :enr, `certification_status` = "certified", `status` = CASE WHEN `status` = "active" THEN "certified" WHEN `status` = "completed" THEN "certified" ELSE `status` END WHERE `student_id` = :sid AND `course_id` = :cid');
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

        // Load active PUBLISHED template (never draft!) and freeze immutable snapshots
        $pubTpl      = function_exists('getPublishedCertificateTemplate') ? getPublishedCertificateTemplate($pdo) : ['id' => 0, 'version_number' => 1, 'settings' => []];
        $tplVerId    = !empty($pubTpl['id']) ? (int)$pubTpl['id'] : null;
        $tplVerNo    = (int)($pubTpl['version_number'] ?? 1);
        $tplSettings = is_array($pubTpl['settings'] ?? null) ? $pubTpl['settings'] : [];

        $centreName = 'ACESD';
        if ($centreId !== null && $centreId > 0) {
            $ceStmt = $pdo->prepare('SELECT `centre_name` FROM `centres` WHERE `id` = :cid LIMIT 1');
            $ceStmt->execute([':cid' => $centreId]);
            $cName = trim((string)($ceStmt->fetchColumn() ?: ''));
            if ($cName !== '') {
                $centreName = $cName;
            }
        }

        $verifyToken = allocateUniqueVerificationToken($pdo);
        $verifyUrl   = buildCertificateVerificationUrl($verifyToken, true);
        $contentSnapshot = [
            'certificate_id'   => $certificateId,
            'student_id'       => $studentId,
            'student_code'     => (string)($student['student_id'] ?? ''),
            'student_name'     => (string)($student['full_name'] ?? $student['name'] ?? ''),
            'course_id'        => $courseId,
            'course_name'      => (string)($course['title'] ?? $course['name'] ?? ''),
            'course_code'      => (string)($course['course_code'] ?? ''),
            'course_duration'  => (string)($course['duration'] ?? ''),
            'grade'            => $gradeVal,
            'registration_no'  => $regVal,
            'enrollment_no'    => $enrVal,
            'issue_date'       => $issueDate,
            'place'            => (string)($tplSettings['default_place'] ?? 'Nagpur, Maharashtra'),
            'centre_id'        => $centreId,
            'institute_name'   => $centreName,
            'verification_url' => $verifyUrl,
            'template_version' => $tplVerNo,
        ];

        $contentJson  = json_encode($contentSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $templateJson = json_encode($tplSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt = $pdo->prepare('
            INSERT INTO `certificates`
            (`certificate_id`, `verification_token`, `student_id`, `course_id`, `student_course_id`, `certificate_request_id`,
             `template_version_id`, `template_version_no`, `content_snapshot_json`, `template_snapshot_json`,
             `registration_no`, `enrollment_no`, `issue_date`, `status`, `issued_by`, `grade`)
            VALUES
            (:cert_id, :vtok, :sid, :course_id, :sc_id, :creq_id,
             :tpl_vid, :tpl_vno, :csnap, :tsnap,
             :reg, :enr, :idate, "valid", :issued_by, :grade)
        ');
        $certDbId = 0;
        for ($tokAttempt = 0; $tokAttempt < 5; $tokAttempt++) {
            try {
                $stmt->execute([
                    ':cert_id'   => $certificateId,
                    ':vtok'      => $verifyToken,
                    ':sid'       => $studentId,
                    ':course_id' => $courseId,
                    ':sc_id'     => $studentCourseId,
                    ':creq_id'   => $certificateRequestId,
                    ':tpl_vid'   => $tplVerId,
                    ':tpl_vno'   => $tplVerNo,
                    ':csnap'     => $contentJson,
                    ':tsnap'     => $templateJson,
                    ':reg'       => $regVal,
                    ':enr'       => $enrVal,
                    ':idate'     => $issueDate,
                    ':issued_by' => $issuedBy,
                    ':grade'     => $gradeVal !== '' ? $gradeVal : null,
                ]);
                $certDbId = (int)$pdo->lastInsertId();
                break;
            } catch (PDOException $e) {
                if ((string)$e->getCode() === '23000' && str_contains($e->getMessage(), 'verification_token') && $tokAttempt < 4) {
                    $verifyToken = allocateUniqueVerificationToken($pdo);
                    $contentSnapshot['verification_url'] = buildCertificateVerificationUrl($verifyToken, true);
                    $contentJson = json_encode($contentSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    continue;
                }
                throw $e;
            }
        }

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
            'success'            => true,
            'cert_db_id'         => $certDbId,
            'certificate_id'     => $certificateId,
            'verification_token' => $verifyToken,
            'verification_url'   => buildCertificateVerificationUrl($verifyToken, true),
            'student_id'         => $studentId,
            'course_id'          => $courseId,
            'course_name'        => $course['title'],
            'issue_date'         => $issueDate,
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
        
        // Log admin activity before commit (part of transaction)
        if (function_exists('logAdminActivity')) {
            logAdminActivity('certificate_delivered', 'certificate', $certDbId, "Marked physical certificate {$row['certificate_id']} as Delivered.", $adminId > 0 ? $adminId : null);
        }
        
        $pdo->commit();
        
        // Create notification AFTER commit - if it fails, delivery status is still updated
        if (function_exists('createNotification')) {
            try {
                // Authoritative institute & student lookup without redundant certificates.centre_id column
                $certInfo = $pdo->prepare('
                    SELECT c.`id` AS cert_db_id, COALESCE(cr.`centre_id`, sc.`centre_id`) AS centre_id,
                           c.`student_id`, cr.`request_no`, s.`student_id` AS student_code, s.`full_name`, s.`name`
                    FROM `certificates` c
                    LEFT JOIN `certificate_requests` cr ON (cr.`certificate_id` = c.`id` OR cr.`id` = c.`certificate_request_id`)
                    LEFT JOIN `student_courses` sc ON (sc.`id` = c.`student_course_id` OR (sc.`student_id` = c.`student_id` AND sc.`course_id` = c.`course_id`))
                    LEFT JOIN `students` s ON s.`id` = c.`student_id`
                    WHERE c.`id` = :id
                    LIMIT 1
                ');
                $certInfo->execute([':id' => $certDbId]);
                $cinfo = $certInfo->fetch();
                if ($cinfo && !empty($cinfo['centre_id'])) {
                    $studentName = $cinfo['full_name'] ?: $cinfo['name'];
                    createNotification(
                        'institute',
                        (int)$cinfo['centre_id'],
                        'certificate_delivered',
                        'Certificate Delivered',
                        "Physical certificate {$row['certificate_id']} for {$studentName} (Student: {$cinfo['student_code']}) has been marked as delivered.",
                        instituteUrl('certificates/requests.php?status=issued&search=' . urlencode((string)($cinfo['request_no'] ?? $row['certificate_id']))),
                        'certificate',
                        (int)$cinfo['cert_db_id']
                    );
                }
            } catch (Throwable $e) {
                // Notification failure should not affect delivery status
                logAppError('Certificate delivery notification failed: ' . $e->getMessage());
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

/**
 * Explicitly confirm admin visual preview review before sharing digitally with institute.
 */
function confirmCertificatePreviewReview(int $certDbId, int $adminId, string $notes = ''): array
{
    if ($certDbId <= 0 || $adminId <= 0) {
        return ['success' => false, 'message' => 'Invalid certificate or administrator reference.'];
    }
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT c.`id`, c.`certificate_id`, c.`status`, c.`preview_reviewed`,
                   COALESCE(cr.`centre_id`, sc.`centre_id`) AS owner_centre_id
            FROM `certificates` c
            LEFT JOIN `certificate_requests` cr ON (cr.`certificate_id` = c.`id` OR cr.`id` = c.`certificate_request_id`)
            LEFT JOIN `student_courses` sc ON (sc.`id` = c.`student_course_id` OR (sc.`student_id` = c.`student_id` AND sc.`course_id` = c.`course_id`))
            WHERE c.`id` = :id
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':id' => $certDbId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Certificate not found.'];
        }
        if (strtolower((string)$row['status']) !== 'valid') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only valid certificates can be confirmed for sharing.'];
        }
        if ((int)($row['preview_reviewed'] ?? 0) !== 1) {
            $pdo->prepare("UPDATE `certificates` SET `preview_reviewed` = 1, `preview_reviewed_at` = NOW(), `preview_reviewed_by` = :aid WHERE `id` = :id")
                ->execute([':aid' => $adminId, ':id' => $certDbId]);
            $pdo->prepare("INSERT INTO `certificate_sharing_logs` (`certificate_id`, `centre_id`, `action`, `acted_by`, `notes`) VALUES (:cid, :ceid, 'preview_reviewed', :aid, :notes)")
                ->execute([
                    ':cid'   => $certDbId,
                    ':ceid'  => !empty($row['owner_centre_id']) ? (int)$row['owner_centre_id'] : null,
                    ':aid'   => $adminId,
                    ':notes' => $notes !== '' ? mb_substr($notes, 0, 500) : 'Main admin confirmed visual preview review.',
                ]);
        }
        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('certificate_preview_reviewed', 'certificate', $certDbId, "Confirmed preview review for certificate {$row['certificate_id']}.", $adminId);
        }
        return ['success' => true, 'message' => 'Certificate preview review confirmed. Ready to send to institute.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logAppError('confirmCertificatePreviewReview failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to confirm preview review.'];
    }
}

/**
 * Share an official certificate digitally with its owning institute (idempotent).
 * When $confirmPreviewOnShare is true (from explicit admin confirmation modal),
 * confirms preview review alongside sharing and records both actions in the audit log.
 */
function shareCertificateWithInstitute(int $certDbId, int $adminId, string $notes = '', bool $confirmPreviewOnShare = false): array
{
    if ($certDbId <= 0 || $adminId <= 0) {
        return ['success' => false, 'message' => 'Invalid certificate or administrator reference.'];
    }
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT c.*,
                   COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS student_name,
                   COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name,
                   COALESCE(cr.`centre_id`, sc.`centre_id`) AS owner_centre_id,
                   ce.`centre_name`, ce.`centre_code`, ce.`centre_type`, ce.`auth_status`, ce.`status` AS centre_active_flag
            FROM `certificates` c
            INNER JOIN `students` s ON s.`id` = c.`student_id`
            LEFT JOIN `courses` co ON co.`id` = c.`course_id`
            LEFT JOIN `certificate_requests` cr ON (cr.`certificate_id` = c.`id` OR cr.`id` = c.`certificate_request_id`)
            LEFT JOIN `student_courses` sc ON (sc.`id` = c.`student_course_id` OR (sc.`student_id` = c.`student_id` AND sc.`course_id` = c.`course_id`))
            LEFT JOIN `centres` ce ON ce.`id` = COALESCE(cr.`centre_id`, sc.`centre_id`)
            WHERE c.`id` = :id
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':id' => $certDbId]);
        $cert = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cert) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Certificate record not found.'];
        }
        if (strtolower((string)$cert['status']) !== 'valid') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Revoked certificates cannot be shared with an institute.'];
        }
        $centreId = (int)($cert['owner_centre_id'] ?? 0);
        if ($centreId <= 0 || empty($cert['centre_name']) || ($cert['centre_type'] ?? '') !== 'authorised_centre') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'This certificate belongs to a direct/self-registered student without an authorized training institute.'];
        }
        if ((int)($cert['preview_reviewed'] ?? 0) !== 1) {
            if (!$confirmPreviewOnShare) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Please preview and click "Confirm Preview Review" before sending this certificate to the institute.'];
            }
            $pdo->prepare("UPDATE `certificates` SET `preview_reviewed` = 1, `preview_reviewed_at` = NOW(), `preview_reviewed_by` = :aid WHERE `id` = :id")
                ->execute([':aid' => $adminId, ':id' => $certDbId]);
            $pdo->prepare("INSERT INTO `certificate_sharing_logs` (`certificate_id`, `centre_id`, `action`, `acted_by`, `notes`) VALUES (:cid, :ceid, 'preview_reviewed', :aid, :notes)")
                ->execute([
                    ':cid'   => $certDbId,
                    ':ceid'  => $centreId,
                    ':aid'   => $adminId,
                    ':notes' => 'Preview confirmed while sending digital certificate to institute.',
                ]);
        }

        // Idempotent guard: already shared with this institute
        if ((int)($cert['shared_with_institute'] ?? 0) === 1 && (int)($cert['shared_centre_id'] ?? 0) === $centreId) {
            $pdo->commit();
            return [
                'success'        => true,
                'already_shared' => true,
                'message'        => "Certificate {$cert['certificate_id']} is already shared with {$cert['centre_name']}.",
                'centre_id'      => $centreId,
                'centre_name'    => $cert['centre_name'],
            ];
        }

        $pdo->prepare("
            UPDATE `certificates`
            SET `shared_with_institute` = 1,
                `shared_centre_id` = :cid,
                `shared_at` = NOW(),
                `shared_by` = :aid
            WHERE `id` = :id
        ")->execute([':cid' => $centreId, ':aid' => $adminId, ':id' => $certDbId]);

        $pdo->prepare("INSERT INTO `certificate_sharing_logs` (`certificate_id`, `centre_id`, `action`, `acted_by`, `notes`) VALUES (:cid, :ceid, 'shared', :aid, :notes)")
            ->execute([
                ':cid'   => $certDbId,
                ':ceid'  => $centreId,
                ':aid'   => $adminId,
                ':notes' => $notes !== '' ? mb_substr($notes, 0, 500) : "Shared digitally with {$cert['centre_name']}.",
            ]);

        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'certificate_shared_institute',
                'certificate',
                $certDbId,
                "Shared certificate {$cert['certificate_id']} digitally with institute {$cert['centre_name']} ({$cert['centre_code']}).",
                $adminId
            );
        }
        if (function_exists('createNotification')) {
            $certCode = (string)$cert['certificate_id'];
            $stuName  = (string)$cert['student_name'];
            $cName    = (string)($cert['course_name'] ?? 'Course');
            createNotification(
                'institute',
                $centreId,
                'certificate_shared',
                'Digital Certificate Received',
                "Official certificate {$certCode} for {$stuName} ({$cName}) has been shared by ACESD and is ready to preview & print.",
                instituteUrl('certificates/view.php?id=' . urlencode($certCode)),
                'certificate',
                $certDbId
            );
        }

        return [
            'success'        => true,
            'already_shared' => false,
            'message'        => "Certificate {$cert['certificate_id']} shared successfully with {$cert['centre_name']}.",
            'centre_id'      => $centreId,
            'centre_name'    => $cert['centre_name'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logAppError('shareCertificateWithInstitute failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to share certificate with institute.'];
    }
}

function getCertificateSharingHistory(int $certDbId): array
{
    if ($certDbId <= 0) {
        return [];
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare("
        SELECT l.*, ce.`centre_name`, ce.`centre_code`, u.`name` AS admin_name
        FROM `certificate_sharing_logs` l
        LEFT JOIN `centres` ce ON ce.`id` = l.`centre_id`
        LEFT JOIN `users` u ON u.`id` = l.`acted_by`
        WHERE l.`certificate_id` = :cid
        ORDER BY l.`id` DESC
    ");
    $stmt->execute([':cid' => $certDbId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function revokeCertificateByCode(string $certificateCode, int $adminId = 0, string $reason = ''): bool
{
    $certCode = trim($certificateCode);
    if ($certCode === '') {
        return false;
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare('
            SELECT c.`id`, c.`student_id`, c.`course_id`, c.`shared_with_institute`, c.`shared_centre_id`,
                   COALESCE(c.`shared_centre_id`, cr.`centre_id`, sc.`centre_id`) AS resolved_centre_id
            FROM `certificates` c
            LEFT JOIN `certificate_requests` cr ON (cr.`certificate_id` = c.`id` OR cr.`id` = c.`certificate_request_id`)
            LEFT JOIN `student_courses` sc ON (sc.`id` = c.`student_course_id` OR (sc.`student_id` = c.`student_id` AND sc.`course_id` = c.`course_id`))
            WHERE c.`certificate_id` = :cid
            LIMIT 1
            FOR UPDATE
        ');
        $find->execute([':cid' => $certCode]);
        $certData = $find->fetch(PDO::FETCH_ASSOC);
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

        $cleanReason = trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : 'Revoked by administration';
        $upd = $pdo->prepare('UPDATE `certificates` SET `status` = "revoked", `revoked_at` = NOW(), `revoked_by` = :aid, `revocation_reason` = :reason WHERE `certificate_id` = :cid');
        $upd->execute([
            ':aid'    => $adminId > 0 ? $adminId : null,
            ':reason' => $cleanReason,
            ':cid'    => $certCode,
        ]);

        $shareCentre = (int)($certData['resolved_centre_id'] ?? $certData['shared_centre_id'] ?? 0);
        $pdo->prepare("INSERT INTO `certificate_sharing_logs` (`certificate_id`, `centre_id`, `action`, `acted_by`, `notes`) VALUES (:cid, :ceid, 'revoked', :aid, :notes)")
            ->execute([
                ':cid'   => (int)$certData['id'],
                ':ceid'  => $shareCentre > 0 ? $shareCentre : null,
                ':aid'   => $adminId > 0 ? $adminId : null,
                ':notes' => $cleanReason,
            ]);

        recalculateStudentStatus((int)$certData['student_id']);
        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'certificate_revoked',
                'certificate',
                (int)$certData['id'],
                'Revoked certificate ' . $certCode . ($reason !== '' ? " ({$cleanReason})" : ''),
                $adminId > 0 ? $adminId : null
            );
        }
        if ((int)($certData['shared_with_institute'] ?? 0) === 1 && $shareCentre > 0 && function_exists('createNotification')) {
            createNotification(
                'institute',
                $shareCentre,
                'certificate_revoked',
                'Shared Certificate Revoked',
                "Official certificate {$certCode} has been revoked by ACESD administration and is no longer valid for printing or verification.",
                instituteUrl('students/completed.php?search=' . urlencode($certCode)),
                'certificate',
                (int)$certData['id']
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

    // Preserve immutable snapshot identity for public verification & official display when present
    if (!empty($row['content_snapshot_json'])) {
        $snap = json_decode((string)$row['content_snapshot_json'], true);
        if (is_array($snap)) {
            if (!empty($snap['student_name'])) $row['full_name'] = (string)$snap['student_name'];
            if (!empty($snap['course_name'])) $row['course_name'] = (string)$snap['course_name'];
            if (!empty($snap['registration_no'])) $row['registration_no'] = (string)$snap['registration_no'];
            if (!empty($snap['enrollment_no'])) $row['enrollment_no'] = (string)$snap['enrollment_no'];
            if (array_key_exists('grade', $snap) && $snap['grade'] !== '') $row['grade'] = (string)$snap['grade'];
            if (!empty($snap['issue_date'])) $row['issue_date'] = (string)$snap['issue_date'];
        }
    }
    return $row;
}

function verifyCertificateCode(string $certificateCode): array
{
    $row = findCertificateByCode($certificateCode);
    if (!$row) {
        return ['valid' => false, 'message' => 'Certificate Not Found'];
    }
    if (strtolower((string)$row['status']) === 'revoked') {
        $tok = ensureCertificateVerificationToken(getPdo(), (int)$row['id']);
        return [
            'valid'              => false,
            'message'            => 'Certificate Revoked',
            'certificate_id'     => $row['certificate_id'],
            'verification_token' => $tok,
            'student_name'       => $row['full_name'],
            'status'             => $row['status'],
        ];
    }
    $tok = ensureCertificateVerificationToken(getPdo(), (int)$row['id']);
    return [
        'valid'              => true,
        'message'            => 'Certificate Verified',
        'certificate_id'     => $row['certificate_id'],
        'verification_token' => $tok,
        'verification_url'   => $tok !== '' ? buildCertificateVerificationUrl($tok, false) : '',
        'student_name'       => $row['full_name'],
        'student_id'         => $row['student_code'] ?? '',
        'student_code'       => $row['student_code'] ?? '',
        'registration_no'    => $row['registration_no'] ?? '',
        'enrollment_no'      => $row['enrollment_no'] ?? '',
        'course_name'        => $row['course_name'] ?? '',
        'courses'            => $row['courses'],
        'grade'              => $row['grade'] ?? '',
        'issue_date'         => $row['issue_date'],
        'status'             => $row['status'],
        'delivery_status'    => $row['delivery_status'] ?? 'issued',
        'delivered_at'       => $row['delivered_at'] ?? null,
    ];
}

/**
 * Strict course-wise public certificate verification by Enrollment Number.
 * Matches exact course enrollment and its issued official certificate without exposing private student data.
 *
 * @return array<string, mixed>
 */
function verifyCertificateByEnrollmentNo(string $enrollmentNo): array
{
    $normalized = trim($enrollmentNo);
    if ($normalized === '') {
        return ['valid' => false, 'status' => 'missing', 'message' => 'Missing enrollment number.'];
    }
    if (mb_strlen($normalized) > 100 || !preg_match('/^[A-Za-z0-9\/\-\s._]+$/', $normalized)) {
        return ['valid' => false, 'status' => 'malformed', 'message' => 'Invalid enrollment number format. Use letters, numbers, hyphens, or slashes only.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT c.`id`, c.`certificate_id`, c.`verification_token`, c.`student_id`, c.`course_id`, c.`student_course_id`,
               c.`registration_no`, c.`enrollment_no`, c.`issue_date`, c.`status`, c.`grade`,
               c.`delivery_status`, c.`delivered_at`, c.`content_snapshot_json`,
               COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name,
               s.`student_id` AS student_code,
               s.`registration_no` AS stu_reg_no,
               COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name,
               sc.`registration_no` AS sc_reg_no,
               sc.`enrollment_no` AS sc_enr_no
        FROM `certificates` c
        INNER JOIN `students` s ON s.`id` = c.`student_id`
        LEFT JOIN `courses` co ON co.`id` = c.`course_id`
        LEFT JOIN `student_courses` sc ON sc.`id` = c.`student_course_id`
        WHERE UPPER(TRIM(COALESCE(c.`enrollment_no`, ""))) = UPPER(:e1)
           OR UPPER(TRIM(COALESCE(sc.`enrollment_no`, ""))) = UPPER(:e2)
        ORDER BY c.`id` DESC
    ');
    $stmt->execute([':e1' => $normalized, ':e2' => $normalized]);
    $rawMatches = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Hydrate each match with snapshot & course fallback
    $matches = [];
    $seenIds = [];
    foreach ($rawMatches as $row) {
        $cidInt = (int)$row['id'];
        if (isset($seenIds[$cidInt])) {
            continue;
        }
        $seenIds[$cidInt] = true;

        $courseName = trim((string)($row['course_name'] ?? ''));
        if ($courseName === '') {
            $ccStmt = $pdo->prepare('
                SELECT COALESCE(NULLIF(co.`title`, ""), co.`name`) AS title
                FROM `certificate_courses` cc
                INNER JOIN `courses` co ON co.`id` = cc.`course_id`
                WHERE cc.`certificate_id` = :id
                ORDER BY title ASC
            ');
            $ccStmt->execute([':id' => $cidInt]);
            $titles = array_values(array_filter(array_map('trim', $ccStmt->fetchAll(PDO::FETCH_COLUMN))));
            $courseName = implode(', ', $titles);
        }

        $regNo = trim((string)($row['registration_no'] ?? ''));
        if ($regNo === '') {
            $regNo = trim((string)($row['sc_reg_no'] ?? '')) ?: trim((string)($row['stu_reg_no'] ?? ''));
        }
        $enrNo = trim((string)($row['enrollment_no'] ?? ''));
        if ($enrNo === '') {
            $enrNo = trim((string)($row['sc_enr_no'] ?? ''));
        }
        $stuName = (string)($row['full_name'] ?? '');
        $grade   = (string)($row['grade'] ?? '');
        $issDate = (string)($row['issue_date'] ?? '');

        if (!empty($row['content_snapshot_json'])) {
            $snap = json_decode((string)$row['content_snapshot_json'], true);
            if (is_array($snap)) {
                if (!empty($snap['student_name'])) $stuName = (string)$snap['student_name'];
                if (!empty($snap['course_name'])) $courseName = (string)$snap['course_name'];
                if (!empty($snap['registration_no'])) $regNo = (string)$snap['registration_no'];
                if (!empty($snap['enrollment_no'])) $enrNo = (string)$snap['enrollment_no'];
                if (array_key_exists('grade', $snap) && $snap['grade'] !== '') $grade = (string)$snap['grade'];
                if (!empty($snap['issue_date'])) $issDate = (string)$snap['issue_date'];
            }
        }

        $matches[] = [
            'id'                 => $cidInt,
            'certificate_id'     => (string)$row['certificate_id'],
            'verification_token' => (string)($row['verification_token'] ?? ''),
            'student_id'         => (int)$row['student_id'],
            'course_id'       => (int)($row['course_id'] ?? 0),
            'student_name'    => $stuName,
            'student_code'    => (string)($row['student_code'] ?? ''),
            'registration_no' => $regNo,
            'enrollment_no'   => $enrNo,
            'course_name'     => $courseName !== '' ? $courseName : 'Certified Programme',
            'grade'           => $grade,
            'issue_date'      => $issDate,
            'status_raw'      => strtolower((string)($row['status'] ?? 'valid')),
            'delivery_status' => (string)($row['delivery_status'] ?? 'issued'),
            'delivered_at'    => $row['delivered_at'] ?? null,
        ];
    }

    if (!empty($matches)) {
        $validMatches   = array_values(array_filter($matches, static fn(array $m): bool => $m['status_raw'] === 'valid'));
        $revokedMatches = array_values(array_filter($matches, static fn(array $m): bool => $m['status_raw'] === 'revoked'));

        // Ambiguous legacy duplicate enrollment number check (multiple distinct valid certs or different student/course certs)
        $distinctSubjects = [];
        foreach ($matches as $m) {
            $distinctSubjects[$m['student_id'] . ':' . $m['course_id']] = true;
        }
        if (count($validMatches) > 1 || (count($matches) > 1 && count($distinctSubjects) > 1)) {
            return [
                'valid'         => false,
                'status'        => 'ambiguous',
                'message'       => 'Multiple legacy certificate records share this enrollment number. Please verify using the exact Certificate ID printed on your certificate.',
                'enrollment_no' => $normalized,
            ];
        }

        if (count($validMatches) === 1) {
            $m = $validMatches[0];
            $tok = isValidVerificationTokenFormat($m['verification_token'])
                ? $m['verification_token']
                : ensureCertificateVerificationToken($pdo, (int)$m['id']);
            return [
                'valid'              => true,
                'status'             => 'valid',
                'message'            => 'Certificate Verified',
                'certificate_id'     => $m['certificate_id'],
                'verification_token' => $tok,
                'verification_url'   => $tok !== '' ? buildCertificateVerificationUrl($tok, false) : '',
                'student_name'       => $m['student_name'],
                'student_id'         => $m['student_code'],
                'student_code'       => $m['student_code'],
                'registration_no'    => $m['registration_no'],
                'enrollment_no'      => $m['enrollment_no'],
                'course_name'        => $m['course_name'],
                'grade'              => $m['grade'],
                'issue_date'         => $m['issue_date'],
                'cert_status'        => 'valid',
                'delivery_status'    => $m['delivery_status'],
                'delivered_at'       => $m['delivered_at'],
            ];
        }

        if (!empty($revokedMatches)) {
            $m = $revokedMatches[0];
            $tok = isValidVerificationTokenFormat($m['verification_token'])
                ? $m['verification_token']
                : ensureCertificateVerificationToken($pdo, (int)$m['id']);
            return [
                'valid'              => false,
                'status'             => 'revoked',
                'message'            => 'Certificate Revoked',
                'certificate_id'     => $m['certificate_id'],
                'verification_token' => $tok,
                'student_name'       => $m['student_name'],
                'student_code'       => $m['student_code'],
                'registration_no'    => $m['registration_no'],
                'enrollment_no'      => $m['enrollment_no'],
                'course_name'        => $m['course_name'],
                'issue_date'         => $m['issue_date'],
                'cert_status'        => 'revoked',
            ];
        }
    }

    // No matching official certificate row exists — check if an uncertified enrollment exists
    $enrStmt = $pdo->prepare('
        SELECT sc.`id`
        FROM `student_courses` sc
        WHERE UPPER(TRIM(COALESCE(sc.`enrollment_no`, ""))) = UPPER(:e1)
        LIMIT 2
    ');
    $enrStmt->execute([':e1' => $normalized]);
    $scMatches = $enrStmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($scMatches)) {
        $stuStmt = $pdo->prepare('SELECT `id` FROM `students` WHERE UPPER(TRIM(COALESCE(`enrollment_no`, ""))) = UPPER(:e1) LIMIT 2');
        $stuStmt->execute([':e1' => $normalized]);
        $scMatches = $stuStmt->fetchAll(PDO::FETCH_COLUMN);
    }

    if (!empty($scMatches)) {
        return [
            'valid'         => false,
            'status'        => 'not_issued',
            'message'       => 'An enrollment record exists for this enrollment number, but an official certificate has not been issued yet.',
            'enrollment_no' => $normalized,
        ];
    }

    return [
        'valid'         => false,
        'status'        => 'not_found',
        'message'       => 'No matching issued certificate was found for this enrollment number.',
        'enrollment_no' => $normalized,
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
        SELECT c.*,
               COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS full_name, s.`student_id` AS student_code, s.`email`, s.`mobile`,
               COALESCE(cr.`centre_id`, MAX(sc.`centre_id`)) AS resolved_centre_id,
               ce.`centre_name`, ce.`centre_code`,
               cr.`request_no` AS request_no, cr.`payment_status` AS req_payment_status, cr.`fee_waived`, cr.`certification_fee`,
               iu.`name` AS issued_by_name,
               ru.`name` AS reviewed_by_name,
               su.`name` AS shared_by_name,
               COALESCE(NULLIF(c.`registration_no`, ''), MAX(NULLIF(sc.`registration_no`, '')), s.`registration_no`) AS registration_no,
               COALESCE(NULLIF(c.`enrollment_no`, ''), MAX(NULLIF(sc.`enrollment_no`, '')), s.`enrollment_no`) AS enrollment_no,
               COALESCE(GROUP_CONCAT(DISTINCT COALESCE(NULLIF(co.`title`, ''), co.`name`) ORDER BY COALESCE(NULLIF(co.`title`, ''), co.`name`) SEPARATOR ', '), '') AS course_name,
               MAX(co.`course_code`) AS course_code
        FROM `certificates` c
        INNER JOIN `students` s ON s.`id` = c.`student_id`
        LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
        LEFT JOIN `courses` co ON co.`id` = COALESCE(cc.`course_id`, c.`course_id`)
        LEFT JOIN `student_courses` sc ON (sc.`id` = c.`student_course_id` OR (sc.`student_id` = c.`student_id` AND sc.`course_id` = COALESCE(cc.`course_id`, c.`course_id`)))
        LEFT JOIN `certificate_requests` cr ON (cr.`id` = c.`certificate_request_id` OR cr.`certificate_id` = c.`id`)
        LEFT JOIN `centres` ce ON ce.`id` = COALESCE(cr.`centre_id`, sc.`centre_id`)
        LEFT JOIN `users` iu ON iu.`id` = c.`issued_by`
        LEFT JOIN `users` ru ON ru.`id` = c.`preview_reviewed_by`
        LEFT JOIN `users` su ON su.`id` = c.`shared_by`
        WHERE {$where}
        GROUP BY c.`id`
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
    $limit  = in_array($limit, [10, 15, 20, 25, 50, 100], true) ? $limit : 25;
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
            ORDER BY (SELECT MAX(cx.`id`) FROM `certificates` cx WHERE cx.`student_id` = s.`id`) DESC, s.`id` DESC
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
            SELECT c.`id`, c.`student_id`, c.`certificate_id`, c.`verification_token`, c.`issue_date`, c.`status`, COALESCE(c.`delivery_status`, 'issued') AS delivery_status, c.`delivered_at`, c.`grade`,
                   COALESCE(c.`preview_reviewed`, 0) AS preview_reviewed,
                   COALESCE(c.`shared_with_institute`, 0) AS shared_with_institute,
                   c.`shared_centre_id`,
                   c.`certificate_request_id`,
                   COALESCE(MAX(cr.`centre_id`), MAX(sc.`centre_id`), 0) AS owner_centre_id,
                   COALESCE(MAX(ce.`centre_name`), '') AS centre_name,
                   COALESCE(MAX(ce.`centre_code`), '') AS centre_code,
                   COALESCE(MAX(ce.`centre_type`), '') AS centre_type,
                   COALESCE(NULLIF(c.`registration_no`, ''), MAX(NULLIF(sc.`registration_no`, '')), s.`registration_no`) AS registration_no,
                   COALESCE(NULLIF(c.`enrollment_no`, ''), MAX(NULLIF(sc.`enrollment_no`, '')), s.`enrollment_no`) AS enrollment_no,
                   COALESCE(GROUP_CONCAT(DISTINCT COALESCE(NULLIF(co.`title`, ''), co.`name`) ORDER BY COALESCE(NULLIF(co.`title`, ''), co.`name`) SEPARATOR ', '), '') AS course_name
            FROM `certificates` c
            INNER JOIN `students` s ON s.`id` = c.`student_id`
            LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
            LEFT JOIN `courses` co ON co.`id` = COALESCE(cc.`course_id`, c.`course_id`)
            LEFT JOIN `student_courses` sc ON (sc.`id` = c.`student_course_id` OR (sc.`student_id` = c.`student_id` AND sc.`course_id` = COALESCE(cc.`course_id`, c.`course_id`)))
            LEFT JOIN `certificate_requests` cr ON (cr.`certificate_id` = c.`id` OR cr.`id` = c.`certificate_request_id`)
            LEFT JOIN `centres` ce ON ce.`id` = COALESCE(cr.`centre_id`, sc.`centre_id`)
            WHERE c.`student_id` IN ({$placeholders})
            GROUP BY c.`id`, c.`student_id`, c.`certificate_id`, c.`issue_date`, c.`status`, c.`delivery_status`, c.`delivered_at`, c.`grade`, c.`preview_reviewed`, c.`shared_with_institute`, c.`shared_centre_id`, c.`certificate_request_id`, c.`registration_no`, c.`enrollment_no`, s.`registration_no`, s.`enrollment_no`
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
