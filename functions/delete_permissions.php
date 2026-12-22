<?php
declare(strict_types=1);

/**
 * Centralized Delete Permissions Registry, Page Inventory & Server-Side Authorization Service
 *
 * Single source of truth for:
 *  - Complete Main Admin & Institute Admin management page inventory
 *  - Classification: 'delete_supported', 'archive_only', 'protected', 'not_applicable'
 *  - UI Delete button visibility AND backend deletion authorization
 *  - Independent storage inside existing `app_settings` table (zero new tables):
 *      - `delete_permissions_main_admin`: JSON map of module_key => bool
 *      - `delete_permissions_institutes`: JSON map of "<centre_id>" => (module_key => bool)
 *  - Concurrency-safe transactional JSON merges (FOR UPDATE) so editing one institute
 *    or filtered subset never overwrites unrelated settings.
 *  - Global record protection rules ALWAYS apply regardless of toggle state.
 */

const DELETE_PERM_SETTING_MAIN = 'delete_permissions_main_admin';
const DELETE_PERM_SETTING_INST = 'delete_permissions_institutes';

/**
 * Complete Main Admin management page inventory grouped by actual sidebar structure.
 * Only entries with `classification` in ['delete_supported', 'archive_only'] expose ON/OFF toggles
 * and correspond to real, secured backend handlers.
 */
