---
description: Compare a built section against its Figma source and flag deviations. Usage `/pixel-check <section-name>` or `/pixel-check <figma-url>`. Useful when iterating on pixel-perfect fidelity.
---

# /pixel-check <section-name or figma-url>

Audits a built section against its Figma reference. Reports all deviations honestly:
- Spacing differences (margin/padding)
- Color drift (any hex not matching brand tokens)
- Font size/weight differences
- Layout structure mismatches
- Missing or extra elements
- Image quality issues (upscale factor)

## Workflow

1. Re-fetch the Figma frame via MCP (if URL given) or look up the documented section in PROJECT-NOTES.md (if name given)
2. Read the corresponding markup in `partials/main.php` or `partials/<name>.php`
3. Cross-reference each design property
4. Return deviations grouped by severity

## Sample output

```
## Pixel check — Hero section

### Matches Figma ✓
- Layout (text left, image right at lg+)
- Headline font (Manrope-600)
- CTA button styling
- Hero composite image (correct asset, correct positioning)

### Deviations (within tolerance)
- py-24 vs Figma's 100px (off by 4px — within ±5px tolerance, imperceptible)
- text-5xl vs Figma's 56px (5xl = 48px, off by 8px on desktop — bumping to text-[56px] would match exactly)

### Deviations (outside tolerance, decide)
- Hero subhead color: using text-[#4C515D], Figma shows #4D4B50 (off by 1 unit). Negligible visually, but if you want exact: switch to text-[#4D4B50]
- Hero margin-bottom: section ends with mb-12, Figma shows 80px (mb-20). Bump to mb-20?

### Issues to fix
- LCP image (composite.png) is 1024×933 source, displayed at 1420px — 1.39x upscale → blurry. Re-export at 2x.
```

## When to use

- After building a section, before declaring it done
- When user says "this doesn't match the Figma"
- Before deploy, as a sanity check on pixel fidelity
