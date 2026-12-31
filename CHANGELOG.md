# Changelog

Versions are git tags (`v2.1.0`). Each new landing page starts from the latest tag. Sites already built from an older
version are not changed by a new one: port a fix by hand when a site needs it.

## v2.4.1 (2026-12-31)

### Fixed
- `partials/form.php`: an Australian phone number typed with its country code (`+61 412 345 678`, `0061 ...`,
  `+61 (0)412 ...`) was refused, so that visitor could not send the form. It is taken as `0412345678` now. Numbers of
  other countries and wrong lengths are refused as before. An existing site: add the second `$contact_number` line.
- `tests/attribution.test.mjs`: 1 test more.

## v2.4.0 (2026-12-11)

Global values (the dev meeting, 11 Dec 2026): a value used in more than one place (phone, email, a price, the hours)
is written once and shown everywhere through a token, `{phone}`. Same token names as convert-to-wordpress 0.17.0 and
the landing-page Next.js starter.

### Added
- `config/global-values.php` (loaded by `config/functions.php`): `global_values()` and `tokens($text, $html = true)`.
  Built-ins `{phone}`, `{tel}`, `{email}`, `{year}` from `config/config.php`; custom values in `$global_values` in
  `data/global-content.php`. A built-in wins over a custom value of the same name; an empty built-in or an unknown
  token stays as typed so QA sees it; values are escaped for HTML unless `$html` is false.
- `partials/header.php` (title, description, Open Graph, X) and `partials/jsonld.php` print through `tokens()`.
- `CLAUDE.md` and `README.md`: content and SEO text use the token, never the typed value.
- `tests/global-values.test.mjs`: 6 tests.

## v2.3.0 (2026-12-11)

The company's attribution standard in the lead email, and an auto-reply to the visitor on every send. Ported from the
convert-to-wordpress kit (0.16.0): same contract, rules and format.

### Leads
- One hidden field, `attribution` (JSON), replaces the old hidden fields. The browser keeps the first visit, the
  latest campaign visit (each expires `ATTRIBUTION_DAYS` from its own time, so a recent paid visit survives an old
  first one) and the journey: visits (new after 30 minutes idle), engaged time (visible and active only), pages and
  the last 20 page names (title minus the site name, or `page_names`), device, clicks, earlier enquiries. A reload is
  not a new page; the site's own host (www or not) and `referral_exclusions` are never a referrer. Old stored visits
  carry over once.
- Server (`config/attribution.php`): allow-list, caps, personal values out of addresses, a forged plain field never
  wins, no-JS fallback from the Referer. The standard's nine channel rules with the ad platform from the click id
  (gclid, gbraid, wbraid = Google Ads; msclkid = Microsoft Ads; fbclid = Meta; ttclid = TikTok Ads; li_fat_id =
  LinkedIn Ads), and the intent score (doc weights; HOT LEAD 40+, WARM LEAD 20-39, NEW LEAD under 20). Settings live
  once in `$attribution_settings` (config.php); the browser gets the same values.
- Lead email (`config/lead-email.php`): the intent line first, the form's rows, then "Where this lead came from"
  and "What they did" in the doc's format, each row only with a value; the landing page is a link only on the
  site's own host. Title rows in `$email_brand_colour` (config.php, was a hard-coded `#1a1a1a` in form.php). The
  plain-text part ends, before the signature, with "— Lead record —" and "Label: value" lines (the landing page
  skill's format): the standard's eleven (Lead Source ... First Touch Referrer), then Lead Channel, Lead Platform,
  Intent Score, Visits, Engaged Seconds, Pages Viewed, Page Path, Device, Previous Enquiries, formula-guarded.
- New auto-reply (`config/autoreply.php`): logo on top, "Hi <name>," (40 characters, never in the subject), the
  client's phone and email, rating + reviews link, up to 4 service links, up to 2 next-step links (each block hidden
  when empty), the agency badge at the bottom (also in the lead email's footer; set `EMAIL_LOGO_URL` and
  `EMAIL_BADGE_URL` per project: the repo ships no PNGs). Reply-To the client's inbox; a failure is logged, never shown.
  `AUTOREPLY=0` turns it off. New `.env` keys: `AUTOREPLY`, `EMAIL_LOGO_URL`, `EMAIL_BADGE_URL`.
- `partials/lead-form.php` posts `form_name` (the "Sent from" line). Both emails share one send function
  (dry run, SMTP or `mail()`); the dry run writes both.

### Tracking
- `generate_lead` adds `lead_channel` and `intent_score`, worked out with the server's rules and weights.

### Tests
- `tests/attribution.test.mjs`: the nine channel rules, the intent score and labels, the sections' row order and
  hide rules, the landing link, forged fields, the CSV guard, the auto-reply, a dry run writing both emails, and the
  browser script in a fake browser agreeing with the server. Needs the `php` CLI.

### Upgrading
- README "Upgrading a page built on v2.2.0 or older": the files to copy together and the new `.env` keys.

## v2.2.0 (2026-12-01)

The deploy the team uses: GitHub to cPanel over FTPS, with the `.env` uploaded by hand.

