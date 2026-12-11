<?php
/**
 * config/autoreply.php
 * ────────────────────
 * The auto-reply to the visitor (the company standard: every lead form sends
 * one), in the lead email's house style: the logo on top, "Hi <name>," (at
 * most 40 characters; the name never goes in the subject), the thank-you line,
 * the client's phone and email, the value blocks, the sign-off and the agency
 * badge at the bottom. Each value block is left out when it has nothing to
 * show: the rating as text with a reviews link (no widget: an email runs no
 * script), up to 4 service links, up to 2 next-step links.
 *
 * Settings: $autoreply and $email_* in config/config.php. partials/form.php
 * sends it after the lead email (same transport); a failure is only logged.
 * The lead email's footer shows the same badge (autoreply_badge()).
 */

if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

/** A web address for a link (http or https), or '' when it is not one. */
function autoreply_url(string $url): string
{
    $url = trim($url);
    return preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

/**
 * A block of links under a bold heading. Rows without a text or a web address
 * are left out; at most $max rows are read.
 *
 * @param array<int, array{0:string,1:string}> $links [text, address] pairs
 * @return string '' when no link is left
 */
function autoreply_links(string $head, array $links, int $max, bool $html, string $brand): string
{
    $rows = [];
    foreach (array_slice($links, 0, $max) as $link) {
        $text = trim((string) (is_array($link) ? ($link[0] ?? '') : ''));
        $url  = autoreply_url((string) (is_array($link) ? ($link[1] ?? '') : ''));
        if ($text !== '' && $url !== '') {
            $rows[] = $html
                ? '<a href="' . attribution_h($url) . '" style="color:' . attribution_h($brand) . ';">' . attribution_h($text) . '</a>'
                : $text . ': ' . $url;
        }
    }
    if (!$rows) {
        return '';
    }
    if (!$html) {
        return $head . "\n" . implode("\n", $rows);
    }
    return '<p style="margin:0 0 15px;font-size:14px;line-height:1.5;"><strong>' . attribution_h($head) . '</strong><br>'
         . implode('<br>', $rows) . '</p>';
}

/** The rating as plain text ("Rated 4.9 on Google") and "Read our reviews" linked; either may be empty. */
function autoreply_rating(string $rating, string $reviews, bool $html, string $brand): string
{
    $rating = trim($rating);
    $link   = autoreply_url($reviews);
    if ($rating === '' && $link === '') {
        return '';
    }
    $sep = $rating !== '' && $link !== '' ? ' · ' : '';
    if (!$html) {
        return $rating . $sep . ($link !== '' ? 'Read our reviews: ' . $link : '');
    }
    $a = $link !== '' ? '<a href="' . attribution_h($link) . '" style="color:' . attribution_h($brand) . ';">Read our reviews</a>' : '';
    return '<p style="margin:0 0 15px;font-size:14px;line-height:1.5;">' . attribution_h($rating) . $sep . $a . '</p>';
}

/**
 * The agency badge: the image linked, or the alt text linked when no image is
 * set. Hidden only with 'hide' (the client asked) or without a link.
 *
 * @param array{src?:string, link?:string, alt?:string, hide?:bool} $badge
 */
function autoreply_badge(array $badge, bool $html): string
{
    $link = autoreply_url((string) ($badge['link'] ?? ''));
    $src  = autoreply_url((string) ($badge['src'] ?? ''));
    $alt  = trim((string) ($badge['alt'] ?? ''));
    if (!empty($badge['hide']) || $link === '' || ($src === '' && $alt === '')) {
        return '';
    }
    if (!$html) {
        return ($alt !== '' ? $alt . ': ' : '') . $link;
    }
    $inner = $src !== ''
        ? '<img src="' . attribution_h($src) . '" width="120" alt="' . attribution_h($alt) . '" style="display:block;margin:0 auto;'
          . 'border:0;outline:none;width:120px;height:auto;color:#777777;font-size:12px;">'
        : attribution_h($alt);
    return '<a href="' . attribution_h($link) . '" target="_blank" style="color:#777777;text-decoration:none;">' . $inner . '</a>';
}

/**
 * The auto-reply: subject, HTML and plain text.
 *
 * @param array{site:string, site_url:string, logo:string, brand:string, name:string, phone:string, email:string,
 *              settings:array} $s
 * @return array{subject:string, html:string, text:string}
 */
function autoreply_email(array $s): array
{
    $cfg   = $s['settings'];
    $brand = $s['brand'];
    $site  = $s['site'] !== '' ? $s['site'] : 'us';
    $name  = mb_substr(trim(attribution_text($s['name'])), 0, 40, 'UTF-8');
    $tel   = (string) preg_replace('/[^0-9+]/', '', $s['phone']);
    $phone = $tel !== '' ? trim($s['phone']) : '';
    $email = filter_var(trim($s['email']), FILTER_VALIDATE_EMAIL) ? trim($s['email']) : '';
    $h     = 'attribution_h';
    $link  = 'color:' . $h($brand) . ';';

    // Never the visitor's name: the template has no name placeholder.
    $subject = str_replace('{site}', $site, (string) ($cfg['subject'] ?? 'Thank you for contacting {site}'));

    $reach     = [];
    $reachHtml = [];
    if ($phone !== '') {
        $reach[]     = 'call ' . $phone;
        $reachHtml[] = 'call <a href="tel:' . $h($tel) . '" style="' . $link . 'font-weight:bold;text-decoration:none;">' . $h($phone) . '</a>';
    }
    if ($email !== '') {
        $reach[]     = 'email ' . $email;
        $reachHtml[] = 'email <a href="mailto:' . $h($email) . '" style="' . $link . '">' . $h($email) . '</a>';
    }
    $blocks = [
        'rating'   => [autoreply_rating((string) ($cfg['rating'] ?? ''), (string) ($cfg['reviews_url'] ?? ''), true, $brand),
                       autoreply_rating((string) ($cfg['rating'] ?? ''), (string) ($cfg['reviews_url'] ?? ''), false, $brand)],
        'services' => [autoreply_links('Our services', (array) ($cfg['services'] ?? []), 4, true, $brand),
                       autoreply_links('Our services', (array) ($cfg['services'] ?? []), 4, false, $brand)],
        'next'     => [autoreply_links('Next steps', (array) ($cfg['next_steps'] ?? []), 2, true, $brand),
                       autoreply_links('Next steps', (array) ($cfg['next_steps'] ?? []), 2, false, $brand)],
    ];
    $badge     = autoreply_badge((array) ($cfg['badge'] ?? []), true);
    $badgeText = autoreply_badge((array) ($cfg['badge'] ?? []), false);
    $greeting  = 'Hi ' . ($name !== '' ? $name : 'there') . ',';
    $thanks    = 'Thank you for contacting ' . $site . '. We have received your message and will be in touch soon.';
    $siteUrl   = autoreply_url($s['site_url']);
    $logo      = autoreply_url($s['logo']);
    $year      = attribution_date('Y', time());

    $text = $greeting . "\n\n" . $thanks . "\n";
    if ($reach) {
        $text .= "\nIf you need us sooner, " . implode(' or ', $reach) . ".\n";
    }
    foreach ($blocks as [, $plain]) {
        $text .= $plain !== '' ? "\n" . $plain . "\n" : '';
    }
    $text .= "\nKind regards,\n" . $s['site'] . "\n" . ($siteUrl !== '' ? $siteUrl . "\n" : '');
    $text .= $badgeText !== '' ? "\n--\n" . $badgeText . "\n" : '';

    $reachP   = $reachHtml ? '<p style="margin:0 0 20px;font-size:14px;line-height:1.5;">If you need us sooner, '
              . implode(' or ', $reachHtml) . '.</p>' : '';
    $blocksH  = implode('', array_column($blocks, 0));
    $logoHtml = $logo !== ''
        ? '<img src="' . $h($logo) . '" alt="' . $h($s['site']) . '" width="175" style="display:block;border:0;outline:none;'
          . 'width:175px;max-width:100%;height:auto;color:#ffffff;font-size:16px;font-weight:bold;">'
        : '<span style="color:#ffffff;font-size:18px;font-weight:bold;">' . $h($s['site']) . '</span>';
    $logoHtml = $siteUrl !== '' ? '<a href="' . $h($siteUrl) . '" target="_blank" style="text-decoration:none;">' . $logoHtml . '</a>' : $logoHtml;
    $signUrl  = $siteUrl !== '' ? '<br><a href="' . $h($siteUrl) . '" target="_blank" style="' . $link . '">' . $h($siteUrl) . '</a>' : '';
    $badgeRow = $badge !== '' ? '<div style="margin:0 0 12px;">' . $badge . '</div>' : '';

    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $h($subject) . '</title></head>'
        . '<body style="margin:0;padding:0;background-color:#f4f4f4;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f4f4;padding:20px 0;">'
        . '<tr><td align="center"><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"'
        . ' style="width:100%;max-width:600px;background-color:#ffffff;border-collapse:collapse;font-family:Arial,Helvetica,sans-serif;color:#333333;">'
        . '<tr><td align="center" style="padding:20px;background-color:' . $h($brand) . ';">' . $logoHtml . '</td></tr>'
        . '<tr><td style="padding:20px 20px 0 20px;">'
        . '<p style="margin:0 0 15px;font-size:16px;line-height:1.5;"><strong>' . $h($greeting) . '</strong></p>'
        . '<p style="margin:0 0 15px;font-size:14px;line-height:1.5;">' . $h($thanks) . '</p>'
        . $reachP . $blocksH
        . '</td></tr>'
        . '<tr><td style="padding:0 20px 20px 20px;"><p style="margin:0;font-size:14px;line-height:1.5;">Kind regards,<br>'
        . '<strong>' . $h($s['site']) . '</strong>' . $signUrl . '</p></td></tr>'
        . '<tr><td align="center" style="padding:20px;background-color:#f9f9f9;font-size:12px;line-height:1.5;color:#777777;">'
        . $badgeRow . '&copy; ' . $h($year) . ' ' . $h($s['site']) . '. All rights reserved.</td></tr>'
        . '</table></td></tr></table></body></html>';

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}
