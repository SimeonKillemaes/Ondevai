# OndeVai – Data model

Designed before any screens are built (step 3 of `docs/PLAN.md`). `database/schema.sql` must match this document; change this document first, then the schema. Section 5 adds the tables and columns for the integration with Distill (Assignment 3).

## 1. Overview (ER diagram)

```mermaid
erDiagram
    stores ||--o{ users : "is usual store of"
    users ||--o{ requests : "posts"
    requests ||--|{ request_items : "contains"
    requests ||--|{ request_stores : "may be bought at"
    stores ||--o{ request_stores : ""
    requests ||--o{ request_groups : "is shared with"
    user_groups ||--o{ request_groups : ""
    user_groups ||--|{ group_members : "has"
    users ||--o{ group_members : "is member of"
    requests ||--o| assignments : "is accepted in"
    users ||--o{ assignments : "helps in"
    requests ||--o| till_transactions : "is paid in"
    stores ||--o{ till_transactions : ""
    requests ||--o{ ratings : "is rated in"
    users ||--o{ ratings : "gives / receives"
    users ||--o{ points_ledger : "earns"
    requests ||--o| points_ledger : "rewards"
    stores ||--o{ points_ledger : "discount used at"
```

## 2. Tables

### stores
Real Continente stores (seed data). Read-only in the MVP.

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| name | text | not null, unique |
| format | text | not null, one of `hipermercado`, `modelo`, `bom_dia` |
| address | text | not null |
| postcode | text | not null |
| latitude | numeric(9,6) | not null |
| longitude | numeric(9,6) | not null |

### users

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| name | text | not null |
| email | text | not null, unique; check: stored in lower case (`email = lower(email)`) |
| password_hash | text | not null (`password_hash()`, never the password) |
| address | text | not null; shown only to the accepted helper |
| postcode | text | not null |
| latitude | numeric(9,6) | null when the address could not be geocoded |
| longitude | numeric(9,6) | null when the address could not be geocoded |
| home_store_id | integer | not null, **FK → stores.id**; also the location fallback |
| card_number | char(13) | null, unique (one card per account, one account per card); check: 13 digits |
| phone | text | null; check: required when card_number is set |
| created_at | timestamptz | not null, default now() |

### user_groups
Named `user_groups` because `GROUPS` is an SQL keyword.

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| name | text | not null, 1–60 characters |
| type | text | not null, one of `private`, `public` |
| invite_code | text | not null, unique (random, used in the invite link; public groups get one too, but it is never shown) |
| created_by | integer | not null, **FK → users.id** |
| created_at | timestamptz | not null, default now() |

### group_members
Admin is a role here (not a column on the group), so the admin role can move to another member when the admin leaves (US-27).

| Column | Type | Rules |
|---|---|---|
| group_id | integer | **PK (part)**, **FK → user_groups.id**, on delete cascade |
| user_id | integer | **PK (part)**, **FK → users.id** |
| role | text | not null, one of `admin`, `member` |
| joined_at | timestamptz | not null, default now() (used to pick the next admin) |
| | | at most one `admin` per group (partial unique index on `group_id` where `role = 'admin'`) |

### requests

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| requester_id | integer | not null, **FK → users.id** |
| status | text | not null, one of `open`, `accepted`, `bought`, `delivered`, `closed`, `expired`, `cancelled` |
| visible_to_all | boolean | not null (true = shown in *All open requests*) |
| deadline | timestamptz | not null |
| estimated_total | numeric(8,2) | null (optional, typed by the requester); > 0 when given |
| request_code | char(8) | not null, unique (random; short reference for both people, e.g. in the MB Way description) |
| cancel_reason | text | null, one of `by_requester`, `no_visibility_left`, `nothing_available` (the helper found none of the items: every item skipped); check: set exactly when `status = 'cancelled'` |
| created_at | timestamptz | not null, default now() |
| updated_at | timestamptz | not null, default now(); set again by every status change (Assignment 3, see §5.2) |

Rules checked in `RequestService` (not possible as a simple SQL constraint): at least one item, at least one store, and `visible_to_all` or at least one group.

### request_items

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| request_id | integer | not null, **FK → requests.id**, on delete cascade |
| position | integer | not null (order in the list) |
| product | text | not null |
| brand | text | null (empty = any brand is fine) |
| quantity | integer | not null, ≥ 1 |
| rule | text | not null, default `other_brand_ok`; one of `other_brand_ok`, `only_this_brand`; check: `only_this_brand` only when a brand is set |
| outcome | text | not null, default `pending`; one of `pending`, `bought`, `alternative`, `skipped` |
| receipt_price | numeric(8,2) | null; the price from a Distill receipt check (Assignment 3, see §5.2) |

