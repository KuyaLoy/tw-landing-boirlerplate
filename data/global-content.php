<?php
/**
 * data/global-content.php
 * ───────────────────────
 * Site-wide content variables — anything you reference from multiple
 * partials (header, main, footer, form) lives here so you only edit it
 * in one place.
 *
 * Loaded automatically by config/config.php at the bottom, AFTER all
 * config values are defined — so you can compose strings using $site,
 * $phone_number, $emailcont, etc.
 *
 * NOT web-accessible: this folder is blocked by .htaccess.
 *
 * Examples (uncomment + customize):
 *
 *   // $tagline   = "Loans approved in 60 seconds.";
 *   // $cta_text  = "Get your free quote";
 *   // $usp_list  = [
 *   //     "Bank-level encryption",
 *   //     "No credit check until you accept",
 *   //     "Same-day funding",
 *   // ];
 *   // $review_count = 1247;
 *   // $review_score = 4.9;
 *
 * Use in partials/main.php:
 *
 *   <h1><?= htmlspecialchars($tagline) ?></h1>
 *   <button><?= htmlspecialchars($cta_text) ?></button>
 */

// Include only: a direct request gets 403 (config.php defines LP_APP).
if (!defined('LP_APP')) {
    http_response_code(403);
    exit;
}

// ----------------------------------------------
// Global values: custom tokens for content and SEO text (config/global-values.php)
// ----------------------------------------------
// Write {name} in the copy, never the typed value, so one change here shows
// everywhere; print it with tokens('Day pass {price_day_pass}'). Built-ins (never
// set here): {phone}, {tel}, {email}, {year}. Names: lowercase a-z, 0-9 and _.
$global_values = [
    // 'price_day_pass' => '$25',
    // 'hours'          => 'Mon to Fri, 8am to 5pm',
];


// ----------------------------------------------
// Structured data (partials/jsonld.php prints it as JSON-LD in <head>)
// ----------------------------------------------
// $business: the LocalBusiness block. Nothing prints while 'name' is empty.
// Use a more specific type when one fits (Dentist, Plumber, ExerciseGym,
// LegalService, ... see schema.org/LocalBusiness). Several locations: one
// array per location in $business_locations instead.
// Only facts that are visible on the page or true for the business: Google
// ignores (or penalises) markup that doesn't match the page.
$business = [
    'type'        => 'LocalBusiness',
    'name'        => '',            // defaults to $site when left empty but 'telephone' is set
    'telephone'   => '',            // +61 2 0000 0000
    'email'       => '',
    'street'      => '',
    'suburb'      => '',
    'state'       => '',            // NSW
    'postcode'    => '',
    'country'     => 'AU',
    'priceRange'  => '',            // $$
    'openingHours'=> [],            // ['Mo-Fr 09:00-17:00', 'Sa 09:00-12:00']
    'sameAs'      => [],            // social profile URLs
    'areaServed'  => '',            // "Sydney"
];
$business_locations = [];           // [ [...same keys...], [...] ] for multi-location pages

// $faqs: question => answer, printed as FAQPage. Each pair MUST also be shown
// on the page (an FAQ section), word for word. Empty = no FAQPage.
$faqs = [
    // 'How fast can you start?' => 'Usually within two business days.',
];
