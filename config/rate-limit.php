<?php
/**
 * config/rate-limit.php
 * ─────────────────────
 * A small per-IP rate limit kept in files (no database, no Redis): one JSON
 * file per IP and bucket in storage/ratelimit/, holding the request times of
 * the current window. The IP is stored only as a salted hash.
 *
 *   if (rate_limit_hit('form-send', 5, 600)) { ...too many... }
 *
 * The IP is REMOTE_ADDR. Behind Cloudflare or another proxy every visitor
 * shares the proxy's address unless the host restores the real IP (cPanel's
 * mod_remoteip / Cloudflare plugin); X-Forwarded-For is not trusted because a
 * bot can set it to anything.
 */

if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

/** The storage folder, created on first use (blocked from the web by .htaccess). */
function storage_dir(string $sub): string
{
    $dir = dirname(__DIR__) . '/storage/' . $sub;
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

/**
 * Count one request in $bucket for this IP. Returns true when the IP has made
 * more than $max requests in the last $window seconds (the caller refuses).
 * Fails open: when the folder isn't writable the request is allowed and the
 * problem is logged, so a permissions issue never blocks real leads.
 */
function rate_limit_hit(string $bucket, int $max, int $window): bool
{
    $ip  = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $dir = storage_dir('ratelimit');
    if ($ip === '' || !is_writable($dir)) {
        error_log('Rate limit skipped: storage/ratelimit is not writable.');
        return false;
    }

    $salt = (string) env('RECAPTCHA_SECRET_KEY', '') . __DIR__;
    $file = $dir . '/' . hash('sha256', $bucket . '|' . $ip . '|' . $salt) . '.json';
    $now  = time();

    $fh = @fopen($file, 'c+');
    if ($fh === false) {
        return false;
    }
    flock($fh, LOCK_EX);
    $times = json_decode((string) stream_get_contents($fh), true);
    $times = array_values(array_filter(is_array($times) ? $times : [], function ($t) use ($now, $window) {
        return is_int($t) && $t > $now - $window;
    }));
    $times[] = $now;
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($times));
    flock($fh, LOCK_UN);
    fclose($fh);

    // Now and then, remove buckets nobody has touched for a day.
    if (mt_rand(1, 50) === 1) {
        foreach ((array) glob($dir . '/*.json') as $old) {
            if (is_file($old) && filemtime($old) < $now - 86400) {
                @unlink($old);
            }
        }
    }

    return count($times) > $max;
}
