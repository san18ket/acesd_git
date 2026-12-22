<?php
declare(strict_types=1);

/**
 * Migration 021 — Expand Delete Permissions Defaults (Inquiry Keys)
 *
 * Non-destructive, idempotent upgrade (zero new tables, preserves all existing values):
 * - Ensures `delete_permissions_main_admin` contains `student_inquiries: false` and
 *   `institute_inquiries: false` ONLY if missing (never overwrites already-saved permissions).
 * - Leaves `delete_permissions_institutes` completely intact (new keys default safely to false).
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

    if (!$hasTable('app_settings')) {
        return;
    }

    $pdo->prepare("INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('delete_permissions_main_admin', '{}')")->execute();
    $pdo->prepare("INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('delete_permissions_institutes', '{}')")->execute();

    $stmt = $pdo->prepare("SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = 'delete_permissions_main_admin' LIMIT 1");
    $stmt->execute();
    $raw = $stmt->fetchColumn();
    $map = (is_string($raw) && trim($raw) !== '') ? json_decode($raw, true) : [];
    if (!is_array($map)) {
        $map = [];
    }

    $defaults = [
        'student_inquiries'   => false,
        'institute_inquiries' => false,
        'students'            => false,
        'institutes'          => false,
        'courses'             => false,
        'course_categories'   => false,
        'gallery'             => false,
    ];

    $changed = false;
    foreach ($defaults as $k => $v) {
        if (!array_key_exists($k, $map)) {
            $map[$k] = $v;
            $changed = true;
        }
    }

    if ($changed) {
        $pdo->prepare("UPDATE `app_settings` SET `setting_value` = :v, `updated_at` = CURRENT_TIMESTAMP WHERE `setting_key` = 'delete_permissions_main_admin'")
            ->execute([':v' => json_encode($map, JSON_UNESCAPED_SLASHES)]);
    }
};
