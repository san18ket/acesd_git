<?php
declare(strict_types=1);

/**
 * ACESD Centralized Dependency-Aware Deletion & Cascade Record Management Service
 *
 * Provides:
 *  - Explicit, allowlisted dependency graph across real SQL FKs + application-level links
 *  - Deduplicated direct & indirect dependency preview with pagination/lazy loading
 *  - Shared-record, ACETECH, certificate, and payment protection detection
 *  - Short-lived single-use server-bound deletion plans (fingerprint-verified against staleness)
 *  - Private redacted recovery snapshots stored outside webroot (`storage/private/deletion_backups/`)
 *  - Strict InnoDB transaction execution in safe child-to-parent order (NEVER disables FK checks)
 *  - Post-commit reference-checked uploaded file cleanup with safe retry support
 *  - Redacted audit logging of every approved execution & denied attempt
 */

const DELETION_PLAN_TTL_SECONDS = 600; // 10 minutes
const DELETION_PLAN_MAX_STORED  = 20;
const DELETION_BACKUP_DIR       = STORAGE_PATH . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'deletion_backups';

/**
 * Canonical allowlisted registry of deletable entities (no arbitrary table names allowed).
 */
function getSupportedDeletionEntities(): array
{
    return [
        'institutes' => [
            'table'       => 'centres',
            'label'       => 'Institute / Centre',
            'module_key'  => 'institutes',
            'role_perm'   => 'centres_manage',
            'id_col'      => 'id',
            'name_col'    => 'centre_name',
            'ident_col'   => 'centre_code',
            'return_url'  => 'admin/centres/index.php',
        ],
        'students' => [
            'table'       => 'students',
            'label'       => 'Student',
            'module_key'  => 'students',
            'role_perm'   => 'students_manage',
            'id_col'      => 'id',
            'name_col'    => 'full_name',
            'ident_col'   => 'student_id',
            'return_url'  => 'admin/students/index.php',
        ],
        'courses' => [
            'table'       => 'courses',
            'label'       => 'Course',
            'module_key'  => 'courses',
            'role_perm'   => 'courses_manage',
            'id_col'      => 'id',
            'name_col'    => 'title',
            'ident_col'   => 'course_code',
            'return_url'  => 'admin/courses/index.php',
        ],
        'course_categories' => [
            'table'       => 'course_categories',
            'label'       => 'Course Category',
            'module_key'  => 'course_categories',
            'role_perm'   => 'courses_manage',
            'id_col'      => 'id',
            'name_col'    => 'name',
            'ident_col'   => 'slug',
            'return_url'  => 'admin/categories/index.php',
        ],
        'student_inquiries' => [
            'table'       => 'student_inquiries',
            'label'       => 'Student Inquiry',
            'module_key'  => 'student_inquiries',
            'role_perm'   => 'students_manage',
            'id_col'      => 'id',
            'name_col'    => 'full_name',
            'ident_col'   => 'application_no',
            'return_url'  => 'admin/students/inquiries.php',
        ],
        'institute_inquiries' => [
            'table'       => 'institute_inquiries',
            'label'       => 'Institute Inquiry',
            'module_key'  => 'institute_inquiries',
            'role_perm'   => 'institute_applications_manage',
            'id_col'      => 'id',
            'name_col'    => 'institute_name',
            'ident_col'   => 'inquiry_no',
            'return_url'  => 'admin/centres/applications.php',
        ],
    ];
}

/**
 * Redact credential/token columns before writing recovery snapshots or audit details.
 */
function redactRecordForBackup(array $row): array
{
    $secretKeys = ['password', 'password_hash', 'token', 'token_hash', 'reset_token', 'remember_token', 'secret', 'api_key', 'csrf_token'];
    $out = [];
    foreach ($row as $k => $v) {
        if (in_array(strtolower((string)$k), $secretKeys, true)) {
            $out[$k] = '[REDACTED]';
        } else {
            $out[$k] = $v;
        }
    }
    return $out;
}

/**
 * Ensure private recovery backup directory exists and is blocked from HTTP access.
 */
function ensureDeletionBackupDir(): bool
{
    if (!is_dir(DELETION_BACKUP_DIR)) {
        if (!@mkdir(DELETION_BACKUP_DIR, 0750, true) && !is_dir(DELETION_BACKUP_DIR)) {
            return false;
        }
    }
    $ht = DELETION_BACKUP_DIR . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder Allow,Deny\nDeny from all\n</IfModule>\n");
    }
    if (is_writable(DELETION_BACKUP_DIR)) {
        return true;
    }
    // Windows NTFS directories often report ReadOnly to PHP's is_writable() even when writable
    $probe = DELETION_BACKUP_DIR . DIRECTORY_SEPARATOR . '.probe_' . bin2hex(random_bytes(4));
    if (@file_put_contents($probe, 'ok') !== false) {
        @unlink($probe);
        return true;
    }
    return false;
}

/**
 * Write a redacted JSON recovery snapshot before high-impact permanent deletion.
 * Returns ['success' => bool, 'ref' => string, 'path' => string, 'message' => string].
 */
function createDeletionRecoverySnapshot(string $entity, int $recordId, string $identifier, int $adminId, string $reason, array $snapshotData): array
{
    if (!ensureDeletionBackupDir()) {
        return ['success' => false, 'ref' => '', 'path' => '', 'message' => 'Unable to create private recovery backup directory. High-impact deletion aborted for safety.'];
    }
    $rand = bin2hex(random_bytes(6));
    $safeEntity = preg_replace('/[^a-z0-9_]/', '', strtolower($entity)) ?: 'record';
    $filename = sprintf('del_%s_%s_%d_%s.json', date('Ymd_His'), $safeEntity, $recordId, $rand);
    $fullPath = DELETION_BACKUP_DIR . DIRECTORY_SEPARATOR . $filename;

    $payload = [
        'created_at' => date('c'),
        'admin_id'   => $adminId,
        'entity'     => $safeEntity,
        'record_id'  => $recordId,
        'identifier' => $identifier,
        'reason'     => mb_substr($reason, 0, 500),
        'tables'     => $snapshotData,
    ];

    $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return ['success' => false, 'ref' => '', 'path' => '', 'message' => 'Failed to encode recovery snapshot JSON.'];
    }

    // Optional AES-256-GCM encryption when APP_KEY is available in environment
    $written = false;
    $encrypted = false;
    $appKey = defined('APP_KEY') ? (string)APP_KEY : (string)getenv('APP_KEY');
    if ($appKey !== '' && function_exists('openssl_encrypt')) {
        $keyBin = hash('sha256', $appKey, true);
        $iv     = random_bytes(12);
        $tag    = '';
        $cipher = openssl_encrypt($json, 'aes-256-gcm', $keyBin, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher !== false) {
            $encEnvelope = json_encode([
                'format' => 'acesd-del-backup-v1-enc',
                'iv'     => base64_encode($iv),
                'tag'    => base64_encode($tag),
                'data'   => base64_encode($cipher),
            ]);
            $written = ($encEnvelope !== false && @file_put_contents($fullPath, $encEnvelope, LOCK_EX) !== false);
            $encrypted = $written;
        }
    }
    if (!$written) {
        $written = (@file_put_contents($fullPath, $json, LOCK_EX) !== false);
    }

    if (!$written || !is_file($fullPath) || filesize($fullPath) === 0) {
        @unlink($fullPath);
        return ['success' => false, 'ref' => '', 'path' => '', 'message' => 'Failed to write recovery backup snapshot. Deletion aborted.'];
    }
    @chmod($fullPath, 0640);

    return [
        'success'   => true,
        'ref'       => $filename . ($encrypted ? ' (AES-256-GCM)' : ''),
        'path'      => $fullPath,
        'filename'  => $filename,
        'encrypted' => $encrypted,
        'message'   => 'Recovery snapshot verified.',
    ];
}

/**
 * Helper to fetch rows safely even if an optional legacy table does not exist.
 */
function delFetchAll(PDO $pdo, string $sql, array $params = []): array
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $ignore) {
        return [];
    }
}

/**
 * Build a clean IN (...) placeholder string for positive integer IDs.
 */
function delIntList(array $ids): array
{
    $clean = [];
    foreach ($ids as $id) {
        $i = (int)$id;
        if ($i > 0) {
            $clean[$i] = $i;
        }
    }
    return array_values($clean);
}

function delPlaceholders(array $ids): string
{
    return implode(',', array_fill(0, count($ids), '?'));
}

/**
 * Check that every table to be modified uses InnoDB so transactions guarantee atomicity.
 */
function assertTablesAreInnoDb(PDO $pdo, array $tables): array
{
    $clean = array_values(array_unique(array_filter(array_map(static fn($t) => preg_replace('/[^a-z0-9_]/', '', strtolower((string)$t)), $tables))));
    if (empty($clean)) {
        return ['ok' => true, 'message' => ''];
    }
    $ph = delPlaceholders($clean);
    $stmt = $pdo->prepare("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$ph})");
    $stmt->execute($clean);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (strtoupper((string)($row['ENGINE'] ?? '')) !== 'INNODB') {
            return ['ok' => false, 'message' => "Table {$row['TABLE_NAME']} does not use InnoDB ({$row['ENGINE']}). Transactional deletion aborted."];
        }
    }
    return ['ok' => true, 'message' => ''];
}

/**
 * Normalize uploaded file candidate entry.
 */
function delAddFile(array &$files, string $category, ?string $storedValue): void
{
    $val = trim((string)$storedValue);
    if ($val === '' || str_contains($val, '..')) {
        return;
    }
    $key = $category . '|' . basename(str_replace('\\', '/', $val));
    $files[$key] = ['category' => $category, 'path' => $val];
}

/**
 * Safe post-commit cleanup for uploaded files strictly inside approved upload directories.
 */
function delCleanupFilesPostCommit(array $files): array
{
    $cleaned = [];
    $pending = [];
    $skippedShared = [];

    foreach ($files as $entry) {
        $category = (string)($entry['category'] ?? '');
        $stored   = trim((string)($entry['path'] ?? ''));
        if ($stored === '' || str_contains($stored, '..')) {
            continue;
        }
        if (function_exists('countUploadReferences') && countUploadReferences($stored) > 0) {
            $skippedShared[] = ['category' => $category, 'path' => basename($stored)];
            continue;
        }
        // Extra payment_proofs reference check (countUploadReferences doesn't inspect institute_payments)
        if ($category === 'payment_proofs') {
            $st = getPdo()->prepare('SELECT COUNT(*) FROM `institute_payments` WHERE `proof_path` = :p OR `proof_path` = :b');
            $st->execute([':p' => $stored, ':b' => basename($stored)]);
            if ((int)$st->fetchColumn() > 0) {
                $skippedShared[] = ['category' => $category, 'path' => basename($stored)];
                continue;
            }
        }

        $baseDir = function_exists('uploadDiskDir') ? uploadDiskDir($category) : '';
        $norm    = str_replace('\\', '/', ltrim($stored, '/'));
        if (str_starts_with($norm, 'uploads/')) {
            $disk = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $norm);
            $realAllowed = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'uploads');
        } else {
            $disk = $baseDir !== '' ? ($baseDir . DIRECTORY_SEPARATOR . basename($norm)) : '';
            $realAllowed = $baseDir !== '' ? realpath($baseDir) : false;
        }

        if ($disk === '' || !file_exists($disk)) {
            continue;
        }
        $realDisk = realpath($disk);
        if ($realDisk === false || $realAllowed === false || !str_starts_with($realDisk, $realAllowed . DIRECTORY_SEPARATOR)) {
            $pending[] = ['category' => $category, 'path' => basename($stored), 'reason' => 'Path outside approved upload directory.'];
            continue;
        }

        if (@unlink($realDisk)) {
            $cleaned[] = ['category' => $category, 'path' => basename($stored)];
        } else {
            $pending[] = ['category' => $category, 'path' => basename($stored), 'reason' => 'File could not be unlinked (permissions or lock).'];
        }
    }

    return ['cleaned' => $cleaned, 'pending' => $pending, 'skipped_shared' => $skippedShared];
}

