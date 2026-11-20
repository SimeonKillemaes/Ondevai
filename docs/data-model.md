# OndeVai – Data model

Designed before any screens are built (step 3 of `docs/PLAN.md`). `database/schema.sql` must match this document; change this document first, then the schema.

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

Rule checked in the service: `alternative` (other brand taken) is only allowed when a brand is set and `rule = other_brand_ok`.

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
