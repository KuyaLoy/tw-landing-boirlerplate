---
description: Pre-deploy ship check. Runs qa-reviewer, accessibility-auditor, performance-auditor, security-reviewer, and asset-pipeline-auditor in parallel. Returns a combined punch list.
---

# /ship-check

Pre-deploy quality pass. Run before `npm run package` and cPanel upload.

Spawns these agents in parallel:
1. **qa-reviewer** — typos, broken links, missing assets, content consistency
2. **accessibility-auditor** — WCAG 2.1 AA review
3. **performance-auditor** — Lighthouse-style asset/perf audit
4. **security-reviewer** — XSS, header injection, secrets exposure
5. **asset-pipeline-auditor** — verifies imgx/svg_inline compliance

Returns a combined punch list grouped by severity (Critical / Important / Nice to have / Verified).

## When to run

- Before deploy (final check)
- After major design/content change
- Monthly on a live site

## Sample output

```
## Ship check — [project name]

### Critical (block deploy)
1. [security] partials/main.php:200 — <?= $_GET['ref'] ?> not escaped (XSS)
2. [a11y] Form phone input has no <label> (WCAG 1.3.1 violation)

### Important (fix before deploy)
3. [perf] brand-9.png is 2560×737 displayed at 56px — resize, regenerate AVIF
4. [qa] Footer year hardcoded to 2024, should be `<?= date('Y') ?>`

### Nice to have (after deploy)
5. [a11y] Touch targets on payment icons 38×46 — bump to 48×48
6. [perf] Consider preloading hero AVIF (it's the LCP)

### Verified ✓
- All images via imgx()
- All SVGs via svg_inline()
- Critical CSS inlined
- reCAPTCHA gated behind interaction
- header_safe() used in all email headers
- Reduced motion honored
```