Rule checked in the service: `alternative` (other brand taken) is only allowed when a brand is set and `rule = other_brand_ok`. *(Assignment 3: the same rule applies to a receipt check (contract 3.2, draft 0.4): `alternative` only on an `other_brand_ok` item that names a brand.)*

### request_stores

| Column | Type | Rules |
|---|---|---|
| request_id | integer | **PK (part)**, **FK → requests.id**, on delete cascade |
| store_id | integer | **PK (part)**, **FK → stores.id** |

### request_groups

| Column | Type | Rules |
|---|---|---|
| request_id | integer | **PK (part)**, **FK → requests.id**, on delete cascade |
| group_id | integer | **PK (part)**, **FK → user_groups.id**, on delete cascade |

### assignments
One row when a helper accepts a request. `request_id` is unique, so two helpers can never accept the same request: if two accept at the same moment, the database rejects the second.

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| request_id | integer | not null, unique, **FK → requests.id** |
| helper_id | integer | not null, **FK → users.id** (not the requester) |
| accepted_at | timestamptz | not null, default now() |
| amount | numeric(8,2) | null until bought; > 0 when set |
| amount_verified | boolean | not null, default false (true when it comes from the till) |
| verified_by | text | null; `continente_simulation` or `distill_receipt`; set exactly when `amount_verified` is true (Assignment 3, see §5.2) |
| delivered_at | timestamptz | null |
| requester_confirmed_at | timestamptz | null ("paid and received") |
| helper_confirmed_at | timestamptz | null ("payment received") |
| points_result | text | null until closed; one of `credited`, `not_verified`, `under_minimum`, `pair_monthly_limit`, `helper_weekly_limit` (set in the same transaction that closes the request) |

