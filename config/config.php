<?php
// ----------------------------------------------
// Direct-access guard. Every include checks LP_APP (defined here); this file is
// the one that defines it, so it checks the requested script instead.
// .htaccess already blocks /config/, but nginx (some staging hosts) ignores
// .htaccess, and a directly requested include runs without this file's
// error_reporting(0), which can print absolute paths.
// ----------------------------------------------
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    http_response_code(403);
    exit;
}
if (!defined('LP_APP')) {
    define('LP_APP', true);
}

// ----------------------------------------------
// Minimum PHP version guard: the first check after the access guard.
// ----------------------------------------------
// PHP 8.0 and older are out of security support. The helpers use 8.1 syntax,
// and a parse error can't be caught at runtime, so fail here with a clear
// message before those files are required. Do not move this below the requires.
if (version_compare(PHP_VERSION, '8.1.0', '<')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("This site requires PHP 8.1 or newer (8.3+ recommended). This server is running PHP " . PHP_VERSION . ".\n"
       . "In cPanel: Software > MultiPHP Manager (or Select PHP Version).\n");
}

// Load .env helpers FIRST so secrets can be pulled from outside source control
require_once(__DIR__ . '/env.php');

// ----------------------------------------------
// Trusted host — defends against Host header injection.
// ----------------------------------------------
// $_SERVER['HTTP_HOST'] is set by the client and CAN be spoofed, which would
// poison $baseUrl, $domain, and the From: address on outgoing form emails.
// We sanitize the value, then validate it against ALLOWED_HOSTS from .env
// before letting it flow anywhere user-visible.
//
// Allowlist syntax: comma-separated. Supports *.suffix wildcards.
//   ALLOWED_HOSTS=example.com, www.example.com, *.example.com
// Leave ALLOWED_HOSTS blank for local development — localhost / .test /
// .local / 192.168.* are always trusted automatically.

$rawHost = strtolower(trim($_SERVER['HTTP_HOST'] ?? ''));
// Strict charset: only valid hostname characters (incl. IPv6 brackets)
if ($rawHost === '' || !preg_match('/^[a-z0-9.\-:\[\]]+$/', $rawHost)) {
    $rawHost = '';
}

// Split host:port — keep both, but compare/derive emails from hostname only
$hostName = $rawHost;
$port     = '';
if ($rawHost !== '' && $rawHost[0] !== '[' && ($p = strrpos($rawHost, ':')) !== false) {
    $port     = substr($rawHost, $p);          // ":3000"
    $hostName = substr($rawHost, 0, $p);       // "localhost"
}

// Local dev hosts are always trusted, no allowlist needed
$isLocalDev = (
    $hostName === 'localhost' ||
    $hostName === '127.0.0.1' ||
    strpos($hostName, '192.168.') === 0 ||
    (strlen($hostName) > 5 && substr($hostName, -5) === '.test') ||
    (strlen($hostName) > 6 && substr($hostName, -6) === '.local')
);

// Parse allowlist
$allowedHosts = array_values(array_filter(array_map(
    function ($h) { return strtolower(trim($h)); },
    explode(',', env('ALLOWED_HOSTS', ''))
)));

// Match against allowlist (exact host or *.suffix wildcard)
$hostAllowed = false;
foreach ($allowedHosts as $pattern) {
    if ($pattern === '') continue;
    if ($pattern === $hostName) { $hostAllowed = true; break; }
    if (substr($pattern, 0, 2) === '*.') {
        $suffix = substr($pattern, 1);         // ".example.com"
        $hl = strlen($hostName);
        $sl = strlen($suffix);
        if ($hl > $sl && substr($hostName, -$sl) === $suffix) {
            $hostAllowed = true;
            break;
        }
    }
}

// Enforcement: production with allowlist set + host doesn't match → reject.
// Dev hosts and the "no allowlist configured" case fall through unchanged.
if (!empty($allowedHosts) && !$hostAllowed && !$isLocalDev) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Invalid host');
}

// Anything below this line uses validated values
if ($hostName === '') {
    $hostName = 'localhost';
}
$host = $hostName . $port;

