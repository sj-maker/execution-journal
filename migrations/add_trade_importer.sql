-- Historical trade metadata compatibility only; broker import has been removed.
-- Stop the local server before applying this additive schema migration.
-- The application normally applies this automatically with ensureTradeImportSchema(PDO).
-- Historical records remain audited/manual, keep their scores, and receive no tickets.
-- No statement monetary amount is added, copied, archived, or written by this migration.
USE execution_journal;
SET NAMES utf8mb4;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='external_ticket_id') = 0,
  'ALTER TABLE trades ADD COLUMN external_ticket_id VARCHAR(64) NULL', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='import_source') = 0,
  'ALTER TABLE trades ADD COLUMN import_source ENUM(''manual'',''ctrader'',''mt5'') NOT NULL DEFAULT ''manual''', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='audit_status') = 0,
  'ALTER TABLE trades ADD COLUMN audit_status ENUM(''audited'',''pending'') NOT NULL DEFAULT ''audited''', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='open_time') = 0,
  'ALTER TABLE trades ADD COLUMN open_time DATETIME NULL', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='close_time') = 0,
  'ALTER TABLE trades ADD COLUMN close_time DATETIME NULL', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='entry_price') = 0,
  'ALTER TABLE trades ADD COLUMN entry_price DECIMAL(16,6) NULL', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='close_price') = 0,
  'ALTER TABLE trades ADD COLUMN close_price DECIMAL(16,6) NULL', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='execution_score') = 'NO',
  'ALTER TABLE trades MODIFY COLUMN execution_score INT NULL DEFAULT 0', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND INDEX_NAME='uq_trades_external_ticket_id') = 0,
  'ALTER TABLE trades ADD UNIQUE INDEX uq_trades_external_ticket_id (external_ticket_id)', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;

SET @ej_import_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND INDEX_NAME='idx_trades_audit_status') = 0,
  'ALTER TABLE trades ADD INDEX idx_trades_audit_status (audit_status, trade_time, id)', 'SELECT 1');
PREPARE ej_import_upgrade_step FROM @ej_import_upgrade_sql;
EXECUTE ej_import_upgrade_step;
DEALLOCATE PREPARE ej_import_upgrade_step;
