---
name: section-extract
description: Pulls a finished section from partials/main.php into its own partial file under partials/<name>.php and adds the include statement back into main.php. Use when main.php is getting long (>1000 lines) or when a section is reusable across pages (header, footer, contact form).
---

# Section Extract

## When to extract

Extract a section into its own partial when:
- The section is > 80 lines and clutters main.php
- The section will be reused on multiple pages (e.g., footer used by index.php and thankyou.php)
- The section has its own logic / data that shouldn't pollute main.php's scope

Don't extract small sections (< 30 lines) — the include overhead isn't worth it.

## Workflow

### 1. Identify the section boundary

Find the section in main.php — usually marked by a comment like `<!-- 5. Premium Solutions -->`. The section is everything from the opening `<section>` to its closing `</section>`.

### 2. Create the new partial

```bash
mkdir -p partials
# Create the file with the section content
```

`partials/<name>.php` should contain ONLY the section markup. No `<?php require config ?>`, no `<header>`, no `<main>`. Just the section.

### 3. Replace the section in main.php

Remove the section markup. In its place, add:

```php
<?php include __DIR__ . '/<name>.php'; ?>
```

Position it where the section was.

### 4. Verify includes work

Variables defined in `config/config.php` (`$basePath`, `$site`, `$phone_number`, etc.) are in scope in the included partial because PHP `include` shares scope with the calling context. No need to re-load config.

Local variables defined in main.php BEFORE the include are also in scope. If the extracted section uses any locals, make sure they're set before the include line.

### 5. Run npm run dev

Tailwind needs to re-scan the new file via `@source`. The boilerplate's `style.css` should already include `partials/**/*.php` in its `@source` list. If not, add it.

## Naming convention

- `header.php`, `footer.php` — top-level structural partials (already exist in boilerplate)
- `<section-name>.php` — feature sections (e.g., `pricing.php`, `testimonials.php`, `faq.php`)
- `nav.php` — primary navigation (if extracted)
- `form.php` — form handler (already exists)

## Reply format

```
## Extracted: [section name]

### File created
- partials/<name>.php (X lines)

### main.php updated
- Removed lines A-B (the section)
- Added: <?php include __DIR__ . '/<name>.php'; ?>

### Variables in scope
- Used: $basePath, $phone_number  (from config.php — auto-available)
- Used: <any locals from main.php>  (set before include line)

### Reusable elsewhere?
[Note: if the extract is for reuse, mention which other entry points should also include it]
```
