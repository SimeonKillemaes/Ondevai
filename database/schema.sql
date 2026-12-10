-- OndeVai database schema. Implements docs/data-model.md; change that document first.
-- Re-runnable: drops all tables and creates them again (all data is lost).
-- Run with: php bin/db.php reset

DROP TABLE IF EXISTS request_receipt_checks, guest_session_requests, guest_sessions, receipt_match_lines, receipt_matches, api_calls, distill_connect_codes, distill_connections, points_ledger, ratings, till_transactions, assignments,
    request_groups, request_stores, request_items, requests,
    group_members, user_groups, users, stores CASCADE;

-- Real Continente stores (seed data, read-only in the MVP)
CREATE TABLE stores (
    id        serial PRIMARY KEY,
    name      text NOT NULL UNIQUE,
    format    text NOT NULL CHECK (format IN ('hipermercado', 'modelo', 'bom_dia')),
    address   text NOT NULL,
    postcode  text NOT NULL,
    latitude  numeric(9,6) NOT NULL,
    longitude numeric(9,6) NOT NULL
);

CREATE TABLE users (
    id            serial PRIMARY KEY,
    name          text NOT NULL,
    email         text NOT NULL UNIQUE CHECK (email = lower(email)),
    password_hash text NOT NULL,
    address       text NOT NULL,
    postcode      text NOT NULL,
    latitude      numeric(9,6),          -- null when the address could not be geocoded
    longitude     numeric(9,6),
    home_store_id integer NOT NULL REFERENCES stores (id),
    card_number   char(13) UNIQUE CHECK (card_number ~ '^[0-9]{13}$'),
    phone         text,
    created_at    timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT users_card_needs_phone CHECK (card_number IS NULL OR phone IS NOT NULL)
);

-- "groups" is an SQL keyword, hence user_groups
CREATE TABLE user_groups (
    id          serial PRIMARY KEY,
    name        text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 60),
    type        text NOT NULL CHECK (type IN ('private', 'public')),
    invite_code text NOT NULL UNIQUE,
    created_by  integer NOT NULL REFERENCES users (id),
    created_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE group_members (
    group_id  integer NOT NULL REFERENCES user_groups (id) ON DELETE CASCADE,
    user_id   integer NOT NULL REFERENCES users (id),
    role      text NOT NULL CHECK (role IN ('admin', 'member')),
    joined_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (group_id, user_id)
);

-- At most one admin per group
CREATE UNIQUE INDEX group_members_one_admin ON group_members (group_id) WHERE role = 'admin';

CREATE TABLE requests (
    id              serial PRIMARY KEY,
    requester_id    integer NOT NULL REFERENCES users (id),
    status          text NOT NULL CHECK (status IN
                        ('open', 'accepted', 'bought', 'delivered', 'closed', 'expired', 'cancelled')),
    visible_to_all  boolean NOT NULL,
    deadline        timestamptz NOT NULL,
    estimated_total numeric(8,2) CHECK (estimated_total > 0),   -- optional
    request_code    char(8) NOT NULL UNIQUE,
    cancel_reason   text CHECK (cancel_reason IN ('by_requester', 'no_visibility_left', 'nothing_available')),
    created_at      timestamptz NOT NULL DEFAULT now(),
    -- set again by every status change in RequestRepository (API 3.3 updatedAt)
    updated_at      timestamptz NOT NULL DEFAULT now(),
    -- a reason is given exactly when the request is cancelled
    CONSTRAINT requests_cancel_reason_iff_cancelled
        CHECK ((status = 'cancelled') = (cancel_reason IS NOT NULL))
);

CREATE TABLE request_items (
    id         serial PRIMARY KEY,
    request_id integer NOT NULL REFERENCES requests (id) ON DELETE CASCADE,
    position   integer NOT NULL,
    product    text NOT NULL,
    brand      text,                  -- null = any brand is fine
    quantity   integer NOT NULL CHECK (quantity >= 1),
    rule       text NOT NULL DEFAULT 'other_brand_ok'
                   CHECK (rule IN ('other_brand_ok', 'only_this_brand')),
    outcome    text NOT NULL DEFAULT 'pending'
                   CHECK (outcome IN ('pending', 'bought', 'alternative', 'skipped')),
    -- the item's price from a Distill receipt check (sum of its lines); only for bought/alternative
    receipt_price numeric(8,2) CHECK (receipt_price >= 0),
    CONSTRAINT items_receipt_price_only_when_bought
        CHECK (receipt_price IS NULL OR outcome IN ('bought', 'alternative')),
    -- "only this brand" makes no sense without a brand
    CONSTRAINT items_only_this_brand_needs_brand CHECK (rule <> 'only_this_brand' OR brand IS NOT NULL)
);

CREATE TABLE request_stores (
    request_id integer NOT NULL REFERENCES requests (id) ON DELETE CASCADE,
    store_id   integer NOT NULL REFERENCES stores (id),
    PRIMARY KEY (request_id, store_id)
);

