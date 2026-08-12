# Boilerplate Correctness & PHP Compatibility — Design

**Date:** 2026-08-12
**Project:** `tw-landing-boirlerplate`
**Status:** Approved for planning
**Sub-project:** 1 of 4

---

## Context

This boilerplate has shipped 100+ landing pages and works. This is not a rewrite —
it closes 14 verified defects and makes the version-compatibility story explicit.

Two constraints shape every decision below, both discovered during brainstorming
rather than assumed:

1. **The landing page is usually deployed into a subfolder of a client's existing
   website.** The PHP version is therefore set by the *parent* site and cannot be
   changed — raising it would risk breaking the client's main site. In practice
   this is often PHP 7.4.
2. **Not every project goes through GitHub.** Many are deployed by building a ZIP
   locally and uploading it via cPanel File Manager, or by editing files directly
   on the live server. `npm run package` → ZIP → cPanel is the *primary* deploy
   path. Any CI added later must call the same scripts, never reimplement them,
   so a GitHub-deployed site and a hand-uploaded site are byte-identical.

Scope is forward-only: existing live sites are not retrofitted.

---

## Verified defect list

Each was confirmed against the source, not inferred.

| # | Location | Defect |
|---|---|---|
| 1 | `partials/form.php:107` | Non-capturing `catch` — PHP 8.0+ only; fatal parse error on 7.4 |
| 2 | `config/svg.php:31` | `string\|false` union return type — PHP 8.0+ only |
| 3 | `config/image.php:82` | `string\|false` union return type — PHP 8.0+ only |
| 4 | `partials/form.php:6` | `curl_init()` unguarded; missing ext-curl throws `Error`, which `catch (Exception)` does not catch → 500 instead of a message |
| 5 | `partials/form.php:371` | `catch (Exception $e)` should be `catch (Throwable $e)` |
| 6 | `partials/form.php:137` | `$recap->score` read without `isset` — a v2 key yields a misleading failure |
| 7 | `partials/form.php:153` | `/^0[2\|3\|4\|7\|8]\d{8}$/` — `\|` inside a character class is a literal pipe, so `0\|12345678` validates |
| 8 | `partials/form.php` email body | Field values interpolated into HTML without `htmlspecialchars()` |
| 9 | `config/image.php:124` | `@imagewebp()` called without `function_exists` guard — fatal `Error` on a GD build lacking WebP |
| 10 | `build.js:209` | `excludePatterns` does not match README claims; source CSS/JS, `build.js`, `package.json`, `README.md` ship to production |
| 11 | *(missing file)* | No `.gitattributes`; working tree is CRLF, HEAD blobs are LF |
| 12 | `.htaccess:98,107` | Apache 2.2 `Order allow,deny` — 500s on 2.4 without `mod_access_compat` |
| 13 | `.htaccess:90` | `X-XSS-Protection` — deprecated, removed from browsers, was itself an XSS vector |
| 14 | `README.md` | Claims PHP 7.4+ (false), claims ZIP excludes it does not, references `.claude-template/` deleted in `0238bd4` |

### Evidence

Verified with PHP 8.4.21:

- All 12 project PHP files pass `php -l`.
- Bundled PHPMailer 6.9.1 completes `preSend()` — full header and MIME
  construction, the exact path `sendViaSmtp()` uses — with zero deprecation
  output. **No PHPMailer upgrade is required for PHP 8.4.**
- Defects 1–3 are the only PHP 8.0+ constructs in the codebase.

Image encoding, measured with sharp on a 1600×900 photographic source:

| Format | Size | vs JPEG | Encode |
|---|---|---|---|
| JPEG q82 (source) | 42.9 KB | — | — |
| WebP q80 | 17.9 KB | −58% | 128 ms |
| AVIF q50 | 11.2 KB | −74% | **1231 ms** |

The 1231 ms figure drives the image architecture below. GD's AVIF encoder is
typically slower than sharp's, so treat it as a floor.

Email deliverability, measured by reconstructing the exact message the `mail()`
path emits and scoring it with SpamAssassin:

