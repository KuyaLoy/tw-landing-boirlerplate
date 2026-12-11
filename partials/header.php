<?php
if (!defined('LP_APP')) { http_response_code(403); exit; } // include only

// Read the form errors kept by a no-JS submit (config/forms.php) BEFORE any
// output: the session can only start while headers can still be sent.
if (function_exists('form_flash_take')) {
    form_flash_take();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <!-- Basic Meta Tags -->
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?php
  // Per-page robots + canonical. A page sets these BEFORE including this
  // partial, e.g. thankyou.php uses 'noindex, follow'.
  // Both used to be hardcoded, so EVERY page self-canonicalised to the site
  // root and the thank-you page was indexable — a duplicate-content signal and
  // a conversion page in search results.
  $robots    = isset($robots)    ? $robots    : 'index, follow';
  $canonical = isset($canonical) ? $canonical : $site_url;
  ?>
  <meta name="robots" content="<?= htmlspecialchars($robots, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="canonical" href="<?= htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') ?>">

  <?php
  // $site = the brand, $page_title = this page (set after requiring config.php).
  // Every value is escaped: a quote or "<" in a title can no longer break the tag.
  // Global values: {phone} and the like in the title or description become their value (plain text, then e()).
  $metaTitle = tokens(implode(' | ', array_filter([trim((string) $page_title), trim((string) $site)], 'strlen')), false);
  $metaDesc  = tokens((string) $description, false);
  $ogImage   = $site_url . 'ogimage.png';
  ?>
  <!-- Open Graph Meta Tags (for social sharing) -->
  <meta property="og:title" content="<?= e($metaTitle) ?>" />
  <meta property="og:description" content="<?= e($metaDesc) ?>" />
  <meta property="og:image" content="<?= e($ogImage) ?>" />
  <meta property="og:url" content="<?= e($canonical) ?>" />
  <meta property="og:image:width" content="1200" />
  <meta property="og:image:height" content="630" />
  <meta property="og:type" content="website" />
  <meta property="og:site_name" content="<?= e($site) ?>" />

  <!-- HTML Meta Tags -->
  <title><?= e($metaTitle) ?></title>
  <meta name="description" content="<?= e($metaDesc) ?>">
  <meta name="author" content="<?= e($site) ?>">

  <!-- Twitter Meta Tags -->
  <meta name="twitter:card" content="summary_large_image">
  <meta property="twitter:domain" content="<?= e($domain) ?>">
  <meta property="twitter:url" content="<?= e($canonical) ?>">
  <meta name="twitter:title" content="<?= e($metaTitle) ?>">
  <meta name="twitter:description" content="<?= e($metaDesc) ?>">
  <meta name="twitter:image" content="<?= e($ogImage) ?>">

  <?php
  // Structured data (LocalBusiness, FAQPage) from data/global-content.php.
  include __DIR__ . '/jsonld.php';

  // GTM / GA4 / Meta Pixel from .env; prints nothing while the IDs are empty.
  tracking_head();
  ?>

  <!-- Favicon and Touch Icons -->
  <link rel="icon" href="<?= $basePath ?>assets/images/favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="<?= $basePath ?>assets/images/favicon.svg">
  <link rel="icon" type="image/svg+xml" sizes="32x32" href="<?= $basePath ?>assets/images/favicon.svg">

  <!-- Preload the body weight (Manrope 400) so it's fetched in parallel with
       CSS, not after CSS parses. Add similar tags for any other weight that
       appears above the fold (e.g. Manrope-700.woff2 for the hero headline).
       Preloading every weight is worse than preloading nothing — only the
       above-fold ones are worth the extra request priority. -->
  <link rel="preload"
        href="<?= $basePath ?>assets/fonts/Manrope/Manrope-400.woff2"
        as="font"
        type="font/woff2"
        crossorigin>

  <!-- Critical inline CSS: reset, fonts, critical (header + first 2 sections) -->
  <style>
    <?php
    // Inline the critical CSS (reset + fonts + above-fold) so first paint needs
    // no extra round trip.
    //
    // readfile(), NOT include(). include() runs the file through the PHP parser:
    // any `<?php` in a .css file would EXECUTE, so write access to
    // assets/css/min/ became remote code execution. It also meant a stray `<?`
    // inside a CSS content: string silently corrupted the page.
    // readfile() streams bytes verbatim — no parsing, and marginally faster.
    $inlineCss = [
        $projectDir . '/assets/css/min/reset.min.css',
        $projectDir . '/assets/css/min/fonts.min.css',
        $projectDir . '/assets/css/min/critical.min.css',
    ];
    foreach ($inlineCss as $cssFile) {
        if (is_file($cssFile)) {
            readfile($cssFile);
        }
    }
    ?>
  </style>

  <!-- Non-Critical CSS — plain synchronous load. Bulletproof: always applies. -->
  <!-- The 18-20 KB load adds ~10ms to FCP, totally fine for landing pages. -->
  <link rel="stylesheet" href="<?= $basePath ?>assets/css/min/style.min.css?v=<?= $jscssversion; ?>">
  <link rel="stylesheet" href="<?= $basePath ?>assets/css/min/responsive.min.css?v=<?= $jscssversion; ?>">
  <?php if (!empty($useSwiper)): ?>
    <link rel="stylesheet" href="<?= $basePath ?>assets/css/vendor/swiper-bundle.min.css">
  <?php endif; ?>
  <?php if (!empty($useAos)): ?>
    <link rel="stylesheet" href="<?= $basePath ?>assets/css/vendor/aos.css">
  <?php endif; ?>
  <!-- Live-edit CSS loads LAST to override all compiled styles (quick fixes without rebuild) -->
  <?php $editCssFile = $projectDir . '/assets/css/live-edit.css'; ?>
  <?php if (file_exists($editCssFile) && filesize($editCssFile) > 100): ?>
    <link rel="stylesheet" href="<?= $basePath ?>assets/css/live-edit.css?v=<?= $jscssversion; ?>">
  <?php endif; ?>

  <?php
  // NOTE: there used to be a <noscript> block here repeating every stylesheet
  // <link> above. It was dead weight — those links are already unconditional and
  // synchronous, so a no-JS browser had already loaded them; <noscript> only
  // made it fetch and apply the same rules a second time. The pattern is only
  // needed when CSS loads asynchronously (media="print" onload=…), which this
  // boilerplate deliberately does not do. Removed: fewer bytes, and one less
  // hand-maintained list to keep in sync.

  // Config warnings. DEV ONLY — this used to be emitted on production too,
  // where view-source published a checklist of which security controls were
  // disabled ("ALLOWED_HOSTS is not set — host header injection protection is
  // OFF"). That is reconnaissance handed to an attacker. It now requires a dev
  // host or a valid DEBUG_TOKEN.
  $configWarnings = (!empty($isDevelopment) || !empty($debugMode))
      ? get_config_warnings()
      : [];
  if (!empty($configWarnings)):
  ?>
  <!--
    [CONFIG WARNINGS] (<?= count($configWarnings) ?> issue<?= count($configWarnings) === 1 ? '' : 's' ?>)
    <?php foreach ($configWarnings as $w): ?>
    - <?= htmlspecialchars($w, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?>
    <?php endforeach; ?>
  -->
  <?php endif; ?>

</head>

<body>
<?php tracking_body(); ?>

<?php
// Dev-only warning banner. Shows ONLY when $isDevelopment is true (localhost,
// .test, .local, 192.168.*) so production users never see this. Inline styles
// are intentional — banner must work even before any CSS loads.
if (!empty($isDevelopment) && !empty($configWarnings)):
?>
<div style="position:relative;background:#dc2626;color:#fff;padding:12px 20px;font:13px/1.5 ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;z-index:99999;box-shadow:0 2px 8px rgba(0,0,0,0.2);">
  <div style="font-weight:bold;font-size:14px;margin-bottom:6px;">
    Config warnings (DEV ONLY — won't show in production)
  </div>
  <ul style="margin:0;padding-left:20px;">
    <?php foreach ($configWarnings as $w): ?>
      <li style="margin:2px 0;"><?= htmlspecialchars($w, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></li>
    <?php endforeach; ?>
  </ul>
  <div style="margin-top:6px;opacity:0.85;font-size:12px;">
    Edit <code style="background:rgba(0,0,0,0.25);padding:1px 4px;border-radius:3px;">config/config.php</code> or your <code style="background:rgba(0,0,0,0.25);padding:1px 4px;border-radius:3px;">.env</code> to fix.
  </div>
</div>
<?php endif; ?>
