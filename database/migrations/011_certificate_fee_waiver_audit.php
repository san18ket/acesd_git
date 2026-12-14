<?php
declare(strict_types=1);

/**
 * Migration 011 — Certificate Request Fee Waiver Audit Columns
 *
 * Adds explicit `waived_amount`, `fee_waived_by`, and `fee_waived_at` columns
 * to `certificate_requests` so partial-payment + fee-waiver balances are
 * preserved accurately without touching verified payment revenue.
 */
return static function (PDO $pdo): void {
    $hasCol = static function (string $table, string $column) use ($pdo): bool {
        $stmt = $pdo->prepare('
            SELECT COUNT(*) FROM `information_schema`.`COLUMNS`
            WHERE `TABLE_SCHEMA` = DATABASE()
              AND `TABLE_NAME` = :t
              AND `COLUMN_NAME` = :c
        ');
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };
    $hasConstraint = static function (string $table, string $name) use ($pdo): bool {
        $stmt = $pdo->prepare('
            SELECT COUNT(*) FROM `information_schema`.`TABLE_CONSTRAINTS`
            WHERE `TABLE_SCHEMA` = DATABASE()
              AND `TABLE_NAME` = :t
              AND `CONSTRAINT_NAME` = :c
        ');
        $stmt->execute([':t' => $table, ':c' => $name]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $usersIdCol = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'id'")->fetch();
    $usersIdType = (isset($usersIdCol['Type']) && stripos((string)$usersIdCol['Type'], 'unsigned') !== false)
        ? 'INT UNSIGNED'
        : 'INT';

    if (!$hasCol('certificate_requests', 'waived_amount')) {
        $pdo->exec('ALTER TABLE `certificate_requests` ADD COLUMN `waived_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `fee_waived`');
    }
    if (!$hasCol('certificate_requests', 'fee_waived_by')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `fee_waived_by` {$usersIdType} NULL DEFAULT NULL AFTER `fee_waiver_reason`");
    }
    if (!$hasCol('certificate_requests', 'fee_waived_at')) {
        $pdo->exec('ALTER TABLE `certificate_requests` ADD COLUMN `fee_waived_at` DATETIME NULL DEFAULT NULL AFTER `fee_waived_by`');
    }

    if (!$hasConstraint('certificate_requests', 'fk_creq_waived_by')) {
        $pdo->exec('ALTER TABLE `certificate_requests` ADD CONSTRAINT `fk_creq_waived_by` FOREIGN KEY (`fee_waived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL');
    }

    // Backfill historical waived_amount accurately where fee_waived = 1
    $pdo->exec("
        UPDATE `certificate_requests` cr
        LEFT JOIN (
            SELECT ipa.`certificate_request_id`, COALESCE(SUM(ipa.`allocated_amount`), 0.00) AS verified_paid
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = 'verified'
            GROUP BY ipa.`certificate_request_id`
        ) vp ON vp.`certificate_request_id` = cr.`id`
        SET cr.`waived_amount` = GREATEST(0.00, cr.`certification_fee` - COALESCE(vp.`verified_paid`, 0.00)),
            cr.`fee_waived_at` = COALESCE(cr.`fee_waived_at`, cr.`updated_at`),
            cr.`payment_status` = 'fee_waived'
        WHERE cr.`fee_waived` = 1
          AND cr.`waived_amount` = 0.00
    ");
};
