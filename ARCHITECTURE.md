# OndeVai – Architecture

This document fixes the technical decisions **before** any code is generated. Claude Code must follow it; changes to it are made by the author, not by the agent.

## 1. Context

OndeVai lets neighbours who are already going to a Continente store bring along groceries for people who cannot easily go themselves. The MVP covers one complete flow: a requester posts a list, a helper accepts it, shops, pays at the Continente till and reports it (confirmed by a simulated Continente), delivers, gets repaid and earns points. See `SPEC.md` for the user stories.

In Assignment 3 OndeVai integrates with **Distill**, a receipt-reading app, through REST APIs in both directions. The API contract agreed with Distill is `docs/API_CONTRACT.md`; the API layer is described in section 8.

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
| Partner API (Assignment 3) | JSON REST under `/api/v1`, in the same front controller | See section 8 |
| Outbound HTTP (Assignment 3) | PHP's own HTTP stream functions, as for Nominatim; 30 s timeout | Only through `DistillClient` |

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

API calls from Distill (Assignment 3) take the same path with three differences: no session and no CSRF (the caller is a server, identified by the partner key), the controllers live in `src/Controllers/Api/`, and the answer is JSON instead of a view. Calls to Distill go out only through the `DistillClient` interface. See section 8.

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
├── docs/                 PLAN, PROMPT_LOG, TESTING, UX_REVIEW, DEMO, data-model,
│                         API_CONTRACT (shared with Distill), contract-examples/, integration-open-items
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
│   ├── Api/              API foundation (Assignment 3): ApiKernel, ApiError, ApiResponse,
│   │                     PartnerAuth, ActingUser, JsonBody, ApiCallLog, routes.php (API routes)
│   ├── Controllers/
│   │   └── Api/          JSON endpoints for Distill (Assignment 3)
│   ├── Services/         also DistillClient, HttpDistillClient, FakeDistillClient
│   ├── Repositories/
│   └── Views/            layout.php + one folder per area
└── tests/
    ├── Unit/
    ├── Integration/
    ├── Contract/         checks against docs/contract-examples/ (Assignment 3)
    └── e2e/
