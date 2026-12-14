<?php
declare(strict_types=1);

/**
 * Migration 003: Remove SQL column comments from `courses.status` and `centres.status`
 * so phpMyAdmin displays only clean column headings while keeping exact column type,
 * nullability, default value (`TINYINT(1) NOT NULL DEFAULT 1`), data, and indexes intact.
 */
return static function (PDO $pdo): void {
    $commentStmt = $pdo->prepare("
        SELECT `COLUMN_COMMENT`
        FROM `information_schema`.`COLUMNS`
        WHERE `TABLE_SCHEMA` = DATABASE()
          AND `TABLE_NAME` = :tbl
          AND `COLUMN_NAME` = 'status'
        LIMIT 1
    ");

    foreach (['courses', 'centres'] as $table) {
        $commentStmt->execute([':tbl' => $table]);
        $colComment = $commentStmt->fetchColumn();
        if ($colComment !== false && (string)$colComment !== '') {
            $pdo->exec("ALTER TABLE `{$table}` MODIFY COLUMN `status` TINYINT(1) NOT NULL DEFAULT 1");
        }
    }
};
