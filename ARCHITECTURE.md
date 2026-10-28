# OndeVai – Architecture

This document fixes the technical decisions **before** any code is generated. Claude Code must follow it; changes to it are made by the author, not by the agent.

## 1. Context

OndeVai lets neighbours who are already going to a Continente store bring along groceries for people who cannot easily go themselves. The MVP covers one complete flow: a requester posts a list, a helper accepts it, shops, pays at the Continente till and reports it (confirmed by a simulated Continente), delivers, gets repaid and earns points. See `SPEC.md` for the user stories.

## 2. Stack

| Layer | Choice | Notes |
|---|---|---|
| Language | PHP 8.3 | No framework; Composer only for tooling and a few small libraries |
| Database | PostgreSQL (Neon, Frankfurt) | Branches: `main` (live), `dev` (local development), `test` (automated tests) |
| Data access | PDO with prepared statements | All SQL lives in `src/Repositories/` |
| Geocoding | OpenStreetMap Nominatim (free) | Only when an address is saved; see section 5 |
| Front end | Server-rendered HTML, one external stylesheet, minimal vanilla JavaScript | No React/Vue, no CSS framework |
| Auth | PHP sessions, `password_hash` / `password_verify` | CSRF token on every POST form |
| Unit/integration tests | PHPUnit | Integration tests run against the Neon `test` branch |
| End-to-end tests | Playwright (Node) | Critical flows only |
| Hosting | Render free web service (Docker, `php:8.3-apache`), region Frankfurt | Fallback: FEUP server (Apache + PHP + PostgreSQL) |
| Configuration | Environment variable `DATABASE_URL` (+ `APP_ENV`) | Read from `.env` locally; never committed |

## 3. Layers and request flow

```
Browser
  │  HTTP request
  ▼
public/index.php ── front controller: starts session, loads config, routes the URL
  │
  ▼
src/Controllers/   ── read input, check login + CSRF, validate, call a service or repository,
  │                   then render a view or redirect (Post/Redirect/Get)
  ▼
src/Services/      ── business rules that are more than one query:
  │                   points rules, request status changes, deadline expiry, mock till
  ▼
src/Repositories/  ── the only place with SQL; one repository per main table
  │
  ▼
PostgreSQL (Neon)

src/Views/         ── PHP templates; every output escaped with a helper e()
```

**Rules between layers**
- Views never query the database.
- Controllers never contain SQL.
- Business rules (points, status transitions, caps) live in Services so they can be unit-tested without a browser.

## 4. Folder structure

```
OndeVai/
├── ARCHITECTURE.md · SPEC.md · CLAUDE.md · README.md
├── Dockerfile · composer.json · phpunit.xml · package.json (Playwright)
├── .env.example          DATABASE_URL=..., APP_ENV=local
├── .claude/              settings.json + hooks/log_prompt.py (prompt log)
├── docs/                 PLAN, PROMPT_LOG, TESTING, UX_REVIEW, DEMO, data-model
├── bin/
│   └── db.php            php bin/db.php reset|seed  (applies schema.sql and seed.sql)
├── database/
│   ├── schema.sql        all tables, keys and constraints
│   └── seed.sql          realistic demo data (Matosinhos stores, Fernanda, Inês, …)
├── public/               the ONLY folder exposed by the web server
│   ├── index.php
│   ├── css/app.css
│   └── js/app.js
├── src/
│   ├── Core/             Router, Database (PDO), Session, Csrf, View, helpers
│   ├── Controllers/
│   ├── Services/
│   ├── Repositories/
│   └── Views/            layout.php + one folder per area
└── tests/
    ├── Unit/
    ├── Integration/
    └── e2e/
```

## 5. Key design decisions

| Decision | Choice | Reason |
|---|---|---|
| Location and distance | Users enter a **street address and postcode**. When the address is saved, the app converts it once into coordinates with **OpenStreetMap Nominatim** (free geocoding) and stores latitude/longitude. If the address cannot be found, the user's **usual Continente** store is used as their location. Stores have fixed coordinates. Distance = straight-line (haversine) distance from the store the helper is going to, to the requester's home, shown rounded to 0.1 km. | Works for anyone who knows their address; no paid API; the distance answers the helper's question "how far out of my way is this delivery?". |
| Continente confirmation | The helper pays at the real till with their linked card, then reports store and amount on the delivery page. A `ContinenteGateway` (interface in `src/Services/`) confirms the purchase: `SimulatedContinenteGateway` in the MVP, shown as "Continente confirmation – simulation". A confirmed purchase creates a `till_transactions` row with the card number from the profile; an unconfirmed one is saved as not verified (no points). | No access to Continente's real systems; a real API could replace the simulated gateway without changing the rest of the app. |
| Helper without a card | Enters the amount by hand; the request is marked "not verified, no points". | Receipt photo upload is postponed: Render's free file system is not persistent. |
| Money | Never handled by the app; repayment is confirmed by both users. | As in the specification (MB Way or cash outside the platform). |
| Request life cycle | `open → accepted → bought → delivered → closed`, plus `expired` and `cancelled`. Status changes only through the services in `src/Services/` (`RequestService`, `BringAlongService`), and every change is one atomic `UPDATE requests SET status = … WHERE id = … AND status = '<expected status>'` in `RequestRepository`, so two actions on the same request can never both succeed. A request can also be cancelled by the system (`open → cancelled`) when it loses its last visibility; this also goes through `RequestService`. | One place that enforces the rules. |
| Expiry | Checked when requests are read (`deadline < now()` and status `open` → `expired`). | No cron job needed on the free host. |
| Leaving a group | `GroupService::leave()` runs in one database transaction: remove the membership, hand over the admin role (longest-standing member, ties by lowest user id) or delete the group, unlink the leaver's open requests and cancel those with no visibility left (`cancel_reason = no_visibility_left`). | Either everything happens or nothing does; no half-left groups. |
| Points | `points_ledger` table: one row per credit (delivery) or per discount used (simulated). Balance = sum. | Auditable and easy to test. |
| Time zone | Stored as `timestamptz`, shown in Europe/Lisbon. | |
| Language of the UI | English | Course language. |
| API for other applications | Not in this MVP; the router is designed so `/api/...` JSON routes can be added in the next assignment. | Brief: app must later be reachable by other applications. |

### Geocoding (Nominatim)

- Called only when a user saves their address (registration or profile), never on page views.
- Behind an interface `Geocoder` in `src/Services/`: `NominatimGeocoder` for real use, `FakeGeocoder` in tests (no network calls in automated tests).
- Follows the OpenStreetMap usage policy: a descriptive User-Agent identifying OndeVai, at most one request per second, results stored in the database.
- On failure or no result: the address is still saved, coordinates stay empty and the usual Continente store's coordinates are used instead; the user sees a short notice.

## 6. Security basics

- Prepared statements only; no string-built SQL.
- Escape all output (`htmlspecialchars` via `e()`).
- CSRF token on every form; session cookie `HttpOnly`, `SameSite=Lax`, `Secure` in production.
- Authorization checks in controllers: only the requester can edit/cancel their request; only the accepted helper sees the exact address; only group members see group-only requests; the requester and the accepted helper always keep access to their own request.
- Secrets only in environment variables.

## 7. Environments

| Environment | Database | URL |
|---|---|---|
| Local | Neon `dev` branch | http://localhost:8000 (`php -S localhost:8000 -t public`) |
| Tests | Neon `test` branch | — |
| Production | Neon `main` branch | Render URL (Frankfurt) |