function getMainAdminPageInventory(): array
{
    return [
        // Dashboard
        [
            'id'             => 'ma_dashboard',
            'page_name'      => 'Dashboard',
            'group'          => 'Overview',
            'path'           => 'admin/index.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Read-only monitoring statistics and charts. No record deletion.',
        ],
        // Institutes
        [
            'id'             => 'ma_institute_inquiries',
            'page_name'      => 'Institute Inquiries',
            'group'          => 'Institutes',
            'path'           => 'admin/centres/applications.php',
            'classification' => 'delete_supported',
            'permission_key' => 'institute_inquiries',
            'role_perm'      => 'institute_applications_manage',
            'tooltip'        => 'Deletes eligible pending/under-review/rejected partner applications only. Approved applications linked to institutes are always protected.',
        ],
        [
            'id'             => 'ma_institutes',
            'page_name'      => 'Authorized Institutes',
            'group'          => 'Institutes',
            'path'           => 'admin/centres/index.php',
            'classification' => 'delete_supported',
            'permission_key' => 'institutes',
            'role_perm'      => 'centres_manage',
            'tooltip'        => 'Deletes eligible centres with no linked students, portal accounts, inquiries, certificates, or payments. Maps Add/Edit/Details pages.',
        ],
        // Students
        [
            'id'             => 'ma_student_inquiries',
            'page_name'      => 'Student Inquiries',
            'group'          => 'Students',
            'path'           => 'admin/students/inquiries.php',
            'classification' => 'delete_supported',
            'permission_key' => 'student_inquiries',
            'role_perm'      => 'students_manage',
            'tooltip'        => 'Deletes eligible Pending or Rejected student inquiries (also covers Rejected Inquiries page). Accepted and ACETECH inquiries are always protected.',
        ],
        [
            'id'             => 'ma_students',
            'page_name'      => 'All Students',
            'group'          => 'Students',
            'path'           => 'admin/students/index.php',
            'classification' => 'delete_supported',
            'permission_key' => 'students',
            'role_perm'      => 'students_manage',
            'tooltip'        => 'Deletes eligible uncertified student records without certificates, certificate requests, payments, or ACETECH links. Maps Add/Edit/View pages.',
        ],
        // Courses
        [
            'id'             => 'ma_courses',
            'page_name'      => 'Courses',
            'group'          => 'Courses',
            'path'           => 'admin/courses/index.php',
            'classification' => 'archive_only',
            'permission_key' => 'courses',
            'role_perm'      => 'courses_manage',
            'tooltip'        => 'Archive Only: sets course status to Hidden/Draft and never permanently deletes courses or linked enrollments. Maps Add/Edit/View pages.',
        ],
        [
            'id'             => 'ma_course_categories',
            'page_name'      => 'Course Categories',
            'group'          => 'Courses',
            'path'           => 'admin/categories/index.php',
            'classification' => 'delete_supported',
            'permission_key' => 'course_categories',
            'role_perm'      => 'courses_manage',
            'tooltip'        => 'Deletes course category labels while safely preserving linked courses as Uncategorized.',
        ],
        // Certificates
        [
            'id'             => 'ma_cert_requests',
            'page_name'      => 'Certificate Requests',
            'group'          => 'Certificates',
            'path'           => 'admin/certificates/requests.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: tied to fee calculations, student verification, and number allocation audit history. Use Reject instead of delete.',
        ],
        [
            'id'             => 'ma_cert_issued',
            'page_name'      => 'Issued Certificates',
            'group'          => 'Certificates',
            'path'           => 'admin/certificates/index.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: permanent credential verification records must never be deleted. Use the authorized Revoke workflow.',
        ],
        [
            'id'             => 'ma_cert_template',
            'page_name'      => 'Certificate Template',
            'group'          => 'Certificates',
            'path'           => 'admin/certificates/template.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: versioned template snapshots are preserved for historical issued certificates.',
        ],
        [
            'id'             => 'ma_cert_numbers',
            'page_name'      => 'Number Settings',
            'group'          => 'Certificates',
            'path'           => 'admin/certificates/number-settings.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: registration and enrollment counters cannot be deleted or reused.',
        ],
        [
            'id'             => 'ma_cert_signature',
            'page_name'      => 'Director Signature',
            'group'          => 'Certificates',
            'path'           => 'admin/certificates/signature.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: signature assets referenced by issued certificates are preserved for print integrity.',
        ],
        // Finance
        [
            'id'             => 'ma_cert_fees',
            'page_name'      => 'Certification Charge',
            'group'          => 'Finance',
            'path'           => 'admin/certificates/fees.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Global certification fee configuration. No deletable records.',
        ],
        [
            'id'             => 'ma_inst_payments',
            'page_name'      => 'Certificate Payments',
            'group'          => 'Finance',
            'path'           => 'admin/institute-payments/index.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: financial audit and verified payment records cannot be deleted. Use the authorized reversal process.',
        ],
        // Website Management
        [
            'id'             => 'ma_company_info',
            'page_name'      => 'Website Information',
            'group'          => 'Website Management',
            'path'           => 'admin/frontend/company_details.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Single institutional profile configuration record.',
        ],
        [
            'id'             => 'ma_hero_section',
            'page_name'      => 'Hero Section',
            'group'          => 'Website Management',
            'path'           => 'admin/frontend/hero_section.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Single homepage hero configuration record.',
        ],
        [
            'id'             => 'ma_gallery',
            'page_name'      => 'Gallery Images',
            'group'          => 'Website Management',
            'path'           => 'admin/ajax/handler.php',
            'classification' => 'delete_supported',
            'permission_key' => 'gallery',
            'role_perm'      => 'gallery_manage',
            'tooltip'        => 'Deletes gallery image records and unreferenced uploaded files via protected AJAX endpoint.',
        ],
        [
            'id'             => 'ma_newsletter',
            'page_name'      => 'Newsletter Subscribers',
            'group'          => 'Website Management',
            'path'           => 'admin/newsletter/index.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: subscriber consent and opt-out records are preserved. Use Unsubscribe/Resubscribe status toggles.',
        ],
        // Reports
        [
            'id'             => 'ma_reports',
            'page_name'      => 'Reports',
            'group'          => 'Reports',
            'path'           => 'admin/reports/index.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Read-only analytics reports and CSV exports.',
        ],
        // Settings
        [
            'id'             => 'ma_runtime_settings',
            'page_name'      => 'Runtime Settings',
            'group'          => 'Settings',
            'path'           => 'admin/settings/index.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Read-only environment diagnostics.',
        ],
        [
            'id'             => 'ma_account_mgmt',
            'page_name'      => 'Account Management',
            'group'          => 'Settings',
            'path'           => 'admin/settings/account-management.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: administrator and institute login accounts are never hard-deleted to preserve audit integrity.',
        ],
        [
            'id'             => 'ma_delete_perms',
            'page_name'      => 'Delete Permissions',
            'group'          => 'Settings',
            'path'           => 'admin/settings/delete-permissions.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: centralized deletion policy registry.',
        ],
        [
            'id'             => 'ma_activity_logs',
            'page_name'      => 'Activity Logs',
            'group'          => 'Settings',
            'path'           => 'admin/settings/activity_logs.php',
            'classification' => 'protected',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Protected: immutable security and administrative audit logs.',
        ],
        [
            'id'             => 'ma_notifications',
            'page_name'      => 'Notifications',
            'group'          => 'Settings',
            'path'           => 'admin/notifications/index.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'role_perm'      => null,
            'tooltip'        => 'Notification feed (mark as read only).',
        ],
    ];
}

/**
 * Complete Institute Admin management page inventory grouped by actual institute sidebar.
 */
