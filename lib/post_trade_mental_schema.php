<?php
declare(strict_types=1);

/** Optional self-reported feelings stay separate from execution and entry emotion. */
function postTradeMentalSchemaColumns(): array
{
    return [
        'post_trade_emotion'=>'ALTER TABLE trades ADD COLUMN post_trade_emotion VARCHAR(32) NULL DEFAULT NULL',
        'post_trade_notes'=>'ALTER TABLE trades ADD COLUMN post_trade_notes TEXT NULL DEFAULT NULL',
    ];
}

function ensurePostTradeMentalSchema(PDO $pdo): void
{
    static $checked = null;
    $checked ??= new WeakMap();
    if (isset($checked[$pdo])) return;
    if ($pdo->inTransaction()) throw new RuntimeException('交易后心理状态结构升级必须在交易事务开始前完成。');
    $databaseQuery=$pdo->prepare('SELECT DATABASE()');$databaseQuery->execute();$database=$databaseQuery->fetchColumn();
    if (!is_string($database)||$database==='') throw new RuntimeException('请先选择交易日志数据库。');
    $lockName='execution_post_mental_schema_'.substr(hash('sha256',$database),0,24);
    $lock=$pdo->prepare('SELECT GET_LOCK(:lock_name,:timeout)');$lock->execute(['lock_name'=>$lockName,'timeout'=>15]);
    if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('交易后心理状态正在初始化，请稍后重试。');
    try {
        $table=$pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=:database_name AND TABLE_NAME=:table_name');
        $table->execute(['database_name'=>$database,'table_name'=>'trades']);
        if ((int)$table->fetchColumn()!==1) throw new RuntimeException('请先导入 setup.sql 创建交易表。');
        $column=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=:database_name AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name');
        foreach (postTradeMentalSchemaColumns() as $name=>$sql) {
            $column->execute(['database_name'=>$database,'table_name'=>'trades','column_name'=>$name]);
            if ((int)$column->fetchColumn()===0) $pdo->prepare($sql)->execute();
        }
        $checked[$pdo]=true;
    } finally {
        try {$release=$pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');$release->execute(['lock_name'=>$lockName]);}
        catch (Throwable) {error_log('Post-trade mental schema lock deferred to connection close.');}
    }
}
