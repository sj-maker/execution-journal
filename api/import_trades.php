<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/statement_import.php';

runJsonEndpoint(function(): array {
    $input=requestJson(2*1024*1024);
    return importStatementTrades(db(),$input);
});
