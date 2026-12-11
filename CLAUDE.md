# CLAUDE.md — rules for AI assistants working in this project

Universal rules for this boilerplate. Anything client-specific (brand colours, fonts, breakpoints, container width) lives in `PROJECT-NOTES.md`, **not here**.

Read `PROJECT-NOTES.md` before building anything. If it doesn't exist, copy `PROJECT-NOTES.template.md` to `PROJECT-NOTES.md` and fill it in — don't guess the client's conventions.

---

## Stack

PHP 8.1+ (no framework, no Composer) + Tailwind CSS 4 (optional: custom CSS builds too) + a Node build script. Apache or LiteSpeed with `mod_rewrite`. Deployed to cPanel by the GitHub workflow (`.github/workflows/deploy.yml`, changed files only) or by uploading a ZIP — **often into a subfolder of a client's existing website**, which is why nothing may assume it runs at the domain root.

---

## Hard rules

### Paths

Every web-facing path goes through `<?= $basePath ?>`. Never a leading `/`, never a relative path.

```php
<img src="<?= $basePath ?>assets/images/logo.png">          <!-- correct -->
<form action="<?= $basePath ?>partials/form">                <!-- correct -->
<img src="/assets/images/logo.png">                          <!-- breaks in a subfolder -->
```

`$basePath` is derived in `config/config.php` by comparing the project directory against `DOCUMENT_ROOT`, so the same code works at the domain root, in a subfolder, in a deep subfolder, and on localhost.

### Images

Never write a raw `<img>` for a project image. Use the helpers in `config/`:

```php
imgx('hero', 'Alt text');                       // AVIF + WebP + fallback, width/height, lazy
imgx('hero', 'Alt', 'w-full', '', '', false, 768, ['fetchpriority' => 'high']);  // LCP hero
svgx('logo', 'Company logo', 'h-10');           // SVG as <img>
svg_inline('icon-arrow', 'w-4 h-4');            // SVG inline, so CSS can style paths
```

Pass the path **without extension**, relative to `assets/images/`. The helper resolves `.jpg`/`.png`/`.jpeg`.

Raw `<img>` in the **email template** is correct and expected — `imgx()` emits `<picture>` with AVIF sources and relative URLs, which mail clients don't support.

**Filenames must be lowercase.** Windows and macOS are case-insensitive, Linux servers are not. `Hero.jpg` referenced as `hero.jpg` works locally and 404s in production.

### CSS — which file for what

| File | Use for | `@apply`? |
|---|---|---|
| `critical.css` | Brand tokens (`:root`), containers, above-fold styles | yes |
| `style.css` | Tailwind entry + `@theme inline` map — **no custom styles here** | yes |
| `custom.css` | Your custom CSS, section 3 onward | yes |
| `responsive.css` | Media queries Tailwind utilities can't express | yes |
| `reset.css` | Browser reset — rarely touch | yes |
| `fonts.css` | `@font-face` only | no |
| `live-edit.css` | Emergency fixes on a live site, no rebuild | no |

Prefer Tailwind utilities in the markup. Reach for custom CSS only when utilities genuinely can't express it.

Layer order is `@layer theme, base, components, utilities;` and `reset.css` is wrapped in `@layer base` — don't unwrap it, or blanket rules like `* { margin: 0 }` will beat every Tailwind utility.

Tailwind 4 `!important` syntax is trailing: `@apply bg-black!`, not `!bg-black`.

### Forms

`partials/lead-form.php` is the form markup and `partials/form.php` the only form handler. These are load-bearing and must never be renamed:

- `name="token"` — reCAPTCHA (populated by JS via `class="recaptchaResponse"`)
- `name="honeypot"` — bot trap
- `data-lead-form` on the `<form>` — the attribution script adds its one hidden field (`attribution`, JSON) and `script.js` sends it with inline errors

Rename either and the form breaks **silently**: the token goes empty so every submission is rejected, or the honeypot stops firing so every bot gets through. See `.claude/skills/form-rewire/SKILL.md` before changing anything about the form.

**Phone validation is Australian-only** — `/^0[23478]\d{8}$/` against a digits-stripped value. Every project on this boilerplate is AU. Don't substitute an international pattern.

