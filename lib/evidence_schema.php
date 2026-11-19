<?php
declare(strict_types=1);

/** Additive storage for stage evidence and an independent, versioned review. */
function evidenceSchemaStatements(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS trade_evidence (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS trade_evidence_reviews (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
}

function ensureEvidenceSchema(PDO $pdo): void
{
    static $checked = null;
    $checked ??= new WeakMap();
    if (isset($checked[$pdo])) return;
    if ($pdo->inTransaction()) throw new RuntimeException('证据数据库升级必须在交易保存事务开始前完成。');
    $query=$pdo->prepare('SELECT DATABASE()');$query->execute();$database=$query->fetchColumn();
    if (!is_string($database) || $database==='') throw new RuntimeException('请先选择交易日志数据库。');
    $name='execution_evidence_schema_'.substr(hash('sha256',$database),0,24);
    $lock=$pdo->prepare('SELECT GET_LOCK(:name, :timeout)');$lock->execute(['name'=>$name,'timeout'=>15]);
    if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('证据时间线正在初始化，请稍后重试。');
    try {
        foreach (evidenceSchemaStatements() as $sql) $pdo->prepare($sql)->execute();
        $checked[$pdo]=true;
    } finally {
        try {$release=$pdo->prepare('SELECT RELEASE_LOCK(:name)');$release->execute(['name'=>$name]);}
        catch (Throwable) {error_log('Evidence schema lock release deferred to connection close.');}
    }
}
