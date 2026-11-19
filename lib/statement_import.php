<?php
declare(strict_types=1);

require_once __DIR__ . '/journal.php';
require_once __DIR__ . '/statement_parser.php';
require_once __DIR__ . '/trade_import_schema.php';

const STATEMENT_IMPORT_FIELDS = ['external_ticket_id','import_source','symbol','direction','open_time','close_time','entry_price','close_price','r_multiple'];

function statementRiskPerR(mixed $value): float
{
    if ((!is_string($value) && !is_int($value) && !is_float($value))
        || !preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,6})?$/D', trim((string)$value))
        || !is_finite((float)$value) || (float)$value <= 0 || (float)$value > 1000000000) {
        throw new InvalidArgumentException('1R 基准必须为大于 0 的有效数字。');
    }
    return (float)$value;
}

function statementImportTicket(mixed $value): string
{
    if (!is_string($value) || !preg_match('~^[A-Za-z0-9][A-Za-z0-9._:#/-]{0,63}$~D', $value)) {
        throw new InvalidArgumentException('订单号格式无效，长度最多为 64 个字符。');
    }
    return $value;
}

function statementImportTime(mixed $value, string $label): string
{
    if (!is_string($value) || strlen($value) !== 19) throw new InvalidArgumentException($label . '格式无效。');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value);
    if (!$date || $date->format('Y-m-d H:i:s') !== $value || (int)$date->format('Y')<1000
        || $date>new DateTimeImmutable('+1 minute')) throw new InvalidArgumentException($label . '无效或晚于当前时间，请检查账单时区。');
    return $value;
}

function statementImportPrice(mixed $value): ?string
{
    if ($value === null || $value === '') return null;
    if (is_float($value) && is_finite($value)) $value=number_format($value,6,'.','');
    if ((!is_string($value) && !is_int($value) && !is_float($value))
        || !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,6})?$/D',(string)$value)
        || (float)$value <= 0) throw new InvalidArgumentException('成交价格需要为最多 10 位整数、6 位小数的正数。');
    [$whole,$fraction]=array_pad(explode('.',(string)$value,2),2,'');
    return (ltrim($whole,'0') ?: '0') . '.' . str_pad($fraction,6,'0');
}

function validateStatementImportRow(array $row): array
{
    if (array_is_list($row) || array_diff(array_keys($row),STATEMENT_IMPORT_FIELDS)) {
        throw new InvalidArgumentException('确认导入只接受订单标识、成交信息与净 R；不能包含货币金额或额外字段。');
    }
    $ticket=statementImportTicket($row['external_ticket_id']??null);
    $source=$row['import_source']??null;
    if (!in_array($source,['ctrader','mt5'],true)) throw new InvalidArgumentException('导入来源必须为 cTrader 或 MT5。');
    if (!is_string($row['symbol']??null)) throw new InvalidArgumentException('交易品种格式无效。');
    $symbol=normalizeStatementSymbol($row['symbol']);
    if (!preg_match('~^[A-Z0-9][A-Z0-9._/ -]{0,31}$~D',$symbol)) throw new InvalidArgumentException('交易品种格式无效。');
    $direction=$row['direction']??null;
    if (!is_string($direction) || !in_array(strtoupper($direction),['BUY','SELL'],true)) throw new InvalidArgumentException('交易方向必须为 BUY 或 SELL。');
    $open=statementImportTime($row['open_time']??null,'开仓时间');
    $close=statementImportTime($row['close_time']??null,'平仓时间');
    if ($close<$open) throw new InvalidArgumentException('平仓时间不能早于开仓时间，请检查账单时区。');
    return ['external_ticket_id'=>$ticket,'import_source'=>$source,'symbol'=>$symbol,'direction'=>strtoupper($direction),
        'open_time'=>$open,'close_time'=>$close,'entry_price'=>statementImportPrice($row['entry_price']??null),
        'close_price'=>statementImportPrice($row['close_price']??null),'r_multiple'=>inputDecimal($row,'r_multiple',3)];
}

