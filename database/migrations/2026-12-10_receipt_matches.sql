-- Integration step 5: receipt matches from Distill (API 3.2, PUT /api/v1/requests/{code}/receipt-match).
--
-- Run once on a database that already has data (Neon main), in the Neon SQL editor, AFTER
-- 2026-12-10_requests_updated_at.sql. Safe to run twice (IF NOT EXISTS everywhere).
-- A fresh database (php bin/db.php reset) gets all of this from database/schema.sql instead.

BEGIN;

-- Who verified a paid amount: the simulated Continente till or a Distill receipt check.
-- Existing verified amounts all came from the simulated till.
ALTER TABLE assignments ADD COLUMN IF NOT EXISTS verified_by text
    CHECK (verified_by IN ('continente_simulation', 'distill_receipt'));
UPDATE assignments SET verified_by = 'continente_simulation' WHERE amount_verified AND verified_by IS NULL;
ALTER TABLE assignments DROP CONSTRAINT IF EXISTS assignments_verified_by_iff_verified;
ALTER TABLE assignments ADD CONSTRAINT assignments_verified_by_iff_verified
    CHECK (amount_verified = (verified_by IS NOT NULL));

-- Each item's price from the receipt (sum of its lines); only for bought or alternative items
ALTER TABLE request_items ADD COLUMN IF NOT EXISTS receipt_price numeric(8,2) CHECK (receipt_price >= 0);
ALTER TABLE request_items DROP CONSTRAINT IF EXISTS items_receipt_price_only_when_bought;
ALTER TABLE request_items ADD CONSTRAINT items_receipt_price_only_when_bought
    CHECK (receipt_price IS NULL OR outcome IN ('bought', 'alternative'));

CREATE TABLE IF NOT EXISTS receipt_matches (
    id                serial PRIMARY KEY,
    request_id        integer NOT NULL UNIQUE REFERENCES requests (id),
    receipt_reference text NOT NULL,
    send_id           text NOT NULL,
    source            text NOT NULL CHECK (source IN ('distill_member', 'distill_guest')),
    store_id          integer NOT NULL REFERENCES stores (id),
    store_name_read   text NOT NULL,
    purchased_at      timestamptz NOT NULL,
    receipt_total     numeric(8,2) NOT NULL CHECK (receipt_total >= 0),
    total             numeric(8,2) NOT NULL CHECK (total > 0),
    received_at       timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT receipt_match_store_allowed
        FOREIGN KEY (request_id, store_id) REFERENCES request_stores (request_id, store_id)
);

-- line_id is unique across ALL requests: one receipt line goes to at most one request
CREATE TABLE IF NOT EXISTS receipt_match_lines (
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

CREATE INDEX IF NOT EXISTS receipt_matches_reference ON receipt_matches (receipt_reference);
CREATE INDEX IF NOT EXISTS receipt_match_lines_match ON receipt_match_lines (receipt_match_id);

COMMIT;
