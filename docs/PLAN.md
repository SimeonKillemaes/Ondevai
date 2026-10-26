# OndeVai – Assignment 2 (MVP) plan

**Deadline:** Sunday 15 November, 23:59 (Moodle: app link + PDF with data tables and screenshots)
**Live demo:** 5 minutes, 16–20 November (book a slot with Professor Armindo)
**Way of working:** VS Code + Claude Code in the local `OndeVai` folder, code in a GitHub repository, every prompt logged in `docs/PROMPT_LOG.md`.

---

## 1. Decisions

| Topic | Decision | Why |
|---|---|---|
| Language | PHP 8.3 (no heavy framework) | Simple, what the course expects, and FEUP stays available as a fallback host |
| Database | PostgreSQL | Required by the brief's examples, and free hosted options exist |
| Front end | Server-rendered HTML + plain CSS + a little JavaScript | Matches the CSS class; easy to explain in the demo |
| Tests | PHPUnit (logic) + Playwright (critical flows) | Brief asks for automated tests of main logic and user flows |
| Hosting (app) | Render, free web service via Docker | Not the FEUP server, as preferred; public URL reachable by other apps |
| Hosting (database) | Neon, free Postgres | Render's free database is deleted after 30 days; Neon's free plan has no expiry |
| Continente | Mock till service inside the app, clearly labelled as a simulation | There is no real access to Continente's systems |
| Fallback host | FEUP server (PHP + PostgreSQL) | Same stack, so we can switch if Render causes problems |

**Known limitation:** Render's free service sleeps after 15 minutes without traffic and takes about a minute to wake up. Open the app a few minutes before the demo.

---

## 2. MVP scope

**In the MVP (one complete flow, end to end):**
1. Register and log in
2. Create a request: items with a rule per item (alternative OK / only this one), one or more Continente stores, a deadline, visibility (everyone nearby and/or groups)
3. My requests with a status timeline; requests expire at the deadline
4. Helper feed (My groups / Nearby), request detail, accept the whole list
5. In-store checklist and checkout via the mock till (store, time, amount)
6. Mark delivered → requester confirms repayment → helper confirms → points credited
7. Mutual rating
8. Groups: create private or public, join with an invite link, leave, group-only visibility
9. Rewards page: points balance and history

**Left out (later):** chat, leaderboards, streak and urgent bonuses, badges, notifications, reports, admin approval, catalogue prices, real payments.

---

## 3. Data tables (first draft, to be finalised in step 3)

| Table | Key attributes | Keys |
|---|---|---|
| users | name, email, password_hash, address, postcode, lat/lng (from geocoding, may be empty), home_store_id, card_number (optional), phone | PK id, FK home_store_id → stores |
| stores | name, format (Hiper/Modelo/Bom Dia), address, lat/lng | PK id |
| requests | requester_id, deadline, status, visible_to_all (boolean; groups via request_groups), cancel_reason (empty / by_requester / no_visibility_left), estimated_total, created_at | PK id, FK requester_id → users |
| request_items | request_id, name, quantity, rule (alternative_ok / only_this), state (open/bought/alternative/skipped) | PK id, FK request_id → requests |
| request_stores | request_id, store_id | PK (request_id, store_id), FKs |
| groups | name, type (private/public), invite_code, admin_id | PK id, FK admin_id → users |
| group_members | group_id, user_id, joined_at | PK (group_id, user_id), FKs; ON DELETE CASCADE on group_id |
| request_groups | request_id, group_id | PK (request_id, group_id), FKs; ON DELETE CASCADE on group_id |
| assignments | request_id, helper_id, accepted_at, delivered_at, repaid_at, confirmed_at | PK id, FK request_id → requests, FK helper_id → users |
| till_transactions | request_id, store_id, amount, paid_at, card_number | PK id, FKs |
| ratings | request_id, from_user_id, to_user_id, stars, comment | PK id, FKs, unique (request_id, from_user_id) |
| points_ledger | user_id, request_id, points, reason, created_at | PK id, FKs |

---

## 4. Steps

