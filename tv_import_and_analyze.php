<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/journal.php';

runJsonEndpoint(function (): array {
    $input = requestTradeInput();
    $trade = createTrade(db(), $input, $_FILES['screenshot'] ?? null);
    return ['ok' => true, 'message' => '截图已归档，交易评分已完成。', 'trade' => $trade, 'mode' => modeState()];
});