| Message | Score (threshold 5.0) | Rules firing |
|---|---|---|
| Current `mail()` output | **3.4** | `FREEMAIL_FORGED_REPLYTO` 2.5 · `MIME_HTML_ONLY` 0.1 · `DKIM_ADSP_NXDOMAIN` 0.8\* |
| With the changes below | **0.8** | `DKIM_ADSP_NXDOMAIN` 0.8\* only |

\* `DKIM_ADSP_NXDOMAIN` is a test-harness artifact — the fixture domain does not
resolve. On a real domain it does not fire, making the effective before/after
**2.6 → 0.0**.

`FREEMAIL_FORGED_REPLYTO` alone was 73% of the score, and it fires on every
submission where the lead uses a free provider.

The rule's own definition explains why it is weighted so heavily:

```
meta   FREEMAIL_FORGED_REPLYTO  __freemail_hdr_replyto && !FREEMAIL_FROM && !__freemail_safe
score  FREEMAIL_FORGED_REPLYTO  1.199  2.503  1.204  2.095
```

"Reply-To is freemail, From is a business domain" is the classic phishing
signature — a spoofed corporate From with replies redirected to a personal free
account. This form produces that exact shape for entirely legitimate reasons.
The four scores are SpamAssassin's score sets; a production server with Bayes
and network tests runs set 3, so the real-world cost is **2.1–2.5**.

**How often this fires, measured against live data.** Lead addresses from four
of this boilerplate's deployed projects: `…@gmail.com`, `…@live.com`,
`…@aol.com`, `…@live.com.au` — 4 of 4 freemail. The penalty applies to
effectively every notification, not an unlucky subset.

---

## Architecture

### 1. Version compatibility — three tiers

| Tier | Value | Enforcement |
|---|---|---|
| Syntax floor | PHP 7.4 — every file must *parse* | Mechanical, via `npm run check` |
| Target | PHP 8.1+ — recommended | Documented; runtime-detected |
| Capabilities | Whatever the host provides | `function_exists()` probes, surfaced to the developer |

Defects 1–3 are fixed by restoring `$e` to the catch and moving the union return
types into `@return` docblocks. No behavioural change on PHP 8.x.

The boilerplate does not demand a PHP version. It runs everywhere down to 7.4 and
reports precisely what is degraded on the host it finds itself on.

### 2. Compatibility verification — two layers

**Layer 1 — multi-binary lint (primary).** Laragon installs each PHP version at
`C:\laragon\bin\php\php-<version>\php.exe`. The check script globs that directory,
plus `PATH`, plus Herd and Valet locations on macOS, and runs `php -l` on every
project file against every binary found, printing a version × file matrix. If a
7.4 binary is present this is a genuine 7.4 parser verdict.

**Layer 2 — construct scanner (fallback).** When no pre-8.0 binary exists, a
zero-dependency scanner flags PHP 8.0+ only constructs: non-capturing `catch`,
union types in signatures, `?->`, `match(`, named arguments, promoted constructor
properties, `str_contains` / `str_starts_with` / `str_ends_with`, `enum`,
`readonly`, `: never`.

Layer 2 is a documented heuristic, not a parser. It will not catch everything a
real 7.4 parser rejects. It targets the failure mode that actually occurs: a
PHP 8 idiom pasted into a file months later, by a human or by an AI assistant.
Layer 1 is the authoritative check whenever a 7.4 binary is available.

### 3. Image pipeline — build-time primary, runtime fallback

**Build time** (new `build.js` step, sharp as a devDependency that never ships):
scan `assets/images/**` for `.jpg` / `.jpeg` / `.png`; emit `.webp` (q80) and
`.avif` (q50, effort 4) beside each source; skip when the output is already newer
than its source, matching the existing PHP mtime logic. `@2x` retina files are
ordinary files and convert without special handling. Runs on `build`, on
`package`, and once at `dev` startup.

**Runtime** (`config/image.php`, demoted to safety net):

```
imgx('hero')
  → resolve hero.jpg
  → hero.avif exists on disk?  → emit <source type="image/avif">   (serve only, never encode)
  → hero.webp exists on disk?  → emit <source type="image/webp">
     else GD + imagewebp?      → encode once (~130 ms), then serve
  → always emit <img src="hero.jpg" width height>                  (unchanged)
```

