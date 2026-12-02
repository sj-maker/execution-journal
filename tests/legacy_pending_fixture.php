<?php
declare(strict_types=1);

/** Seed old-format records only in these two isolated test databases. No import API. */
function seedLegacyPendingFixture(PDO $pdo, string $ticket, string $direction, string $opened, string $closed, string $r): void
{
    $query=$pdo->prepare('SELECT DATABASE()');$query->execute();
    if (!in_array($query->fetchColumn(), ['execution_journal_post_mental_test','execution_journal_review_features_test'], true)) {
        throw new RuntimeException('Legacy fixtures are limited to the dedicated test databases.');
    }
    $insert=$pdo->prepare("INSERT INTO trades (external_ticket_id,import_source,audit_status,symbol,direction,trade_time,open_time,close_time,entry_price,close_price,r_multiple,tv_url,local_image_path,execution_score,ai_analysis,notes,plan_penalty_points,plan_violation_tags) VALUES (:ticket,'mt5','pending','XAUUSD',:direction,:time,:opened,:closed,2000,2000,:r,'','',NULL,'待补充复盘','',15,'无计划交易(-15分)')");
    $insert->execute(['ticket'=>$ticket,'direction'=>$direction,'time'=>$opened,'opened'=>$opened,'closed'=>$closed,'r'=>$r]);
}