/**
 * Helper to register a deduplicated dependency item inside a group.
 */
function delAddGroupItem(array &$groups, array &$seen, string $groupKey, string $label, string $action, string $table, int $id, array $item): void
{
    $dedupeKey = $table . ':' . $id;
    if (isset($seen[$dedupeKey])) {
        return;
    }
    $seen[$dedupeKey] = true;

    if (!isset($groups[$groupKey])) {
        $groups[$groupKey] = [
            'key'    => $groupKey,
            'label'  => $label,
            'action' => $action,
            'total'  => 0,
            'items'  => [],
        ];
    }
    $groups[$groupKey]['total']++;
    $groups[$groupKey]['items'][] = [
        'table'      => $table,
        'id'         => $id,
        'name'       => (string)($item['name'] ?? ($table . ' #' . $id)),
        'identifier' => (string)($item['identifier'] ?? ('#' . $id)),
        'meta'       => (string)($item['meta'] ?? ''),
        'status'     => (string)($item['status'] ?? ''),
        'action'     => (string)($item['action'] ?? $action),
        'reason'     => (string)($item['reason'] ?? ''),
    ];
}

/**
 * Compute full dependency graph, impact counts, deduplicated groups, snapshot rows,
 * execution plan, and staleness fingerprint for any supported entity.
 *
 * Options supported:
 *  - `mode`:
 *      - institutes: `cascade` (default: delete eligible owned records, retain shared/protected)
 *      - students: `cascade` (default)
 *      - courses: `archive` | `delete`
 *      - course_categories: `detach` (default) | `move` | `cascade_courses`
 *      - student_inquiries: `delete` (default)
 *      - institute_inquiries: `delete` (default)
 *  - `target_category_id`: int (for course_categories mode='move')
 *  - `preview_limit`: int per group returned in preview response (default 15)
 */
