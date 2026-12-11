# Tailwind CSS Landing Page Boilerplate

A ready-to-use landing page starter with Tailwind CSS 4, PHP, and a built-in contact form with email.

**Requires:** Node.js >= 20, PHP 8.1+ (8.3 or 8.4 recommended: 8.1 is out of security support), Apache or LiteSpeed with mod_rewrite

**Version:** see [CHANGELOG.md](CHANGELOG.md). Sites already built from an older version are not affected; this changes new projects only.

---

## Getting Started

### First Time Setup (one time only)

1. Copy this folder and rename it to your project name
2. Open terminal in the project folder
3. Run:

```bash
npm install
```

### Start Working

```bash
npm run dev              # Watch + BrowserSync auto-reload (localhost:3000)
npm run watch            # Watch only, no BrowserSync (for existing server)
```

`npm run dev` opens your browser at `http://localhost:3000` with **live reload**:

- **CSS changes** — injected without full reload (scroll position, form state, animations preserved)
- **PHP / JS changes** — full page reload
- **Watch strategy** — auto-detected: polling on Windows, native FS events on Mac/Linux

#### Local URL setup (clean vs subfolder)

For the cleanest URL bar (just `http://localhost:3000/`), point your dev environment at a vhost URL like `<project>.test`. The build script detects clean vhost URLs **first** and falls back to `http://localhost/<project>` only if no vhost is found.

| OS / tool | One-time setup |
|---|---|
| **Windows + Laragon** | Open Laragon → Menu → Preferences → check **"Auto Virtual Hosts"**. Restart Laragon. The vhost is created automatically. |
| **Mac + Laravel Valet** | `cd <your-project>` then `valet link`. Optionally `valet secure` for HTTPS. |
| **Mac + Laravel Herd** | Drag the project folder into the Herd app. Done. |
| **Other** | Set `LOCAL_URL=http://your-custom-url` before running `npm run dev` |

If no vhost is found, the build still works — but your URL bar will show `http://localhost:3000/<project-name>/` instead of `http://localhost:3000/`. Functional, just less clean.

### Build for Upload

```bash
npm run build            # Compile only (no ZIP)
npm run package          # Compile + create ZIP in build/
npm test                 # The deploy's checks (FTPS default, no .env in the upload)
```

The ZIP in `build/` is ready to upload. No Node.js needed on the server.

### Tailwind is optional

Tailwind 4 is on by default. A page written in plain custom CSS (`assets/css/source/custom.css`) builds as it is, with Tailwind on or off; nothing has to be converted to utilities.

```bash
npm run build                    # Tailwind on (default)
npm run build -- --no-tailwind   # Tailwind off for this build (or TAILWIND=off)
```

To switch it off for good, set `USE_TAILWIND = false` at the top of `build.js`. With Tailwind off, `@apply` can't be used (the build warns), and the Tailwind classes in the welcome page and `partials/lead-form.php` have no styles: style the form through its `lead-form__*` classes instead.

### Cross-platform note (read this once)

This boilerplate runs identically on Windows, Mac, and Linux — there's no OS-specific code in the project itself. The only OS-aware bit is the watcher in `build.js`, which auto-detects platform.

There is **one footgun** worth knowing: **always use lowercase asset filenames** (`hero.jpg`, not `Hero.jpg`). Mac and Windows are case-INsensitive — a reference to `hero.jpg` resolves to `Hero.jpg` locally and works fine. Linux production servers are case-SENSITIVE — the same reference 404s after upload. This bites everyone who develops on Mac/Windows and ships to Linux at least once. Just lowercase everything in `assets/images/` and `assets/fonts/` and you'll never see it.

---

## How to Deploy

Two ways, same result. Both leave `.env` out (create it on the server once) and never ship Markdown, source CSS/JS, `node_modules` or the AI kit.

### A. From GitHub (recommended): upload only what changed

`.github/workflows/deploy.yml` builds the site on GitHub, checks the package, and uploads over **FTPS** (FTP over TLS, port 21, with a verified certificate) by default, or **SFTP with a pinned host key**. It is **off** until you turn it on, so the boilerplate repo itself never deploys. Plain FTP is refused (it sends the password in clear): if the host has no TLS on FTP, use SFTP.

**Why it is fast:** the server keeps `.deploy-manifest`, a list of every deployed file and its SHA-256 hash (the dot-file rule in `.htaccess` keeps it private). Each run hashes the new build, compares, and uploads **only new or changed files**, then removes files that are gone from the build. A fresh checkout makes every file look new by date, which is why a timestamp mirror re-uploads everything (the 30 to 60 minute deploys); hashes don't have that problem. Files the server made itself (generated AVIF/WebP, `storage/`) are never in the list, so they are never touched. The first run uploads everything once.

