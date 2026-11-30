# Changelog

Versions are git tags (`v2.1.0`). Each new landing page starts from the latest tag. Sites already built from an older
version are not changed by a new one: port a fix by hand when a site needs it.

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
