<?php
/**
 * sitemap.xml, generated (.htaccess rewrites /sitemap.xml here). Lists the
 * pages in $sitemap_pages (config/config.php); lastmod is the newest change to
 * the page's PHP files. The thank-you page is never listed.
 */
require_once __DIR__ . '/config/config.php';

header('Content-Type: application/xml; charset=UTF-8');
header('X-Robots-Tag: noindex');

/** Newest mtime among the files that build a page. */
function sitemap_lastmod(string $page): string
{
    global $projectDir;
    $entry = $page === '' ? 'index.php' : trim($page, '/') . '.php';
    $files = [$projectDir . '/' . $entry, $projectDir . '/partials/main.php', $projectDir . '/data/global-content.php'];
    $t = 0;
    foreach ($files as $f) {
        if (is_file($f)) {
            $t = max($t, (int) filemtime($f));
        }
    }
    return date('Y-m-d', $t ?: time());
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($sitemap_pages as $page) {
    $page = trim((string) $page, '/');
    if ($page === 'thankyou') {
        continue;
    }
    $loc = htmlspecialchars($site_url . $page, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    echo "  <url>\n    <loc>{$loc}</loc>\n    <lastmod>" . sitemap_lastmod($page) . "</lastmod>\n  </url>\n";
}
echo "</urlset>\n";