// ----------------------------------------------
// Error reporting — verbose in dev, silent in production.
// ----------------------------------------------
// SECURITY: ?debug=1 used to enable full error display on ANY host, including
// production. That leaks absolute filesystem paths, stack traces, SMTP errors
// and database-shaped detail to anyone who appends it to a URL.
//
// Debug on a production host now requires a shared secret. Set in .env:
//     DEBUG_TOKEN=some-long-random-string
// then visit  https://site.com/?debug=some-long-random-string
// With DEBUG_TOKEN unset (the default), ?debug is inert in production.
//
// On local dev hosts (localhost / .test / .local / 192.168.*) errors are always
// visible and no token is needed.
$isDevelopment = $isLocalDev;

$debugMode = false;
if ($isDevelopment) {
    // Any ?debug value turns it on locally — convenience, no secret involved.
    $debugMode = isset($_GET['debug']) && $_GET['debug'] !== '';
} else {
    $debugToken = (string) env('DEBUG_TOKEN', '');
    if ($debugToken !== '' && isset($_GET['debug'])) {
        // hash_equals is constant-time — avoids leaking the token via timing.
        $debugMode = hash_equals($debugToken, (string) $_GET['debug']);
    }
}

if ($isDevelopment || $debugMode) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Project root on the filesystem (one level up from /config)
$projectDir = realpath(__DIR__ . '/..');

// Cache busting version - uses latest modification time from CSS or JS
$mainCssFile = $projectDir . '/assets/css/min/style.min.css';
$mainJsFile  = $projectDir . '/assets/js/min/script.min.js';
$cssTime = file_exists($mainCssFile) ? filemtime($mainCssFile) : 0;
$jsTime = file_exists($mainJsFile) ? filemtime($mainJsFile) : 0;
$jscssversion = max($cssTime, $jsTime) ?: time();

// Site-wide config
// $site is the BRAND (OG site_name, author, email From-name, JSON-LD name).
// $page_title is this page's own title. A page sets it after requiring this
// file; the <title> becomes "$page_title | $site", or $site alone when empty.
$site       = "";
$page_title = "";

// ----------------------------------------------
// Protocol detection — proxy aware
// ----------------------------------------------
// $_SERVER['HTTPS'] is only set by the web server that terminates TLS. Behind
// Cloudflare, a load balancer, or any reverse proxy, PHP sees plain HTTP and
// the old check produced http:// canonical URLs, http:// og:url, and an
// http:// logo in the notification email (mixed-content warning in Gmail).
//
// Checked in order: direct TLS, then port 443, then the proxy header.
// X-Forwarded-Proto is client-controllable if you are NOT behind a proxy, but
// it can only ever upgrade http -> https here, never downgrade, so the worst
// case is an https:// URL on an http:// site. Some SAPIs report HTTPS as '1'.
$protocol = 'http';
if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
    $protocol = 'https';
} elseif (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
    $protocol = 'https';
} elseif (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
    // May be a comma-separated chain ("https,http") — the first hop is the client's
    $fwd = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
    if ($fwd === 'https') {
        $protocol = 'https';
    }
}

// Dynamic base path - works in subfolder, subdomain, main domain, local
// Compares project root against DOCUMENT_ROOT so it's correct from ANY entry script
// (index.php, thankyou.php, partials/form.php — doesn't matter)
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');

// Normalise separators so the comparison behaves the same on Windows and Linux.
$projectDirN = $projectDir ? str_replace('\\', '/', $projectDir) : '';
$docRootN    = $docRoot    ? str_replace('\\', '/', rtrim($docRoot, '/\\')) : '';

$basePath = '/';
if ($projectDirN !== '' && $docRootN !== '') {
    // A bare prefix test matches too much: DOCUMENT_ROOT of /home/u/public_html
    // also "matches" a project at /home/u/public_html2/site, yielding "2/site".
    // Require either an exact match or a real directory boundary after it.
    $isSame  = ($projectDirN === $docRootN);
    $isUnder = (strpos($projectDirN, $docRootN . '/') === 0);

    if ($isSame || $isUnder) {
        $rel      = substr($projectDirN, strlen($docRootN));
        $basePath = ($rel === '' || $rel === '/') ? '/' : '/' . trim($rel, '/') . '/';
    }
    // If neither matched, $basePath stays '/'. That happens on hosts where
    // public_html is a symlink and the two realpath() results diverge — see
    // get_config_warnings(), which flags it rather than failing silently.
}

// Base URLs (includes subfolder path)
$site_url = $protocol . '://' . $host . $basePath;
$baseUrl  = $site_url;