**The `.env` is uploaded by hand, once.** The workflow never uploads or removes a `.env` (the package gate refuses one, and the upload and removal lists drop any `.env*` path except `.env.example`, even if the server's list names one).

One-time setup, per project:

1. **cPanel → FTP Accounts**: create an account for this site, its directory the site folder (for example `public_html` or `public_html/landing`). Note the FTP server name cPanel shows (Configure FTP Client): the certificate must match it, so a certificate error means using that server name as `DEPLOY_HOST`.
2. **Upload `.env`** into the site folder once (File Manager, or an FTP client with "explicit FTP over TLS"), filled in from `.env.example` (step 4 of the ZIP route below). After the first deploy, `https://<site>/.env` must answer 403 or 404.
3. **GitHub → Settings → Environments → New environment `production`** (add a required reviewer if deploys need an OK), then **Secrets and variables → Actions**:

   | Kind | Name | Value |
   |---|---|---|
   | Variable | `DEPLOY_ENABLED` | `true` |
   | Variable | `DEPLOY_PATH` | `.` when the FTP account's own folder is the site folder, else the folder from the account's root, e.g. `public_html/landing` (no trailing `/`) |
   | Variable | `DEPLOY_PROTOCOL` | `ftps` (default) or `sftp` |
   | Variable | `DEPLOY_PORT` | `21` (ftps) or the SSH port (sftp) |
   | Secret | `DEPLOY_HOST` | the FTP server name (step 1) |
   | Secret | `DEPLOY_USER` | the FTP account (`name@domain`) |
   | Secret | `DEPLOY_PASSWORD` | the FTP account's password |

   **SFTP instead:** cPanel → SSH Access: add a key pair and authorise it (note the SSH port; cPanel hosts often use one other than 22). Run `ssh-keyscan -p <port> <host>` and compare the fingerprint with the one cPanel or the host shows; the matching line is the `DEPLOY_HOST_KEY` secret (required). `DEPLOY_USER` is then the cPanel user, `DEPLOY_SSH_KEY` the private key (or `DEPLOY_PASSWORD`), and `DEPLOY_PATH` the folder from the home directory.
4. Push to `main`. A push that only changes Markdown, `docs/` or `.claude/` does not deploy. **Actions → Deploy to cPanel → Run workflow** deploys by hand; tick **full** to re-upload everything.

Each run's summary lists the files it uploaded and removed. The package gate fails the run if a `.env`, Markdown file, archive, source map, `source/`, `storage/`, `.git` or `node_modules` would ship, or if a file name has characters other than letters, digits and `. _ - / @ +`; `php -l` runs on every PHP file before anything is uploaded. `npm test` checks these promises (FTPS default, plain FTP refused, no `.env` in the upload).

### B. ZIP upload in cPanel File Manager

The full workflow:

1. **Build the production package locally**
   ```bash
   npm run package
   ```
   This compiles + minifies CSS/JS and creates `build/<project-name>.zip`. The ZIP excludes `node_modules`, `build/`, `.git/`, `.claude*/`, source CSS/JS, and dev-only files — only what's needed at runtime ships.

2. **Open cPanel → File Manager** → navigate to the target folder:
   - Root domain: `public_html/`
   - Subfolder: `public_html/landing-page/`
   - Subdomain: `public_html/landing.example.com/` (or wherever cPanel routes the subdomain)

3. **Upload the ZIP and extract in place** (cPanel File Manager → Upload → then Extract).

4. **Edit `.env` on the server.** The committed `.env.example` is the template; the real `.env` is gitignored and never in the ZIP. Use File Manager → right-click `.env.example` → Copy → rename to `.env` → Edit, fill in:
   ```
   RECAPTCHA_SITE_KEY=…
   RECAPTCHA_SECRET_KEY=…
   FORM_ADMIN_EMAIL=you@yourdomain.com
   ALLOWED_HOSTS=yourdomain.com, *.yourdomain.com
   ```

5. **Visit the site.** The `[CONFIG WARNINGS]` list (missing `.env` value, missing `ogimage.png`, ...) shows on local hosts only, as a red banner and an HTML comment near `</head>`. On a live host it is hidden, because it would tell an attacker which protections are off; to see it there, set `DEBUG_TOKEN` in `.env` and open `https://site.com/?debug=<token>`.

6. **Smoke-test the form**: submit once, verify email arrives in admin inbox, verify thank-you page loads.

### What about updates / re-deploys?

With the GitHub workflow, push and it uploads only the changed files. With the ZIP route: for small text or markup changes, you can edit `partials/main.php` directly via cPanel File Manager — no rebuild needed. For CSS or JS changes, rebuild locally (`npm run build`) and upload only the changed `assets/css/min/*.min.css` or `assets/js/min/*.min.js` files. The cache-busting `?v=<mtime>` query string in the `<link>` tags forces browsers to fetch the fresh version on next page load.

Layout works identically in any location — `$basePath` figures out subfolder depth from the filesystem, no config change needed:

| Location | Example | You do |
|---|---|---|
| Root domain | `site.com` | Upload files to `public_html/` |
| Subfolder | `site.com/landing-page` | Upload folder inside `public_html/` |
| Deep subfolder | `site.com/campaigns/landing-page` | Same — just upload |
| Subdomain | `landing.site.com` | Point subdomain to folder |
| Localhost | `localhost/my-project` | Just works during development |

**All paths (images, links, redirects, emails) adjust automatically.** No config changes needed.

---

## Building from Figma with Claude Code

This boilerplate ships with a `.claude/` folder containing pre-tuned agents and skills for AI-assisted development. Claude Code loads it automatically. The intended workflow is:

1. **Open Figma**, select the section you want to build, copy the frame URL.
2. **In Claude Code**, paste the URL with a prompt like:
   > Implement this Figma frame as the hero section in `partials/main.php`: <frame-url>
3. The `frontend-builder` agent reads the design via the Figma MCP, then writes Tailwind utility markup that respects the boilerplate's brand tokens (`bg-primary`, `font-brand`, etc.), uses the helpers (`imgx`, `svgx`), and lives in the right partial.
4. **Build sections one at a time** — hero → features → testimonials → CTA → footer. Each run keeps context focused on a single section, which produces tighter markup than asking for a whole page in one shot.

**Pixel-perfect — what's realistic.** Aim for ~95%. Figma designs are often messy (arbitrary `73px` paddings that don't match Tailwind's scale, font metrics that render slightly different than the actual webfont). Accept the closest scale value (`p-18 = 72px`) for Figma's `73px` and move on. The `frontend-builder` agent flags these decisions in comments — review them and tweak as needed.

**Replacing the welcome page.** `partials/main.php` ships with a Tailwind-only welcome page between `START WELCOME PAGE` / `END WELCOME PAGE` markers. Delete everything between the markers — there's no companion CSS to clean up — and start your design.

**When the form needs re-wiring.** If your design changes the contact form fields, `partials/lead-form.php` (the markup) and `partials/form.php` (the POST handler + email template) need to match. Ask Claude Code:
> The form in `partials/lead-form.php` now has fields `<list new fields>`. Update `partials/form.php` to handle them and update the email template to render them.

The handler enforces security (header-injection-safe values via `header_safe()`, reCAPTCHA verification, honeypot) — the agent will preserve those.

For the full list of agents and slash commands, see [`.claude/README.md`](.claude/README.md).

---

## What to Edit for Each New Project

### 1. Site Info — `config/config.php`

Fill in your project details (these live in `config.php` because they're public — they appear in the rendered HTML):

```
$site           = "My Landing Page";        ← the brand (OG site_name, email From-name, JSON-LD)
$description    = "Short page description";  ← SEO description
$phone_number   = "1300 000 000";            ← display number
```

Each page sets its own title after requiring `config.php`: `$page_title = 'Free quote';` makes `<title>Free quote | My Landing Page</title>` (the brand alone when empty). Every title, description and OG value is escaped, so quotes and `&` are safe.

> If you forget to fill these in, the boilerplate will warn you. In dev mode (`localhost`, `*.test`, `*.local`, `192.168.*`) you'll see a red banner at the top of the page listing every empty critical config value (`$site`, `$description`, `FORM_ADMIN_EMAIL`, reCAPTCHA keys), and an HTML comment near `</head>` lists the same. On a live host both are hidden (they would tell an attacker which protections are off) unless you open the page with a valid `?debug=<DEBUG_TOKEN>`. The check lives in `get_config_warnings()` in `config/functions.php` — extend it when you add new required config values.

Everything **secret or deployment-specific** lives in a `.env` file at the project root — never in `config.php`. Get reCAPTCHA keys from [Google reCAPTCHA](https://www.google.com/recaptcha/admin) — use **v3** keys.

```bash
# 1. Copy the template
cp .env.example .env

# 2. Edit .env and fill in:
RECAPTCHA_SITE_KEY=your-site-key
RECAPTCHA_SECRET_KEY=your-secret-key

FORM_ADMIN_EMAIL=you@company.com    # form submissions go here (required)
FORM_CC_EMAIL=                       # optional, comma-separated
FORM_BCC_EMAIL=                      # optional, comma-separated

ALLOWED_HOSTS=example.com, *.example.com  # production hosts that may serve this site
```

`.env` is gitignored and blocked from the web by `.htaccess`. `config.php` reads the values automatically via `env()` (see `config/env.php`).

**About `ALLOWED_HOSTS`** — defends against Host header injection. Whatever real domain(s) your landing page lives on, list them here. Wildcards (`*.example.com`) cover all subdomains in one entry, so root + www + landing-subdomain + staging all work without listing each one. The page works identically on root, subfolder, sub-sub-folder, and subdomain — `$basePath` figures that out from the filesystem and is independent of the Host header.

**Email From: address** — derived automatically from your validated host. `landing.example.com` and `www.example.com` and `example.com` all send mail as `no-reply@example.com`, which keeps SPF/DKIM aligned and stays out of spam folders. Two-part TLDs like `.com.au` and `.co.uk` are handled (`site.com.au` → `no-reply@site.com.au`).

Local dev (`localhost`, `*.test`, `*.local`, `192.168.*`) is always trusted — leave `ALLOWED_HOSTS` blank during development and it just works.

> **Heads up:** if you forked an older version of this boilerplate where keys or recipient emails were hardcoded in `config.php`, **rotate the reCAPTCHA keys** and consider that any committed email addresses are in your git history.

#### Email transport — `mail()` by default, SMTP on demand

The form handler in `partials/form.php` automatically picks its transport based on `.env`:

- `SMTP_HOST` is **blank** → form uses PHP's built-in `mail()` (default). The handler sets `Return-Path`, `Message-ID`, `Date`, and `X-Mailer` headers and passes `-f no-reply@yourdomain.com` as the envelope sender, which gives SPF a chance to align on hosts that whitelist the web user as a trusted MTA user (most shared hosts do). Works on cPanel, Plesk, Hostinger, SiteGround, Namecheap, A2, etc., where the host already does auto-DKIM at the MTA level.
- `SMTP_HOST` is **set** → form uses authenticated SMTP via the bundled PHPMailer (`lib/PHPMailer/`). No composer install required — PHPMailer 6.9.1 ships in the boilerplate. Fill in `SMTP_USER`, `SMTP_PASS`, `SMTP_PORT` (default `587`), and `SMTP_ENCRYPTION` (`tls` for STARTTLS, `ssl` for port 465).

Recommended SMTP providers when `mail()` isn't enough — all four give you SPF + DKIM + DMARC alignment automatically once you verify your sending domain in their panel:

- **Resend** — free 100/day, modern dev experience: <https://resend.com>
- **MailerSend** — free 3,000/month: <https://mailersend.com>
- **Brevo** (formerly Sendinblue) — free 300/day: <https://brevo.com>
- **Amazon SES** — pay-as-you-go, ~$0.10 per 1,000 emails: <https://aws.amazon.com/ses>

The "via server123.your-host.net" warning that Gmail sometimes shows on `mail()` emails goes away the moment you switch to one of the above + verify your domain.

### 2. Page Content — `partials/main.php`

This is your main page HTML. Replace the boilerplate sample with your actual content.

### 3. Colors — `assets/css/source/critical.css`

Change the brand colors at the top:

```css
:root {
  --brand-primary: #3b82f6;    ← main brand color
  --brand-secondary: #8b5cf6;  ← second color
  --brand-accent: #f59e0b;     ← highlight color
  --brand-text: #1a1a1a;       ← text color
}
```

These are mapped to Tailwind utilities (`bg-primary`, `text-secondary`, etc.) via `@theme inline` in `style.css`.

### 4. Images — `assets/images/`

Drop your images here. Required files:
- `favicon.svg` — browser tab icon
- `logo.png` — used in emails
- `ogimage.png` — social sharing preview (1200x630)

### 5. Fonts — `assets/fonts/` + `assets/css/source/fonts.css`

The boilerplate ships with **Manrope** as the default font — 5 weights (400, 500, 600, 700, 800), latin subset, woff2-only. Manrope is open source under the SIL OFL license, free for commercial use. To swap in your own font:

```bash
# 1. Drop your .woff2 files into assets/fonts/<YourFont>/
# 2. Mirror the @font-face pattern in assets/css/source/fonts.css
#    (woff2-only, font-display: swap, one block per weight + style)
# 3. Update --brand-font in assets/css/source/critical.css :root
#    so your font-family name comes first in the stack
```

That's it — body text, Tailwind's `font-brand` utility, and any `var(--brand-font)` reference all sync through the one CSS variable.

**`font-display: swap` on every face.** The local `@font-face` blocks already have it. For a hosted kit, set it in the kit itself: Adobe Fonts → Web Projects → Font display: **swap**; Google Fonts → `&display=swap` in the CSS URL. Without it, text stays invisible until the font arrives.

**Don't ship `.woff` files.** Modern browsers (anything since ~2018) all use `.woff2` first; the `.woff` legacy is for IE9–11 only and is dead weight.

**For above-the-fold weights, add a `<link rel="preload">` in `partials/header.php`** so the font is fetched in parallel with CSS rather than after CSS parses. Only preload weights that actually appear on first paint — preloading everything is worse than preloading nothing.

### 6. Global Content — `data/global-content.php`

Add shared content variables here (e.g., repeating text, phone numbers) to reuse across pages. It also holds the structured data: `$business` (or `$business_locations` for several sites) and `$faqs`. See **SEO** below.

**Global values:** content and SEO text use a token, never the typed value: `<?= tokens('Call {phone}') ?>`. Built-ins `{phone}`, `{tel}`, `{email}`, `{year}` come from `config.php`; custom ones (`{price_day_pass}`) go in `$global_values` here. A built-in wins over a custom value of the same name; an unknown token stays as typed. Rules: `CLAUDE.md` > Global values.

### 7. Vendor Scripts — `$useSwiper` / `$useAos`

The boilerplate includes Swiper (sliders) and AOS (scroll animations) as vendor libraries, but loads them **only on pages that opt in**. The default in `config.php` is off, so a stripped landing page ships zero vendor JS/CSS (~185 KB saved).

To enable them on a page, override the flag **before** including `header.php`:

```php
<?php
require_once(__DIR__ . '/config/config.php');
require_once(__DIR__ . '/config/functions.php');

$useSwiper = true;  // page has a Swiper slider
$useAos    = true;  // page uses data-aos attributes

include(__DIR__ . '/partials/header.php');
include(__DIR__ . '/partials/main.php');
include(__DIR__ . '/partials/footer.php');
```

Each flag controls the `.css` preload in `header.php` and the `.js` script tag in `footer.php`. `script.js` already has a `typeof AOS !== "undefined"` guard, so the AOS init call is a no-op when AOS isn't loaded — the same compiled script works for both AOS-on and AOS-off pages.

---

## Folder Structure (What Goes Where)

```
project/
├── index.php                ← Homepage (don't rename)
├── thankyou.php             ← Thank you page after form submit (noindex, generate_lead)
├── robots.php / sitemap.php ← Served as /robots.txt and /sitemap.xml
├── ogimage.png              ← Social-share image (1200x630)
├── .github/workflows/       ← deploy.yml: GitHub → cPanel over FTPS (or SFTP), changed files only
├── tests/                   ← npm test: the deploy's checks (never ships)
│
├── partials/                ← PHP page sections
│   ├── header.php           ← <head> tag, meta, inline critical CSS
│   ├── main.php             ← Your page content goes here
│   ├── footer.php           ← Scripts, JS loading
│   ├── lead-form.php        ← The lead form (fields, honeypot, token, inline errors)
│   ├── jsonld.php           ← LocalBusiness + FAQPage JSON-LD
│   └── form.php             ← Form POST endpoint + email template
│
├── config/                  ← Your config (read by partials)
│   ├── config.php           ← Site settings, dynamic $basePath
│   ├── env.php              ← .env loader (env() helper)
│   ├── functions.php        ← Loads the helpers, e(), config warnings
│   ├── image.php / svg.php  ← imgx(), svgx(), svg_inline(), icon()
│   ├── security.php         ← Security headers + CSP (sent from PHP)
│   ├── tracking.php         ← GTM / GA4 / Meta Pixel from .env
│   ├── attribution.php      ← Lead attribution: checks, channel, intent score, record
│   ├── lead-email.php       ← The lead email's intent line and two sections
│   ├── autoreply.php        ← The auto-reply to the visitor
│   ├── forms.php            ← Inline form errors (JSON or redirect back)
│   └── rate-limit.php       ← Per-IP form rate limit (files in storage/)
│
├── lib/                     ← Bundled 3rd-party libraries
│   └── PHPMailer/           ← SMTP library (used when SMTP_HOST is set)
│
├── data/
│   └── global-content.php   ← Shared content variables
│
├── assets/
│   ├── images/              ← All images (auto-converts to WebP/AVIF)
│   ├── fonts/               ← Custom font files (woff2 only)
│   ├── css/
│   │   ├── source/          ← EDIT THESE (your CSS files)
│   │   ├── min/             ← Compiled output (committed, served live)
│   │   ├── live-edit.css    ← Quick fixes without rebuild — loads LAST
│   │   ├── vendor/          ← Third-party CSS (AOS, Swiper)
│   │   └── README.md        ← Folder reference
│   └── js/
│       ├── source/          ← EDIT THESE
│       ├── min/             ← Compiled output (committed, served live)
│       ├── live-edit.js     ← Quick fixes without rebuild — loads LAST
│       ├── vendor/          ← Third-party JS (AOS, Swiper)
│       └── README.md        ← Folder reference
│
├── CLAUDE.md                ← AI assistant rules for this project
└── build.js                 ← Build system (don't touch)
```

**Note:** Tailwind CSS 4 uses CSS-first configuration. Theme settings live in `assets/css/source/style.css` (`@theme inline` block), not in a separate config file.

**AI Rules:** `CLAUDE.md` contains rules for AI assistants (Claude, Cursor, Copilot, etc.) to follow when editing this project — path conventions, CSS placement rules, security guidelines, and more.

---

## CSS Files Explained

| File | What it's for | `@apply` works? | Needs `npm run dev`? |
|---|---|---|---|
| `css/source/critical.css` | Colors, containers, above-fold styles (header + first 2 sections) | Yes | Yes |
| `css/source/style.css` | Tailwind entry point + theme config (don't add custom styles here) | Yes | Yes |
| `css/source/custom.css` | Your custom CSS (section 3 onward) | Yes | Yes |
| `css/source/responsive.css` | Media query overrides (when Tailwind utilities aren't enough) | Yes | Yes |
| `css/source/reset.css` | Browser reset (rarely touch) | Yes | Yes |
| `css/source/fonts.css` | @font-face declarations only | No | Yes |
| **`css/live-edit.css`** | **Quick fixes on live site** | **No** | **No** |

### Using `@apply` in CSS

All CSS files (except `fonts.css` and `live-edit.css`) support Tailwind's `@apply` directive. Use TW4 syntax for `!important`:

```css
/* Correct TW4 syntax */
body { @apply bg-black!; }

/* Also works with custom theme colors */
.header { @apply bg-primary text-white; }
```

This works because each file has `@reference "tailwindcss"` and `@reference "./style.css"` at the top — these give `@apply` access to all utilities without injecting Tailwind's full output.

### Quick Fix on a Live Site

Need to fix something on a live site fast without running `npm`? Just edit `assets/css/live-edit.css` or `assets/js/live-edit.js` — they load last and override everything. Upload and done.

---

## Using Images in Your HTML

The boilerplate has two helper files for images:

- **`config/image.php`** — `imgx()` for raster images (JPEG/PNG → AVIF + WebP fallback)
- **`config/svg.php`** — `svgx()` and `svg_inline()` for SVG

Both are loaded automatically via `config/functions.php`. Place files in `assets/images/` and pass the path **without extension** — the helpers resolve `.jpg` / `.png` / `.jpeg` automatically.

### Regular images — `imgx()`

```php
<?php imgx('hero-banner', 'Hero Image', 'my-class'); ?>
```

What you get for free:
- AVIF + WebP versions auto-generated on first render and cached on disk
- Re-converted automatically if you replace the source file (mtime check)
- `width` + `height` attributes always emitted (no layout shift / CLS)
- `loading="lazy"` and `decoding="async"` by default
- `getimagesize()` cached per request

### With mobile version

```php
<?php imgx('hero-desktop', 'Hero', 'hero-img', 'hero-mobile'); ?>
```

The mobile variant is wired via `<picture><source media="(max-width: 767px)">` so the browser picks it on small screens.

### Hero / above-the-fold image (LCP optimization)

```php
<?php
imgx('hero', 'Hero', 'w-full', '', '', false, 768, [
    'fetchpriority' => 'high',
]);
?>
```

`'fetchpriority' => 'high'` tells the browser to fetch this image with priority — measurable LCP improvement. Combined with `$lazy = false` it's eager-loaded.

### Retina (2x) images

Drop a `hero@2x.jpg` next to your `hero.jpg`:

```
assets/images/hero.jpg       (e.g. 800×400)
assets/images/hero@2x.jpg    (e.g. 1600×800)
```

`imgx('hero', 'Hero')` automatically emits `srcset="hero.webp 1x, hero@2x.webp 2x"` so high-DPI displays get the sharper version. Disable with `['retina' => false]`.

### Advanced opts

```php
imgx('hero', 'Hero', '', '', '', true, 768, [
    'fetchpriority' => 'high'|'low'|'auto',  // browser priority hint
    'decoding'      => 'async'|'sync'|'auto', // default 'async'
    'width'         => 800,                   // override detected width
    'height'        => 600,                   // override detected height
    'retina'        => true,                  // auto @2x (default true)
    'sizes'         => '(max-width: 768px) 100vw, 50vw', // for responsive
]);
```

### SVG as image — `svgx()`

```php
<?php svgx('logo', 'Company Logo', 'logo-class'); ?>
```

Auto-detects width/height — including viewBox-only SVGs (most modern icons). Lazy + async decoding by default. Pass `$opts` array as 4th arg for eager loading or fetchpriority.

### SVG inline (for CSS / JS styling) — `svg_inline()`

```php
<?php svg_inline('icon-arrow', 'arrow-class'); ?>
```

Drops the SVG markup directly into HTML so paths/fills can be styled via CSS. Strips XML declarations automatically. Class merges with any existing class on the root `<svg>` (no duplicate `class=""` attributes).

> **Security note:** `svg_inline()` outputs raw SVG markup. SVG can contain `<script>` tags — only inline SVGs you control. Never inline user-uploaded SVG without sanitizing.

---

## Container Sizes

Wrap content in a container to center it with max-width:

```html
<div class="container">        <!-- 1280px (default) -->
<div class="container-sm">     <!-- 640px -->
<div class="container-md">     <!-- 768px -->
<div class="container-lg">     <!-- 1024px -->
<div class="container-2xl">    <!-- 1536px -->
<div class="container-max">    <!-- 1920px -->
<div class="container-full">   <!-- 100% with padding -->
```

---

## Contact Form Setup

The form is `partials/lead-form.php` (include it where the form goes); `partials/form.php` is its POST endpoint and email template. Out of the box:

- **Checks in this order:** per-IP attempt limit, honeypot, every field at once, reCAPTCHA v3 (score 0.5), per-IP send limit, then the email. Fields are checked before reCAPTCHA, so a typo doesn't burn the single-use token.
- **Inline errors, with or without JavaScript.** With JS (`script.js`) the form posts with `fetch` and each error appears under its field, focus on the first one. Without JS the handler sends the visitor back to the form (303) with the same errors and their typed values (kept for one request in a session that only starts on this error path). No `alert()`, no `history.back()`.
- **Rate limit:** `FORM_RATE_LIMIT` sends and `FORM_RATE_ATTEMPTS` posts per IP per `FORM_RATE_WINDOW` seconds (defaults 5 / 30 / 600), kept as small files in `storage/ratelimit/` (IP stored only as a salted hash). A bot that fills the honeypot gets the normal success answer and no email.
- **Lead attribution (company standard):** `assets/js/source/attribution.js` keeps, in the visitor's browser, the first visit, the latest campaign visit (UTM tags, gclid / gbraid / wbraid / msclkid / fbclid / ttclid / li_fat_id / gad_campaignid, landing page, referrer; each kept `ATTRIBUTION_DAYS` from its own time) and the journey since the last enquiry (visits, engaged time, pages and their names, device, clicks, earlier enquiries). It posts them in **one** hidden field, `attribution` (JSON), on every `data-lead-form` form. The server (`config/attribution.php`) checks them (allow-list, caps, personal values out of addresses, a forged plain field never wins) and works out the channel (the standard's nine rules: Paid Search, Paid Social, Email, AI Assistant, Organic Search, Organic Social, Other campaign, Referral, Direct), the ad platform from the click id, and the **intent score** (0 to 100: engaged time, pages, visits, the message's length and timing/budget words; HOT LEAD at 40+, WARM LEAD 20 to 39, NEW LEAD under 20). Nothing leaves the browser until the form is sent. Without JavaScript the form page's own address still gives its tags. Consent: `ATTRIBUTION_CONSENT` (`auto` reads Google Consent Mode; `banner` waits for `window.lpConsent(true|false)`; `none`).
- **The lead email** (`config/lead-email.php`), in the standard's format:

  ```
  HOT LEAD · Intent 45/100                                   first line
  (the form's rows: Full Name, Email Address, Contact Number, Notes; no Page or Received row)
  Where this lead came from
  Source: Paid Search (Google Ads)
  Campaign: Acme-Generic
  Keyword: blocked drain                                     only when set
  Ad: Banner-A                                               utm_content, paid channels only
  Landing page: https://example.com/offer/?utm_source=...    a link only on the site's own host
  Referral URL: https://www.example.org/list                 plain text, when there is a referrer
  First visit: 26 Nov (12 days ago) via Organic Search       only when it differs from the latest visit
  What they did
  3 visits · 6m 40s engaged · 7 pages
  Path: Home → Services → Pricing → About → Reviews → Contact +1 more
  Device: Mobile
  Clicked: Phone                                             only with click data
  Sent from: Contact page (Lead form) · Tue 9 Dec, 2:14 pm   SITE_TIMEZONE
  Previous enquiry: 2 Dec                                    only when there is one
  ```

  A row without a value is left out; no page-script data says "Not recorded" once. The footer carries the agency badge, the same one as the auto-reply (`$autoreply['badge']`). The section title rows use `$email_brand_colour` (config.php; black or white text, whichever reads better). The plain-text part ends (before the signature) with the **lead record** for a CRM or spreadsheet that reads the email: "— Lead record —", then one "Label: value" line each for the standard's eleven (Lead Source, Google Ads Campaign ID, Google Click ID, Landing Page, Referrer, Lead Source Date, Form Submitted From, First Touch Source, First Visit Date, First Touch Landing Page, First Touch Referrer; empty = `none`), then Lead Channel, Lead Platform, Intent Score, Visits, Engaged Seconds, Pages Viewed, Page Path, Device, Previous Enquiries, every value guarded against spreadsheet formulas. Settings (weights, words, labels, page names, referral exclusions, host lists): `$attribution_settings` in `config.php`; the browser gets the same values.
- **The auto-reply to the visitor** (`config/autoreply.php`, the company standard: every form sends one), sent after the lead email by the same transport, only once the honeypot, the checks and the limits passed: the logo on top (`EMAIL_LOGO_URL`, default `assets/images/logo.png`), "Hi <name>," (at most 40 characters; the name never goes in the subject), the thank-you line, the client's phone and email (`$phone_number`, `$emailcont`; each left out when empty), the value blocks, the sign-off and the agency badge at the bottom. Reply-To is the client's inbox (`$emailcont`, else the first `FORM_ADMIN_EMAIL`). A failed auto-reply is logged, never shown to the visitor. Settings in `$autoreply` (config.php):

  | Key | What | Empty |
  |---|---|---|
  | `enabled` | `AUTOREPLY=0` in `.env` switches it off | on by default |
  | `subject` | `{site}` = `$site` (no name placeholder) | |
  | `rating`, `reviews_url` | "Rated 4.9 on Google · Read our reviews" (text, no widget) | block left out |
  | `services` | up to 4 `['Name', 'https://...']` links | block left out |
  | `next_steps` | up to 2 `['Book a call', 'https://...']` links | block left out |
  | `badge` | in the footer of both emails: `src` (`EMAIL_BADGE_URL`, a PNG at 2x), `link`, `alt`, `hide` (only when the client asked) | no image: the alt text as the link |

**Images: set both URLs on every project.** The boilerplate ships no PNG logo or badge, so `EMAIL_LOGO_URL` (else `assets/images/logo.png` must exist) and `EMAIL_BADGE_URL` must point at real PNGs, or the emails show the alt text instead of the images.

- **Email:** `mail()` by default, PHPMailer SMTP when `SMTP_HOST` is set (see above). Multipart text + HTML for both emails, every header value stripped of line breaks (no header injection), every value HTML-escaped.
- **Success:** redirect to `thankyou`, which pushes one `generate_lead` event (see **Tracking**).
- **Posting from a non-PHP page** (static HTML, a Next.js export on the same host): errors come back in the query, `?form_error=<code>&form_fields=<name,name>#lead-form`, where code is `invalid`, `rate_limited`, `verify_failed`, `not_configured`, `send_failed` or `server_error`. With `Accept: application/json` the answer is `{"ok": false, "code": "...", "message": "...", "errors": {"field": "message"}}` (success: `{"ok": true, "redirect": ".../thankyou"}`). Without JS the success answer is a 303 to `thankyou`. The handler needs `config/config.php`, `env.php`, `security.php`, `forms.php`, `attribution.php`, `lead-email.php`, `autoreply.php`, `rate-limit.php`, `data/global-content.php` and `lib/PHPMailer/` (SMTP only).

**Load-bearing names, never rename:** `name="token"` + `class="recaptchaResponse"`, `name="honeypot"`, the `data-lead-form` attribute, the field names `full_name`, `email`, `contact_number`, `notes` (change them in `form.php` too; `notes` is also the intent score's message, `message_fields`), and `form_name` (the Sent from line; keep it equal to `data-form-name`). Only one form per page carries `id="lead-form"` (the no-JS error redirect scrolls to it).

**Test locally without sending mail:** in `.env` on a local host set `MAIL_DRY_RUN=1` and leave `RECAPTCHA_SECRET_KEY` empty. The form then skips the captcha and writes each email to `storage/mail/*.eml`: the lead email AND the auto-reply (two files per send). Open the page with `?utm_source=google&utm_medium=cpc&utm_campaign=TEST&gclid=TEST`, look at two more pages, send the form with a message that says "quote", and check the `.eml` files: the intent line first, Source `Paid Search (Google Ads)`, the Path, Sent from in your time zone, the lead record at the end of the text part; the auto-reply to the visitor's address with the logo, the badge and no name in the subject. `npm test` runs the same checks (`tests/attribution.test.mjs`, needs the `php` CLI). Both switches are ignored on a live host (there, an empty secret refuses every submission).

### Upgrading a page built on v2.2.0 or older

The form contract changed in v2.3.0: the browser posts one `attribution` JSON field instead of the old hidden fields, and the server ignores the old plain names. Copy these files from v2.3.0 together (never one without the others):

- `config/attribution.php`, `config/lead-email.php`, `config/autoreply.php` (the last two are new)
- `partials/form.php`, `partials/footer.php` (prints the settings), `partials/lead-form.php` (or add `<input type="hidden" name="form_name" value="Lead form">` to your own form)
- `assets/js/source/attribution.js` and `assets/js/min/attribution.min.js` (or rebuild with `npm run build`)
- `config/config.php`: add the `$attribution_settings`, `$email_brand_colour`, `$email_logo_url` and `$autoreply` block (below `$attribution_consent`) and set the brand colour; keep the rest of your config.
- `.env` (new): `AUTOREPLY` (`0` = off), `EMAIL_LOGO_URL`, `EMAIL_BADGE_URL` (set both URLs for the images to show).

Then send a dry-run lead (above) and check both `.eml` files. A visitor's stored visits from the old script carry over once.

---

## Tracking

Set the IDs in `.env`; nothing loads while they are empty, and each ID is checked against its format before it reaches the page.

| `.env` | Loads |
|---|---|
| `GTM_ID=GTM-XXXXXXX` | Google Tag Manager (head + noscript). Preferred: put GA4, Google Ads and Meta tags in the container. |
| `GA4_ID=G-XXXXXXXXXX` | gtag.js directly, only when there is no `GTM_ID`. |
| `META_PIXEL_ID=...` | Meta Pixel base code + PageView, when the pixel is not in GTM. |

Don't set `GA4_ID` or `META_PIXEL_ID` for tags that already live in the GTM container: every page view would count twice.

**The conversion:** after the server accepts a form, the thank-you page pushes **one** event to the dataLayer:

```js
{ event: 'generate_lead', form_name: 'Lead form', lead_source: 'google', lead_medium: 'cpc',
  lead_channel: 'Paid Search', intent_score: 45 }
```

`lead_channel` and `intent_score` use the same rules and weights as the lead email (GA4 audiences by channel or intent: add them as event parameters in the tag). In GTM, fire the GA4 `generate_lead` event, the Google Ads conversion and the Meta `Lead` event on a Custom Event trigger `generate_lead`. Without GTM, the page calls `gtag('event', 'generate_lead')` and `fbq('track', 'Lead')` itself. A refresh or a direct visit to the thank-you page pushes nothing.

---

## SEO

- **Titles:** `$page_title` per page + `$site` (the brand). OG and Twitter tags follow, all escaped. `og:url` is the page's canonical.
- **Structured data:** fill `$business` in `data/global-content.php` (pick a specific type such as `Dentist` or `Plumber` when one fits; `$business_locations` for several sites) and `$faqs` (question => answer). `partials/jsonld.php` prints LocalBusiness and FAQPage JSON-LD; nothing prints while they are empty. FAQ answers must also be visible on the page, word for word. Check with Google's Rich Results Test.
- **robots.txt / sitemap.xml:** generated (`robots.php`, `sitemap.php`) so the URLs are absolute on any host. List extra pages in `$sitemap_pages` in `config.php`; the thank-you page is never listed. `ROBOTS_DISALLOW=1` in `.env` blocks all crawlers (staging). In a subfolder of a client's site, robots.txt only counts at the domain root: add the `Sitemap:` line to the client's own robots.txt.
- **Thank-you page:** `noindex`, its own canonical, no JSON-LD.

---

## Security

- **Private files:** a rewrite rule denies every dot-file and dot-folder first (`.env`, `.git`, `.deploy-manifest`), with `/.well-known/` left open for SSL validation. It works on Apache and LiteSpeed, where a `<FilesMatch>` block alone has failed before. Markdown, archives, dumps, logs, `config/`, `data/`, `lib/`, `storage/`, `partials/` (except the form endpoint), `.claude/` and `docs/` are blocked too.
- **Include guard:** every PHP include returns 403 when requested directly (`LP_APP`), so the files stay closed on hosts that ignore `.htaccess` (nginx).
- **Headers, sent from PHP too:** `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS (`max-age=31536000`, HTTPS only, no `includeSubDomains`/`preload` because the page may sit in a subfolder of a client's domain), `X-Powered-By` removed.
- **Content-Security-Policy:** built from what the page loads (GTM / GA4 / Meta / reCAPTCHA). It starts as `Content-Security-Policy-Report-Only`: open every page, read the browser console, add missing hosts to `$csp_extra` in `config.php`, then set `CSP_MODE=enforce` in `.env`.
- **PHP version:** 8.1 minimum. On cPanel pick 8.3 or 8.4 in **MultiPHP Manager**.
- Kept from before: host allowlist (`ALLOWED_HOSTS`), header-injection-safe email, token-gated debug, escaped output.

---

## Icons

Repeated icons come from one cached sprite instead of inline `<svg>` markup on every page: `<?php icon('arrow-right', 'h-4 w-4'); ?>`. Add a `<symbol id="name" viewBox="...">` to `assets/images/icons.svg`; the symbols stroke with `currentColor`, so text colour classes apply. Pass a third argument (`icon('lock', 'h-6 w-6', 'Secure')`) when the icon carries meaning. For a one-off SVG that CSS must reach into, `svg_inline()` is still the tool.

---

## Debugging on Live

Errors show on local hosts automatically. On a live host `?debug=1` does nothing; set a long random `DEBUG_TOKEN` in `.env` and open:

```
https://yoursite.com/?debug=<your DEBUG_TOKEN>
https://yoursite.com/landing-page/?debug=<your DEBUG_TOKEN>
```

Clear `DEBUG_TOKEN` again when you are done.

---

## BrowserSync (Dev Server)

`npm run dev` auto-detects your local server:

1. Tries `http://projectname.test` (Laragon)
2. Falls back to `http://localhost/projectname`

If it guesses wrong, set it manually:

```bash
# Windows PowerShell
$env:LOCAL_URL="http://mysite.test"; npm run dev

# Windows CMD
set LOCAL_URL=http://mysite.test && npm run dev

# Mac/Linux
LOCAL_URL=http://mysite.test npm run dev
```

---

## Quick Reference

| I want to... | Do this |
|---|---|
| Start a new project | Copy folder, `npm install`, edit `config.php` |
| Change colors | Edit `assets/css/source/critical.css` `:root` variables |
| Add page content | Edit `partials/main.php` |
| Add images | Drop into `assets/images/`, use `imgx()` |
| Fix something on live | Edit `assets/css/live-edit.css` and upload |
| Change email template | Edit `partials/form.php` |
| Change thank you page | Edit `thankyou.php` |
| Upload to server | Push to `main` (GitHub workflow), or `npm run package` and upload the ZIP |
| See errors on live | `?debug=<DEBUG_TOKEN>` (set the token in `.env`) |
| Add tracking | `GTM_ID` (or `GA4_ID` / `META_PIXEL_ID`) in `.env` |
| Add schema | `$business` and `$faqs` in `data/global-content.php` |
| Build without Tailwind | `npm run build -- --no-tailwind` |
| Test the form locally | `MAIL_DRY_RUN=1` in `.env`, check `storage/mail/` |
