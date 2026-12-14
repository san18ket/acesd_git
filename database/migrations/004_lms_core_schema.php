<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $lmsBuilder = require __DIR__ . '/../tables/lms.php';
    if (is_callable($lmsBuilder)) {
        $lmsBuilder($pdo);
    }
};