// Meta & contact info
$domain              = $host;
$description         = "";
$phone_number        = "";
$href_phone_number   = "";

// Contact emails
$emailcont        = "";
$href_emailcont   = "mailto:{$emailcont}";

// Form recipient (To:) — loaded from .env so the production address never
// gets committed. Form submissions in partials/form.php send here.
$admin_email      = env('FORM_ADMIN_EMAIL', '');

// Optional CC and BCC — loaded from .env so deployment-specific addresses
// never get committed. Comma-separated, e.g. FORM_BCC_EMAIL="a@x.com, b@x.com"
$cc_email  = env('FORM_CC_EMAIL', '');
$bcc_email = env('FORM_BCC_EMAIL', '');

// Automatically generate no-reply from the registered domain.
// Uses the port-stripped $hostName so emails are clean even on dev (localhost:3000 → localhost).
// Strips leading "www." and any subdomain layers — landing.example.com → example.com → no-reply@example.com.
$host_clean = preg_replace('/^www\./i', '', $hostName);
$parts      = explode('.', $host_clean);
$len        = count($parts);

// if TLD is two letters and SLD ≤ 3 letters (e.g., com.au, co.uk), grab last 3 parts
if ($len >= 3 && strlen($parts[$len - 1]) === 2 && strlen($parts[$len - 2]) <= 3) {
    $emailDomain = implode('.', array_slice($parts, -3));
}
// otherwise grab last 2 parts
elseif ($len >= 2) {
    $emailDomain = implode('.', array_slice($parts, -2));
} else {
    $emailDomain = $host_clean;
}

$no_reply_email      = 'no-reply@' . $emailDomain;
$href_no_reply_email = 'mailto:' . $no_reply_email;

// ----------------------------------------------
// Form validation + email copy
// ----------------------------------------------
// Phone validation is AUSTRALIAN ONLY. Every project built on this boilerplate
// is AU. The value is compared against a digits-only string (all spaces, +,
// brackets and dashes are stripped first in partials/form.php).
//   0[23478] = valid AU second digit — 04xx mobile, 02/03/07/08 landline
// Note the character class is [23478], NOT [2|3|4|7|8]: inside [] a pipe is a
// literal character, so the second form would also match "0|12345678".
$phone_pattern = '/^0[23478]\d{8}$/';
$phone_error   = 'Please enter a valid Australian phone number (10 digits, starting 0).';

// Subject line for the notification email. {name} is replaced with the sender.
// Avoid spam-weighted words here ("free", "urgent", "loan", "$$$").
$email_subject = 'New enquiry from {name}';

// Google reCAPTCHA keys — loaded from .env (see .env.example)
// Variable names kept for backward compatibility with form.php / footer.php
$recaptcha_client_secret = env('RECAPTCHA_SITE_KEY', '');
$recaptcha_server_secret = env('RECAPTCHA_SECRET_KEY', '');

// ----------------------------------------------
// Vendor scripts — opt-in per page
// ----------------------------------------------
// Default OFF so the boilerplate ships zero vendor bytes. Pages that actually
// need a slider or scroll animations override these BEFORE including header.php:
//
//   require_once __DIR__ . '/config/config.php';
//   $useSwiper = true;  // this page has a Swiper slider
//   $useAos    = true;  // this page uses data-aos scroll animations
//   include __DIR__ . '/partials/header.php';
//
// Saves ~185 KB of CSS+JS on pages that don't need them.
$useSwiper = false;  // Swiper.js + CSS — sliders / carousels
$useAos    = false;  // AOS.js + CSS — scroll-triggered animations

// ----------------------------------------------
// Tracking: IDs come from .env, nothing loads while they are empty.
// ----------------------------------------------
// Each ID is checked against its format, so a typo or an injected value can
// never reach the page as script. See config/tracking.php.
$gtm_id        = preg_match('/^GTM-[A-Z0-9]{4,12}$/', (string) env('GTM_ID', '')) ? env('GTM_ID') : '';
$ga4_id        = preg_match('/^G-[A-Z0-9]{4,14}$/', (string) env('GA4_ID', '')) ? env('GA4_ID') : '';
$meta_pixel_id = preg_match('/^\d{10,20}$/', (string) env('META_PIXEL_ID', '')) ? env('META_PIXEL_ID') : '';

