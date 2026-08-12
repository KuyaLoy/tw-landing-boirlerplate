---
name: project-bootstrap
description: Sets up a new project on the boilerplate — customizes brand tokens (colors, font), site config (name, phone, email), creates the project notes file, and verifies CSS layer order. Use when starting a fresh project from the boilerplate clone, OR when a clone hasn't been customized yet (still showing boilerplate defaults like boilerplate default blue + Manrope). Triggers on "set up new project", "bootstrap project", "customize boilerplate", "update brand tokens".
---

# Project Bootstrap

This skill takes a fresh clone of the boilerplate and customizes it for a new client. After this runs, the project knows its brand tokens, font, breakpoints, and the AI agents have a `PROJECT-NOTES.md` to reference.

## When to run

- Right after cloning the boilerplate for a new project
- When `PROJECT-NOTES.md` doesn't exist yet
- When `critical.css :root` still has the boilerplate defaults

## Inputs needed from user

Ask in a single batch (don't drip-feed questions):

1. **Project / client name** — e.g., "Acme Corp"
2. **Domain** — e.g., `acmecorp.com`
3. **Brand colors** (hex): primary, secondary, accent, body text. Optionally hero background, success, warning, error.
4. **Font family** — name + location:
   - "Manrope" (already in boilerplate, keep it)
   - "Inter" (free, can fetch from Google Fonts)
   - Custom client font (user will drop `.woff2` files into `assets/fonts/`)
5. **Phone number format** — country (AU/US/UK/EU/other) — determines validation regex
6. **Figma file URL** — for the master frame
7. **Container max-width** — default 1280px or project-specific (1420, 1920, fluid)
8. **Master frame width in Figma** — affects how Figma `px` translate to Tailwind classes (1440 frame = 1px in Figma is 1px in browser at desktop default; 1920 frame = scale conversion needed)

## Workflow

### 1. Update brand tokens in critical.css

```css
:root {
  --brand-primary:   #<<<client primary>>>;
  --brand-secondary: #<<<client secondary>>>;
  --brand-accent:    #<<<client accent>>>;
  --brand-text:      #<<<client body text>>>;
  --brand-font:      '<<<client font>>>', system-ui, sans-serif;
  /* Optional semantic colors */
  --brand-success: #<<<client green>>>;
  --brand-warning: #<<<client yellow>>>;
  --brand-error:   #<<<client red>>>;
  /* Optional decorative */
  --hero-bg: #<<<light tint>>>;
}
```

### 2. Verify Tailwind theme map in style.css

The `@theme inline` block should map every brand token to a Tailwind utility:

```css
@theme inline {
  --color-primary:   var(--brand-primary);
  --color-secondary: var(--brand-secondary);
  --color-accent:    var(--brand-accent);
  --color-text:      var(--brand-text);
  --color-success:   var(--brand-success);   /* if defined */
  --color-warning:   var(--brand-warning);
  --color-error:     var(--brand-error);
  --font-brand:      var(--brand-font);
}
```

### 3. Set up the font

If using Manrope (default): no action needed.

If using Inter (or another Google Font): download .woff2 weights to `assets/fonts/Inter/` and update `fonts.css` with @font-face declarations matching the new file paths.

If using a custom client font: tell user to drop the .woff2 files into `assets/fonts/<FontName>/`, then update `fonts.css`.

In all cases: update the `--brand-font` value in `critical.css :root`.

In `header.php`: update the preload tag to point to the right .woff2:
```html
<link rel="preload" href="<?= $basePath ?>assets/fonts/<FontName>/<FontName>-400.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= $basePath ?>assets/fonts/<FontName>/<FontName>-600.woff2" as="font" type="font/woff2" crossorigin>
```

### 4. Update site config in config.php

```php
$site             = "<<<Client Name>>>";
$description      = "<<<SEO description>>>";
$phone_number     = "<<<1300 000 000>>>";
$href_phone_number = "tel:<<<1300000000>>>";
$emailcont        = "<<<contact@client.com>>>";
$href_emailcont   = "mailto:{$emailcont}";
```

If the project uses an agency credit footer:
```php
$aiims_url = "https://aiims.group/like-our-work/";
```

### 5. Update phone validation in form.php

The default phone regex in `partials/form.php` is Australian. Update for the project's country:

```php
// AU
if (!preg_match('/^0[23478]\d{8}$/', $phone)) ...

// US
if (!preg_match('/^\d{10}$/', $phone)) ...

// UK
if (!preg_match('/^\d{10,11}$/', $phone)) ...
```

### 6. Update meta + favicon + ogimage

- `header.php` has the meta tags — values come from `config.php` ($site, $description) so should auto-update
- Favicon: replace `assets/images/<favicon>.webp` with client favicon (32×32 or 64×64 webp/svg)
- OG image: place 1200×630 PNG at project root as `ogimage.png`

### 7. Add custom breakpoints if needed

If the project's design has unusual responsive points (nav burger toggles at 1560 instead of 1024), add to `style.css @theme inline`:

```css
@theme inline {
  --breakpoint-3xl: 1920px;
  --breakpoint-1560: 1560px;     /* if needed */
  --breakpoint-1650: 1650px;
}
```

### 8. Update favicon path in header.php

```html
<link rel="icon" type="image/webp" sizes="32x32" href="<?= $basePath ?>assets/images/<<<favicon-file>>>.webp">
<link rel="apple-touch-icon" href="<?= $basePath ?>assets/images/<<<favicon-file>>>.webp">
```

### 9. Create the project notes file

Copy the template:
```bash
cp PROJECT-NOTES.template.md PROJECT-NOTES.md
```

Fill in:
- Project info (name, domain, local URL)
- Figma file URL + master frame node ID (leave section node IDs empty for now)
- Brand tokens (the values you just set in critical.css)
- Custom breakpoints (if any)
- Container max-width
- Section padding pattern (default works for most projects)
- Phone format
- Vendor flags (`$useSwiper`, `$useAos`)

### 10. Run npm install + npm run dev

```bash
npm install
npm run dev
```

Verify the dev server starts and the welcome page shows the new brand colors. The boilerplate's welcome page uses Tailwind classes like `bg-primary` and `text-secondary` so it'll reflect the new tokens immediately.

### 11. Replace the welcome page

`partials/main.php` ships with a welcome page between `START WELCOME PAGE` / `END WELCOME PAGE` markers. Delete everything between the markers (the markup is Tailwind-only with no custom CSS, so nothing else needs cleanup).

### 12. Verify with read-project-conventions skill

Run `read-project-conventions` to confirm the project is properly configured. The summary should reflect the client's tokens (not the boilerplate defaults).

## Reply format

```
## Project bootstrapped: [Client Name]

### Brand tokens set
- --brand-primary: #XXXXXX
- --brand-secondary: #XXXXXX
- --brand-accent: #XXXXXX
- --brand-text: #XXXXXX
- --brand-font: 'Inter', system-ui, sans-serif

### Font
- Inter loaded from assets/fonts/Inter/ (5 weights: 400, 500, 600, 700, 800)
- Preload tags added in header.php for 400 and 600

### Site config updated
- $site = "Acme Corp"
- $phone_number = "1-555-555-5555"
- $emailcont = "hello@acme.com"

### Phone validation switched to US format
- /^\d{10}$/ in form.php

### Custom breakpoints added (if any)
- 3xl: 1920px

### Project notes created
- PROJECT-NOTES.md (with all values populated)

### Welcome page replaced
- partials/main.php cleaned, ready for new sections

### Next steps
1. Run `npm run dev` (already running)
2. Open http://acme.test or http://localhost:3000/acme/
3. Hard-refresh
4. Start building sections section-by-section: paste a Figma URL with /implement
```
