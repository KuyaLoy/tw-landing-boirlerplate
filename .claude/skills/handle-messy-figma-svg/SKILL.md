---
name: handle-messy-figma-svg
description: Handles SVG exports from Figma that are broken — truncated mid-path, missing closing tags, oversized with thousands of bezier points, or fill colors that prevent theming. Use when user pastes a long SVG inline (chat may truncate it), when SVGO fails to parse, or when an SVG renders broken in browser.
---

# Handle Messy Figma SVG

Real-world Figma SVG exports often arrive broken. This skill handles the common cases.

## Cases

### Case 1: SVG pasted inline in chat got truncated

**Symptom:** Long SVG content from chat ends mid-path attribute (no `</svg>`, file ends with something like `H58.3762L52.4976 29`).

**Diagnosis:**
```bash
file=assets/images/footer/broken.svg
echo "Closing tags: $(grep -c '</svg>' $file)"
echo "Last 80 chars:"; tail -c 80 $file
```

If `Closing tags: 0` and last chars are inside a `d="..."` attribute, the file is truncated.

**Fix:**
```python
import re
p = 'assets/images/footer/broken.svg'
with open(p) as f: c = f.read()

# Find position of the LAST complete /> (closes the last fully-written path)
last_close = c.rfind('/>')
if last_close > 0:
    # Truncate to immediately after that close, drop the unfinished path
    c = c[:last_close + 2] + '\n</svg>\n'
    with open(p, 'w') as f: f.write(c)
    print(f"Recovered. New length {len(c)}")
```

The truncated path is permanently lost. Tell the user what's now missing visually and ask if they can:
1. Save the SVG to a `.svg` file and re-share via the file (rather than pasting inline)
2. Re-export from Figma and provide the export

### Case 2: SVG with thousands of bezier points (200KB+)

**Symptom:** Hand-drawn decorative SVG (strikethrough, underline, brushstroke) is enormous because designer drew hundreds of small wobble paths.

**Fix:**
```bash
./node_modules/.bin/svgo --multipass -p 2 assets/images/<folder>/<file>.svg
```

SVGO multipass typically cuts 65–75% on hand-drawn paths.

If still > 50KB after SVGO and the wobble isn't essential to the brand, ask the user if a simpler shape (CSS strikethrough, single-stroke SVG) would work.

### Case 3: SVG won't theme via Tailwind text classes

**Symptom:** SVG has hardcoded `fill="white"` (or any specific color), but you want it to inherit Tailwind's `text-secondary` color.

**Fix:**
```bash
# Replace hardcoded white/black fills with currentColor
sed -i 's/fill="#fff"/fill="currentColor"/gi; \
        s/fill="#ffffff"/fill="currentColor"/gi; \
        s/fill="white"/fill="currentColor"/gi' assets/images/<folder>/<file>.svg
```

Now the SVG inherits text color from its container:
```php
<span class="text-secondary">
  <?php svg_inline('<folder>/<file>', 'h-6 w-6'); ?>
</span>
```

If the SVG has multiple colors that should remain distinct (like a logo with a primary brand color and an accent), don't blanket-replace — only replace the fills that should be themeable.

### Case 4: SVG file is in wrong folder

**Symptom:** `assets/images/aiims.svg` (root level) or `assets/images/random-name.svg`.

**Fix:** Move to a sensible subfolder:
- UI icons → `assets/images/icons/<name>.svg`
- Section-specific → `assets/images/<section-name>/<name>.svg`
- Footer → `assets/images/footer/<name>.svg`

```bash
mv assets/images/aiims.svg assets/images/footer/aiims-logo.svg
```

Update any `svg_inline()` references:
```php
<?php svg_inline('footer/aiims-logo', 'h-8'); ?>
```

### Case 5: SVG has multiple `<svg>` root elements

**Symptom:** Designer pasted a Figma group export that has multiple top-level SVGs concatenated.

**Fix:** SVGO doesn't handle this; you need to manually wrap them in a single root or split into multiple files. Usually splitting is cleaner — one icon per file.

### Case 6: SVG has unused `<defs>`, `<filter>`, or large embedded gradients

**Symptom:** SVGO doesn't cut as much as expected because there's a complex `<filter>` defined but only used once.

**Fix:** SVGO multipass with `-p 5` (5 passes) usually catches these. If not, manually inspect the SVG and remove unused defs.

## Workflow when user pastes a new SVG

1. **Save the SVG to disk** at the appropriate path (e.g., `assets/images/footer/aiims-logo.svg`)
2. **Validate** it has matching `<svg>` and `</svg>` tags
3. **If truncated**, apply Case 1 fix (drop unfinished path, append close)
4. **Run SVGO multipass** to optimize
5. **Check fill colors** — if they should theme via Tailwind text, replace with `currentColor`
6. **Update markup** — make sure the calling `svg_inline()` uses the right path
7. **Run npm run dev** if you added new Tailwind classes around the SVG

## Reply format

```
## SVG handled: <filename>

### Issues found
- Truncated mid-path (last 80 chars: "...H58.3762L52.4976 29")
- Missing </svg> closing tag

### Fixes applied
- Dropped 1 unfinished path (the last "S" letter of AIIMS bigger text)
- Appended clean </svg>
- Ran SVGO multipass: 8.7KB → 3.2KB (63% smaller)
- Changed fill="white" → fill="currentColor" so Tailwind text classes work

### Now visible
- "Empowered by" small text + first 3 letters of AIIMS big text + the orange accent

### Now missing (from truncation)
- Last 1–2 letters of the AIIMS big text

### Recommendation
If the missing letters are essential, re-export from Figma at full quality and share via .svg file (not pasted inline — chat truncates long SVGs).
```

## Project assumptions

- SVGO available at `node_modules/.bin/svgo`
- All SVGs in `assets/images/<folder>/<name>.svg`
- svg_inline() helper inlines SVG contents (supports currentColor theming)