`convertToAvif()` is removed — build-time owns AVIF, and runtime AVIF is the
1231 ms trap. `convertToWebp()` remains as the fallback and gains the
`function_exists('imagewebp')` guard (defect 9).

Three properties this buys, each tied to a constraint above:

- **AVIF works on PHP 7.4.** The host never encodes it, so GD AVIF support is
  irrelevant. This is what makes the locked PHP floor acceptable.
- **No write permission needed on the client's server.** Runtime conversion
  writes new files into a live website directory; when the landing page is a
  subfolder inside a client's WordPress site, files materialising on disk is
  exactly what security scanners such as Wordfence alert on.
- **The slow path can never reach a visitor.** Worst case on an unbuilt image is
  one 128 ms WebP encode, not a 1231 ms AVIF encode paid for by a click.

Generated `.webp` / `.avif` are **committed**, consistent with the existing
decision to commit `assets/css/min/`. This is what makes the ZIP path and any
future FTP path produce byte-identical servers. `.gitignore` needs no change —
it does not currently exclude them — but `.gitattributes` must mark `.webp` and
`.avif` binary so the new `eol=lf` normalisation never touches them.

### 4. Email deliverability

The transport choice is unchanged: `mail()` by default, SMTP when `SMTP_HOST` is
set. What changes is the message itself and the diagnostics around it. Four
changes, in measured-impact order.

**a. Smart `Reply-To` (worth 2.5 points).** Today `form.php:335` always sets
`Reply-To: <lead email>`. When the lead is on a freemail provider that mismatches
the `no-reply@<clientdomain>` From address, which SpamAssassin reads as forgery.

New behaviour — set `Reply-To` only when the lead's domain is *not* freemail:

```
lead domain ∉ freemail list  → Reply-To: <lead>        (no penalty, full convenience)
lead domain ∈ freemail list  → no Reply-To header;
                               "Reply to this lead: <address>" rendered as the
                               first line of the email body, as a mailto: link
```

The address is never lost — it moves from a header into a prominent, clickable
body line. Freemail list: gmail, googlemail, yahoo (all ccTLDs), hotmail, outlook,
live, msn, aol, icloud, me, mac, proton, protonmail, gmx, yandex, mail.ru,
zoho, fastmail, tutanota, hey.com. Stored in `config/config.php` so it is
editable per project.

**b. `multipart/alternative` with a real plain-text part.** The SMTP path already
builds `AltBody` (`form.php:104`); the `mail()` path — the one actually used —
sends HTML only. Both transports converge on the same two-part message. Small
SpamAssassin gain, larger real-world gain: Gmail weighs a genuine text part more
heavily than SpamAssassin does. The text part is authored, not `strip_tags()`
output, so it reads properly.

**c. Encoding.** Replace `Content-Transfer-Encoding: 8bit` with
`quoted-printable`, wrapped at 76 characters. 8bit requires the receiving MTA to
advertise 8BITMIME; QP is universally safe. Wrapping at 76 also clears
`MIME_QP_LONG_LINE`.

**d. Drop `X-Mailer: PHP/<version>`.** The comment at `form.php:339` claims a
missing X-Mailer is penalised; advertising the exact PHP version is the greater
risk. Omit it, or let `config.php` set a neutral value.

**SPF / DMARC probe — the part SpamAssassin cannot see.** This is the dominant
real-world failure mode for the subfolder deployment shape. `From:` is derived
from the host, so a page in a subfolder of `client.com` sends as
`no-reply@client.com`. If that client's email is on Google Workspace or
Microsoft 365 — most are — their SPF authorises Google's or Microsoft's servers,
not the cPanel box the landing page sits on. `mail()` then fails SPF, DKIM
cannot align, and a `p=quarantine` or `p=reject` DMARC policy junks or bounces
the message. Those receiving-server penalties stack on top of the content score.

So `get_runtime_capabilities()` gains a DNS probe, executed only in the warnings
path and cached:

- `dns_get_record($emailDomain, DNS_TXT)` → locate `v=spf1 …`
- `dns_get_record('_dmarc.' . $emailDomain, DNS_TXT)` → locate `v=DMARC1; p=…`

It reports rather than resolves SPF recursively:

