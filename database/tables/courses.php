<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `course_categories` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(120) NOT NULL,
            `slug` VARCHAR(140) NOT NULL UNIQUE,
            `display_order` INT NOT NULL DEFAULT 0,
            `status` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_cc_status_order` (`status`, `display_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `courses` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `course_code` VARCHAR(50) NULL DEFAULT NULL,
            `title` VARCHAR(255) NOT NULL DEFAULT '',
            `name` VARCHAR(255) NOT NULL DEFAULT '',
            `category_id` INT UNSIGNED DEFAULT NULL,
            `slug` VARCHAR(220) NULL DEFAULT NULL,
            `short_description` VARCHAR(500) NOT NULL DEFAULT '',
            `description` TEXT NULL,
            `full_syllabus` TEXT NULL,
            `duration` VARCHAR(100) NOT NULL DEFAULT '',
            `eligibility` VARCHAR(255) NULL DEFAULT NULL,
            `thumb` VARCHAR(255) NOT NULL DEFAULT '',
            `thumbnail_path` VARCHAR(255) NULL DEFAULT NULL,
            `students` VARCHAR(100) NOT NULL DEFAULT '',
            `display_order` INT NOT NULL DEFAULT 0,
            `status` TINYINT(1) NOT NULL DEFAULT 1,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `start_date` DATE NULL DEFAULT NULL,
            `original_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `discount_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `show_fees` TINYINT(1) NOT NULL DEFAULT 1,
            `includes` JSON NULL,
            `roadmap` JSON NULL,
            `syllabus` VARCHAR(255) NOT NULL DEFAULT '',
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_courses_course_code` (`course_code`),
            UNIQUE KEY `uq_courses_slug` (`slug`),
            KEY `idx_courses_is_active` (`is_active`),
            KEY `idx_courses_name` (`name`),
            KEY `idx_status_order` (`status`, `display_order`),
            KEY `idx_courses_status_cat_order` (`status`, `category_id`, `display_order`),
            CONSTRAINT `fk_courses_category` FOREIGN KEY (`category_id`) REFERENCES `course_categories` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
