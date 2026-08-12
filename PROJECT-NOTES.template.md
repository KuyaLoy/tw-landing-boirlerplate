# PROJECT-NOTES.md — <CLIENT NAME>

> Copy this file to `PROJECT-NOTES.md` and fill it in at the start of the project.
> Delete every `<…>` placeholder. Commit it — this is the project's memory.
>
> `.claude/skills/read-project-conventions` reads this file first, and several
> agents refuse to build without it. Universal rules live in `CLAUDE.md`; only
> what's specific to THIS client belongs here.

---

## Client

| | |
|---|---|
| Client | `<name>` |
| Live URL | `<https://example.com/landing-page>` |
| Deployed | `<root domain / subfolder of an existing site / subdomain>` |
| Local URL | `<http://project.test>` |
| Figma file | `<url>` |
| Server PHP | `<e.g. 7.4 — set by the parent site, cannot be changed>` |

If this is a subfolder of a client's existing website, note it — the PHP version is set by the parent site and is usually not changeable.

---

## Brand tokens

From `assets/css/source/critical.css :root`. Keep this table in sync — it's what the AI reads.

| Token | Value | Meaning | Tailwind |
|---|---|---|---|
| `--brand-primary` | `<#hex>` | `<CTAs, header bar>` | `bg-primary` `text-primary` |
| `--brand-secondary` | `<#hex>` | `<headings>` | `bg-secondary` `text-secondary` |
| `--brand-accent` | `<#hex>` | `<links, highlights>` | `bg-accent` `text-accent` |
| `--brand-text` | `<#hex>` | `<body copy>` | `text-text` |
| `<--custom-token>` | `<#hex>` | `<what it's for>` | `<utility>` |

Extra palette colours not in `:root` (note them so they aren't reinvented):

- `<name>` `<#hex>` — `<used where>`

---

## Typography

| | |
|---|---|
| Family | `<Manrope / client font>` |
| Weights shipped | `<400, 500, 700>` |
| Files | `assets/fonts/<Family>/` |
| Preloaded | `<which weights appear above the fold>` |
| Fallback stack | `<system-ui, -apple-system, …>` |

Only preload weights visible on first paint. Preloading everything is worse than preloading nothing.

---

## Layout

| | |
|---|---|
| Container | `<.container 1280px / inline max-w-[1420px] / other>` |
| Container padding | `<px-4 sm:px-6 lg:px-8>` |
| Mobile ↔ desktop break | `<lg: (1024px)>` |
| Custom breakpoints | `<3xl:1920px — declared in style.css @theme>` |
| Section padding cadence | `<pt-12 sm:pt-16 md:pt-20 lg:pt-24 xl:pt-[120px]>` |

Keep the section padding cadence consistent — new sections should match existing ones.

---

## Figma section map

| Section | Figma node / frame | Built in | Status |
|---|---|---|---|
| `<Hero>` | `<node-id or frame name>` | `partials/main.php` | `<done / in progress>` |

---

## Form

| | |
|---|---|
| Fields | `<full_name, email, contact_number, service, notes>` |
| Required | `<full_name, email, contact_number>` |
| Whitelisted selects | `<service: ['Repair','Install','Maintenance']>` |
| Phone format | Australian only — `/^0[23478]\d{8}$/` |
| Email subject | `<"New enquiry from {name}">` |
| Recipient | set via `FORM_ADMIN_EMAIL` in `.env` |

`name="token"` and `name="honeypot"` are fixed — never rename. See `.claude/skills/form-rewire/`.

---

## Email notification

| | |
|---|---|
| Header bar | `<#hex>` |
| Footer bar | `<#hex + text colour>` |
| Logo | `assets/images/logo.png` `<WxH>` |
| Transport | `<mail() / SMTP via .env>` |

If the client's email is hosted at Google Workspace or Microsoft 365, `mail()` from this server will likely fail SPF — fill in the `SMTP_*` values in `.env`.

---

## Vendor scripts

| Flag | Value | Why |
|---|---|---|
| `$useSwiper` | `<true/false>` | `<testimonial slider>` |
| `$useAos` | `<true/false>` | `<scroll animations>` |

---

## Deployment

| | |
|---|---|
| Method | `<cPanel ZIP upload / FTP>` |
| Target path | `<public_html/landing-page/>` |
| `.env` set on server | `<yes/no>` |
| `ALLOWED_HOSTS` | `<example.com, *.example.com>` |

---

## Decisions & gotchas

Things a future developer (or AI) would otherwise get wrong:

- `<e.g. hero uses a mobile-specific crop — imgx('hero-desktop', …, 'hero-mobile')>`
- `<e.g. client insisted on the sticky header despite the CLS cost>`
