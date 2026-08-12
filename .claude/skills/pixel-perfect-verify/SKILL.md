---
name: pixel-perfect-verify
description: Visually compares a built section in the browser against its Figma source by capturing a screenshot of the live page and the Figma frame, then identifying visible differences. Use when user says "compare to Figma", "is this pixel-perfect", "verify the section matches", "show me the diff". Requires browser MCP (Claude in Chrome / Control Chrome) and Figma MCP. Without browser MCP, falls back to manual side-by-side instructions.
---

# Pixel-Perfect Verify

This skill closes the loop between "I built it" and "it actually matches the design." It captures both renders (browser + Figma), then diffs them visually.

## When to use

- After `frontend-builder` says it's done — sanity check before moving on
- When user thinks something looks off vs. Figma
- Before a `/ship-check` pass

## Capabilities required

- **Figma MCP** — to fetch the design screenshot
- **Browser MCP** (one of):
  - `Claude in Chrome` (mcp__Claude_in_Chrome__*)
  - `Control Chrome` (mcp__Control_Chrome__*)
  - Or fallback: ask the user to take a screenshot manually

## Workflow

### 1. Identify the target section

The user names it (e.g., "the hero", "the pricing section") OR provides the Figma URL. From the project notes, find:
- The Figma node ID (in `PROJECT-NOTES.md` Section node IDs table)
- The corresponding markup file (`partials/main.php` line range, or `partials/<name>.php`)
- The expected section ID anchor (e.g., `#hero`, `#pricing`)

### 2. Capture the Figma reference

```
get_screenshot for the section's node ID
```

Note the dimensions Figma exported at (capped at 1024px max edge). Save the image (or note its imageId for later upload).

### 3. Capture the browser render

If browser MCP available:

1. Navigate to the local dev URL (typically http://localhost:3000 or http://<project>.test)
2. Wait for page to settle (`wait` 2 seconds for fonts/images)
3. Scroll the section into view (`scroll_to` or anchor `#section-id`)
4. Take a screenshot (`screenshot` action)
5. If the section is taller than the viewport, capture multiple screenshots OR resize the window taller before capturing

If no browser MCP:

> Ask user to capture a screenshot of the section in their browser at the relevant breakpoint (typically 1440px or 1920px for desktop comparison) and paste it.

### 4. Compare

Use vision capability to identify differences. Look for:

| Category | Things to check |
|---|---|
| **Layout** | Element positioning, alignment, stacking order |
| **Spacing** | Padding/margin gaps between elements |
| **Typography** | Font, weight, size, line-height, letter-spacing |
| **Colors** | Text color, background, borders, button states |
| **Images** | Correct asset, dimensions, aspect ratio, sharpness |
| **Effects** | Shadows, gradients, border-radius, blur |
| **Content** | Headlines, body copy, button labels match Figma exactly |
| **Responsive** | Element behavior at different widths (test at 320, 768, 1440) |

### 5. Categorize findings

- **Critical**: completely wrong (different element, missing element, wrong layout)
- **Visible**: different but section still works (color drift, spacing off by 5+ px, font-weight wrong)
- **Imperceptible**: technically different, can't see in normal use (1-2px spacing, hex value off by 1, font hinting differences)

### 6. Reply

```
## Pixel-perfect verify — [section name]

### ✓ Matches Figma
- Layout: text left, image right at lg+
- Headline font (Manrope-600), size text-[64px]
- Hero composite image, correct positioning
- CTA button styling (rounded-[30px], bg-primary, text-white)
- Subhead color #4D4B50

### ⚠ Visible differences
- Section padding-y: built used py-24 (96px), Figma shows 100px. → bump to py-25 or arbitrary py-[100px]
- Hero subhead: line-height tight in browser, looser in Figma. → add leading-[1.6]
- Image bottom margin: 8px gap before next section in browser, 0 in Figma. → reduce to mt-0 or absorb into next section's padding

### Imperceptible (skip unless user asks)
- Font kerning slightly different (Figma renders -0.5%, browser renders -0.3%)
- Border-radius rendered as 30.0px in browser, 29.5px in Figma export

### Browser captured at 1440px
[Optional: include screenshots inline if the artifact widget supports it]

### Next
[Apply fixes? Or accept as-is? Y/N]
```

## Fallback when Browser MCP unavailable

Provide the user with a manual comparison checklist:

> I can't capture browser screenshots automatically. Run this manual comparison:
>
> 1. Open Figma to the section (node ID from PROJECT-NOTES.md)
> 2. Open the live page at http://localhost:3000 (or your dev URL)
> 3. Resize browser to 1440px wide (or whatever Figma's master frame width is)
> 4. Hard-refresh (Ctrl+Shift+R / Cmd+Shift+R)
> 5. Visual diff:
>    - Layout match? (yes/no)
>    - Colors match? (point your color-picker tool at each)
>    - Spacing match? (use browser DevTools to inspect padding/margin)
>    - Typography match? (font size, weight, line-height in DevTools)
> 6. Tell me what's off

## Project assumptions

- Local dev URL accessible (npm run dev running)
- Figma MCP available with section node IDs documented in PROJECT-NOTES.md
- Browser MCP (one of the supported ones) available for automated capture