function getInstitutePageInventory(): array
{
    return [
        [
            'id'             => 'in_dashboard',
            'page_name'      => 'Dashboard',
            'group'          => 'Portal',
            'path'           => 'institute/index.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'tooltip'        => 'Read-only institute statistics and overview.',
        ],
        [
            'id'             => 'in_student_inquiries',
            'page_name'      => 'Student Inquiries',
            'group'          => 'Students',
            'path'           => 'institute/students/inquiries.php',
            'classification' => 'delete_supported',
            'permission_key' => 'student_inquiries',
            'tooltip'        => 'Deletes eligible Pending or Rejected student inquiries belonging strictly to this institute (also covers Rejected Students page). Accepted, ACETECH, and other institutes\' inquiries are always blocked.',
        ],
        [
            'id'             => 'in_students',
            'page_name'      => 'Active Students',
            'group'          => 'Students',
            'path'           => 'institute/students/index.php',
            'classification' => 'delete_supported',
            'permission_key' => 'students',
            'tooltip'        => 'Deletes eligible uncertified active students exclusively owned by this institute with no certificates, certificate requests, payments, or ACETECH links. Cross-institute deletion is always blocked.',
        ],
        [
            'id'             => 'in_completed_students',
            'page_name'      => 'Completed Students',
            'group'          => 'Students',
            'path'           => 'institute/students/completed.php',
            'classification' => 'protected',
            'permission_key' => null,
            'tooltip'        => 'Protected: completed training records are preserved for certification and audit integrity.',
        ],
        [
            'id'             => 'in_courses',
            'page_name'      => 'Authorized Courses',
            'group'          => 'Academics',
            'path'           => 'institute/courses/index.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'tooltip'        => 'Read-only list of courses authorized by ACESD Main Admin.',
        ],
        [
            'id'             => 'in_cert_requests',
            'page_name'      => 'Certificate Requests',
            'group'          => 'Certificates',
            'path'           => 'institute/certificates/requests.php',
            'classification' => 'protected',
            'permission_key' => null,
            'tooltip'        => 'Protected: certificate requests are linked to fees and verification history.',
        ],
        [
            'id'             => 'in_cert_issued',
            'page_name'      => 'Issued Certificates',
            'group'          => 'Certificates',
            'path'           => 'institute/certificates/requests.php?status=issued',
            'classification' => 'protected',
            'permission_key' => null,
            'tooltip'        => 'Protected: permanent issued credentials cannot be deleted.',
        ],
        [
            'id'             => 'in_payments',
            'page_name'      => 'Certificate Payments',
            'group'          => 'Finance',
            'path'           => 'institute/payments/index.php',
            'classification' => 'protected',
            'permission_key' => null,
            'tooltip'        => 'Protected: payment submissions, proofs, and receipts are preserved for financial audits.',
        ],
        [
            'id'             => 'in_profile',
            'page_name'      => 'My Institute',
            'group'          => 'Profile',
            'path'           => 'institute/profile/index.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'tooltip'        => 'Contact information update only. Official authorization record is read-only.',
        ],
        [
            'id'             => 'in_notifications',
            'page_name'      => 'Notifications',
            'group'          => 'Account',
            'path'           => 'institute/notifications.php',
            'classification' => 'not_applicable',
            'permission_key' => null,
            'tooltip'        => 'Notification feed (mark as read only).',
        ],
        [
            'id'             => 'in_my_account',
            'page_name'      => 'My Account',
            'group'          => 'Account',
            'path'           => 'institute/change-password.php',
            'classification' => 'protected',
            'permission_key' => null,
            'tooltip'        => 'Protected: login credentials can only be updated by the account holder or Main Admin.',
        ],
    ];
}

/**
 * Allowlisted Main Admin toggleable modules derived from the canonical page inventory.
 */
function getMainAdminDeleteModules(): array
{
    $out = [];
    foreach (getMainAdminPageInventory() as $item) {
        if (!empty($item['permission_key']) && in_array($item['classification'], ['delete_supported', 'archive_only'], true)) {
            $out[$item['permission_key']] = [
                'label'          => $item['page_name'],
                'group'          => $item['group'],
                'classification' => $item['classification'],
                'description'    => $item['tooltip'],
                'role_perm'      => (string)($item['role_perm'] ?? 'admin'),
            ];
        }
    }
    return $out;
}

/**
 * Allowlisted Institute toggleable modules derived from the canonical institute inventory.
 */
function getInstituteDeleteModules(): array
{
    $out = [];
    foreach (getInstitutePageInventory() as $item) {
        if (!empty($item['permission_key']) && $item['classification'] === 'delete_supported') {
            $out[$item['permission_key']] = [
                'label'       => $item['page_name'],
                'group'       => $item['group'],
                'description' => $item['tooltip'],
            ];
        }
    }
    return $out;
}

