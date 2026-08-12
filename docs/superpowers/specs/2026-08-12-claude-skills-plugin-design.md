# Claude Skills as a Plugin + Project Context — Design

**Date:** 2026-08-12
**Project:** `tw-landing-boirlerplate`
**Status:** Draft — awaiting review
**Sub-project:** 4 of 4
**Depends on:** Sub-project 1 (form.php / email-template.php restructure)

---

## Context

An existing `.claude/` toolkit — 8 agents, 15 skills, 4 slash commands, a
cheatsheet and a permissions allowlist — is currently copied into each project
by hand and then adapted to that project by asking an AI to edit the skill files.

The toolkit's own README states the correct principle: *"This template works for
ANY landing page design… Every project-aware agent reads `<PROJECT>-NOTES.md` +
`critical.css` + `style.css` first."* The skills were built to be universal.

They are not universal in practice, because `PROJECT-NOTES.md` was never shipped
in the boilerplate. With no file to read project facts from, the only way to give
an AI those facts has been to edit the skills — which is how one project's brand
colour and container width became baked into files meant to be shared.

Two goals follow: distribute the universal parts centrally so improving a skill
improves all 100+ projects, and ship the project-specific file the skills already
expect so adaptation stops being necessary.

---

## Verified drift

Measured by grepping the toolkit against the boilerplate source.

| Skills assume | Occurrences in skills | Present in boilerplate |
|---|---|---|
| `PROJECT-NOTES.md` exists | 7 files | **No** — file does not exist |
| `data-reveal` animation system | 6 files | **No** — boilerplate ships AOS |
| Honeypot field `name="website"` | 1 | **No** — `form.php` reads `$_POST['honeypot']` |
| reCAPTCHA field `g-recaptcha-response` | 1 | **No** — `form.php` reads `$_POST['token']` |
| `data-validate-form` attribute | 1 | **No** |
| `#F5412C` as the boilerplate default | 5 files | **No** — `critical.css` has `#3b82f6` |
| Email HTML in a `<<<HTML` heredoc in `form.php` | 1 | Yes today; **removed by sub-project 1** |
| Phone regex `/^0[2\|3\|4\|7\|8]\d{8}$/` | 1 | Yes today; **defect #7, fixed by sub-project 1** |

### Consequences if shipped unchanged

**`read-project-conventions` refuses to work.** Its line 150 reads *"DO NOT
proceed to build any section without this file."* No `PROJECT-NOTES.md` exists in
a fresh boilerplate copy, so the meta-skill every other skill depends on
hard-stops.

**`form-rewire` silently breaks a working form.** It instructs the AI to emit
`name="website"` for the honeypot and `g-recaptcha-response` for the token.
`form.php` reads `honeypot` and `token`. The honeypot therefore never triggers —
bots pass — and the token is always empty, so `form.php:127` throws *"No
reCAPTCHA token"* on every submission. The form stops working entirely while the
skill reports success.

**The skills teach defects back into the code.** `form-rewire` presents the
broken character-class regex as canonical, and documents the heredoc email
template that sub-project 1 extracts. Shipping sub-project 1 without updating the
skills means the next `form-rewire` run reintroduces both.

The structural lesson: **skills encode architecture.** They and the boilerplate
are a versioned pair, and nothing currently enforces that.

---

## Architecture

### 1. Two repositories, split on universal vs project-specific

```
tw-landing-skills/                  NEW — the plugin (universal)
├── .claude-plugin/
│   ├── plugin.json                 name, version, repository
│   └── marketplace.json            enables /plugin marketplace add
├── skills/                         15 skills
├── agents/                         8 agents
├── commands/                       4 slash commands
├── cheatsheet/
│   └── template.html               universal sections + placeholders
├── .gitattributes
└── README.md

tw-landing-boirlerplate/            EXISTING — project-specific
├── CLAUDE.md                       universal project rules, committed
├── PROJECT-NOTES.template.md       copied to PROJECT-NOTES.md per project
├── cheatsheet/index.html           GENERATED, committed
└── .claude/
    └── settings.json               permissions allowlist
```

This mirrors how `superpowers` and `taste-skill` are already installed on this
machine: a git repo containing `.claude-plugin/plugin.json` and
`.claude-plugin/marketplace.json`, added with
`/plugin marketplace add <owner>/<repo>` and installed by name.

Installed once, every project has all 15 skills. Improving a skill is one push.

`settings.local.json` stays out of the plugin — permissions are per-project and
per-user, not distributable content.

### 2. Project context — two committed files

**`CLAUDE.md`** (project root, auto-loads in Claude Code and Cowork). Universal
rules that do not vary by client: path conventions (`<?= $basePath ?>` for every
web path), helper usage (`imgx()`, `svgx()`, `svg_inline()` — never raw `<img>`),
CSS placement rules per file, the CSS layer order, and the security
non-negotiables currently buried in `form-rewire` §10 — `header_safe()` on every
header value, `JSON_HEX_*` flags never `addslashes()`, all mail confined to
`form.php`.

