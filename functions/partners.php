<?php
declare(strict_types=1);

/**
 * Authorized Training Partner (ATP) Management, Institute Accounts,
 * Course Authorization, Delegated Admin Portal Access & Monitoring Aggregates.
 */

const VALID_INSTITUTE_TYPES = [
    'Computer Training Institute',
    'Skill Development Centre',
    'Vocational Training Provider',
    'College / Polytechnic',
    'Coaching / Tuition Academy',
    'NGO / Trust Training Wing',
    'Other',
];

const VALID_INSTITUTE_AUTH_STATUSES = ['active', 'suspended', 'inactive'];

function generateInstituteInquiryNo(?string $year = null, ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $yr  = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq = nextAtomicSequence(
        $pdo,
        'inst_inq_no:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`inquiry_no`, '-', -1) AS UNSIGNED)) FROM `institute_inquiries` WHERE `inquiry_no` LIKE :prefix");
            $stmt->execute([':prefix' => "INST-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('INST-%s-%04d', $yr, $seq);
}

function generateAuthorisedCentreCode(?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $seq = nextAtomicSequence(
        $pdo,
        'centre_code_atc',
        static function (PDO $db): int {
            $stmt = $db->query("SELECT MAX(CAST(SUBSTRING_INDEX(`centre_code`, '-', -1) AS UNSIGNED)) FROM `centres` WHERE `centre_code` REGEXP '^ACESD-ATC-[0-9]+$'");
            return (int)($stmt ? ($stmt->fetchColumn() ?: 0) : 0);
        }
    );
    $candidate = sprintf('ACESD-ATC-%04d', $seq);
    while (!isCentreCodeUnique($candidate)) {
        $seq = nextAtomicSequence($pdo, 'centre_code_atc', static fn() => $seq);
        $candidate = sprintf('ACESD-ATC-%04d', $seq);
    }
    return $candidate;
}

function generateAuthorizationRef(?string $year = null, ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $yr  = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq = nextAtomicSequence(
        $pdo,
        'inst_auth_ref:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`authorization_ref`, '-', -1) AS UNSIGNED)) FROM `centres` WHERE `authorization_ref` LIKE :prefix");
            $stmt->execute([':prefix' => "ACESD-AUTH-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('ACESD-AUTH-%s-%04d', $yr, $seq);
}

function generateSecureTempPassword(int $length = 12): string
{
    $upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower   = 'abcdefghijkmnopqrstuvwxyz';
    $digits  = '23456789';
    $special = '@#$%!&*';
    $all     = $upper . $lower . $digits . $special;

    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $special[random_int(0, strlen($special) - 1)],
    ];
    for ($i = count($chars); $i < $length; $i++) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    // Fisher-Yates shuffle with CSPRNG
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

function generateSuggestedInstituteUsername(string $instituteName, string $centreCode = ''): string
{
    $base = strtolower((string)preg_replace('/[^a-z0-9]+/i', '', $instituteName));
    $base = substr($base, 0, 14);
    if ($base === '') {
        $base = 'institute';
    }
    if ($centreCode !== '' && preg_match('/(\d+)$/', $centreCode, $m)) {
        $cand = $base . $m[1];
    } else {
        $cand = $base;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id` FROM `institute_accounts` WHERE `username` = :u LIMIT 1');
    $try  = $cand;
    $n    = 2;
    while (true) {
        $stmt->execute([':u' => $try]);
        if (!$stmt->fetch()) {
            return $try;
        }
        $try = substr($base, 0, 12) . $n;
        $n++;
    }
}

// =============================================================================
// 1. PARTNER / INSTITUTE APPLICATIONS (`institute_inquiries`)
// =============================================================================

function createInstituteInquiry(array $data, ?string $ownerPhoto = null): array
{
    $instituteName  = normalizeText($data['institute_name'] ?? '', 200);
    $instituteType  = normalizeText($data['institute_type'] ?? '', 80);
    $regNo          = normalizeText($data['registration_no'] ?? '', 100);
    $contactPerson  = normalizeText($data['contact_person'] ?? '', 150);
    $mobileRaw      = (string)($data['mobile'] ?? '');
    $mobile         = (string)preg_replace('/[^0-9]/', '', $mobileRaw);
    if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
        $mobile = substr($mobile, 2);
    } elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) {
        $mobile = substr($mobile, 1);
    }
    $email   = strtolower(trim((string)($data['email'] ?? '')));
    $address = trim((string)($data['address'] ?? ''));
    $city    = normalizeText($data['city'] ?? '', 100);
    $state   = normalizeText($data['state'] ?? '', 100);
    $pincode = normalizeText($data['pincode'] ?? '', 20);
    $website = trim((string)($data['website'] ?? ''));
    $message = normalizeText($data['message'] ?? '', 2000);
    $consent = !empty($data['consent_given']) || !empty($data['declaration_consent']);
    $photo   = $ownerPhoto !== null ? trim($ownerPhoto) : trim((string)($data['owner_photo'] ?? ''));
    $idemRaw = trim((string)($data['idempotency_key'] ?? ''));
    $idemKey = ($idemRaw !== '' && preg_match('/^[A-Za-z0-9_\-]{16,64}$/', $idemRaw)) ? $idemRaw : null;

    $errors = [];
    if ($instituteName === '' || mb_strlen($instituteName) < 3) {
        $errors['institute_name'] = 'Institute name is required (minimum 3 characters).';
    }
    if ($instituteType === '') {
        $errors['institute_type'] = 'Please select an institute type.';
    }
    if ($contactPerson === '' || mb_strlen($contactPerson) < 2) {
        $errors['contact_person'] = 'Contact person name is required.';
    }
    if (!validatePhone($mobile)) {
        $errors['mobile'] = 'Enter a valid 10-digit mobile number.';
    }
    if ($email === '' || !validateEmail($email) || mb_strlen($email) > 191) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($address === '' || mb_strlen($address) > 2000) {
        $errors['address'] = 'Complete address is required.';
    }
    if ($city === '') {
        $errors['city'] = 'City is required.';
    }
    if ($state === '') {
        $errors['state'] = 'State is required.';
    }
    if ($pincode === '' || !validatePincode($pincode)) {
        $errors['pincode'] = 'Enter a valid PIN code.';
    }
    if ($website !== '') {
        if (!preg_match('#^https?://#i', $website)) {
            $website = 'https://' . ltrim($website, '/');
        }
        if (!validateHttpUrl($website)) {
            $errors['website'] = 'Enter a valid website URL (http:// or https://).';
        }
    }
    if (!$consent) {
        $errors['consent_given'] = 'Please accept the partnership declaration and consent.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'code' => 422, 'message' => 'Please correct the highlighted fields.', 'errors' => $errors];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        if ($idemKey !== null) {
            $idemStmt = $pdo->prepare('SELECT `id`, `inquiry_no`, `institute_name` FROM `institute_inquiries` WHERE `idempotency_key` = :k LIMIT 1 FOR UPDATE');
            $idemStmt->execute([':k' => $idemKey]);
            $existingIdem = $idemStmt->fetch();
            if ($existingIdem) {
                $pdo->commit();
                return [
                    'success'        => true,
                    'idempotent'     => true,
                    'inquiry_id'     => (int)$existingIdem['id'],
                    'inquiry_no'     => (string)$existingIdem['inquiry_no'],
                    'institute_name' => (string)$existingIdem['institute_name'],
                ];
            }
        }

        // Prevent duplicate active applications for the SAME institute (name + city OR name + email),
        // without blocking legitimate separate institutes that share a contact person/email/mobile.
        $dupStmt = $pdo->prepare("
            SELECT `id`, `inquiry_no`
            FROM `institute_inquiries`
            WHERE `status` IN ('pending', 'under_review')
              AND LOWER(TRIM(`institute_name`)) = LOWER(TRIM(:iname))
              AND (LOWER(TRIM(`city`)) = LOWER(TRIM(:city)) OR LOWER(TRIM(`email`)) = LOWER(TRIM(:email)))
            LIMIT 1
            FOR UPDATE
        ");
        $dupStmt->execute([
            ':iname' => $instituteName,
            ':city'  => $city,
            ':email' => $email,
        ]);
        $dup = $dupStmt->fetch();
        if ($dup) {
            $pdo->rollBack();
            return [
                'success' => false,
                'code'    => 409,
                'message' => 'An active partnership application for this institute is already under review (Ref: ' . $dup['inquiry_no'] . ').',
            ];
        }

        $inquiryNo = generateInstituteInquiryNo(null, $pdo);
        $ins       = $pdo->prepare('
            INSERT INTO `institute_inquiries`
            (`inquiry_no`, `idempotency_key`, `institute_name`, `institute_type`, `registration_no`, `contact_person`, `owner_photo`, `mobile`, `email`, `address`, `city`, `state`, `pincode`, `website`, `message`, `consent_given`, `status`)
            VALUES
            (:inq_no, :idem, :iname, :itype, :regno, :cp, :photo, :mob, :email, :addr, :city, :state, :pin, :web, :msg, 1, "pending")
        ');
        $ins->execute([
            ':inq_no' => $inquiryNo,
            ':idem'   => $idemKey,
            ':iname'  => $instituteName,
            ':itype'  => $instituteType,
            ':regno'  => $regNo !== '' ? $regNo : null,
            ':cp'     => $contactPerson,
            ':photo'  => $photo !== '' ? $photo : null,
            ':mob'    => $mobile,
            ':email'  => $email,
            ':addr'   => $address,
            ':city'   => $city,
            ':state'  => $state,
            ':pin'    => $pincode,
            ':web'    => $website !== '' ? $website : null,
            ':msg'    => $message !== '' ? $message : null,
        ]);
        $newId = (int)$pdo->lastInsertId();
        $pdo->commit();

        if (function_exists('createNotification')) {
            createNotification(
                'admin',
                null,
                'institute_application_submitted',
                'New Institute Partner Application',
                "{$instituteName} ({$city}, {$state}) submitted application {$inquiryNo}.",
                adminUrl('centres/applications.php?search=' . urlencode($inquiryNo)),
                'institute_inquiry',
                $newId
            );
        }
        if (function_exists('safeSendNotificationMail')) {
            safeSendNotificationMail(
                $email,
                "ACESD Partnership Application Received ({$inquiryNo})",
                "Dear {$contactPerson},\n\nThank you for applying to become an Authorized Training Partner with " . APP_NAME . ".\n"
                . "Application Reference No.: {$inquiryNo}\n"
                . "Institute Name: {$instituteName}\n"
                . "Status: Pending Review\n\nOur accreditation team will review your application and respond shortly.\n"
            );
        }

        return [
            'success'        => true,
            'inquiry_id'     => $newId,
            'inquiry_no'     => $inquiryNo,
            'institute_name' => $instituteName,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('createInstituteInquiry failed: ' . $e->getMessage());
        return ['success' => false, 'code' => 500, 'message' => 'Unable to submit partnership application. Please try again.'];
    }
}

function getInstituteInquiryById(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT ii.*, u.`name` AS reviewer_name, c.`centre_code`, c.`auth_status` AS centre_auth_status
        FROM `institute_inquiries` ii
        LEFT JOIN `users` u ON u.`id` = ii.`reviewed_by`
        LEFT JOIN `centres` c ON c.`id` = ii.`centre_id`
        WHERE ii.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getInstituteInquiryStats(): array
{
    $pdo  = getPdo();
    $stmt = $pdo->query('SELECT `status`, COUNT(*) AS cnt FROM `institute_inquiries` GROUP BY `status`');
    $out  = ['total' => 0, 'pending' => 0, 'under_review' => 0, 'approved' => 0, 'rejected' => 0];
    if ($stmt) {
        foreach ($stmt->fetchAll() as $r) {
            $st  = (string)$r['status'];
            $cnt = (int)$r['cnt'];
            if (isset($out[$st])) {
                $out[$st] = $cnt;
            }
            $out['total'] += $cnt;
        }
    }
    return $out;
}

function listInstituteInquiries(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    // By default exclude approved applications unless explicitly requested
    $excludeApproved = !isset($filters['include_approved']) || !$filters['include_approved'];
    if ($excludeApproved && (empty($filters['status']) || $filters['status'] === 'all')) {
        $where[] = 'ii.`status` != :excluded_status';
        $params[':excluded_status'] = 'approved';
    }

    if (!empty($filters['status']) && $filters['status'] !== 'all') {
        $where[] = 'ii.`status` = :status';
        $params[':status'] = (string)$filters['status'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(ii.`inquiry_no` LIKE :s1 OR ii.`institute_name` LIKE :s2 OR ii.`contact_person` LIKE :s3 OR ii.`email` LIKE :s4 OR ii.`mobile` LIKE :s5 OR ii.`city` LIKE :s6 OR ii.`state` LIKE :s7 OR COALESCE(c.`centre_code`, "") LIKE :s8)';
        for ($i = 1; $i <= 8; $i++) {
            $params[":s{$i}"] = $s;
        }
    }
    if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_from'])) {
        $where[] = 'DATE(ii.`created_at`) >= :df';
        $params[':df'] = (string)$filters['date_from'];
    }
    if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_to'])) {
        $where[] = 'DATE(ii.`created_at`) <= :dt';
        $params[':dt'] = (string)$filters['date_to'];
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `institute_inquiries` ii LEFT JOIN `centres` c ON c.`id` = ii.`centre_id` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "
        SELECT ii.*, u.`name` AS reviewer_name, c.`centre_code`
        FROM `institute_inquiries` ii
        LEFT JOIN `users` u ON u.`id` = ii.`reviewed_by`
        LEFT JOIN `centres` c ON c.`id` = ii.`centre_id`
        WHERE {$whereSql}
        ORDER BY FIELD(ii.`status`, 'pending', 'under_review', 'approved', 'rejected'), ii.`id` DESC
        LIMIT :limit OFFSET :offset
    ";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function markInstituteInquiryUnderReview(int $inquiryId, int $adminId, string $notes = ''): array
{
    if ($inquiryId <= 0) {
        return ['success' => false, 'message' => 'Invalid application ID.'];
    }
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM `institute_inquiries` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $inquiryId]);
        $inq = $stmt->fetch();
        if (!$inq) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Application not found.'];
        }
        if ($inq['status'] !== 'pending') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only pending applications can be moved to Under Review.'];
        }
        $upd = $pdo->prepare("UPDATE `institute_inquiries` SET `status` = 'under_review', `reviewed_by` = :aid, `reviewed_at` = NOW(), `review_notes` = :notes WHERE `id` = :id");
        $upd->execute([
            ':aid'   => $adminId > 0 ? $adminId : null,
            ':notes' => mb_substr(trim($notes), 0, 2000) ?: null,
            ':id'    => $inquiryId,
        ]);
        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('institute_application_under_review', 'institute_inquiry', $inquiryId, "Marked institute application {$inq['inquiry_no']} ({$inq['institute_name']}) as under review.", $adminId > 0 ? $adminId : null);
        }
        return ['success' => true, 'message' => 'Application marked Under Review.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('markInstituteInquiryUnderReview failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to update application status.'];
    }
}

function rejectInstituteInquiry(int $inquiryId, int $adminId, string $reason): array
{
    $reason = trim($reason);
    if ($inquiryId <= 0) {
        return ['success' => false, 'message' => 'Invalid application ID.'];
    }
    if ($reason === '') {
        return ['success' => false, 'message' => 'A rejection reason is required.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM `institute_inquiries` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $inquiryId]);
        $inq = $stmt->fetch();
        if (!$inq) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Application not found.'];
        }
        if ($inq['status'] === 'approved') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Approved applications cannot be rejected.'];
        }
        if ($inq['status'] === 'rejected') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'This application is already rejected.'];
        }

        $upd = $pdo->prepare("UPDATE `institute_inquiries` SET `status` = 'rejected', `reviewed_by` = :aid, `reviewed_at` = NOW(), `rejection_reason` = :reason WHERE `id` = :id");
        $upd->execute([
            ':aid'    => $adminId > 0 ? $adminId : null,
            ':reason' => mb_substr($reason, 0, 2000),
            ':id'     => $inquiryId,
        ]);
        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity('institute_application_rejected', 'institute_inquiry', $inquiryId, "Rejected institute application {$inq['inquiry_no']} ({$inq['institute_name']}).", $adminId > 0 ? $adminId : null);
        }
        if (function_exists('safeSendNotificationMail')) {
            safeSendNotificationMail(
                (string)$inq['email'],
                "ACESD Partnership Application Update ({$inq['inquiry_no']})",
                "Dear {$inq['contact_person']},\n\nThank you for your interest in partnering with " . APP_NAME . ".\n"
                . "After review, your application ({$inq['inquiry_no']}) for {$inq['institute_name']} was not approved at this time.\n"
                . "Reason: {$reason}\n"
            );
        }

        return ['success' => true, 'message' => 'Application rejected.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('rejectInstituteInquiry failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to reject application.'];
    }
}

/**
 * Safely delete an eligible unapproved institute partnership inquiry (pending, under_review, or rejected).
 * Approved applications linked to authorized centres are strictly protected.
 */
function deleteInstituteInquiry(int $inquiryId, int $adminId): array
{
    if ($inquiryId <= 0) {
        return ['success' => false, 'message' => 'Invalid application ID.'];
    }
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT `id`, `inquiry_no`, `institute_name`, `status`, `centre_id`, `owner_photo` FROM `institute_inquiries` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $inquiryId]);
        $inq = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inq) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Institute inquiry not found.'];
        }
        if (($inq['status'] ?? '') === 'approved' || !empty($inq['centre_id'])) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Approved institute applications are linked to authorized centres and cannot be deleted.'];
        }

        $pdo->prepare('DELETE FROM `institute_inquiries` WHERE `id` = :id')->execute([':id' => $inquiryId]);
        $pdo->commit();

        if (!empty($inq['owner_photo']) && function_exists('safeUnlinkUpload')) {
            safeUnlinkUpload('institute_owners', (string)$inq['owner_photo']);
        }
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_inquiry_deleted',
                'institute_inquiry',
                $inquiryId,
                "Deleted unapproved institute application {$inq['inquiry_no']} ({$inq['institute_name']}).",
                $adminId > 0 ? $adminId : null
            );
        }
        return ['success' => true, 'message' => 'Institute inquiry deleted successfully.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('deleteInstituteInquiry failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to delete institute inquiry.'];
    }
}

/**
 * Transactionally approve an institute application:
 * creates `centres` row, `institute_accounts` row, `institute_courses` rows,
 * links `institute_inquiries`, logs activity, and prevents concurrent duplicate approval.
 */
function approveInstituteInquiry(int $inquiryId, int $adminId, array $payload): array
{
    if ($inquiryId <= 0) {
        return ['success' => false, 'message' => 'Invalid application ID.'];
    }

    $instituteName = normalizeText($payload['institute_name'] ?? '', 200);
    $centreCode    = strtoupper(trim((string)($payload['centre_code'] ?? '')));
    $username      = strtolower(trim((string)($payload['username'] ?? '')));
    $rawPassword   = (string)($payload['temp_password'] ?? '');
    $authDate      = trim((string)($payload['authorized_at'] ?? date('Y-m-d')));
    $accountActive = !isset($payload['account_active']) || (int)$payload['account_active'] === 1;
    $courseIds     = array_values(array_unique(array_filter(array_map('intval', (array)($payload['course_ids'] ?? [])), static fn($v) => $v > 0)));

    if ($centreCode === '') {
        $centreCode = generateAuthorisedCentreCode();
    }
    if (!validateCentreCode($centreCode)) {
        return ['success' => false, 'message' => 'Invalid centre code format.'];
    }
    if ($username === '' || !preg_match('/^[a-z0-9_.\-]{4,60}$/', $username)) {
        return ['success' => false, 'message' => 'Username must be 4–60 characters (lowercase letters, numbers, dot, underscore, hyphen).'];
    }
    if ($rawPassword === '') {
        $rawPassword = generateSecureTempPassword(12);
    } elseif (strlen($rawPassword) < 8) {
        return ['success' => false, 'message' => 'Temporary password must be at least 8 characters.'];
    }
    if (!isValidDate($authDate)) {
        return ['success' => false, 'message' => 'Invalid authorization date (expected YYYY-MM-DD).'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM `institute_inquiries` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $inquiryId]);
        $inq = $stmt->fetch();
        if (!$inq) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Application not found.'];
        }
        if (!in_array($inq['status'], ['pending', 'under_review'], true)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'This application has already been processed (' . $inq['status'] . ').'];
        }

        if ($instituteName === '') {
            $instituteName = (string)$inq['institute_name'];
        }

        // Check centre code uniqueness inside transaction
        $ccChk = $pdo->prepare('SELECT `id` FROM `centres` WHERE `centre_code` = :code LIMIT 1 FOR UPDATE');
        $ccChk->execute([':code' => $centreCode]);
        if ($ccChk->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Centre code "' . $centreCode . '" already exists.'];
        }

        // Check username and email uniqueness inside transaction
        $uChk = $pdo->prepare('SELECT `id` FROM `institute_accounts` WHERE `username` = :u OR `email` = :e LIMIT 1 FOR UPDATE');
        $uChk->execute([':u' => $username, ':e' => strtolower((string)$inq['email'])]);
        if ($uChk->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'An institute account with this username or email already exists. Choose a unique username/email.'];
        }

        $authRef     = generateAuthorizationRef(substr($authDate, 0, 4), $pdo);
        $authStatus  = $accountActive ? 'active' : 'inactive';
        $centreStat  = $accountActive ? 1 : 0;

        $insCentre = $pdo->prepare("
            INSERT INTO `centres`
            (`centre_type`, `ownership_type`, `centre_code`, `centre_name`, `institute_type`, `registration_no`, `contact_person`, `owner_photo`, `address_line`, `city`, `state`, `pincode`, `phone`, `email`, `website`, `display_order`, `status`, `auth_status`, `authorization_ref`, `authorized_at`, `authorized_by`, `is_public_listed`)
            VALUES
            ('authorised_centre', 'external_partner', :code, :cname, :itype, :regno, :cp, :ophoto, :addr, :city, :state, :pin, :phone, :email, :web, 0, :status, :auth_status, :auth_ref, :auth_at, :auth_by, 1)
        ");
        $insCentre->execute([
            ':code'        => $centreCode,
            ':cname'       => $instituteName,
            ':itype'       => (string)$inq['institute_type'],
            ':regno'       => $inq['registration_no'] ?: null,
            ':cp'          => (string)$inq['contact_person'],
            ':ophoto'      => !empty($inq['owner_photo']) ? (string)$inq['owner_photo'] : null,
            ':addr'        => (string)$inq['address'],
            ':city'        => (string)$inq['city'],
            ':state'       => (string)$inq['state'],
            ':pin'         => (string)$inq['pincode'],
            ':phone'       => (string)$inq['mobile'],
            ':email'       => strtolower((string)$inq['email']),
            ':web'         => $inq['website'] ?: null,
            ':status'      => $centreStat,
            ':auth_status' => $authStatus,
            ':auth_ref'    => $authRef,
            ':auth_at'     => $authDate,
            ':auth_by'     => $adminId > 0 ? $adminId : null,
        ]);
        $centreId = (int)$pdo->lastInsertId();

        $passHash = password_hash($rawPassword, PASSWORD_DEFAULT);
        $insAcct  = $pdo->prepare('
            INSERT INTO `institute_accounts`
            (`centre_id`, `full_name`, `username`, `email`, `password_hash`, `must_change_password`, `is_active`, `created_by`)
            VALUES
            (:cid, :fname, :uname, :email, :phash, 1, :active, :cby)
        ');
        $insAcct->execute([
            ':cid'    => $centreId,
            ':fname'  => (string)$inq['contact_person'],
            ':uname'  => $username,
            ':email'  => strtolower((string)$inq['email']),
            ':phash'  => $passHash,
            ':active' => $accountActive ? 1 : 0,
            ':cby'    => $adminId > 0 ? $adminId : null,
        ]);
        $accountId = (int)$pdo->lastInsertId();

        if (!empty($courseIds)) {
            $validCoursesStmt = $pdo->prepare('SELECT `id` FROM `courses` WHERE `id` = :cid LIMIT 1');
            $insIcStmt        = $pdo->prepare('INSERT INTO `institute_courses` (`centre_id`, `course_id`, `is_active`, `authorized_by`) VALUES (:centre_id, :course_id, 1, :aby)');
            foreach ($courseIds as $cid) {
                $validCoursesStmt->execute([':cid' => $cid]);
                if ($validCoursesStmt->fetch()) {
                    $insIcStmt->execute([
                        ':centre_id' => $centreId,
                        ':course_id' => $cid,
                        ':aby'       => $adminId > 0 ? $adminId : null,
                    ]);
                }
            }
        }

        $updInq = $pdo->prepare("
            UPDATE `institute_inquiries`
            SET `status` = 'approved', `centre_id` = :cid, `reviewed_by` = :aid, `reviewed_at` = NOW()
            WHERE `id` = :iid
        ");
        $updInq->execute([
            ':cid' => $centreId,
            ':aid' => $adminId > 0 ? $adminId : null,
            ':iid' => $inquiryId,
        ]);

        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_approved',
                'centre',
                $centreId,
                "Approved application {$inq['inquiry_no']} -> Centre {$centreCode} ({$instituteName}), Account '{$username}'.",
                $adminId > 0 ? $adminId : null
            );
        }
        if (function_exists('createNotification')) {
            createNotification(
                'institute',
                $centreId,
                'institute_approved',
                'Partnership Approved',
                "Welcome to ACESD! Your institute {$instituteName} ({$centreCode}) is authorized.",
                instituteUrl('index.php'),
                'centre',
                $centreId
            );
        }
        if (function_exists('safeSendNotificationMail')) {
            safeSendNotificationMail(
                (string)$inq['email'],
                "ACESD Authorized Training Partner Approval ({$centreCode})",
                "Dear {$inq['contact_person']},\n\nCongratulations! {$instituteName} has been approved as an ACESD Authorized Training Partner.\n"
                . "Centre Code: {$centreCode}\n"
                . "Authorization Reference: {$authRef}\n"
                . "Portal URL: " . appFullUrl('institute/login.php') . "\n"
                . "Username: {$username}\n\nPlease contact the ACESD administrator for your one-time temporary login password if not already provided.\n"
            );
        }

        return [
            'success'           => true,
            'centre_id'         => $centreId,
            'centre_code'       => $centreCode,
            'authorization_ref' => $authRef,
            'account_id'        => $accountId,
            'username'          => $username,
            'temp_password'     => $rawPassword,
            'institute_name'    => $instituteName,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('approveInstituteInquiry failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to complete institute approval transaction.'];
    }
}

// =============================================================================
// 2. INSTITUTE LIFECYCLE, COURSES & PUBLIC DIRECTORY / VERIFICATION
// =============================================================================

function updateInstituteAuthStatus(int $centreId, string $newStatus, int $adminId, string $reason = ''): array
{
    if ($centreId <= 0 || !in_array($newStatus, VALID_INSTITUTE_AUTH_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid centre or status.'];
    }
    $centre = getCentreById($centreId);
    if (!$centre) {
        return ['success' => false, 'message' => 'Centre not found.'];
    }
    if ($newStatus === 'suspended' && trim($reason) === '') {
        return ['success' => false, 'message' => 'Suspension reason is required.'];
    }

    $pdo    = getPdo();
    $status = $newStatus === 'active' ? 1 : 0;
    $stmt   = $pdo->prepare('
        UPDATE `centres`
        SET `auth_status` = :as,
            `status` = :st,
            `suspension_reason` = :sr,
            `suspended_at` = :sa,
            `suspended_by` = :sb
        WHERE `id` = :id
    ');
    $ok = $stmt->execute([
        ':as' => $newStatus,
        ':st' => $status,
        ':sr' => $newStatus === 'suspended' ? mb_substr(trim($reason), 0, 500) : null,
        ':sa' => $newStatus === 'suspended' ? date('Y-m-d H:i:s') : null,
        ':sb' => $newStatus === 'suspended' && $adminId > 0 ? $adminId : null,
        ':id' => $centreId,
    ]);

    if ($ok) {
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_status_' . $newStatus,
                'centre',
                $centreId,
                "Updated institute {$centre['centre_code']} ({$centre['centre_name']}) authorization status to {$newStatus}.",
                $adminId > 0 ? $adminId : null
            );
        }
        if (function_exists('createNotification')) {
            createNotification(
                'institute',
                $centreId,
                'institute_status_' . $newStatus,
                'Institute Authorization Status Updated',
                "Your institute authorization status is now: " . strtoupper($newStatus) . ($newStatus === 'suspended' ? " ({$reason})" : '.'),
                instituteUrl('profile/index.php'),
                'centre',
                $centreId
            );
        }
    }
    return ['success' => $ok, 'message' => $ok ? 'Institute status updated to ' . ucfirst($newStatus) . '.' : 'Update failed.'];
}

function getInstituteAuthorizedCourses(int $centreId, bool $activeOnly = true): array
{
    if ($centreId <= 0) {
        return [];
    }
    $pdo   = getPdo();
    $where = $activeOnly ? 'AND ic.`is_active` = 1 AND c.`status` = 1 AND c.`is_active` = 1' : '';
    $stmt  = $pdo->prepare("
        SELECT c.*, ic.`id` AS ic_id, ic.`is_active` AS ic_active, ic.`created_at` AS authorized_at_ts,
               cc.`name` AS category_name
        FROM `institute_courses` ic
        INNER JOIN `courses` c ON c.`id` = ic.`course_id`
        LEFT JOIN `course_categories` cc ON cc.`id` = c.`category_id`
        WHERE ic.`centre_id` = :cid {$where}
        ORDER BY c.`display_order` ASC, c.`title` ASC
    ");
    $stmt->execute([':cid' => $centreId]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[] = function_exists('hydrateCourseRow') ? hydrateCourseRow($row) : $row;
    }
    return $out;
}

function isCourseAuthorizedForInstitute(int $centreId, int $courseId): bool
{
    if ($centreId <= 0 || $courseId <= 0) {
        return false;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT ic.`id`
        FROM `institute_courses` ic
        INNER JOIN `centres` ce ON ce.`id` = ic.`centre_id`
        INNER JOIN `courses` co ON co.`id` = ic.`course_id`
        WHERE ic.`centre_id` = :cid
          AND ic.`course_id` = :coid
          AND ic.`is_active` = 1
          AND ce.`centre_type` = "authorised_centre"
          AND ce.`status` = 1
          AND ce.`auth_status` = "active"
          AND co.`status` = 1
          AND co.`is_active` = 1
        LIMIT 1
    ');
    $stmt->execute([':cid' => $centreId, ':coid' => $courseId]);
    return (bool)$stmt->fetchColumn();
}

function syncInstituteAuthorizedCourses(int $centreId, array $courseIds, int $adminId): array
{
    if ($centreId <= 0 || !getCentreById($centreId)) {
        return ['success' => false, 'message' => 'Institute not found.'];
    }
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $courseIds), static fn($v) => $v > 0)));
    $pdo      = getPdo();
    $pdo->beginTransaction();
    try {
        // Deactivate all first (preserves historical enrollments and audit history)
        $pdo->prepare('UPDATE `institute_courses` SET `is_active` = 0 WHERE `centre_id` = :cid')->execute([':cid' => $centreId]);

        $chkCourse = $pdo->prepare('SELECT `id` FROM `courses` WHERE `id` = :id LIMIT 1');
        $upsert    = $pdo->prepare('
            INSERT INTO `institute_courses` (`centre_id`, `course_id`, `is_active`, `authorized_by`)
            VALUES (:cid, :coid, 1, :aby)
            ON DUPLICATE KEY UPDATE `is_active` = 1, `authorized_by` = VALUES(`authorized_by`)
        ');
        $count = 0;
        foreach ($cleanIds as $coid) {
            $chkCourse->execute([':id' => $coid]);
            if ($chkCourse->fetch()) {
                $upsert->execute([
                    ':cid'  => $centreId,
                    ':coid' => $coid,
                    ':aby'  => $adminId > 0 ? $adminId : null,
                ]);
                $count++;
            }
        }
        $pdo->commit();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('institute_courses_updated', 'centre', $centreId, "Updated authorized courses ({$count} active) for centre #{$centreId}.", $adminId > 0 ? $adminId : null);
        }
        return ['success' => true, 'count' => $count];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('syncInstituteAuthorizedCourses failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to save authorized courses.'];
    }
}

function listPublicAuthorisedInstitutes(array $filters = []): array
{
    $pdo    = getPdo();
    $where  = ["ce.`centre_type` = 'authorised_centre'", 'ce.`status` = 1', "ce.`auth_status` = 'active'", 'ce.`is_public_listed` = 1'];
    $params = [];

    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(ce.`centre_name` LIKE :s1 OR ce.`centre_code` LIKE :s2 OR ce.`city` LIKE :s3 OR ce.`state` LIKE :s4)';
        $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $s;
    }
    if (!empty($filters['city'])) {
        $where[] = 'ce.`city` = :city';
        $params[':city'] = trim((string)$filters['city']);
    }
    if (!empty($filters['state'])) {
        $where[] = 'ce.`state` = :state';
        $params[':state'] = trim((string)$filters['state']);
    }
    if (!empty($filters['course_id']) && (int)$filters['course_id'] > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM `institute_courses` ic WHERE ic.`centre_id` = ce.`id` AND ic.`course_id` = :coid AND ic.`is_active` = 1)';
        $params[':coid'] = (int)$filters['course_id'];
    }

    $whereSql = implode(' AND ', $where);
    $stmt     = $pdo->prepare("
        SELECT ce.`id`, ce.`centre_code`, ce.`centre_name`, ce.`institute_type`, ce.`contact_person`,
               ce.`address_line`, ce.`city`, ce.`state`, ce.`pincode`, ce.`phone`, ce.`email`, ce.`website`,
               ce.`google_map_url`, ce.`authorized_at`, ce.`authorization_ref`
        FROM `centres` ce
        WHERE {$whereSql}
        ORDER BY ce.`display_order` ASC, ce.`centre_name` ASC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    if (!empty($rows)) {
        $ids = array_map(static fn($r) => (int)$r['id'], $rows);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $cSt = $pdo->prepare("
            SELECT ic.`centre_id`, co.`id`, COALESCE(NULLIF(co.`title`, ''), co.`name`) AS title, co.`course_code`
            FROM `institute_courses` ic
            INNER JOIN `courses` co ON co.`id` = ic.`course_id`
            WHERE ic.`centre_id` IN ({$ph}) AND ic.`is_active` = 1 AND co.`status` = 1 AND co.`is_active` = 1
            ORDER BY co.`display_order` ASC, title ASC
        ");
        $cSt->execute($ids);
        $byCentre = [];
        foreach ($cSt->fetchAll() as $cr) {
            $byCentre[(int)$cr['centre_id']][] = [
                'id'          => (int)$cr['id'],
                'title'       => (string)$cr['title'],
                'course_code' => (string)($cr['course_code'] ?? ''),
            ];
        }
        foreach ($rows as &$r) {
            $r['authorized_courses'] = $byCentre[(int)$r['id']] ?? [];
        }
        unset($r);
    }

    return $rows;
}

function verifyInstitutePublic(string $codeOrRef): array
{
    $q = trim($codeOrRef);
    if ($q === '' || mb_strlen($q) > 80 || !preg_match('/^[A-Za-z0-9\-]+$/', $q)) {
        return ['found' => false, 'message' => 'Please enter a valid Centre Code or Authorization Reference.'];
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare("
        SELECT `id`, `centre_type`, `centre_code`, `centre_name`, `institute_type`, `city`, `state`, `pincode`,
               `address_line`, `website`, `auth_status`, `status`, `authorization_ref`, `authorized_at`
        FROM `centres`
        WHERE `centre_type` = 'authorised_centre'
          AND (UPPER(`centre_code`) = UPPER(:q1) OR UPPER(COALESCE(`authorization_ref`, '')) = UPPER(:q2))
        LIMIT 1
    ");
    $stmt->execute([':q1' => $q, ':q2' => $q]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['found' => false, 'message' => 'No authorized training institute matched "' . $q . '".'];
    }

    $effectiveStatus = (string)($row['auth_status'] ?? ((int)$row['status'] === 1 ? 'active' : 'inactive'));
    if ((int)$row['status'] === 0 && $effectiveStatus === 'active') {
        $effectiveStatus = 'inactive';
    }

    $courses = [];
    if ($effectiveStatus === 'active') {
        foreach (getInstituteAuthorizedCourses((int)$row['id'], true) as $c) {
            $courses[] = ['id' => (int)$c['id'], 'title' => (string)$c['title'], 'course_code' => (string)$c['course_code']];
        }
    }

    return [
        'found'             => true,
        'id'                => (int)$row['id'],
        'centre_code'       => (string)$row['centre_code'],
        'centre_name'       => (string)$row['centre_name'],
        'institute_type'    => (string)($row['institute_type'] ?? 'Authorized Training Partner'),
        'city'              => (string)$row['city'],
        'state'             => (string)$row['state'],
        'pincode'           => (string)$row['pincode'],
        'address_line'      => (string)$row['address_line'],
        'website'           => (string)($row['website'] ?? ''),
        'authorization_ref' => (string)($row['authorization_ref'] ?? ''),
        'authorized_at'     => (string)($row['authorized_at'] ?? ''),
        'auth_status'       => $effectiveStatus,
        'authorized_courses'=> $courses,
    ];
}

// =============================================================================
// 3. INSTITUTE ACCOUNTS & AUTHENTICATION
// =============================================================================

function getInstituteAccountById(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT ia.`id`, ia.`centre_id`, ia.`full_name`, ia.`username`, ia.`email`,
               ia.`must_change_password`, ia.`session_version`, ia.`is_active`, ia.`last_login_at`, ia.`password_changed_at`,
               ia.`created_at`, ia.`updated_at`,
               ce.`centre_code`, ce.`centre_name`, ce.`centre_type`, ce.`ownership_type`, ce.`auth_status`, ce.`status` AS centre_status,
               ce.`city`, ce.`state`, ce.`pincode`, ce.`address_line`, ce.`phone`, ce.`email` AS centre_email,
               ce.`contact_person`, ce.`website`, ce.`authorization_ref`, ce.`authorized_at`, ce.`institute_type`
        FROM `institute_accounts` ia
        INNER JOIN `centres` ce ON ce.`id` = ia.`centre_id`
        WHERE ia.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getInstituteAccountsByCentre(int $centreId): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id`, `centre_id`, `full_name`, `username`, `email`, `must_change_password`, `is_active`, `last_login_at`, `created_at` FROM `institute_accounts` WHERE `centre_id` = :cid ORDER BY `id` ASC');
    $stmt->execute([':cid' => $centreId]);
    return $stmt->fetchAll();
}

function listInstituteAccountsAdmin(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];
    if (!empty($filters['centre_id']) && (int)$filters['centre_id'] > 0) {
        $where[] = 'ia.`centre_id` = :cid';
        $params[':cid'] = (int)$filters['centre_id'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(ia.`username` LIKE :s1 OR ia.`full_name` LIKE :s2 OR ia.`email` LIKE :s3 OR ce.`centre_name` LIKE :s4 OR ce.`centre_code` LIKE :s5)';
        $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = $s;
    }
    $accStatus = trim((string)($filters['status'] ?? 'all'));
    if ($accStatus === 'active') {
        $where[] = 'ia.`is_active` = 1';
    } elseif ($accStatus === 'inactive') {
        $where[] = 'ia.`is_active` = 0';
    } elseif ($accStatus === 'pwd_change') {
        $where[] = 'ia.`must_change_password` = 1';
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `institute_accounts` ia INNER JOIN `centres` ce ON ce.`id` = ia.`centre_id` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT ia.`id`, ia.`centre_id`, ia.`full_name`, ia.`username`, ia.`email`, ia.`must_change_password`,
               ia.`is_active`, ia.`last_login_at`, ia.`created_at`,
               ce.`centre_code`, ce.`centre_name`, ce.`auth_status`, ce.`status` AS centre_status
        FROM `institute_accounts` ia
        INNER JOIN `centres` ce ON ce.`id` = ia.`centre_id`
        WHERE {$whereSql}
        ORDER BY ia.`id` DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function createInstituteAccountForCentre(int $centreId, array $data, int $adminId): array
{
    $centre = getCentreById($centreId);
    if (!$centre || $centre['centre_type'] !== 'authorised_centre') {
        return ['success' => false, 'message' => 'Selected centre must be an Authorised Centre.'];
    }

    $fullName = normalizeText($data['full_name'] ?? '', 150);
    $username = strtolower(trim((string)($data['username'] ?? '')));
    $email    = strtolower(trim((string)($data['email'] ?? '')));
    $rawPass  = (string)($data['password'] ?? '');
    $mustChg  = array_key_exists('must_change_password', $data) ? (!empty($data['must_change_password']) ? 1 : 0) : 1;
    if ($rawPass === '') {
        $rawPass = generateSecureTempPassword(12);
    }

    if ($fullName === '' || !validateEmail($email) || !preg_match('/^[a-z0-9_.\-]{4,60}$/', $username) || strlen($rawPass) < 8) {
        return ['success' => false, 'message' => 'Provide valid full name, email, username (4–60 chars: letters, digits, _, ., -), and password (min 8 chars).'];
    }

    $pdo = getPdo();
    try {
        $chk = $pdo->prepare('SELECT `id` FROM `institute_accounts` WHERE `username` = :u OR `email` = :e LIMIT 1');
        $chk->execute([':u' => $username, ':e' => $email]);
        if ($chk->fetch()) {
            return ['success' => false, 'message' => 'Username or email is already in use by an institute account.'];
        }

        $ins = $pdo->prepare('
            INSERT INTO `institute_accounts` (`centre_id`, `full_name`, `username`, `email`, `password_hash`, `must_change_password`, `is_active`, `created_by`)
            VALUES (:cid, :fn, :un, :em, :ph, :mcp, 1, :cb)
        ');
        $ins->execute([
            ':cid' => $centreId,
            ':fn'  => $fullName,
            ':un'  => $username,
            ':em'  => $email,
            ':ph'  => password_hash($rawPass, PASSWORD_DEFAULT),
            ':mcp' => $mustChg,
            ':cb'  => $adminId > 0 ? $adminId : null,
        ]);
        $newId = (int)$pdo->lastInsertId();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('institute_account_created', 'institute_account', $newId, "Created institute account '{$username}' for {$centre['centre_code']}.", $adminId > 0 ? $adminId : null);
        }
        return [
            'success'              => true,
            'account_id'           => $newId,
            'username'             => $username,
            'email'                => $email,
            'full_name'            => $fullName,
            'temp_password'        => $rawPass,
            'must_change_password' => $mustChg,
        ];
    } catch (Throwable $e) {
        logAppError('createInstituteAccountForCentre failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to create institute account.'];
    }
}

function updateInstituteAccountDetails(int $centreId, int $accountId, array $data, int $adminId): array
{
    $acc = getInstituteAccountById($accountId);
    if (!$acc || ($centreId > 0 && (int)$acc['centre_id'] !== $centreId)) {
        return ['success' => false, 'message' => 'Institute account not found for this centre.'];
    }

    $fullName = normalizeText($data['full_name'] ?? '', 150);
    $username = strtolower(trim((string)($data['username'] ?? '')));
    $email    = strtolower(trim((string)($data['email'] ?? '')));

    if ($fullName === '' || !validateEmail($email) || !preg_match('/^[a-z0-9_.\-]{4,60}$/', $username)) {
        return ['success' => false, 'message' => 'Provide valid full name, email, and username (4–60 chars: lowercase letters, digits, _, ., -).'];
    }

    $pdo = getPdo();
    try {
        $chk = $pdo->prepare('SELECT `id` FROM `institute_accounts` WHERE (`username` = :u OR `email` = :e) AND `id` != :id LIMIT 1');
        $chk->execute([':u' => $username, ':e' => $email, ':id' => $accountId]);
        if ($chk->fetch()) {
            return ['success' => false, 'message' => 'That username or email is already assigned to another institute account.'];
        }

        $ok = $pdo->prepare('UPDATE `institute_accounts` SET `full_name` = :fn, `username` = :un, `email` = :em, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id AND `centre_id` = :cid')
            ->execute([
                ':fn'  => $fullName,
                ':un'  => $username,
                ':em'  => $email,
                ':id'  => $accountId,
                ':cid' => (int)$acc['centre_id'],
            ]);

        if ($ok && function_exists('logAdminActivity')) {
            $oldUser = (string)$acc['username'];
            logAdminActivity(
                'institute_account_updated',
                'institute_account',
                $accountId,
                "Updated institute account '{$oldUser}' -> '{$username}' ({$acc['centre_code']}).",
                $adminId > 0 ? $adminId : null
            );
        }

        return [
            'success'   => $ok,
            'username'  => $username,
            'email'     => $email,
            'full_name' => $fullName,
            'message'   => $ok ? 'Account username & details updated.' : 'Unable to update account.',
        ];
    } catch (Throwable $e) {
        logAppError('updateInstituteAccountDetails failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to update institute account details.'];
    }
}

function resetInstituteAccountPassword(int $accountId, int $adminId, ?string $newPassword = null, bool $requireChange = true, int $expectedCentreId = 0): array
{
    $acc = getInstituteAccountById($accountId);
    if (!$acc || ($expectedCentreId > 0 && (int)$acc['centre_id'] !== $expectedCentreId)) {
        return ['success' => false, 'message' => 'Institute account not found.'];
    }
    $minLen = defined('ACCOUNT_MIN_PASSWORD_LENGTH') ? ACCOUNT_MIN_PASSWORD_LENGTH : 15;
    $raw = ($newPassword !== null && $newPassword !== '')
        ? $newPassword
        : (function_exists('generateCryptographicPassword') ? generateCryptographicPassword(18) : generateSecureTempPassword(18));
    if (mb_strlen($raw, 'UTF-8') < $minLen) {
        return ['success' => false, 'message' => "Password must be at least {$minLen} characters."];
    }
    $mustChg = $requireChange ? 1 : 0;
    $hash    = function_exists('hashAccountPassword') ? hashAccountPassword($raw) : password_hash($raw, PASSWORD_DEFAULT);
    $pdo     = getPdo();
    $ok      = $pdo->prepare('UPDATE `institute_accounts` SET `password_hash` = :ph, `must_change_password` = :mcp, `session_version` = `session_version` + 1, `password_changed_at` = CURRENT_TIMESTAMP WHERE `id` = :id')
        ->execute([':ph' => $hash, ':mcp' => $mustChg, ':id' => $accountId]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('institute_password_reset', 'institute_account', $accountId, "Reset password for institute account '{$acc['username']}' ({$acc['centre_code']}). Active sessions invalidated.", $adminId > 0 ? $adminId : null);
    }
    return [
        'success'              => $ok,
        'temp_password'        => $raw,
        'username'             => $acc['username'],
        'email'                => $acc['email'],
        'full_name'            => $acc['full_name'],
        'must_change_password' => $mustChg,
    ];
}

function toggleInstituteAccountActive(int $accountId, int $isActive, int $adminId, int $expectedCentreId = 0): array
{
    $acc = getInstituteAccountById($accountId);
    if (!$acc || ($expectedCentreId > 0 && (int)$acc['centre_id'] !== $expectedCentreId)) {
        return ['success' => false, 'message' => 'Institute account not found.'];
    }
    $val = $isActive === 1 ? 1 : 0;
    $pdo = getPdo();
    $ok  = $pdo->prepare('UPDATE `institute_accounts` SET `is_active` = :a WHERE `id` = :id')->execute([':a' => $val, ':id' => $accountId]);
    if ($ok && function_exists('logAdminActivity')) {
        logAdminActivity('institute_account_status', 'institute_account', $accountId, ($val ? 'Activated' : 'Deactivated') . " institute account '{$acc['username']}'.", $adminId > 0 ? $adminId : null);
    }
    return ['success' => $ok];
}

function attemptInstituteLogin(string $identifier, string $password): array
{
    $identifier = trim($identifier);
    if ($identifier === '' || $password === '') {
        return ['success' => false, 'message' => 'Please enter username/email and password.'];
    }

    $attemptsKey = 'institute_login_attempts';
    if (isAuthRateLimited($attemptsKey, 'institute_login', 5, 15, 300)) {
        return ['success' => false, 'message' => 'Too many login attempts. Please wait a few minutes before retrying.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT ia.*, ce.`centre_code`, ce.`centre_name`, ce.`centre_type`, ce.`auth_status`, ce.`status` AS centre_status
        FROM `institute_accounts` ia
        INNER JOIN `centres` ce ON ce.`id` = ia.`centre_id`
        WHERE LOWER(ia.`username`) = LOWER(:u1) OR LOWER(ia.`email`) = LOWER(:u2)
        LIMIT 1
    ');
    $stmt->execute([':u1' => $identifier, ':u2' => $identifier]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, (string)$row['password_hash'])) {
        recordAuthFailure($attemptsKey, 'institute_login', 300);
        if (function_exists('logAdminActivity')) {
            logAdminActivity('institute_login_failed', 'institute_account', null, 'Failed institute login attempt for: ' . mb_substr($identifier, 0, 80), null, $identifier);
        }
        return ['success' => false, 'message' => 'Invalid username/email or password.'];
    }

    if ((int)$row['is_active'] !== 1) {
        return ['success' => false, 'message' => 'Your institute account is currently inactive. Please contact ACESD administration.'];
    }
    if ($row['centre_type'] !== 'authorised_centre' || $row['auth_status'] !== 'active' || (int)$row['centre_status'] !== 1) {
        $msg = $row['auth_status'] === 'suspended'
            ? 'Your institute authorization is currently suspended. Contact ACESD administration.'
            : 'Your institute authorization is currently inactive. Contact ACESD administration.';
        return ['success' => false, 'message' => $msg];
    }

    $rehashNeeded = function_exists('accountPasswordNeedsRehash')
        ? accountPasswordNeedsRehash((string)$row['password_hash'])
        : password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT);
    if ($rehashNeeded) {
        $newHash = function_exists('hashAccountPassword') ? hashAccountPassword($password) : password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE `institute_accounts` SET `password_hash` = :ph WHERE `id` = :id')
            ->execute([':ph' => $newHash, ':id' => (int)$row['id']]);
    }
    $pdo->prepare('UPDATE `institute_accounts` SET `last_login_at` = NOW() WHERE `id` = :id')->execute([':id' => (int)$row['id']]);

    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION['institute_account_id']           = (int)$row['id'];
    $_SESSION['institute_centre_id']            = (int)$row['centre_id'];
    $_SESSION['institute_username']             = (string)$row['username'];
    $_SESSION['institute_session_version']      = (int)($row['session_version'] ?? 1);
    $_SESSION['institute_must_change_password'] = (int)$row['must_change_password'] === 1;
    $_SESSION['institute_last_activity']        = time();

    resetAuthFailures($attemptsKey, 'institute_login');
    rotateCsrfToken();

    if (function_exists('logAdminActivity')) {
        logAdminActivity('institute_login_success', 'institute_account', (int)$row['id'], "Institute '{$row['centre_code']}' signed in as '{$row['username']}'.", null, (string)$row['full_name']);
    }

    return [
        'success'              => true,
        'account_id'           => (int)$row['id'],
        'must_change_password' => (int)$row['must_change_password'] === 1,
        'centre_id'            => (int)$row['centre_id'],
        'centre_code'          => (string)$row['centre_code'],
    ];
}

function logoutInstituteAccount(): void
{
    unset(
        $_SESSION['institute_account_id'],
        $_SESSION['institute_centre_id'],
        $_SESSION['institute_username'],
        $_SESSION['institute_session_version'],
        $_SESSION['institute_must_change_password'],
        $_SESSION['institute_last_activity']
    );
    if (
        empty($_SESSION['admin_id'])
        && empty($_SESSION['student_account_id'])
        && empty($_SESSION['inst_admin_contexts'])
        && PHP_SAPI !== 'cli'
        && session_status() === PHP_SESSION_ACTIVE
    ) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }
        session_destroy();
    }
}

function changeInstituteAccountPassword(int $accountId, string $currentPassword, string $newPassword, bool $requireCurrent = true): array
{
    $minLen = defined('ACCOUNT_MIN_PASSWORD_LENGTH') ? ACCOUNT_MIN_PASSWORD_LENGTH : 15;
    if ($accountId <= 0) {
        return ['success' => false, 'message' => 'Invalid institute account.'];
    }
    if (function_exists('validateNewAccountPassword')) {
        $pwCheck = validateNewAccountPassword($newPassword, $minLen);
        if (!$pwCheck['valid']) {
            return ['success' => false, 'message' => $pwCheck['message']];
        }
    } elseif (mb_strlen($newPassword, 'UTF-8') < $minLen) {
        return ['success' => false, 'message' => "New password must be at least {$minLen} characters long."];
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id`, `username`, `password_hash`, `must_change_password`, `session_version` FROM `institute_accounts` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $accountId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['success' => false, 'message' => 'Account not found.'];
    }
    $isForced = ((int)($row['must_change_password'] ?? 0) === 1);
    if ($requireCurrent && !password_verify($currentPassword, (string)$row['password_hash'])) {
        return ['success' => false, 'message' => 'Current password is incorrect.'];
    }
    if (password_verify($newPassword, (string)$row['password_hash'])) {
        return ['success' => false, 'message' => 'New password must be different from your current password.'];
    }

    $newHash    = function_exists('hashAccountPassword') ? hashAccountPassword($newPassword) : password_hash($newPassword, PASSWORD_DEFAULT);
    $newVersion = (int)($row['session_version'] ?? 1) + 1;
    $ok = $pdo->prepare('UPDATE `institute_accounts` SET `password_hash` = :ph, `must_change_password` = 0, `session_version` = :sv, `password_changed_at` = NOW() WHERE `id` = :id')
        ->execute([':ph' => $newHash, ':sv' => $newVersion, ':id' => $accountId]);
    if ($ok) {
        if (isset($_SESSION['institute_account_id']) && (int)$_SESSION['institute_account_id'] === $accountId) {
            $_SESSION['institute_must_change_password'] = false;
            $_SESSION['institute_session_version']      = $newVersion;
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
        }
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                $isForced ? 'institute_temp_password_changed' : 'institute_password_changed',
                'institute_account',
                $accountId,
                ($isForced ? "Institute account '{$row['username']}' completed required temporary password change." : "Institute account '{$row['username']}' updated password."),
                null,
                (string)$row['username']
            );
        }
    }
    return ['success' => $ok, 'message' => $ok ? 'Password updated successfully.' : 'Failed to update password.'];
}

// =============================================================================
// 4. DELEGATED ADMIN -> INSTITUTE PORTAL ACCESS (MULTI-TAB ISOLATED)
// =============================================================================

function getCurrentAdminSessionHash(): string
{
    $sid = session_id();
    if ($sid === '') {
        return hash('sha256', 'cli-session');
    }
    return hash('sha256', $sid);
}

function createAdminInstituteAccessGrant(int $adminId, int $centreId, string $mode = 'view'): array
{
    if ($adminId <= 0 || $centreId <= 0) {
        return ['success' => false, 'message' => 'Invalid administrator or institute.'];
    }
    $mode   = ($mode === 'manage' && userCanAccess('institute_portal_manage')) ? 'manage' : 'view';
    $centre = getCentreById($centreId);
    if (!$centre || $centre['centre_type'] !== 'authorised_centre') {
        return ['success' => false, 'message' => 'Selected centre is not an Authorised Institute.'];
    }

    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $sessHash  = getCurrentAdminSessionHash();
    $expiresAt = date('Y-m-d H:i:s', time() + 90);

    $pdo = getPdo();
    $pdo->prepare('DELETE FROM `admin_institute_access_grants` WHERE `expires_at` < NOW()')->execute();

    $stmt = $pdo->prepare('
        INSERT INTO `admin_institute_access_grants` (`token_hash`, `admin_id`, `admin_session_hash`, `centre_id`, `access_mode`, `expires_at`)
        VALUES (:th, :aid, :sh, :cid, :mode, :exp)
    ');
    $stmt->execute([
        ':th'   => $tokenHash,
        ':aid'  => $adminId,
        ':sh'   => $sessHash,
        ':cid'  => $centreId,
        ':mode' => $mode,
        ':exp'  => $expiresAt,
    ]);

    return ['success' => true, 'grant' => $rawToken, 'grant_token' => $rawToken, 'centre_id' => $centreId, 'mode' => $mode];
}

function consumeAdminInstituteAccessGrant(string $rawToken, int $currentAdminId): array
{
    $rawToken = trim($rawToken);
    if ($rawToken === '' || !preg_match('/^[a-f0-9]{64}$/', $rawToken) || $currentAdminId <= 0) {
        return ['success' => false, 'message' => 'Invalid or malformed access grant.'];
    }

    $tokenHash = hash('sha256', $rawToken);
    $sessHash  = getCurrentAdminSessionHash();
    $pdo       = getPdo();

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM `admin_institute_access_grants` WHERE `token_hash` = :th LIMIT 1 FOR UPDATE');
        $stmt->execute([':th' => $tokenHash]);
        $grant = $stmt->fetch();

        if (
            !$grant
            || $grant['used_at'] !== null
            || strtotime((string)$grant['expires_at']) < time()
            || (int)$grant['admin_id'] !== $currentAdminId
            || !hash_equals((string)$grant['admin_session_hash'], $sessHash)
        ) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'This institute access link is expired, invalid, or already used.'];
        }

        $pdo->prepare('UPDATE `admin_institute_access_grants` SET `used_at` = NOW() WHERE `id` = :id')
            ->execute([':id' => (int)$grant['id']]);

        $ctxKey      = bin2hex(random_bytes(16));
        $ctxHash     = hash('sha256', $ctxKey);
        $idleLimit   = defined('SESSION_IDLE_TIMEOUT') ? (int)SESSION_IDLE_TIMEOUT : 3600;
        $sessionExp  = date('Y-m-d H:i:s', time() + $idleLimit);
        $ip          = function_exists('resolveClientIp') ? resolveClientIp() : 'unknown';

        $ins = $pdo->prepare('
            INSERT INTO `admin_institute_sessions`
            (`context_hash`, `admin_id`, `admin_session_hash`, `centre_id`, `access_mode`, `ip_address`, `last_activity_at`, `expires_at`)
            VALUES
            (:ch, :aid, :sh, :cid, :mode, :ip, NOW(), :exp)
        ');
        $ins->execute([
            ':ch'   => $ctxHash,
            ':aid'  => $currentAdminId,
            ':sh'   => $sessHash,
            ':cid'  => (int)$grant['centre_id'],
            ':mode' => (string)$grant['access_mode'],
            ':ip'   => mb_substr($ip, 0, 45),
            ':exp'  => $sessionExp,
        ]);

        if (!isset($_SESSION['inst_admin_contexts']) || !is_array($_SESSION['inst_admin_contexts'])) {
            $_SESSION['inst_admin_contexts'] = [];
        }
        $_SESSION['inst_admin_contexts'][$ctxKey] = [
            'centre_id'   => (int)$grant['centre_id'],
            'admin_id'    => $currentAdminId,
            'access_mode' => (string)$grant['access_mode'],
            'started_at'  => time(),
        ];

        $pdo->commit();

        $centre = getCentreById((int)$grant['centre_id']);
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'admin_institute_portal_opened',
                'centre',
                (int)$grant['centre_id'],
                'Opened Institute Portal for ' . ($centre['centre_code'] ?? ('#' . $grant['centre_id'])) . ' in ' . strtoupper((string)$grant['access_mode']) . ' mode.',
                $currentAdminId
            );
        }

        return [
            'success'   => true,
            'ctx'       => $ctxKey,
            'centre_id' => (int)$grant['centre_id'],
            'mode'      => (string)$grant['access_mode'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('consumeAdminInstituteAccessGrant failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to establish delegated portal access.'];
    }
}

function resolveDelegatedInstituteContext(string $ctxKey): ?array
{
    $ctxKey = trim($ctxKey);
    if ($ctxKey === '' || !preg_match('/^[a-f0-9]{32}$/', $ctxKey)) {
        return null;
    }
    $adminId = (int)($_SESSION['admin_id'] ?? 0);
    if ($adminId <= 0) {
        return null;
    }
    $admin = function_exists('getCurrentAdmin') ? getCurrentAdmin() : null;
    if (!$admin || (int)$admin['is_active'] !== 1 || !userCanAccess('institute_portal_view')) {
        return null;
    }

    $ctxHash  = hash('sha256', $ctxKey);
    $sessHash = getCurrentAdminSessionHash();
    $pdo      = getPdo();
    $stmt     = $pdo->prepare('
        SELECT ais.*, ce.`centre_code`, ce.`centre_name`, ce.`auth_status`, ce.`status` AS centre_status,
               ce.`city`, ce.`state`, ce.`pincode`, ce.`address_line`, ce.`phone`, ce.`email` AS centre_email,
               ce.`contact_person`, ce.`website`, ce.`authorization_ref`, ce.`authorized_at`, ce.`institute_type`
        FROM `admin_institute_sessions` ais
        INNER JOIN `centres` ce ON ce.`id` = ais.`centre_id`
        WHERE ais.`context_hash` = :ch
          AND ais.`admin_id` = :aid
          AND ais.`admin_session_hash` = :sh
          AND ais.`revoked_at` IS NULL
          AND ais.`expires_at` > NOW()
        LIMIT 1
    ');
    $stmt->execute([
        ':ch'  => $ctxHash,
        ':aid' => $adminId,
        ':sh'  => $sessHash,
    ]);
    $row = $stmt->fetch();
    if (!$row) {
        unset($_SESSION['inst_admin_contexts'][$ctxKey]);
        return null;
    }

    $idleLimit = defined('SESSION_IDLE_TIMEOUT') ? (int)SESSION_IDLE_TIMEOUT : 3600;
    $newExp    = date('Y-m-d H:i:s', time() + $idleLimit);
    $pdo->prepare('UPDATE `admin_institute_sessions` SET `last_activity_at` = NOW(), `expires_at` = :exp WHERE `id` = :id')
        ->execute([':exp' => $newExp, ':id' => (int)$row['id']]);

    return [
        'ctx'               => $ctxKey,
        'session_db_id'     => (int)$row['id'],
        'centre_id'         => (int)$row['centre_id'],
        'centre_code'       => (string)$row['centre_code'],
        'centre_name'       => (string)$row['centre_name'],
        'auth_status'       => (string)$row['auth_status'],
        'centre_status'     => (int)$row['centre_status'],
        'city'              => (string)$row['city'],
        'state'             => (string)$row['state'],
        'pincode'           => (string)$row['pincode'],
        'address_line'      => (string)$row['address_line'],
        'phone'             => (string)$row['phone'],
        'centre_email'      => (string)($row['centre_email'] ?? ''),
        'contact_person'    => (string)($row['contact_person'] ?? ''),
        'website'           => (string)($row['website'] ?? ''),
        'authorization_ref' => (string)($row['authorization_ref'] ?? ''),
        'authorized_at'     => (string)($row['authorized_at'] ?? ''),
        'institute_type'    => (string)($row['institute_type'] ?? ''),
        'admin_id'          => $adminId,
        'admin_name'        => (string)$admin['name'],
        'admin_email'       => (string)$admin['email'],
        'access_mode'       => (string)$row['access_mode'],
        'mode'              => (string)$row['access_mode'],
    ];
}

function switchDelegatedInstituteMode(string $ctxKey, string $targetMode, int $adminId): array
{
    if (!in_array($targetMode, ['view', 'manage'], true)) {
        return ['success' => false, 'message' => 'Invalid access mode.'];
    }
    if ($targetMode === 'manage' && !userCanAccess('institute_portal_manage')) {
        return ['success' => false, 'message' => 'Permission denied for Manage Mode.'];
    }
    $resolved = resolveDelegatedInstituteContext($ctxKey);
    if (!$resolved) {
        return ['success' => false, 'message' => 'Active delegated session not found or expired.'];
    }

    $pdo = getPdo();
    $pdo->prepare('UPDATE `admin_institute_sessions` SET `access_mode` = :m WHERE `id` = :id')
        ->execute([':m' => $targetMode, ':id' => (int)$resolved['session_db_id']]);
    if (isset($_SESSION['inst_admin_contexts'][$ctxKey])) {
        $_SESSION['inst_admin_contexts'][$ctxKey]['access_mode'] = $targetMode;
    }

    if (function_exists('logAdminActivity')) {
        logAdminActivity(
            'admin_institute_mode_switched',
            'centre',
            (int)$resolved['centre_id'],
            "Switched delegated portal mode for {$resolved['centre_code']} to " . strtoupper($targetMode) . '.',
            $adminId
        );
    }
    return ['success' => true, 'mode' => $targetMode];
}

function revokeDelegatedInstituteContext(string $ctxKey): void
{
    $ctxKey = trim($ctxKey);
    if ($ctxKey === '' || !preg_match('/^[a-f0-9]{32}$/', $ctxKey)) {
        return;
    }
    $resolved = resolveDelegatedInstituteContext($ctxKey);
    $pdo      = getPdo();
    $pdo->prepare('UPDATE `admin_institute_sessions` SET `revoked_at` = NOW() WHERE `context_hash` = :ch AND `revoked_at` IS NULL')
        ->execute([':ch' => hash('sha256', $ctxKey)]);
    unset($_SESSION['inst_admin_contexts'][$ctxKey]);

    if ($resolved && function_exists('logAdminActivity')) {
        logAdminActivity(
            'admin_institute_portal_exited',
            'centre',
            (int)$resolved['centre_id'],
            "Exited delegated Institute Portal view for {$resolved['centre_code']}.",
            (int)$resolved['admin_id']
        );
    }
}

function revokeAllDelegatedContextsForAdminSession(): void
{
    try {
        $pdo      = getPdo();
        $sessHash = getCurrentAdminSessionHash();
        $pdo->prepare('UPDATE `admin_institute_sessions` SET `revoked_at` = NOW() WHERE `admin_session_hash` = :sh AND `revoked_at` IS NULL')
            ->execute([':sh' => $sessHash]);
    } catch (Throwable $e) {
        // Ignore if DB unavailable during shutdown
    }
}

// =============================================================================
// 5. DASHBOARD & MONITORING AGGREGATES
// =============================================================================

function getInstituteDashboardMetrics(int $centreId): array
{
    $pdo = getPdo();

    $scStmt = $pdo->prepare("
        SELECT
            COUNT(DISTINCT sc.`student_id`) AS unique_students,
            COUNT(*) AS total_enrollments,
            SUM(CASE WHEN COALESCE(sc.`registration_source`, 'institute') = 'self' THEN 1 ELSE 0 END) AS self_registered,
            SUM(CASE WHEN COALESCE(sc.`registration_source`, 'institute') = 'institute' THEN 1 ELSE 0 END) AS institute_registered,
            SUM(CASE WHEN sc.`status` = 'active' THEN 1 ELSE 0 END) AS active_enrollments,
            SUM(CASE WHEN sc.`status` = 'completed' THEN 1 ELSE 0 END) AS completed_enrollments,
            SUM(CASE WHEN sc.`certification_status` = 'certified' THEN 1 ELSE 0 END) AS certified_enrollments,
            SUM(CASE WHEN sc.`status` = 'completed' AND sc.`certification_status` != 'certified' THEN 1 ELSE 0 END) AS completed_uncertified
        FROM `student_courses` sc
        WHERE sc.`centre_id` = :cid
    ");
    $scStmt->execute([':cid' => $centreId]);
    $sc = $scStmt->fetch() ?: [];

    $inqStmt = $pdo->prepare("SELECT COUNT(*) FROM `student_inquiries` WHERE `centre_id` = :cid AND `status` = 'Pending'");
    $inqStmt->execute([':cid' => $centreId]);
    $pendingInq = (int)$inqStmt->fetchColumn();

    $creqStmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN `status` IN ('pending','under_review','correction_required') THEN 1 ELSE 0 END) AS pending_requests,
            SUM(CASE WHEN `status` = 'approved' THEN 1 ELSE 0 END) AS approved_requests,
            SUM(CASE WHEN `status` = 'issued' THEN 1 ELSE 0 END) AS issued_certificates
        FROM `certificate_requests`
        WHERE `centre_id` = :cid
    ");
    $creqStmt->execute([':cid' => $centreId]);
    $creq = $creqStmt->fetch() ?: [];

    $finFull      = function_exists('calculateInstituteFinancials') ? calculateInstituteFinancials($pdo, $centreId) : null;
    $finOv        = is_array($finFull['overview'] ?? null) ? $finFull['overview'] : [];
    $verifiedPaid = (string)($finOv['total_received'] ?? '0.00');
    $outstanding  = (string)($finOv['pending_amount'] ?? '0.00');

    $trendStmt = $pdo->prepare("
        SELECT DATE_FORMAT(sc.`created_at`, '%Y-%m') AS ym, COUNT(*) AS cnt
        FROM `student_courses` sc
        WHERE sc.`centre_id` = :cid AND sc.`created_at` >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY ym
        ORDER BY ym ASC
    ");
    $trendStmt->execute([':cid' => $centreId]);
    $monthlyTrend = $trendStmt->fetchAll() ?: [];

    $actCoursesStmt = $pdo->prepare("SELECT COUNT(*) FROM `institute_courses` WHERE `centre_id` = :cid AND `is_active` = 1");
    $actCoursesStmt->execute([':cid' => $centreId]);
    $authorizedCoursesCount = (int)$actCoursesStmt->fetchColumn();

    return [
        'unique_students'          => (int)($sc['unique_students'] ?? 0),
        'total_enrollments'        => (int)($sc['total_enrollments'] ?? 0),
        'self_registered'          => (int)($sc['self_registered'] ?? 0),
        'institute_registered'     => (int)($sc['institute_registered'] ?? 0),
        'pending_inquiries'        => $pendingInq,
        'active_students'          => (int)($sc['active_enrollments'] ?? 0),
        'completed_enrollments'    => (int)($sc['completed_enrollments'] ?? 0),
        'certified_students'       => (int)($sc['certified_enrollments'] ?? 0),
        'completed_uncertified'    => (int)($sc['completed_uncertified'] ?? 0),
        'pending_cert_requests'    => (int)($creq['pending_requests'] ?? 0),
        'approved_cert_requests'   => (int)($creq['approved_requests'] ?? 0),
        'issued_certificates'      => (int)($creq['issued_certificates'] ?? 0),
        'verified_payments'        => number_format((float)$verifiedPaid, 2, '.', ''),
        'outstanding_fees'         => number_format((float)$outstanding, 2, '.', ''),
        'authorized_courses_count' => $authorizedCoursesCount,
        'monthly_trend'            => $monthlyTrend,
    ];
}

function listAuthorisedCentresWithStats(array $filters = [], int $page = 1, int $limit = 15): array
{
    $filters['centre_type'] = 'authorised_centre';
    $base = listCentresAdmin($filters, $page, $limit);
    $rows = $base['rows'];
    if (empty($rows)) {
        return $base;
    }

    $pdo = getPdo();
    $ids = array_map(static fn($r) => (int)$r['id'], $rows);
    $ph  = implode(',', array_fill(0, count($ids), '?'));

    $scStmt = $pdo->prepare("
        SELECT `centre_id`,
               COUNT(DISTINCT `student_id`) AS unique_students,
               COUNT(*) AS total_enrollments,
               SUM(CASE WHEN COALESCE(`registration_source`, 'institute') = 'self' THEN 1 ELSE 0 END) AS self_registered,
               SUM(CASE WHEN COALESCE(`registration_source`, 'institute') = 'institute' THEN 1 ELSE 0 END) AS institute_registered,
               SUM(CASE WHEN `status` = 'active' THEN 1 ELSE 0 END) AS active_enrollments,
               SUM(CASE WHEN `status` = 'completed' THEN 1 ELSE 0 END) AS completed_enrollments,
               SUM(CASE WHEN `certification_status` = 'certified' THEN 1 ELSE 0 END) AS certified_students
        FROM `student_courses`
        WHERE `centre_id` IN ({$ph})
        GROUP BY `centre_id`
    ");
    $scStmt->execute($ids);
    $scMap = [];
    foreach ($scStmt->fetchAll() as $r) {
        $scMap[(int)$r['centre_id']] = $r;
    }

    $crStmt = $pdo->prepare("
        SELECT `centre_id`,
               SUM(CASE WHEN `status` IN ('pending','under_review','correction_required') THEN 1 ELSE 0 END) AS pending_cert_requests
        FROM `certificate_requests`
        WHERE `centre_id` IN ({$ph})
        GROUP BY `centre_id`
    ");
    $crStmt->execute($ids);
    $crMap = [];
    foreach ($crStmt->fetchAll() as $r) {
        $crMap[(int)$r['centre_id']] = (int)$r['pending_cert_requests'];
    }

    $payStmt = $pdo->prepare("
        SELECT `centre_id`,
               COALESCE(SUM(CASE WHEN `status` = 'verified' THEN `amount` ELSE 0 END), 0) AS verified_payments
        FROM `institute_payments`
        WHERE `centre_id` IN ({$ph})
        GROUP BY `centre_id`
    ");
    $payStmt->execute($ids);
    $payMap = [];
    foreach ($payStmt->fetchAll() as $r) {
        $payMap[(int)$r['centre_id']] = (string)$r['verified_payments'];
    }

    $outStmt = $pdo->prepare("
        SELECT cr.`centre_id`,
               COALESCE(SUM(GREATEST(0, cr.`certification_fee` - COALESCE(vp.`paid_sum`, 0))), 0) AS outstanding_fees
        FROM `certificate_requests` cr
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS paid_sum
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = 'verified'
            GROUP BY ipa.`certificate_request_id`
        ) vp ON vp.`certificate_request_id` = cr.`id`
        WHERE cr.`centre_id` IN ({$ph}) AND cr.`status` != 'rejected' AND cr.`fee_waived` = 0
        GROUP BY cr.`centre_id`
    ");
    $outStmt->execute($ids);
    $outMap = [];
    foreach ($outStmt->fetchAll() as $r) {
        $outMap[(int)$r['centre_id']] = (string)$r['outstanding_fees'];
    }

    foreach ($rows as &$r) {
        $cid = (int)$r['id'];
        $s   = $scMap[$cid] ?? [];
        $r['unique_students']       = (int)($s['unique_students'] ?? 0);
        $r['total_enrollments']     = (int)($s['total_enrollments'] ?? 0);
        $r['self_registered']       = (int)($s['self_registered'] ?? 0);
        $r['institute_registered']  = (int)($s['institute_registered'] ?? 0);
        $r['active_enrollments']    = (int)($s['active_enrollments'] ?? 0);
        $r['completed_enrollments'] = (int)($s['completed_enrollments'] ?? 0);
        $r['certified_students']    = (int)($s['certified_students'] ?? 0);
        $r['pending_cert_requests'] = $crMap[$cid] ?? 0;
        $r['verified_payments']     = number_format((float)($payMap[$cid] ?? 0), 2, '.', '');
        $r['outstanding_fees']      = number_format((float)($outMap[$cid] ?? 0), 2, '.', '');
    }
    unset($r);
    $base['rows'] = $rows;
    return $base;
}

function getAccurateSystemMonitoringStats(): array
{
    $pdo = getPdo();

    $instRow = $pdo->query("
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN `auth_status` = 'active' AND `status` = 1 THEN 1 ELSE 0 END) AS active_count,
               SUM(CASE WHEN `auth_status` = 'suspended' THEN 1 ELSE 0 END) AS suspended_count
        FROM `centres`
        WHERE `centre_type` = 'authorised_centre'
    ")->fetch() ?: [];

    $pendingApps = (int)$pdo->query("SELECT COUNT(*) FROM `institute_inquiries` WHERE `status` IN ('pending','under_review')")->fetchColumn();

    $uniqueStudents = (int)$pdo->query('SELECT COUNT(*) FROM `students`')->fetchColumn();
    $acetechStudents = (int)$pdo->query("SELECT COUNT(*) FROM `students` WHERE UPPER(COALESCE(`source_system`, '')) = 'ACETECH'")->fetchColumn();
    $partnerStudents = (int)$pdo->query("SELECT COUNT(DISTINCT `student_id`) FROM `student_courses` WHERE `centre_id` IS NOT NULL")->fetchColumn();

    $scRow = $pdo->query("
        SELECT COUNT(*) AS total_enrollments,
               SUM(CASE WHEN sc.`status` = 'active' THEN 1 ELSE 0 END) AS active_enrollments,
               SUM(CASE WHEN sc.`status` = 'completed' THEN 1 ELSE 0 END) AS completed_enrollments,
               SUM(CASE WHEN sc.`centre_id` IS NOT NULL AND COALESCE(sc.`registration_source`, 'institute') = 'self' THEN 1 ELSE 0 END) AS self_reg_enrollments,
               SUM(CASE WHEN sc.`centre_id` IS NOT NULL AND COALESCE(sc.`registration_source`, 'institute') = 'institute' THEN 1 ELSE 0 END) AS inst_reg_enrollments,
               SUM(CASE WHEN sc.`centre_id` IS NULL AND (UPPER(COALESCE(s.`source_system`, '')) = 'ACETECH' OR sc.`registration_source` = 'acetech') THEN 1 ELSE 0 END) AS acetech_enrollments,
               SUM(CASE WHEN sc.`centre_id` IS NULL AND UPPER(COALESCE(s.`source_system`, '')) != 'ACETECH' AND COALESCE(sc.`registration_source`, 'legacy') != 'acetech' THEN 1 ELSE 0 END) AS legacy_other_enrollments
        FROM `student_courses` sc
        INNER JOIN `students` s ON s.`id` = sc.`student_id`
    ")->fetch() ?: [];

    $pendingStuInq = (int)$pdo->query("SELECT COUNT(*) FROM `student_inquiries` WHERE `status` = 'Pending'")->fetchColumn();

    $creqRow = $pdo->query("
        SELECT COUNT(*) AS total_requests,
               SUM(CASE WHEN cr.`status` IN ('pending','under_review','correction_required') AND cr.`fee_waived` = 0 AND NOT (cr.`certification_fee` > 0 AND COALESCE(vp.`paid_sum`, 0) >= cr.`certification_fee`) THEN 1 ELSE 0 END) AS payment_pending_requests,
               SUM(CASE WHEN cr.`status` = 'approved' THEN 1 ELSE 0 END) AS approved_requests,
               SUM(CASE WHEN cr.`status` = 'issued' THEN 1 ELSE 0 END) AS issued_requests
        FROM `certificate_requests` cr
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS paid_sum
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = 'verified'
            GROUP BY ipa.`certificate_request_id`
        ) vp ON vp.`certificate_request_id` = cr.`id`
    ")->fetch() ?: [];

    $issuedCertsTotal = (int)$pdo->query("SELECT COUNT(*) FROM `certificates` WHERE `status` = 'valid'")->fetchColumn();

    $certRev = (string)($pdo->query("SELECT COALESCE(SUM(`amount`), 0) FROM `institute_payments` WHERE `status` = 'verified'")->fetchColumn() ?: '0.00');

    $outstandingFees = (string)($pdo->query("
        SELECT COALESCE(SUM(GREATEST(0, cr.`certification_fee` - COALESCE(vp.`paid_sum`, 0))), 0)
        FROM `certificate_requests` cr
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS paid_sum
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = 'verified'
            GROUP BY ipa.`certificate_request_id`
        ) vp ON vp.`certificate_request_id` = cr.`id`
        WHERE cr.`status` != 'rejected' AND cr.`fee_waived` = 0
    ")->fetchColumn() ?: '0.00');

    $instDist = $pdo->query("
        SELECT ce.`centre_name`, ce.`centre_code`, COUNT(DISTINCT sc.`student_id`) AS unique_students, COUNT(sc.`id`) AS enrollments
        FROM `centres` ce
        LEFT JOIN `student_courses` sc ON sc.`centre_id` = ce.`id`
        WHERE ce.`centre_type` = 'authorised_centre'
        GROUP BY ce.`id`, ce.`centre_name`, ce.`centre_code`
        ORDER BY enrollments DESC, ce.`id` ASC
        LIMIT 8
    ")->fetchAll() ?: [];

    $monthlyReg = $pdo->query("
        SELECT DATE_FORMAT(`created_at`, '%Y-%m') AS ym, COUNT(*) AS cnt
        FROM `student_courses`
        WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY ym
        ORDER BY ym ASC
    ")->fetchAll() ?: [];

    $monthlyCert = $pdo->query("
        SELECT DATE_FORMAT(COALESCE(`issue_date`, DATE(`created_at`)), '%Y-%m') AS ym, COUNT(*) AS cnt
        FROM `certificates`
        WHERE COALESCE(`issue_date`, DATE(`created_at`)) >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY ym
        ORDER BY ym ASC
    ")->fetchAll() ?: [];

    $monthlyPay = $pdo->query("
        SELECT DATE_FORMAT(`payment_date`, '%Y-%m') AS ym, COALESCE(SUM(`amount`), 0) AS total_amt
        FROM `institute_payments`
        WHERE `status` = 'verified' AND `payment_date` >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY ym
        ORDER BY ym ASC
    ")->fetchAll() ?: [];

    return [
        'total_institutes'         => (int)($instRow['total'] ?? 0),
        'active_institutes'        => (int)($instRow['active_count'] ?? 0),
        'suspended_institutes'     => (int)($instRow['suspended_count'] ?? 0),
        'pending_applications'     => $pendingApps,
        'unique_students'          => $uniqueStudents,
        'total_enrollments'        => (int)($scRow['total_enrollments'] ?? 0),
        'acetech_students'         => $acetechStudents,
        'partner_students'         => $partnerStudents,
        'self_reg_enrollments'     => (int)($scRow['self_reg_enrollments'] ?? 0),
        'inst_reg_enrollments'     => (int)($scRow['inst_reg_enrollments'] ?? 0),
        'acetech_enrollments'      => (int)($scRow['acetech_enrollments'] ?? 0),
        'legacy_other_enrollments' => (int)($scRow['legacy_other_enrollments'] ?? 0),
        'pending_student_inquiries'=> $pendingStuInq,
        'active_enrollments'       => (int)($scRow['active_enrollments'] ?? 0),
        'completed_enrollments'    => (int)($scRow['completed_enrollments'] ?? 0),
        'cert_requests_total'      => (int)($creqRow['total_requests'] ?? 0),
        'cert_requests_pay_pending'=> (int)($creqRow['payment_pending_requests'] ?? 0),
        'cert_requests_approved'   => (int)($creqRow['approved_requests'] ?? 0),
        'issued_certificates'      => $issuedCertsTotal,
        'verified_cert_revenue'    => number_format((float)$certRev, 2, '.', ''),
        'outstanding_cert_fees'    => number_format((float)$outstandingFees, 2, '.', ''),
        'institute_distribution'   => $instDist,
        'monthly_registrations'    => $monthlyReg,
        'monthly_certificates'     => $monthlyCert,
        'monthly_payments'         => $monthlyPay,
    ];
}