/**
 * Read a JSON map setting from `app_settings` safely.
 */
function loadDeletePermJsonSetting(string $key): array
{
    try {
        $pdo  = getPdo();
        $stmt = $pdo->prepare('SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $raw = $stmt->fetchColumn();
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    } catch (Throwable $e) {
        logAppError('loadDeletePermJsonSetting failed for ' . $key . ': ' . $e->getMessage(), 'warning');
        return [];
    }
}

/**
 * Concurrency-safe transactional update of a JSON map in `app_settings`.
 * $updater receives the current locked decoded array and returns the updated array.
 */
function mutateDeletePermJsonSetting(string $key, callable $updater, int $adminId): bool
{
    $pdo = getPdo();
    $started = !$pdo->inTransaction();
    if ($started) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare('INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `updated_by`) VALUES (:k, :v, :u)')
            ->execute([':k' => $key, ':v' => '{}', ':u' => $adminId > 0 ? $adminId : null]);

        $sel = $pdo->prepare('SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = :k LIMIT 1 FOR UPDATE');
        $sel->execute([':k' => $key]);
        $raw     = $sel->fetchColumn();
        $current = (is_string($raw) && trim($raw) !== '') ? (json_decode($raw, true) ?: []) : [];
        if (!is_array($current)) {
            $current = [];
        }

        $next = $updater($current);
        $json = json_encode($next, JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Failed to encode permission settings JSON.');
        }

        $pdo->prepare('UPDATE `app_settings` SET `setting_value` = :v, `updated_by` = :u, `updated_at` = CURRENT_TIMESTAMP WHERE `setting_key` = :k')
            ->execute([
                ':v' => $json,
                ':u' => $adminId > 0 ? $adminId : null,
                ':k' => $key,
            ]);

        if ($started) {
            $pdo->commit();
        }
        return true;
    } catch (Throwable $e) {
        if ($started && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('mutateDeletePermJsonSetting failed for ' . $key . ': ' . $e->getMessage(), 'error');
        return false;
    }
}

/**
 * Normalized Main Admin deletion permissions (every allowlisted module => bool, default false).
 */
function getMainAdminDeletePermissions(): array
{
    $stored  = loadDeletePermJsonSetting(DELETE_PERM_SETTING_MAIN);
    $modules = getMainAdminDeleteModules();
    $out     = [];
    foreach (array_keys($modules) as $key) {
        $out[$key] = !empty($stored[$key]);
    }
    return $out;
}

/**
 * Normalized deletion permissions for a specific institute ID (defaults all to false).
 */
function getInstituteDeletePermissions(int $centreId): array
{
    $modules = getInstituteDeleteModules();
    $out     = [];
    foreach (array_keys($modules) as $key) {
        $out[$key] = false;
    }
    if ($centreId <= 0) {
        return $out;
    }
    $all = loadDeletePermJsonSetting(DELETE_PERM_SETTING_INST);
    $row = $all[(string)$centreId] ?? null;
    if (is_array($row)) {
        foreach (array_keys($modules) as $key) {
            $out[$key] = !empty($row[$key]);
        }
    }
    return $out;
}

function isMainAdminDeleteEnabled(string $module): bool
{
    $modules = getMainAdminDeleteModules();
    if (!isset($modules[$module])) {
        return false;
    }
    $perms = getMainAdminDeletePermissions();
    return !empty($perms[$module]);
}

function isInstituteDeleteEnabled(int $centreId, string $module): bool
{
    if ($centreId <= 0) {
        return false;
    }
    $modules = getInstituteDeleteModules();
    if (!isset($modules[$module])) {
        return false;
    }
    $perms = getInstituteDeletePermissions($centreId);
    return !empty($perms[$module]);
}

/**
 * Save Main Admin deletion permissions safely.
 * If $onlyKeys is provided, ONLY those keys are updated (prevents active filters/pagination from wiping hidden rows!).
 */
function saveMainAdminDeletePermissions(array $submitted, int $adminId, ?array $onlyKeys = null): array
{
    if ($adminId <= 0 || !isHighestAdminRole((string)($_SESSION['admin_role'] ?? ''))) {
        return ['success' => false, 'message' => 'Only the highest authorized administrator can update Delete Permissions.'];
    }
    $modules = getMainAdminDeleteModules();
    $targetKeys = $onlyKeys !== null
        ? array_values(array_intersect(array_keys($modules), $onlyKeys))
        : array_keys($modules);

    $changes = [];
    $ok = mutateDeletePermJsonSetting(DELETE_PERM_SETTING_MAIN, static function (array $current) use ($modules, $targetKeys, $submitted, &$changes): array {
        $next = [];
        foreach (array_keys($modules) as $k) {
            $next[$k] = !empty($current[$k]);
        }
        foreach ($targetKeys as $k) {
            $oldVal   = !empty($next[$k]);
            $newVal   = !empty($submitted[$k]);
            $next[$k] = $newVal;
            if ($newVal !== $oldVal) {
                $changes[] = $modules[$k]['label'] . ': ' . ($oldVal ? 'ON' : 'OFF') . ' -> ' . ($newVal ? 'ON' : 'OFF');
            }
        }
        return $next;
    }, $adminId);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save Main Admin delete permissions.'];
    }
    if (!empty($changes) && function_exists('logAdminActivity')) {
        logAdminActivity('delete_permissions_main_updated', 'app_settings', null, 'Main Admin Delete Permissions updated: ' . implode('; ', $changes), $adminId);
    }
    return [
        'success' => true,
        'message' => empty($changes) ? 'No permission changes were detected.' : 'Main Admin delete permissions saved successfully.',
        'changed' => count($changes),
    ];
}