CREATE TABLE request_groups (
    request_id integer NOT NULL REFERENCES requests (id) ON DELETE CASCADE,
    group_id   integer NOT NULL REFERENCES user_groups (id) ON DELETE CASCADE,
    PRIMARY KEY (request_id, group_id)
);

-- request_id is unique: two helpers can never accept the same request
CREATE TABLE assignments (
    id                     serial PRIMARY KEY,
    request_id             integer NOT NULL UNIQUE REFERENCES requests (id),
    helper_id              integer NOT NULL REFERENCES users (id),
    accepted_at            timestamptz NOT NULL DEFAULT now(),
    amount                 numeric(8,2) CHECK (amount > 0),
    amount_verified        boolean NOT NULL DEFAULT false,
    -- who verified the amount: the simulated Continente till or a Distill receipt check
    verified_by            text CHECK (verified_by IN ('continente_simulation', 'distill_receipt')),
    delivered_at           timestamptz,
    requester_confirmed_at timestamptz,
    helper_confirmed_at    timestamptz,
    -- why the helper did or did not get points; set when the request closes (US-17)
    points_result          text CHECK (points_result IN
                               ('credited', 'not_verified', 'under_minimum', 'pair_monthly_limit', 'helper_weekly_limit')),
    CONSTRAINT assignments_verified_by_iff_verified CHECK (amount_verified = (verified_by IS NOT NULL))
);

-- Simulated Continente till
CREATE TABLE till_transactions (
    id          serial PRIMARY KEY,
    request_id  integer NOT NULL UNIQUE REFERENCES requests (id),
    store_id    integer NOT NULL REFERENCES stores (id),
    card_number char(13) NOT NULL CHECK (card_number ~ '^[0-9]{13}$'),
    amount      numeric(8,2) NOT NULL CHECK (amount > 0),
    paid_at     timestamptz NOT NULL DEFAULT now(),
    -- the store must be one of the request's stores
    CONSTRAINT till_store_allowed_for_request
        FOREIGN KEY (request_id, store_id) REFERENCES request_stores (request_id, store_id)
);

CREATE TABLE ratings (
    id           serial PRIMARY KEY,
    request_id   integer NOT NULL REFERENCES requests (id),
    from_user_id integer NOT NULL REFERENCES users (id),
    to_user_id   integer NOT NULL REFERENCES users (id),
    stars        smallint NOT NULL CHECK (stars BETWEEN 1 AND 5),
    comment      text,
    created_at   timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT ratings_not_yourself CHECK (from_user_id <> to_user_id),
    CONSTRAINT ratings_once_per_request UNIQUE (request_id, from_user_id)
);

-- Points earned (one row per delivery, request_id unique: one credit per request) and points used (simulated)
CREATE TABLE points_ledger (
    id         serial PRIMARY KEY,
    user_id    integer NOT NULL REFERENCES users (id),
    kind       text NOT NULL DEFAULT 'delivery' CHECK (kind IN ('delivery', 'discount_used')),
    request_id integer UNIQUE REFERENCES requests (id),
    store_id   integer REFERENCES stores (id),
    points     integer NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    -- earned for a delivery: positive, linked to its request; used at Continente: negative, at a store
    CONSTRAINT points_ledger_kind_rules CHECK (
        (kind = 'delivery' AND request_id IS NOT NULL AND store_id IS NULL AND points > 0)
        OR (kind = 'discount_used' AND request_id IS NULL AND store_id IS NOT NULL AND points < 0)
    )
);

-- Assignment 3 (integration with Distill, docs/data-model.md §5) --------------------------

-- One row per OndeVai account connected to Distill; connecting again replaces the row
CREATE TABLE distill_connections (
    id            serial PRIMARY KEY,
    connection_id text NOT NULL UNIQUE,          -- random public id sent to Distill, e.g. con_4e8a9c21
    user_id       integer NOT NULL UNIQUE REFERENCES users (id) ON DELETE CASCADE,
    created_at    timestamptz NOT NULL DEFAULT now()
);

-- One-time codes from the connect page: only the SHA-256 hash is stored; single use; 5 minutes
CREATE TABLE distill_connect_codes (
    id         serial PRIMARY KEY,
    user_id    integer NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    code_hash  char(64) NOT NULL UNIQUE,
    state      text NOT NULL CHECK (char_length(state) BETWEEN 8 AND 256),  -- Distill's state, passed back unchanged
    return_url text NOT NULL,                                             -- Distill's callback page
    expires_at timestamptz NOT NULL,
    used_at    timestamptz,                                               -- set once, by the exchange
    created_at timestamptz NOT NULL DEFAULT now()
);

