<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$courses = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];
$urls    = [
    ['loc' => appFullUrl(''), 'changefreq' => 'daily', 'priority' => '1.0'],
    ['loc' => appFullUrl('courses.php'), 'changefreq' => 'daily', 'priority' => '0.9'],
    ['loc' => appFullUrl('verify-certificate.php'), 'changefreq' => 'weekly', 'priority' => '0.8'],
    ['loc' => appFullUrl('enroll.php'), 'changefreq' => 'weekly', 'priority' => '0.8'],
];

foreach ($courses as $c) {
    $cid = (int)$c['id'];
    $urls[] = ['loc' => appFullUrl('syllabus.php?id=' . $cid), 'changefreq' => 'weekly', 'priority' => '0.8'];
    $urls[] = ['loc' => appFullUrl('enroll.php?id=' . $cid), 'changefreq' => 'weekly', 'priority' => '0.7'];
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . e($u['loc']) . "</loc>\n";
    echo '    <changefreq>' . e($u['changefreq']) . "</changefreq>\n";
    echo '    <priority>' . e($u['priority']) . "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