function disableAllMainAdminDeletePermissions(int $adminId): array
{
    return saveMainAdminDeletePermissions([], $adminId, null);
}

/**
 * Save Institute-specific deletion permissions concurrency-safely by stable centre_id.
 * Never overwrites other institutes' settings!
 */
function saveInstituteDeletePermissions(int $centreId, array $submitted, int $adminId, ?array $onlyKeys = null): array
{
    if ($adminId <= 0 || !isHighestAdminRole((string)($_SESSION['admin_role'] ?? ''))) {
        return ['success' => false, 'message' => 'Only the highest authorized administrator can update Institute Delete Permissions.'];
    }
    if ($centreId <= 0) {
        return ['success' => false, 'message' => 'Please select a valid institute.'];
    }
    $centre = function_exists('getCentreById') ? getCentreById($centreId) : null;
    if (!$centre || ($centre['centre_type'] ?? '') !== 'authorised_centre') {
        return ['success' => false, 'message' => 'Selected institute was not found.'];
    }

    $modules = getInstituteDeleteModules();
    $targetKeys = $onlyKeys !== null
        ? array_values(array_intersect(array_keys($modules), $onlyKeys))
        : array_keys($modules);

    $changes = [];
    $ok = mutateDeletePermJsonSetting(DELETE_PERM_SETTING_INST, static function (array $all) use ($centreId, $modules, $targetKeys, $submitted, &$changes): array {
        $existing = (isset($all[(string)$centreId]) && is_array($all[(string)$centreId])) ? $all[(string)$centreId] : [];
        $next     = [];
        foreach (array_keys($modules) as $k) {
            $next[$k] = !empty($existing[$k]);
        }
        foreach ($targetKeys as $k) {
            $oldVal   = !empty($next[$k]);
            $newVal   = !empty($submitted[$k]);
            $next[$k] = $newVal;
            if ($newVal !== $oldVal) {
                $changes[] = $modules[$k]['label'] . ': ' . ($oldVal ? 'ON' : 'OFF') . ' -> ' . ($newVal ? 'ON' : 'OFF');
            }
        }
        $all[(string)$centreId] = $next;
        return $all;
    }, $adminId);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save institute delete permissions.'];
    }
    if (!empty($changes) && function_exists('logAdminActivity')) {
        logAdminActivity(
            'delete_permissions_institute_updated',
            'centre',
            $centreId,
            "Institute Delete Permissions updated for {$centre['centre_name']} ({$centre['centre_code']}, Centre #{$centreId}): " . implode('; ', $changes),
            $adminId
        );
    }
    return [
        'success' => true,
        'message' => empty($changes) ? 'No permission changes were detected.' : "Delete permissions saved for {$centre['centre_name']}.",
        'changed' => count($changes),
    ];
}

function disableAllInstituteDeletePermissions(int $centreId, int $adminId): array
{
    return saveInstituteDeletePermissions($centreId, [], $adminId, null);
}

/**
 * Check record protection rules & eligibility for permanent deletion.
 */
