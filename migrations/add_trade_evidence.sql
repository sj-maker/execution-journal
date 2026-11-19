-- Additive migration; existing scores, screenshots and trades remain intact.
-- The app normally applies this automatically through ensureEvidenceSchema(PDO).
USE execution_journal;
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
