<?php
declare(strict_types=1);

/** Add importer metadata without changing historical trades or their audit results. */
function ensureTradeImportSchema(PDO $pdo): void
{
    static $checked = null;
    $checked ??= new WeakMap();
    if (isset($checked[$pdo])) return;
    if ($pdo->inTransaction()) throw new RuntimeException('账单导入结构升级必须在交易事务开始前完成。');
    $databaseQuery = $pdo->prepare('SELECT DATABASE()');
    $databaseQuery->execute();
    $database = $databaseQuery->fetchColumn();
    if (!is_string($database) || $database === '') throw new RuntimeException('请先选择交易日志数据库。');
    $lockName = 'execution_import_schema_' . substr(hash('sha256', $database), 0, 24);
    $lock = $pdo->prepare('SELECT GET_LOCK(:lock_name, :timeout)');
    $lock->execute(['lock_name'=>$lockName, 'timeout'=>15]);
    if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('账单导入器正在初始化，请稍后重试。');
    try {
        $table = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=:database_name AND TABLE_NAME=:table_name');
        $table->execute(['database_name'=>$database, 'table_name'=>'trades']);
        if ((int)$table->fetchColumn() !== 1) throw new RuntimeException('请先导入 setup.sql 创建交易表。');
        $columns = [
            'external_ticket_id' => 'ALTER TABLE trades ADD COLUMN external_ticket_id VARCHAR(64) NULL',
            'import_source' => "ALTER TABLE trades ADD COLUMN import_source ENUM('manual','ctrader','mt5') NOT NULL DEFAULT 'manual'",
            'audit_status' => "ALTER TABLE trades ADD COLUMN audit_status ENUM('audited','pending') NOT NULL DEFAULT 'audited'",
            'open_time' => 'ALTER TABLE trades ADD COLUMN open_time DATETIME NULL',
            'close_time' => 'ALTER TABLE trades ADD COLUMN close_time DATETIME NULL',
            'entry_price' => 'ALTER TABLE trades ADD COLUMN entry_price DECIMAL(16,6) NULL',
            'close_price' => 'ALTER TABLE trades ADD COLUMN close_price DECIMAL(16,6) NULL',
        ];
        $columnQuery = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=:database_name AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name');
        foreach ($columns as $name=>$sql) {
            $columnQuery->execute(['database_name'=>$database,'table_name'=>'trades','column_name'=>$name]);
            if ((int)$columnQuery->fetchColumn() === 0) $pdo->prepare($sql)->execute();
        }
        $nullable = $pdo->prepare('SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=:database_name AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name');
        $nullable->execute(['database_name'=>$database,'table_name'=>'trades','column_name'=>'execution_score']);
        if ($nullable->fetchColumn() !== 'YES') $pdo->prepare('ALTER TABLE trades MODIFY COLUMN execution_score INT NULL DEFAULT 0')->execute();
        $indexQuery = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=:database_name AND TABLE_NAME=:table_name AND INDEX_NAME=:index_name');
        foreach ([
            'uq_trades_external_ticket_id'=>'ALTER TABLE trades ADD UNIQUE INDEX uq_trades_external_ticket_id (external_ticket_id)',
            'idx_trades_audit_status'=> 'ALTER TABLE trades ADD INDEX idx_trades_audit_status (audit_status, trade_time, id)',
        ] as $name=>$sql) {
            $indexQuery->execute(['database_name'=>$database,'table_name'=>'trades','index_name'=>$name]);
            if ((int)$indexQuery->fetchColumn() === 0) $pdo->prepare($sql)->execute();
        }
        $checked[$pdo]=true;
    } finally {
        try {
            $release=$pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $release->execute(['lock_name'=>$lockName]);
        } catch (Throwable) {
            error_log('Statement importer schema lock deferred to connection close.');
        }
    }
}