function checkRecordDeletionEligibility(string $module, int $recordId): array
{
    if ($recordId <= 0) {
        return ['eligible' => false, 'reason' => 'Invalid record ID.', 'identifier' => ''];
    }
    $pdo = getPdo();

    if ($module === 'student_inquiries') {
        $stmt = $pdo->prepare('SELECT `id`, `application_no`, `status`, `approved_student_id`, `registration_source` FROM `student_inquiries` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $recordId]);
        $inq = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inq) {
            return ['eligible' => false, 'reason' => 'Student inquiry not found.', 'identifier' => ''];
        }
        $ident = (string)($inq['application_no'] ?: ('INQ-' . $recordId));
        if (($inq['status'] ?? '') === 'Accepted' || !empty($inq['approved_student_id'])) {
            return ['eligible' => false, 'reason' => 'Accepted inquiries are linked to enrolled student records and cannot be deleted.', 'identifier' => $ident];
        }
        if (strtolower((string)($inq['registration_source'] ?? '')) === 'acetech') {
            return ['eligible' => false, 'reason' => 'ACETECH-linked inquiries are protected and cannot be deleted.', 'identifier' => $ident];
        }
        return ['eligible' => true, 'reason' => '', 'identifier' => $ident];
    }

    if ($module === 'institute_inquiries') {
        $stmt = $pdo->prepare('SELECT `id`, `inquiry_no`, `status`, `centre_id` FROM `institute_inquiries` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $recordId]);
        $inq = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inq) {
            return ['eligible' => false, 'reason' => 'Institute inquiry not found.', 'identifier' => ''];
        }
        $ident = (string)($inq['inquiry_no'] ?: ('INST-' . $recordId));
        if (($inq['status'] ?? '') === 'approved' || !empty($inq['centre_id'])) {
            return ['eligible' => false, 'reason' => 'Approved institute applications are linked to authorized centres and cannot be deleted.', 'identifier' => $ident];
        }
        return ['eligible' => true, 'reason' => '', 'identifier' => $ident];
    }

    if ($module === 'students') {
        $stmt = $pdo->prepare('SELECT `id`, `student_id`, `full_name`, `status`, `source_system`, `registration_no` FROM `students` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $recordId]);
        $stu = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$stu) {
            return ['eligible' => false, 'reason' => 'Student record not found.', 'identifier' => ''];
        }
        $ident = (string)($stu['student_id'] ?: ('#' . $recordId));

        if (strtoupper(trim((string)($stu['source_system'] ?? ''))) === 'ACETECH') {
            return ['eligible' => false, 'reason' => 'ACETECH-linked student records are protected and cannot be permanently deleted.', 'identifier' => $ident];
        }
        $stLower = strtolower((string)($stu['status'] ?? ''));
        if ($stLower === 'certified' || $stLower === 'partially certified') {
            return ['eligible' => false, 'reason' => 'Students with certificates cannot be deleted. Certificate records must be preserved.', 'identifier' => $ident];
        }

        $certCnt = $pdo->prepare('SELECT COUNT(*) FROM `certificates` WHERE `student_id` = :sid');
        $certCnt->execute([':sid' => $recordId]);
        if ((int)$certCnt->fetchColumn() > 0) {
            return ['eligible' => false, 'reason' => 'Students with issued or revoked certificates cannot be deleted.', 'identifier' => $ident];
        }

        try {
            $reqCnt = $pdo->prepare('SELECT COUNT(*) FROM `certificate_requests` WHERE `student_id` = :sid');
            $reqCnt->execute([':sid' => $recordId]);
            if ((int)$reqCnt->fetchColumn() > 0) {
                return ['eligible' => false, 'reason' => 'Students linked to certificate requests or payment records cannot be deleted.', 'identifier' => $ident];
            }
        } catch (Throwable $ignore) {}

        $acEnr = $pdo->prepare("SELECT COUNT(*) FROM `student_courses` WHERE `student_id` = :sid AND LOWER(COALESCE(`registration_source`, '')) = 'acetech'");
        $acEnr->execute([':sid' => $recordId]);
        if ((int)$acEnr->fetchColumn() > 0) {
            return ['eligible' => false, 'reason' => 'Students with ACETECH-linked enrollments are protected and cannot be deleted.', 'identifier' => $ident];
        }

        return ['eligible' => true, 'reason' => '', 'identifier' => $ident];
    }

    if ($module === 'institutes') {
        $stmt = $pdo->prepare('SELECT `id`, `centre_code`, `centre_name`, `ownership_type` FROM `centres` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $recordId]);
        $ce = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ce) {
            return ['eligible' => false, 'reason' => 'Institute / location record not found.', 'identifier' => ''];
        }
        $ident = (string)($ce['centre_code'] ?: ('#' . $recordId));

        if (($ce['ownership_type'] ?? '') === 'acetech_internal') {
            return ['eligible' => false, 'reason' => 'ACETECH internal records are protected and cannot be deleted.', 'identifier' => $ident];
        }

        $checks = [
            ['SELECT COUNT(*) FROM `student_courses` WHERE `centre_id` = :cid', 'linked student enrollments'],
            ['SELECT COUNT(*) FROM `student_inquiries` WHERE `centre_id` = :cid', 'linked student inquiries'],
            ['SELECT COUNT(*) FROM `institute_accounts` WHERE `centre_id` = :cid', 'portal login accounts'],
            ['SELECT COUNT(*) FROM `certificate_requests` WHERE `centre_id` = :cid', 'certificate requests'],
            ['SELECT COUNT(*) FROM `institute_payments` WHERE `centre_id` = :cid', 'payment records'],
        ];
        foreach ($checks as [$sql, $label]) {
            try {
                $s = $pdo->prepare($sql);
                $s->execute([':cid' => $recordId]);
                if ((int)$s->fetchColumn() > 0) {
                    return [
                        'eligible'   => false,
                        'reason'     => "This institute has {$label} and cannot be permanently deleted. Deactivate or suspend it instead.",
                        'identifier' => $ident,
                    ];
                }
            } catch (Throwable $ignore) {}
        }

        return ['eligible' => true, 'reason' => '', 'identifier' => $ident];
    }

    if ($module === 'courses') {
        $stmt = $pdo->prepare('SELECT `id`, `course_code`, `title` FROM `courses` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $recordId]);
        $co = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$co) {
            return ['eligible' => false, 'reason' => 'Course not found.', 'identifier' => ''];
        }
        return ['eligible' => true, 'reason' => '', 'identifier' => (string)($co['course_code'] ?: ('#' . $recordId))];
    }

    if ($module === 'course_categories') {
        $stmt = $pdo->prepare('SELECT `id`, `name` FROM `course_categories` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $recordId]);
        $cat = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cat) {
            return ['eligible' => false, 'reason' => 'Category not found.', 'identifier' => ''];
        }
        return ['eligible' => true, 'reason' => '', 'identifier' => (string)$cat['name']];
    }

    if ($module === 'gallery') {
        $stmt = $pdo->prepare('SELECT `id`, `caption` FROM `gallery` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $recordId]);
        $g = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$g) {
            return ['eligible' => false, 'reason' => 'Gallery image not found.', 'identifier' => ''];
        }
        return ['eligible' => true, 'reason' => '', 'identifier' => '#' . $recordId];
    }

    return ['eligible' => false, 'reason' => 'Unsupported deletion module.', 'identifier' => ''];
}