### till_transactions
A purchase confirmed by Continente (simulated): the helper reported it, Continente confirmed it. `card_number` is the helper's linked card from the profile.

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| request_id | integer | not null, unique, **FK → requests.id** |
| store_id | integer | not null, **FK → stores.id** |
| card_number | char(13) | not null; check: 13 digits (the accepted helper's linked card, taken from the profile) |
| amount | numeric(8,2) | not null, > 0 |
| paid_at | timestamptz | not null, default now() |
| | | **FK (request_id, store_id) → request_stores**: the store must be one of the request's stores |

### ratings

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| request_id | integer | not null, **FK → requests.id** |
| from_user_id | integer | not null, **FK → users.id** |
| to_user_id | integer | not null, **FK → users.id**; check: different from from_user_id |
| stars | smallint | not null, 1–5 |
| comment | text | null |
| created_at | timestamptz | not null, default now() |
| | | unique (request_id, from_user_id): one rating per person per request |

### points_ledger

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| user_id | integer | not null, **FK → users.id** |
| kind | text | not null, default `delivery`; one of `delivery` (points earned), `discount_used` (points spent at Continente, simulated) |
| request_id | integer | null, unique, **FK → requests.id** (one credit per request); set exactly when kind = `delivery` |
| store_id | integer | null, **FK → stores.id**; set exactly when kind = `discount_used` |
| points | integer | not null; > 0 for `delivery`, < 0 for `discount_used` |
| created_at | timestamptz | not null, default now() |

Balance = sum of `points` (earned minus used); 100 points = €1. The limits of US-17 count only `delivery` rows.

## 3. Indexes (besides PKs and unique constraints)

- `requests (status, deadline)` – feed and expiry checks
- `request_stores (store_id)` – feed filtered by store
- `group_members (user_id)` – "my groups"
- `points_ledger (user_id, created_at)` – caps per week/month and rewards page

## 4. Seed data

Real Continente stores (addresses and coordinates looked up once in OpenStreetMap and written into `seed.sql`):

| Store | Format | Address |
|---|---|---|
| Continente Matosinhos | hipermercado | Rua João Mendonça 505, 4464-503 Senhora da Hora (Matosinhos) |
| Continente Bom Dia Porto Mota Pinto | bom_dia | Rua do Professor Mota Pinto, 4100-289 Porto |
| Continente Bom Dia Cufra (Av. da Boavista) | bom_dia | Avenida da Boavista 2528, 4100-119 Porto |
| Continente Bom Dia Via Rápida | bom_dia | Via de Cintura Interna, 4150-004 Porto |
| Continente Antas | hipermercado | Via Futebol Clube do Porto, 4350-415 Porto |
| Continente Gaia Jardim (Arrábida) | hipermercado | Avenida dos Escultores 119, 4404-504 Vila Nova de Gaia |
| Continente Bom Dia Foz | bom_dia | Rua João de Barros 265, 4150-414 Porto |
| Continente Bom Dia Campo 24 de Agosto | bom_dia | Rua de Fernandes Tomás, 4000-208 Porto |

Users, groups and requests as described in `SPEC.md` §5, so every screen has content. A second public group, "Leça da Palmeira Parents" (Rui admin, Inês member), gives the public-group search something to find. Five more neighbours (Tiago, Sofia, Pedro, Ana, Carlos; users 5–9) have eight open requests for everyone at the other stores (requests 15–22) and two closed, Continente-confirmed deliveries with points and ratings (23–24); the first four users, their groups and requests 1–14 are unchanged. Three more neighbours (João, Joana, Miguel; users 10–12) and four more groups (Foz do Douro Neighbours, Rua do Heroísmo 220 (private), Gaia Families, Antas Football Friends; groups 4–7) have requests 25–33 shared with those groups: open ones, one accepted and one closed without points (the helper has no card). None of the first four users is in groups 4–7.

## 5. New in Assignment 3: integration with Distill

**Status:** `distill_connections` and `api_calls` are in `database/schema.sql` since integration step 2 (API foundation), `distill_connect_codes` since step 3 (connecting accounts), `requests.updated_at` since step 4 (endpoints 3.1 and 3.3; migration `database/migrations/2026-12-10_requests_updated_at.sql` for databases with data), `receipt_matches`, `receipt_match_lines`, `request_items.receipt_price` and `assignments.verified_by` since step 5 (endpoint 3.2; migration `database/migrations/2026-12-10_receipt_matches.sql`), `guest_sessions`, `guest_session_requests` and `request_receipt_checks` since step 6 (Upload receipt, 4.1 and 4.2; migration `database/migrations/2026-12-10_guest_sessions.sql`). Contract draft 0.5 replaced `receipt_matches.store_id` and `store_name_read` with `store_name_printed` (migration `database/migrations/2026-12-11_store_as_printed.sql`). All existing tables stay.

### 5.1 Overview

```mermaid
erDiagram
    users ||--o| distill_connections : "connects"
    users ||--o{ distill_connect_codes : "asks for"
    requests ||--o| receipt_matches : "is checked by"
    receipt_matches ||--|{ receipt_match_lines : "has"
    request_items ||--o{ receipt_match_lines : "is covered by"
    users ||--o{ guest_sessions : "starts"
    guest_sessions ||--|{ guest_session_requests : "covers"
    requests ||--o{ guest_session_requests : ""
    requests ||--o| request_receipt_checks : "is looked up"
```

`api_calls` has no foreign keys on purpose: it must also log calls with an unknown email or an unknown request code.

### 5.2 New columns on existing tables

**requests.updated_at**

| Column | Type | Rules |
|---|---|---|
| updated_at | timestamptz | not null, default now(); set again by every status change (in the same atomic `UPDATE` in `RequestRepository`) |

*Why:* 3.3 returns `updatedAt`. Working it out from five other timestamps would be fragile; one column changed in the one place where status changes is simple.

**request_items.receipt_price**

| Column | Type | Rules |
|---|---|---|
| receipt_price | numeric(8,2) | null; the item's price from the receipt (sum of its lines' `priceCents`, stored in euros); ≥ 0; check: only set when `outcome` is `bought` or `alternative` |

*Why:* the requester sees each item with its real price (US-36). The item's **outcome** is stored in the existing `outcome` column: a receipt check overwrites it with `bought`, `alternative` or `skipped`, so the rest of the app reads outcomes in one place. The price is also derivable from the lines, but storing it on the item keeps the request page a simple query and makes the "sum of lines" rule checked once, when the match is saved.

**assignments.verified_by**

| Column | Type | Rules |
|---|---|---|
| verified_by | text | null; one of `continente_simulation`, `distill_receipt`; check: set exactly when `amount_verified` is true |

