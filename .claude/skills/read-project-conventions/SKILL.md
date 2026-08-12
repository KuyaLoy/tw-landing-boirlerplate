---
name: read-project-conventions
description: Reads project-specific conventions (brand tokens, fonts, breakpoints, container widths, section padding patterns) from PROJECT-NOTES.md, critical.css, style.css, and config.php BEFORE any building work. Run this at the start of every session, or whenever frontend-builder/responsive-engineer/figma-design-recovery agents need to know what's specific to THIS project. Triggers on "what are the project conventions", "read the project notes", or automatically as the first step of any build task.
---

# Read Project Conventions

This is the meta-skill every other agent and skill depends on. **No two landing pages share the same brand tokens, fonts, breakpoints, or container widths.** Before doing anything project-specific, read what THIS project actually uses.

## Why this skill exists

Without it, the AI silently assumes:
- The font is Manrope (it might be Inter, Geist, ArticulatCF, or a custom client font)
- The container is 1280px (it might be 1420, 1920, or even fluid 100vw)
- The mobile↔desktop break is `lg:` (it might be `xl:` or a custom `1560:`)
- The brand-primary is `#3b82f6` (boilerplate default blue) when actually it's the client's purple
- Section padding pattern is `pt-12 sm:pt-16 ... 2xl:pt-[150px]` (could be a different cadence)

These wrong assumptions produce broken markup that *looks* right at first but drifts from the design system.

## When to run this skill

- **Always**, at the start of any new session
- Before invoking `frontend-builder` for the first time in a session
- When the user says "what are the project conventions / brand tokens / breakpoints"
- When something looks wrong — color drifted, font feels off, breakpoints don't match

## Discovery sequence

### 1. Find the project notes file

```bash
ls PROJECT-NOTES.md 2>/dev/null
```

Conventions are documented in this file. If it doesn't exist, run the `project-bootstrap` skill to create it.

### 2. Read brand tokens

```bash
cat assets/css/source/critical.css | sed -n '/:root/,/}/p' | head -30
```

Look for:
- `--brand-primary` — main CTA color
- `--brand-secondary` — heading text color
- `--brand-accent` — secondary CTA / link color
- `--brand-text` — body copy color
- `--brand-font` — primary font family
- Project-specific tokens like `--brand-success`, `--hero-bg`, `--brand-warning`, etc.

### 3. Read Tailwind theme map

```bash
cat assets/css/source/style.css | sed -n '/@theme inline/,/}/p'
```

Look for:
- `--color-*` mappings (which Tailwind utilities resolve which brand tokens)
- `--font-*` mappings
- `--breakpoint-*` definitions (custom breakpoints — this is critical)
- `--spacing-*` overrides (rare but possible)

### 4. Read the container convention

```bash
grep -A 5 '\.container[^a-z]' assets/css/source/critical.css | head -20
```

Note:
- The default `.container` max-width
- Whether project uses `.container` utility or inline `max-w-[Xpx]`
- Padding pattern (`px-4 sm:px-6 lg:px-8`?)

### 5. Read site config

```bash
grep -E '\$site|\$description|\$phone|\$emailcont|\$basePath|\$useSwiper|\$useAos' config/config.php | head -15
```

Note:
- Site name and description
- Phone format (which determines validation regex in form.php)
- Whether Swiper / AOS are needed (`$useSwiper`/`$useAos` flags)

### 6. Inventory existing partials and assets

```bash
find partials -name "*.php" | sort
find assets/images -maxdepth 2 -type d | sort
```

## Output

Print a concise summary the calling agent can use:

```
## Project conventions for [project name]

### Brand tokens (from critical.css :root)
- --brand-primary: #3b82f6 (boilerplate default blue) → Tailwind: bg-primary, text-primary
- --brand-secondary: #181B22 (navy) → bg-secondary, text-secondary
- --brand-accent: #8b5cf6 (cyan) → bg-accent, text-accent
- --brand-text: #4D4B50 → text-text
- --brand-font: 'Manrope', system-ui, sans-serif → font-brand
- --hero-bg: #DDF3FB (light cyan) → bg-[var(--hero-bg)]

### Tailwind theme map (from style.css @theme inline)
- Colors mapped: primary, secondary, accent, text
- Custom breakpoints: 3xl:1920px, 1560:1560px, 1650:1650px
- font-brand maps to --brand-font

### Container pattern
- Project uses inline max-w-[1420px] with px-4 sm:px-6 lg:px-8 xl:px-12 padding scale
- (NOT the default .container class)

### Mobile↔desktop breakpoint
- Primary: lg: (1024px) for layout direction changes
- Secondary: xl: (1280px) for typography scale
- Custom: 1560: for nav burger toggle

### Section padding pattern (from PROJECT-NOTES.md)
- pt-12 sm:pt-16 md:pt-20 lg:pt-24 xl:pt-[120px] 2xl:pt-[150px]
- pb-12 sm:pb-16 md:pb-20 lg:pb-24 xl:pb-[120px] 2xl:pb-[150px]
- (matches existing sections — keep cadence consistent)

### Phone validation
- Australian format /^0[23478]\d{8}$/
- Phone display: "1300 000 000" (with spaces)

### Vendor scripts
- $useSwiper = true (testimonials, see-how mobile slider, pricing)
- $useAos = false (using built-in data-reveal system instead)

### Animation system
- IntersectionObserver-based data-reveal in custom.css + script.js
- Variants: default fade-up, "left", "right", "zoom", "fade"
- Stagger via parent data-reveal-stagger
- Honors prefers-reduced-motion
```

## When project notes don't exist

If `PROJECT-NOTES.md` is missing:

1. Tell the user the file is missing
2. Offer to run `project-bootstrap` skill to create it
3. The bootstrap skill walks through brand color picking, font setup, breakpoint decisions

DO NOT proceed to build any section without this file, OR confirm with the user that it's OK to use defaults from `critical.css` directly.

## When critical.css still has boilerplate defaults

If `--brand-primary` is `#3b82f6` (boilerplate default blue) but the project is for a different client (e.g., a green eco-brand), the boilerplate hasn't been customized. Flag this:

> The brand tokens in `critical.css` look like the boilerplate defaults (boilerplate default blue + Manrope). Has the project been customized for the actual client? Should I run `project-bootstrap` to update the tokens?

## Reply format

Either return the summary (above format) and yield to the calling agent, OR flag missing/wrong conventions and stop.
