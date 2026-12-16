<?php
$file = 'E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/functions/reports.php';
$content = file_get_contents($file);

$start = strpos($content, "        case 'orders':");
$end = strpos($content, "        case 'courses':", $start);

if ($start !== false && $end !== false) {
    $beforeCourses = substr($content, 0, $end);
    $lastBreak = strrpos($beforeCourses, "            break;\n\n");
    if ($lastBreak !== false) {
        $newContent = substr($content, 0, $lastBreak + 14) . substr($content, $end);
        file_put_contents($file, $newContent);
        echo "Removed orders, payments, progress cases\n";
    } else {
        echo "Could not find break\n";
    }
} else {
    echo "Markers not found\n";
}