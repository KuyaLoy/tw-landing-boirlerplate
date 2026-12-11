<?php
/**
 * config/functions.php
 * ────────────────────
 * Entry point for project-wide helpers. Loaded by index.php and thankyou.php
 * after config.php.
 *
 * Responsibilities:
 *   1. Load image and SVG helpers (split into separate files for clarity)
 *   2. Define get_config_warnings() — surfaces missing/critical config in
 *      a dev-only banner (see partials/header.php) and an always-on
 *      HTML comment in <head>.
 *
 * To extend with new helpers, prefer creating a focused file (e.g.
 * config/forms.php) and require_once'ing it here, instead of adding
 * unrelated functions to this entry file.
 */

// Include only: a direct request gets 403 (config.php defines LP_APP).
if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}


require_once __DIR__ . '/image.php';
require_once __DIR__ . '/svg.php';
require_once __DIR__ . '/tracking.php';
require_once __DIR__ . '/forms.php';
require_once __DIR__ . '/global-values.php';

if (!function_exists('e')) {
    /**
     * Escape for HTML text and attributes. Use for every value that reaches
     * the page, config values included: <?= e($site) ?>.
     */
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}


// ============================================================
//  Config warnings — surfaces missing/critical config to devs
// ============================================================

/**
 * Inspect site config + assets + build artifacts and return any
 * missing/critical warnings.
 *
 * Used by partials/header.php to render a dev-only warning banner and
 * an always-on HTML comment near </head>. Add new checks here when
 * introducing new required config values — keeps the warning surface
 * in one place.
 *
 * Returns an array of strings (empty = nothing missing).
 */
function get_config_warnings(): array
{
    global $site, $description, $admin_email,
           $recaptcha_client_secret, $recaptcha_server_secret,
           $isDevelopment, $projectDir;

    $warnings = [];

    // ---- config.php (public values rendered in HTML) ----
    if (!isset($site) || trim((string) $site) === '') {
        $warnings[] = '[Config] $site is empty in config.php — page <title>, OG title, Twitter card, and email From-name will all be blank.';
    }
    if (!isset($description) || trim((string) $description) === '') {
        $warnings[] = '[Config] $description is empty in config.php — meta description and social previews (OG, Twitter) will be blank.';
    }
    // $phone_number is intentionally NOT checked — many landing pages collect
    // email only and have no phone display. If your project requires a phone,
    // add a specific check inside this function.

    // ---- .env (secrets and deployment-specific values) ----
    if (!isset($admin_email) || trim((string) $admin_email) === '') {
        $warnings[] = '[Env] FORM_ADMIN_EMAIL is not set in .env — form submissions have nowhere to send (silent failure).';
    }
    if (!isset($recaptcha_client_secret) || trim((string) $recaptcha_client_secret) === '') {
        $warnings[] = '[Env] RECAPTCHA_SITE_KEY is not set in .env — captcha widget will not render.';
    }
    if (!isset($recaptcha_server_secret) || trim((string) $recaptcha_server_secret) === '') {
        $warnings[] = '[Env] RECAPTCHA_SECRET_KEY is not set in .env — a live host refuses every submission (a local host skips the captcha).';
    }
    if (!empty($GLOBALS['mail_dry_run'])) {
        $warnings[] = '[Env] MAIL_DRY_RUN=1: form emails are written to storage/mail/, not sent (local hosts only).';
    }
    foreach (['GTM_ID' => '/^GTM-[A-Z0-9]{4,12}$/', 'GA4_ID' => '/^G-[A-Z0-9]{4,14}$/', 'META_PIXEL_ID' => '/^\d{10,20}$/'] as $key => $re) {
        $v = (string) env($key, '');
        if ($v !== '' && !preg_match($re, $v)) {
            $warnings[] = "[Env] {$key} doesn't look right, so it is not loaded. Check the value in .env.";
        }
    }

    // ---- Production hardening (only flag when NOT in dev) ----
    if (empty($isDevelopment)) {
        $allowedHosts = trim((string) env('ALLOWED_HOSTS', ''));
        if ($allowedHosts === '') {
            $warnings[] = '[Production] ALLOWED_HOSTS is not set in .env — host header injection protection is OFF. Add: ALLOWED_HOSTS=yourdomain.com, *.yourdomain.com';
        }
    }

    // ---- Static assets referenced in templates ----
    if ($projectDir) {
        if (!file_exists($projectDir . '/ogimage.png')) {
            $warnings[] = '[Assets] ogimage.png missing at project root — Slack / Twitter / iMessage social previews will 404.';
        }
        if (!file_exists($projectDir . '/assets/images/favicon.svg')) {
            $warnings[] = '[Assets] assets/images/favicon.svg missing — browser tab icon will be broken.';
        }

        // ---- Build artifacts (compiled CSS/JS in /min/) ----
        $artifacts = [
            '/assets/css/min/reset.min.css',
            '/assets/css/min/fonts.min.css',
            '/assets/css/min/critical.min.css',
            '/assets/css/min/style.min.css',
            '/assets/css/min/responsive.min.css',
            '/assets/js/min/script.min.js',
        ];
        $missing = [];
        foreach ($artifacts as $rel) {
            $abs = $projectDir . $rel;
            if (!file_exists($abs) || filesize($abs) === 0) {
                $missing[] = ltrim($rel, '/');
            }
        }
        if (!empty($missing)) {
            $warnings[] = '[Build] missing or empty: ' . implode(', ', $missing)
                . '. Run "npm install && npm run build" (or "npm run dev" while developing) to compile.';
        }
    }

    // ---- What this specific host can actually do ----
    foreach (get_runtime_capabilities() as $c) {
        $warnings[] = $c;
    }

    return $warnings;
}


