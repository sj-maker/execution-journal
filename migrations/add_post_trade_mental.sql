-- Run in the selected trading-journal database. Additive and safe to repeat.
-- No historical mental state is inferred; existing R values and scores stay intact.
SET NAMES utf8mb4;

SET @ej_post_mental_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='post_trade_emotion') = 0,
  'ALTER TABLE trades ADD COLUMN post_trade_emotion VARCHAR(32) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ej_post_mental_step FROM @ej_post_mental_sql;
EXECUTE ej_post_mental_step;
DEALLOCATE PREPARE ej_post_mental_step;

SET @ej_post_mental_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='trades' AND COLUMN_NAME='post_trade_notes') = 0,
  'ALTER TABLE trades ADD COLUMN post_trade_notes TEXT NULL DEFAULT NULL', 'SELECT 1');
PREPARE ej_post_mental_step FROM @ej_post_mental_sql;
EXECUTE ej_post_mental_step;
DEALLOCATE PREPARE ej_post_mental_step;