*Why:* today `amount_verified = true` is always shown as "confirmed by Continente (simulation)". A receipt check also verifies the amount, but must show "Receipt checked" instead. `PointsService` keeps reading only `amount_verified`, so the points rules do not change. Seed data: the verified seed assignments get `continente_simulation`.

### 5.3 New tables

#### distill_connections
One row per OndeVai account connected to Distill (use case 1).

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| connection_id | text | not null, unique; random public id sent to Distill, e.g. `con_4e8a9c21` |
| user_id | integer | not null, unique, **FK → users.id**, on delete cascade |
| created_at | timestamptz | not null, default now() |

*Why:* `user_id` unique gives "one OndeVai account connects to one Distill account". Connecting again deletes the old row and inserts a new one in one transaction, so the old `connectionId` stops working. Disconnecting (profile or `DELETE`) deletes the row; the history stays in `api_calls`. The public id is separate from `id` so Distill never sees or guesses our row numbers. Distill does not send its own account id, so OndeVai cannot check the other half of "one to one"; Distill does.

#### distill_connect_codes
One-time codes from the connect page.

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| user_id | integer | not null, **FK → users.id**, on delete cascade |
| code_hash | char(64) | not null, unique; SHA-256 (hex) of the code. The code itself is never stored |
| state | text | not null, 8–256 characters; Distill's `state`, passed back unchanged *(added in step 3)* |
| return_url | text | not null; Distill's callback page the user was sent back to *(added in step 3)* |
| expires_at | timestamptz | not null; `created_at` + 5 minutes |
| used_at | timestamptz | null until exchanged; set once |
| created_at | timestamptz | not null, default now() |

*Why:* the code works like a password for five minutes, so only its hash is stored: someone who reads the database cannot exchange a live code. A fast hash (SHA-256) is enough because the code is long, random and short-lived, and the lookup must find the row by its hash. Single use and expiry are enforced in one atomic `UPDATE … WHERE used_at IS NULL AND expires_at > now()`. `state` and `return_url` record which Distill request the code was made for, so a code can be traced in a check or a dispute; the exchange itself only needs the code.

#### receipt_matches
The receipt lines Distill matched to one request: one row per request (the current match).

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| request_id | integer | not null, unique, **FK → requests.id** |
| receipt_reference | text | not null; Distill's id for the receipt, e.g. `rcp_3f2a9c1e5b7d4e8a` |
| send_id | text | not null; Distill's id for the send, e.g. `snd_5b7d4e8a` |
| source | text | not null, one of `distill_member`, `distill_guest` |
| store_name_printed | text | null; `storeNameAsPrinted`, the store as printed on the receipt; shown to the requester, not checked (contract 0.5) |
| purchased_at | timestamptz | not null; `purchaseDate` + `purchaseTime` read as Europe/Lisbon time |
| receipt_total | numeric(8,2) | not null; `receiptTotalCents` (a required field), for information only; ≥ 0 |
| total | numeric(8,2) | not null, ≥ 0; `totalCents`, the amount the requester repays (copied to `assignments.amount`) |
| received_at | timestamptz | not null, default now(); set again when a retry replaces the match |

Index: `receipt_matches (receipt_reference)`.

*Why:* `request_id` unique means one current match per request; a retry replaces it (update this row, delete and insert the lines, in one transaction). A receipt that covers several requests gives several rows with the same `receipt_reference` and `send_id`. The rule "the same `receipt_reference` always has the same `send_id`" (`receipt_already_used`) spans rows, so `ReceiptMatchService` checks it inside the transaction, using the index. Only matches that passed every check are stored; a refused send leaves no row.

#### receipt_match_lines
The receipt lines of a match, each assigned to one request item.

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| receipt_match_id | integer | not null, **FK → receipt_matches.id**, on delete cascade |
| request_item_id | integer | not null, **FK → request_items.id** |
| line_id | text | not null, **unique**; Distill's `lineId`, e.g. `ln_9c217d4e` |
| name | text | not null; as printed, e.g. `LEITE MG MIMOSA 1L` |
| brand | text | null |
| quantity | numeric(8,3) | not null, > 0 (may be a decimal for `kg`) |
| unit | text | not null, one of `each`, `kg` |
| unit_price | numeric(8,2) | not null, ≥ 0 (per unit or per kg) |
| price | numeric(8,2) | not null, ≥ 0 |

*Why:* `line_id` is unique across **all** requests, so the database itself guarantees "each receipt line, or part of a split line, goes to at most one request" (`line_already_used`). On a retry for the same request, the old lines are deleted first in the same transaction, so they do not block themselves. That the item belongs to the match's request is checked in the service.