**`PROJECT-NOTES.md`** (per project, from the shipped template). The file seven
skills already look for: brand tokens and what they mean for this client, fonts,
container width, breakpoint strategy, section padding cadence, Figma section map,
vendor flags, phone format.

Both committed, so any machine and any session starts with full context, and
`git log` records why conventions changed.

### 3. Generated cheatsheet

The current 27 KB `cheatsheet/index.html` is two documents interleaved:

| Universal | Project-specific |
|---|---|
| The Loop · Slash Commands · Prompt Phrases · File Map · Helper functions · Tips · Quick Troubleshoot | Brand Tokens · Colour palette (8 hex values baked in) · Fonts · Layout · Figma Section Map |

The project-specific half is precisely what `read-project-conventions` already
derives. So the cheatsheet is generated, not adapted: `build.js` reads
`PROJECT-NOTES.md` and `critical.css :root`, fills the plugin's
`cheatsheet/template.html`, and writes `cheatsheet/index.html`.

It cannot go stale, hand-adaptation disappears, and the generated file is
committed — making it the durable project context the workflow needs.

### 4. Animation system — port `data-reveal`, retire AOS

Six skills teach a `data-reveal` IntersectionObserver system that does not exist
in the boilerplate. Rather than rewriting six skills toward the heavier option,
the system is ported in and AOS retired.

| | AOS | `data-reveal` |
|---|---|---|
| JS | 14 KB vendor | ~1 KB own code |
| CSS | 26 KB vendor | ~1 KB own code |
| Reduced motion | opt-in config | honoured by default |

Roughly 40 KB removed per page that uses animation, the drift closes, and the
`$useAos` flag and both vendor files leave the repo.

This overlaps sub-project 3 (weight reduction). It is done here because six
skills already depend on it and cannot be correct until it exists.

### 5. Drift fixes

| # | Fix |
|---|---|
| 1 | Ship `PROJECT-NOTES.template.md`; `read-project-conventions` points at it |
| 2 | Port `data-reveal` (§4); skills' animation markup becomes correct |
| 3 | `form-rewire`: honeypot `website` → `honeypot` |
| 4 | `form-rewire`: `g-recaptcha-response` → `token` |
| 5 | `form-rewire`: drop `data-validate-form`, or add it to the boilerplate form |
| 6 | Replace `#F5412C` examples with the boilerplate's `#3b82f6` across 5 files |
| 7 | `form-rewire`: fix `[2\|3\|4\|7\|8]` → `[23478]`; reference `$phone_pattern` |
| 8 | `form-rewire`: target `partials/email-template.php`, not the heredoc; teach the smart `Reply-To` and `multipart/alternative` rules from sub-project 1 |

Fixes 7 and 8 depend on sub-project 1 landing first.

### 6. Contract verification

A version number can be correct while content is wrong, so `npm run check` gains
assertions against the coupling points themselves:

1. Every file path referenced in any skill exists in the boilerplate.
2. Field names `form-rewire` emits match those `form.php` reads — parse both,
   compare sets.
3. Brand token names cited by skills exist in `critical.css :root`.
4. Helper functions skills instruct the AI to call exist in `config/`.

Assertion 2 is the one that would have caught the honeypot and token breakage
before it reached a client site.

---

## Error handling

| Condition | Behaviour |
|---|---|
| `PROJECT-NOTES.md` missing | `read-project-conventions` offers `project-bootstrap`; does not hard-stop on a fresh copy, since the template now ships |
| Plugin not installed | Boilerplate still builds and deploys — plugin affects authoring only, never runtime |
| Plugin version older than boilerplate | `npm run check` contract assertions fail with the specific mismatch |
| Cheatsheet generation with no notes file | Universal sections rendered; project sections marked "run project-bootstrap" |
| Old project pinned to old skills | Supported — that project simply does not install the newer plugin version |

---

## Verification

- `/plugin marketplace add` then install on a clean machine; confirm all 15
  skills, 8 agents and 4 commands are listed.
- On a fresh boilerplate copy: run `project-bootstrap`, confirm
  `PROJECT-NOTES.md` is written and `read-project-conventions` returns a full
  summary without hard-stopping.
- Run `form-rewire` against a changed form; confirm emitted field names match
  `form.php`, and **submit the form end to end** — honeypot inert for a human,
  token populated, email delivered.
- Confirm `npm run check` fails when a skill's field name is deliberately
  changed, and passes once reverted.
- Build a project with animations; confirm `data-reveal` works, AOS is absent
  from the ZIP, and `prefers-reduced-motion` is honoured.
- Confirm the generated cheatsheet shows this project's palette, not `#F5412C`.

---

## Out of scope

- **Superpowers itself** — installed separately as its own plugin. It supplies
  process skills (planning, TDD, debugging, code review); this plugin supplies
  domain skills (Figma → Tailwind, form rewire, asset audits). They compose
  without overlap and neither should vendor the other.
- **Publishing the plugin publicly** — private repo is sufficient; revisit only
  if it is shared outside the team.
- **Migrating the 100+ existing projects** — forward-only, consistent with
  sub-project 1.
