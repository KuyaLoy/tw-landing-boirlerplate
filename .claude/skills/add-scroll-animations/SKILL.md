---
name: add-scroll-animations
description: Adds scroll-triggered reveal animations across the page using the boilerplate's IntersectionObserver-based data-reveal system. No GSAP/AOS/Framer dependency. Supports default fade-up, directional left/right slides, zoom, and fade variants. Stagger via parent data-reveal-stagger. Honors prefers-reduced-motion.
---

# Add Scroll Animations

The boilerplate has a built-in scroll reveal system: pure CSS + ~10 lines of IntersectionObserver JS. No framework dependency, no perf cost. This skill applies it consistently across the page.

## How the system works

`assets/css/source/custom.css` defines the CSS:
```css
[data-reveal] {
  opacity: 0;
  transform: translate3d(0, 24px, 0);
  transition: opacity 0.7s cubic-bezier(0.2, 0.8, 0.4, 1),
              transform 0.7s cubic-bezier(0.2, 0.8, 0.4, 1);
  transition-delay: var(--reveal-delay, 0s);
  will-change: opacity, transform;
}
[data-reveal="fade"]  { transform: none; }
[data-reveal="left"]  { transform: translate3d(-32px, 0, 0); }
[data-reveal="right"] { transform: translate3d(32px, 0, 0); }
[data-reveal="zoom"]  { transform: scale(0.96); }
[data-reveal].is-revealed { opacity: 1; transform: none; }

[data-reveal-stagger] > [data-reveal]:nth-child(2) { --reveal-delay: 80ms; }
/* ... up to nth-child(10) at 720ms */

@media (prefers-reduced-motion: reduce) {
  [data-reveal] { opacity: 1 !important; transform: none !important; transition: none !important; }
}
```

`assets/js/source/script.js` has the observer:
```js
const reveals = document.querySelectorAll('[data-reveal]');
const io = new IntersectionObserver((entries, io) => {
  entries.forEach((entry) => {
    if (entry.isIntersecting) {
      entry.target.classList.add('is-revealed');
      io.unobserve(entry.target);
    }
  });
}, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });
reveals.forEach((el) => io.observe(el));
```

## Application patterns

### Section heading

Default fade-up:
```html
<h2 data-reveal id="features-heading" class="...">Section title</h2>
```

For alternating sections, alternate the direction:
```html
<h2 data-reveal="left" id="features-heading">Section A title</h2>
<h2 data-reveal="right" id="next-heading">Section B title</h2>
```

### Card grid

Parent gets `data-reveal-stagger`, each card gets `data-reveal`:
```html
<div data-reveal-stagger class="grid grid-cols-3 gap-6">
  <article data-reveal>Card 1</article>     <!-- 0ms -->
  <article data-reveal>Card 2</article>     <!-- 80ms -->
  <article data-reveal>Card 3</article>     <!-- 160ms -->
</div>
```

### Side-by-side image + text (alternating sections)

For a feature section with rows that alternate image-left vs image-right, slide each side in from its own edge:

```php
<?php
$rows = [
  ['image_left' => true,  'image' => 'feature-1', 'heading' => '...', 'body' => '...'],
  ['image_left' => false, 'image' => 'feature-2', 'heading' => '...', 'body' => '...'],
  ['image_left' => true,  'image' => 'feature-3', 'heading' => '...', 'body' => '...'],
];
foreach ($rows as $row):
  $imageReveal = $row['image_left'] ? 'left'  : 'right';
  $textReveal  = $row['image_left'] ? 'right' : 'left';
?>
  <div class="flex flex-col items-center gap-12 lg:flex-row lg:gap-20 <?= $row['image_left'] ? '' : 'lg:flex-row-reverse' ?>">
    <div data-reveal="<?= $imageReveal ?>" class="lg:w-1/2">
      <?php imgx('features-deep/' . $row['image'], $row['heading']); ?>
    </div>
    <div data-reveal="<?= $textReveal ?>" style="--reveal-delay: 120ms" class="lg:w-1/2">
      <h3><?= htmlspecialchars($row['heading']) ?></h3>
      <p><?= htmlspecialchars($row['body']) ?></p>
    </div>
  </div>
<?php endforeach; ?>
```

