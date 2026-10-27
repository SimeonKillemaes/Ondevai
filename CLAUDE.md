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

## UI rules
- Mobile-first, works from 360 px wide up to desktop.
- Every screen built in a step must also look designed on desktop, not only work: content aligned with the header, no large empty half of the screen, forms in a centred card, footer at the bottom. Check each new screen at 360 px and 1280 px wide before the step is done.
- Palette and type from the Assignment 1 design: off-white `#F7F4EF`, deep red `#B23A3A`, charcoal `#2B2B2B`; headings in Libre Baskerville, text in DM Sans. Define them once as CSS variables.
- Accessible: semantic HTML, a label for every input, visible focus states, contrast at least 4.5:1, every action usable with the keyboard, touch targets at least 44 px.
- The simulated till must always be labelled "Continente till – simulation".

## Testing and verification
- Every service rule gets PHPUnit tests, including the failing cases (caps, expiry, visibility, invalid till input).
- Critical flows get a Playwright test: register/login, post a request, accept and complete a request.
- Run the tests after every change and report the result. A task is not done while a test fails.
- Tests must be able to fail: no tests that only check mocks or always pass.

## How to work with me
- Before writing code for a new flow, give a short plan (files to create or change) and wait for "go".
- After a change, list the files changed and how to check the result by hand.
- Explain anything non-obvious in plain language; I must be able to explain the code in a live demo.
- Suggest a commit message; I commit myself after checking.
- After each flow is committed, deploy it: push to GitHub, let Render rebuild, and check `/health` and the new screens on the live URL. If the flow changed the schema, apply `schema.sql` and `seed.sql` to the Neon `main` branch first (SQL Editor). Remind me of this at the end of every flow.
- At the end of each task, replace the most recent `_(add a short note)_` in `docs/PROMPT_LOG.md` with a one-line summary of what was done.

## Commands
- Run locally: `php -S localhost:8000 -t public`
- Reset database: `php bin/db.php reset` (only on `dev` or `test`, never on `main`)
- Unit/integration tests: `vendor/bin/phpunit`
- End-to-end tests: `npx playwright test`