### Deploy
- `DEPLOY_PROTOCOL` defaults to `ftps` (FTP over TLS, port 21, verified certificate); `sftp` with a pinned host key
  stays an option; plain FTP is still refused.
- `DEPLOY_PATH` may be `.`: a cPanel FTP account whose own folder is the site folder.
- The `.env` is never uploaded or removed: besides the package gate, the upload and removal lists drop any `.env*`
  path (except `.env.example`), even when the server's `.deploy-manifest` names one.
- README "How to Deploy": the FTP account set-up first, the `.env` uploaded once by hand and checked (403 or 404 on
  live), SFTP as the alternative.

### Tests
- `npm test` (`tests/deploy.test.mjs`, Node's test runner): FTPS is the default, only ftps and sftp are accepted,
  the env guard drops every `.env` from both lists, and the staged upload holds no `.env` with a local one present.
  `tests/` never ships.

## v2.1.0 (2026-11-30)

First tagged version. Every new page now starts secure, tracked, SEO-ready and quick to deploy without hand fixes.

### Security
- `.htaccess`: a rewrite rule denies every dot-file and dot-folder first (`.env`, `.git`, `.deploy-manifest`), with
  `/.well-known/` left open. A `<FilesMatch>` deny alone has served `.env` on a LiteSpeed host before.
- Wider blocks: Markdown, archives, dumps, scripts, logs, `composer.*`, `storage/`, `build/`, `node_modules/`.
- Direct-access guard (`LP_APP`) at the top of every PHP include: 403 even where `.htaccess` is ignored (nginx).
- Security headers sent from PHP too (`config/security.php`), plus HSTS (HTTPS only, no `includeSubDomains`) and a
  Content-Security-Policy built from the loaded tags, in Report-Only mode by default (`CSP_MODE`).
- `X-Powered-By` removed. Minimum PHP raised from 7.4 to 8.1 (8.3 or 8.4 recommended).
- Per-IP, file-based rate limit on the form (`FORM_RATE_LIMIT`, `FORM_RATE_ATTEMPTS`, `FORM_RATE_WINDOW`).
- Title, description, OG and Twitter values escaped (`e()`); the reCAPTCHA site key is JSON-encoded into JS.
- `.gitignore` and the package exclude every `.env.*` except `.env.example`, archives, dumps, `storage/`, probes.

### Leads
- The company's 11-field lead attribution (`assets/js/source/attribution.js`, `config/attribution.php`): hidden
  fields on every `data-lead-form` form, a Lead Attribution table in the lead email (HTML and text).
- New `partials/lead-form.php`: labelled fields, autocomplete, honeypot, token, inline errors.
- Inline form errors instead of `alert()` + `history.back()`: JSON for the JS submit, a 303 back to the form with
  the errors and typed values without JS. Every field is checked at once, before reCAPTCHA (no burned tokens).
- A filled honeypot gets the normal success answer and no email.
- Error redirects carry `?form_error=<code>&form_fields=...` (and JSON a `code`), so a static or Next.js page
  posting to `partials/form.php` can show the errors.
- Local test mode: `MAIL_DRY_RUN=1` writes emails to `storage/mail/`; an empty reCAPTCHA secret skips the captcha on
  local hosts only.
- Mail unchanged: `mail()` by default, PHPMailer SMTP when `SMTP_HOST` is set.

### Tracking
- `GTM_ID`, `GA4_ID`, `META_PIXEL_ID` in `.env` (format-checked); nothing loads while empty.
- The thank-you page pushes one `generate_lead` event per sent form (plus `gtag` / `fbq` when loaded directly);
  a refresh or a direct visit pushes nothing.

### SEO
- `$page_title` separate from the brand `$site`; `og:url` follows the canonical.
- `partials/jsonld.php`: LocalBusiness (or several locations) and FAQPage from `data/global-content.php`.
- `/robots.txt` and `/sitemap.xml` generated with absolute URLs (`ROBOTS_DISALLOW=1` for staging).

### Deploy
- `.github/workflows/deploy.yml`: build on GitHub, package gate (no `.env`, Markdown, archives, source), `php -l`,
  SFTP with a pinned host key (FTPS with a verified certificate as the fallback). Uploads only new or changed
  files by SHA-256 against a list kept on the server, and removes files gone from the build. Off until
  `DEPLOY_ENABLED=true`.
- `npm run stage` copies the package into `build/deploy/` (same exclude list as the ZIP). The ZIP route stays.

### Speed
- Icon sprite `assets/images/icons.svg` + `icon()` helper instead of repeated inline SVG on the welcome page.
- README: `font-display: swap` for hosted font kits.

### Build
- Tailwind optional: `npm run build -- --no-tailwind` (or `USE_TAILWIND = false`) builds a custom-CSS page.
  `critical.css` no longer uses `@apply`, so it builds both ways.
- Node 20+.

### Docs
- README: both deploy routes, tracking, SEO, security, icons, form; fixed drift (live config warnings are hidden,
  `.claude/` not `.claude-template/`, `?debug` needs `DEBUG_TOKEN`). Example domains are generic.

## v2.0.0 and earlier (untagged)

Up to commit `cade27b` (2026-08-12): PHP 7.4 compatibility, email deliverability, host allowlist, token-gated
debug, opt-in Swiper/AOS.