/**
 * Report what the CURRENT server can actually do.
 *
 * Why this exists: these landing pages are usually deployed into a subfolder of
 * a client's existing website, so the PHP version and extension set belong to
 * that site and are not ours to change. The boilerplate therefore feature-DETECTS
 * rather than version-gates, and reports what it found — so you can see that
 * (say) AVIF is off on this host instead of wondering why images look heavier
 * than they did locally.
 *
 * Feature-detect, don't version-detect: PHP 8.1 does NOT guarantee AVIF.
 * imageavif() exists only if GD was compiled against libavif, which plenty of
 * 8.1 and 8.2 hosts were not.
 *
 * @return string[]  Human-readable lines; empty means nothing worth saying.
 */
function get_runtime_capabilities(): array
{
    global $projectDir, $basePath, $emailDomain, $isDevelopment, $debugMode;

    $out = [];

    // ---- PHP version ----
    if (version_compare(PHP_VERSION, '8.1.0', '<')) {
        $out[] = '[Runtime] PHP ' . PHP_VERSION . ' — below the recommended 8.1. The site works, '
               . 'but AVIF conversion is unavailable. If you control the host: '
               . 'cPanel > MultiPHP Manager.';
    }

    // ---- Image pipeline ----
    $hasGd   = function_exists('imagecreatefromjpeg');
    $hasWebp = function_exists('imagewebp');
    $hasAvif = function_exists('imageavif');

    if (!$hasGd) {
        $out[] = '[Runtime] GD is not available — imgx() serves original JPEG/PNG only, no WebP '
               . 'or AVIF. Ask the host to enable the gd extension.';
    } else {
        $missingFmt = [];
        if (!$hasWebp) $missingFmt[] = 'WebP';
        if (!$hasAvif) $missingFmt[] = 'AVIF';
        if (!empty($missingFmt)) {
            $out[] = '[Runtime] GD present but built without ' . implode(' or ', $missingFmt)
                   . ' — those formats will not be generated on this host.';
        }
    }

    // ---- Outbound HTTP (reCAPTCHA verification) ----
    if (!function_exists('curl_init')) {
        if (ini_get('allow_url_fopen')) {
            $out[] = '[Runtime] ext-curl missing — reCAPTCHA verification is using the '
                   . 'file_get_contents fallback. Works, but slower and less robust.';
        } else {
            $out[] = '[Runtime] CRITICAL: no ext-curl AND allow_url_fopen is off — reCAPTCHA '
                   . 'cannot be verified, so EVERY form submission will be rejected. Ask the '
                   . 'host to enable the curl extension.';
        }
    }

    // ---- $basePath sanity ----
    // On hosts where public_html is a symlink, the two realpath() calls in
    // config.php diverge and $basePath silently falls back to '/', which breaks
    // every asset URL in a subfolder install. Detect it rather than fail quietly.
    if (!empty($projectDir) && $basePath === '/') {
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $pd = str_replace('\\', '/', $projectDir);
        $dr = $docRoot ? str_replace('\\', '/', rtrim($docRoot, '/\\')) : '';
        if ($dr !== '' && $pd !== $dr) {
            $out[] = '[Runtime] $basePath resolved to "/" but the project directory is not '
                   . 'DOCUMENT_ROOT. If this site lives in a subfolder, asset URLs will 404 — '
                   . 'usually means public_html is a symlink.';
        }
    }

    // ---- Email deliverability (dev/debug only — needs DNS lookups) ----
    // Never runs in production, so a slow resolver can't delay a page render.
    if ((!empty($isDevelopment) || !empty($debugMode)) && function_exists('dns_get_record')) {
        foreach (get_email_dns_warnings((string) ($emailDomain ?? '')) as $w) {
            $out[] = $w;
        }
    }

    return $out;
}


