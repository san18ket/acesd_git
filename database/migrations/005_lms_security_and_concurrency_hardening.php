<?php
declare(strict_types=1);

/**
 * Migration 005 — Payment Idempotency Request Fingerprinting & Order Concurrency Indexes
 * Strictly additive and idempotent; preserves all existing records and historical migrations.
 */
return static function (PDO $pdo): void {
    $hasTable = static function (PDO $pdo, string $table): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
        );
        $stmt->execute([':t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasIndex = static function (PDO $pdo, string $table, string $indexName): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i'
        );
        $stmt->execute([':t' => $table, ':i' => $indexName]);
        return (int)$stmt->fetchColumn() > 0;
    };

    if ($hasTable($pdo, 'payments')) {
        if (!$hasColumn($pdo, 'payments', 'request_fingerprint')) {
            $pdo->exec('ALTER TABLE `payments` ADD COLUMN `request_fingerprint` CHAR(64) DEFAULT NULL AFTER `idempotency_key`');
        }
        if (!$hasIndex($pdo, 'payments', 'idx_pay_acct_order_idem')) {
            $pdo->exec('CREATE INDEX `idx_pay_acct_order_idem` ON `payments` (`account_id`, `order_id`, `idempotency_key`)');
        }
    }
    if ($hasTable($pdo, 'orders')) {
        if (!$hasIndex($pdo, 'orders', 'idx_ord_acc_status')) {
            $pdo->exec('CREATE INDEX `idx_ord_acc_status` ON `orders` (`account_id`, `status`)');
        }
    }
};