// Form attribution (assets/js/source/attribution.js). How long the first visit
// is kept in the browser (days; 0 = this visit only) and the consent mode:
// auto (reads Google Consent Mode), banner (your banner calls
// window.lpConsent(true|false)), none (no banner).
$attribution_days    = max(0, (int) env('ATTRIBUTION_DAYS', '90'));
$attribution_consent = in_array(env('ATTRIBUTION_CONSENT', 'auto'), ['auto', 'banner', 'none'], true)
    ? env('ATTRIBUTION_CONSENT', 'auto') : 'auto';
// The attribution rules' settings (config/attribution.php attribution_config()):
// set a key here to replace its default as a whole, e.g.
//   'page_names'          => ['/our-prices-2025/' => 'Pricing'],   (Path line names)
//   'referral_exclusions' => ['booking.example.net'],              (never a referral)
//   'intent_weights', 'intent_words', 'intent_labels', 'message_fields'.
$attribution_settings = [];

// ----------------------------------------------
// Lead email + auto-reply (partials/form.php, config/autoreply.php)
// ----------------------------------------------
// The brand colour: the header bar, the section title rows and the links.
// Literal hex only (email clients ignore CSS custom properties).
$email_brand_colour = '#1a1a1a';
if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $email_brand_colour)) {
    $email_brand_colour = '#1a1a1a';
}
// The logo on top of both emails (a PNG by URL; EMAIL_LOGO_URL in .env overrides).
// The repo ships no PNG logo or badge: set EMAIL_LOGO_URL and EMAIL_BADGE_URL per project.
$email_logo_url = env('EMAIL_LOGO_URL', '') ?: $site_url . 'assets/images/logo.png';

// The auto-reply to the visitor, sent after the lead email. Each value block is
// left out while it is empty. The visitor's name never goes in the subject.
$autoreply = [
    'enabled'     => env('AUTOREPLY', '1') !== '0',      // AUTOREPLY=0 in .env switches it off
    'subject'     => 'Thank you for contacting {site}',  // {site} = $site
    'rating'      => '',  // plain text, e.g. 'Rated 4.9 on Google' (no widget: an email runs no script)
    'reviews_url' => '',  // "Read our reviews" link
    'services'    => [],  // up to 4: [['Service name', 'https://example.com/service/'], ...]
    'next_steps'  => [],  // up to 2: [['Book a call', 'https://example.com/book/'], ...]
    'badge'       => [                               // in the footer of BOTH emails
        'src'  => env('EMAIL_BADGE_URL', ''),        // badge PNG (2x) by URL; empty: the alt text as a link
        'link' => 'https://aiims.group/like-our-work/',
        'alt'  => 'Empowered by AIIMS',
        'hide' => false,                             // true only when the client asked for no badge
    ],
];

// ----------------------------------------------
// Form protection
// ----------------------------------------------
// Per-IP limits, file based (storage/ratelimit/). A send = a submission that
// passed validation and would email someone.
$form_rate_sends    = max(1, (int) env('FORM_RATE_LIMIT', '5'));     // sends per window
$form_rate_attempts = max($form_rate_sends, (int) env('FORM_RATE_ATTEMPTS', '30')); // any POST
$form_rate_window   = max(60, (int) env('FORM_RATE_WINDOW', '600'));  // seconds

// Local test mode: on a local dev host only, MAIL_DRY_RUN=1 writes the email
// to storage/mail/ instead of sending it, and an empty RECAPTCHA_SECRET_KEY
// skips the captcha. Neither works on a live host.
$mail_dry_run = $isLocalDev && env('MAIL_DRY_RUN', '') === '1';

// ----------------------------------------------
// SEO: pages listed in sitemap.xml (paths relative to the site URL;
// '' = the home page). The thank-you page is never listed.
// ----------------------------------------------
$sitemap_pages = [''];

// ----------------------------------------------
// Security headers (config/security.php). CSP_MODE in .env:
// report (default, Content-Security-Policy-Report-Only), enforce, off.
// Add hosts a page needs to $csp_extra, e.g. ['img-src' => ['https://cdn.example.com']].
// ----------------------------------------------
$csp_extra = [];
require_once(__DIR__ . '/security.php');
send_security_headers();

// Global content (shared data or meta)
require_once(__DIR__ . '/../data/global-content.php');
