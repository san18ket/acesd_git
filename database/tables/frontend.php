<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `company_details` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(255) NOT NULL DEFAULT '',
            `mobile` VARCHAR(50) NOT NULL DEFAULT '',
            `email` VARCHAR(255) NOT NULL DEFAULT '',
            `website` TEXT NOT NULL,
            `address` TEXT NULL,
            `logo` VARCHAR(255) NOT NULL DEFAULT '',
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `hero_section` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `heading` VARCHAR(255) NOT NULL DEFAULT '',
            `subheading` VARCHAR(255) NOT NULL DEFAULT '',
            `description` TEXT NULL,
            `btn_text` VARCHAR(100) NOT NULL DEFAULT '',
            `btn_link` VARCHAR(255) NOT NULL DEFAULT '',
            `image` VARCHAR(255) NOT NULL DEFAULT '',
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `about` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `title` VARCHAR(255) NOT NULL DEFAULT '',
            `title2` VARCHAR(255) NOT NULL DEFAULT '',
            `description` TEXT NULL,
            `features` JSON NULL,
            `stats` JSON NULL,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `section_badge` VARCHAR(255) DEFAULT NULL,
            `section_title` VARCHAR(255) DEFAULT NULL,
            `section_subtitle` TEXT NULL,
            `partners_title` VARCHAR(255) DEFAULT NULL,
            `partners` LONGTEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `gallery` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `caption` VARCHAR(255) NOT NULL DEFAULT '',
            `image` VARCHAR(255) NOT NULL DEFAULT '',
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
