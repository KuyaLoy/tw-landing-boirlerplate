<?php
/**
 * robots.txt, generated (.htaccess rewrites /robots.txt here) so the Sitemap
 * line carries the real absolute URL on every host.
 *
 * robots.txt only counts at the domain root. When this page lives in a
 * subfolder of a client's site, add the Sitemap line below to the client's
 * own robots.txt instead.
 *
 * Staging / non-live hosts: set ROBOTS_DISALLOW=1 in .env to block crawlers.
 */
require_once __DIR__ . '/config/config.php';

header('Content-Type: text/plain; charset=UTF-8');
header('X-Robots-Tag: noindex');

if (env('ROBOTS_DISALLOW', '') === '1') {
    echo "User-agent: *\nDisallow: /\n";
    exit;
}

echo "User-agent: *\n";
echo "Disallow: " . $basePath . "thankyou\n";
echo "Disallow: " . $basePath . "partials/\n";
echo "\n";
echo "Sitemap: " . $site_url . "sitemap.xml\n";
