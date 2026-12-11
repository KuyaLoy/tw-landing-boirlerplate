<?php
/**
 * config/lead-email.php
 * ─────────────────────
 * The lead email's attribution, in the company standard's format (ported from
 * the convert-to-wordpress kit, assets/theme/includes/forms-lead-email.php):
 *
 *   HOT LEAD · Intent 45/100                  attribution_header(), first line
 *   Where this lead came from                  Source, Campaign, Keyword, Ad,
 *                                              Landing page, Referral URL, First visit
 *   What they did                              visits · engaged · pages, Path, Device,
 *                                              Clicked, Sent from, Previous enquiry
 *
 * Each row only when it has a value. partials/form.php puts them in the email;
 * the values come from config/attribution.php.
 */

if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

/** The header line: the label of the highest config intent_labels threshold the score reaches, and the score. */
function attribution_header(int $score): string
{
    $labels = (array) attribution_config()['intent_labels'];
    krsort($labels);
    foreach ($labels as $min => $name) {
        if ($score >= (int) $min) {
            return $name . ' · Intent ' . $score . '/100';
        }
    }
    return 'Intent ' . $score . '/100';
}

/** Engaged time in words: "45s", "6m 40s", "1h 5m". */
function attribution_duration(int $seconds): string
{
    $seconds = max(0, $seconds);
    if ($seconds >= 3600) {
        return intdiv($seconds, 3600) . 'h ' . intdiv($seconds % 3600, 60) . 'm';
    }
    return $seconds >= 60 ? intdiv($seconds, 60) . 'm ' . ($seconds % 60) . 's' : $seconds . 's';
}

/**
 * "Sent from": the page's name, the form's name and the site time, e.g.
 * "Contact page (Lead form) · Tue 9 Dec, 2:14 pm". The page's name comes from
 * the browser (sent_page), else the address's last part, else "Home".
 */
function attribution_sent_from(array $a, string $page, string $form, int $time): string
{
    $name = $a['sent_page'] ?? '';
    if ($name === '') {
        $slug = basename((string) parse_url($page, PHP_URL_PATH));
        $name = $slug !== '' ? ucfirst(str_replace(['-', '_'], ' ', $slug)) : 'Home';
    }
    $form = trim($form);
    $form = $form !== '' && !preg_match('/\bform$/i', $form) ? $form . ' form' : $form;
    return $name . (preg_match('/\bpage$/i', $name) ? '' : ' page') . ($form !== '' ? ' (' . $form . ')' : '')
        . ' · ' . attribution_date('D j M, g:i a', $time);
}

/** "26 Nov (12 days ago)": a time's date in the site time zone and how many calendar days before $now. */
function attribution_days_ago(int $t, int $now): string
{
    $day  = static fn($x) => (new DateTimeImmutable('@' . $x))->setTimezone(attribution_zone())->setTime(0, 0);
    $days = (int) $day($t)->diff($day($now))->days;
    $ago  = $days === 0 ? 'today' : ($days === 1 ? 'yesterday' : $days . ' days ago');
    return attribution_date('j M', $t) . ' (' . $ago . ')';
}

/** HTML-escape for the email. */
function attribution_h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * The landing page as the email shows it: a link only when it is on this site
 * (a posted address can name any site, and staff trust links in their own
 * lead email), else the address as text. Escaped HTML.
 */
function attribution_link(string $url, string $brand): string
{
    $text = attribution_h($url);
    if (!preg_match('#^https?://#i', $url) || !attribution_internal((string) parse_url($url, PHP_URL_HOST), true)) {
        return $text;
    }
    return '<a href="' . $text . '" style="color:' . attribution_h($brand) . ';">' . $text . '</a>';
}

/**
 * The two sections' rows: ['where' => [[label, text, html?], ...], 'did' => [...]];
 * a row with an empty label is a line on its own. Without the page script's
 * data, "where" says "Not recorded" once and "did" keeps Sent from.
 *
 * @param array<string, string> $a clean attribution (attribution_clean())
 */
