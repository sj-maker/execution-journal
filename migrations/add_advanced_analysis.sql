-- Run once on an existing journal. Fresh setup.sql already includes these columns.
-- Runtime startup also performs an idempotent additive migration.
ALTER TABLE trades
 ADD COLUMN exit_reason VARCHAR(32) NULL DEFAULT NULL,
 ADD COLUMN planned_r DECIMAL(5,2) NULL DEFAULT NULL,
 ADD COLUMN mfe_r DECIMAL(5,2) NULL DEFAULT NULL,
 ADD COLUMN mae_r DECIMAL(5,2) NULL DEFAULT NULL;
-- Historical process data stays NULL. No currency amounts or demo records are inserted.
