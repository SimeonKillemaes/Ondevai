-- Integration step 6: guest sessions (API 4.1) and receipt lookups (API 4.2).
--
-- Run once on a database that already has data (Neon main), in the Neon SQL editor, AFTER
-- 2026-12-10_receipt_matches.sql. Safe to run twice (IF NOT EXISTS everywhere).
-- A fresh database (php bin/db.php reset) gets all of this from database/schema.sql instead.

BEGIN;

CREATE TABLE IF NOT EXISTS guest_sessions (
    id              serial PRIMARY KEY,
    session_id      text NOT NULL UNIQUE,
    helper_id       integer NOT NULL REFERENCES users (id),
    return_url      text NOT NULL,
    link_expires_at timestamptz NOT NULL,
    session_minutes smallint NOT NULL CHECK (session_minutes > 0),
    last_result     text CHECK (last_result IN ('sent', 'expired', 'cancelled', 'not_accepted')),
    created_at      timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS guest_session_requests (
    guest_session_id integer NOT NULL REFERENCES guest_sessions (id) ON DELETE CASCADE,
    request_id       integer NOT NULL REFERENCES requests (id),
    PRIMARY KEY (guest_session_id, request_id)
);

CREATE TABLE IF NOT EXISTS request_receipt_checks (
    request_id     integer PRIMARY KEY REFERENCES requests (id),
    last_lookup_at timestamptz,
    lookup_status  text CHECK (lookup_status IN ('none', 'in_progress', 'expired', 'sent')),
    refusal_code   text,
    refused_at     timestamptz
);

CREATE INDEX IF NOT EXISTS guest_session_requests_request ON guest_session_requests (request_id);

COMMIT;
