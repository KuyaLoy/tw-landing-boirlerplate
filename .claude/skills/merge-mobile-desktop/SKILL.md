---
name: merge-mobile-desktop
description: Merges two Figma frames (desktop + mobile) into a single responsive markup. Use when the user provides BOTH desktop and mobile Figma URLs and wants both designs respected — not just desktop with educated mobile guesses.
---

# Merge Mobile + Desktop

Use this skill when the user has provided two Figma frames — one desktop, one mobile — and wants both designs respected. The output is markup that matches each design at its respective breakpoint.

## Workflow

### 1. Fetch both designs

For each URL, call the Figma MCP tools (`get_design_context`, `get_screenshot`, `get_variable_defs`). Note the breakpoint each was designed at:
- Desktop is usually 1440px or 1920px
- Mobile is usually 375px (iPhone) or 360px (Android)

### 2. Diff the two designs

For each section, what changes between desktop and mobile?

| Property | Desktop | Mobile | Tailwind pattern |
|---|---|---|---|
| Layout direction | row | column | `flex-col lg:flex-row` |
| Grid columns | 4 | 1 | `grid-cols-1 lg:grid-cols-4` |
| Heading size | 64px | 32px | `text-3xl lg:text-[64px]` |
| Padding-y | 120px | 48px | `py-12 lg:py-[120px]` |
| Image position | right | top | `order-2 lg:order-2` (or just stack) |
| CTA group | inline | full-width stack | `flex-col w-full sm:flex-row sm:w-auto` |

Build a diff table mentally before writing markup.

### 3. Mobile-first markup

Tailwind is mobile-first. Write the mobile layout as the unprefixed default, then add `lg:` (or appropriate breakpoint) for desktop overrides.

```html
<!-- ✅ Mobile layout default, desktop is the override -->
<section class="flex flex-col gap-6 py-12 lg:flex-row lg:gap-12 lg:py-[120px]">
  <h2 class="text-3xl lg:text-[64px]">...</h2>
</section>
```

### 4. Image variants

If the mobile design uses a different image (e.g. cropped tighter, or different art altogether), use imgx's mobile variant:

```php
<?php imgx('hero-desktop', 'Hero', '', 'hero-mobile'); ?>
```

This renders a `<picture>` with `<source media="(max-width: 767px)" srcset="...hero-mobile...">`.

### 5. Where to break

The breakpoint at which mobile → desktop is **almost always** `lg:` (1024px) for marketing landing pages. Other choices:
- `sm:` (640px) — only when the design needs to react to landscape phones
- `md:` (768px) — tablet inflection point, but most landing pages skip this
- `xl:` (1280px) — large desktop only, rare

Pick one breakpoint per section (don't mix `sm:`, `md:`, `lg:`, `xl:` overrides for the same property).

### 6. Test the in-between widths

The two Figma designs cover 375px and 1440px. Production also needs to handle 320, 414, 768, 1024, 1280, 1920. Test mentally at each:
- At 320: nothing should overflow horizontally
- At 768: layout is still mobile (everything stacked) until you cross `lg:`
- At 1280: desktop layout, content centered with reasonable max-width

If the design feels awkward at any of these widths, adjust:
- Reduce padding to prevent edge-hugging
- Add `max-w-` to text blocks so lines don't get too long on tablet
- Add a `sm:` step to ease the transition

### 7. Reply

```
## Merged: [Section name]

### Differences applied
- Mobile: stacked, py-12, text-3xl
- Desktop (lg+): row, py-[120px], text-[64px]

### Image variants
- assets/images/hero-desktop.png (1440 native)
- assets/images/hero-mobile.png (750 native @ 2x for 375 display)

### In-between behavior
- 320px: tested mentally, no overflow
- 768px: tablet uses mobile layout (no md: override), padding scales smoothly
```

## Project assumptions

- Tailwind 4 mobile-first
- imgx supports mobile variant via 4th arg
- Default lg: breakpoint = 1024px (override in style.css if project differs)
