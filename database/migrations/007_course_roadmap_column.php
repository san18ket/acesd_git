<?php
declare(strict_types=1);

/**
 * Migration 007 — Add structured `roadmap` JSON column to `courses`
 * Stores step-by-step course learning roadmap phases rendered on syllabus.php.
 */
return static function (PDO $pdo): void {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
    );
    $stmt->execute([':t' => 'courses', ':c' => 'roadmap']);
    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE `courses` ADD COLUMN `roadmap` JSON NULL AFTER `includes`');
    }
};
