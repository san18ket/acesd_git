<?php
declare(strict_types=1);

/**
 * Database-Aware Upload Deduplication Utility (CLI Only)
 *
 * Usage:
 *   php database/deduplicate_uploads.php           (Dry-run report only)
 *   php database/deduplicate_uploads.php --apply   (Updates DB refs in transaction & removes verified duplicates)
 *
 * Never deletes any file unless database references are updated and verified.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

$apply = in_array('--apply', $argv ?? [], true);
$pdo   = getPdo();

$categories = [
    ['table' => 'company_details',   'col' => 'logo',           'dir' => uploadDiskDir('company'),            'prefix' => ''],
    ['table' => 'hero_section',      'col' => 'image',          'dir' => uploadDiskDir('hero'),               'prefix' => ''],
    ['table' => 'gallery',           'col' => 'image',          'dir' => uploadDiskDir('gallery'),            'prefix' => ''],
    ['table' => 'courses',           'col' => 'thumbnail_path', 'dir' => uploadDiskDir('courses_thumbnails'), 'prefix' => 'uploads/courses/thumbnails/'],
    ['table' => 'courses',           'col' => 'syllabus',       'dir' => uploadDiskDir('courses_syllabus'),   'prefix' => ''],
    ['table' => 'students',          'col' => 'profile_photo',  'dir' => uploadDiskDir('students'),           'prefix' => ''],
    ['table' => 'student_inquiries', 'col' => 'profile_photo',  'dir' => uploadDiskDir('students'),           'prefix' => ''],
];

// Group files across uploads/ by directory + sha256
$dirSet = [];
foreach ($categories as $cat) {
    $dirSet[$cat['dir']] = true;
}

$totalSavings = 0;
$filesRemoved = 0;
$rowsUpdated  = 0;

foreach (array_keys($dirSet) as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    $byHash = [];
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..' || $entry === '.htaccess') {
            continue;
        }
        $full = $dir . DIRECTORY_SEPARATOR . $entry;
        if (!is_file($full)) {
            continue;
        }
        $hash = hash_file('sha256', $full);
        if ($hash !== false) {
            $byHash[$hash][] = $entry;
        }
    }

    foreach ($byHash as $hash => $files) {
        if (count($files) <= 1) {
            continue;
        }
        sort($files);
        $canonical = $files[0];
        $dups      = array_slice($files, 1);

        foreach ($dups as $dup) {
            $dupPath = $dir . DIRECTORY_SEPARATOR . $dup;
            $sz      = (int)filesize($dupPath);
            $totalSavings += $sz;

            echo sprintf("[%s] Duplicate: %s -> canonical: %s (%.2f KB)\n", basename($dir), $dup, $canonical, $sz / 1024);

            if ($apply) {
                $pdo->beginTransaction();
                try {
                    foreach ($categories as $cat) {
                        if ($cat['dir'] !== $dir) {
                            continue;
                        }
                        $newVal = $cat['prefix'] . $canonical;
                        $oldRel = $cat['prefix'] . $dup;
                        $stmt = $pdo->prepare("UPDATE `{$cat['table']}` SET `{$cat['col']}` = :new_val WHERE `{$cat['col']}` = :old_base OR `{$cat['col']}` = :old_rel");
                        $stmt->execute([
                            ':new_val'  => $newVal,
                            ':old_base' => $dup,
                            ':old_rel'  => $oldRel,
                        ]);
                        $rowsUpdated += $stmt->rowCount();
                    }
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    fwrite(STDERR, "Failed updating DB for {$dup}: " . $e->getMessage() . "\n");
                    continue;
                }

                if (is_file($dir . DIRECTORY_SEPARATOR . $canonical) && @unlink($dupPath)) {
                    $filesRemoved++;
                }
            }
        }
    }
}

echo "\nSummary (" . ($apply ? 'APPLIED' : 'DRY-RUN') . "):\n";
echo sprintf("  Potential/Reclaimed Savings: %.2f MB\n", $totalSavings / 1024 / 1024);
if ($apply) {
    echo "  Database rows updated: {$rowsUpdated}\n";
    echo "  Duplicate files removed: {$filesRemoved}\n";
} else {
    echo "  Re-run with --apply once verified against your live database.\n";
}
