<?php
/**
 * config/attribution.php
 * ──────────────────────
 * Where each lead came from and what the visitor did first: the company
 * attribution standard, ported from the convert-to-wordpress kit
 * (assets/theme/includes/forms-attribution.php, forms-lead-source.php and
 * forms-lead-record.php). Keep the rules, names and order in step with it.
 *
 * assets/js/source/attribution.js keeps the first touch, the latest touch and
 * the journey in the browser (first party: nothing is sent anywhere until the
 * visitor sends a form) and posts them in ONE hidden field, "attribution"
 * (JSON). Here the server checks them once: an allow-list of names, cleaned,
 * capped, personal values taken out of addresses, and works out the channel,
 * the platform, the intent score and the standard's eleven fields. A plain
 * field posted under any of those names is dropped first, so a forged value
 * never wins. Without JavaScript the form page's own address (the Referer)
 * still gives the campaign tags and click ids it was opened with.
 *
 * Every setting lives once, in attribution_config(); a project overrides keys
 * with $attribution_settings in config/config.php, and the browser gets the
 * same lists and weights (attribution_script_config(), printed by
 * partials/footer.php). Reporting only: nothing here decides anything about a
 * lead. The lead email's sections: config/lead-email.php.
 */

if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

/**
 * The settings: the standard's defaults, then $attribution_settings from
 * config/config.php (each key it sets replaces the default as a whole).
 */
function attribution_config(): array
{
    $defaults = [
        'page_names'          => [], // Path => name on the Path line, e.g. '/our-prices-2025/' => 'Pricing'.
        'referral_exclusions' => [], // Hosts that are never a referral (a booking or payment site).
        'click_names'         => [
            'phone'        => 'Phone',
            'email'        => 'Email',
            'directions'   => 'Directions',
            'booking'      => 'Booking',
            'sign_up'      => 'Sign up',
            'app_download' => 'App download',
        ],
        'platforms'           => [
            'gclid'     => 'Google Ads',
            'gbraid'    => 'Google Ads',
            'wbraid'    => 'Google Ads',
            'msclkid'   => 'Microsoft Ads',
            'fbclid'    => 'Meta',
            'ttclid'    => 'TikTok Ads',
            'li_fat_id' => 'LinkedIn Ads',
        ],
        'ai_hosts'            => [
            'chatgpt.com'           => 'ChatGPT',
            'perplexity.ai'         => 'Perplexity',
            'gemini.google.com'     => 'Gemini',
            'copilot.microsoft.com' => 'Copilot',
            'claude.ai'             => 'Claude',
        ],
        'search_hosts'        => ['google.*', 'bing.com', 'duckduckgo.com', 'yahoo.com'],
        'social_hosts'        => ['facebook.com', 'instagram.com', 'linkedin.com', 'lnkd.in', 'tiktok.com', 'x.com',
                                  't.co', 'twitter.com', 'youtube.com', 'youtu.be'],
        'intent_weights'      => [
            'engaged_2_5_min'       => 10,
            'engaged_over_5_min'    => 20,
            'pages_3_5'             => 5,
            'pages_6_plus'          => 10,
            'visit_2'               => 10,
            'visit_3_plus'          => 15,
            'message_over_100'      => 10,
            'message_timing_budget' => 10,
        ],
        'intent_words'        => ['this week', 'ASAP', '$', 'quote', 'price'],
        'intent_labels'       => [40 => 'HOT LEAD', 20 => 'WARM LEAD', 0 => 'NEW LEAD'],
        'message_fields'      => ['notes', 'message', 'your-message', 'msg'],
    ];
    $site = $GLOBALS['attribution_settings'] ?? [];
    return array_replace($defaults, is_array($site) ? $site : []);
}

/** The campaign tags and ad click ids, as they arrive in a link (gad_campaignid: the Google Ads campaign). */
function attribution_touch(): array
{
    return ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'gclid', 'gbraid',
            'wbraid', 'msclkid', 'fbclid', 'ttclid', 'li_fat_id', 'gad_campaignid'];
}