/** Reads and releases PHP's temporary upload. Never archives the statement. */
function uploadedStatementBytes(array $file): array
{
    $error=$file['error']??UPLOAD_ERR_NO_FILE;
    if (!is_int($error)) throw new InvalidArgumentException('请一次上传一个账单文件。');
    if ($error !== UPLOAD_ERR_OK) {
        if (in_array($error,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)) throw new InvalidArgumentException('账单超过上传限制，文件最大为 8 MB。');
        throw new InvalidArgumentException($error===UPLOAD_ERR_NO_FILE?'请选择 CSV、HTML 或 HTM 账单。':'账单上传未完成，请重新选择文件。');
    }
    $path=$file['tmp_name']??null;
    if (!is_string($path) || !is_uploaded_file($path)) throw new InvalidArgumentException('账单来源无效，请使用上传控件。');
    try {
        $name=$file['name']??'';
        if (!is_string($name) || !in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),['csv','html','htm'],true)) throw new InvalidArgumentException('账单仅支持 .csv、.html 或 .htm 文件。');
        $size=@filesize($path);
        if (!is_int($size) || $size<1 || $size>8*1024*1024) throw new InvalidArgumentException('账单必须大于 0 字节且不超过 8 MB。');
        $bytes=@file_get_contents($path,false,null,0,8*1024*1024+1);
        if (!is_string($bytes) || strlen($bytes)!==$size) throw new RuntimeException('账单未完整读取，请重新上传。');
        return ['bytes'=>$bytes,'filename'=>basename(str_replace('\\','/',$name))];
    } finally {
        // The original report may contain money; it must not remain in uploads,
        // sessions, logs, caches or application-owned files after this request.
        @unlink($path);
    }
}

function parseStatementPreview(PDO $pdo, array $file, mixed $risk=100, mixed $source='auto', mixed $timezone=null): array
{
    $risk=statementRiskPerR($risk);
    if (!is_string($source) || !in_array($source,['auto','ctrader','mt5'],true)) throw new InvalidArgumentException('请选择有效的账单平台。');
    if ($timezone!==null && $timezone!=='') {
        if (!is_string($timezone) || strlen($timezone)>100) throw new InvalidArgumentException('账单时区格式无效。');
        try {new DateTimeZone($timezone);} catch (Throwable) {throw new InvalidArgumentException('请选择有效的账单时区。');}
    } else $timezone=null;
    $upload=uploadedStatementBytes($file);
    try {$parsed=parseStatement($upload['bytes'],$upload['filename'],$risk,$source,$timezone);}
    finally {unset($upload);}
    ensureTradeImportSchema($pdo);
    $exists=$pdo->prepare('SELECT id FROM trades WHERE external_ticket_id=:ticket LIMIT 1');
    $seen=[];$plans=[];$warnings=$parsed['warnings']??[];$largeR=false;
    foreach ($parsed['rows'] as &$row) {
        $ticket=statementImportTicket($row['external_ticket_id']??null);
        $key=strtolower($ticket);
        $exists->execute(['ticket'=>$ticket]);
        $row['is_duplicate']=isset($seen[$key]) || $exists->fetchColumn()!==false;
        $seen[$key]=true;
        $date=substr((string)$row['open_time'],0,10);
        if (!array_key_exists($date,$plans)) {
            $plan=findSessionPlan($pdo,sessionPlanDate($date));
            $plans[$date]=($plan && $plan['is_locked']) ? ['id'=>$plan['id'],'htf_bias'=>$plan['htf_bias'],'is_locked'=>1] : null;
        }
        $row['plan']=$plans[$date];
        $opposite=$row['plan'] && (($row['plan']['htf_bias']==='Bullish' && $row['direction']==='SELL') || ($row['plan']['htf_bias']==='Bearish' && $row['direction']==='BUY'));
        $row['plan_status']=$row['plan'] ? ($opposite?'已匹配当日计划 · 逆 Bias (-10分)':'已匹配当日计划') : '无锁定计划 (-15分)';
        $row['aligned_with_bias']=$opposite?0:1;
        if (!is_finite((float)$row['r_multiple']) || abs((float)$row['r_multiple'])>999.99) $largeR=true;
    }
    unset($row);
    if ($largeR) $warnings[]='部分订单的净 R 超过可保存范围，请调整 1R 基准或修正净 R 后再确认。';
    return ['ok'=>true,'source'=>$parsed['source'],'rows'=>$parsed['rows'],'warnings'=>array_values(array_unique($warnings)),
        'encoding'=>$parsed['encoding']??'UTF-8','delimiter'=>$parsed['delimiter']??null,'row_count'=>count($parsed['rows'])];
}

