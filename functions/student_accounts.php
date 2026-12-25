<?php
declare(strict_types=1);

/**
 * Independent Student Account Management & Authentication Service (Phase 07)
 * Strictly separated from Administrator authentication sessions (`users`).
 */

function normalizeStudentEmail(string $email): string
{
    return strtolower(trim($email));
}

function generateStudentAccountCode(?string $year = null, ?PDO $pdo = null): string
{
    $pdo = $pdo ?? getPdo();
    $yr  = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
    $seq = nextAtomicSequence(
        $pdo,
        'student_acc:' . $yr,
        static function (PDO $db) use ($yr): int {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`account_code`, '-', -1) AS UNSIGNED)) FROM `student_accounts` WHERE `account_code` LIKE :prefix");
            $stmt->execute([':prefix' => "ACC-{$yr}-%"]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
    );
    return sprintf('ACC-%s-%04d', $yr, $seq);
}

function getStudentAccountById(int $accountId): ?array
{
    if ($accountId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT sa.`id`, sa.`account_code`, sa.`student_id`, sa.`full_name`, sa.`email`, sa.`mobile`,
               sa.`status`, sa.`email_verified_at`, sa.`last_login_at`, sa.`created_at`, sa.`updated_at`,
               s.`student_id` AS student_code, s.`full_name` AS linked_student_name, s.`status` AS academic_status
        FROM `student_accounts` sa
        LEFT JOIN `students` s ON s.`id` = sa.`student_id`
        WHERE sa.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $accountId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getStudentAccountByEmail(string $email): ?array
{
    $norm = normalizeStudentEmail($email);
    if ($norm === '') {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT `id`, `account_code`, `student_id`, `full_name`, `email`, `mobile`, `status`,
               `email_verified_at`, `last_login_at`, `created_at`, `updated_at`
        FROM `student_accounts`
        WHERE `email` = :email
        LIMIT 1
    ');
    $stmt->execute([':email' => $norm]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function issueStudentAccountToken(int $accountId, string $tokenType, int $ttlSeconds = 86400): string
{
    $allowed = ['email_verify', 'password_reset'];
    if ($accountId <= 0 || !in_array($tokenType, $allowed, true)) {
        throw new InvalidArgumentException('Invalid student token type.');
    }

    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $expiresAt = date('Y-m-d H:i:s', time() + max(300, $ttlSeconds));

    $pdo        = getPdo();
    $startedTxn = !$pdo->inTransaction();
    if ($startedTxn) {
        $pdo->beginTransaction();
    }
    try {
        $inv = $pdo->prepare('UPDATE `student_account_tokens` SET `used_at` = NOW() WHERE `account_id` = :aid AND `token_type` = :type AND `used_at` IS NULL');
        $inv->execute([':aid' => $accountId, ':type' => $tokenType]);

        $ins = $pdo->prepare('INSERT INTO `student_account_tokens` (`account_id`, `token_type`, `token_hash`, `expires_at`) VALUES (:aid, :type, :hash, :exp)');
        $ins->execute([
            ':aid'  => $accountId,
            ':type' => $tokenType,
            ':hash' => $tokenHash,
            ':exp'  => $expiresAt,
        ]);

        if ($startedTxn) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($startedTxn && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return $rawToken;
}

function registerStudentAccount(array $data): array
{
    $fullName = normalizeText($data['full_name'] ?? '', 255);
    $email    = normalizeStudentEmail((string)($data['email'] ?? ''));
    $mobile   = preg_replace('/[^0-9]/', '', (string)($data['mobile'] ?? ''));
    $password = (string)($data['password'] ?? '');

    $errors = [];
    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    }
    if ($email === '' || !validateEmail($email) || mb_strlen($email) > 191) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($mobile !== '' && !validatePhone($mobile)) {
        $errors['mobile'] = 'Enter a valid 10-digit mobile number.';
    }
    if (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters long.';
    }
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    if (getStudentAccountByEmail($email)) {
        return ['success' => false, 'message' => 'An account with this email address already exists.', 'errors' => ['email' => 'Email already registered.']];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $code = generateStudentAccountCode();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('
            INSERT INTO `student_accounts` (`account_code`, `full_name`, `email`, `mobile`, `password_hash`, `status`)
            VALUES (:code, :name, :email, :mobile, :hash, "pending_verification")
        ');
        $stmt->execute([
            ':code'   => $code,
            ':name'   => $fullName,
            ':email'  => $email,
            ':mobile' => $mobile,
            ':hash'   => $hash,
        ]);
        $accountId = (int)$pdo->lastInsertId();
        $pdo->commit();

        $rawToken = issueStudentAccountToken($accountId, 'email_verify', 86400);
        $mailRes  = sendSystemMail(
            $email,
            'Verify your student account — ' . APP_NAME,
            "Hello {$fullName},\n\nUse your single-use verification token within 24 hours: token={$rawToken}\n"
        );

        $res = [
            'success'      => true,
            'message'      => 'Student account created. Email verification required before activation.',
            'account_id'   => $accountId,
            'account_code' => $code,
            'mail_status'  => $mailRes,
        ];
        return $res;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('registerStudentAccount failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to create student account.'];
    }
}

function verifyStudentEmailToken(string $rawToken): array
{
    $rawToken = trim($rawToken);
    if ($rawToken === '' || !preg_match('/^[a-f0-9]{64}$/i', $rawToken)) {
        return ['success' => false, 'message' => 'Invalid or expired verification token.'];
    }
    $hash = hash('sha256', $rawToken);
    $pdo  = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT `id`, `account_id`, `expires_at`, `used_at`
            FROM `student_account_tokens`
            WHERE `token_hash` = :hash AND `token_type` = "email_verify"
            LIMIT 1 FOR UPDATE
        ');
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch();

        if (!$row || $row['used_at'] !== null || strtotime((string)$row['expires_at']) < time()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Invalid or expired verification token.'];
        }

        $pdo->prepare('UPDATE `student_account_tokens` SET `used_at` = NOW() WHERE `id` = :tid')->execute([':tid' => (int)$row['id']]);
        $pdo->prepare('UPDATE `student_accounts` SET `status` = IF(`status` = "suspended", "suspended", "active"), `email_verified_at` = COALESCE(`email_verified_at`, NOW()) WHERE `id` = :aid')
            ->execute([':aid' => (int)$row['account_id']]);
        $pdo->commit();

        return ['success' => true, 'message' => 'Email verified successfully.', 'account_id' => (int)$row['account_id']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('verifyStudentEmailToken failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Verification failed.'];
    }
}

function requestStudentPasswordReset(string $emailOrIdentifier): array
{
    $raw     = trim($emailOrIdentifier);
    $norm    = normalizeStudentEmail($raw);
    $generic = 'If an active student account matches those details, reset instructions have been issued.';
    if ($norm === '') {
        return ['success' => true, 'message' => $generic];
    }

    $attemptsKey = 'student_pwd_reset_attempts';
    if (isAuthRateLimited($attemptsKey, 'student_reset', 5, 10, 300)) {
        return ['success' => true, 'message' => $generic];
    }
    recordAuthFailure($attemptsKey, 'student_reset', 300);

    $pdo     = getPdo();
    $account = null;
    if (str_contains($norm, '@')) {
        // Guard against ambiguous shared email across multiple student accounts: never reset the wrong account
        $stmt = $pdo->prepare('SELECT `id`, `email`, `status` FROM `student_accounts` WHERE `email` = :email LIMIT 2');
        $stmt->execute([':email' => $norm]);
        $matches = $stmt->fetchAll();
        if (count($matches) === 1) {
            $account = $matches[0];
        }
    } else {
        // Unambiguous lookup by unique Account Code (ACC-...) or linked Student ID (STU-...)
        $stmt = $pdo->prepare('
            SELECT sa.`id`, sa.`email`, sa.`status`
            FROM `student_accounts` sa
            LEFT JOIN `students` s ON s.`id` = sa.`student_id`
            WHERE UPPER(sa.`account_code`) = UPPER(:id1)
               OR UPPER(COALESCE(s.`student_id`, "")) = UPPER(:id2)
            LIMIT 1
        ');
        $stmt->execute([':id1' => $raw, ':id2' => $raw]);
        $account = $stmt->fetch() ?: null;
    }

    if (!$account || ($account['status'] ?? '') === 'suspended' || empty($account['email'])) {
        return ['success' => true, 'message' => $generic];
    }

    $rawToken = issueStudentAccountToken((int)$account['id'], 'password_reset', 3600);
    $mailRes  = sendSystemMail(
        (string)$account['email'],
        'Password reset request — ' . APP_NAME,
        "A password reset was requested. Single-use token (valid 1 hour): token={$rawToken}\n"
    );

    return ['success' => true, 'message' => $generic, 'mail_status' => $mailRes];
}

function completeStudentPasswordReset(string $rawToken, string $newPassword): array
{
    $rawToken = trim($rawToken);
    if (strlen($newPassword) < 8) {
        return ['success' => false, 'message' => 'New password must be at least 8 characters long.'];
    }
    if ($rawToken === '' || !preg_match('/^[a-f0-9]{64}$/i', $rawToken)) {
        return ['success' => false, 'message' => 'Invalid or expired password reset token.'];
    }

    $hash = hash('sha256', $rawToken);
    $pdo  = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT `id`, `account_id`, `expires_at`, `used_at`
            FROM `student_account_tokens`
            WHERE `token_hash` = :hash AND `token_type` = "password_reset"
            LIMIT 1 FOR UPDATE
        ');
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch();

        if (!$row || $row['used_at'] !== null || strtotime((string)$row['expires_at']) < time()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Invalid or expired password reset token.'];
        }

        $pwHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE `student_account_tokens` SET `used_at` = NOW() WHERE `id` = :tid')->execute([':tid' => (int)$row['id']]);
        $pdo->prepare('UPDATE `student_accounts` SET `password_hash` = :pw WHERE `id` = :aid')->execute([
            ':pw'  => $pwHash,
            ':aid' => (int)$row['account_id'],
        ]);
        $pdo->commit();

        return ['success' => true, 'message' => 'Password updated successfully.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('completeStudentPasswordReset failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }
}

function attemptStudentLogin(string $identifier, string $password): array
{
    $raw  = trim($identifier);
    $norm = normalizeStudentEmail($raw);
    if ($norm === '' || $password === '') {
        return ['success' => false, 'message' => 'Invalid sign-in credentials.'];
    }

    $attemptsKey = 'student_login_attempts';
    $retryAfter  = 0;
    if (isAuthRateLimited($attemptsKey, 'student_login', 5, 12, 300, $retryAfter)) {
        return ['success' => false, 'limited' => true, 'retry_after' => $retryAfter, 'message' => 'Too many sign-in attempts. Please try again shortly.'];
    }
    $acctRl = consumeRateLimit('student_login_acct', 1000, 300, $norm, 8, false);
    if (!empty($acctRl['limited'])) {
        return ['success' => false, 'limited' => true, 'retry_after' => (int)$acctRl['retry_after'], 'message' => 'Too many sign-in attempts. Please try again shortly.'];
    }

    $pdo = getPdo();
    if (str_contains($norm, '@')) {
        // Guard against ambiguous shared email login: require unique Account Code / Student ID if >1 match
        $stmt = $pdo->prepare('SELECT `id`, `account_code`, `student_id`, `full_name`, `email`, `password_hash`, `status` FROM `student_accounts` WHERE `email` = :email LIMIT 2');
        $stmt->execute([':email' => $norm]);
        $matches = $stmt->fetchAll();
        if (count($matches) > 1) {
            return ['success' => false, 'message' => 'Multiple student accounts share this email address. Please sign in using your unique Account Code or Student ID.'];
        }
        $row = $matches[0] ?? false;
    } else {
        // Unambiguous lookup using unique Account Code (ACC-...) or linked Student ID (STU-...)
        $stmt = $pdo->prepare('
            SELECT sa.`id`, sa.`account_code`, sa.`student_id`, sa.`full_name`, sa.`email`, sa.`password_hash`, sa.`status`
            FROM `student_accounts` sa
            LEFT JOIN `students` s ON s.`id` = sa.`student_id`
            WHERE UPPER(sa.`account_code`) = UPPER(:id1)
               OR UPPER(COALESCE(s.`student_id`, "")) = UPPER(:id2)
            LIMIT 1
        ');
        $stmt->execute([':id1' => $raw, ':id2' => $raw]);
        $row = $stmt->fetch();
    }

    if (!$row || !password_verify($password, (string)$row['password_hash'])) {
        recordAuthFailure($attemptsKey, 'student_login', 300);
        consumeRateLimit('student_login_acct', 1000, 300, $norm, 8, true);
        return ['success' => false, 'message' => 'Invalid sign-in credentials.'];
    }

    if ($row['status'] === 'pending_verification') {
        return ['success' => false, 'message' => 'Please verify your email address before signing in.'];
    }
    if ($row['status'] !== 'active') {
        return ['success' => false, 'message' => 'Your student account is currently suspended. Contact administration.'];
    }

    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    // Strictly separated student session keys (NEVER touches admin_id / admin_role)
    $_SESSION['student_account_id']    = (int)$row['id'];
    $_SESSION['student_account_code']  = (string)$row['account_code'];
    $_SESSION['student_account_email'] = (string)$row['email'];
    $_SESSION['student_last_activity'] = time();

    if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE `student_accounts` SET `password_hash` = :pw, `last_login_at` = NOW() WHERE `id` = :id')
            ->execute([':pw' => password_hash($password, PASSWORD_DEFAULT), ':id' => (int)$row['id']]);
    } else {
        $pdo->prepare('UPDATE `student_accounts` SET `last_login_at` = NOW() WHERE `id` = :id')->execute([':id' => (int)$row['id']]);
    }
    resetAuthFailures($attemptsKey, 'student_login');
    rotateCsrfToken();

    return ['success' => true, 'account_id' => (int)$row['id'], 'account_code' => (string)$row['account_code']];
}

function logoutStudent(): void
{
    unset(
        $_SESSION['student_account_id'],
        $_SESSION['student_account_code'],
        $_SESSION['student_account_email'],
        $_SESSION['student_last_activity']
    );
    if (empty($_SESSION['admin_id']) && PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
}

function getCurrentStudentAccount(): ?array
{
    $aid = (int)($_SESSION['student_account_id'] ?? 0);
    if ($aid <= 0) {
        return null;
    }
    $idleLimit = defined('SESSION_IDLE_TIMEOUT') ? (int)SESSION_IDLE_TIMEOUT : 3600;
    if (!empty($_SESSION['student_last_activity']) && (time() - (int)$_SESSION['student_last_activity']) > $idleLimit) {
        logoutStudent();
        return null;
    }
    $acc = getStudentAccountById($aid);
    if (!$acc || $acc['status'] !== 'active') {
        logoutStudent();
        return null;
    }
    $_SESSION['student_last_activity'] = time();
    return $acc;
}

function updateStudentAccountProfile(int $accountId, array $data): array
{
    $fullName = normalizeText($data['full_name'] ?? '', 255);
    $mobile   = preg_replace('/[^0-9]/', '', (string)($data['mobile'] ?? ''));
    if ($fullName === '') {
        return ['success' => false, 'message' => 'Full name is required.'];
    }
    if ($mobile !== '' && !validatePhone($mobile)) {
        return ['success' => false, 'message' => 'Invalid 10-digit mobile number.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('UPDATE `student_accounts` SET `full_name` = :name, `mobile` = :mobile WHERE `id` = :id');
    $ok   = $stmt->execute([':name' => $fullName, ':mobile' => $mobile, ':id' => $accountId]);
    return $ok ? ['success' => true, 'message' => 'Profile updated.'] : ['success' => false, 'message' => 'Update failed.'];
}

function changeStudentPassword(int $accountId, string $currentPassword, string $newPassword): array
{
    if (strlen($newPassword) < 8) {
        return ['success' => false, 'message' => 'New password must be at least 8 characters.'];
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `password_hash` FROM `student_accounts` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $accountId]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($currentPassword, (string)$row['password_hash'])) {
        return ['success' => false, 'message' => 'Current password is incorrect.'];
    }
    $upd = $pdo->prepare('UPDATE `student_accounts` SET `password_hash` = :pw WHERE `id` = :id');
    $ok  = $upd->execute([':pw' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $accountId]);
    return $ok ? ['success' => true, 'message' => 'Password changed successfully.'] : ['success' => false, 'message' => 'Unable to change password.'];
}

/**
 * Verified Ownership Self-Linking:
 * Student account MUST be active & email-verified, AND target `students.email` must match identically.
 */
function linkStudentAccountByVerifiedMatch(int $accountId, string $studentCode): array
{
    $account = getStudentAccountById($accountId);
    if (!$account || $account['status'] !== 'active' || empty($account['email_verified_at'])) {
        return ['success' => false, 'message' => 'Account email verification must be completed first.'];
    }
    if (!empty($account['student_id'])) {
        return ['success' => false, 'message' => 'This account is already linked to a student record.'];
    }

    $student = getStudentByStudentCode(trim($studentCode));
    if (!$student) {
        return ['success' => false, 'message' => 'Verification details could not be matched.'];
    }

    $accEmail = normalizeStudentEmail((string)$account['email']);
    $stuEmail = normalizeStudentEmail((string)($student['email'] ?? ''));
    if ($stuEmail === '' || !hash_equals($accEmail, $stuEmail)) {
        return ['success' => false, 'message' => 'Student record email does not match your verified account email.'];
    }

    $pdo = getPdo();
    $chk = $pdo->prepare('SELECT `id` FROM `student_accounts` WHERE `student_id` = :sid LIMIT 1');
    $chk->execute([':sid' => (int)$student['id']]);
    if ($chk->fetch()) {
        return ['success' => false, 'message' => 'That student record is already linked to another account.'];
    }

    $upd = $pdo->prepare('UPDATE `student_accounts` SET `student_id` = :sid WHERE `id` = :aid');
    $ok  = $upd->execute([':sid' => (int)$student['id'], ':aid' => $accountId]);
    return $ok ? ['success' => true, 'message' => 'Student record linked via verified email ownership.'] : ['success' => false, 'message' => 'Linking failed.'];
}

/**
 * Authorized Admin-Assisted Linking (1:1 uniqueness preserved)
 */
function adminLinkStudentAccount(int $accountId, ?int $studentDbId, int $adminId): array
{
    $account = getStudentAccountById($accountId);
    if (!$account) {
        return ['success' => false, 'message' => 'Student account not found.'];
    }

    $pdo = getPdo();
    if ($studentDbId === null || $studentDbId <= 0) {
        $pdo->prepare('UPDATE `student_accounts` SET `student_id` = NULL WHERE `id` = :aid')->execute([':aid' => $accountId]);
        logAdminActivity('student_account_unlinked', 'student_account', $accountId, "Unlinked academic record from {$account['account_code']}.", $adminId);
        return ['success' => true, 'message' => 'Student record unlinked.'];
    }

    $student = getStudentById($studentDbId);
    if (!$student) {
        return ['success' => false, 'message' => 'Selected student profile does not exist.'];
    }

    $chk = $pdo->prepare('SELECT `id` FROM `student_accounts` WHERE `student_id` = :sid AND `id` != :aid LIMIT 1');
    $chk->execute([':sid' => $studentDbId, ':aid' => $accountId]);
    if ($chk->fetch()) {
        return ['success' => false, 'message' => 'Selected student is already linked to another student account.'];
    }

    $pdo->prepare('UPDATE `student_accounts` SET `student_id` = :sid WHERE `id` = :aid')->execute([
        ':sid' => $studentDbId,
        ':aid' => $accountId,
    ]);
    logAdminActivity('student_account_linked', 'student_account', $accountId, "Linked account {$account['account_code']} to student {$student['student_id']}.", $adminId);
    return ['success' => true, 'message' => 'Student profile linked successfully.'];
}

function listStudentAccounts(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['status']) && in_array($filters['status'], ['pending_verification', 'active', 'suspended'], true)) {
        $where[] = 'sa.`status` = :status';
        $params[':status'] = $filters['status'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(sa.`account_code` LIKE :s1 OR sa.`full_name` LIKE :s2 OR sa.`email` LIKE :s3 OR sa.`mobile` LIKE :s4 OR s.`student_id` LIKE :s5)';
        for ($i = 1; $i <= 5; $i++) {
            $params[":s{$i}"] = $s;
        }
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `student_accounts` sa LEFT JOIN `students` s ON s.`id` = sa.`student_id` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT sa.`id`, sa.`account_code`, sa.`student_id`, sa.`full_name`, sa.`email`, sa.`mobile`,
                   sa.`status`, sa.`email_verified_at`, sa.`last_login_at`, sa.`created_at`,
                   s.`student_id` AS student_code, s.`full_name` AS linked_student_name
            FROM `student_accounts` sa
            LEFT JOIN `students` s ON s.`id` = sa.`student_id`
            WHERE {$whereSql}
            ORDER BY sa.`id` DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function setStudentAccountStatus(int $accountId, string $newStatus, int $adminId): array
{
    $allowed = ['pending_verification', 'active', 'suspended'];
    if (!in_array($newStatus, $allowed, true)) {
        return ['success' => false, 'message' => 'Invalid account status.'];
    }
    $account = getStudentAccountById($accountId);
    if (!$account) {
        return ['success' => false, 'message' => 'Account not found.'];
    }

    $pdo = getPdo();
    $verifiedSql = $newStatus === 'active' ? ', `email_verified_at` = COALESCE(`email_verified_at`, NOW())' : '';
    $stmt = $pdo->prepare("UPDATE `student_accounts` SET `status` = :st{$verifiedSql} WHERE `id` = :id");
    $ok   = $stmt->execute([':st' => $newStatus, ':id' => $accountId]);
    if ($ok) {
        logAdminActivity('student_account_status', 'student_account', $accountId, "Account {$account['account_code']} status changed to {$newStatus}.", $adminId);
        return ['success' => true, 'message' => 'Student account status updated to ' . $newStatus . '.'];
    }
    return ['success' => false, 'message' => 'Unable to update status.'];
}

function adminInitiateStudentRecovery(int $accountId, int $adminId): array
{
    $account = getStudentAccountById($accountId);
    if (!$account) {
        return ['success' => false, 'message' => 'Account not found.'];
    }
    if ($account['status'] === 'suspended') {
        return ['success' => false, 'message' => 'Cannot issue recovery for a suspended account.'];
    }

    $rawToken = issueStudentAccountToken($accountId, 'password_reset', 3600);
    $mailRes  = sendSystemMail(
        (string)$account['email'],
        'Administrator-assisted password recovery — ' . APP_NAME,
        "A password reset was initiated by administration. Single-use token (valid 1 hour): token={$rawToken}\n"
    );
    logAdminActivity('student_account_recovery', 'student_account', $accountId, "Initiated password recovery for {$account['account_code']}.", $adminId);

    return [
        'success'     => true,
        'message'     => 'Single-use password reset token generated and queued per configured mail driver.',
        'mail_status' => $mailRes,
    ];
}
