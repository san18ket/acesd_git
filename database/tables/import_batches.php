<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $usersIdType = 'INT';
    $uColStmt = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'id'");
    if ($uColStmt && ($uCol = $uColStmt->fetch())) {
        if (stripos((string)$uCol['Type'], 'unsigned') !== false) {
            $usersIdType = 'INT UNSIGNED';
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `import_batches` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `batch_id` VARCHAR(100) NOT NULL,
            `source_system` VARCHAR(50) NOT NULL DEFAULT 'ACETECH',
            `status` ENUM('pending','in_progress','completed','failed') NOT NULL DEFAULT 'pending',
            `total_records` INT NOT NULL DEFAULT 0,
            `imported_records` INT NOT NULL DEFAULT 0,
            `failed_records` INT NOT NULL DEFAULT 0,
            `log_summary` TEXT NULL,
            `created_by` {$usersIdType} DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_import_batch_id` (`batch_id`),
            KEY `idx_import_batches_status` (`status`),
            KEY `idx_import_batches_source` (`source_system`),
            KEY `fk_import_batches_creator` (`created_by`),
            CONSTRAINT `fk_import_batches_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
