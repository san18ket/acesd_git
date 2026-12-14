<?php
declare(strict_types=1);

/**
 * Newsletter Subscription, Consent, Unsubscribe & Admin Management (PDO)
 */

function normalizeNewsletterEmail(string $email): string
{
    return strtolower(trim($email));
}

function subscribeToNewsletter(string $emailRaw, bool $consent = false, string $source = 'footer_form'): array
{
    $email = normalizeNewsletterEmail($emailRaw);
    if ($email === '' || !validateEmail($email) || mb_strlen($email) > 191) {
        return ['success' => false, 'code' => 422, 'message' => 'Please enter a valid email address.'];
    }
    if (!$consent) {
        return ['success' => false, 'code' => 422, 'message' => 'Please confirm consent to receive ACESD course & batch updates.'];
    }

    $pdo    = getPdo();
    $ip     = function_exists('resolveClientIp') ? resolveClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $ipHash = hash_hmac('sha256', $ip, defined('APP_KEY') && APP_KEY !== '' ? APP_KEY : 'acesd-nl');
    $consentText = 'Agreed to receive ACESD batch schedules & exam updates.';
    $sourceSafe  = normalizeText($source, 80) ?: 'footer_form';

    $pdo->beginTransaction();
    try {
        $sel = $pdo->prepare('SELECT `id`, `status`, `unsubscribe_token` FROM `newsletter_subscribers` WHERE `email` = :email LIMIT 1 FOR UPDATE');
        $sel->execute([':email' => $email]);
        $existing = $sel->fetch();

        if ($existing) {
            if ($existing['status'] === 'subscribed') {
                $pdo->commit();
                return [
                    'success'   => true,
                    'duplicate' => true,
                    'code'      => 200,
                    'message'   => 'This email address is already subscribed to ACESD batch updates.',
                ];
            }

            $newToken = bin2hex(random_bytes(32));
            $upd      = $pdo->prepare('
                UPDATE `newsletter_subscribers`
                SET `status` = "subscribed",
                    `unsubscribe_token` = :tok,
                    `consent_given` = 1,
                    `consent_text` = :ctext,
                    `consent_source` = :csrc,
                    `ip_hash` = :iph,
                    `subscribed_at` = NOW(),
                    `unsubscribed_at` = NULL
                WHERE `id` = :id
            ');
            $upd->execute([
                ':tok'   => $newToken,
                ':ctext' => $consentText,
                ':csrc'  => $sourceSafe,
                ':iph'   => $ipHash,
                ':id'    => (int)$existing['id'],
            ]);
            $pdo->commit();

            return [
                'success' => true,
                'code'    => 200,
                'message' => 'Subscription reactivated. You will receive official ACESD batch and exam updates.',
            ];
        }

        $unsubToken = bin2hex(random_bytes(32));
        $ins        = $pdo->prepare('
            INSERT INTO `newsletter_subscribers`
            (`email`, `status`, `unsubscribe_token`, `consent_given`, `consent_text`, `consent_source`, `ip_hash`, `subscribed_at`)
            VALUES
            (:email, "subscribed", :tok, 1, :ctext, :csrc, :iph, NOW())
        ');
        $ins->execute([
            ':email' => $email,
            ':tok'   => $unsubToken,
            ':ctext' => $consentText,
            ':csrc'  => $sourceSafe,
            ':iph'   => $ipHash,
        ]);
        $subId = (int)$pdo->lastInsertId();
        $pdo->commit();

        if (function_exists('sendSystemMail') && defined('MAIL_DRIVER') && MAIL_DRIVER !== 'disabled') {
            $unsubUrl = appFullUrl('unsubscribe.php?token=' . urlencode($unsubToken));
            $body     = "Thank you for subscribing to " . APP_NAME . " batch and exam updates.\n\n"
                      . "To unsubscribe at any time, visit:\n{$unsubUrl}\n";
            try {
                sendSystemMail($email, 'Subscribed to ' . APP_NAME . ' Updates', $body);
            } catch (Throwable $mailEx) {
                logAppError('Newsletter welcome email failed: ' . $mailEx->getMessage(), 'warning');
            }
        }

        return [
            'success'       => true,
            'code'          => 201,
            'subscriber_id' => $subId,
            'message'       => 'Subscribed! You will receive upcoming ACESD batch and exam updates.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('subscribeToNewsletter failed: ' . $e->getMessage());
        return ['success' => false, 'code' => 500, 'message' => 'Unable to save subscription right now. Please try again.'];
    }
}

function unsubscribeNewsletterByToken(string $token): array
{
    $token = trim($token);
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
        return ['success' => false, 'message' => 'Invalid unsubscribe link.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id`, `email`, `status` FROM `newsletter_subscribers` WHERE `unsubscribe_token` = :tok LIMIT 1');
    $stmt->execute([':tok' => $token]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['success' => false, 'message' => 'Subscriber record not found or token expired.'];
    }

    if ($row['status'] !== 'unsubscribed') {
        $pdo->prepare('UPDATE `newsletter_subscribers` SET `status` = "unsubscribed", `unsubscribed_at` = NOW() WHERE `id` = :id')
            ->execute([':id' => (int)$row['id']]);
    }

    return [
        'success' => true,
        'email'   => (string)$row['email'],
        'message' => 'You have been unsubscribed cleanly from ACESD email updates.',
    ];
}

function listNewsletterSubscribers(array $filters = [], int $page = 1, int $limit = 25): array
{
    $pdo     = getPdo();
    $page    = max(1, $page);
    $limit   = max(1, min(200, $limit));
    $offset  = ($page - 1) * $limit;
    $where   = ['1 = 1'];
    $params  = [];

    $status = trim((string)($filters['status'] ?? 'all'));
    if (in_array($status, ['subscribed', 'unsubscribed'], true)) {
        $where[]           = '`status` = :st';
        $params[':st']     = $status;
    }

    $search = trim((string)($filters['search'] ?? ''));
    if ($search !== '') {
        $where[]            = '`email` LIKE :q';
        $params[':q']       = '%' . $search . '%';
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `newsletter_subscribers` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT `id`, `email`, `status`, `consent_given`, `consent_source`, `subscribed_at`, `unsubscribed_at`, `created_at` FROM `newsletter_subscribers` WHERE {$whereSql} ORDER BY `id` DESC LIMIT :limit OFFSET :offset");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'rows'  => $stmt->fetchAll(),
        'total' => $total,
        'page'  => $page,
        'limit' => $limit,
    ];
}

function toggleNewsletterSubscriberStatus(int $subscriberId, string $newStatus): bool
{
    if ($subscriberId <= 0 || !in_array($newStatus, ['subscribed', 'unsubscribed'], true)) {
        return false;
    }
    $pdo = getPdo();
    if ($newStatus === 'unsubscribed') {
        $stmt = $pdo->prepare('UPDATE `newsletter_subscribers` SET `status` = "unsubscribed", `unsubscribed_at` = NOW() WHERE `id` = :id');
    } else {
        $stmt = $pdo->prepare('UPDATE `newsletter_subscribers` SET `status` = "subscribed", `subscribed_at` = COALESCE(`subscribed_at`, NOW()), `unsubscribed_at` = NULL WHERE `id` = :id');
    }
    return $stmt->execute([':id' => $subscriberId]);
}
