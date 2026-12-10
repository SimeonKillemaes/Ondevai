-- Integration step 4: requests.updated_at for API 3.3 (GET /api/v1/requests/{code}, field updatedAt).
--
-- Run once on a database that already has data (Neon main), in the Neon SQL editor.
-- Safe to run twice: the column is only added when it is missing, and the UPDATE gives the same result.
-- A fresh database (php bin/db.php reset) gets the column from database/schema.sql instead.

BEGIN;

ALTER TABLE requests ADD COLUMN IF NOT EXISTS updated_at timestamptz NOT NULL DEFAULT now();

-- Existing requests: the latest moment we know of (created, accepted, paid at the till,
-- delivered, confirmed by either person). greatest() skips the NULLs.
UPDATE requests r SET updated_at = greatest(
        r.created_at,
        (SELECT greatest(a.accepted_at, a.delivered_at, a.requester_confirmed_at, a.helper_confirmed_at)
           FROM assignments a WHERE a.request_id = r.id),
        (SELECT t.paid_at FROM till_transactions t WHERE t.request_id = r.id));

COMMIT;
