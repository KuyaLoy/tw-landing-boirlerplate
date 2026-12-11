<?php
/**
 * config/global-values.php
 * ────────────────────────
 * Global values: a value used on more than one place (phone, email, a price,
 * the hours) is written once and shown everywhere through a token, {name}.
 * Content and SEO text use the token, never the typed value:
 *
 *   <p><?= tokens('Call us on {phone} for a {price_day_pass} day pass.') ?></p>
 *   <a href="tel:<?= tokens('{tel}') ?>"><?= tokens('{phone}') ?></a>
 *
 * Built-ins come from config/config.php: {phone} ($phone_number), {tel} (the
 * digits and + of $href_phone_number, else of $phone_number, for tel: links),
 * {email} ($emailcont) and {year}. Custom values live in $global_values in
 * data/global-content.php. A built-in wins over a custom value of the same
 * name; an empty built-in and an unknown token stay as typed, so QA sees them.
 * Token names: lowercase a-z, 0-9 and _ only. The names are defined here only.
 *
 * Loaded by config/functions.php, so every page has it.
 */

// Include only: a direct request gets 403 (config.php defines LP_APP).
if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

if (!function_exists('global_values')) {
    /** Every token name => its value: the custom values, then the built-ins over them. */
    function global_values(): array
    {
        $custom = [];
        foreach ((array) ($GLOBALS['global_values'] ?? []) as $name => $value) {
            if (is_string($name) && preg_match('/^[a-z0-9_]+$/', $name) && is_scalar($value)) {
                $custom[$name] = (string) $value;
            }
        }

        $phone = trim((string) ($GLOBALS['phone_number'] ?? ''));
        $href  = (string) ($GLOBALS['href_phone_number'] ?? '');
        $tz    = function_exists('env') ? (string) env('SITE_TIMEZONE', 'Australia/Sydney') : 'UTC';
        try {
            $year = (new DateTimeImmutable('now', new DateTimeZone($tz)))->format('Y');
        } catch (Exception $e) {
            $year = gmdate('Y');
        }
        $builtins = [
            'phone' => $phone,
            'tel'   => preg_replace('/[^0-9+]/', '', $href !== '' ? $href : $phone),
            'email' => trim((string) ($GLOBALS['emailcont'] ?? '')),
            'year'  => $year,
        ];

        // A built-in always wins: a custom value with its name is dropped, even while the built-in is empty.
        return array_merge(array_diff_key($custom, $builtins), array_filter($builtins, 'strlen'));
    }
}

if (!function_exists('tokens')) {
    /**
     * Replace each {name} in $text with its global value; an unknown token stays as typed.
     * $html (default): the values are escaped for HTML; $text itself is the page's own markup.
     * Plain text (JSON-LD, an email subject): tokens($text, false), then escape for that context.
     */
    function tokens(string $text, bool $html = true): string
    {
        if (strpos($text, '{') === false) {
            return $text;
        }
        $values = global_values();
        return preg_replace_callback('/\{([a-z0-9_]+)\}/', static function (array $m) use ($values, $html): string {
            if (!array_key_exists($m[1], $values)) {
                return $m[0];
            }
            return $html ? htmlspecialchars($values[$m[1]], ENT_QUOTES | ENT_HTML5, 'UTF-8') : $values[$m[1]];
        }, $text);
    }
}
