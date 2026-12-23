<?php
declare(strict_types=1);

/**
 * Migration 022 — Secure Opaque Certificate Verification Tokens
 *
 * Non-destructive, idempotent upgrade:
 * - Adds nullable `verification_token` VARCHAR(64) column to `certificates`
 * - Adds UNIQUE KEY `uq_certificates_verification_token` (`verification_token`)
 * - Safely generates permanent cryptographically secure random tokens
 *   (`bin2hex(random_bytes(32))`) for every existing certificate row missing one
 * - Preserves all certificate IDs, enrollment/registration numbers, issue dates,
 *   statuses, snapshots, and ACETECH-linked records untouched.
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

    if (!$hasTable('certificates')) {
        return;
    }

    $colStmt = $pdo->query("SHOW COLUMNS FROM `certificates` LIKE 'verification_token'");
    $colExists = $colStmt && (bool)$colStmt->fetch();

    if (!$colExists) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `verification_token` VARCHAR(64) NULL DEFAULT NULL AFTER `certificate_id`");
    }

    $idxStmt = $pdo->query("SHOW INDEX FROM `certificates` WHERE `Key_name` = 'uq_certificates_verification_token'");
    $idxExists = $idxStmt && (bool)$idxStmt->fetch();

    if (!$idxExists) {
        $pdo->exec("ALTER TABLE `certificates` ADD UNIQUE KEY `uq_certificates_verification_token` (`verification_token`)");
    }

    // Backfill permanent opaque tokens for all eligible existing certificates missing a valid 64-hex token
    $sel = $pdo->query("SELECT `id`, `verification_token` FROM `certificates` ORDER BY `id` ASC");
    $rows = $sel ? $sel->fetchAll(PDO::FETCH_ASSOC) : [];

    $upd = $pdo->prepare("UPDATE `certificates` SET `verification_token` = :tok WHERE `id` = :id AND (`verification_token` IS NULL OR TRIM(`verification_token`) = '' OR `verification_token` NOT REGEXP '^[a-f0-9]{64}$')");
    $chk = $pdo->prepare("SELECT `id` FROM `certificates` WHERE `verification_token` = :tok LIMIT 1");

    foreach ($rows as $row) {
        $existing = strtolower(trim((string)($row['verification_token'] ?? '')));
        if (strlen($existing) === 64 && preg_match('/^[a-f0-9]{64}$/', $existing) === 1) {
            continue;
        }
        $certDbId = (int)$row['id'];
        $assigned = false;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = bin2hex(random_bytes(32));
            $chk->execute([':tok' => $candidate]);
            if ($chk->fetchColumn()) {
                continue;
            }
            try {
                $upd->execute([':tok' => $candidate, ':id' => $certDbId]);
                $assigned = true;
                break;
            } catch (PDOException $e) {
                if ((string)$e->getCode() === '23000') {
                    continue;
                }
                throw $e;
            }
        }
        if (!$assigned) {
            throw new RuntimeException('Failed to assign unique verification token for certificate #' . $certDbId);
        }
    }
};