```

## 5. Key design decisions

| Decision | Choice | Reason |
|---|---|---|
| Location and distance | Users enter a **street address and postcode**. When the address is saved, the app converts it once into coordinates with **OpenStreetMap Nominatim** (free geocoding) and stores latitude/longitude. If the address cannot be found, the user's **usual Continente** store is used as their location. Stores have fixed coordinates. Distance = straight-line (haversine) distance from the store the helper is going to, to the requester's home, shown rounded to 0.1 km. | Works for anyone who knows their address; no paid API; the distance answers the helper's question "how far out of my way is this delivery?". |
| Continente confirmation | *Assignment 3: kept as a labelled fallback next to the receipt check by Distill (section 8).* The helper pays at the real till with their linked card, then reports store and amount on the delivery page. A `ContinenteGateway` (interface in `src/Services/`) confirms the purchase: `SimulatedContinenteGateway` in the MVP, shown as "Continente confirmation – simulation". A confirmed purchase creates a `till_transactions` row with the card number from the profile; an unconfirmed one is saved as not verified (no points). | No access to Continente's real systems; a real API could replace the simulated gateway without changing the rest of the app. |
| Helper without a card | Enters the amount by hand; the request is marked "not verified, no points". | Receipt photo upload is postponed: Render's free file system is not persistent. |
| Money | Never handled by the app; repayment is confirmed by both users. | As in the specification (MB Way or cash outside the platform). |
| Request life cycle | `open → accepted → bought → delivered → closed`, plus `expired` and `cancelled`. Status changes only through the services in `src/Services/` (`RequestService`, `BringAlongService`), and every change is one atomic `UPDATE requests SET status = … WHERE id = … AND status = '<expected status>'` in `RequestRepository`, so two actions on the same request can never both succeed. A request can also be cancelled by the system (`open → cancelled`) when it loses its last visibility; this also goes through `RequestService`. | One place that enforces the rules. |
| Expiry | Checked when requests are read (`deadline < now()` and status `open` → `expired`). | No cron job needed on the free host. |
| Leaving a group | `GroupService::leave()` runs in one database transaction: remove the membership, hand over the admin role (longest-standing member, ties by lowest user id) or delete the group, unlink the leaver's open requests and cancel those with no visibility left (`cancel_reason = no_visibility_left`). | Either everything happens or nothing does; no half-left groups. |
| Points | `points_ledger` table: one row per credit (delivery) or per discount used (simulated). Balance = sum. | Auditable and easy to test. |
| Time zone | Stored as `timestamptz`, shown in Europe/Lisbon. | |
| Language of the UI | English | Course language. |
| API for other applications | Not in this MVP; the router is designed so `/api/...` JSON routes can be added in the next assignment. *Assignment 3: added for Distill, see section 8.* | Brief: app must later be reachable by other applications. |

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
- *Assignment 3:* partner keys compared in constant time and never logged; redirect addresses only to the agreed partner origin; one-time connect codes stored as a hash. See section 8.

## 7. Environments

| Environment | Database | URL |
|---|---|---|
| Local | Neon `dev` branch | http://localhost:8000 (`php -S localhost:8000 -t public`) |
| Tests | Neon `test` branch | — |
| Production | Neon `main` branch | Render URL (Frankfurt) |

Assignment 3: in local development and in all automated tests Distill is replaced by `FakeDistillClient` (`DISTILL_CLIENT=fake`). Production uses the real Distill with the production keys; a separate pair of test keys is used for a manual check against Distill before the demo.

## 8. API layer (Assignment 3)

The contract with Distill is `docs/API_CONTRACT.md`. This section says how OndeVai implements its side.

### Routes and responses
- All API routes start with `/api/v1`. They are registered in their own file `src/Api/routes.php` (not in `src/routes.php`) and served by the same front controller `public/index.php`, which sends every path under `/api/` to `ApiKernel` before a session is started.
- The `Router` gets `put()` and `delete()` next to `get()` and `post()`, and a `{connectionId}` part that matches ids such as `con_4e8a9c21`.
- For paths under `/api/` the front controller does not start a session and does not check CSRF: the caller is a server, identified by its partner key, and sends no cookies.
- Every answer is JSON (`Content-Type: application/json; charset=utf-8`), UTF-8, field names in camelCase. 204 has no body.
- The error codes are defined once, in the enum `ApiError` (spelled as in the contract, each with its status and default message).
- One helper writes every error, in the contract's shape:
  `ApiResponse::error(ApiError $error, ?string $message = null)` → `{"error": {"code": "…", "message": "…"}}`.
  It is also used for the API's own errors (404 `not_found`, 405 `method_not_allowed`), so a partner never sees an HTML page.
- An uncaught exception answers 503 `unavailable` when the database is unreachable (Distill retries), otherwise 500 `internal_error`; always a neutral message, never a stack trace, and logged (type and place only).
- `GET /api/v1/ping` is ours only, **not part of the contract**: it lets both sides check the partner key and wake Render. Remove it before the final submission.
- A body that is not valid JSON, or not an object, is answered with 400 `invalid_body`.

### Partner key and acting user
- `PartnerAuth` reads `Authorization: Bearer <key>` and compares it with `ONDEVAI_INBOUND_KEY` using `hash_equals()` (constant time). During a key change `ONDEVAI_INBOUND_KEY_PREVIOUS` is accepted too. A missing or wrong key gives 401 `invalid_key`.
- Each accepted key has a **label** (`distill`, or `distill-previous` during a key change). The label is what gets logged, never the key.
- `X-Acting-User` is trimmed, lower-cased and looked up in `users.email`. Missing where it is required: 400 `invalid_body`. An unknown email is treated like a user without access (403 `not_connected` or `not_the_helper`), so the answer does not reveal which emails have an account.
- Use case 1 (3.1, 3.3, and 3.2 with `source` `distill_member`): the acting user must also have a row in `distill_connections`, otherwise 403 `not_connected`.
- Every API action then checks authorization itself, as web controllers do: only the accepted helper of a request may read it or send lines for it.

### Services and repositories
- `ConnectionService`: creates and exchanges one-time codes, replaces and removes connections.
- `ReceiptMatchService`: all checks and status rules of 3.2 in one database transaction. It locks the request row (`SELECT … FOR UPDATE`) so two sends for the same request cannot both succeed. The unique `line_id` backs up `line_already_used`. The same method handles a PUT from Distill and a `match` fetched with "Check again" (4.2).
- `ReceiptMatchValidator`: the body checks (step 2 of US-32), without a database, so they are unit-tested.
- A passed receipt check sets `assignments.amount_verified = true` and `verified_by = 'distill_receipt'`. `PointsService` is unchanged: it still only asks "is the amount verified?".
- New repositories: `ConnectionRepository`, `ConnectCodeRepository`, `ReceiptMatchRepository`, `GuestSessionRepository`, `ApiCallRepository`. SQL stays in `src/Repositories/`.

### Log of every API call
- Table `api_calls`: one row per call, inbound (Distill → OndeVai) and outbound (OndeVai → Distill).
- Logged: direction, key label, acting user (the email as sent), method, path, HTTP status, the contract's error code, the request code when the path has one, duration and time.
- Never logged: the partner key, the `Authorization` header, request or response bodies, one-time codes.
- Written after the answer is known, in its own statement outside the business transaction, so a refused call is still logged after its rollback. A failure to write the log never changes the answer.
- The log also supplies the reason shown to a helper after `result=not_accepted` (the last refused 3.2 for that request).

### Outbound calls: `DistillClient`
- Interface `DistillClient` in `src/Services/`, with one method per Distill endpoint:
  - `createGuestSession(string $helperEmail, string $returnUrl, array $requests)` (4.1)
  - `fetchRequestLines(string $helperEmail, string $code)` (4.2)
- `HttpDistillClient` sends the real calls to `DISTILL_BASE_URL` with `Authorization: Bearer <DISTILL_PARTNER_KEY>` and `X-Acting-User`. It waits at most 30 seconds. It turns Distill's answers into result objects; a contract error becomes an exception that carries the error code, and no answer becomes "unavailable".
- `FakeDistillClient` returns fixed answers taken from `docs/contract-examples/`, and can be told to fail with any error code. Used in PHPUnit and Playwright (`DISTILL_CLIENT=fake`, like `GEOCODER=fake`). Automated tests never call the real Distill.
- Same pattern as `Geocoder` / `ContinenteGateway`: the rest of the app does not know which one it gets.

### Money
- The API always uses **integer cents** (contract 1). The database keeps euros as `numeric(8,2)`, as before.
- Conversion happens only at the API boundary, in one small class `Money` (`toCents("5.07") → 507`, `fromCents(507) → "5.07"`), with integers and strings, never floats.

### Dates and times
- Server timestamps out (`acceptedAt`, `deadline`, `receivedAt`, `updatedAt`): ISO 8601 with offset, written in UTC, for example `2026-12-12T17:05:00+00:00`.
- Timestamps in (`linkExpiresAt`, `sentAt`): parsed with their offset.
- A receipt's `purchaseDate` + `purchaseTime` have no offset. They are read as **Europe/Lisbon local time**, turned into a `timestamptz` (`receipt_matches.purchased_at`) and only then compared with `assignments.accepted_at`. This also handles summer and winter time.

### Connect page
- `GET /connect/distill` and `POST /connect/distill` are normal web routes (session, login, CSRF).
- `returnUrl` must start with `https://distill-ma7f.vercel.app/` (defined once in `DistillConfig`, configurable as `DISTILL_ORIGIN`). Otherwise the page shows an error and redirects nowhere. `state` must be 8–256 visible characters and goes back unchanged.
- The login "return path" allow-list (`Auth::isAllowedReturnPath`) is extended to `/connect/distill` with its query string, so a user who has to log in comes back to the same page.
- One-time codes: 16 random characters (the alphabet of `InviteCodeGenerator`), stored only as a SHA-256 hash together with the user, `state` and `returnUrl`, valid 5 minutes (time from `Clock`, so tests can move it). Exchanging is one atomic `UPDATE … SET used_at = now() WHERE code_hash = … AND used_at IS NULL AND expires_at > now() RETURNING user_id`, so a code can never be used twice.

### Our address in `returnUrl`
- The task page address sent in 4.1 is built from `APP_BASE_URL` (`https://ondevai.onrender.com` in production), never from the request's `Host` header.

### Configuration (environment variables)

| Variable | Used for |
|---|---|
| `ONDEVAI_INBOUND_KEY` | The key Distill sends to OndeVai |
| `ONDEVAI_INBOUND_KEY_PREVIOUS` | Only during a key change |
| `DISTILL_PARTNER_KEY` | The key OndeVai sends to Distill |
| `DISTILL_BASE_URL` | `https://distill-ma7f.vercel.app/api/v1` |
| `DISTILL_ORIGIN` | Allowed start of `returnUrl` on the connect page |
| `APP_BASE_URL` | Our own address, for `returnUrl` in 4.1 |
| `DISTILL_CLIENT` | `fake` in local development and tests |

Names of the key variables are still to confirm with Distill (contract, section 8). Test and production keys are different.
