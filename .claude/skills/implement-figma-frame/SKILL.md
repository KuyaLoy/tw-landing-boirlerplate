---
name: implement-figma-frame
description: Build a section or page from a Figma design URL. Triggers when the user pastes a Figma frame link (figma.com/file/... or figma.com/design/...) and asks to "implement", "build", "code", "recreate", or "convert" the design. Coordinates the Figma MCP fetch + frontend-builder agent + responsive handling.
---

# Implement Figma Frame

This skill walks through the standard "Figma → boilerplate code" flow. Use whenever a Figma URL is pasted with a build request.

## Trigger phrases

- "Implement this: <figma-url>"
- "Build this section: <figma-url>"
- "Code this design: <figma-url>"
- "Recreate this Figma frame: <figma-url>"
- "Convert this to PHP: <figma-url>"
- A pasted Figma URL with no other instructions (assume "implement it")

## Inputs

The user typically provides:
1. **One Figma URL** — desktop design, you handle responsive
2. **Two Figma URLs** — desktop + mobile, merge them
3. **A target file** (optional) — e.g., "into `partials/main.php`" or "as a new partial `partials/hero.php`"

If the target file isn't specified, default to **appending the new section to `partials/main.php`** unless the section is large or reusable, in which case create a new partial under `partials/<name>.php` and add `<?php include __DIR__ . '/<name>.php'; ?>` to `main.php`.

## Workflow

### 1. Fetch the design via Figma MCP — DO NOT START WRITING CODE FIRST

Call these MCP tools first:

```
get_metadata        → file metadata, design system info
get_design_context  → frame structure, layout, content
get_screenshot      → visual reference (compare your output to this)
                      NOTE: caps at 1024px max edge — if section > 1024px, screenshot is downscaled preview, not pixel-accurate
get_variable_defs   → design tokens (colors, spacing, type scale)
```

Optionally:
```
get_design_system_rules     → if a design system is connected
search_design_system        → find existing components before re-inventing
```

### 2. Map design tokens to boilerplate brand tokens

Compare Figma's `get_variable_defs` output against the boilerplate's brand tokens:

| Figma color/role | Boilerplate token (Tailwind class) |
|---|---|
| Primary brand | `--brand-primary` (`bg-primary`, `text-primary`) |
| Secondary brand | `--brand-secondary` |
| Accent / CTA | `--brand-accent` |
| Body text | `--brand-text` (`text-text`) |
| Heading font | `--brand-font` (`font-brand`) |

If Figma uses colors that DON'T match any brand token, surface that to the user. Don't silently introduce hex values. See `figma-pixel-perfect-recovery` skill for the decision tree.

### 3. Decide the responsive strategy

- **One Figma frame given** → desktop assumed → invoke `responsive-engineer` after building
- **Two Figma frames given** → user provides desktop + mobile → invoke `merge-mobile-desktop`
- **Mobile-only** → build mobile-first and ask the user if a desktop variant is expected

### 4. Delegate to `frontend-builder` agent

Pass:
- The Figma data you fetched
- The target file (default `partials/main.php`)
- Any design tokens that need surfacing
- A note about whether responsive needs follow-up

The agent will write the markup. It knows the boilerplate's conventions (imgx, svg_inline, brand tokens, $basePath, animations).

### 5. Handle assets

If the design references images:
- Download them via Figma MCP (note: get_screenshot caps at 1024px — for high-res LCP images, ask the designer to provide separate exports at 2x)
- Save as PNG to `assets/images/<section-name>/<filename>.png`
- imgx() will auto-generate AVIF + WebP on first render

If the design references SVGs:
- Copy SVG export byte-for-byte to `assets/images/<section-name>/<filename>.svg`
- If the SVG export looks broken (truncated, missing close tag), invoke `handle-messy-figma-svg` skill
- For SVGs that need theming via Tailwind text classes, convert `fill="white"` to `fill="currentColor"` after copying

### 6. Add scroll animations

After building markup, add `data-reveal` attributes to:
- Section headings (`data-reveal` for default fade-up)
- Card grids (parent gets `data-reveal-stagger`, each card gets `data-reveal`)
- Alternating left/right content (image gets `data-reveal="left"` on rows where image is left, `data-reveal="right"` on rows where image is right; text gets the opposite direction)

See `add-scroll-animations` skill for full pattern library.

### 7. Self-verify

Before declaring done:
- Re-read your markup against the Figma screenshot
- List any judgment calls (deviations from Figma)
- Note any TODOs (missing assets, ambiguous spacing)

### 8. Run `npm run dev` reminder

The compiled CSS only contains classes Tailwind found in source files (`@source` scans `partials/`, `assets/`, etc.). If you wrote markup but didn't run `npm run dev` or rebuild, your new classes won't apply. Tell the user to run `npm run dev` and hard-refresh.

## Reply format

```
## Implemented: [Section name from Figma]

### File edited
- partials/main.php (lines X-Y appended) [or partials/<name>.php created]

### Assets added
- assets/images/<section>/<file>.png (display dim WxH, source dim WxH)
- assets/images/<section>/<file>.svg

### Tailwind utilities used
[brief summary or skip if standard]

### Deviations from Figma (judgment calls)
- Figma uses 73px padding-y; I used py-20 (80px). Closest scale token.
- Color #10B981 used for badge — added as --brand-success (appears in 2 places).

### Open questions
- [if any]

### Next steps
1. Run `npm run dev` to compile new Tailwind classes
2. Hard-refresh browser
3. (If form section) Run form-rewire to update form.php
4. (If desktop-only Figma) Run responsive-engineer for mobile pass
```

## Project assumptions

- Figma MCP available (`get_metadata`, `get_design_context`, etc.)
- Boilerplate conventions: partials/, imgx(), svg_inline(), $basePath, brand tokens
- npm run dev available for live compile
