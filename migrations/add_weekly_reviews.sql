-- 每周复盘：周一到周日，使用应用本地时区。仅保存个人复盘文字，不保存金额。
-- 在已经选择的交易日志数据库中执行；重复执行不会覆盖记录。
CREATE TABLE IF NOT EXISTS weekly_reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  week_start DATE NOT NULL,
  wins TEXT NOT NULL,
  lessons TEXT NOT NULL,
  next_week_focus TEXT NOT NULL,
  action_plan TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_weekly_reviews_week_start (week_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
