<?php
$file = 'E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/functions/reports.php';
$content = file_get_contents($file);

// Find the progress case and remove it up to "case 'courses':"
$start = strpos($content, "        case 'progress':");
$end = strpos($content, "        case 'courses':", $start);

if ($start !== false && $end !== false) {
    // Find the break before courses
    $breakPos = strrpos(substr($content, 0, $end), "            break;\n\n");
    if ($breakPos !== false) {
        $newContent = substr($content, 0, $breakPos + 14) . substr($content, $end);
        file_put_contents($file, $newContent);
        echo "Removed progress case\n";
    } else {
        echo "Could not find break\n";
    }
} else {
    echo "Markers not found: start=$start, end=$end\n";
}