| # | Step | Output |
|---|---|---|
| 0 | **Set-up:** install Git, PHP 8.3, Composer, PostgreSQL (or Docker), VS Code + Claude Code; create GitHub repo; Render and Neon accounts | Empty repo with folder structure, prompt-logging hook working |
| 1 | **Write before prompting:** `ARCHITECTURE.md` (stack, layers, folder structure), `SPEC.md` (MVP user stories + acceptance criteria from Assignment 1), `CLAUDE.md` (project rules) | Three documents committed |
| 2 | **Walking skeleton online:** a "Hello OndeVai" page connected to Neon, deployed on Render, built with Claude Code following `CLAUDE.md` | Public URL works from day one |
| 3 | **Data tables:** final schema with PKs/FKs, `schema.sql`, `seed.sql` with realistic data (Fernanda, Inês, Matosinhos stores), ER diagram | Database running locally and on Neon |
| 4 | **Flow 1 – Accounts:** register, log in, log out, profile with optional card | Tests + manual check + commit |
| 5 | **Flow 2 – Requests:** create request, my requests, status, expiry | Tests + manual check + commit |
| 6 | **Flow 3 – Helping:** feed, detail, accept, checklist, mock till, delivered | Tests + manual check + commit |
| 7 | **Flow 4 – Closing:** repayment confirmations, rating, points, rewards page | Tests + manual check + commit |
| 8 | **Flow 5 – Groups:** create, invite link, join, leave, group-only visibility | Tests + manual check + commit |
| 9 | **Testing round:** fill gaps in PHPUnit and Playwright tests; manual checklist of every screen | Test report in `docs/TESTING.md` |
| 10 | **UX/UI review:** LLM review of hierarchy, contrast, spacing, consistency, accessibility, phone size; then your own comparison with the Assignment 1 mockups | Fixes committed + notes in `docs/UX_REVIEW.md` |
| 11 | **Final deploy and checks** on Render + Neon | Stable public URL |
| 12 | **Submission PDF:** data tables + screenshots of every main screen | PDF uploaded with link |
| 13 | **Demo:** script, realistic data, two rehearsals of 5 minutes | Demo script in `docs/DEMO.md` |

**Rule for every flow:** plan the flow → prompt Claude Code → read the changes → run the tests → click through by hand → commit. Never accept a change you haven't checked.

---

## 5. Proposed folder structure

```
OndeVai/
├── CLAUDE.md               project rules for Claude Code
├── SPEC.md                 MVP user stories + acceptance criteria
├── ARCHITECTURE.md         stack, layers, folder structure, decisions
├── README.md               how to run, test and deploy
├── Dockerfile              for Render
├── composer.json
├── .env.example            database URL etc. (real .env never committed)
├── .claude/
│   └── settings.json       hook that logs every prompt
├── docs/
│   ├── PLAN.md             this file
│   ├── PROMPT_LOG.md       every prompt, in order
│   ├── TESTING.md          automated + manual test results
│   ├── UX_REVIEW.md        review findings and changes
│   └── DEMO.md             5-minute demo script
├── database/
│   ├── schema.sql
│   └── seed.sql
├── public/                 the only folder the web server exposes
│   ├── index.php           front controller (routes)
│   ├── css/
│   └── js/
├── src/
│   ├── Controllers/        handle requests, call services, choose a view
│   ├── Repositories/       all SQL lives here
│   ├── Services/           business rules: points, deadlines, mock till
│   └── Views/              HTML templates
└── tests/
    ├── Unit/               PHPUnit: points rules, expiry, visibility
    ├── Integration/        PHPUnit against a test database
    └── e2e/                Playwright: the critical flows
```

---

## 6. Traps to avoid when working with the AI

1. **Wrong stack for hosting:** decide the stack first and write it in `CLAUDE.md`, so the AI does not switch to React/Node.
2. **No real database:** no in-memory data or `localStorage`; everything goes through PostgreSQL.
3. **Scope creep:** only build what is in `SPEC.md`; one flow at a time.
4. **Tests that test nothing:** tests must check real rules and real flows, and must fail when the code is broken.
5. **Invisible process:** `SPEC.md`, `CLAUDE.md`, `ARCHITECTURE.md`, the prompt log and small commits are part of the grade.
6. **Code you can't explain:** read every change before accepting it; ask Claude Code to explain anything unclear.
7. **Pretending Continente is real:** the till is a labelled simulation.
8. **Secrets in the repo:** database passwords only in `.env` (never committed).
9. **"Reachable by other apps":** deploy early, not on the last day.
