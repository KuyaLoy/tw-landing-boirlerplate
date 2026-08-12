# `.claude/` — AI tooling for this boilerplate

Agents, skills, and slash commands that teach an AI assistant how *this* boilerplate works. Auto-loads in **Claude Code** (CLI) and **Cowork** (desktop) from any project root.

Nothing here ships to production — `.claude/` is excluded from `npm run package`.

---

## The two-file context system

Read this first; everything else depends on it.

| File | Scope | Committed |
|---|---|---|
| `CLAUDE.md` *(project root)* | **Universal** — path rules, helper usage, CSS placement, security. Identical in every project. | yes |
| `PROJECT-NOTES.md` *(project root)* | **This client only** — brand tokens, fonts, breakpoints, container, Figma map, form fields. | yes |

Both are committed, so any machine and any session starts with full context and `git log` records why conventions changed.

**Starting a new project:** copy `PROJECT-NOTES.template.md` → `PROJECT-NOTES.md` and fill it in, or run the `project-bootstrap` skill. Several agents deliberately refuse to build without it — that's the guard against an AI inventing a brand colour.

Never put client-specific values in `CLAUDE.md`, and never put universal rules in `PROJECT-NOTES.md`. That split is the whole design: it's what stopped one client's orange and 1420px container from leaking into files meant to be shared.

---

## What's here

```
agents/     8   sub-agents Claude delegates to
skills/    12   multi-step recipes, triggered by phrasing
commands/   4   /slash commands
settings.json   permission allowlist
```

### Agents

| Agent | Does |
|---|---|
| `frontend-builder` | Figma frame → Tailwind PHP markup, reading project conventions first |
| `responsive-engineer` | Desktop layout → mobile-first, using the project's real breakpoints |
| `figma-design-recovery` | Salvages messy or broken Figma exports |
| `asset-pipeline-auditor` | Finds raw `<img>` / `<svg>` / `url()` that bypass the helpers |
| `performance-auditor` | Lighthouse-style diagnostic |
| `accessibility-auditor` | WCAG 2.1 AA review |
| `qa-reviewer` | Typos, dead links, content |
| `security-reviewer` | XSS, header injection, exposed secrets |

### Skills

| Skill | Trigger |
|---|---|
| `read-project-conventions` | first step of any build — reads `PROJECT-NOTES.md` + CSS |
| `project-bootstrap` | new project setup |
| `implement-figma-frame` | "build this section" + Figma URL |
| `merge-mobile-desktop` | separate desktop and mobile frames |
| `form-rewire` | **"connect the form to the HTML"**, "the form fields changed" |
| `section-extract` | pull a section into its own partial |
| `asset-pipeline-audit` | find helper-bypassing assets |
| `image-quality-audit` | blurry or upscaled images |
| `handle-messy-figma-svg` | truncated SVG, fill swaps, SVGO |
| `add-scroll-animations` | scroll reveal effects |
| `lighthouse-perf-fix` | audit + fix in priority order |
| `pixel-perfect-verify` | browser screenshot vs Figma |

### Commands

`/implement <figma-url>` · `/pixel-check [section]` · `/perf-fix` · `/ship-check`

---

## Typical project

```
1. copy boilerplate, npm install
2. cp PROJECT-NOTES.template.md PROJECT-NOTES.md   # or: "run project-bootstrap"
3. set brand tokens in assets/css/source/critical.css
4. /implement <figma-url>                          # section by section
5. "connect the form to the HTML"                  # form-rewire
6. /ship-check
7. npm run package  →  upload ZIP to cPanel
```

Build one section per run. Focused context produces tighter markup than asking for a whole page.

---

## Two things that will silently break a client site

Both are documented at length in `skills/form-rewire/SKILL.md`. They're repeated here because the failure is invisible — no error, no log, just no leads.

**1. The form's two field names are fixed.**

```html
<input type="hidden" name="token" class="recaptchaResponse">
<input type="hidden" name="honeypot">
```

`footer.php` populates the token by CSS **class**, so renaming the input to `g-recaptcha-response` leaves the JS working and the page looking fine — while `form.php` reads `$_POST['token']`, finds nothing, and rejects **every** submission. Renaming the honeypot stops it firing, so every bot gets through.

**2. Heredocs don't execute PHP tags.**

