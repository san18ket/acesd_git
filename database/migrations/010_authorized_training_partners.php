<?php
declare(strict_types=1);

/**
 * Migration 010 — Authorized Training Partner (ATP) & Certification Management System
 *
 * Strictly additive, idempotent, and retry-safe across:
 * - Fresh installations
 * - Current development DB upgrades (v9 -> v10)
 * - Original legacy `abcoedtech_acesd` upgrades
 */
return static function (PDO $pdo): void {
    $builder = require __DIR__ . '/../tables/partners.php';
    if (!is_callable($builder)) {
        throw new RuntimeException('Migration 010 failed: partners schema builder is not callable.');
    }
    $builder($pdo);

    $requiredTables = [
        'institute_inquiries',
        'institute_accounts',
        'institute_courses',
        'certificate_requests',
        'institute_payments',
        'institute_payment_allocations',
        'notifications',
        'admin_institute_access_grants',
        'admin_institute_sessions',
    ];
    foreach ($requiredTables as $tbl) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t"
        );
        $stmt->execute([':t' => $tbl]);
        if ((int)$stmt->fetchColumn() === 0) {
            throw new RuntimeException("Migration 010 postcondition failed: missing table `{$tbl}`.");
        }
    }

    $compat = verifyDatabaseCompatibility($pdo, false);
    if (!$compat['ok']) {
        throw new RuntimeException('Migration 010 postcondition failed: ' . implode(' ', $compat['errors']));
    }
};
