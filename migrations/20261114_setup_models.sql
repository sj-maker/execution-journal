-- Setup Library upgrade for an existing installation.
-- The application normally runs the same idempotent upgrade automatically.
-- For manual import, stop the local PHP server first and change USE if needed.
-- This migration never deletes records or changes historical model decisions.
USE execution_journal;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS setup_models (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  description TEXT NOT NULL,
  rules_json LONGTEXT NOT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_setup_models_active (is_active, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @ej_model_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='model_id') = 0,
  'ALTER TABLE trades ADD COLUMN model_id BIGINT UNSIGNED NULL', 'SELECT 1');
PREPARE ej_model_upgrade_step FROM @ej_model_upgrade_sql;
EXECUTE ej_model_upgrade_step;
DEALLOCATE PREPARE ej_model_upgrade_step;

SET @ej_model_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='model_snapshot') = 0,
  'ALTER TABLE trades ADD COLUMN model_snapshot LONGTEXT NULL', 'SELECT 1');
PREPARE ej_model_upgrade_step FROM @ej_model_upgrade_sql;
EXECUTE ej_model_upgrade_step;
DEALLOCATE PREPARE ej_model_upgrade_step;

SET @ej_model_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='self_checks') = 0,
  'ALTER TABLE trades ADD COLUMN self_checks LONGTEXT NULL', 'SELECT 1');
PREPARE ej_model_upgrade_step FROM @ej_model_upgrade_sql;
EXECUTE ej_model_upgrade_step;
DEALLOCATE PREPARE ej_model_upgrade_step;

SET @ej_model_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='evaluation_source') = 0,
  'ALTER TABLE trades ADD COLUMN evaluation_source VARCHAR(16) NOT NULL DEFAULT ''LINK''', 'SELECT 1');
PREPARE ej_model_upgrade_step FROM @ej_model_upgrade_sql;
EXECUTE ej_model_upgrade_step;
DEALLOCATE PREPARE ej_model_upgrade_step;

SET @ej_model_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND INDEX_NAME='idx_trades_model') = 0,
  'ALTER TABLE trades ADD INDEX idx_trades_model (model_id, trade_time)', 'SELECT 1');
PREPARE ej_model_upgrade_step FROM @ej_model_upgrade_sql;
EXECUTE ej_model_upgrade_step;
DEALLOCATE PREPARE ej_model_upgrade_step;
