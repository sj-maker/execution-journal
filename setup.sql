-- 交易执行力与行为防火墙复盘系统
-- MySQL 8.0+ / MariaDB 10.4+；UTF-8；重复运行不会删除或添加交易。
CREATE DATABASE IF NOT EXISTS execution_journal
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE execution_journal;
SET NAMES utf8mb4;

-- 用户自己的 Setup / Session 模型库。初始为空，不预设任何交易策略。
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

-- 每日盘前计划与盘后复盘。模型库和历史交易保持原样，不自动关联旧交易。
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

CREATE TABLE IF NOT EXISTS trades (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  symbol VARCHAR(32) NOT NULL,
  direction ENUM('BUY', 'SELL') NOT NULL,
  trade_time DATETIME NOT NULL,
  time_since_last_loss_mins INT UNSIGNED NULL COMMENT '距本单之前最近亏损单的分钟数；无亏损历史为NULL',
  r_multiple DECIMAL(5,2) NOT NULL,
  net_pnl DECIMAL(10,2) NULL,
  tv_url VARCHAR(255) NOT NULL,
  local_image_path VARCHAR(255) NOT NULL,
  model_id BIGINT UNSIGNED NULL COMMENT '用户选择的模型；旧记录保持NULL',
  model_snapshot LONGTEXT NULL COMMENT '本次评审使用的不可变模型版本快照',
  self_checks LONGTEXT NULL COMMENT '按模型规则ID保存的原始自评JSON',
  evaluation_source VARCHAR(16) NOT NULL DEFAULT 'LINK',
  external_ticket_id VARCHAR(64) NULL,
  import_source ENUM('manual', 'ctrader', 'mt5') NOT NULL DEFAULT 'manual',
  audit_status ENUM('audited', 'pending') NOT NULL DEFAULT 'audited',
  open_time DATETIME NULL,
  close_time DATETIME NULL,
  exit_reason VARCHAR(32) NULL,
  planned_r DECIMAL(5,2) NULL,
  mfe_r DECIMAL(5,2) NULL,
  mae_r DECIMAL(5,2) NULL,
  entry_price DECIMAL(16,6) NULL,
  close_price DECIMAL(16,6) NULL,
  session_plan_id INT UNSIGNED NULL,
  aligned_with_bias TINYINT(1) NOT NULL DEFAULT 1,
  plan_penalty_points INT NOT NULL DEFAULT 0,
  plan_violation_tags VARCHAR(255) NULL,
  liquidity_raided TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ifvg_formed TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ifvg_limit_entry TINYINT UNSIGNED NOT NULL DEFAULT 0,
  mss_be_followed TINYINT UNSIGNED NOT NULL DEFAULT 0,
  emotion_tag ENUM('CALM', 'FOMO_CHASE', 'REVENGE', 'EARLY_BE_PANIC', 'BOREDOM') NOT NULL DEFAULT 'CALM',
  self_emotion_tag ENUM('CALM', 'FOMO_CHASE', 'REVENGE', 'EARLY_BE_PANIC', 'BOREDOM') NOT NULL DEFAULT 'CALM' COMMENT '保留原始自报情绪；自动标签不得污染历史回算',
  post_trade_emotion VARCHAR(32) NULL COMMENT '交易后自报感受；未记录为NULL，不影响执行评分',
  post_trade_notes TEXT NULL COMMENT '交易后的个人感受笔记',
  execution_score INT NULL DEFAULT 0,
  ai_analysis TEXT NOT NULL,
  ai_checks TEXT NULL COMMENT '四项AI结论JSON；PASS/FAIL/UNKNOWN',
  ai_status VARCHAR(16) NOT NULL DEFAULT 'LOCAL',
  notes TEXT NOT NULL,
  seed_key VARCHAR(40) NULL COMMENT '历史测试夹具兼容标记；正常交易保持NULL',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_trades_seed_key (seed_key),
  UNIQUE KEY uq_trades_external_ticket_id (external_ticket_id),
  KEY idx_trades_audit_status (audit_status, trade_time, id),
  KEY idx_trades_time (trade_time, id),
  KEY idx_trades_loss (r_multiple, trade_time),
  KEY idx_trades_model (model_id, trade_time),
  KEY idx_trades_session_plan (session_plan_id, trade_time),
  CONSTRAINT fk_trades_session_plan FOREIGN KEY (session_plan_id) REFERENCES session_plans (id) ON DELETE SET NULL,
  CONSTRAINT chk_trades_score CHECK (execution_score BETWEEN 0 AND 100),
  CONSTRAINT chk_trades_flags CHECK (
    liquidity_raided IN (0,1) AND ifvg_formed IN (0,1)
    AND ifvg_limit_entry IN (0,1) AND mss_be_followed IN (0,1)
  )
) ENGINE=InnoDB;

-- 初始化仅创建表结构。交易、模型库和每日计划均为空，不自动插入演示数据。
-- 隔离测试如需历史样本，应显式加载 tests/fixtures/demo_trades.sql。


-- 多阶段交易证据与每周复盘；初始均为空。
-- Additive migration; existing scores, screenshots and trades remain intact.
-- The app normally applies this automatically through ensureEvidenceSchema(PDO).
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS trade_evidence (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  trade_id BIGINT UNSIGNED NOT NULL,
  stage ENUM('PLAN','ENTRY','MANAGEMENT','EXIT') NOT NULL,
  occurred_at DATETIME NOT NULL,
  source_type ENUM('LINK','UPLOAD') NOT NULL,
  tv_url VARCHAR(500) NULL,
  local_image_path VARCHAR(255) NOT NULL,
  notes TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_evidence_trade_time (trade_id, occurred_at, id),
  CONSTRAINT fk_evidence_trade FOREIGN KEY (trade_id) REFERENCES trades (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trade_evidence_reviews (
  trade_id BIGINT UNSIGNED NOT NULL,
  evidence_hash CHAR(64) NOT NULL,
  analysis TEXT NOT NULL,
  status ENUM('LOCAL','VERIFIED') NOT NULL DEFAULT 'LOCAL',
  checks_json TEXT NOT NULL,
  image_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  language VARCHAR(8) NOT NULL DEFAULT 'zh-CN',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (trade_id),
  CONSTRAINT fk_evidence_review_trade FOREIGN KEY (trade_id) REFERENCES trades (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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


-- Identity binding only: no currency amounts or MT5 password are stored.
CREATE TABLE IF NOT EXISTS mt5_sync_state (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 account_hash CHAR(64) NOT NULL,
 bound_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_import_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
