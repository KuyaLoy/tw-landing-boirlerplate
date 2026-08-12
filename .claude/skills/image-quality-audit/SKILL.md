---
name: image-quality-audit
description: Audits all images on the page for blur/upscaling issues. Compares each image's source dimensions against its display dimensions to find images being upscaled (and looking blurry). Reports the worst offenders. Use when user says "images look blurry", "audit image quality", "are any images upscaled".
---

# Image Quality Audit

The Figma `get_screenshot` MCP tool caps screenshots at 1024px max edge. If you display that screenshot at a width > 1024px, it upscales and looks blurry. This skill finds those cases.

## Why images get blurry

| Cause | Symptom | Fix |
|---|---|---|
| Figma get_screenshot at 1024 cap | Images at large display widths look soft | Re-export at native resolution from Figma desktop, or ask designer for higher-res |
| Designer exported small for layout preview | Source PNG is 800px, displayed at 1200 | Re-export at 2400 (2x for retina) |
| Browser zoom or device pixel ratio | Image appears sharp on 1x screens but soft on 2x retina | Add `@2x` retina variant — imgx() picks it up automatically |
| Wrong format | PNG photo at 500KB while WebP would be 80KB | imgx auto-generates WebP/AVIF — make sure source PNG is the right resolution |

## Workflow

### 1. Inventory all images

```bash
find assets/images -type f \( -name "*.png" -o -name "*.jpg" -o -name "*.webp" -o -name "*.avif" \) \
  | grep -v backup
```

### 2. Get source dimensions for each

```bash
python3 << 'PY'
from PIL import Image
import os, glob
for f in sorted(glob.glob('assets/images/**/*.png', recursive=True)):
    if 'backup' in f: continue
    im = Image.open(f); w,h = im.size
    print(f"{w}x{h:5d}  {os.path.getsize(f)/1024:5.0f}KB  {f}")
PY
```

### 3. Find display dimensions

For each image, find where it's used in PHP partials (search for the imgx() call) and infer the display dimensions from the surrounding Tailwind classes:

```bash
grep -n "imgx('<filename-without-ext>'" partials/main.php
```

Then read the wrapper element's classes:
- `class="w-full"` inside a `max-w-[1420px]` container = displays up to 1420px wide
- `class="h-14 w-auto"` = displays at 56px tall, width proportional
- `class="h-[200px]"` inside a `lg:w-[400px]` wrapper = 200×400 max display

### 4. Compute upscale factor

For each image:
```
upscale_factor = display_width / source_width
```

- `upscale_factor >= 1.5` → blurry, definitely fix
- `1.0 <= upscale_factor < 1.5` → mildly soft, fix if budget allows
- `upscale_factor < 1.0` → image is being downscaled (sharper than needed, fine)
- `upscale_factor >= 2.0` → user is seeing significant blur

For retina (2x DPR):
```
effective_upscale = display_width * 2 / source_width
```

### 5. Report worst offenders

```
## Image quality audit

### Critical (upscale > 1.5x)
1. assets/images/features-deep/cloud-calling.png — source 604×604, displayed at ~900px (1.49x — blurry on retina)
   → Re-export at 1800×1800 (2x of 900) from Figma desktop

2. assets/images/hero/composite.png — source 1024×933, displayed at ~1420px (1.39x)
   → Re-export at 2840×2588 (2x of 1420) for retina, OR accept slight blur as design tradeoff

### Warning (upscale 1.0–1.5x)
3. assets/images/closing-cta/card-1-laptop.png — source 1024×347, displayed at ~1100px (1.07x)
   → Borderline; acceptable for non-LCP, fix if user complains

### OK (downscaled or 1:1)
- assets/images/brands/* — all are downscaled (logos resized to 400px max, displayed at 56px)
- assets/images/three-ways/* — sources at 340×340, displayed at 320×320 (slight downscale, sharp)
```

## Common fix paths

### Fix path A: Re-export from Figma at higher resolution

Tell the user:
> The image was exported from Figma at 1024×N. If you can re-export at 2x, the result will be sharp on retina screens. In Figma, select the frame, click Export, set to PNG, scale 2x or 3x.

### Fix path B: Accept the blur (design tradeoff)

Sometimes upscaling slightly is acceptable for an edge-to-edge bleed image. Tell the user:
> This image is displayed edge-to-edge for design impact. Reverting to a smaller centered image would lose the visual; the slight blur is the tradeoff. If unacceptable, re-export at 2x.

### Fix path C: Add @2x retina variant

If imgx() detects `image@2x.png` next to `image.png`, it includes both in the srcset:

```bash
# Drop the high-res file alongside
cp /path/to/hero-2x.png assets/images/hero/composite@2x.png
```

The next page render will pick it up.

### Fix path D: Switch to SVG

If the image is a logo or icon (vector source available), switch to SVG via `svg_inline()`. Vector scales infinitely with no blur.

## Reply format

Include the upscale factor for each image, sorted worst-first. Group by severity. Recommend specific fix paths.

## Project assumptions

- Source images in `assets/images/<folder>/*.png`
- imgx() supports `@2x` retina variant automatically (drop file next to source)
- Figma MCP screenshots capped at 1024 — note this in audit if relevant