/**
 * Check whether mail() from this server is likely to survive SPF/DMARC.
 *
 * This is the dominant real-world deliverability failure for a landing page in a
 * subfolder of a client's site. The From: address is derived from the host, so a
 * page on client.com sends as no-reply@client.com. If that client's email is
 * hosted at Google Workspace or Microsoft 365 — most are — their SPF record
 * authorises Google's or Microsoft's servers, NOT the cPanel box this page sits
 * on. mail() then fails SPF, DKIM cannot align, and a p=quarantine or p=reject
 * DMARC policy junks or bounces the notification. Leads vanish silently.
 *
 * Deliberately a heuristic: it matches known mail-host includes rather than
 * fully evaluating SPF, which would need recursive resolution plus this server's
 * own egress IP. The goal is to say "fill in SMTP_* on this one" at deploy time
 * instead of finding out via a lead that never arrived.
 *
 * @return string[]
 */
function get_email_dns_warnings(string $domain): array
{
    $out = [];
    if ($domain === '' || strpos($domain, '.') === false) {
        return $out;
    }
    // Already using authenticated SMTP — none of this applies.
    if (trim((string) env('SMTP_HOST', '')) !== '') {
        return $out;
    }

    $txt = @dns_get_record($domain, DNS_TXT);
    if (!is_array($txt)) {
        return $out;
    }

    $spf = '';
    foreach ($txt as $rec) {
        $val = isset($rec['txt']) ? $rec['txt'] : '';
        if (stripos($val, 'v=spf1') === 0) {
            $spf = strtolower($val);
            break;
        }
    }

    if ($spf === '') {
        $out[] = '[Email] No SPF record found for ' . $domain . ' — deliverability will be '
               . 'unpredictable. Ask the host to add one, or configure SMTP_* in .env.';
    } else {
        $externalHosts = [
            '_spf.google.com'            => 'Google Workspace',
            'spf.protection.outlook.com' => 'Microsoft 365',
            '_spf.mail.yahoo.com'        => 'Yahoo',
            'spf.messagingengine.com'    => 'Fastmail',
            '_spf.zoho.com'              => 'Zoho',
            'sendgrid.net'               => 'SendGrid',
            'mailgun.org'                => 'Mailgun',
        ];
        foreach ($externalHosts as $needle => $label) {
            if (strpos($spf, $needle) !== false) {
                $out[] = '[Email] SPF for ' . $domain . ' includes ' . $needle . ' — this domain\'s '
                       . 'mail is hosted at ' . $label . ', not on this web server. mail() will '
                       . 'likely FAIL SPF here and land in spam. Fill in SMTP_* in .env.';
                break;
            }
        }
    }

    $dmarcTxt = @dns_get_record('_dmarc.' . $domain, DNS_TXT);
    if (is_array($dmarcTxt)) {
        foreach ($dmarcTxt as $rec) {
            $val = strtolower(isset($rec['txt']) ? $rec['txt'] : '');
            if (strpos($val, 'v=dmarc1') === 0) {
                if (strpos($val, 'p=reject') !== false) {
                    $out[] = '[Email] DMARC for ' . $domain . ' is p=reject — mail failing '
                           . 'SPF/DKIM is REJECTED outright, not delivered to spam. '
                           . 'Authenticated SMTP is effectively required.';
                } elseif (strpos($val, 'p=quarantine') !== false) {
                    $out[] = '[Email] DMARC for ' . $domain . ' is p=quarantine — failing mail '
                           . 'goes straight to the spam folder.';
                }
                break;
            }
        }
    }

    return $out;
}