```
[Email] SPF for client.com includes _spf.google.com — this domain's mail is hosted
        at Google. mail() from this server will likely fail SPF. Set SMTP_* in .env.
[Email] DMARC for client.com is p=reject — failing mail will be rejected, not junked.
[Email] No SPF record found for client.com — deliverability will be unpredictable.
```

Deliberately a heuristic, matched against the known-host include list
(`_spf.google.com`, `spf.protection.outlook.com`, `_spf.mail.yahoo.com`,
`spf.messagingengine.com`, `_spf.zoho.com`). Full SPF evaluation requires
recursive resolution and the server's own egress IP; that is out of proportion
to the goal, which is to tell you *"fill in SMTP on this one"* at deploy time
instead of when a lead goes missing.

### 5. Email template extraction

Today the notification email's HTML lives in heredoc strings inside
`partials/form.php`, interleaved with `header_safe()`, reCAPTCHA verification,
honeypot checks, and transport selection. Presentation and security occupy the
same 380-line file.

This matters because of how the boilerplate is actually used. The per-project
workflow is: design the landing page, then instruct an AI assistant to *"connect
the form to the HTML"* — which rewires the form fields and redesigns the
notification email to match that client's branding. Under the current structure
that instruction requires editing presentation markup embedded inside the
security-critical handler.

Extract to `partials/email-template.php`:

```
render_email_html(array $fields, array $meta): string
  $fields — ordered [label => value], already escaped by the caller
  $meta   — ['site', 'logoUrl', 'baseUrl', 'year', 'replyToNotice']
```

`form.php` retains validation, sanitisation, header construction, and transport
selection, and calls the template for the body. `replyToNotice` carries the
freemail reply line (§4a) so the template controls its placement and styling
rather than having it injected.

**What actually varies per project** — established by comparing four live
deployments, which are otherwise pixel-identical in layout:

| Variable | Source |
|---|---|
| Header bar background | client brand |
| Footer bar background + text colour | client brand (one of the four uses a dark footer) |
| Logo | `assets/images/logo.png` |
| Copy — request noun, sign-off name, follow-up line | client |

These are written directly into the template by the AI when the form is wired to
the page. They are deliberately **not** config variables: the surface is small,
it changes once per project, and a config indirection would add a second place
to look without removing any work.

The contract the template must honour:

- Every value in `$fields` is pre-escaped; the template must not re-escape.
- The template returns a string; it must not echo or set headers.
- The plain-text alternative (§4b) is generated from `$fields` directly, not by
  stripping tags from the returned HTML — so a redesign can never silently
  degrade the text part.

**Brand tokens were considered and rejected.** An earlier iteration proposed
parsing `--brand-*` from `critical.css` at build time into a
`config/brand-tokens.php`. It is unnecessary: the AI redesigning the email is
already reading the page design and will write the correct values directly. A
generated token file would be a second source of truth that can drift from the
CSS whenever someone edits colours on a live server without rebuilding.

The `"connect the form to the HTML"` instruction itself is a repeatable workflow
and a natural candidate for a project skill — deferred to sub-project 4.

### 6. Capability reporting

`get_config_warnings()` in `config/functions.php` already renders as a dev-only
red banner and an always-present HTML comment near `</head>`. It is extended
rather than replaced:

```
[Runtime] PHP 7.4.33 — below recommended 8.1. Site works; AVIF runtime conversion unavailable.
[Runtime] GD: yes (webp: yes, avif: no) · curl: no — reCAPTCHA using stream fallback
[Assets] 3 images have no pre-built .webp/.avif — run `npm run build` and re-upload
```

The `[Assets]` line covers the case where an image is uploaded straight to cPanel
and nobody rebuilds — today nothing anywhere reports this.

---

## Component changes

### `partials/form.php`
- Restore `$e` to the PHPMailer catch (defect 1).
- `catch (Exception $e)` → `catch (Throwable $e)` (defect 5).
- Guard `curl_init()`; fall back to `file_get_contents()` with a POST stream
  context for reCAPTCHA verification; if neither transport exists, fail with a
  clear message rather than a 500 (defect 4).
- `isset($recap->score)` before the threshold comparison (defect 6).
- `[2|3|4|7|8]` → `[23478]` (defect 7).
- `htmlspecialchars()` on every value interpolated into the email HTML (defect 8).
- Move the phone pattern to `config/config.php` as `$phone_pattern`, defaulting
  to the current AU rule, overridable per client.