#### guest_sessions
Guest sessions OndeVai asked Distill for (use case 2).

| Column | Type | Rules |
|---|---|---|
| id | serial | **PK** |
| session_id | text | not null, unique; Distill's `sessionId`, e.g. `gs_7d4e5f6a` |
| helper_id | integer | not null, **FK → users.id** |
| return_url | text | not null; the task page Distill sends the helper back to (`APP_BASE_URL` + `/deliveries/{id}`) |
| link_expires_at | timestamptz | not null; `linkExpiresAt` |
| session_minutes | smallint | not null, > 0; `sessionMinutes` |
| last_result | text | null; one of `sent`, `expired`, `cancelled`, `not_accepted`; the last `result` on the return page (shown only, never trusted for status) |
| created_at | timestamptz | not null, default now() |

#### guest_session_requests

| Column | Type | Rules |
|---|---|---|
| guest_session_id | integer | **PK (part)**, **FK → guest_sessions.id**, on delete cascade |
| request_id | integer | **PK (part)**, **FK → requests.id** |

Index: `guest_session_requests (request_id)`.

*Why:* one session can cover several requests (contract 4.1), hence the link table. The sessions give the waiting state (US-35): a request is "waiting for the receipt" while it is *accepted* and its newest session came back with `sent`, or has no result yet and can still be running (`link_expires_at` + `session_minutes`). The newest session of a helper is the current one; Distill closes the older ones. The return page's parameters are checked against `session_id`, `helper_id` and the request, so a made-up link cannot change anything; the request's status always comes from OndeVai's own tables.

#### request_receipt_checks
Per request: the last lookup at Distill (contract 4.2) and the last refused receipt.

| Column | Type | Rules |
|---|---|---|
| request_id | integer | **PK**, **FK → requests.id** |
| last_lookup_at | timestamptz | null; when Distill was last asked (at most once every 30 seconds per request) |
| lookup_status | text | null; one of `none`, `in_progress`, `expired`, `sent`: Distill's last answer |
| refusal_code | text | null; the error code of the last refused receipt (`purchased_before_acceptance`, …), from a PUT 3.2 or a lookup |
| refused_at | timestamptz | null; when it was refused |

*Why:* the 30-second limit must hold across page loads, browsers and both people (requester and helper), so it is stored, and claimed with one `INSERT … ON CONFLICT DO UPDATE … WHERE` so two page loads cannot both call Distill. The refusal is saved after the rollback of the refused send, so the task page can explain it (US-37). A new guest session clears `lookup_status` and the refusal.

#### api_calls
A log of every API call, in both directions.

| Column | Type | Rules |
|---|---|---|
| id | bigserial | **PK** |
| direction | text | not null, one of `inbound`, `outbound` |
| key_label | text | not null; the label of the key used (`distill`, `distill-previous`), or `invalid` when the key was missing or wrong. Never the key |
| acting_user | text | null; `X-Acting-User` as sent (lower case); null for `POST /connections/exchange` |
| method | text | not null |
| path | text | not null; path and query string (no secrets travel in URLs) |
| status | smallint | not null; the HTTP status, or 0 when an outbound call got no answer |
| error_code | text | null; the contract's error code when status ≥ 400; for an outbound call also `unavailable` (no answer) or `bad_response` (an answer not in the contract's shape) |
| request_code | char(8) | null; the request code when the path has one |
| duration_ms | integer | null |
| created_at | timestamptz | not null, default now() |

Indexes: `api_calls (request_code, created_at)`, `api_calls (created_at)`.

*Why:* the contract accepts the risk that a key holder can name any email, on condition that every call is logged with the key and the acting user. The key itself is never stored, nor are bodies (receipt lines, one-time codes). `acting_user` is text, not a foreign key, so calls with unknown emails are logged too. `error_code` and `request_code` help to trace a refused receipt; the reason shown on the task page comes from `request_receipt_checks`.

### 5.4 Indexes added (besides PKs and unique constraints)

- `receipt_matches (receipt_reference)`: the `receipt_already_used` check
- `receipt_match_lines (receipt_match_id)`: replacing a match's lines on a retry
- `guest_session_requests (request_id)`: the waiting state on a request page
- `api_calls (request_code, created_at)`: the calls about one request
- `api_calls (created_at)`: reading the log
