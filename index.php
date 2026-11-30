<?php
require_once(__DIR__ . '/config/config.php');
require_once(__DIR__ . '/config/functions.php');

// This page's own title: <title> becomes "$page_title | $site" ($site alone when empty).
$page_title = '';

include(__DIR__ . '/partials/header.php');
include(__DIR__ . '/partials/main.php');
include(__DIR__ . '/partials/footer.php');
