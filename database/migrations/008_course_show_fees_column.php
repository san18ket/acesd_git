<?php
declare(strict_types=1);

/**
 * Migration 008 — Add `show_fees` toggle flag to `courses`
 * Controls whether course fee pricing is displayed on public course cards.
 */
return static function (PDO $pdo): void {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
    );
    $stmt->execute([':t' => 'courses', ':c' => 'show_fees']);
    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE `courses` ADD COLUMN `show_fees` TINYINT(1) NOT NULL DEFAULT 1 AFTER `discount_price`');
    }
};