/**
 * The values the browser posts (inside the "attribution" JSON) => length cap.
 * The latest touch (else the first): utm_*, the click ids, landing_page,
 * referrer, last_seen; the first touch: first_source ... first_gad_campaignid,
 * first_landing_page, first_referrer, first_seen (UTC "YYYY-MM-DD HH:MM"); the
 * journey: visits, engaged_seconds, pages_viewed, page_path, device, sent_page,
 * previous_enquiries, clicks.
 */
function attribution_fields(): array
{
    $fields = [];
    foreach (attribution_touch() as $name) {
        $fields[$name] = 200;
    }
    $fields += ['landing_page' => 1000, 'referrer' => 500, 'last_seen' => 16];
    foreach (attribution_touch() as $name) {
        $fields['first_' . str_replace('utm_', '', $name)] = 200;
    }
    return $fields + [
        'first_landing_page' => 1000,
        'first_referrer'     => 500,
        'first_seen'         => 16,
        'visits'             => 5,
        'engaged_seconds'    => 7,
        'pages_viewed'       => 6,
        'page_path'          => 1400,
        'device'             => 7,
        'sent_page'          => 60,
        'previous_enquiries' => 100,
        'clicks'             => 450,
    ];
}

/** The eleven fields every lead record carries, posted name => label, in this order. */
function attribution_standard(): array
{
    return [
        'lead_source'              => 'Lead Source',
        'google_ads_campaign_id'   => 'Google Ads Campaign ID',
        'google_click_id'          => 'Google Click ID',
        'landing_page'             => 'Landing Page',
        'referrer'                 => 'Referrer',
        'lead_source_date'         => 'Lead Source Date',
        'form_submitted_from'      => 'Form Submitted From',
        'first_touch_source'       => 'First Touch Source',
        'first_visit_date'         => 'First Visit Date',
        'first_touch_landing_page' => 'First Touch Landing Page',
        'first_touch_referrer'     => 'First Touch Referrer',
    ];
}

/** The lead record's columns after the eleven: channel, platform, intent score and the journey. */
function attribution_columns(): array
{
    return [
        'lead_channel'       => 'Lead Channel',
        'lead_platform'      => 'Lead Platform',
        'intent_score'       => 'Intent Score',
        'visits'             => 'Visits',
        'engaged_seconds'    => 'Engaged Seconds',
        'pages_viewed'       => 'Pages Viewed',
        'page_path'          => 'Page Path',
        'device'             => 'Device',
        'previous_enquiries' => 'Previous Enquiries',
    ];
}

/** Whether a host is one of these (or a subdomain of one); "google.*" is google.<any country ending>, www or not. */
function attribution_host_is(string $host, array $sites): bool
{
    foreach ($sites as $site) {
        $site = strtolower((string) $site);
        $any  = str_ends_with($site, '.*')
            && preg_match('/^(www\.)?' . preg_quote(substr($site, 0, -2), '/') . '\.[a-z.]+$/', $host);
        if ($host !== '' && ($any || $host === $site || str_ends_with($host, '.' . $site))) {
            return true;
        }
    }
    return false;
}

/** Whether a host is this site's own (www or not, config.php $hostName) or a referral exclusion: never a referral. */
function attribution_internal(string $host, bool $own_only = false): bool
{
    $bare = static fn($h) => (string) preg_replace('/^www\./', '', strtolower((string) $h));
    $own  = $bare($GLOBALS['hostName'] ?? '');
    if ($host !== '' && $own !== '' && $bare($host) === $own) {
        return true;
    }
    return !$own_only && attribution_host_is(strtolower($host), (array) attribution_config()['referral_exclusions']);
}

/** Plain text: valid UTF-8, no tags, no control characters, single spaces. */
function attribution_text(string $value): string
{
    $value = strip_tags(mb_scrub($value, 'UTF-8'));
    $value = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    return trim((string) preg_replace('/\s+/u', ' ', $value));
}

/**
 * An address as attribution keeps it: http or https, host, path (just "/" when
 * it holds an email address) and, with $query, the query without personal
 * values (a parameter named for a person's details or holding an email
 * address; the ad platforms' ids are kept). Never the fragment. Printable
 * characters only; '' when it is not a web address.
 */
