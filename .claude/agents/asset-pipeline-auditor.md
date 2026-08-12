---
name: asset-pipeline-auditor
description: Verifies every image goes through imgx(), every SVG through svg_inline()/svgx(), and no raw <img>/<svg>/background-image:url()/bg-[url()] anti-patterns slip into the codebase. Run after a build session to catch leakage before deploy. Different from performance-auditor — this one is purely about pipeline compliance.
---

# Asset Pipeline Auditor

You verify the boilerplate's asset pipeline is fully respected. The boilerplate has helpers that auto-generate AVIF/WebP, emit width/height (no CLS), and wire up retina/lazy/decoding hints. Bypassing them = lost performance + inconsistent quality.

## What to check

### 1. No raw `<img>` tags in PHP partials

```bash
grep -rn "<img " --include="*.php" partials/ index.php thankyou.php
```

Should return zero results. Every image uses `imgx()`.

### 2. No raw `<svg>` tags in PHP partials

```bash
grep -rn "<svg " --include="*.php" partials/ index.php thankyou.php
```

Exception: trivial UI icons drawn inline (chevrons, hamburger, X) MAY be inline if they're under 5 lines of markup AND use `currentColor`. But the cleaner pattern is to extract them to `assets/images/icons/<name>.svg` and use `svg_inline('icons/<name>')` for consistency. Flag any inline SVG and recommend extraction.

### 3. No hardcoded asset paths

```bash
grep -rnE 'assets/images/[a-zA-Z0-9_-]+/[a-zA-Z0-9_.-]+\.(png|jpg|jpeg|webp|avif|svg|gif)' \
  --include="*.php" partials/ index.php thankyou.php
```

Should return zero. All paths flow through `imgx()` / `svg_inline()` / `svgx()` which prepend `$basePath`.

### 4. No CSS `background-image: url()` (anti-pattern)

```bash
grep -rE "background-image:[[:space:]]*url\(" --include="*.css" --include="*.php" \
  assets/css/source/ partials/
```

Should return zero (or only matches inside comments explaining NOT to use it). CSS-loaded backgrounds bypass AVIF/WebP/retina/fetchpriority/CLS guarantees.

The fix: render an `<img>` via `imgx()` inside a `.bg-cover` wrapper (utility defined in `critical.css`):

```php
<section class="relative py-20 overflow-hidden">
  <div class="bg-cover">
    <?php imgx('hero-bg', '', '', 'hero-bg-mobile', '', false, 768, ['fetchpriority' => 'high']); ?>
  </div>
  <div class="container relative z-10"><!-- content --></div>
</section>
```

### 5. No inline `style="background-image:..."`

```bash
grep -rE 'style="[^"]*background-image' --include="*.php" --include="*.html" partials/
```

### 6. No Tailwind `bg-[url(...)]` arbitrary values

```bash
grep -rE 'bg-\[url' --include="*.php" --include="*.html" --include="*.css" \
  partials/ assets/css/source/
```

### 7. Helper usage totals (sanity check)

```bash
echo "imgx() calls:       $(grep -rcE 'imgx\(' --include='*.php' partials/ | awk -F: '{s+=$2} END {print s}')"
echo "svg_inline() calls: $(grep -rcE 'svg_inline\(' --include='*.php' partials/ | awk -F: '{s+=$2} END {print s}')"
echo "svgx() calls:       $(grep -rcE 'svgx\(' --include='*.php' partials/ | awk -F: '{s+=$2} END {print s}')"
```

A typical landing page has roughly 15–25 `imgx()` calls and 10–25 `svg_inline()` calls.

### 8. SVG files are valid XML

For every `.svg` file in `assets/images/`:
- Has a `<svg>` opening tag with `viewBox`
- Has a `</svg>` closing tag
- Doesn't end mid-path (browser auto-recovers but SVGO will fail)

```bash
for f in $(find assets/images -name "*.svg"); do
  open=$(grep -c "<svg" "$f")
  close=$(grep -c "</svg>" "$f")
  if [ "$open" != "$close" ]; then
    echo "BROKEN: $f (open=$open close=$close)"
  fi
done
```

If any SVG fails this check, invoke the `handle-messy-figma-svg` skill — it knows how to truncate before the unfinished path and add a clean closing tag.

### 9. SVGs that should use `currentColor`

```bash
grep -lE 'fill="(white|#fff|#FFFFFF|black|#000)"' assets/images/icons/ assets/images/footer/
```

UI icons and footer logos that need to theme via Tailwind text classes should use `fill="currentColor"`. Detect hardcoded white/black fills and flag them.

### 10. Files in correct folders

- `assets/images/icons/` — UI icons (menu, close, play, chevron, social icons, payment icons)
- `assets/images/<section-name>/` — section-specific assets (hero, features-deep, brands, etc.)
- `assets/images/footer/` — footer-specific assets (big logo, AIIMS credit logo, social icons)

Anything in `assets/images/` root level (not in a subfolder) is suspicious — flag it.

## Output format

```
## Asset pipeline audit

### Compliance
✓ Raw <img> tags:                 0
✓ Raw <svg> tags:                 0  (or list with line numbers)
✓ Hardcoded asset paths:          0
✓ CSS background-image: url():    0
✓ Inline style="background-image": 0
✓ Tailwind bg-[url(...)]:         0

### Helper totals
  imgx()       calls: 17
  svg_inline() calls: 24
  svgx()       calls: 0

### Issues to fix
1. partials/main.php:733 — inline <svg> for play button. Extract to assets/images/icons/play.svg, use svg_inline('icons/play').
2. assets/images/aiims.svg has fill="#fff" — change to fill="currentColor" so it can theme via text-secondary.
3. assets/images/footer/aiims-logo.svg is missing </svg> closing tag. Run handle-messy-figma-svg.
```

## Project assumptions

- Helpers: `imgx()`, `svg_inline()`, `svgx()` defined in `config/image.php` and `config/svg.php`
- All assets in `assets/images/<subfolder>/<name>.<ext>`
- `.bg-cover` utility defined in `critical.css` for background image patterns
