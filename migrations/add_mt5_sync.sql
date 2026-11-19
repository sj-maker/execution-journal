-- Identity binding only: no currency amounts or MT5 password are stored.
CREATE TABLE IF NOT EXISTS mt5_sync_state (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 account_hash CHAR(64) NOT NULL,
 bound_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_import_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