/**
 * Centralized Server-Side Deletion Authorization Policy.
 */
function canDeleteRecord(string $module, array $actor, int $recordId = 0): array
{
    $actorType = (string)($actor['type'] ?? '');
    $actorId   = (int)($actor['id'] ?? 0);

    if ($actorType === 'admin') {
        $mainModules = getMainAdminDeleteModules();
        if (!isset($mainModules[$module])) {
            return ['allowed' => false, 'code' => 400, 'reason' => 'Unsupported deletion module.', 'identifier' => ''];
        }
        if ($actorId <= 0) {
            return ['allowed' => false, 'code' => 401, 'reason' => 'Authentication required.', 'identifier' => ''];
        }
        if (!userCanAccess($mainModules[$module]['role_perm'])) {
            return ['allowed' => false, 'code' => 403, 'reason' => 'Your role does not have permission to manage this module.', 'identifier' => ''];
        }
        if (!isMainAdminDeleteEnabled($module)) {
            return ['allowed' => false, 'code' => 403, 'reason' => 'Delete permission for ' . $mainModules[$module]['label'] . ' is currently disabled in Delete Permissions settings.', 'identifier' => ''];
        }
        if ($recordId > 0) {
            $elig = checkRecordDeletionEligibility($module, $recordId);
            if (!$elig['eligible']) {
                return ['allowed' => false, 'code' => 409, 'reason' => $elig['reason'], 'identifier' => $elig['identifier']];
            }
            return ['allowed' => true, 'code' => 200, 'reason' => '', 'identifier' => $elig['identifier']];
        }
        return ['allowed' => true, 'code' => 200, 'reason' => '', 'identifier' => ''];
    }

    if ($actorType === 'institute') {
        $instModules = getInstituteDeleteModules();
        if (!isset($instModules[$module])) {
            return ['allowed' => false, 'code' => 403, 'reason' => 'Delete operation is not supported for institutes on this module.', 'identifier' => ''];
        }
        if (!empty($actor['read_only'])) {
            return ['allowed' => false, 'code' => 403, 'reason' => 'Read-only delegated admin sessions cannot perform destructive actions.', 'identifier' => ''];
        }
        $centreId = (int)($actor['centre_id'] ?? 0);
        if ($centreId <= 0) {
            return ['allowed' => false, 'code' => 401, 'reason' => 'Valid institute authentication context is required.', 'identifier' => ''];
        }
        if (!isInstituteDeleteEnabled($centreId, $module)) {
            return ['allowed' => false, 'code' => 403, 'reason' => 'Delete permission for ' . $instModules[$module]['label'] . ' is disabled for your institute.', 'identifier' => ''];
        }

        if ($recordId > 0) {
            $pdo = getPdo();
            if ($module === 'student_inquiries') {
                $own = $pdo->prepare('SELECT `centre_id` FROM `student_inquiries` WHERE `id` = :id LIMIT 1');
                $own->execute([':id' => $recordId]);
                $ownerCentre = (int)($own->fetchColumn() ?: 0);
                if ($ownerCentre !== $centreId) {
                    return ['allowed' => false, 'code' => 403, 'reason' => 'Access denied: this inquiry does not belong to your institute.', 'identifier' => ''];
                }
            } elseif ($module === 'students') {
                $own = $pdo->prepare('SELECT COUNT(*) FROM `student_courses` WHERE `student_id` = :sid AND `centre_id` = :cid');
                $own->execute([':sid' => $recordId, ':cid' => $centreId]);
                $other = $pdo->prepare('SELECT COUNT(*) FROM `student_courses` WHERE `student_id` = :sid AND (`centre_id` IS NULL OR `centre_id` != :cid)');
                $other->execute([':sid' => $recordId, ':cid' => $centreId]);
                if ((int)$own->fetchColumn() === 0 || (int)$other->fetchColumn() > 0) {
                    return ['allowed' => false, 'code' => 403, 'reason' => 'Access denied: student is not exclusively owned by your institute.', 'identifier' => ''];
                }
                // Also block if student has completed/certified enrollment
                $done = $pdo->prepare("SELECT COUNT(*) FROM `student_courses` WHERE `student_id` = :sid AND `status` IN ('completed','certified')");
                $done->execute([':sid' => $recordId]);
                if ((int)$done->fetchColumn() > 0) {
                    return ['allowed' => false, 'code' => 409, 'reason' => 'Completed or certified student records are protected and cannot be deleted.', 'identifier' => ''];
                }
            }

            $elig = checkRecordDeletionEligibility($module, $recordId);
            if (!$elig['eligible']) {
                return ['allowed' => false, 'code' => 409, 'reason' => $elig['reason'], 'identifier' => $elig['identifier']];
            }
            return ['allowed' => true, 'code' => 200, 'reason' => '', 'identifier' => $elig['identifier']];
        }
        return ['allowed' => true, 'code' => 200, 'reason' => '', 'identifier' => ''];
    }

    return ['allowed' => false, 'code' => 401, 'reason' => 'Authentication required.', 'identifier' => ''];
}

