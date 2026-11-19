<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/statement_import.php';

runJsonEndpoint(function(): array {
    $input=requestTradeInput();
    return parseStatementPreview(db(),$_FILES['statement']??[],$input['risk_per_1r']??100,$input['source']??'auto',$input['timezone']??null);
});