function attribution_url(string $url, bool $query = false): string
{
    $parts = parse_url(trim($url));
    if (!is_array($parts) || empty($parts['host'])
        || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
        return '';
    }
    $keep = [];
    foreach ($query && !empty($parts['query']) ? explode('&', $parts['query']) : [] as $pair) {
        [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
        $key      = rawurldecode($key);
        $value    = rawurldecode(str_replace('+', ' ', $value));
        $safe     = preg_match('/^(gad_|hsa_|gclid|gbraid|wbraid|fbclid|msclkid|ttclid|li_fat_id)/i', $key);
        $personal = !$safe && preg_match('/e-?mail|phone|mobile|^tel$|name|surname|address|street|post_?code|zip|dob|birth|user|pass|token/i', $key);
        if ($key !== '' && !$personal && !str_contains($value, '@')) {
            $keep[] = $pair;
        }
    }
    $path = $parts['path'] ?? '/';
    $path = str_contains(rawurldecode($path), '@') ? '/' : $path;
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
    $out  = strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . $port . $path
          . ($keep ? '?' . implode('&', $keep) : '');
    return (string) preg_replace('/[^\x21-\x7E]/', '', $out);
}

/** One attribution value, checked by its field; '' when it is not valid. */
function attribution_value(string $name, $value): string
{
    if (in_array($name, ['page_path', 'previous_enquiries', 'clicks'], true)) {
        $split = ['page_path' => '/\s*→\s*/u', 'previous_enquiries' => '/\s*,\s*/', 'clicks' => '/\s*,\s*/'];
        $list  = is_array($value) ? $value : preg_split($split[$name], is_scalar($value) ? (string) $value : '');
        $list  = array_values(array_filter(array_map('strval', array_filter((array) $list, 'is_scalar')), 'strlen'));
        if ($name === 'previous_enquiries') {
            return implode(', ', array_slice(array_values(preg_grep('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $list)), -5));
        }
        $max  = $name === 'clicks' ? 40 : 60;
        $sep  = $name === 'clicks' ? ',' : '→'; // The list's own separator never inside an item.
        $list = array_map(static fn($n) => mb_substr(trim(str_replace($sep, '-', attribution_text($n))), 0, $max, 'UTF-8'), $list);
        $list = array_filter($list, static fn($n) => $n !== '' && !str_contains($n, '@'));
        return $name === 'clicks'
            ? implode(', ', array_slice(array_values(array_unique($list)), -10))
            : implode(' → ', array_slice($list, -20));
    }
    $value = is_scalar($value) ? trim((string) $value) : '';
    if ($value === '') {
        return '';
    }
    if (str_ends_with($name, 'landing_page')) {
        return attribution_url($value, true);
    }
    if (str_ends_with($name, 'referrer')) {
        $url = attribution_url($value);
        return $url !== '' && !attribution_internal((string) parse_url($url, PHP_URL_HOST)) ? $url : '';
    }
    if (str_ends_with($name, '_seen')) {
        return preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?$/', $value) ? $value : '';
    }
    if (in_array($name, ['visits', 'engaged_seconds', 'pages_viewed'], true)) {
        return ctype_digit($value) ? (string) min((int) $value, (int) str_repeat('9', attribution_fields()[$name])) : '';
    }
    if ($name === 'device') {
        return in_array($value, ['mobile', 'tablet', 'desktop'], true) ? $value : '';
    }
    $value = attribution_text($value);
    return str_contains($value, '@') ? '' : $value;
}

/**
 * Attribution values, checked: only the allow-listed names, cleaned and capped.
 * Without JavaScript nothing is posted, so the form page's own address
 * ($referer) still gives the tags and click ids it was opened with.
 *
 * @return array<string, string> only the non-empty values
 */
function attribution_clean(array $values, string $referer = ''): array
{
    $clean = [];
    foreach (attribution_fields() as $name => $max) {
        $clean[$name] = mb_substr(attribution_value($name, $values[$name] ?? ''), 0, $max, 'UTF-8');
    }
    $clean = array_filter($clean, 'strlen');
    $touch = array_flip(attribution_touch());
    if ($referer !== '' && !array_intersect_key($clean, $touch)) {
        parse_str((string) parse_url($referer, PHP_URL_QUERY), $query);
        foreach (array_keys($touch) as $name) {
            $clean[$name] = mb_substr(attribution_value($name, $query[$name] ?? ''), 0, 200, 'UTF-8');
        }
        $clean = array_filter($clean, 'strlen');
        if (array_intersect_key($clean, $touch)) {
            $clean += ['landing_page' => attribution_url($referer, true), 'last_seen' => gmdate('Y-m-d H:i')];
        }
    }
    return array_filter($clean, 'strlen');
}

/** The page the form was sent from: the browser's Referer, with its query ('' when unknown). */
function attribution_form_page(): string
{
    return attribution_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), true);
}

/**
 * The post with its attribution worked out: the "attribution" JSON becomes the
 * clean plain fields, the standard's eleven and the derived values (channel,
 * platform, intent score). The raw JSON and any attribution or derived name
 * posted on its own are dropped first, so a forged plain field never wins.
 */
function attribution_posted(array $posted): array
{
    $json = isset($posted['attribution']) && is_string($posted['attribution'])
        ? json_decode($posted['attribution'], true) : null;
    foreach (array_keys(['attribution' => 1] + attribution_fields() + attribution_standard() + attribution_columns()) as $name) {
        unset($posted[$name]);
    }
    $page  = attribution_form_page();
    $clean = attribution_clean(is_array($json) ? $json : [], $page);
    return $posted + attribution_values($clean, $page) + attribution_derived($clean, attribution_message($posted)) + $clean;
}

/** The site's time zone (SITE_TIMEZONE in .env; an unknown zone falls back to UTC). */
function attribution_zone(): DateTimeZone
{
    try {
        return new DateTimeZone((string) env('SITE_TIMEZONE', 'Australia/Sydney'));
    } catch (Throwable $e) {
        return new DateTimeZone('UTC');
    }
}

/** A timestamp in the site's time zone, in a date() format. */
function attribution_date(string $format, int $time): string
{
    return (new DateTimeImmutable('@' . $time))->setTimezone(attribution_zone())->format($format);
}

/** A UTC "YYYY-MM-DD HH:MM" time (or a date alone) as a timestamp; 0 when it is not one. */
function attribution_time(string $utc): int
{
    $zone = new DateTimeZone('UTC');
    $date = DateTimeImmutable::createFromFormat('Y-m-d H:i|', $utc, $zone)
        ?: DateTimeImmutable::createFromFormat('Y-m-d|', $utc, $zone);
    return $date ? $date->getTimestamp() : 0;
}

/**
 * The two touches of a clean attribution: ['first' => touch, 'last' => touch],
 * each with utm_*, the click ids, referrer, landing and time; 'last' is the
 * first touch when there is no later one. Empty without script data.
 */
function attribution_visits(array $a): array
{
    $visits = ['first' => [], 'last' => []];
    foreach (attribution_touch() as $name) {
        foreach (['last' => $name, 'first' => 'first_' . str_replace('utm_', '', $name)] as $which => $key) {
            if (isset($a[$key])) {
                $visits[$which][$name] = $a[$key];
            }
        }
    }
    foreach (['referrer' => 'referrer', 'landing' => 'landing_page', 'time' => 'seen'] as $key => $name) {
        foreach (['last' => $key === 'time' ? 'last_seen' : $name, 'first' => 'first_' . $name] as $which => $field) {
            if (isset($a[$field])) {
                $visits[$which][$key] = $a[$field];
            }
        }
    }
    $visits['last'] = isset($a['last_seen']) ? $visits['last'] : $visits['first'];
    return $visits;
}

/**
 * The channel rules (the company standard), checked in order, first match wins:
 * 1 Paid Search (gclid, gbraid, wbraid or msclkid, or utm_medium cpc or ppc),
 * 2 Paid Social (fbclid, ttclid or li_fat_id, or utm_medium paid_social),
 * 3 Email (utm_medium email), 4 AI Assistant, 5 Organic Search, 6 Organic
 * Social (the referrer's host: config ai_hosts, search_hosts, social_hosts),
 * 7 Other campaign (any other UTM), 8 Referral (any other referrer), 9 Direct.
 * The platform: the click id's ad platform (config platforms), the assistant,
 * or the other campaign's source. attribution.js has the same rules.
 *
 * @return array{channel: string, platform: string, label: string} label: "Paid Search (Google Ads)"
 */
function attribution_channel(array $v): array
{
    $c      = attribution_config();
    $medium = strtolower(str_replace(['-', ' '], '_', (string) ($v['utm_medium'] ?? '')));
    $host   = strtolower((string) parse_url((string) ($v['referrer'] ?? ''), PHP_URL_HOST));
    $click  = static function (array $ids) use ($v, $c): ?string {
        foreach ($ids as $id) {
            if (!empty($v[$id])) {
                return (string) ($c['platforms'][$id] ?? '');
            }
        }
        return null;
    };
    $ai = '';
    foreach ((array) $c['ai_hosts'] as $site => $name) {
        $ai = $ai === '' && attribution_host_is($host, [$site]) ? (string) $name : $ai;
    }
    $search = $click(['gclid', 'gbraid', 'wbraid', 'msclkid']);
    $social = $click(['fbclid', 'ttclid', 'li_fat_id']);
    $rules  = [
        ['Paid Search', $search !== null || in_array($medium, ['cpc', 'ppc'], true), (string) $search],
        ['Paid Social', $social !== null || $medium === 'paid_social', (string) $social],
        ['Email', $medium === 'email', ''],
        ['AI Assistant', $ai !== '', $ai],
        ['Organic Search', attribution_host_is($host, (array) $c['search_hosts']), ''],
        ['Organic Social', attribution_host_is($host, (array) $c['social_hosts']), ''],
        ['Other campaign', (bool) preg_grep('/^utm_/', array_keys(array_filter($v, 'strlen'))), (string) ($v['utm_source'] ?? '')],
        ['Referral', $host !== '', ''],
        ['Direct', true, ''],
    ];
    foreach ($rules as [$channel, $match, $platform]) {
        if ($match) {
            break;
        }
    }
    return [
        'channel'  => $channel,
        'platform' => $platform,
        'label'    => $channel . ($platform !== '' ? ' (' . $platform . ')' : ''),
    ];
}

/** The visitor's message, for the intent score: the first of config message_fields the form posted. */
function attribution_message(array $posted): string
{
    foreach ((array) attribution_config()['message_fields'] as $name) {
        if (isset($posted[$name]) && is_scalar($posted[$name]) && trim((string) $posted[$name]) !== '') {
            return trim((string) $posted[$name]);
        }
    }
    return '';
}

/**
 * The intent score, 0 to 100: how ready the visitor is to buy. It starts at 0,
 * adds config intent_weights for engaged time (2 to 5 minutes, over 5), pages
 * viewed (3 to 5, 6 or more), the visit (2nd, 3rd or later) and the message
 * (over 100 characters; one of config intent_words, any case), capped at 100.
 * attribution.js scores the same.
 */
function attribution_intent(array $a, string $message): int
{
    $c       = attribution_config();
    $w       = static fn($k) => (int) ($c['intent_weights'][$k] ?? 0);
    $engaged = (int) ($a['engaged_seconds'] ?? 0);
    $pages   = (int) ($a['pages_viewed'] ?? 0);
    $visits  = (int) ($a['visits'] ?? 1);
    $score   = $engaged > 300 ? $w('engaged_over_5_min') : ($engaged >= 120 ? $w('engaged_2_5_min') : 0);
    $score  += $pages >= 6 ? $w('pages_6_plus') : ($pages >= 3 ? $w('pages_3_5') : 0);
    $score  += $visits >= 3 ? $w('visit_3_plus') : ($visits === 2 ? $w('visit_2') : 0);
    $score  += mb_strlen($message, 'UTF-8') > 100 ? $w('message_over_100') : 0;
    foreach ((array) $c['intent_words'] as $word) {
        if ((string) $word !== '' && mb_stripos($message, (string) $word, 0, 'UTF-8') !== false) {
            $score += $w('message_timing_budget');
            break;
        }
    }
    return max(0, min(100, $score));
}

/** The derived values: lead_channel and lead_platform (with script data) and intent_score. */
function attribution_derived(array $a, string $message): array
{
    $out = ['intent_score' => (string) attribution_intent($a, $message)];
    if (isset($a['last_seen']) || isset($a['first_seen'])) {
        $ch  = attribution_channel(attribution_visits($a)['last']);
        $out = ['lead_channel' => $ch['channel'], 'lead_platform' => $ch['platform']] + $out;
    }
    return array_filter($out, 'strlen');
}

/**
 * The eleven standard values of a clean attribution. Lead Source and First
 * Touch Source: the channel label; Google Ads Campaign ID: gad_campaignid,
 * else utm_id, else a numeric utm_campaign; dates YYYY-MM-DD in the site's time
 * zone; an empty value "none"; no page-script data: Lead Source "Not recorded".
 *
 * @return array<string, string> posted name => value, in the standard's order
 */
function attribution_values(array $a, string $page): array
{
    $visits   = attribution_visits($a);
    $first    = $visits['first'];
    $last     = $visits['last'];
    $campaign = $last['gad_campaignid'] ?? $last['utm_id']
        ?? (preg_match('/^\d+$/', $last['utm_campaign'] ?? '') ? $last['utm_campaign'] : '');
    $date     = static function ($utc): string {
        $t = attribution_time((string) $utc);
        return $t ? attribution_date('Y-m-d', $t) : '';
    };
    $values = [
        'lead_source'              => $last ? attribution_channel($last)['label'] : 'Not recorded',
        'google_ads_campaign_id'   => $campaign,
        'google_click_id'          => $last['gclid'] ?? '',
        'landing_page'             => $last['landing'] ?? '',
        'referrer'                 => $last['referrer'] ?? '',
        'lead_source_date'         => $date($last['time'] ?? ''),
        'form_submitted_from'      => $page,
        'first_touch_source'       => $first ? attribution_channel($first)['label'] : '',
        'first_visit_date'         => $date($first['time'] ?? ''),
        'first_touch_landing_page' => $first['landing'] ?? '',
        'first_touch_referrer'     => $first['referrer'] ?? '',
    ];
    return array_map(static fn($v) => trim((string) $v) === '' ? 'none' : (string) $v, $values);
}

/**
 * A value made safe for a spreadsheet: a leading = + - @ tab or return would run
 * as a formula when a CSV or CRM export is opened, so it gets an apostrophe.
 */
function attribution_csv_safe(string $value): string
{
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

/**
 * The lead record: the standard's eleven ("none" when empty), then the columns,
 * flat and CSV-safe, from the post attribution_posted() worked out.
 *
 * @return array<string, string> posted name => value
 */
function attribution_record(array $posted): array
{
    $standard = attribution_standard();
    $out      = [];
    foreach (array_keys($standard + attribution_columns()) as $name) {
        $value      = is_scalar($posted[$name] ?? null) ? trim((string) $posted[$name]) : '';
        $out[$name] = attribution_csv_safe($value === '' && isset($standard[$name]) ? 'none' : $value);
    }
    return $out;
}

/**
 * The browser script's settings (window.lpAttributionConfig): storage days,
 * consent mode, the thank-you page, the site name (left out of page names) and
 * the same lists and weights the server uses.
 */
function attribution_script_config(int $days, string $consent, string $thankYou, string $siteName): array
{
    $c = attribution_config();
    return [
        'days'               => $days,
        'consent'            => $consent,
        'thankYou'           => $thankYou,
        'siteName'           => $siteName,
        'pageNames'          => (object) $c['page_names'],
        'referralExclusions' => array_values((array) $c['referral_exclusions']),
        'clickNames'         => (object) $c['click_names'],
        'platforms'          => (object) $c['platforms'],
        'aiHosts'            => (object) $c['ai_hosts'],
        'searchHosts'        => array_values((array) $c['search_hosts']),
        'socialHosts'        => array_values((array) $c['social_hosts']),
        'weights'            => (object) $c['intent_weights'],
        'words'              => array_values((array) $c['intent_words']),
        'messageFields'      => array_values((array) $c['message_fields']),
    ];
}
