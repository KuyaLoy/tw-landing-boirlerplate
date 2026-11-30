<?php
/**
 * config/security.php
 * ───────────────────
 * Security headers sent from PHP. .htaccess sends most of them too, but
 * .htaccess is ignored on nginx and on some proxies, and mod_headers can be
 * off; PHP headers reach the browser on every host. Sending the same header
 * twice is harmless: Apache "Header always set" replaces it.
 *
 * Content-Security-Policy starts in Report-Only mode: the browser only reports
 * what it would block (DevTools console), nothing breaks. Check the console on
 * every page, add missing hosts to $csp_extra in config.php, then set
 * CSP_MODE=enforce in .env.
 */

if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

/**
 * The CSP source list, built from what this page actually loads: the tracking
 * IDs in .env and reCAPTCHA when its key is set. 'unsafe-inline' is kept for
 * scripts and styles because the boilerplate inlines critical CSS and small
 * loaders (GTM, reCAPTCHA, the thank-you popup).
 *
 * @return array<string, string[]>
 */
function csp_sources(): array
{
    global $gtm_id, $ga4_id, $meta_pixel_id, $recaptcha_client_secret, $csp_extra;

    $src = [
        'default-src'     => ["'self'"],
        'script-src'      => ["'self'", "'unsafe-inline'"],
        'style-src'       => ["'self'", "'unsafe-inline'"],
        'img-src'         => ["'self'", 'data:'],
        'font-src'        => ["'self'"],
        'connect-src'     => ["'self'"],
        'frame-src'       => ["'self'"],
        'form-action'     => ["'self'"],
        'base-uri'        => ["'self'"],
        'object-src'      => ["'none'"],
        'frame-ancestors' => ["'self'"],
    ];

    if (!empty($gtm_id) || !empty($ga4_id)) {
        $src['script-src'][]  = 'https://www.googletagmanager.com';
        $src['img-src'][]     = 'https://www.googletagmanager.com';
        $src['img-src'][]     = 'https://*.google-analytics.com';
        $src['connect-src'][] = 'https://*.google-analytics.com';
        $src['connect-src'][] = 'https://*.analytics.google.com';
        $src['connect-src'][] = 'https://www.googletagmanager.com';
        $src['frame-src'][]   = 'https://www.googletagmanager.com';
    }
    if (!empty($meta_pixel_id)) {
        $src['script-src'][]  = 'https://connect.facebook.net';
        $src['img-src'][]     = 'https://www.facebook.com';
        $src['connect-src'][] = 'https://www.facebook.com';
    }
    if (!empty($recaptcha_client_secret)) {
        $src['script-src'][]  = 'https://www.google.com';
        $src['script-src'][]  = 'https://www.gstatic.com';
        $src['frame-src'][]   = 'https://www.google.com';
        $src['connect-src'][] = 'https://www.google.com';
    }

    foreach ((array) $csp_extra as $directive => $hosts) {
        $src[$directive] = array_merge($src[$directive] ?? [], (array) $hosts);
    }
    return array_map('array_values', array_map('array_unique', $src));
}

/**
 * Send the security headers. Safe to call once per request, before output.
 */
function send_security_headers(): void
{
    global $protocol, $isLocalDev;

    if (headers_sent() || PHP_SAPI === 'cli') {
        return;
    }

    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');

    // HTTPS only, never on a local host. No includeSubDomains / preload: see .htaccess.
    if ($protocol === 'https' && empty($isLocalDev)) {
        header('Strict-Transport-Security: max-age=31536000');
    }

    $mode = strtolower((string) env('CSP_MODE', 'report'));
    if ($mode === 'off') {
        return;
    }
    $parts = [];
    foreach (csp_sources() as $directive => $values) {
        $parts[] = $directive . ' ' . implode(' ', $values);
    }
    $name = $mode === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
    header($name . ': ' . implode('; ', $parts));
}
