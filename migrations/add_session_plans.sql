-- Session Plan additive upgrade for an existing local installation.
-- Normally ensureSessionPlanSchema(PDO) applies this automatically under a lock.
-- Stop the local PHP server before manual import; change USE for a test database.
-- No historical trades are linked, rescored, deleted, or otherwise rewritten.
USE execution_journal;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS session_plans (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  trade_date DATE NOT NULL,
  target_session VARCHAR(100) NOT NULL,
  news_alert VARCHAR(100) DEFAULT '无重大新闻',
  mental_state VARCHAR(50) NOT NULL,
  watchlist_pairs VARCHAR(100) NOT NULL,
  htf_bias ENUM('Bullish', 'Bearish', 'Range') NOT NULL,
  liquidity_targets TEXT NOT NULL,
  pre_chart_url VARCHAR(500) NULL,
  max_daily_loss_r DECIMAL(5,2) NOT NULL DEFAULT -2.00,
  max_trades_limit TINYINT UNSIGNED NOT NULL DEFAULT 2,
  is_locked TINYINT(1) NOT NULL DEFAULT 0,
  locked_at DATETIME NULL,
  followed_plan ENUM('Full', 'Partial', 'None') NULL,
  post_review_notes TEXT NULL,
  session_score TINYINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_session_plans_trade_date (trade_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @ej_plan_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='session_plan_id') = 0,
  'ALTER TABLE trades ADD COLUMN session_plan_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE ej_plan_upgrade_step FROM @ej_plan_upgrade_sql;
EXECUTE ej_plan_upgrade_step;
DEALLOCATE PREPARE ej_plan_upgrade_step;

SET @ej_plan_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='aligned_with_bias') = 0,
  'ALTER TABLE trades ADD COLUMN aligned_with_bias TINYINT(1) NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE ej_plan_upgrade_step FROM @ej_plan_upgrade_sql;
EXECUTE ej_plan_upgrade_step;
DEALLOCATE PREPARE ej_plan_upgrade_step;

SET @ej_plan_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='plan_penalty_points') = 0,
  'ALTER TABLE trades ADD COLUMN plan_penalty_points INT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE ej_plan_upgrade_step FROM @ej_plan_upgrade_sql;
EXECUTE ej_plan_upgrade_step;
DEALLOCATE PREPARE ej_plan_upgrade_step;

SET @ej_plan_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='plan_violation_tags') = 0,
  'ALTER TABLE trades ADD COLUMN plan_violation_tags VARCHAR(255) NULL', 'SELECT 1');
PREPARE ej_plan_upgrade_step FROM @ej_plan_upgrade_sql;
EXECUTE ej_plan_upgrade_step;
DEALLOCATE PREPARE ej_plan_upgrade_step;

SET @ej_plan_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND INDEX_NAME='idx_trades_session_plan') = 0,
  'ALTER TABLE trades ADD INDEX idx_trades_session_plan (session_plan_id, trade_time)', 'SELECT 1');
PREPARE ej_plan_upgrade_step FROM @ej_plan_upgrade_sql;
EXECUTE ej_plan_upgrade_step;
DEALLOCATE PREPARE ej_plan_upgrade_step;

SET @ej_plan_upgrade_sql = IF(
  (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE AS k
    INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS AS r
      ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME
    WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME='trades' AND k.COLUMN_NAME='session_plan_id'
      AND k.REFERENCED_TABLE_SCHEMA=DATABASE() AND k.REFERENCED_TABLE_NAME='session_plans'
      AND k.REFERENCED_COLUMN_NAME='id' AND r.DELETE_RULE='SET NULL') = 0,
  'ALTER TABLE trades ADD CONSTRAINT fk_trades_session_plan FOREIGN KEY (session_plan_id) REFERENCES session_plans (id) ON DELETE SET NULL', 'SELECT 1');
PREPARE ej_plan_upgrade_step FROM @ej_plan_upgrade_sql;
EXECUTE ej_plan_upgrade_step;
DEALLOCATE PREPARE ej_plan_upgrade_step;
