---
name: lighthouse-perf-fix
description: Lighthouse-style performance audit + fix. Identifies oversized images, render-blocking resources, missing font preloads, unused fonts, and hand-drawn-bezier-bloat SVGs. Applies fixes in priority order. Pairs with performance-auditor agent which only diagnoses; this skill actually fixes.
---

# Lighthouse Perf Fix

This skill audits the page for performance issues and applies fixes. Run after the build is mostly done, before deploy.

## Workflow

### 1. Audit (delegate to performance-auditor agent)

Get a punch list of issues from the `performance-auditor` agent. The agent doesn't fix; it diagnoses.

### 2. Fix in priority order

Apply fixes in order of impact:

#### Fix 1: Oversized brand marquee logos

**Symptom:** `assets/images/brands/` folder > 1MB (sum of all formats).

**Audit:**
```bash
python3 << 'PY'
from PIL import Image
import os, glob
for f in sorted(glob.glob('assets/images/brands/*.png')):
    im = Image.open(f); w,h = im.size
    print(f"{w}x{h}  {os.path.getsize(f)/1024:.0f}KB  {f}")
PY
```

Look for any logo wider than ~600px (marquee displays at 56px tall = ~120px max width at 2x retina).

**Fix:** Invoke `brand-marquee-optimize` skill.

#### Fix 2: Hand-drawn decorative SVGs > 50KB

**Symptom:** SVG files in `assets/images/<section>/` are 100KB+.

**Audit:**
```bash
find assets/images -name "*.svg" -size +50k -exec ls -lh {} \;
```

**Fix:**
```bash
./node_modules/.bin/svgo --multipass -p 2 <file>
```

SVGO multipass typically cuts 70%+. If still > 50KB after, ask user if a simpler shape (CSS or trimmed-down SVG) would work.

#### Fix 3: Unused fonts

**Symptom:** `assets/fonts/` has font families that aren't referenced anywhere.

**Audit:**
```bash
# For each font directory, check if it's referenced in CSS/PHP/JS
for dir in assets/fonts/*/; do
  family=$(basename "$dir")
  count=$(grep -rli "$family" --include="*.css" --include="*.php" --include="*.js" 2>/dev/null | wc -l)
  echo "$count refs  $family"
done
```

If a family has 0 references, it's safe to delete:
```bash
rm -rf assets/fonts/<UnusedFamily>/
```

Common offender: boilerplate may ship with a placeholder font (ArticulatCF, Roboto, etc.) that the project replaced. Delete the unused.

#### Fix 4: Missing above-fold font preloads

**Symptom:** Hero headline uses `font-semibold` (Manrope-600) but only Manrope-400 is preloaded in `header.php`.

**Audit:**
```bash
grep "font-semibold\|font-bold\|font-extrabold" partials/main.php | head -3
grep -A2 "rel=\"preload\".*font" partials/header.php
```

**Fix:** Add preload tags for above-fold weights:
```html
<link rel="preload" href="<?= $basePath ?>assets/fonts/Manrope/Manrope-400.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= $basePath ?>assets/fonts/Manrope/Manrope-600.woff2" as="font" type="font/woff2" crossorigin>
```

Don't preload every weight — only above-fold (400 = body, 600/700 = headings).

#### Fix 5: Image upscaling (blur)

Invoke `image-quality-audit` skill. It identifies images being displayed at sizes larger than their source resolution and suggests fixes (re-export, retina variant, accept tradeoff).

#### Fix 6: Vendor scripts loaded on every page

**Symptom:** Swiper or AOS loaded on `thankyou.php` even though no slider/animation is needed there.

**Audit:**
```bash
grep -E "useSwiper|useAos" thankyou.php index.php
```

**Fix:** Set `$useSwiper = true` / `$useAos = true` only on pages that need them. Default `false` in `config.php`.

#### Fix 7: Critical CSS inlining

**Symptom:** Above-fold CSS is loaded async, FOUC visible on slow connections.

**Audit:** Read `partials/header.php` — does it inline reset.min.css + fonts.min.css + critical.min.css in a `<style>` tag?

**Fix:** If not, the boilerplate's pattern is:
```php
<style>
<?php
include $projectDir . '/assets/css/min/reset.min.css';
include $projectDir . '/assets/css/min/fonts.min.css';
include $projectDir . '/assets/css/min/critical.min.css';
?>
</style>
```

#### Fix 8: Defer JavaScript

**Symptom:** Scripts in `<head>` blocking render.

**Audit:** Read `partials/footer.php` — every `<script>` should have `defer`.

**Fix:** Add `defer` attribute. reCAPTCHA loader should be gated behind user interaction (5s timeout or first scroll/click) — already in boilerplate.

#### Fix 9: Resource hints

**Symptom:** External domains (Google reCAPTCHA, analytics) connected late.

**Audit:** Check `partials/footer.php` for:
```html
<link rel="dns-prefetch" href="//www.google.com">
<link rel="preconnect" href="//www.google.com" crossorigin>
```

**Fix:** Add for every external origin used.

### 3. Verify fixes

After applying fixes:
```bash
echo "=== Final asset weight ==="
find assets/images -type f -not -path "*backup*" -printf "%s\n" | awk '{s+=$1} END {printf "Images: %.1f MB\n", s/1024/1024}'
find assets/fonts -type f -printf "%s\n" | awk '{s+=$1} END {printf "Fonts:  %.0f KB\n", s/1024}'
find assets/css/min -type f -printf "%s\n" | awk '{s+=$1} END {printf "CSS:    %.0f KB\n", s/1024}'
find assets/js/min -type f -printf "%s\n" | awk '{s+=$1} END {printf "JS:     %.0f KB\n", s/1024}'
```

### 4. Tell user to recompile

```
Run `npm run dev` to recompile, hard-refresh the browser, and run PageSpeed Insights / Lighthouse against the live URL.
```

## Reply format

```
## Lighthouse perf fix — applied

### Fixes
1. Brands marquee: 2.7MB → 580KB (resized 5 oversized logos, regenerated AVIF/WebP)
2. Strike SVGs: 595KB → 165KB (SVGO multipass on 3 files)
3. Removed ArticulatCF font family — 156KB freed (verified 0 references)
4. Added Manrope-600 preload (hero headline weight)
5. AIIMS logo: 8.7KB → 3.2KB after SVGO

### Net page weight reduction
- Initial load: ~2.5 MB lighter
- Modern browsers fetching AVIF: brand marquee = 90KB total instead of 2MB+

### Estimated Lighthouse impact
- LCP: faster (Manrope-600 preload prevents font-swap on hero)
- "Properly size images": fixed (oversized brand logos resized)
- "Efficiently encode images": maintained (AVIF first, WebP fallback, PNG only for ancient browsers)

### Next
1. Run npm run dev to recompile
2. Hard-refresh browser
3. Run PageSpeed Insights against live URL
```
