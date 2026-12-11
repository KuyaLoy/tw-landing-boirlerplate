<?php if (!defined('LP_APP')) { http_response_code(403); exit; } // include only ?>
  <!-- ===== reCAPTCHA v3 loader & refresher =====
       Skipped on thankyou.php (the form is already submitted, no token needed).
       Set $isThankYou = true before including this partial to skip.

       ALSO skipped when RECAPTCHA_SITE_KEY is empty. Previously the loader ran
       regardless, so a fresh project with no keys yet fetched ~60 KB from
       Google, threw "Invalid reCAPTCHA client id: " into the console on every
       page load, and started a 60-second setInterval that could never succeed.
       The dev config-warning banner already tells you the key is missing —
       that's the right channel for it, not a console exception. -->
  <?php if (empty($isThankYou) && !empty($recaptcha_client_secret)): ?>
  <script>
      (function() {
          let recaptchaLoaded = false;
          let recaptchaInterval = null;

          var siteKey = <?= json_encode((string) $recaptcha_client_secret, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

          // Returns a promise for a fresh token (also used by script.js right
          // before each submit: a token is single-use and lives 2 minutes).
          function requestRecaptchaToken() {
              if (typeof grecaptcha === 'undefined' || !recaptchaLoaded) {
                  loadRecaptcha();
                  return Promise.resolve('');
              }
              return grecaptcha.execute(siteKey, {
                      action: 'submit'
                  })
                  .then(function(token) {
                      document.querySelectorAll('.recaptchaResponse')
                          .forEach(function(el) {
                              el.value = token;
                          });
                      return token;
                  })
                  .catch(function(error) {
                      console.warn('reCAPTCHA token request failed:', error);
                      return '';
                  });
          }
          window.lpRecaptchaToken = requestRecaptchaToken;

          function loadRecaptcha() {
              if (recaptchaLoaded) return;

              var s = document.createElement('script');
              s.src = "https://www.google.com/recaptcha/api.js?render=" + encodeURIComponent(siteKey);
              s.async = true;
              s.defer = true;
              s.onload = function() {
                  if (window.grecaptcha) {
                      grecaptcha.ready(function() {
                          recaptchaLoaded = true;
                          requestRecaptchaToken(); // initial token
                          recaptchaInterval = setInterval(requestRecaptchaToken, 60000); // refresh every 60s
                      });
                  } else {
                      console.warn("grecaptcha failed to load");
                  }
              };
              s.onerror = function() {
                  console.warn("Failed to load reCAPTCHA script");
              };
              document.head.appendChild(s);
          }

          // Load reCAPTCHA after page is fully loaded and user has interacted
          function initRecaptcha() {
              // Load immediately if user has already scrolled or interacted
              if (window.scrollY > 0 || document.hasFocus()) {
                  loadRecaptcha();
              } else {
                  // Wait for first user interaction or 5 seconds, whichever comes first
                  let timeout = setTimeout(loadRecaptcha, 5000);

                  ['scroll', 'click', 'touchstart', 'keydown'].forEach(event => {
                      document.addEventListener(event, function() {
                          clearTimeout(timeout);
                          loadRecaptcha();
                      }, {
                          once: true,
                          passive: true
                      });
                  });
              }
          }

          // Initialize when DOM is ready
          if (document.readyState === 'loading') {
              document.addEventListener('DOMContentLoaded', initRecaptcha);
          } else {
              initRecaptcha();
          }

          // Cleanup on page unload
          window.addEventListener('beforeunload', function() {
              if (recaptchaInterval) {
                  clearInterval(recaptchaInterval);
              }
          });
      })();
  </script>

  <!-- Resource Hints for External Resources -->
  <link rel="dns-prefetch" href="//www.google.com">
  <link rel="preconnect" href="//www.google.com" crossorigin>
  <?php endif; // /reCAPTCHA loader (skipped on thankyou) ?>

  <!-- JS Scripts - Load in order of priority -->
  <?php if (!empty($useSwiper)): ?>
    <script src="<?= $basePath ?>assets/js/vendor/swiper-bundle.min.js?v=<?= $jscssversion; ?>" defer></script>
  <?php endif; ?>
  <?php if (!empty($useAos)): ?>
    <script src="<?= $basePath ?>assets/js/vendor/aos.js?v=<?= $jscssversion; ?>" defer></script>
  <?php endif; ?>
  <script src="<?= $basePath ?>assets/js/min/script.min.js?v=<?= $jscssversion; ?>" defer></script>

  <!-- Form attribution (where each lead came from, what the visitor did) + the
       thank-you generate_lead event. First party: nothing leaves the browser
       until a form is sent. The rules and weights come from config/attribution.php. -->
  <?php require_once __DIR__ . '/../config/attribution.php'; ?>
  <script>window.lpAttributionConfig = <?= json_encode(
      attribution_script_config((int) $attribution_days, (string) $attribution_consent, $site_url . 'thankyou', (string) $site),
      JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
  ) ?>;</script>
  <script src="<?= $basePath ?>assets/js/min/attribution.min.js?v=<?= $jscssversion; ?>" defer></script>

  <!-- Live-edit JS loads LAST to override all compiled scripts (for quick edits without rebuild) -->
  <?php $editJsFile = $projectDir . '/assets/js/live-edit.js'; ?>
  <?php if (file_exists($editJsFile) && filesize($editJsFile) > 0): ?>
      <script src="<?= $basePath ?>assets/js/live-edit.js?v=<?= $jscssversion; ?>" defer></script>
  <?php endif; ?>

  </body>

  </html>