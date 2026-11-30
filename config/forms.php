<?php
/**
 * config/forms.php
 * ────────────────
 * Inline form errors, with and without JavaScript.
 *
 *  - With JS (assets/js/source/script.js): the form posts with
 *    "Accept: application/json"; partials/form.php answers JSON and the script
 *    shows each error under its field.
 *  - Without JS: partials/form.php keeps the errors and the typed values for
 *    one request (a PHP session, started only on this error path) and sends the
 *    visitor back to the form (303). partials/lead-form.php prints them.
 *
 * No session cookie is set for a visitor who never submitted a form with an
 * error, and page views never start a session.
 */

if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

/** Did the browser ask for JSON (the enhanced, JS submit)? */
function form_wants_json(): bool
{
    return strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
}

/** Start the session with safe cookie settings. */
function form_session_start(): bool
{
    global $protocol;
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }
    if (headers_sent()) {
        return false;
    }
    session_name('lp_form');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => ($protocol ?? '') === 'https',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    return @session_start();
}

/** Keep errors + typed values for the next page view. */
function form_flash_put(array $errors, array $old): void
{
    if (form_session_start()) {
        $_SESSION['lp_form_flash'] = ['errors' => $errors, 'old' => $old];
        session_write_close();
    }
}

/**
 * Take (and clear) the kept errors and values. Starts a session only when the
 * browser already has the form cookie, i.e. after an error redirect.
 *
 * @return array{errors: array<string,string>, old: array<string,string>}
 */
function form_flash_take(): array
{
    static $flash = null;
    if ($flash !== null) {
        return $flash;
    }
    $flash = ['errors' => [], 'old' => []];
    if (empty($_COOKIE['lp_form']) || !form_session_start()) {
        return $flash;
    }
    if (isset($_SESSION['lp_form_flash']) && is_array($_SESSION['lp_form_flash'])) {
        $flash = $_SESSION['lp_form_flash'] + $flash;
        unset($_SESSION['lp_form_flash']);
    }
    session_write_close();
    return $flash;
}

/**
 * Where to send the visitor back to: the form page (Referer) when it is on this
 * host, else the site root. Always with #lead-form so the errors are in view.
 *
 * The query also carries the error, for a form page that can't read the PHP
 * session (a static HTML or Next.js export posting here):
 *   ?form_error=<code>&form_fields=<name,name>#lead-form
 * Codes: invalid (form_fields lists the fields), rate_limited, verify_failed,
 * not_configured, send_failed, server_error. A PHP page ignores them and shows
 * the kept messages instead (partials/lead-form.php).
 *
 * @param string[] $fields field names with an error
 */
function form_back_url(string $code = '', array $fields = []): string
{
    global $basePath, $host;
    $path  = $basePath;
    $query = [];
    $parts = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    if (is_array($parts) && !empty($parts['host'])
        && strtolower($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')) === strtolower((string) $host)) {
        $path = $parts['path'] ?? $basePath;
        parse_str($parts['query'] ?? '', $query);
    }
    // Drop the previous attempt's codes so they never pile up.
    unset($query['form_error'], $query['form_fields']);
    if ($code !== '') {
        $query['form_error'] = $code;
        $names = array_filter($fields, function ($f) { return preg_match('/^[a-z_]{1,40}$/', (string) $f); });
        if ($names) {
            $query['form_fields'] = implode(',', $names);
        }
    }
    $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    return preg_replace('/[\r\n]/', '', $path . ($qs !== '' ? '?' . $qs : '')) . '#lead-form';
}

/** An escaped value for the form, from the kept values. */
function form_old(string $name): string
{
    $old = form_flash_take()['old'];
    return htmlspecialchars((string) ($old[$name] ?? ''), ENT_QUOTES, 'UTF-8');
}

/** The escaped error for a field ('' when none). */
function form_error(string $name): string
{
    $errors = form_flash_take()['errors'];
    return htmlspecialchars((string) ($errors[$name] ?? ''), ENT_QUOTES, 'UTF-8');
}
