<?php
declare(strict_types=1);

/**
 * Migration 020 — Account Management & Centralized Delete Permissions
 *
 * Minimal, additive, idempotent upgrade (zero new tables):
 * - Extends `users` with `username`, `must_change_password`, `session_version`,
 *   `last_login_at`, `password_changed_at` (backfills `username` from `email` safely).
 * - Extends `institute_accounts` with `session_version` for immediate session invalidation.
 * - Seeds safe default (all disabled) delete permission registries in existing `app_settings`
 *   using INSERT IGNORE so no existing settings or destructive permissions are overwritten.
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

    $hasColumn = static function (string $table, string $column) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM `information_schema`.`COLUMNS`
             WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = :t AND `COLUMN_NAME` = :c"
        );
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasIndex = static function (string $table, string $indexName) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM `information_schema`.`STATISTICS`
             WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = :t AND INDEX_NAME = :i"
        );
        $stmt->execute([':t' => $table, ':i' => $indexName]);
        return (int)$stmt->fetchColumn() > 0;
    };

    // 1. Extend `users` table for dedicated username, forced password change, session versioning & last login
    if ($hasTable('users')) {
        if (!$hasColumn('users', 'username')) {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `username` VARCHAR(80) NULL DEFAULT NULL AFTER `name`");
        }
        if (!$hasColumn('users', 'must_change_password')) {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `password`");
        }
        if (!$hasColumn('users', 'session_version')) {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `must_change_password`");
        }
        if (!$hasColumn('users', 'last_login_at')) {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `last_login_at` DATETIME NULL DEFAULT NULL AFTER `is_active`");
        }
        if (!$hasColumn('users', 'password_changed_at')) {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `password_changed_at` DATETIME NULL DEFAULT NULL AFTER `last_login_at`");
        }
        if (!$hasIndex('users', 'uq_users_username')) {
            $pdo->exec("ALTER TABLE `users` ADD UNIQUE KEY `uq_users_username` (`username`)");
        }

        // Safely backfill NULL/empty usernames from existing email addresses (never overwrites passwords or existing usernames)
        $rows = $pdo->query("SELECT `id`, `email`, `name` FROM `users` WHERE `username` IS NULL OR TRIM(`username`) = '' ORDER BY `id` ASC")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            $chkStmt = $pdo->prepare("SELECT `id` FROM `users` WHERE LOWER(`username`) = LOWER(:u) AND `id` != :id LIMIT 1");
            $updStmt = $pdo->prepare("UPDATE `users` SET `username` = :u WHERE `id` = :id");
            foreach ($rows as $row) {
                $uid  = (int)$row['id'];
                $base = strtolower(trim((string)($row['email'] ?? '')));
                if ($base === '' || strlen($base) > 80) {
                    $fallback = strtolower((string)preg_replace('/[^a-z0-9_.\-]+/i', '', (string)($row['name'] ?? 'admin')));
                    $base     = substr($fallback !== '' ? $fallback : 'admin', 0, 60);
                }
                $candidate = $base;
                $suffix    = 2;
                while (true) {
                    $chkStmt->execute([':u' => $candidate, ':id' => $uid]);
                    if (!$chkStmt->fetch()) {
                        break;
                    }
                    $candidate = substr($base, 0, max(1, 79 - strlen((string)$suffix))) . '-' . $suffix;
                    $suffix++;
                }
                $updStmt->execute([':u' => $candidate, ':id' => $uid]);
            }
        }
    }

    // 2. Extend `institute_accounts` with `session_version` for immediate session invalidation
    if ($hasTable('institute_accounts')) {
        if (!$hasColumn('institute_accounts', 'session_version')) {
            $pdo->exec("ALTER TABLE `institute_accounts` ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `must_change_password`");
        }
    }

    // 3. Seed safe default delete permissions (all disabled by default — never silently grants destructive access)
    if ($hasTable('app_settings')) {
        $mainDefaults = json_encode([
            'students'          => false,
            'institutes'        => false,
            'courses'           => false,
            'course_categories' => false,
            'gallery'           => false,
        ], JSON_UNESCAPED_SLASHES);

        $seed = $pdo->prepare("INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (:k, :v)");
        $seed->execute([':k' => 'delete_permissions_main_admin', ':v' => $mainDefaults ?: '{}']);
        $seed->execute([':k' => 'delete_permissions_institutes', ':v' => '{}']);
    }
};
