<?php
/**
 * config/attribution.php
 * ──────────────────────
 * Where each lead came from: the company's 11-field attribution standard,
 * ported from the convert-to-wordpress kit (references/forms-email.md) to plain
 * PHP. Keep the labels, names and order in step with that standard.
 *
 * assets/js/source/attribution.js keeps two visits in the browser (the first
 * visit and the latest campaign visit; first party, nothing is sent until the
 * visitor sends the form) and fills hidden fields on every form with
 * data-lead-form. Here the server checks those fields (allow-list, cleaned,
 * capped) and works out the 11 values that go into the lead email.
 * Reporting only: nothing here decides anything about a lead.
 *
 * Without JavaScript the form page's own address (the Referer) still gives the
 * campaign tags and click ids it was opened with.
 */

if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

/** The 11 standard fields, in order: posted name => label. */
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

/** Extra rows, shown only when present. */
function attribution_extras(): array
{
    return [
        'utm_source'     => 'UTM Source',
        'utm_medium'     => 'UTM Medium',
        'utm_campaign'   => 'UTM Campaign',
        'utm_term'       => 'UTM Term',
        'utm_content'    => 'UTM Content',
        'utm_id'         => 'UTM ID',
        'gad_campaignid' => 'Google Ads Campaign ID',
        'gclid'          => 'Google Click ID',
        'gbraid'         => 'Google gbraid',
        'wbraid'         => 'Google wbraid',
        'fbclid'         => 'Facebook Click ID',
        'msclkid'        => 'Microsoft Click ID',
    ];
}

/** Campaign tags and ad click ids, as they arrive in a link. */
function attribution_touch(): array
{
    return ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id',
            'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'gad_campaignid'];
}

/** The hidden fields the browser posts => maximum length. */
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
    return $fields + ['first_landing_page' => 1000, 'first_referrer' => 500, 'first_seen' => 16];
}

/**
 * An address as attribution keeps it: http(s), host and path; with $query the
 * query string too, minus any parameter whose value holds an "@" (an email
 * address never goes in). Never the fragment. '' when it isn't a web address.
 */
function attribution_url(string $url, bool $query = false): string
{
    $parts = parse_url(trim($url));
    if (!is_array($parts) || empty($parts['host'])
        || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
        return '';
    }
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
    $keep = [];
    if ($query && !empty($parts['query'])) {
        foreach (explode('&', $parts['query']) as $pair) {
            if ($pair !== '' && strpos(rawurldecode(str_replace('+', ' ', $pair)), '@') === false) {
                $keep[] = $pair;
            }
        }
    }
    $out = strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . $port
         . ($parts['path'] ?? '/') . ($keep ? '?' . implode('&', $keep) : '');
    // Printable characters only (it goes into an email).
    return preg_replace('/[^\x21-\x7E]/', '', $out);
}

/** Plain text: no tags, no control characters, single spaces. */
function attribution_text(string $value): string
{
    $value = strip_tags($value);
    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    return trim(preg_replace('/\s+/u', ' ', (string) $value));
}

/**
 * The posted attribution, checked: allow-listed names, scalar values, cleaned
 * and capped. Without JS nothing is posted, so the form page's own address
 * ($referer) still gives its campaign tags and click ids.
 *
 * @return array<string, string> only the non-empty values
 */
function attribution_clean(array $posted, string $referer = ''): array
{
    $clean = [];
    foreach (attribution_fields() as $name => $max) {
        $value = $posted[$name] ?? '';
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '') {
            continue;
        }
        if (substr($name, -12) === 'landing_page' || substr($name, -8) === 'referrer') {
            $value = attribution_url($value, substr($name, -12) === 'landing_page');
        } elseif (substr($name, -5) === '_seen') {
            $value = preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?$/', $value) ? $value : '';
        } else {
            $value = attribution_text($value);
        }
        $value = mb_substr($value, 0, $max, 'UTF-8');
        if ($value !== '') {
            $clean[$name] = $value;
        }
    }

    $touch = array_flip(attribution_touch());
    if ($referer !== '' && !array_intersect_key($clean, $touch)) {
        parse_str((string) parse_url($referer, PHP_URL_QUERY), $query);
        foreach (attribution_touch() as $name) {
            $value = isset($query[$name]) && is_scalar($query[$name]) ? attribution_text((string) $query[$name]) : '';
            if ($value !== '') {
                $clean[$name] = mb_substr($value, 0, 200, 'UTF-8');
            }
        }
        if (array_intersect_key($clean, $touch) && !isset($clean['landing_page'])) {
            $clean['landing_page'] = attribution_url($referer, true);
        }
    }
    return array_filter($clean, 'strlen');
}

/** The page the form was sent from (the browser's Referer), with its query. */
function attribution_form_page(): string
{
    return attribution_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), true);
}