- Smart `Reply-To` — set only for non-freemail lead domains; otherwise render the
  address as the first body line (architecture §4a).
- Build `multipart/alternative` in the `mail()` path with an authored plain-text
  part, matching what the SMTP path already does (§4b).
- `Content-Transfer-Encoding: quoted-printable`, wrapped at 76 chars (§4c).
- Remove the `X-Mailer: PHP/<version>` header (§4d).
- Make the subject template a `config.php` value rather than the hardcoded
  "New Loan Request from …" — it is boilerplate text on a non-loan project.
- Move the email HTML out to `partials/email-template.php` (§5); retain
  validation, sanitisation, headers and transport here.

### `partials/email-template.php` (new)
- `render_email_html(array $fields, array $meta): string` — presentation only.
- Ships the **house style** as its default, not the current `#CAB644` mustard
  header. Reference implementations from four live projects (Nexus Psychology,
  Sameday Gutter Cleaning, Flowsafe Plumbing, Mr Grout) are the same layout every
  time: dark header bar, centred logo, "Dear Team," greeting, bordered detail
  table, follow-up line, sign-off, footer bar. Only four things vary between
  them — header background, footer background, logo, and copy strings.
- Logo `<img>` carries `width`, `height`, and an inline `color` /
  `font-size` / `font-weight` style. `color` on an `<img>` styles its **alt
  text**: Outlook blocks remote images by default, so on a dark header bar the
  logo otherwise degrades to dark-on-dark — an empty coloured band. Styled alt
  text renders the company name in white instead. Explicit `height` prevents
  reflow as the logo loads.

### `config/image.php`
- Drop the union return type, keep it as `@return` (defect 3).
- Delete `convertToAvif()`.
- Guard `convertToWebp()` with `function_exists('imagewebp')` (defect 9).
- `imgx()` serves pre-built `.avif` when present; never encodes AVIF.

### `config/svg.php`
- Drop the union return type, keep it as `@return` (defect 2).

### `config/config.php`
- Add a minimum-version guard as the **first executable statement**, before any
  `require` of `image.php` or `svg.php`. On PHP < 7.4 it emits a plain-text
  "requires PHP 7.4 or newer, found X" page and exits.

  This ordering is load-bearing. A parse error cannot be caught at runtime — PHP
  parses an entire file before executing any of it. But `index.php` requires
  `config.php` *before* `functions.php` pulls in `image.php`, so the guard runs
  and exits before the file containing 7.4-only syntax (`??=` at
  `image.php:267`) is ever parsed. A guard placed anywhere later would not fire.
- Add `$phone_pattern`, defaulting to the current AU rule.

### `config/functions.php`
- Add `get_runtime_capabilities()`; fold its output into `get_config_warnings()`.
- Add the SPF / DMARC DNS probe (§4), cached and confined to the warnings path so
  it never sits in the request path of a normal page render.

### `build.js`
- New image conversion step (sharp).
- `excludePatterns` gains `.claude`, `.github`, `docs`, `assets/css/source`,
  `assets/js/source`, `build.js`, `package.json`, `README.md`, `.editorconfig`,
  `.nvmrc` (defect 10).

### `.htaccess`
- `Require all denied` inside `<IfModule mod_authz_core.c>`, with the 2.2 form in
  the matching `<IfModule !mod_authz_core.c>` fallback (defect 12).
- Remove `X-XSS-Protection` (defect 13).
- Add `Referrer-Policy: strict-origin-when-cross-origin`.
- Stop applying DEFLATE to `font/woff`, `font/woff2` and `image/avif` — all three
  are already compressed, so deflating them burns CPU for no gain. `image/svg+xml`
  **stays** in the DEFLATE list; SVG is text and compresses well.

### `.gitattributes` (new)
- `* text=auto eol=lf` plus binary markers for `woff2`, `png`, `jpg`, `webp`,
  `avif`, `zip` (defect 11).

### `package.json`
- Add `sharp` to `devDependencies`.
- Add the `check` script.

