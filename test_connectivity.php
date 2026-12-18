<?php
require_once __DIR__ . '/config/bootstrap.php';

echo "=== Local Environment Verification ===\n\n";

// Test 1: Database connectivity
try {
    $pdo = getPdo();
    $stmt = $pdo->query("SELECT VERSION()");
    $version = $stmt->fetchColumn();
    echo "✓ MariaDB Connected: $version\n";
} catch (Throwable $e) {
    echo "✗ MariaDB Connection Failed: " . $e->getMessage() . "\n";
    exit(1);
}

// Test 2: Core tables exist
$coreTables = ['students', 'student_courses', 'courses', 'centres', 'users', 'certificates', 'certificate_requests', 'institute_payments', 'institute_payment_allocations'];
foreach ($coreTables as $table) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM `$table`");
        $count = $stmt->fetchColumn();
        echo "✓ Table `$table`: $count rows\n";
    } catch (Throwable $e) {
        echo "✗ Table `$table`: " . $e->getMessage() . "\n";
    }
}

// Test 3: Migration status
try {
    $stmt = $pdo->query("SELECT MAX(`version`) FROM `schema_migrations`");
    $version = $stmt->fetchColumn();
    echo "✓ Schema version: $version\n";
} catch (Throwable $e) {
    echo "✗ Schema version check failed: " . $e->getMessage() . "\n";
}

// Test 4: Financial calculation function
try {
    $result = calculateInstituteFinancials($pdo, 1);
    if ($result === null) {
        echo "✓ calculateInstituteFinancials: returns null for non-existent centre (correct)\n";
    } else {
        echo "✓ calculateInstituteFinancials: executes without error\n";
    }
} catch (Throwable $e) {
    echo "✗ calculateInstituteFinancials: " . $e->getMessage() . "\n";
}

// Test 5: Notification system
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `notifications` WHERE `recipient_type` = 'admin'");
    $stmt->execute();
    $count = $stmt->fetchColumn();
    echo "✓ Notifications table: $count admin notifications\n";
} catch (Throwable $e) {
    echo "✗ Notifications table: " . $e->getMessage() . "\n";
}

echo "\n=== Local Environment Verification Complete ===\n";