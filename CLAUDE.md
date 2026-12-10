# CLAUDE.md – project rules for OndeVai

Read `ARCHITECTURE.md` and `SPEC.md` before every task. They are the source of truth.

## Scope
- Build only what `SPEC.md` marks as MVP. If something is not in the spec, ask before adding it.
- Work on **one user story or flow at a time**. Keep changes small.
- Never change `SPEC.md` or `ARCHITECTURE.md` yourself; propose the change and wait for approval.

## Stack (do not deviate)
- PHP 8.3 without a framework, PostgreSQL via PDO, server-rendered HTML, one stylesheet `public/css/app.css`, minimal vanilla JavaScript.
- No React, Vue, Laravel, Tailwind, Bootstrap or other frameworks. No SQLite, no in-memory or `localStorage` data storage: all data goes through PostgreSQL.
- Composer packages only when clearly needed, and mention them before adding.

## Code rules
- Follow the folder structure and layers in `ARCHITECTURE.md`: SQL only in `src/Repositories/`, business rules in `src/Services/`, no queries in views.
- Prepared statements only. Escape every output with `e()`. CSRF token on every POST form. Check authorization in every controller action.
- Use `declare(strict_types=1);` and type hints. Small functions with clear names.
- Handle errors visibly: form errors next to the field, a friendly error page, never a raw PHP error or stack trace in production.
- Schema changes go in `database/schema.sql` (and seed data in `database/seed.sql`); keep `docs/data-model.md` in sync.
- Never put secrets in code, prompts, commits or logs. Use `DATABASE_URL` from the environment.

## Integration with Distill (Assignment 3)
- `docs/API_CONTRACT.md` is shared with my partner (Distill). Read it before every integration task and never change it yourself. If the code needs something the contract does not allow, stop and tell me.
- Build only what the contract asks; no other Distill features.
- Partner keys only in environment variables, never in code, prompts, logs, tests or commits.
- Automated tests never call the real Distill; use `FakeDistillClient`.

## UI rules
- Mobile-first, works from 360 px wide up to desktop.
- Every screen built in a step must also look designed on desktop, not only work: header and footer full width (logo far left, menu far right), content centred at most `--max-width` wide, no large empty half of the screen, forms in a centred card, footer at the bottom. Check each new screen at 360 px and 1280 px wide before the step is done.
- Palette and type from the Assignment 1 design: off-white `#F7F4EF`, deep red `#B23A3A`, charcoal `#2B2B2B`; headings in Libre Baskerville, text in DM Sans. Define them once as CSS variables.
- Accessible: semantic HTML, a label for every input, visible focus states, contrast at least 4.5:1, every action usable with the keyboard, touch targets at least 44 px.
- Everything Continente does in the app is simulated and must be labelled as such: "Continente confirmation – simulation".

### Design system (step 10, "calm")
Use the tokens in `:root` of `public/css/app.css`; never hard-code a new colour, size or shadow in a component.
- **Colour roles:** `--color-bg` (page), `--color-surface` (cards), `--color-sunken` (toolbars, tabs, neutral badges), `--color-text`, `--color-muted`, `--color-line` (hairlines, decoration only), `--color-border` (form fields), `--color-accent` (actions and the current page only) with `-dark` and `-tint`; success, warning and error each have a text colour and a tint. A colour role always comes with a text label or an icon, never colour alone. Measure every new text colour pair (at least 4.5:1).
- **Type scale:** `--text-xs` 13 · `sm` 14 · `base` 16 · `md` 18 · `lg` 22 · `xl` 28 · `2xl` 36 px. Headings Libre Baskerville; body, buttons and card titles DM Sans (400/500/600/700). Section labels are small uppercase "eyebrow" text.
- **Spacing scale:** `--space-0` … `--space-6` = 4 · 8 · 16 · 24 · 32 · 48 · 64 px. **Radius:** 8 px (`--radius-sm`: buttons, fields, chips), 14 px (`--radius`: cards), pill (`--radius-pill`: badges). **Shadows:** `--shadow-sm` (resting), `--shadow` (highlighted), `--shadow-lift` (hover).
- **Components** (reuse, do not invent new ones):
  - **Buttons:** `.button` (primary, filled red), `--secondary` (white, hairline border), `--ghost` (text), `--danger` (quiet red, for destructive actions, placed apart from the main action). One primary button per card. A form's main button is full width on phones only.
  - **Fields:** `.field` with a label, 44 px high; errors next to the field (`field_error()`) and an `error_summary()` above the form.
  - **Cards:** `.panel` / `.card` (white, hairline, 14 px). `.panel--highlight` for the one step the user has to take now; `.panel--accent` for the key number of a page.
  - **Badges and chips:** `.badge` with a status or role modifier (`--open`, `--accepted`, `--closed`, `--neutral` …), and `.group-chip`.
  - **Empty states:** the `partials/empty-state` partial: icon, title, sentence, at most one action, and none when the page header already offers it.
  - **Icons:** `icon()` from `helpers.php`, always next to text and hidden from screen readers.
  - **Messages:** `.alert--success|notice|error`; flash messages carry a hidden word ("Done", "Note", "Error").
  - **Back links:** `.back-link`.
  - **Stores:** shown with `store_chips()` (one small box per store, "Every store" when all are chosen); chosen in forms with `.choices--boxes` / `.choice--box`.
- **Layout:** the white sticky header (full width) with `aria-current="page"` in the menu, the page header (`.page-header`, optional `.eyebrow`), content in `.container`, the footer with the simulation note. Two columns from 64rem (`.detail-grid`, `.profile-grid`); one column on phones.
- **Copy:** short and plain. No filler sentences; a hint is one short sentence; prefer two short sentences over one long one; labels in cards use a colon ("Deadline: …").
- **Motion:** only short colour/shadow transitions (`--ease`, 160 ms) and a 1 px lift on clickable cards. Everything respects `prefers-reduced-motion`.

## Testing and verification
- Every service rule gets PHPUnit tests, including the failing cases (caps, expiry, visibility, invalid payment reports).
- Critical flows get a Playwright test: register/login, post a request, accept and complete a request.
- Run the tests after every change and report the result. A task is not done while a test fails.
- Tests must be able to fail: no tests that only check mocks or always pass.

## How to work with me
- Before writing code for a new flow, give a short plan (files to create or change) and wait for "go".
- After a change, list the files changed and how to check the result by hand.
- Explain anything non-obvious in plain language; I must be able to explain the code in a live demo.
- Suggest a commit message; I commit myself after checking.
- At the end of each task, replace the most recent `_(add a short note)_` in `docs/PROMPT_LOG.md` with a one-line summary of what was done.

## Commands
- Run locally: `php -S localhost:8000 -t public`
- Reset database: `php bin/db.php reset` (only on `dev` or `test`, never on `main`); production (Neon main) only with `php bin/db.php reset --production` from my laptop, after typing `main`
- Smoke test against the live site: `BASE_URL=https://<service>.onrender.com npx playwright test --config playwright.smoke.config.ts`
- Unit/integration tests: `vendor/bin/phpunit`
- End-to-end tests: `npx playwright test`