function currentAdminDeleteActor(): array
{
    return [
        'type' => 'admin',
        'id'   => (int)($_SESSION['admin_id'] ?? 0),
        'role' => (string)($_SESSION['admin_role'] ?? ''),
    ];
}

function currentInstituteDeleteActor(): array
{
    return [
        'type'      => 'institute',
        'id'        => defined('INSTITUTE_ACCOUNT_ID') ? (int)INSTITUTE_ACCOUNT_ID : 0,
        'centre_id' => defined('INSTITUTE_CENTRE_ID') ? (int)INSTITUTE_CENTRE_ID : 0,
        'delegated' => defined('INSTITUTE_IS_DELEGATED') && INSTITUTE_IS_DELEGATED,
        'read_only' => function_exists('instituteIsReadOnly') && instituteIsReadOnly(),
    ];
}

function logDeniedDeletionAttempt(string $module, int $recordId, string $reason, array $actor): void
{
    if (!function_exists('logAdminActivity')) {
        return;
    }
    $actorType = (string)($actor['type'] ?? 'unknown');
    $adminId   = $actorType === 'admin' ? (int)($actor['id'] ?? 0) : null;
    $centreId  = $actorType === 'institute' ? (int)($actor['centre_id'] ?? 0) : 0;
    $prefix    = $actorType === 'institute' ? "Institute (Centre #{$centreId})" : "Admin";
    logAdminActivity(
        'delete_attempt_denied',
        $module,
        $recordId > 0 ? $recordId : null,
        "{$prefix} delete denied for {$module}" . ($recordId > 0 ? " #{$recordId}" : '') . ": {$reason}",
        $adminId
    );
}