function attribution_lines(array $a, string $page, string $form, string $brand, ?int $now = null): array
{
    $now   = $now ?? time();
    $where = [];
    $did   = [];
    if (isset($a['last_seen']) || isset($a['first_seen'])) {
        $touch   = attribution_visits($a);
        $last    = $touch['last'];
        $ch      = attribution_channel($last);
        $where[] = ['Source', $ch['label']];
        $where[] = ['Campaign', $last['utm_campaign'] ?? ''];
        $where[] = ['Keyword', $last['utm_term'] ?? ''];
        $where[] = ['Ad', str_starts_with($ch['channel'], 'Paid') ? $last['utm_content'] ?? '' : ''];
        $where[] = ['Landing page', $last['landing'] ?? '', attribution_link($last['landing'] ?? '', $brand)];
        $where[] = ['Referral URL', $last['referrer'] ?? ''];
        $first   = attribution_time($touch['first']['time'] ?? '');
        if ($first && ($touch['first']['time'] ?? '') !== ($last['time'] ?? '')) {
            $where[] = ['First visit', attribution_days_ago($first, $now) . ' via ' . attribution_channel($touch['first'])['label']];
        }
        $visits  = max(1, (int) ($a['visits'] ?? 1));
        $pages   = (int) ($a['pages_viewed'] ?? 0);
        $summary = [$visits . ($visits === 1 ? ' visit' : ' visits')];
        if (isset($a['engaged_seconds'])) {
            $summary[] = attribution_duration((int) $a['engaged_seconds']) . ' engaged';
        }
        if ($pages) {
            $summary[] = $pages . ($pages === 1 ? ' page' : ' pages');
        }
        $did[] = ['', implode(' · ', $summary)];
        $path  = ($a['page_path'] ?? '') !== '' ? explode(' → ', $a['page_path']) : [];
        $more  = max($pages, count($path)) - 6;
        $did[] = ['Path', $path ? implode(' → ', array_slice($path, 0, 6)) . ($more > 0 ? ' +' . $more . ' more' : '') : ''];
        $did[] = ['Device', ucfirst($a['device'] ?? '')];
        $did[] = ['Clicked', $a['clicks'] ?? ''];
    } else {
        $where[] = ['', "Not recorded (the visitor's browser did not run the page script)."];
    }
    $did[]  = ['Sent from', attribution_sent_from($a, $page, $form, $now)];
    $before = array_filter(array_map('attribution_time', explode(', ', $a['previous_enquiries'] ?? '')));
    $did[]  = [count($before) > 1 ? 'Previous enquiries' : 'Previous enquiry',
               implode(', ', array_map(static fn($x) => attribution_date('j M', $x), $before))];
    $filled = static fn($rows) => array_values(array_filter($rows, static fn($r) => $r[1] !== ''));
    return ['where' => $filled($where), 'did' => $filled($did)];
}

/**
 * The lead email's two sections. HTML: a title row in the brand colour (its
 * text black or white, whichever reads better) over label and value rows in
 * the details table's style. Plain text: "— Title —" and "Label: value" lines.
 */
function attribution_sections(array $lines, bool $html, string $brand): string
{
    $sections = ['Where this lead came from' => $lines['where'], 'What they did' => $lines['did']];
    if (!$html) {
        $out = [];
        foreach ($sections as $head => $rows) {
            $out[] = ($out ? "\n" : '') . '— ' . $head . ' —';
            foreach ($rows as $row) {
                $out[] = ($row[0] !== '' ? $row[0] . ': ' : '') . $row[1];
            }
        }
        return implode("\n", $out);
    }
    $cell       = 'padding:10px;border:1px solid #dddddd;';
    [$bg, $ink] = attribution_title_colours($brand);
    $body       = '';
    foreach ($sections as $head => $rows) {
        $body .= '<tr><td colspan="2" style="' . $cell . 'background-color:' . $bg . ';border-color:' . $bg . ';color:'
               . $ink . ';font-weight:bold;">' . attribution_h($head) . '</td></tr>';
        foreach ($rows as $row) {
            $value = $row[2] ?? attribution_h($row[1]); // A third value is the row's HTML (a link), already escaped.
            $body .= $row[0] === ''
                ? '<tr><td colspan="2" valign="top" style="' . $cell . 'background-color:#ffffff;font-weight:bold;">' . $value . '</td></tr>'
                : '<tr><td width="38%" valign="top" style="' . $cell . 'background-color:#fafafa;font-weight:bold;">'
                  . attribution_h($row[0]) . ':</td><td valign="top" style="' . $cell
                  . 'background-color:#ffffff;word-break:break-word;">' . $value . '</td></tr>';
        }
    }
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"'
         . ' style="border-collapse:collapse;font-size:14px;line-height:1.4;margin-top:16px;">' . $body . '</table>';
}

/**
 * The title row's colours: the brand colour, and #1a1a1a or #ffffff on it,
 * whichever has the higher contrast (WCAG relative luminance). Not a #rgb or
 * #rrggbb colour: #1a1a1a with white.
 *
 * @return string[] [background, text]
 */
function attribution_title_colours(string $brand): array
{
    $hex = ltrim(trim($brand), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
        return ['#1a1a1a', '#ffffff'];
    }
    $lum = 0.0;
    foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
        $c    = hexdec(substr($hex, $i * 2, 2)) / 255;
        $lum += $weight * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
    }
    $dark  = ($lum + 0.05) / (0.0103 + 0.05); // #1a1a1a's luminance is 0.0103
    $light = 1.05 / ($lum + 0.05);
    return ['#' . strtolower($hex), $dark >= $light ? '#1a1a1a' : '#ffffff'];
}