-- Log of every API call, in both directions. Never the partner key, never bodies.
-- No foreign keys on purpose: calls with an unknown email or request code are logged too.
CREATE TABLE api_calls (
    id           bigserial PRIMARY KEY,
    direction    text NOT NULL CHECK (direction IN ('inbound', 'outbound')),
    key_label    text NOT NULL,                  -- 'distill', 'distill-previous' or 'invalid'
    acting_user  text,                           -- X-Acting-User as sent (lower case)
    method       text NOT NULL,
    path         text NOT NULL,                  -- path and query string
    status       smallint NOT NULL,              -- 0 when an outbound call got no answer
    error_code   text,                           -- the contract's error code when status >= 400
    request_code char(8),
    duration_ms  integer,
    created_at   timestamptz NOT NULL DEFAULT now()
);

-- The receipt lines Distill matched to a request (API 3.2): one current match per request
CREATE TABLE receipt_matches (
    id                serial PRIMARY KEY,
    request_id        integer NOT NULL UNIQUE REFERENCES requests (id),
    receipt_reference text NOT NULL,            -- Distill's id for the receipt
    send_id           text NOT NULL,            -- Distill's id for the send
    source            text NOT NULL CHECK (source IN ('distill_member', 'distill_guest')),
    store_id          integer NOT NULL REFERENCES stores (id),
    store_name_read   text NOT NULL,            -- storeName as Distill read it
    purchased_at      timestamptz NOT NULL,     -- purchaseDate + purchaseTime, read as Europe/Lisbon
    receipt_total     numeric(8,2) NOT NULL CHECK (receipt_total >= 0),  -- for information only
    total             numeric(8,2) NOT NULL CHECK (total > 0),           -- the amount the requester repays
    received_at       timestamptz NOT NULL DEFAULT now(),                -- set again when a retry replaces it
    -- the store must be one of the request's stores
    CONSTRAINT receipt_match_store_allowed
        FOREIGN KEY (request_id, store_id) REFERENCES request_stores (request_id, store_id)
);

-- line_id is unique across ALL requests: one receipt line goes to at most one request
CREATE TABLE receipt_match_lines (
    id               serial PRIMARY KEY,
    receipt_match_id integer NOT NULL REFERENCES receipt_matches (id) ON DELETE CASCADE,
    request_item_id  integer NOT NULL REFERENCES request_items (id),
    line_id          text NOT NULL UNIQUE,
    name             text NOT NULL,
    brand            text,
    quantity         numeric(8,3) NOT NULL CHECK (quantity > 0),
    unit             text NOT NULL CHECK (unit IN ('each', 'kg')),
    unit_price       numeric(8,2) NOT NULL CHECK (unit_price >= 0),
    price            numeric(8,2) NOT NULL CHECK (price >= 0)
);

-- Guest sessions OndeVai asked Distill for (API 4.1, use case 2). One session can cover several requests.
CREATE TABLE guest_sessions (
    id              serial PRIMARY KEY,
    session_id      text NOT NULL UNIQUE,                 -- Distill's sessionId
    helper_id       integer NOT NULL REFERENCES users (id),
    return_url      text NOT NULL,                        -- the task page Distill sends the helper back to
    link_expires_at timestamptz NOT NULL,
    session_minutes smallint NOT NULL CHECK (session_minutes > 0),
    -- the last result on the return page (shown only, never trusted for the request's status)
    last_result     text CHECK (last_result IN ('sent', 'expired', 'cancelled', 'not_accepted')),
    created_at      timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE guest_session_requests (
    guest_session_id integer NOT NULL REFERENCES guest_sessions (id) ON DELETE CASCADE,
    request_id       integer NOT NULL REFERENCES requests (id),
    PRIMARY KEY (guest_session_id, request_id)
);

-- Per request: when Distill was last asked for its lines (API 4.2, at most every 30 seconds) and
-- what it answered, and why the last receipt was refused (from a PUT 3.2 or from a lookup)
CREATE TABLE request_receipt_checks (
    request_id     integer PRIMARY KEY REFERENCES requests (id),
    last_lookup_at timestamptz,
    lookup_status  text CHECK (lookup_status IN ('none', 'in_progress', 'expired', 'sent')),
    refusal_code   text,
    refused_at     timestamptz
);

CREATE INDEX guest_session_requests_request ON guest_session_requests (request_id);
CREATE INDEX receipt_matches_reference ON receipt_matches (receipt_reference);
CREATE INDEX receipt_match_lines_match ON receipt_match_lines (receipt_match_id);
CREATE INDEX requests_status_deadline ON requests (status, deadline);
CREATE INDEX request_stores_store ON request_stores (store_id);
CREATE INDEX group_members_user ON group_members (user_id);
CREATE INDEX points_ledger_user_created ON points_ledger (user_id, created_at);
CREATE INDEX api_calls_request_created ON api_calls (request_code, created_at);
CREATE INDEX api_calls_created ON api_calls (created_at);