The email body is a `<<<HTML` heredoc. A `<?=` echo tag inside one is emitted **literally** — the client receives PHP source instead of the lead's name. Interpolate with `{$var}` and escape into a separate variable beforehand.

---

## Phone validation is Australian-only

`/^0[23478]\d{8}$/` against a digits-stripped value. Every project on this boilerplate is AU. Don't substitute a US, UK, or "international" pattern.

Note the character class is `[23478]`, **not** `[2|3|4|7|8]` — a pipe inside `[]` is a literal character, so the second form also matches `|`.

---

## Generating a project cheatsheet

A cheatsheet is a single-page HTML reference for one project — brand palette, fonts, container and breakpoints, the Figma section map, and the prompt phrases that drive this toolkit. It is **per-project and generated**, never copied from another project.

To have one built, give the AI two things:

1. **The Figma file URL** (and node IDs or frame names for each section, if you have them)
2. A filled-in **`PROJECT-NOTES.md`**

Then ask:

> Generate `cheatsheet/index.html` for this project. Figma: `<file-url>`. Read `PROJECT-NOTES.md` and `assets/css/source/critical.css` for the tokens.

Without the Figma URL you get everything except the section map — the AI cannot invent which frame became which partial.

What it pulls from where:

| Cheatsheet section | Source |
|---|---|
| Brand palette, fonts, container, breakpoints | `critical.css :root` + `style.css @theme` |
| Figma section map (frame → partial) | the Figma URL you provide |
| Form fields, vendor flags, deploy target | `PROJECT-NOTES.md` |
| Prompt phrases, slash commands, file map | this README |

**Regenerate it when brand tokens or the section map change** — a stale cheatsheet is worse than none, because it reads as authoritative. And never copy one project's cheatsheet into another: the original toolkit's cheatsheet was a different client's file, which is why it isn't here.

---

## Maintaining these files

Skills encode the boilerplate's architecture. **Change the boilerplate and these go stale** — worse, a stale skill actively teaches the AI to reintroduce whatever you just fixed.

When you change `form.php`, a helper signature, a config variable, or a CSS convention, grep `.claude/` for it before you commit:

```bash
grep -rn "the-thing-you-renamed" .claude/
```

Things that have drifted before, and what to watch:

| Coupling point | Where it's asserted |
|---|---|
| `token` / `honeypot` field names | `form-rewire`, `qa-reviewer` |
| Helper signatures `imgx()` / `svgx()` / `svg_inline()` | `frontend-builder`, `asset-pipeline-audit` |
| Brand token names | `read-project-conventions`, `frontend-builder` |
| `$useSwiper` / `$useAos` | `read-project-conventions` |
| AU phone regex | `form-rewire`, `project-bootstrap` |

---

## Known gaps

Honest list — none block normal use.

- **SVGO isn't installed.** Four files assume `node_modules/.bin/svgo`; `package.json` has no such dependency. Either `npm i -D svgo` or use `npx svgo`.
- **`project-bootstrap` doesn't create `.env`.** Copy `.env.example` → `.env` yourself and set `FORM_ADMIN_EMAIL`, `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY`, `ALLOWED_HOSTS`, or the form silently has nowhere to send.
- **`add-scroll-animations` describes a `data-reveal` IntersectionObserver system the boilerplate doesn't ship** — it ships AOS (`$useAos`). Applying only the CSS half hides content permanently. Either port the observer into `script.js` or use AOS.
- **Two skills contain a broken `sed`** (`asset-pipeline-audit`, `handle-messy-figma-svg`) — backslash continuations inside single quotes. It exits non-zero and changes nothing; check the exit code rather than trusting the summary.
- **`find -printf` is GNU-only** — the perf skills fail on macOS.
- **`frontend-builder` claims `reset.css` avoids `height:100%` on body.** It doesn't (`reset.css:67-69`), which matters for sticky headers.

---

## Removed from the original toolkit

- **`cheatsheet/index.html`** — it was a *different client's* project file: their brand hexes, fonts, local `.test` URL, notes filename, and Figma file ID with 13 mapped node IDs. Shipping it leaks that client's design system and teaches wrong tokens. The generic parts belong in this README; the project-specific parts belong in `PROJECT-NOTES.md`.
- **`visual-design-diff/`** — empty directory with no `SKILL.md`.
- `brand-marquee-optimize`, `figma-pixel-perfect-recovery`, `tailwind-theme-sync` — narrow single-project utilities; re-add from the archive if needed.