function analyzeRecordDependencies(string $entity, int $recordId, array $options = [], ?PDO $pdoOverride = null): array
{
    $entities = getSupportedDeletionEntities();
    if (!isset($entities[$entity]) || $recordId <= 0) {
        return ['success' => false, 'code' => 400, 'message' => 'Unsupported entity or invalid record ID.'];
    }
    $pdo = $pdoOverride ?? getPdo();
    $meta = $entities[$entity];
    $previewLimit = max(5, min(100, (int)($options['preview_limit'] ?? 15)));
    $mode = trim((string)($options['mode'] ?? ''));

    $groups = [];
    $seen   = [];
    $files  = [];
    $fpParts = [];
    $hasProtected = false;
    $hasAcetech   = false;
    $warnings     = [];
    $resolutionOptions = [];
    $snapshotTables = [];
    $planMeta = [
        'entity'             => $entity,
        'record_id'          => $recordId,
        'mode'               => $mode,
        'target_category_id' => (int)($options['target_category_id'] ?? 0),
        'tables_touched'     => [$meta['table']],
        'ids'                => [],
    ];

    $recordName  = '';
    $recordIdent = '';
    $targetRow   = null;

    // ──────────────────────────────────────────────────────────────────────────
    // 1. INSTITUTES / CENTRES
    // ──────────────────────────────────────────────────────────────────────────
    if ($entity === 'institutes') {
        $rows = delFetchAll($pdo, 'SELECT * FROM `centres` WHERE `id` = ? LIMIT 1', [$recordId]);
        $targetRow = $rows[0] ?? null;
        if (!$targetRow) {
            return ['success' => false, 'code' => 404, 'message' => 'Institute / centre record not found.'];
        }
        $recordName  = (string)$targetRow['centre_name'];
        $recordIdent = (string)($targetRow['centre_code'] ?: ('CID-' . $recordId));
        $snapshotTables['centres'] = [redactRecordForBackup($targetRow)];
        delAddFile($files, 'institute_owners', $targetRow['owner_photo'] ?? null);

        if (($targetRow['ownership_type'] ?? '') === 'acetech_internal') {
            $hasProtected = true;
            $hasAcetech   = true;
            $warnings[]   = 'This is an ACETECH internal centre record. Permanent deletion is blocked to preserve integration integrity.';
        }

        $mode = ($mode === 'archive') ? 'archive' : 'cascade';
        $planMeta['mode'] = $mode;
        $resolutionOptions = [
            ['value' => 'cascade', 'label' => 'Delete Eligible Institute & Owned Records', 'desc' => 'Removes eligible owned records while retaining shared students, issued certificates, and verified payments.'],
            ['value' => 'archive', 'label' => 'Deactivate / Suspend Institute Instead', 'desc' => 'Safely hides and pauses the institute without deleting any records.'],
        ];

        // Portal accounts
        $accounts = delFetchAll($pdo, 'SELECT * FROM `institute_accounts` WHERE `centre_id` = ?', [$recordId]);
        if ($accounts) {
            $snapshotTables['institute_accounts'] = array_map('redactRecordForBackup', $accounts);
            foreach ($accounts as $a) {
                $fpParts[] = "institute_accounts:{$a['id']}:{$a['is_active']}";
                delAddGroupItem($groups, $seen, 'institute_accounts', 'Institute Portal Accounts', $mode === 'archive' ? 'archive' : 'delete', 'institute_accounts', (int)$a['id'], [
                    'name'       => (string)($a['full_name'] ?: $a['username']),
                    'identifier' => (string)$a['username'],
                    'meta'       => (string)($a['email'] ?? ''),
                    'status'     => !empty($a['is_active']) ? 'Active' : 'Inactive',
                    'action'     => $mode === 'archive' ? 'archive' : 'delete',
                ]);
            }
        }

        // Delegated access grants & sessions
        $grants = delFetchAll($pdo, 'SELECT * FROM `admin_institute_access_grants` WHERE `centre_id` = ?', [$recordId]);
        $sessions = delFetchAll($pdo, 'SELECT * FROM `admin_institute_sessions` WHERE `centre_id` = ?', [$recordId]);
        if ($grants) {
            $snapshotTables['admin_institute_access_grants'] = $grants;
            foreach ($grants as $g) {
                $fpParts[] = "admin_institute_access_grants:{$g['id']}";
                delAddGroupItem($groups, $seen, 'access_records', 'Admin Access Grants & Sessions', $mode === 'archive' ? 'retain' : 'delete', 'admin_institute_access_grants', (int)$g['id'], [
                    'name' => 'Delegated Admin Grant', 'identifier' => 'GRANT-' . $g['id'], 'status' => 'Linked', 'action' => $mode === 'archive' ? 'retain' : 'delete',
                ]);
            }
        }
        if ($sessions) {
            $snapshotTables['admin_institute_sessions'] = $sessions;
            foreach ($sessions as $s) {
                $fpParts[] = "admin_institute_sessions:{$s['id']}";
                delAddGroupItem($groups, $seen, 'access_records', 'Admin Access Grants & Sessions', $mode === 'archive' ? 'retain' : 'delete', 'admin_institute_sessions', (int)$s['id'], [
                    'name' => 'Delegated Admin Session', 'identifier' => 'SESS-' . $s['id'], 'status' => 'Linked', 'action' => $mode === 'archive' ? 'retain' : 'delete',
                ]);
            }
        }

        // Authorized course assignments (never deletes shared courses!)
        $instCourses = delFetchAll($pdo, 'SELECT ic.*, COALESCE(NULLIF(c.title,\'\'), c.name) AS course_title, c.course_code FROM `institute_courses` ic LEFT JOIN `courses` c ON c.id = ic.course_id WHERE ic.centre_id = ?', [$recordId]);
        if ($instCourses) {
            $snapshotTables['institute_courses'] = $instCourses;
            foreach ($instCourses as $ic) {
                $fpParts[] = "institute_courses:{$ic['id']}";
                delAddGroupItem($groups, $seen, 'institute_courses', 'Authorized Course Assignments (Courses Retained)', $mode === 'archive' ? 'retain' : 'detach', 'institute_courses', (int)$ic['id'], [
                    'name'       => (string)($ic['course_title'] ?: ('Course #' . $ic['course_id'])),
                    'identifier' => (string)($ic['course_code'] ?: ('CRS-' . $ic['course_id'])),
                    'meta'       => 'Shared course record preserved',
                    'status'     => 'Assigned',
                    'action'     => $mode === 'archive' ? 'retain' : 'detach',
                ]);
            }
        }

        // Institute inquiries
        $instInqs = delFetchAll($pdo, 'SELECT * FROM `institute_inquiries` WHERE `centre_id` = ?', [$recordId]);
        if ($instInqs) {
            $snapshotTables['institute_inquiries'] = $instInqs;
            foreach ($instInqs as $ii) {
                $fpParts[] = "institute_inquiries:{$ii['id']}:{$ii['status']}";
                delAddGroupItem($groups, $seen, 'institute_inquiries', 'Original Institute Inquiries', 'retain', 'institute_inquiries', (int)$ii['id'], [
                    'name'       => (string)$ii['institute_name'],
                    'identifier' => (string)($ii['inquiry_no'] ?: ('II-' . $ii['id'])),
                    'status'     => ucfirst((string)$ii['status']),
                    'action'     => $mode === 'archive' ? 'retain' : 'detach',
                    'reason'     => 'Historical application retained (centre link detached).',
                ]);
            }
        }

        // Payments & allocations
        $payments = delFetchAll($pdo, 'SELECT * FROM `institute_payments` WHERE `centre_id` = ?', [$recordId]);
        $hasVerifiedPay = false;
        if ($payments) {
            $snapshotTables['institute_payments'] = $payments;
            foreach ($payments as $p) {
                $st = strtolower((string)($p['status'] ?? ''));
                $fpParts[] = "institute_payments:{$p['id']}:{$st}:{$p['amount']}";
                $isProtectedPay = in_array($st, ['verified', 'approved', 'partially_allocated', 'reversed'], true);
                if ($isProtectedPay) {
                    $hasProtected = true;
                    $hasVerifiedPay = true;
                }
                delAddGroupItem($groups, $seen, 'institute_payments', 'Institute Payments', $isProtectedPay ? 'protected' : ($mode === 'archive' ? 'retain' : 'delete'), 'institute_payments', (int)$p['id'], [
                    'name'       => 'Payment ₹' . number_format((float)($p['amount'] ?? 0), 2),
                    'identifier' => (string)($p['payment_no'] ?: ('PAY-' . $p['id'])),
                    'meta'       => (string)($p['payment_date'] ?? ''),
                    'status'     => ucfirst($st ?: 'pending'),
                    'action'     => $isProtectedPay ? 'protected' : ($mode === 'archive' ? 'retain' : 'delete'),
                    'reason'     => $isProtectedPay ? 'Verified financial record must be reversed via authorized reversal workflow before removal.' : 'Unsubmitted/rejected payment record.',
                ]);
            }
        }

        // Certificate requests
        $certReqs = delFetchAll($pdo, 'SELECT cr.*, s.full_name AS student_name, s.student_id AS stu_code FROM `certificate_requests` cr LEFT JOIN `students` s ON s.id = cr.student_id WHERE cr.centre_id = ?', [$recordId]);
        $protectedReqIds = [];
        $deletableReqIds = [];
        if ($certReqs) {
            $snapshotTables['certificate_requests'] = $certReqs;
            foreach ($certReqs as $cr) {
                $st = strtolower((string)($cr['status'] ?? ''));
                $paySt = strtolower((string)($cr['payment_status'] ?? ''));
                $fpParts[] = "certificate_requests:{$cr['id']}:{$st}:{$paySt}";
                $isProtReq = !empty($cr['certificate_id']) || in_array($paySt, ['verified_paid', 'partially_paid', 'fee_waived'], true) || in_array($st, ['issued', 'approved'], true);
                if ($isProtReq) {
                    $hasProtected = true;
                    $protectedReqIds[] = (int)$cr['id'];
                } else {
                    $deletableReqIds[] = (int)$cr['id'];
                }
                delAddGroupItem($groups, $seen, 'certificate_requests', 'Certificate Requests', $isProtReq ? 'protected' : ($mode === 'archive' ? 'retain' : 'delete'), 'certificate_requests', (int)$cr['id'], [
                    'name'       => (string)($cr['student_name'] ?: ('Student #' . $cr['student_id'])),
                    'identifier' => (string)($cr['request_no'] ?: ('REQ-' . $cr['id'])),
                    'meta'       => 'Fee status: ' . $paySt,
                    'status'     => ucfirst($st ?: 'draft'),
                    'action'     => $isProtReq ? 'protected' : ($mode === 'archive' ? 'retain' : 'delete'),
                    'reason'     => $isProtReq ? 'Linked to verified payment/waiver or issued certificate.' : 'Eligible unissued/unpaid request.',
                ]);
            }
        }

        // Issued certificates linked via requests or shared_centre_id
        $reqIdsAll = array_map(static fn($r) => (int)$r['id'], $certReqs);
        $certsSql = 'SELECT c.*, s.full_name AS student_name, s.student_id AS stu_code FROM `certificates` c LEFT JOIN `students` s ON s.id = c.student_id WHERE c.shared_centre_id = ?';
        $certsParams = [$recordId];
        if ($reqIdsAll) {
            $certsSql .= ' OR c.certificate_request_id IN (' . delPlaceholders($reqIdsAll) . ')';
            $certsParams = array_merge($certsParams, $reqIdsAll);
        }
        $certs = delFetchAll($pdo, $certsSql, $certsParams);
        if ($certs) {
            $snapshotTables['certificates'] = $certs;
            foreach ($certs as $ce) {
                $hasProtected = true;
                $fpParts[] = "certificates:{$ce['id']}:{$ce['status']}";
                delAddGroupItem($groups, $seen, 'certificates', 'Issued Certificates', 'protected', 'certificates', (int)$ce['id'], [
                    'name'       => (string)($ce['student_name'] ?: ('Student #' . $ce['student_id'])),
                    'identifier' => (string)$ce['certificate_id'],
                    'status'     => ucfirst((string)($ce['status'] ?? 'valid')),
                    'action'     => 'protected',
                    'reason'     => 'Permanent credential verification record. Use Revoke workflow instead of deletion.',
                ]);
            }
        }

        // Student enrollments & student exclusivity analysis
        $enrs = delFetchAll($pdo, 'SELECT sc.*, s.full_name, s.student_id AS stu_code, s.source_system, s.profile_photo, COALESCE(NULLIF(c.title,\'\'), c.name) AS course_title FROM `student_courses` sc JOIN `students` s ON s.id = sc.student_id LEFT JOIN `courses` c ON c.id = sc.course_id WHERE sc.centre_id = ?', [$recordId]);
        $studentIds = delIntList(array_column($enrs, 'student_id'));
        $exclusiveStuIds = [];
        $sharedStuIds    = [];
        $protectedStuIds = [];

        if ($studentIds) {
            $ph = delPlaceholders($studentIds);
            $otherEnrRows = delFetchAll($pdo, "SELECT DISTINCT `student_id` FROM `student_courses` WHERE `student_id` IN ({$ph}) AND (`centre_id` IS NULL OR `centre_id` != ?)", array_merge($studentIds, [$recordId]));
            $otherStuMap = array_flip(array_map('intval', array_column($otherEnrRows, 'student_id')));
            $stuCertRows = delFetchAll($pdo, "SELECT DISTINCT `student_id` FROM `certificates` WHERE `student_id` IN ({$ph})", $studentIds);
            $stuCertMap  = array_flip(array_map('intval', array_column($stuCertRows, 'student_id')));
            $stuReqRows  = delFetchAll($pdo, "SELECT DISTINCT `student_id` FROM `certificate_requests` WHERE `student_id` IN ({$ph})" . ($deletableReqIds ? ' AND `id` NOT IN (' . delPlaceholders($deletableReqIds) . ')' : ''), $deletableReqIds ? array_merge($studentIds, $deletableReqIds) : $studentIds);
            $stuReqMap   = array_flip(array_map('intval', array_column($stuReqRows, 'student_id')));

            $studentsSeen = [];
            foreach ($enrs as $e) {
                $sid = (int)$e['student_id'];
                $isAcetech = (strtoupper((string)($e['source_system'] ?? '')) === 'ACETECH') || (strtolower((string)($e['registration_source'] ?? '')) === 'acetech');
                if ($isAcetech) {
                    $hasAcetech = true;
                }
                $isShared = isset($otherStuMap[$sid]);
                $isCertProt = isset($stuCertMap[$sid]) || isset($stuReqMap[$sid]);
                $fpParts[] = "student_courses:{$e['id']}:{$e['status']}";

                $enrProt = $isAcetech || $isCertProt;
                if ($enrProt) {
                    $hasProtected = true;
                }
                delAddGroupItem($groups, $seen, 'student_courses', 'Course Enrollments', $enrProt ? 'protected' : ($mode === 'archive' ? 'retain' : 'delete'), 'student_courses', (int)$e['id'], [
                    'name'       => (string)$e['full_name'],
                    'identifier' => (string)($e['enrollment_no'] ?: ('ENR-' . $e['id'])),
                    'meta'       => (string)($e['course_title'] ?: ('Course #' . $e['course_id'])),
                    'status'     => ucfirst((string)($e['status'] ?? 'active')),
                    'action'     => $enrProt ? 'protected' : ($mode === 'archive' ? 'retain' : 'delete'),
                    'reason'     => $isAcetech ? 'ACETECH-linked enrollment preserved.' : ($isCertProt ? 'Linked to issued certificate / protected request.' : ''),
                ]);

                if (!isset($studentsSeen[$sid])) {
                    $studentsSeen[$sid] = true;
                    if ($isAcetech || $isCertProt) {
                        $protectedStuIds[] = $sid;
                        delAddGroupItem($groups, $seen, 'students', 'Students', 'protected', 'students', $sid, [
                            'name'       => (string)$e['full_name'],
                            'identifier' => (string)$e['stu_code'],
                            'meta'       => (string)($e['course_title'] ?? ''),
                            'status'     => $isAcetech ? 'ACETECH' : 'Has Cert/Req',
                            'action'     => 'protected',
                            'reason'     => $isAcetech ? 'ACETECH-linked student preserved.' : 'Has certificates or protected certificate requests.',
                        ]);
                    } elseif ($isShared) {
                        $sharedStuIds[] = $sid;
                        delAddGroupItem($groups, $seen, 'students', 'Students', 'retain', 'students', $sid, [
                            'name'       => (string)$e['full_name'],
                            'identifier' => (string)$e['stu_code'],
                            'meta'       => 'Enrolled in multiple institutes',
                            'status'     => 'Shared',
                            'action'     => 'retain',
                            'reason'     => 'Shared across institutes; student identity and other enrollments preserved.',
                        ]);
                    } else {
                        $exclusiveStuIds[] = $sid;
                        delAddFile($files, 'students', $e['profile_photo'] ?? null);
                        delAddGroupItem($groups, $seen, 'students', 'Students', $mode === 'archive' ? 'retain' : 'delete', 'students', $sid, [
                            'name'       => (string)$e['full_name'],
                            'identifier' => (string)$e['stu_code'],
                            'meta'       => (string)($e['course_title'] ?? ''),
                            'status'     => 'Exclusively Owned',
                            'action'     => $mode === 'archive' ? 'retain' : 'delete',
                        ]);
                    }
                }
            }
            $snapshotTables['student_courses'] = $enrs;
        }

        // Student inquiries belonging to this institute
        $stuInqs = delFetchAll($pdo, 'SELECT * FROM `student_inquiries` WHERE `centre_id` = ?', [$recordId]);
        $deletableStuInqIds = [];
        $retainStuInqIds    = [];
        if ($stuInqs) {
            $snapshotTables['student_inquiries'] = $stuInqs;
            foreach ($stuInqs as $si) {
                $isAceInq = strtolower((string)($si['registration_source'] ?? '')) === 'acetech';
                $isAccepted = ($si['status'] ?? '') === 'Accepted' || !empty($si['approved_student_id']);
                if ($isAceInq) {
                    $hasAcetech = true;
                }
                $fpParts[] = "student_inquiries:{$si['id']}:{$si['status']}";
                if ($isAceInq || ($isAccepted && !in_array((int)$si['approved_student_id'], $exclusiveStuIds, true))) {
                    $retainStuInqIds[] = (int)$si['id'];
                    $act = $mode === 'archive' ? 'retain' : 'detach';
                    $rsn = $isAceInq ? 'ACETECH inquiry retained (centre link detached).' : 'Approved inquiry retained with linked student.';
                } else {
                    $deletableStuInqIds[] = (int)$si['id'];
                    $act = $mode === 'archive' ? 'retain' : 'delete';
                    $rsn = '';
                    delAddFile($files, 'students', $si['profile_photo'] ?? null);
                }
                delAddGroupItem($groups, $seen, 'student_inquiries', 'Student Inquiries', $act, 'student_inquiries', (int)$si['id'], [
                    'name'       => (string)$si['full_name'],
                    'identifier' => (string)($si['application_no'] ?: ('INQ-' . $si['id'])),
                    'status'     => (string)$si['status'],
                    'action'     => $act,
                    'reason'     => $rsn,
                ]);
            }
        }

        // Notifications scoped to institute
        $notifs = delFetchAll($pdo, "SELECT * FROM `notifications` WHERE (`recipient_type` = 'institute' AND `recipient_id` = ?) OR (`entity_type` = 'centre' AND `entity_id` = ?)", [$recordId, $recordId]);
        if ($notifs) {
            foreach ($notifs as $n) {
                $fpParts[] = "notifications:{$n['id']}";
                delAddGroupItem($groups, $seen, 'notifications', 'Notifications', $mode === 'archive' ? 'retain' : 'delete', 'notifications', (int)$n['id'], [
                    'name' => (string)($n['title'] ?? 'Notification'), 'identifier' => 'NTF-' . $n['id'], 'status' => 'Linked', 'action' => $mode === 'archive' ? 'retain' : 'delete',
                ]);
            }
        }

        // Institute-specific delete permissions in app_settings
        $instPermMap = function_exists('loadDeletePermJsonSetting') ? loadDeletePermJsonSetting(DELETE_PERM_SETTING_INST) : [];
        if (isset($instPermMap[(string)$recordId])) {
            $fpParts[] = 'app_settings:del_perm_inst:' . $recordId . ':' . md5((string)json_encode($instPermMap[(string)$recordId]));
        }

        if ($hasVerifiedPay) {
            $warnings[] = 'This institute has verified payment records. Permanent deletion of the institute row is blocked until financial history is resolved — use Deactivate / Suspend instead.';
        }
        if ($hasProtected && $mode === 'cascade') {
            $warnings[] = 'Protected records (issued certificates, verified payments, or ACETECH links) block full permanent deletion of this institute. Choose "Deactivate / Suspend Institute Instead" to safely pause it without losing history.';
        }

        $planMeta['ids'] = [
            'account_ids'        => delIntList(array_column($accounts, 'id')),
            'deletable_req_ids'  => $deletableReqIds,
            'protected_req_ids'  => $protectedReqIds,
            'exclusive_stu_ids'  => $exclusiveStuIds,
            'shared_stu_ids'     => $sharedStuIds,
            'protected_stu_ids'  => $protectedStuIds,
            'deletable_inq_ids'  => $deletableStuInqIds,
            'retain_inq_ids'     => $retainStuInqIds,
            'notif_ids'          => delIntList(array_column($notifs, 'id')),
            'has_inst_perm'      => isset($instPermMap[(string)$recordId]),
            'has_protected'      => $hasProtected,
            'has_deletable_pay'  => count(array_filter($payments, static fn($p) => !in_array(strtolower((string)($p['status'] ?? '')), ['verified', 'approved', 'partially_allocated', 'reversed'], true))) > 0,
            'deletable_pay_ids'  => delIntList(array_column(array_filter($payments, static fn($p) => !in_array(strtolower((string)($p['status'] ?? '')), ['verified', 'approved', 'partially_allocated', 'reversed'], true)), 'id')),
        ];
        $planMeta['tables_touched'] = ['centres', 'institute_accounts', 'admin_institute_access_grants', 'admin_institute_sessions', 'institute_courses', 'institute_inquiries', 'institute_payments', 'institute_payment_allocations', 'certificate_requests', 'student_courses', 'students', 'student_accounts', 'student_inquiries', 'notifications', 'app_settings'];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // 2. STUDENTS
    // ──────────────────────────────────────────────────────────────────────────
    elseif ($entity === 'students') {
        $rows = delFetchAll($pdo, 'SELECT * FROM `students` WHERE `id` = ? LIMIT 1', [$recordId]);
        $targetRow = $rows[0] ?? null;
        if (!$targetRow) {
            return ['success' => false, 'code' => 404, 'message' => 'Student record not found.'];
        }
        $recordName  = (string)($targetRow['full_name'] ?: $targetRow['name']);
        $recordIdent = (string)($targetRow['student_id'] ?: ('STU-' . $recordId));
        $snapshotTables['students'] = [$targetRow];
        delAddFile($files, 'students', $targetRow['profile_photo'] ?? null);

        $isAcetech = strtoupper(trim((string)($targetRow['source_system'] ?? ''))) === 'ACETECH';
        if ($isAcetech) {
            $hasAcetech   = true;
            $hasProtected = true;
            $warnings[]   = 'This student originated from ACETECH (' . ($targetRow['source_student_id'] ?: 'external sync') . '). Deleting it inside ACESD does not modify ACETECH and is protected to prevent sync loops.';
        }

        $mode = 'cascade';
        $planMeta['mode'] = $mode;

        // Enrollments
        $enrs = delFetchAll($pdo, 'SELECT sc.*, COALESCE(NULLIF(c.title,\'\'), c.name) AS course_title, ce.centre_name FROM `student_courses` sc LEFT JOIN `courses` c ON c.id = sc.course_id LEFT JOIN `centres` ce ON ce.id = sc.centre_id WHERE sc.student_id = ?', [$recordId]);
        if ($enrs) {
            $snapshotTables['student_courses'] = $enrs;
            foreach ($enrs as $e) {
                $isAceEnr = strtolower((string)($e['registration_source'] ?? '')) === 'acetech';
                if ($isAceEnr) {
                    $hasAcetech = true;
                    $hasProtected = true;
                }
                $fpParts[] = "student_courses:{$e['id']}:{$e['status']}";
                delAddGroupItem($groups, $seen, 'student_courses', 'Course Enrollments', $isAceEnr ? 'protected' : 'delete', 'student_courses', (int)$e['id'], [
                    'name'       => (string)($e['course_title'] ?: ('Course #' . $e['course_id'])),
                    'identifier' => (string)($e['enrollment_no'] ?: ('ENR-' . $e['id'])),
                    'meta'       => (string)($e['centre_name'] ?: 'Direct'),
                    'status'     => ucfirst((string)($e['status'] ?? 'active')),
                    'action'     => $isAceEnr ? 'protected' : 'delete',
                    'reason'     => $isAceEnr ? 'ACETECH enrollment protected.' : '',
                ]);
            }
        }

        // Student portal account & tokens
        $sAccts = delFetchAll($pdo, 'SELECT * FROM `student_accounts` WHERE `student_id` = ?', [$recordId]);
        $sTokIds = [];
        if ($sAccts) {
            $snapshotTables['student_accounts'] = array_map('redactRecordForBackup', $sAccts);
            $saIds = delIntList(array_column($sAccts, 'id'));
            $sToks = $saIds ? delFetchAll($pdo, 'SELECT * FROM `student_account_tokens` WHERE `account_id` IN (' . delPlaceholders($saIds) . ')', $saIds) : [];
            $sTokIds = delIntList(array_column($sToks, 'id'));
            foreach ($sAccts as $sa) {
                $fpParts[] = "student_accounts:{$sa['id']}";
                delAddGroupItem($groups, $seen, 'student_accounts', 'Student Portal Account', 'delete', 'student_accounts', (int)$sa['id'], [
                    'name'       => (string)($sa['email'] ?: $sa['account_code']),
                    'identifier' => (string)($sa['account_code'] ?: ('SA-' . $sa['id'])),
                    'meta'       => count($sToks) . ' token(s)',
                    'status'     => ucfirst(str_replace('_', ' ', (string)($sa['status'] ?? 'active'))),
                    'action'     => 'delete',
                ]);
            }
        }

        // Original inquiry (retain historical record, detach approved_student_id)
        $inqs = delFetchAll($pdo, 'SELECT * FROM `student_inquiries` WHERE `approved_student_id` = ?', [$recordId]);
        if ($inqs) {
            $snapshotTables['student_inquiries'] = $inqs;
            foreach ($inqs as $inq) {
                $fpParts[] = "student_inquiries:{$inq['id']}:{$inq['status']}";
                delAddGroupItem($groups, $seen, 'student_inquiries', 'Original Registration Inquiry', 'detach', 'student_inquiries', (int)$inq['id'], [
                    'name'       => (string)$inq['full_name'],
                    'identifier' => (string)($inq['application_no'] ?: ('INQ-' . $inq['id'])),
                    'status'     => (string)$inq['status'],
                    'action'     => 'detach',
                    'reason'     => 'Historical inquiry retained; student link detached.',
                ]);
            }
        }

        // Certificate requests & payment allocations
        $certReqs = delFetchAll($pdo, 'SELECT * FROM `certificate_requests` WHERE `student_id` = ?', [$recordId]);
        $delReqIds = [];
        if ($certReqs) {
            $snapshotTables['certificate_requests'] = $certReqs;
            $reqIds = delIntList(array_column($certReqs, 'id'));
            $allocs = $reqIds ? delFetchAll($pdo, 'SELECT a.*, p.payment_no, p.amount AS pay_total, p.status AS pay_status FROM `institute_payment_allocations` a JOIN `institute_payments` p ON p.id = a.payment_id WHERE a.certificate_request_id IN (' . delPlaceholders($reqIds) . ')', $reqIds) : [];
            $allocByReq = [];
            foreach ($allocs as $al) {
                $allocByReq[(int)$al['certificate_request_id']][] = $al;
                $fpParts[] = "institute_payment_allocations:{$al['id']}:{$al['allocated_amount']}";
                $hasProtected = true;
                delAddGroupItem($groups, $seen, 'payment_allocations', 'Shared Institute Payments (Retained)', 'protected', 'institute_payments', (int)$al['payment_id'], [
                    'name'       => 'Payment ₹' . number_format((float)$al['pay_total'], 2),
                    'identifier' => (string)($al['payment_no'] ?: ('PAY-' . $al['payment_id'])),
                    'meta'       => 'Allocation: ₹' . number_format((float)($al['allocated_amount'] ?? 0), 2),
                    'status'     => ucfirst((string)$al['pay_status']),
                    'action'     => 'protected',
                    'reason'     => 'Shared institute payment is NEVER deleted with one student.',
                ]);
            }

            foreach ($certReqs as $cr) {
                $paySt = strtolower((string)($cr['payment_status'] ?? ''));
                $isProtReq = !empty($cr['certificate_id']) || !empty($allocByReq[(int)$cr['id']]) || in_array($paySt, ['verified_paid', 'partially_paid', 'fee_waived'], true);
                $fpParts[] = "certificate_requests:{$cr['id']}:{$cr['status']}:{$paySt}";
                if ($isProtReq) {
                    $hasProtected = true;
                } else {
                    $delReqIds[] = (int)$cr['id'];
                }
                delAddGroupItem($groups, $seen, 'certificate_requests', 'Certificate Requests', $isProtReq ? 'protected' : 'delete', 'certificate_requests', (int)$cr['id'], [
                    'name'       => 'Certificate Request',
                    'identifier' => (string)($cr['request_no'] ?: ('REQ-' . $cr['id'])),
                    'meta'       => 'Payment: ' . $paySt,
                    'status'     => ucfirst((string)$cr['status']),
                    'action'     => $isProtReq ? 'protected' : 'delete',
                    'reason'     => $isProtReq ? 'Protected by issued certificate, payment allocation, or fee waiver.' : 'Eligible unpaid/unissued request.',
                ]);
            }
        }

        // Issued / revoked certificates
        $certs = delFetchAll($pdo, 'SELECT * FROM `certificates` WHERE `student_id` = ?', [$recordId]);
        if ($certs) {
            $hasProtected = true;
            $snapshotTables['certificates'] = $certs;
            foreach ($certs as $ce) {
                $fpParts[] = "certificates:{$ce['id']}:{$ce['status']}";
                delAddGroupItem($groups, $seen, 'certificates', 'Issued Certificates', 'protected', 'certificates', (int)$ce['id'], [
                    'name'       => 'Certificate',
                    'identifier' => (string)$ce['certificate_id'],
                    'status'     => ucfirst((string)($ce['status'] ?? 'valid')),
                    'action'     => 'protected',
                    'reason'     => 'Permanent credential record — use Revoke instead of deleting.',
                ]);
            }
        }

        $notifs = delFetchAll($pdo, "SELECT * FROM `notifications` WHERE `entity_type` = 'student' AND `entity_id` = ?", [$recordId]);
        foreach ($notifs as $n) {
            $fpParts[] = "notifications:{$n['id']}";
            delAddGroupItem($groups, $seen, 'notifications', 'Notifications', 'delete', 'notifications', (int)$n['id'], [
                'name' => (string)($n['title'] ?? 'Notification'), 'identifier' => 'NTF-' . $n['id'], 'status' => 'Linked', 'action' => 'delete',
            ]);
        }

        if ($hasProtected) {
            $warnings[] = 'This student has protected dependencies (issued certificates, payment allocations, or ACETECH links). Permanent deletion is blocked to preserve historical integrity.';
        }

        $planMeta['ids'] = [
            'account_ids'       => delIntList(array_column($sAccts, 'id')),
            'token_ids'         => $sTokIds,
            'deletable_req_ids' => $delReqIds,
            'notif_ids'         => delIntList(array_column($notifs, 'id')),
            'has_protected'     => $hasProtected,
        ];
        $planMeta['tables_touched'] = ['students', 'student_courses', 'student_accounts', 'student_account_tokens', 'student_inquiries', 'certificate_requests', 'notifications'];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // 3. COURSES (Archive OR Eligible Permanent Delete)
    // ──────────────────────────────────────────────────────────────────────────
    elseif ($entity === 'courses') {
        $rows = delFetchAll($pdo, 'SELECT * FROM `courses` WHERE `id` = ? LIMIT 1', [$recordId]);
        $targetRow = $rows[0] ?? null;
        if (!$targetRow) {
            return ['success' => false, 'code' => 404, 'message' => 'Course not found.'];
        }
        $recordName  = (string)($targetRow['title'] ?: $targetRow['name']);
        $recordIdent = (string)($targetRow['course_code'] ?: ('CRS-' . $recordId));
        $snapshotTables['courses'] = [$targetRow];

        $mode = ($mode === 'delete') ? 'delete' : 'archive';
        $planMeta['mode'] = $mode;
        $resolutionOptions = [
            ['value' => 'archive', 'label' => 'Archive Course (Recommended)', 'desc' => 'Hides course safely while preserving all historical student enrollments, certificates, and numbering history.'],
            ['value' => 'delete',  'label' => 'Permanently Delete Course',    'desc' => 'Allowed only when no issued certificates, certificate requests, or protected ACETECH enrollments exist.'],
        ];

        if ($mode === 'delete') {
            delAddFile($files, 'courses_thumbnails', $targetRow['thumbnail_path'] ?? null);
            delAddFile($files, 'courses_syllabus', $targetRow['syllabus'] ?? null);
        }

        $instCourses = delFetchAll($pdo, 'SELECT ic.*, c.centre_name, c.centre_code FROM `institute_courses` ic LEFT JOIN `centres` c ON c.id = ic.centre_id WHERE ic.course_id = ?', [$recordId]);
        foreach ($instCourses as $ic) {
            $fpParts[] = "institute_courses:{$ic['id']}";
            delAddGroupItem($groups, $seen, 'institute_courses', 'Institute Course Assignments', $mode === 'archive' ? 'retain' : 'detach', 'institute_courses', (int)$ic['id'], [
                'name'       => (string)($ic['centre_name'] ?: ('Centre #' . $ic['centre_id'])),
                'identifier' => (string)($ic['centre_code'] ?: ('CID-' . $ic['centre_id'])),
                'status'     => 'Authorized',
                'action'     => $mode === 'archive' ? 'retain' : 'detach',
            ]);
        }

        $enrs = delFetchAll($pdo, 'SELECT sc.*, s.full_name, s.student_id AS stu_code FROM `student_courses` sc LEFT JOIN `students` s ON s.id = sc.student_id WHERE sc.course_id = ?', [$recordId]);
        if ($enrs) {
            $snapshotTables['student_courses'] = $enrs;
            foreach ($enrs as $e) {
                $isAce = strtolower((string)($e['registration_source'] ?? '')) === 'acetech';
                $fpParts[] = "student_courses:{$e['id']}:{$e['status']}";
                if ($mode === 'delete') {
                    $hasProtected = true;
                    if ($isAce) $hasAcetech = true;
                }
                delAddGroupItem($groups, $seen, 'student_courses', 'Student Enrollments', $mode === 'archive' ? 'retain' : 'protected', 'student_courses', (int)$e['id'], [
                    'name'       => (string)($e['full_name'] ?: ('Student #' . $e['student_id'])),
                    'identifier' => (string)($e['enrollment_no'] ?: $e['stu_code']),
                    'status'     => ucfirst((string)$e['status']),
                    'action'     => $mode === 'archive' ? 'retain' : 'protected',
                    'reason'     => $mode === 'delete' ? 'Course enrollment history prevents hard deletion — archive instead.' : 'Preserved when archived.',
                ]);
            }
        }

        $inqLinks = delFetchAll($pdo, 'SELECT sic.*, si.full_name, si.application_no, si.status FROM `student_inquiry_courses` sic LEFT JOIN `student_inquiries` si ON si.id = sic.inquiry_id WHERE sic.course_id = ?', [$recordId]);
        foreach ($inqLinks as $il) {
            $fpParts[] = "student_inquiry_courses:{$il['id']}";
            delAddGroupItem($groups, $seen, 'student_inquiry_courses', 'Student Inquiry Course Links', $mode === 'archive' ? 'retain' : 'detach', 'student_inquiry_courses', (int)$il['id'], [
                'name' => (string)($il['full_name'] ?: ('Inquiry #' . $il['inquiry_id'])), 'identifier' => (string)($il['application_no'] ?: ('INQ-' . $il['inquiry_id'])), 'status' => (string)$il['status'], 'action' => $mode === 'archive' ? 'retain' : 'detach',
            ]);
        }

        $certReqs = delFetchAll($pdo, 'SELECT * FROM `certificate_requests` WHERE `course_id` = ?', [$recordId]);
        foreach ($certReqs as $cr) {
            $fpParts[] = "certificate_requests:{$cr['id']}:{$cr['status']}";
            if ($mode === 'delete') $hasProtected = true;
            delAddGroupItem($groups, $seen, 'certificate_requests', 'Certificate Requests', $mode === 'archive' ? 'retain' : 'protected', 'certificate_requests', (int)$cr['id'], [
                'name' => 'Certificate Request', 'identifier' => (string)($cr['request_no'] ?: ('REQ-' . $cr['id'])), 'status' => ucfirst((string)$cr['status']), 'action' => $mode === 'archive' ? 'retain' : 'protected',
            ]);
        }

        $certs = delFetchAll($pdo, 'SELECT * FROM `certificates` WHERE `course_id` = ?', [$recordId]);
        foreach ($certs as $ce) {
            $fpParts[] = "certificates:{$ce['id']}:{$ce['status']}";
            if ($mode === 'delete') $hasProtected = true;
            delAddGroupItem($groups, $seen, 'certificates', 'Issued Certificates', $mode === 'archive' ? 'retain' : 'protected', 'certificates', (int)$ce['id'], [
                'name' => 'Certificate', 'identifier' => (string)$ce['certificate_id'], 'status' => ucfirst((string)$ce['status']), 'action' => $mode === 'archive' ? 'retain' : 'protected',
            ]);
        }

        if ($mode === 'delete' && $hasProtected) {
            $warnings[] = 'This course has student enrollments, certificate requests, or issued certificates. Use "Archive Course (Recommended)" to preserve historical verification records and enrollment counters.';
        }
        $planMeta['ids'] = ['has_protected' => $hasProtected];
        $planMeta['tables_touched'] = ['courses', 'institute_courses', 'student_inquiry_courses'];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // 4. COURSE CATEGORIES (Detach / Move / Cascade Eligible Courses)
    // ──────────────────────────────────────────────────────────────────────────
    elseif ($entity === 'course_categories') {
        $rows = delFetchAll($pdo, 'SELECT * FROM `course_categories` WHERE `id` = ? LIMIT 1', [$recordId]);
        $targetRow = $rows[0] ?? null;
        if (!$targetRow) {
            return ['success' => false, 'code' => 404, 'message' => 'Category not found.'];
        }
        $recordName  = (string)$targetRow['name'];
        $recordIdent = (string)($targetRow['slug'] ?: ('CAT-' . $recordId));
        $snapshotTables['course_categories'] = [$targetRow];

        if (!in_array($mode, ['detach', 'move', 'cascade_courses'], true)) {
            $mode = 'detach';
        }
        $planMeta['mode'] = $mode;

        $otherCats = delFetchAll($pdo, 'SELECT `id`, `name` FROM `course_categories` WHERE `id` != ? ORDER BY `name` ASC', [$recordId]);
        $resolutionOptions = [
            ['value' => 'detach',          'label' => 'Delete Category & Keep Courses Uncategorized', 'desc' => 'Safely sets linked courses to Uncategorized.'],
            ['value' => 'move',            'label' => 'Move Courses to Another Category & Delete',    'desc' => 'Reassigns linked courses to the selected category before deleting this one.', 'targets' => $otherCats],
            ['value' => 'cascade_courses', 'label' => 'Delete Category & Eligible Unused Courses',    'desc' => 'Permanently deletes only courses with zero enrollments/certificates; protects courses with history.'],
        ];

        $courses = delFetchAll($pdo, 'SELECT `id`, COALESCE(NULLIF(`title`,\'\'), `name`) AS `title`, `course_code`, `status`, `thumbnail_path`, `syllabus` FROM `courses` WHERE `category_id` = ?', [$recordId]);
        $eligibleCourseIds = [];
        if ($courses) {
            $snapshotTables['courses'] = $courses;
            foreach ($courses as $c) {
                $cid = (int)$c['id'];
                $fpParts[] = "courses:{$cid}:{$c['status']}";
                $act = $mode === 'move' ? 'detach' : 'detach';
                $rsn = $mode === 'move' ? 'Reassigned to selected category.' : 'Preserved as Uncategorized.';
                if ($mode === 'cascade_courses') {
                    $enrCnt = (int)(delFetchAll($pdo, 'SELECT COUNT(*) AS cnt FROM `student_courses` WHERE `course_id` = ?', [$cid])[0]['cnt'] ?? 0);
                    $crCnt  = (int)(delFetchAll($pdo, 'SELECT COUNT(*) AS cnt FROM `certificate_requests` WHERE `course_id` = ?', [$cid])[0]['cnt'] ?? 0);
                    $ceCnt  = (int)(delFetchAll($pdo, 'SELECT COUNT(*) AS cnt FROM `certificates` WHERE `course_id` = ?', [$cid])[0]['cnt'] ?? 0);
                    if ($enrCnt === 0 && $crCnt === 0 && $ceCnt === 0) {
                        $eligibleCourseIds[] = $cid;
                        $act = 'delete';
                        $rsn = 'Unused course (zero enrollments/certificates).';
                        delAddFile($files, 'courses_thumbnails', $c['thumbnail_path'] ?? null);
                        delAddFile($files, 'courses_syllabus', $c['syllabus'] ?? null);
                    } else {
                        $hasProtected = true;
                        $act = 'protected';
                        $rsn = "Has {$enrCnt} enrollment(s), {$crCnt} request(s), {$ceCnt} cert(s) — preserved as Uncategorized.";
                    }
                }
                delAddGroupItem($groups, $seen, 'courses', 'Linked Courses', $act === 'delete' ? 'delete' : ($act === 'protected' ? 'protected' : 'detach'), 'courses', $cid, [
                    'name'       => (string)$c['title'],
                    'identifier' => (string)($c['course_code'] ?: ('CRS-' . $cid)),
                    'status'     => !empty($c['status']) ? 'Active' : 'Hidden',
                    'action'     => $act,
                    'reason'     => $rsn,
                ]);
            }
        }

        if ($mode === 'move' && $planMeta['target_category_id'] <= 0 && !empty($otherCats)) {
            $planMeta['target_category_id'] = (int)$otherCats[0]['id'];
        }
        $planMeta['ids'] = ['eligible_course_ids' => $eligibleCourseIds, 'has_protected' => $hasProtected];
        $planMeta['tables_touched'] = ['course_categories', 'courses'];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // 5. STUDENT INQUIRIES
    // ──────────────────────────────────────────────────────────────────────────
    elseif ($entity === 'student_inquiries') {
        $rows = delFetchAll($pdo, 'SELECT * FROM `student_inquiries` WHERE `id` = ? LIMIT 1', [$recordId]);
        $targetRow = $rows[0] ?? null;
        if (!$targetRow) {
            return ['success' => false, 'code' => 404, 'message' => 'Student inquiry not found.'];
        }
        $recordName  = (string)$targetRow['full_name'];
        $recordIdent = (string)($targetRow['application_no'] ?: ('INQ-' . $recordId));
        $snapshotTables['student_inquiries'] = [$targetRow];
        delAddFile($files, 'students', $targetRow['profile_photo'] ?? null);

        $isAce = strtolower((string)($targetRow['registration_source'] ?? '')) === 'acetech';
        if ($isAce) {
            $hasAcetech   = true;
            $hasProtected = true;
            $warnings[]   = 'ACETECH-linked student inquiry is protected and cannot be deleted.';
        }

        if (($targetRow['status'] ?? '') === 'Accepted' || !empty($targetRow['approved_student_id'])) {
            $hasProtected = true;
            $sid = (int)($targetRow['approved_student_id'] ?? 0);
            if ($sid > 0) {
                $stu = delFetchAll($pdo, 'SELECT `id`, `full_name`, `student_id`, `status` FROM `students` WHERE `id` = ? LIMIT 1', [$sid])[0] ?? null;
                if ($stu) {
                    $fpParts[] = "students:{$sid}:{$stu['status']}";
                    delAddGroupItem($groups, $seen, 'linked_student', 'Linked Enrolled Student (Preserved)', 'retain', 'students', $sid, [
                        'name'       => (string)$stu['full_name'],
                        'identifier' => (string)$stu['student_id'],
                        'status'     => (string)$stu['status'],
                        'action'     => 'retain',
                        'reason'     => 'Deleting an accepted inquiry is blocked to preserve admission audit history.',
                    ]);
                }
            }
            $warnings[] = 'Accepted inquiries are linked to enrolled student records and are protected from deletion.';
        }

        $courseLinks = delFetchAll($pdo, 'SELECT sic.*, COALESCE(NULLIF(c.title,\'\'), c.name) AS course_title, c.course_code FROM `student_inquiry_courses` sic LEFT JOIN `courses` c ON c.id = sic.course_id WHERE sic.inquiry_id = ?', [$recordId]);
        if ($courseLinks) {
            $snapshotTables['student_inquiry_courses'] = $courseLinks;
            foreach ($courseLinks as $cl) {
                $fpParts[] = "student_inquiry_courses:{$cl['id']}";
                delAddGroupItem($groups, $seen, 'inquiry_courses', 'Selected Courses (Courses Retained)', 'detach', 'student_inquiry_courses', (int)$cl['id'], [
                    'name'       => (string)($cl['course_title'] ?: ('Course #' . $cl['course_id'])),
                    'identifier' => (string)($cl['course_code'] ?: ('CRS-' . $cl['course_id'])),
                    'status'     => 'Linked',
                    'action'     => 'detach',
                ]);
            }
        }
        $planMeta['mode'] = 'delete';
        $planMeta['ids'] = ['has_protected' => $hasProtected];
        $planMeta['tables_touched'] = ['student_inquiries', 'student_inquiry_courses'];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // 6. INSTITUTE INQUIRIES
    // ──────────────────────────────────────────────────────────────────────────
    elseif ($entity === 'institute_inquiries') {
        $rows = delFetchAll($pdo, 'SELECT * FROM `institute_inquiries` WHERE `id` = ? LIMIT 1', [$recordId]);
        $targetRow = $rows[0] ?? null;
        if (!$targetRow) {
            return ['success' => false, 'code' => 404, 'message' => 'Institute inquiry not found.'];
        }
        $recordName  = (string)$targetRow['institute_name'];
        $recordIdent = (string)($targetRow['inquiry_no'] ?: ('INST-' . $recordId));
        $snapshotTables['institute_inquiries'] = [$targetRow];
        delAddFile($files, 'institute_owners', $targetRow['owner_photo'] ?? null);

        if (($targetRow['status'] ?? '') === 'approved' || !empty($targetRow['centre_id'])) {
            $hasProtected = true;
            $cid = (int)($targetRow['centre_id'] ?? 0);
            if ($cid > 0) {
                $ce = delFetchAll($pdo, 'SELECT `id`, `centre_name`, `centre_code`, `auth_status` FROM `centres` WHERE `id` = ? LIMIT 1', [$cid])[0] ?? null;
                if ($ce) {
                    $fpParts[] = "centres:{$cid}:{$ce['auth_status']}";
                    delAddGroupItem($groups, $seen, 'linked_centre', 'Linked Authorized Institute (Preserved)', 'retain', 'centres', $cid, [
                        'name'       => (string)$ce['centre_name'],
                        'identifier' => (string)$ce['centre_code'],
                        'status'     => ucfirst((string)$ce['auth_status']),
                        'action'     => 'retain',
                        'reason'     => 'Approved partner application linked to authorized institute is protected.',
                    ]);
                }
            }
            $warnings[] = 'Approved institute applications are linked to authorized centres and are protected from deletion.';
        }
        $planMeta['mode'] = 'delete';
        $planMeta['ids'] = ['has_protected' => $hasProtected];
        $planMeta['tables_touched'] = ['institute_inquiries'];
    }

    // Compute exact deduplicated action counts
    $counts = [
        'total_linked'    => 0,
        'groups'          => count($groups),
        'delete'          => 0,
        'retain'          => 0,
        'detach'          => 0,
        'archive'         => 0,
        'revoke'          => 0,
        'reverse_payment' => 0,
        'protected'       => 0,
    ];
    foreach ($groups as $g) {
        foreach ($g['items'] as $it) {
            $counts['total_linked']++;
            $a = (string)($it['action'] ?? 'retain');
            if (isset($counts[$a])) {
                $counts[$a]++;
            } else {
                $counts['retain']++;
            }
        }
    }

    // Build preview groups (paginated slice per group, full totals preserved!)
    $previewGroups = [];
    foreach ($groups as $g) {
        $previewGroups[] = [
            'key'       => $g['key'],
            'label'     => $g['label'],
            'action'    => $g['action'],
            'total'     => $g['total'],
            'items'     => array_slice($g['items'], 0, $previewLimit),
            'truncated' => $g['total'] > $previewLimit,
        ];
    }

    sort($fpParts);
    $fingerprint = hash('sha256', $entity . '|' . $recordId . '|' . $planMeta['mode'] . '|' . $planMeta['target_category_id'] . '|' . implode(';', $fpParts));

    $requiresAdvanced = ($counts['total_linked'] > 0) || ($entity === 'institutes') || ($entity === 'students' && $counts['total_linked'] > 0) || $hasProtected || $hasAcetech;

    // Can execute?
    $canExecute = true;
    $blockReason = '';
    if ($entity === 'institutes' && $planMeta['mode'] === 'cascade' && $hasProtected) {
        $canExecute = false;
        $blockReason = 'Permanent deletion is blocked by protected records (issued certificates, verified payments, or ACETECH links). Switch to "Deactivate / Suspend Institute Instead" to safely pause it.';
    } elseif ($entity === 'students' && $hasProtected) {
        $canExecute = false;
        $blockReason = 'Permanent deletion is blocked by protected records (issued certificates, payment allocations, or ACETECH links).';
    } elseif ($entity === 'courses' && $planMeta['mode'] === 'delete' && $hasProtected) {
        $canExecute = false;
        $blockReason = 'Permanent deletion is blocked by linked enrollments/certificates. Switch to "Archive Course (Recommended)".';
    } elseif (in_array($entity, ['student_inquiries', 'institute_inquiries'], true) && $hasProtected) {
        $canExecute = false;
        $blockReason = $warnings[0] ?? 'This inquiry is protected from permanent deletion.';
    }

    // Build file preview info (checking shared references safely)
    $filePreview = [];
    foreach ($files as $fe) {
        $refs = function_exists('countUploadReferences') ? countUploadReferences($fe['path']) : 1;
        $filePreview[] = [
            'category' => $fe['category'],
            'name'     => basename($fe['path']),
            'shared'   => $refs > 1,
        ];
    }

    return [
        'success'            => true,
        'entity'             => $entity,
        'entity_label'       => $meta['label'],
        'record_id'          => $recordId,
        'record_name'        => $recordName,
        'record_identifier'  => $recordIdent,
        'mode'               => $planMeta['mode'],
        'has_dependencies'   => $counts['total_linked'] > 0,
        'has_protected'      => $hasProtected,
        'has_acetech'        => $hasAcetech,
        'requires_advanced'  => $requiresAdvanced,
        'can_execute'        => $canExecute,
        'block_reason'       => $blockReason,
        'counts'             => $counts,
        'groups'             => $previewGroups,
        '_all_groups'        => $groups, // internal (stripped before JSON output)
        'files'              => $filePreview,
        '_files_raw'         => array_values($files),
        'warnings'           => $warnings,
        'resolution_options' => $resolutionOptions,
        'fingerprint'        => $fingerprint,
        '_plan_meta'         => $planMeta,
        '_snapshot_tables'   => $snapshotTables,
    ];
}

/**
 * Strip internal keys before sending analysis to browser JSON.
 */
function publicizeDeletionAnalysis(array $analysis): array
{
    unset($analysis['_all_groups'], $analysis['_files_raw'], $analysis['_plan_meta'], $analysis['_snapshot_tables']);
    return $analysis;
}

/**
 * Store a short-lived single-use deletion plan in server session.
 */
function storeDeletionPlan(int $adminId, array $analysis, array $options): string
{
    if (!isset($_SESSION['acesd_deletion_plans']) || !is_array($_SESSION['acesd_deletion_plans'])) {
        $_SESSION['acesd_deletion_plans'] = [];
    }
    // Prune expired plans
    $now = time();
    foreach ($_SESSION['acesd_deletion_plans'] as $tok => $p) {
        if (($p['expires_at'] ?? 0) < $now || !empty($p['used'])) {
            unset($_SESSION['acesd_deletion_plans'][$tok]);
        }
    }
    if (count($_SESSION['acesd_deletion_plans']) >= DELETION_PLAN_MAX_STORED) {
        array_shift($_SESSION['acesd_deletion_plans']);
    }

    $token = bin2hex(random_bytes(32));
    $_SESSION['acesd_deletion_plans'][$token] = [
        'token'              => $token,
        'admin_id'           => $adminId,
        'entity'             => $analysis['entity'],
        'record_id'          => $analysis['record_id'],
        'identifier'         => $analysis['record_identifier'],
        'mode'               => $analysis['mode'],
        'target_category_id' => (int)($options['target_category_id'] ?? 0),
        'fingerprint'        => $analysis['fingerprint'],
        'requires_advanced'  => $analysis['requires_advanced'],
        'created_at'         => $now,
        'expires_at'         => $now + DELETION_PLAN_TTL_SECONDS,
        'used'               => false,
    ];
    return $token;
}

/**
 * Consume & validate a single-use deletion plan token bound to admin, entity, and record.
 */
function consumeDeletionPlan(string $token, int $adminId, string $entity, int $recordId): array
{
    if ($token === '' || !isset($_SESSION['acesd_deletion_plans'][$token])) {
        return ['ok' => false, 'code' => 409, 'message' => 'Deletion preview expired or already used. Please open the delete review again.'];
    }
    $plan = $_SESSION['acesd_deletion_plans'][$token];
    unset($_SESSION['acesd_deletion_plans'][$token]); // single-use

    if ((int)($plan['expires_at'] ?? 0) < time()) {
        return ['ok' => false, 'code' => 409, 'message' => 'Deletion preview expired. Please review the dependencies again.'];
    }
    if ((int)($plan['admin_id'] ?? 0) !== $adminId || (string)$plan['entity'] !== $entity || (int)$plan['record_id'] !== $recordId) {
        return ['ok' => false, 'code' => 403, 'message' => 'Deletion plan mismatch. Operation aborted.'];
    }
    return ['ok' => true, 'plan' => $plan];
}

/**
 * Execute an approved deletion plan inside a strict InnoDB transaction with:
 *  - Fresh permission re-verification
 *  - Fresh dependency recalculation & fingerprint staleness check
 *  - Private redacted recovery snapshot before high-impact permanent deletion
 *  - Dependency-ordered SQL execution (NEVER SET FOREIGN_KEY_CHECKS=0)
 *  - Post-commit safe uploaded file cleanup
 *  - Detailed redacted audit log entry
 */
function executeApprovedDeletionPlan(array $plan, array $actor, array $confirmation): array
{
    $entities = getSupportedDeletionEntities();
    $entity   = (string)($plan['entity'] ?? '');
    $recordId = (int)($plan['record_id'] ?? 0);
    $mode     = (string)($plan['mode'] ?? '');
    $adminId  = (int)($actor['id'] ?? 0);
    $role     = (string)($actor['role'] ?? '');

    if (!isset($entities[$entity]) || $recordId <= 0) {
        return ['success' => false, 'code' => 400, 'message' => 'Invalid deletion plan entity or ID.'];
    }
    $meta = $entities[$entity];

    // 1. Authorization gates
    if ($adminId <= 0 || ($actor['type'] ?? '') !== 'admin') {
        return ['success' => false, 'code' => 401, 'message' => 'Authentication required.'];
    }
    if (!userCanAccess($meta['role_perm'])) {
        return ['success' => false, 'code' => 403, 'message' => 'You do not have role permission for this module.'];
    }
    if (!isMainAdminDeleteEnabled($meta['module_key'])) {
        return ['success' => false, 'code' => 403, 'message' => 'Delete permission for ' . $meta['label'] . ' is currently disabled in Delete Permissions settings.'];
    }

    $reason = mb_substr(trim((string)($confirmation['reason'] ?? '')), 0, 500);
    $options = [
        'mode'               => $mode,
        'target_category_id' => (int)($plan['target_category_id'] ?? 0),
    ];

    // 2. Recalculate fresh dependencies & check staleness BEFORE touching DB
    $pdo = getPdo();
    $fresh = analyzeRecordDependencies($entity, $recordId, $options, $pdo);
    if (empty($fresh['success'])) {
        return ['success' => false, 'code' => (int)($fresh['code'] ?? 404), 'message' => (string)$fresh['message']];
    }
    if (!$fresh['can_execute']) {
        logDeniedDeletionAttempt($meta['module_key'], $recordId, (string)$fresh['block_reason'], $actor);
        return ['success' => false, 'code' => 409, 'message' => (string)$fresh['block_reason']];
    }
    if (!hash_equals((string)$plan['fingerprint'], (string)$fresh['fingerprint'])) {
        return [
            'success' => false,
            'code'    => 409,
            'stale'   => true,
            'message' => 'Linked records changed since you opened this preview. Please review the refreshed impact summary before confirming.',
        ];
    }

    // 3. Enforce advanced confirmation requirements for high-impact / dependent / permanent operations
    $isAdvanced = !empty($fresh['requires_advanced']) && $mode !== 'archive';
    if ($isAdvanced) {
        if (!isHighestAdminRole($role)) {
            return ['success' => false, 'code' => 403, 'message' => 'Only the highest authorized main administrator can execute dependency-aware cascade deletion.'];
        }
        if (mb_strlen($reason) < 5) {
            return ['success' => false, 'code' => 400, 'message' => 'Please enter a brief deletion reason (at least 5 characters).'];
        }
        $typed = trim((string)($confirmation['typed_identifier'] ?? ''));
        if ($typed === '' || strcasecmp($typed, (string)$fresh['record_identifier']) !== 0) {
            return ['success' => false, 'code' => 400, 'message' => 'Typed confirmation does not match "' . $fresh['record_identifier'] . '".'];
        }
        if (empty($confirmation['ack_checkbox'])) {
            return ['success' => false, 'code' => 400, 'message' => 'Please check the confirmation box acknowledging this action cannot be undone.'];
        }
        // Re-authenticate acting admin password using existing secure rate-limited helper
        if (!function_exists('verifyActingAdminReauth')) {
            return ['success' => false, 'code' => 500, 'message' => 'Administrator re-authentication service unavailable.'];
        }
        $reauth = verifyActingAdminReauth($adminId, (string)($confirmation['admin_password'] ?? ''));
        if (empty($reauth['ok'])) {
            return ['success' => false, 'code' => 403, 'message' => (string)($reauth['message'] ?? 'Current administrator password is incorrect.')];
        }
    }

    // 4. Verify InnoDB support across touched tables
    $innodbCheck = assertTablesAreInnoDb($pdo, $fresh['_plan_meta']['tables_touched'] ?? [$meta['table']]);
    if (!$innodbCheck['ok']) {
        return ['success' => false, 'code' => 500, 'message' => $innodbCheck['message']];
    }

    // 5. Create private redacted recovery snapshot for high-impact permanent deletion
    $backupRef = '';
    if ($mode !== 'archive') {
        $snap = createDeletionRecoverySnapshot($entity, $recordId, (string)$fresh['record_identifier'], $adminId, $reason, $fresh['_snapshot_tables']);
        if (empty($snap['success']) && $isAdvanced) {
            return ['success' => false, 'code' => 500, 'message' => (string)$snap['message']];
        }
        $backupRef = (string)($snap['ref'] ?? '');
    }

    // 6. Execute inside strict transaction in child-to-parent order (NO FK_CHECKS=0!)
    $deletedCounts  = [];
    $detachedCounts = [];
    $archivedCounts = [];
    $ids = $fresh['_plan_meta']['ids'] ?? [];
    $totalDeleted = 0;

    $pdo->beginTransaction();
    try {
        // Lock target row FOR UPDATE
        $lockStmt = $pdo->prepare("SELECT `id` FROM `{$meta['table']}` WHERE `id` = ? LIMIT 1 FOR UPDATE");
        $lockStmt->execute([$recordId]);
        if (!$lockStmt->fetchColumn()) {
            $pdo->rollBack();
            return ['success' => false, 'code' => 404, 'message' => 'Target record no longer exists.'];
        }

        // Re-check fingerprint while locked to guard against race conditions
        $lockedCheck = analyzeRecordDependencies($entity, $recordId, $options, $pdo);
        if (empty($lockedCheck['success']) || !hash_equals((string)$plan['fingerprint'], (string)$lockedCheck['fingerprint'])) {
            $pdo->rollBack();
            return ['success' => false, 'code' => 409, 'stale' => true, 'message' => 'Concurrent change detected while locking record. Transaction rolled back cleanly.'];
        }

        if ($entity === 'institutes') {
            if ($mode === 'archive') {
                $pdo->prepare("UPDATE `centres` SET `status` = 0, `auth_status` = 'suspended', `updated_at` = NOW() WHERE `id` = ?")->execute([$recordId]);
                if (!empty($ids['account_ids'])) {
                    $ph = delPlaceholders($ids['account_ids']);
                    $st = $pdo->prepare("UPDATE `institute_accounts` SET `is_active` = 0 WHERE `id` IN ({$ph})");
                    $st->execute($ids['account_ids']);
                    $archivedCounts['institute_accounts'] = $st->rowCount();
                }
                $archivedCounts['centres'] = 1;
            } else {
                // Delete notifications
                if (!empty($ids['notif_ids'])) {
                    $ph = delPlaceholders($ids['notif_ids']);
                    $st = $pdo->prepare("DELETE FROM `notifications` WHERE `id` IN ({$ph})");
                    $st->execute($ids['notif_ids']);
                    $deletedCounts['notifications'] = $st->rowCount();
                }
                // Delete eligible unpaid/unissued certificate requests & non-verified payments
                if (!empty($ids['deletable_pay_ids'])) {
                    $ph = delPlaceholders($ids['deletable_pay_ids']);
                    $pdo->prepare("DELETE FROM `institute_payment_allocations` WHERE `payment_id` IN ({$ph})")->execute($ids['deletable_pay_ids']);
                    $st = $pdo->prepare("DELETE FROM `institute_payments` WHERE `id` IN ({$ph})");
                    $st->execute($ids['deletable_pay_ids']);
                    $deletedCounts['institute_payments'] = $st->rowCount();
                }
                if (!empty($ids['deletable_req_ids'])) {
                    $ph = delPlaceholders($ids['deletable_req_ids']);
                    $st = $pdo->prepare("DELETE FROM `certificate_requests` WHERE `id` IN ({$ph})");
                    $st->execute($ids['deletable_req_ids']);
                    $deletedCounts['certificate_requests'] = $st->rowCount();
                }
                // Delete student_inquiry_courses + eligible student inquiries; detach retained inquiries
                if (!empty($ids['deletable_inq_ids'])) {
                    $ph = delPlaceholders($ids['deletable_inq_ids']);
                    $pdo->prepare("DELETE FROM `student_inquiry_courses` WHERE `inquiry_id` IN ({$ph})")->execute($ids['deletable_inq_ids']);
                    $st = $pdo->prepare("DELETE FROM `student_inquiries` WHERE `id` IN ({$ph})");
                    $st->execute($ids['deletable_inq_ids']);
                    $deletedCounts['student_inquiries'] = $st->rowCount();
                }
                if (!empty($ids['retain_inq_ids'])) {
                    $ph = delPlaceholders($ids['retain_inq_ids']);
                    $st = $pdo->prepare("UPDATE `student_inquiries` SET `centre_id` = NULL WHERE `id` IN ({$ph})");
                    $st->execute($ids['retain_inq_ids']);
                    $detachedCounts['student_inquiries'] = $st->rowCount();
                }
                // Detach institute_inquiries
                $st = $pdo->prepare('UPDATE `institute_inquiries` SET `centre_id` = NULL WHERE `centre_id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() > 0) $detachedCounts['institute_inquiries'] = $st->rowCount();

                // Delete enrollments belonging to this centre
                $st = $pdo->prepare('DELETE FROM `student_courses` WHERE `centre_id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() > 0) $deletedCounts['student_courses'] = $st->rowCount();

                // Delete exclusively owned eligible students (and their accounts/tokens)
                if (!empty($ids['exclusive_stu_ids'])) {
                    $ph = delPlaceholders($ids['exclusive_stu_ids']);
                    $pdo->prepare("UPDATE `student_inquiries` SET `approved_student_id` = NULL WHERE `approved_student_id` IN ({$ph})")->execute($ids['exclusive_stu_ids']);
                    $saRows = delFetchAll($pdo, "SELECT `id` FROM `student_accounts` WHERE `student_id` IN ({$ph})", $ids['exclusive_stu_ids']);
                    $saIds = delIntList(array_column($saRows, 'id'));
                    if ($saIds) {
                        $saph = delPlaceholders($saIds);
                        $pdo->prepare("DELETE FROM `student_account_tokens` WHERE `account_id` IN ({$saph})")->execute($saIds);
                        $pdo->prepare("DELETE FROM `student_accounts` WHERE `id` IN ({$saph})")->execute($saIds);
                    }
                    $st = $pdo->prepare("DELETE FROM `students` WHERE `id` IN ({$ph})");
                    $st->execute($ids['exclusive_stu_ids']);
                    $deletedCounts['students'] = $st->rowCount();
                }
                // Delete institute_courses, delegated grants/sessions, portal accounts
                $st = $pdo->prepare('DELETE FROM `institute_courses` WHERE `centre_id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() > 0) $detachedCounts['institute_courses'] = $st->rowCount();

                $pdo->prepare('DELETE FROM `admin_institute_sessions` WHERE `centre_id` = ?')->execute([$recordId]);
                $pdo->prepare('DELETE FROM `admin_institute_access_grants` WHERE `centre_id` = ?')->execute([$recordId]);

                if (!empty($ids['account_ids'])) {
                    $ph = delPlaceholders($ids['account_ids']);
                    $st = $pdo->prepare("DELETE FROM `institute_accounts` WHERE `id` IN ({$ph})");
                    $st->execute($ids['account_ids']);
                    $deletedCounts['institute_accounts'] = $st->rowCount();
                }

                // Finally delete the centre row itself
                $st = $pdo->prepare('DELETE FROM `centres` WHERE `id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() !== 1) {
                    throw new RuntimeException('Expected to delete 1 centre row, affected ' . $st->rowCount());
                }
                $deletedCounts['centres'] = 1;
            }
        } elseif ($entity === 'students') {
            if (!empty($ids['notif_ids'])) {
                $ph = delPlaceholders($ids['notif_ids']);
                $st = $pdo->prepare("DELETE FROM `notifications` WHERE `id` IN ({$ph})");
                $st->execute($ids['notif_ids']);
                $deletedCounts['notifications'] = $st->rowCount();
            }
            if (!empty($ids['deletable_req_ids'])) {
                $ph = delPlaceholders($ids['deletable_req_ids']);
                $st = $pdo->prepare("DELETE FROM `certificate_requests` WHERE `id` IN ({$ph})");
                $st->execute($ids['deletable_req_ids']);
                $deletedCounts['certificate_requests'] = $st->rowCount();
            }
            if (!empty($ids['token_ids'])) {
                $ph = delPlaceholders($ids['token_ids']);
                $pdo->prepare("DELETE FROM `student_account_tokens` WHERE `id` IN ({$ph})")->execute($ids['token_ids']);
            }
            if (!empty($ids['account_ids'])) {
                $ph = delPlaceholders($ids['account_ids']);
                $st = $pdo->prepare("DELETE FROM `student_accounts` WHERE `id` IN ({$ph})");
                $st->execute($ids['account_ids']);
                $deletedCounts['student_accounts'] = $st->rowCount();
            }
            $st = $pdo->prepare('UPDATE `student_inquiries` SET `approved_student_id` = NULL WHERE `approved_student_id` = ?');
            $st->execute([$recordId]);
            if ($st->rowCount() > 0) $detachedCounts['student_inquiries'] = $st->rowCount();

            $st = $pdo->prepare('DELETE FROM `student_courses` WHERE `student_id` = ?');
            $st->execute([$recordId]);
            if ($st->rowCount() > 0) $deletedCounts['student_courses'] = $st->rowCount();

            $st = $pdo->prepare('DELETE FROM `students` WHERE `id` = ?');
            $st->execute([$recordId]);
            if ($st->rowCount() !== 1) {
                throw new RuntimeException('Expected to delete 1 student row.');
            }
            $deletedCounts['students'] = 1;
        } elseif ($entity === 'courses') {
            if ($mode === 'archive') {
                $pdo->prepare('UPDATE `courses` SET `status` = 0, `is_active` = 0 WHERE `id` = ?')->execute([$recordId]);
                $archivedCounts['courses'] = 1;
            } else {
                $st = $pdo->prepare('DELETE FROM `institute_courses` WHERE `course_id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() > 0) $detachedCounts['institute_courses'] = $st->rowCount();

                $st = $pdo->prepare('DELETE FROM `student_inquiry_courses` WHERE `course_id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() > 0) $detachedCounts['student_inquiry_courses'] = $st->rowCount();

                $st = $pdo->prepare('DELETE FROM `courses` WHERE `id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() !== 1) {
                    throw new RuntimeException('Expected to delete 1 course row.');
                }
                $deletedCounts['courses'] = 1;
            }
        } elseif ($entity === 'course_categories') {
            if ($mode === 'move') {
                $tgt = (int)($options['target_category_id'] ?? 0);
                $chk = $pdo->prepare('SELECT `id` FROM `course_categories` WHERE `id` = ? AND `id` != ? LIMIT 1');
                $chk->execute([$tgt, $recordId]);
                if (!$chk->fetchColumn()) {
                    throw new RuntimeException('Selected target category does not exist.');
                }
                $st = $pdo->prepare('UPDATE `courses` SET `category_id` = ? WHERE `category_id` = ?');
                $st->execute([$tgt, $recordId]);
                if ($st->rowCount() > 0) $detachedCounts['courses_moved'] = $st->rowCount();
            } elseif ($mode === 'cascade_courses') {
                $eligIds = $ids['eligible_course_ids'] ?? [];
                if (!empty($eligIds)) {
                    $ph = delPlaceholders($eligIds);
                    $pdo->prepare("DELETE FROM `institute_courses` WHERE `course_id` IN ({$ph})")->execute($eligIds);
                    $pdo->prepare("DELETE FROM `student_inquiry_courses` WHERE `course_id` IN ({$ph})")->execute($eligIds);
                    $st = $pdo->prepare("DELETE FROM `courses` WHERE `id` IN ({$ph})");
                    $st->execute($eligIds);
                    $deletedCounts['courses'] = $st->rowCount();
                }
                $st = $pdo->prepare('UPDATE `courses` SET `category_id` = NULL WHERE `category_id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() > 0) $detachedCounts['courses_uncategorized'] = $st->rowCount();
            } else {
                $st = $pdo->prepare('UPDATE `courses` SET `category_id` = NULL WHERE `category_id` = ?');
                $st->execute([$recordId]);
                if ($st->rowCount() > 0) $detachedCounts['courses_uncategorized'] = $st->rowCount();
            }
            $st = $pdo->prepare('DELETE FROM `course_categories` WHERE `id` = ?');
            $st->execute([$recordId]);
            if ($st->rowCount() !== 1) {
                throw new RuntimeException('Expected to delete 1 category row.');
            }
            $deletedCounts['course_categories'] = 1;
        } elseif ($entity === 'student_inquiries') {
            $pdo->prepare('DELETE FROM `student_inquiry_courses` WHERE `inquiry_id` = ?')->execute([$recordId]);
            $st = $pdo->prepare('DELETE FROM `student_inquiries` WHERE `id` = ?');
            $st->execute([$recordId]);
            if ($st->rowCount() !== 1) {
                throw new RuntimeException('Expected to delete 1 student inquiry row.');
            }
            $deletedCounts['student_inquiries'] = 1;
        } elseif ($entity === 'institute_inquiries') {
            $st = $pdo->prepare('DELETE FROM `institute_inquiries` WHERE `id` = ?');
            $st->execute([$recordId]);
            if ($st->rowCount() !== 1) {
                throw new RuntimeException('Expected to delete 1 institute inquiry row.');
            }
            $deletedCounts['institute_inquiries'] = 1;
        }

        // Remove institute-specific permission key inside app_settings after centre delete
        if ($entity === 'institutes' && $mode !== 'archive' && !empty($ids['has_inst_perm']) && function_exists('mutateDeletePermJsonSetting')) {
            $pdo->commit();
            mutateDeletePermJsonSetting(DELETE_PERM_SETTING_INST, static function (array $map) use ($recordId): array {
                unset($map[(string)$recordId]);
                return $map;
            }, $adminId);
        } else {
            $pdo->commit();
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [
            'success' => false,
            'code'    => 500,
            'message' => 'Deletion failed and all database changes were rolled back cleanly. Error: ' . $ex->getMessage(),
        ];
    }

    $totalDeleted  = array_sum($deletedCounts);
    $totalDetached = array_sum($detachedCounts);
    $totalArchived = array_sum($archivedCounts);

    // 7. Post-commit uploaded file cleanup
    $fileResult = ($mode === 'archive')
        ? ['cleaned' => [], 'pending' => [], 'skipped_shared' => []]
        : delCleanupFilesPostCommit($fresh['_files_raw'] ?? []);

    if (!empty($fileResult['pending'])) {
        $_SESSION['acesd_pending_file_cleanup'] = $fileResult['pending'];
    }

    // 8. Activity log (redacted, zero secrets)
    if (function_exists('logAdminActivity')) {
        $summary = sprintf(
            '%s %s "%s" (%s). Deleted: %d | Detached: %d | Archived: %d | Retained: %d | Files cleaned: %d%s%s',
            $mode === 'archive' ? 'Archived' : 'Deleted',
            $meta['label'],
            $fresh['record_name'],
            $fresh['record_identifier'],
            $totalDeleted,
            $totalDetached,
            $totalArchived,
            (int)($fresh['counts']['retain'] ?? 0),
            count($fileResult['cleaned']),
            $backupRef !== '' ? " | Backup: {$backupRef}" : '',
            $reason !== '' ? " | Reason: {$reason}" : ''
        );
        logAdminActivity($mode === 'archive' ? 'record_archived' : 'record_deletion_executed', $entity, $recordId, $summary, $adminId);
    }

    return [
        'success'          => true,
        'status'           => $mode === 'archive' ? 'archived' : 'deleted',
        'entity'           => $entity,
        'entity_label'     => $meta['label'],
        'record_name'      => $fresh['record_name'],
        'record_identifier'=> $fresh['record_identifier'],
        'deleted_count'    => $totalDeleted,
        'retained_count'   => (int)($fresh['counts']['retain'] ?? 0),
        'detached_count'   => $totalDetached,
        'archived_count'   => $totalArchived,
        'revoked_count'    => 0,
        'reversed_count'   => 0,
        'cleaned_files'    => count($fileResult['cleaned']),
        'pending_files'    => $fileResult['pending'],
        'skipped_shared'   => count($fileResult['skipped_shared']),
        'backup_ref'       => $backupRef,
        'breakdown'        => [
            'deleted'  => $deletedCounts,
            'detached' => $detachedCounts,
            'archived' => $archivedCounts,
        ],
        'executed_at'      => date('d M Y, h:i A'),
    ];
}
