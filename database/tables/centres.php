<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `centres` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `centre_type` ENUM('enrollment_office', 'authorised_centre') NOT NULL DEFAULT 'authorised_centre',
            `centre_code` VARCHAR(50) NOT NULL UNIQUE,
            `centre_name` VARCHAR(200) NOT NULL,
            `contact_person` VARCHAR(150) NULL,
            `address_line` TEXT NOT NULL,
            `city` VARCHAR(100) NOT NULL,
            `state` VARCHAR(100) NOT NULL,
            `pincode` VARCHAR(20) NOT NULL,
            `phone` VARCHAR(50) NOT NULL,
            `email` VARCHAR(150) NULL,
            `google_map_url` VARCHAR(500) NULL,
            `display_order` INT NOT NULL DEFAULT 0,
            `status` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_type_status` (`centre_type`, `status`, `display_order`),
            INDEX `idx_state_city` (`state`, `city`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
