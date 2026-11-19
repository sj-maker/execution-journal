<?php
declare(strict_types=1);

/** Add Session Plan storage without linking or re-scoring historical trades. */
function ensureSessionPlanSchema(PDO $pdo): void
{
    static $checked = null;
    $checked ??= new WeakMap();
    if (isset($checked[$pdo])) return;
    if ($pdo->inTransaction()) {
        throw new RuntimeException('Session Plan 数据库升级必须在交易保存事务开始前完成。');
    }
    $currentDatabase = $pdo->prepare('SELECT DATABASE()');
    $currentDatabase->execute();
    $database = $currentDatabase->fetchColumn();
    if (!is_string($database) || $database === '') {
        throw new RuntimeException('请先选择 execution_journal 数据库。');
    }
    $lockName = 'execution_plan_schema_' . substr(hash('sha256', $database), 0, 24);
    $lock = $pdo->prepare('SELECT GET_LOCK(:lock_name, :timeout)');
    $lock->execute(['lock_name' => $lockName, 'timeout' => 15]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Session Plan 正在初始化，请稍后重试。');
    }
    try {
        $pdo->prepare("CREATE TABLE IF NOT EXISTS session_plans (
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
            PRIMARY KEY (id), UNIQUE KEY uq_session_plans_trade_date (trade_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
        $table = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = :schema_name AND TABLE_NAME = :table_name');
        $table->execute(['schema_name' => $database, 'table_name' => 'trades']);
        if ((int) $table->fetchColumn() !== 1) {
            throw new RuntimeException('请先导入 setup.sql，创建交易表后再使用 Session Plan。');
        }
        // Identifiers and ALTER definitions are trusted application constants.
        $columns = [
            'session_plan_id' => 'ALTER TABLE trades ADD COLUMN session_plan_id INT UNSIGNED NULL',
            'aligned_with_bias' => 'ALTER TABLE trades ADD COLUMN aligned_with_bias TINYINT(1) NOT NULL DEFAULT 1',
            'plan_penalty_points' => 'ALTER TABLE trades ADD COLUMN plan_penalty_points INT NOT NULL DEFAULT 0',
            'plan_violation_tags' => 'ALTER TABLE trades ADD COLUMN plan_violation_tags VARCHAR(255) NULL',
        ];
        $hasColumn = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :schema_name AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name');
        foreach ($columns as $column => $sql) {
            $hasColumn->execute(['schema_name' => $database, 'table_name' => 'trades', 'column_name' => $column]);
            if ((int) $hasColumn->fetchColumn() === 0) $pdo->prepare($sql)->execute();
        }
        $hasIndex = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = :schema_name AND TABLE_NAME = :table_name AND INDEX_NAME = :index_name');
        $hasIndex->execute(['schema_name' => $database, 'table_name' => 'trades', 'index_name' => 'idx_trades_session_plan']);
        if ((int) $hasIndex->fetchColumn() === 0) {
            $pdo->prepare('ALTER TABLE trades ADD INDEX idx_trades_session_plan (session_plan_id, trade_time)')->execute();
        }
        $hasForeignKey = $pdo->prepare('SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE AS k INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS AS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME WHERE k.TABLE_SCHEMA = :schema_name AND k.TABLE_NAME = :table_name AND k.COLUMN_NAME = :column_name AND k.REFERENCED_TABLE_SCHEMA = :referenced_schema AND k.REFERENCED_TABLE_NAME = :referenced_table AND k.REFERENCED_COLUMN_NAME = :referenced_column AND r.DELETE_RULE = :delete_rule');
        $hasForeignKey->execute([
            'schema_name' => $database, 'table_name' => 'trades', 'column_name' => 'session_plan_id',
            'referenced_schema' => $database, 'referenced_table' => 'session_plans',
            'referenced_column' => 'id', 'delete_rule' => 'SET NULL',
        ]);
        if ((int) $hasForeignKey->fetchColumn() === 0) {
            $pdo->prepare('ALTER TABLE trades ADD CONSTRAINT fk_trades_session_plan FOREIGN KEY (session_plan_id) REFERENCES session_plans (id) ON DELETE SET NULL')->execute();
        }
        $checked[$pdo] = true;
    } finally {
        try {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $release->execute(['lock_name' => $lockName]);
        } catch (Throwable) {
            // MySQL releases named locks when the connection closes.
            error_log('Session Plan schema lock release deferred to connection close.');
        }
    }
}
