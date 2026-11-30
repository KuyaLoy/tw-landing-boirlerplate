<?php
/**
 * config/tracking.php
 * ───────────────────
 * Google Tag Manager, GA4 and Meta Pixel, driven by .env. Nothing loads while
 * the IDs are empty (config.php checks their format, so a bad value never
 * reaches the page).
 *
 *   GTM_ID=GTM-XXXXXXX     preferred: GA4, Ads and Meta tags live in GTM
 *   GA4_ID=G-XXXXXXXXXX    only when there is no GTM (direct gtag.js)
 *   META_PIXEL_ID=123...   the base pixel + PageView, when not added in GTM
 *
 * Don't set GA4_ID or META_PIXEL_ID when the same tags are already in the GTM
 * container: they would count every page view twice.
 *
 * The conversion: after a form is sent, the thank-you page pushes one
 * `generate_lead` event to the dataLayer (assets/js/source/attribution.js),
 * and calls gtag('event', 'generate_lead') and fbq('track', 'Lead') when those
 * are loaded here. A refresh or a direct visit to the thank-you page pushes
 * nothing.
 */

if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

/** Print the <head> tags. Called from partials/header.php. */
function tracking_head(): void
{
    global $gtm_id, $ga4_id, $meta_pixel_id;

    if ($gtm_id !== '') {
        $id = htmlspecialchars($gtm_id, ENT_QUOTES, 'UTF-8');
        echo "<!-- Google Tag Manager -->\n";
        echo "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});"
           . "var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;"
           . "j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);"
           . "})(window,document,'script','dataLayer','{$id}');</script>\n";
    } elseif ($ga4_id !== '') {
        $id = htmlspecialchars($ga4_id, ENT_QUOTES, 'UTF-8');
        echo "<!-- Google tag (GA4) -->\n";
        echo "<script async src=\"https://www.googletagmanager.com/gtag/js?id={$id}\"></script>\n";
        echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}"
           . "gtag('js',new Date());gtag('config','{$id}');</script>\n";
    }

    if ($meta_pixel_id !== '') {
        $id = htmlspecialchars($meta_pixel_id, ENT_QUOTES, 'UTF-8');
        echo "<!-- Meta Pixel -->\n";
        echo "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?"
           . "n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;"
           . "n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];"
           . "s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');"
           . "fbq('init','{$id}');fbq('track','PageView');</script>\n";
    }
}

/** Print the tags that go right after <body>. */
function tracking_body(): void
{
    global $gtm_id, $meta_pixel_id;

    if ($gtm_id !== '') {
        $id = htmlspecialchars($gtm_id, ENT_QUOTES, 'UTF-8');
        echo "<!-- Google Tag Manager (noscript) -->\n";
        echo "<noscript><iframe src=\"https://www.googletagmanager.com/ns.html?id={$id}\" height=\"0\" width=\"0\" "
           . "style=\"display:none;visibility:hidden\"></iframe></noscript>\n";
    }
    if ($meta_pixel_id !== '') {
        $id = htmlspecialchars($meta_pixel_id, ENT_QUOTES, 'UTF-8');
        echo "<noscript><img height=\"1\" width=\"1\" style=\"display:none\" alt=\"\" "
           . "src=\"https://www.facebook.com/tr?id={$id}&amp;ev=PageView&amp;noscript=1\"></noscript>\n";
    }
}