### `README.md`
- PHP floor and target table replacing the false "7.4+" claim.
- Corrected ZIP exclusion list.
- Remove `.claude-template/` references — that folder was deleted in `0238bd4`.
- Document `npm run check`.

---

## Error handling

| Condition | Behaviour |
|---|---|
| PHP below 7.4 | Version guard at the top of `config/config.php` prints "requires PHP 7.4 or newer, found X" and exits — before the 7.4-only syntax in `image.php` is parsed. No white screen. |
| PHP 7.4–8.0 | Runs. AVIF served from pre-built files; no runtime AVIF. Reported in capability output. |
| GD absent | `imgx()` serves the original raster with `width`/`height` intact. Reported. |
| GD without WebP | Pre-built `.webp` still served; no runtime encode attempted. Reported. |
| ext-curl absent | reCAPTCHA verification via `file_get_contents` stream context. Reported. |
| Neither curl nor `allow_url_fopen` | Form fails with an explicit message; no 500. |
| DNS probe times out or `dns_get_record` disabled | Probe skipped silently; all other warnings still render. Never blocks a page. |
| Lead email on a freemail domain | `Reply-To` omitted; address rendered as the first body line instead. |
| Image with no pre-built variants | Runtime WebP encode once, or original served. Reported under `[Assets]`. |
| SMTP send failure | Unchanged — `error_log`, `false` return, user-facing message. |

---

## Verification

`npm run check` asserts five properties and exits non-zero on any failure:

1. **PHP lint matrix** — every project file against every discovered PHP binary.
2. **Construct scan** — no PHP 8.0+ only syntax present.
3. **Package contents** — build a ZIP to a temp directory; assert no excluded
   path is present, and every required runtime file is. This is the assertion
   that would have caught defect 10.
4. **Asset completeness** — every raster in `assets/images/` has a matching
   `.webp` and `.avif`.
5. **Env coverage** — every key read via `env()` anywhere in the codebase appears
   in `.env.example`.

Manual verification before this sub-project is considered done:

- Render `index.php` and `thankyou.php` on PHP 7.4 and on 8.1+; confirm no fatal
  and correct capability output on each.
- Submit the form on both, with and without `SMTP_HOST` set; confirm delivery.
- Submit with `0|12345678` as the phone number; confirm rejection.
- Submit with `<script>alert(1)</script>` in a text field; confirm the received
  email renders it as literal text.
- Score the generated message with SpamAssassin from a `gmail.com` lead address
  and from a business lead address; confirm `FREEMAIL_FORGED_REPLYTO` and
  `MIME_HTML_ONLY` do not fire in either, and that the business-domain case still
  carries a `Reply-To` header.
- View the received email in Gmail and Outlook; confirm the plain-text part is
  present (Gmail → Show original) and the freemail "Reply to this lead" line is
  clickable.
- View in Outlook **with remote images blocked** (the default for unknown
  senders); confirm the header bar shows the company name in readable light alt
  text rather than an empty coloured band.
- Extract a packaged ZIP; confirm no `assets/css/source/`, no `build.js`, no
  `README.md`, and that `.webp`/`.avif` are present.
- Deploy to a subfolder of an Apache 2.4 host; confirm `.env` returns 403 and the
  page renders.
- `git status` clean after a fresh clone on Windows.

---

## Out of scope

Deliberately excluded; each is a later sub-project:

- **Weight reduction** — vendor asset extraction, the redundant `<noscript>`
  block in `header.php:82`, narrowing Tailwind's `@source` (currently scans
  `lib/PHPMailer/PHPMailer.php` at 188 KB and `swiper-bundle.min.js` at 154 KB),
  font weight trimming, reCAPTCHA loader scoping.
- **GitHub Actions → cPanel FTP deploy.** `.gitattributes` here is the
  prerequisite; without it every push re-uploads all 45 files.
- **Claude/superpowers skills in the template** — including turning the
  `"connect the form to the HTML"` workflow into a project skill that rewires
  fields, redesigns `partials/email-template.php` to match the client's brand,
  and leaves the security path in `form.php` untouched.
- **Brand token generation from `critical.css`** — considered and rejected in §5.
- **A `config/compat.php` abstraction layer** — considered and rejected as
  premature for three version-sensitive lines and three `function_exists` probes.
  `get_config_warnings()` is the right home.
