-- Contract draft 0.5: OndeVai no longer checks the store on the receipt; it keeps the store name
-- as printed (storeNameAsPrinted, may be null) and shows it to the requester.
--
-- Run once on a database that already has data (Neon main), in the Neon SQL editor, AFTER
-- 2026-12-10_guest_sessions.sql. Safe to run twice.
-- A fresh database (php bin/db.php reset) gets all of this from database/schema.sql instead.

BEGIN;

ALTER TABLE receipt_matches DROP CONSTRAINT IF EXISTS receipt_match_store_allowed;
ALTER TABLE receipt_matches DROP COLUMN IF EXISTS store_id;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_name = 'receipt_matches' AND column_name = 'store_name_read') THEN
        ALTER TABLE receipt_matches RENAME COLUMN store_name_read TO store_name_printed;
    END IF;
END $$;

ALTER TABLE receipt_matches ALTER COLUMN store_name_printed DROP NOT NULL;

COMMIT;
