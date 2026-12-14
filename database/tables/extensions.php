<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `reference_sequences` (
            `sequence_key` VARCHAR(64) NOT NULL PRIMARY KEY,
            `current_value` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(191) NOT NULL UNIQUE,
            `status` ENUM('subscribed','unsubscribed') NOT NULL DEFAULT 'subscribed',
            `unsubscribe_token` CHAR(64) NOT NULL UNIQUE,
            `consent_given` TINYINT(1) NOT NULL DEFAULT 1,
            `consent_text` VARCHAR(255) NOT NULL DEFAULT '',
            `consent_source` VARCHAR(80) NOT NULL DEFAULT 'footer_form',
            `ip_hash` CHAR(64) NOT NULL DEFAULT '',
            `subscribed_at` DATETIME DEFAULT NULL,
            `unsubscribed_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_ns_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