### Security — non-negotiable

- Values reaching an email header go through `header_safe()`. `strip_tags()` does not remove `\r\n`.
- Form errors go back as JSON (JS submit) or a 303 redirect with inline errors (no JS), never `alert()` + `history.back()`. JSON is encoded with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`. Never `addslashes()`.
- Every PHP include starts with the `LP_APP` guard (403 on a direct request). Keep it on new includes.
- Escape every value that reaches the page with `e()`, config values included.
- Secrets live in `.env`, never in `config/config.php`. `config.php` is for public values that appear in rendered HTML.
- `svg_inline()` emits raw markup — only ever inline SVGs you control.
- Set `ALLOWED_HOSTS` in `.env` for production. Left blank, host-header injection protection is **off**, and `$_SERVER['HTTP_HOST']` flows into canonical URLs, OG tags, and the outgoing email `From:`.

### Global values

A value shown in more than one place (phone, email, a price, the hours) is a token, `{name}`. Content and SEO text (titles, descriptions, FAQ answers, JSON-LD) use the token, **never the typed value**, so one change shows everywhere. Print with `tokens()` (`config/global-values.php`, loaded by `functions.php`):

```php
<p><?= tokens('Call {phone} for a {price_day_pass} day pass.') ?></p>   <!-- values escaped for HTML -->
<a href="tel:<?= tokens('{tel}') ?>"><?= tokens('{phone}') ?></a>
<meta name="description" content="<?= e(tokens($description, false)) ?>">   <!-- plain text, then escaped -->
```

- Built-ins (from `config/config.php`, never set elsewhere): `{phone}` (`$phone_number`), `{tel}` (digits and `+` only, for `tel:` links), `{email}` (`$emailcont`), `{year}`.
- Custom values: `$global_values` in `data/global-content.php`, e.g. `'price_day_pass' => '$25'`. Names: lowercase `a-z`, `0-9`, `_`.
- A built-in wins over a custom value of the same name. An unknown token, or a built-in still empty, stays as typed: find it in QA, never blank it.

### Email

Body is a `<<<HTML` heredoc. **Heredocs do not execute PHP tags** — a `<?=` echo tag inside one lands in the client's inbox as literal source. Interpolate with `{$var}`, and escape *before* the heredoc into a separate variable.

CSS custom properties don't work in email clients. Write brand hex values directly; `var(--brand-primary)` renders as nothing.

---

## Build

```bash
npm run dev        # watch + BrowserSync at localhost:3000
npm run watch      # watch only, no BrowserSync
npm run build      # compile minified CSS/JS
npm run package    # compile + ZIP for cPanel
```

Compiled output in `assets/css/min/` and `assets/js/min/` is **committed** — the server needs it and has no Node.

After editing any `.php`, the Tailwind class scan re-runs. A class that only appears in a PHP string that Tailwind can't see statically won't be generated — write full class names, never `"bg-" . $color`.

---

## Vendor scripts

Swiper and AOS are off by default (~185 KB saved). Opt in **before** including `header.php`:

```php
require_once(__DIR__ . '/config/config.php');
$useSwiper = true;
$useAos    = true;
include(__DIR__ . '/partials/header.php');
```

---

## Layout of the repo

```
index.php  thankyou.php          entry points (robots.php, sitemap.php: /robots.txt, /sitemap.xml)
partials/  header, main, footer, lead-form, jsonld, form
config/    config.php, env.php, functions.php, image.php, svg.php, security.php,
           tracking.php, attribution.php, lead-email.php, autoreply.php, forms.php,
           rate-limit.php, global-values.php (tokens())
data/      global-content.php
lib/       PHPMailer (bundled, no Composer)
assets/    css/{source,min,vendor}  js/{source,min,vendor}  images  fonts
.claude/   agents, skills, commands for AI assistants
```

`config/`, `data/`, `lib/` and `storage/` are blocked from the web by `.htaccess`, and every dot-file by a rewrite rule.

---

## When you're unsure

Ask. Do not guess a brand colour, a breakpoint, or a container width — read `PROJECT-NOTES.md`, or read `critical.css` and `style.css` directly. Wrong assumptions produce markup that looks right and drifts from the design system.