/** Only a metadata whitelist reaches SQL. Statement amounts are never accepted here. */
function importStatementTrades(PDO $pdo,array $input,bool $preserveExisting = false,?callable $excludedTicketsProvider = null): array
{
    if (array_is_list($input) || array_diff(array_keys($input),['trades'])) throw new InvalidArgumentException('导入请求只能包含选中订单的净 R 与成交信息。');
    $rows=$input['trades']??null;
    if (!is_array($rows) || !array_is_list($rows) || count($rows)<1 || count($rows)>2000) throw new InvalidArgumentException('请选择 1–2000 笔订单。');
    $validated=[];
    foreach ($rows as $index=>$row) {
        if (!is_array($row)) throw new InvalidArgumentException('第 ' . ($index+1) . ' 笔订单格式无效。');
        try {$validated[]=validateStatementImportRow($row);} catch (InvalidArgumentException $error) {throw new InvalidArgumentException('第 ' . ($index+1) . ' 笔：' . $error->getMessage());}
    }
    usort($validated,static fn(array $a,array $b):int=>strcmp($a['open_time'],$b['open_time']) ?: strcmp($a['external_ticket_id'],$b['external_ticket_id']));
    ensureTradeImportSchema($pdo);
    return withJournalWrite($pdo,function()use($pdo,$validated,$preserveExisting,$excludedTicketsProvider):array {
        $excluded=$excludedTicketsProvider?$excludedTicketsProvider():[];
        if(!is_array($excluded))throw new RuntimeException('同步忽略列表格式无效。');
        $find=$pdo->prepare('SELECT id,symbol,direction,trade_time,close_time,import_source FROM trades WHERE external_ticket_id=:ticket LIMIT 1 FOR UPDATE');
        $insert=$pdo->prepare("INSERT INTO trades (external_ticket_id,import_source,audit_status,symbol,direction,trade_time,open_time,close_time,entry_price,close_price,r_multiple,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,ai_checks,ai_status,notes,evaluation_source,session_plan_id,aligned_with_bias,plan_penalty_points,plan_violation_tags) VALUES (:external_ticket_id,:import_source,:audit_status,:symbol,:direction,:trade_time,:open_time,:close_time,:entry_price,:close_price,:r_multiple,:tv_url,:local_image_path,:liquidity_raided,:ifvg_formed,:ifvg_limit_entry,:mss_be_followed,:emotion_tag,:self_emotion_tag,:execution_score,:ai_analysis,:ai_checks,:ai_status,:notes,:evaluation_source,:session_plan_id,:aligned_with_bias,:plan_penalty_points,:plan_violation_tags)");
        $ids=[];$duplicates=0;
        foreach ($validated as $row) {
            if(isset($excluded[$row['external_ticket_id']])){$duplicates++;continue;}
            $find->execute(['ticket'=>$row['external_ticket_id']]);
            $existing=$find->fetch();
            if ($existing!==false) {
                // A confirmed MT5 preview must remain valid even if another import
                // inserted the same ticket before this transaction acquired its lock.
                if($preserveExisting&&($existing['symbol']!==$row['symbol']||$existing['direction']!==$row['direction']||$existing['trade_time']!==$row['open_time']||$existing['close_time']!==$row['close_time']||$existing['import_source']!==$row['import_source']))throw new InvalidArgumentException('订单号与已有成交资料冲突，本次同步未写入，请重新预览。');
                $duplicates++;continue;
            }
            $trade=$row+['trade_time'=>$row['open_time'],'audit_status'=>'pending','tv_url'=>'','local_image_path'=>'',
                'liquidity_raided'=>0,'ifvg_formed'=>0,'ifvg_limit_entry'=>0,'mss_be_followed'=>0,
                'emotion_tag'=>'CALM','self_emotion_tag'=>'CALM','execution_score'=>null,
                'ai_analysis'=>'待补充截图与 SOP 复盘','ai_checks'=>null,'ai_status'=>'LOCAL',
                'notes'=>'','evaluation_source'=>'IMPORT'];
            $trade+=sessionTradeGate($pdo,$trade,['aligned_with_bias'=>1]);
            try {$insert->execute($trade);} catch (PDOException $error) {
                if ((int)($error->errorInfo[1]??0)===1062) {$duplicates++;continue;}
                throw $error;
            }
            $ids[]=(int)$pdo->lastInsertId();
        }
        if ($ids) recomputeJournal($pdo, $preserveExisting ? $ids : null);
        $pending=$pdo->prepare('SELECT COUNT(*) FROM trades WHERE audit_status=:status');
        $pending->execute(['status'=>'pending']);
        return ['ok'=>true,'imported_count'=>count($ids),'duplicate_count'=>$duplicates,'trade_ids'=>$ids,'pending_count'=>(int)$pending->fetchColumn(),
            'message'=>'成功导入 ' . count($ids) . ' 笔待复盘订单' . ($duplicates?'，已跳过 ' . $duplicates . ' 笔重复订单。':'。')];
    });
}
