<?php
if (!defined('LP_APP')) { http_response_code(403); exit; } // include only

/**
 * partials/jsonld.php: structured data as JSON-LD, fed from
 * data/global-content.php ($business / $business_locations, $faqs).
 * Included by partials/header.php; prints nothing while the data is empty.
 * A page can switch it off with $jsonld = false before including header.php
 * (thankyou.php does).
 *
 * Check the output: https://search.google.com/test/rich-results
 */

if (!function_exists('jsonld_business')) {
    /** One LocalBusiness node from the $business keys; null when it has no name. */
    function jsonld_business(array $b, string $siteName, string $url): ?array
    {
        $name = trim((string) ($b['name'] ?? '')) ?: (trim((string) ($b['telephone'] ?? '')) !== '' ? $siteName : '');
        if ($name === '') {
            return null;
        }
        $node = [
            '@type' => preg_match('/^[A-Za-z]+$/', (string) ($b['type'] ?? '')) ? $b['type'] : 'LocalBusiness',
            'name'  => $name,
            'url'   => $url,
        ];
        foreach (['telephone', 'email', 'priceRange', 'areaServed'] as $key) {
            if (trim((string) ($b[$key] ?? '')) !== '') {
                $node[$key] = trim((string) $b[$key]);
            }
        }
        if (trim((string) ($b['street'] ?? '')) !== '' || trim((string) ($b['suburb'] ?? '')) !== '') {
            $node['address'] = array_filter([
                '@type'           => 'PostalAddress',
                'streetAddress'   => trim((string) ($b['street'] ?? '')),
                'addressLocality' => trim((string) ($b['suburb'] ?? '')),
                'addressRegion'   => trim((string) ($b['state'] ?? '')),
                'postalCode'      => trim((string) ($b['postcode'] ?? '')),
                'addressCountry'  => trim((string) ($b['country'] ?? '')),
            ], 'strlen');
        }
        if (!empty($b['openingHours'])) {
            $node['openingHours'] = array_values((array) $b['openingHours']);
        }
        if (!empty($b['sameAs'])) {
            $node['sameAs'] = array_values((array) $b['sameAs']);
        }
        return $node;
    }
}

$jsonldNodes = [];
if (!isset($jsonld) || $jsonld !== false) {
    $locations = !empty($business_locations) ? (array) $business_locations : [isset($business) ? (array) $business : []];
    foreach ($locations as $loc) {
        $node = jsonld_business((array) $loc, (string) $site, (string) $site_url);
        if ($node) {
            $jsonldNodes[] = $node;
        }
    }
    if (!empty($faqs)) {
        $qa = [];
        foreach ((array) $faqs as $q => $a) {
            if (trim((string) $q) !== '' && trim((string) $a) !== '') {
                $qa[] = [
                    '@type'          => 'Question',
                    'name'           => trim((string) $q),
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim((string) $a)],
                ];
            }
        }
        if ($qa) {
            $jsonldNodes[] = ['@type' => 'FAQPage', 'mainEntity' => $qa];
        }
    }
}

if ($jsonldNodes):
    // Global values: {phone} and the like in any value become their value (plain text; json_encode escapes it).
    array_walk_recursive($jsonldNodes, static function (&$v) {
        if (is_string($v)) {
            $v = tokens($v, false);
        }
    });
    $jsonldDoc = ['@context' => 'https://schema.org', '@graph' => $jsonldNodes];
    // JSON_HEX_TAG keeps "</script>" in any value from closing the tag.
?>
  <script type="application/ld+json"><?= json_encode($jsonldDoc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