/** The two visits from the checked fields. */
function attribution_visits(array $a): array
{
    $visits = ['first' => [], 'last' => []];
    foreach (attribution_touch() as $name) {
        $short = str_replace('utm_', '', $name);
        if (isset($a[$name])) {
            $visits['last'][$name] = $a[$name];
        }
        if (isset($a['first_' . $short])) {
            $visits['first'][$name] = $a['first_' . $short];
        }
    }
    foreach (['referrer' => 'referrer', 'landing' => 'landing_page', 'time' => 'seen'] as $key => $name) {
        $lastName = $key === 'time' ? 'last_seen' : $name;
        if (isset($a[$lastName])) {
            $visits['last'][$key] = $a[$lastName];
        }
        if (isset($a['first_' . $name])) {
            $visits['first'][$key] = $a['first_' . $name];
        }
    }
    return $visits;
}

/** A visit in words: Google Ads, Microsoft Ads, "source / medium", Facebook / Instagram, a search engine, "<site> (link)" or Direct. */
function attribution_source(array $visit): string
{
    foreach (['gclid', 'gbraid', 'wbraid', 'gad_campaignid'] as $name) {
        if (!empty($visit[$name])) {
            return 'Google Ads';
        }
    }
    if (!empty($visit['msclkid'])) {
        return 'Microsoft Ads';
    }
    if (!empty($visit['utm_source'])) {
        return $visit['utm_source'] . (!empty($visit['utm_medium']) ? ' / ' . $visit['utm_medium'] : '');
    }
    if (!empty($visit['fbclid'])) {
        return 'Facebook / Instagram';
    }
    if (!empty($visit['referrer'])) {
        $host = strtolower((string) parse_url($visit['referrer'], PHP_URL_HOST));
        $map  = ['google.' => 'Google search', 'bing.' => 'Bing search', 'yahoo.' => 'Yahoo search',
                 'duckduckgo.' => 'DuckDuckGo search'];
        foreach ($map as $needle => $label) {
            if (strpos($host, $needle) !== false) {
                return $label;
            }
        }
        return ($host !== '' ? (string) preg_replace('/^www\./', '', $host) : 'Another website') . ' (link)';
    }
    return 'Direct';
}

/** "YYYY-MM-DD HH:MM" UTC (or a date alone) => YYYY-MM-DD in the site's time zone. */
function attribution_date(string $stamp): string
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $stamp)) {
        return $stamp;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $stamp)) {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i', $stamp, new DateTimeZone('UTC'));
    if (!$dt) {
        return '';
    }
    try {
        $dt->setTimezone(new DateTimeZone((string) env('SITE_TIMEZONE', 'Australia/Sydney')));
    } catch (Throwable $e) {
        // unknown zone in .env: keep UTC
    }
    return $dt->format('Y-m-d');
}

/**
 * The 11 standard values plus the extra rows, as [label, value] pairs, in the
 * standard's order. An empty value is "none", never a dropped row.
 *
 * @return array<int, array{0:string,1:string}>
 */
function attribution_rows(array $posted): array
{
    $page   = attribution_form_page();
    $a      = attribution_clean($posted, $page);
    $visits = attribution_visits($a);
    $first  = $visits['first'];
    $last   = $visits['last'] ?: $first;

    $campaign = $last['gad_campaignid'] ?? $last['utm_id'] ?? '';
    if ($campaign === '' && preg_match('/^\d+$/', $last['utm_campaign'] ?? '')) {
        $campaign = $last['utm_campaign'];
    }
    $values = [
        'lead_source'              => $last ? attribution_source($last) : 'Not recorded',
        'google_ads_campaign_id'   => $campaign,
        'google_click_id'          => $last['gclid'] ?? '',
        'landing_page'             => $last['landing'] ?? '',
        'referrer'                 => $last['referrer'] ?? '',
        'lead_source_date'         => attribution_date($last['time'] ?? ''),
        'form_submitted_from'      => $page,
        'first_touch_source'       => $first ? attribution_source($first) : '',
        'first_visit_date'         => attribution_date($first['time'] ?? ''),
        'first_touch_landing_page' => $first['landing'] ?? '',
        'first_touch_referrer'     => $first['referrer'] ?? '',
    ];

    $rows = [];
    foreach (attribution_standard() as $name => $label) {
        $v      = trim((string) ($values[$name] ?? ''));
        $rows[] = [$label, $v !== '' ? $v : 'none'];
    }

    // Extra rows: the latest visit's tags (gclid / gad_campaignid are already
    // standard rows), then the first visit's where they differ.
    $firstRows = [];
    foreach (attribution_extras() as $name => $label) {
        if (isset($last[$name]) && !in_array($name, ['gclid', 'gad_campaignid'], true)) {
            $rows[] = [$label, $last[$name]];
        }
        if (isset($first[$name]) && ($last[$name] ?? null) !== $first[$name]) {
            $firstRows[] = ['First Touch ' . $label, $first[$name]];
        }
    }
    return array_merge($rows, $firstRows);
}
