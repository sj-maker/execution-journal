<?php
declare(strict_types=1);

/** New empty storage only: historical trades and model scores are not rewritten. */
function ensureWeeklyReviewSchema(PDO $pdo): void
{
    static $checked = null;
    $checked ??= new WeakMap();
    if (isset($checked[$pdo])) return;
    if ($pdo->inTransaction()) throw new RuntimeException('每周复盘结构升级必须在交易事务开始前完成。');
    $pdo->prepare("CREATE TABLE IF NOT EXISTS weekly_reviews (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        week_start DATE NOT NULL,
        wins TEXT NOT NULL,
        lessons TEXT NOT NULL,
        next_week_focus TEXT NOT NULL,
        action_plan TEXT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_weekly_reviews_week_start (week_start)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
    $checked[$pdo] = true;
}
