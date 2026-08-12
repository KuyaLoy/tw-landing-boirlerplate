---
description: Run a Lighthouse-style perf audit and apply fixes. Equivalent to delegating to the lighthouse-perf-fix skill which audits + fixes in priority order.
---

# /perf-fix

Runs the `lighthouse-perf-fix` skill: audits the page, ranks issues by impact, applies fixes in priority order.

## What it does

1. Audits asset weight (CSS, JS, images, fonts)
2. Checks render-blocking resources
3. Verifies font preloads cover above-fold weights
4. Identifies oversized brand logos and resizes them
5. Runs SVGO on hand-drawn decorative SVGs
6. Removes unused font families
7. Extracts inline `<svg>` to files (via asset-pipeline-audit)
8. Reports page weight reduction

## Sample output

```
## Perf fix — applied

### Wins
1. Brand marquee: 2.7 MB → 580 KB (resized 5 oversized logos)
2. Strike SVGs: 595 KB → 165 KB (SVGO multipass)
3. Removed unused ArticulatCF font: -156 KB
4. Added Manrope-600 preload (hero headline weight)

### Net impact
~2.5 MB saved on initial load.
Modern browsers serving AVIF: brand marquee = 90 KB total.

### Next
1. Run `npm run dev` to recompile
2. Hard-refresh browser
3. Run PageSpeed Insights / Lighthouse on the live URL
```
