---
name: asset-pipeline-audit
description: Runs the full asset pipeline audit — finds raw <img>/<svg> tags, hardcoded paths, CSS background-image:url(), and Tailwind bg-[url()] anti-patterns. Then fixes them by extracting to files and replacing with imgx()/svg_inline() calls. Use when user asks "did you check all images and SVGs go through helpers" or "audit asset pipeline".
---

# Asset Pipeline Audit

This skill runs the audit (delegates to `asset-pipeline-auditor` agent) and then fixes any issues found.

## Workflow

### 1. Run the audit (agent)

Delegate to the `asset-pipeline-auditor` agent. It returns:
- Count of raw `<img>` tags in PHP
- Count of raw `<svg>` tags in PHP
- Hardcoded asset paths
- CSS `background-image: url()` references
- Tailwind `bg-[url()]` arbitrary values
- Helper usage totals
- SVGs with hardcoded white/black fills

### 2. Fix raw `<img>` tags

For each raw `<img src="...">`:
1. Identify the source path
2. If the file isn't already in `assets/images/<folder>/`, move/copy it there
3. Replace markup:
   ```php
   <!-- before -->
   <img src="<?= $basePath ?>assets/images/foo.png" alt="Foo" class="w-full">
   
   <!-- after -->
   <?php imgx('foo', 'Foo', 'w-full'); ?>
   ```

### 3. Fix raw `<svg>` tags (extract to files)

For each inline `<svg>` block:
1. Decide if it belongs in `assets/images/icons/<name>.svg` (UI icon) or in a section-specific subfolder
2. Save the inline SVG to that file path (preserve viewBox; if `fill` is hardcoded white/black and should theme, change to `currentColor`)
3. Run SVGO multipass on the new file
4. Replace markup:
   ```php
   <!-- before -->
   <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
     <path d="M3 6h18M3 12h18M3 18h18" />
   </svg>
   
   <!-- after -->
   <?php svg_inline('icons/menu', 'h-6 w-6'); ?>
   ```

### 4. Fix hardcoded paths

For each `<a href="<?= $basePath ?>assets/images/X.png">` or similar:
- If it's pointing to an image, route through `imgx()`
- If it's a download link (rare), keep `<?= $basePath ?>` prefix but verify the path resolves

### 5. Fix CSS `background-image: url()`

For each occurrence in source CSS:
1. Read the surrounding selector and DOM usage
2. Refactor markup to use the `.bg-cover` pattern:
   ```php
   <section class="relative py-20 overflow-hidden">
     <div class="bg-cover">
       <?php imgx('hero-bg', '', '', 'hero-bg-mobile', '', false, 768, ['fetchpriority' => 'high']); ?>
     </div>
     <div class="container relative z-10"><!-- content --></div>
   </section>
   ```
3. Remove the CSS rule

### 6. Fix Tailwind `bg-[url()]`

Same fix as `background-image: url()` — refactor to `.bg-cover` + `imgx()`.

### 7. Fix SVG hardcoded fills

For SVGs that should theme via Tailwind text classes:
```bash
sed -i 's/fill="#fff"/fill="currentColor"/gi; \
        s/fill="#ffffff"/fill="currentColor"/gi; \
        s/fill="white"/fill="currentColor"/gi' assets/images/icons/<file>.svg
```

Then in markup, color via parent text class:
```php
<span class="text-secondary">
  <?php svg_inline('icons/<file>', 'h-6 w-6'); ?>
</span>
```

### 8. Re-run the audit

After all fixes, re-run the audit. All counts should now be 0.

### 9. Tell user to recompile

`npm run dev` — Tailwind needs to re-scan if any new classes were added.

## Reply format

```
## Asset pipeline audit + fix

### Issues found
1. partials/main.php:92 — inline <svg> for hamburger menu
2. partials/main.php:733 — inline <svg> for play button
3. partials/main.php:752 — inline <svg> for YouTube logo
4. partials/main.php:1593 — inline <svg> for close icon
5. assets/images/aiims.svg has fill="#fff" (won't theme)

### Fixes applied
1. Extracted hamburger to assets/images/icons/menu.svg, replaced with svg_inline('icons/menu', 'h-6 w-6')
2. Extracted play to assets/images/icons/play.svg, replaced with svg_inline('icons/play', '...')
3. Extracted YouTube to assets/images/icons/youtube.svg, replaced with svg_inline('icons/youtube', '...')
4. Extracted close to assets/images/icons/close.svg, replaced with svg_inline('icons/close', 'h-6 w-6')
5. sed: fill="#fff" → fill="currentColor" in aiims.svg

### Verification
✓ Raw <img>: 0
✓ Raw <svg>: 0
✓ Hardcoded paths: 0
✓ background-image:url(): 0
✓ bg-[url()]: 0

### Next
Run npm run dev to recompile (Tailwind re-scans files for utility classes).
```