### Hero (above fold — special case)

Hero animations should fire on page load, not on scroll (the hero is already visible). The IntersectionObserver fires immediately for elements already in view.

```html
<section id="hero" class="...">
  <div class="grid lg:grid-cols-2">
    <div>
      <h1 data-reveal="left">Headline</h1>
      <p data-reveal="left" style="--reveal-delay: 120ms">Subhead</p>
      <div data-reveal="left" style="--reveal-delay: 240ms">CTA group</div>
    </div>
    <div data-reveal="right" style="--reveal-delay: 200ms">
      <?php imgx('hero/composite', 'Hero', '', '', '', false, 768, ['fetchpriority' => 'high']); ?>
    </div>
  </div>
</section>
```

### FAQ / accordion

Heading slides from one side, list slides from the other:
```html
<div class="flex flex-col gap-12 lg:flex-row lg:gap-20">
  <h2 data-reveal="left" id="faqs-heading">FAQs</h2>
  <div data-reveal-stagger class="flex-1">
    <article data-reveal="right">FAQ 1</article>
    <article data-reveal="right">FAQ 2</article>
    <article data-reveal="right">FAQ 3</article>
  </div>
</div>
```

### Closing CTA

Heading + CTA group with directional reveals:
```html
<div data-reveal-stagger>
  <h2 data-reveal="left">Switch without the usual pain</h2>
  <p data-reveal="right">We handle the transition.</p>
  <div data-reveal="zoom" style="--reveal-delay: 200ms">
    <a class="btn btn-primary">Book a Demo</a>
  </div>
</div>
```

## Guidelines

### Don't over-animate

- Section headings: yes (fade-up or directional)
- First card in a grid: yes (kicks off stagger)
- Body paragraphs: usually no (too many animations distract)
- Decorative elements: yes (fade or zoom)
- Form inputs: never (jumpiness frustrates users)

### Custom delays

Default stagger is 80ms between siblings. For custom timing:
```html
<h2 data-reveal style="--reveal-delay: 0ms">Heading</h2>
<p data-reveal style="--reveal-delay: 200ms">Body (delayed)</p>
<a data-reveal="zoom" style="--reveal-delay: 400ms">CTA (more delay)</a>
```

### Direction logic

| Element position | Reveal direction |
|---|---|
| Left half of viewport | `data-reveal="left"` (slides from left) |
| Right half of viewport | `data-reveal="right"` (slides from right) |
| Center / full width | `data-reveal` (default fade-up) |

### Reduced motion is automatic

The CSS `@media (prefers-reduced-motion: reduce)` block disables all animations for users who prefer reduced motion. Don't override this.

## Workflow

1. **Read the current main.php** — find every section's heading and main content groups
2. **Apply directional reveals** — alternate left/right for sections that have alternating layouts
3. **Apply staggered reveals** — wrap card grids in `data-reveal-stagger`, each card gets `data-reveal`
4. **Apply hero reveals** — slide text from left, image from right (or wherever the design wants)
5. **Verify the JS observer is in script.js** — see "How the system works" section above for the snippet
6. **Run npm run dev** to compile

## Reply format

```
## Scroll animations applied

### Hero
- h1, p, CTA group: data-reveal="left" with stagger 0/120/240ms
- Hero image: data-reveal="right" with 200ms delay

### Feature deep-dive (4 alternating rows)
- Image gets data-reveal="left" or "right" based on $row['image_left']
- Text gets the opposite direction with 120ms delay

### FAQ
- Heading: data-reveal="left"
- List: data-reveal-stagger
- Each FAQ item: data-reveal="right"

### Closing CTA
- Heading: data-reveal="left"
- Sub: data-reveal="right"
- CTA group: data-reveal="zoom" 200ms

### Reminders
1. Run npm run dev to compile
2. Hard-refresh browser to see new classes
3. Reduced-motion users see no animations (intentional)
```

## Project assumptions

- IntersectionObserver-based reveal system in custom.css + script.js
- data-reveal supports: default (fade-up), "left", "right", "zoom", "fade"
- data-reveal-stagger auto-staggers children up to nth-child(10)
- Honors prefers-reduced-motion
