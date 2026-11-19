<?php
declare(strict_types=1);
require_once __DIR__.'/statement_import.php';

/** Local executables come from fixed locations or an owner-edited PHP config. */
function mt5LocalConfig(): array
{
    $base=dirname(__DIR__);$path=$base.'/bridge/local.php';
    $config=is_file($path)?require $path:[];
    if(!is_array($config))throw new RuntimeException('MT5 本地配置格式无效。');
    $user=getenv('LOCALAPPDATA')?:'';
    return $config+[
        'python'=>$user.'/Programs/Python/Python312/python.exe',
        'terminals'=>[
            'fivepercent'=>['label'=>'Five Percent Online MetaTrader 5','path'=>'C:/Program Files/Five Percent Online MetaTrader 5/terminal64.exe'],
            'fundednext'=>['label'=>'FundedNext MT5 Terminal','path'=>'C:/Program Files/FundedNext MT5 Terminal/terminal64.exe'],
            'metatrader'=>['label'=>'MetaTrader 5','path'=>'C:/Program Files/MetaTrader 5/terminal64.exe'],
        ],
    ];
}

function mt5TerminalList(): array
{
    $config=mt5LocalConfig();$rows=[];
    foreach($config['terminals'] as $id=>$terminal){
        if(!is_string($id)||!preg_match('/^[a-z0-9_-]{1,40}$/D',$id)||!is_array($terminal))continue;
        $rows[]=['id'=>$id,'label'=>(string)($terminal['label']??$id),'available'=>is_file((string)($terminal['path']??''))];
    }
    $available=is_file((string)$config['python'])&&count(array_filter($rows,fn($row)=>$row['available']))>0;
    return ['ok'=>true,'terminals'=>$rows,'available'=>$available,'message'=>$available?'选择终端并检测已登录账户。':'未找到 MT5 终端程序。请安装或打开 MT5，并配置 bridge/local.php 中的终端路径。'];
}

function mt5RunBridge(array $input,string $operation): array
{
    $config=mt5LocalConfig();$id=$input['terminal_id']??null;
    if(!is_string($id)||!isset($config['terminals'][$id]))throw new InvalidArgumentException('请选择已配置的 MT5 终端。');
    $terminal=$config['terminals'][$id]['path']??'';$python=$config['python']??'';
    if(!is_string($terminal)||!is_file($terminal))throw new RuntimeException('没有找到所选 MT5 的 terminal64.exe，请先安装终端或更新本地路径配置。');
    if(!is_string($python)||!is_file($python))throw new RuntimeException('没有找到本地 Python，请在 bridge/local.php 配置 Python 路径。');
    if(!function_exists('proc_open'))throw new RuntimeException('本地 PHP 未启用进程运行功能，无法读取 MT5。');
    $command=[$python,dirname(__DIR__).'/bridge/mt5_bridge.py','--terminal',$terminal,'--'.$operation];
    if($operation==='preview'){
        $risk=statementRiskPerR($input['risk_per_1r']??100);
        $since=$input['since']??'';
        $date=is_string($since)?DateTimeImmutable::createFromFormat('!Y-m-d',$since):false;
        if(!$date||$date->format('Y-m-d')!==$since||$since<'2000-01-01'||$since>date('Y-m-d'))throw new InvalidArgumentException('请选择 2000 年至今日之间的同步开始日期。');
        $account=mt5AccountIdentity(['login'=>$input['expected_login']??null,'server'=>$input['expected_server']??null]);
        array_push($command,'--risk-per-1r',(string)$risk,'--journal-timezone',APP_TIMEZONE,'--since',$since,'--expected-login',$account['login'],'--expected-server',$account['server']);
    }
    // Argument vector + bypass_shell: user text is never composed into shell code.
    $process=@proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),null,['bypass_shell'=>true,'create_new_console'=>false,'create_process_group'=>false]);
    if(!is_resource($process))throw new RuntimeException('无法启动本地 MT5 读取程序。');
    fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
    $out='';$overflow=false;$deadline=microtime(true)+75;$timeout=false;
    try{
        do{
            $out.=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]); // Never persist raw terminal errors.
            if(strlen($out)>4*1024*1024){$overflow=true;break;}
            $status=proc_get_status($process);if(!$status['running'])break;
            if(microtime(true)>$deadline){$timeout=true;break;}usleep(20000);
        }while(true);
        if($overflow||$timeout)proc_terminate($process);
        else $out.=stream_get_contents($pipes[1]);
    }finally{fclose($pipes[1]);fclose($pipes[2]);proc_close($process);}
    if($timeout)throw new RuntimeException('读取 MT5 超时，请确认终端已打开并连接服务器。');
    if($overflow)throw new RuntimeException('MT5 历史记录过多，请缩短同步日期范围。');
    try{$data=json_decode($out,true,32,JSON_THROW_ON_ERROR);}catch(JsonException){throw new RuntimeException('MT5 读取程序未返回有效结果，请检查本地依赖。');}
    if(!is_array($data)||($data['ok']??false)!==true){
        $messages=['INITIALIZE_FAILED'=>'无法连接 MT5，请确认终端已登录并连接服务器。','TERMINAL_NOT_FOUND'=>'没有找到所选 MT5 终端程序。','TERMINAL_MISMATCH'=>'连接到了不同的 MT5 终端，已停止读取。','ACCOUNT_CHANGED'=>'MT5 登录账户或服务器已改变，已停止同步。','DEPENDENCY_MISSING'=>'缺少 MT5 Python 连接组件，请安装 bridge/requirements.txt。','TIMEZONE_UNAVAILABLE'=>'缺少时区组件，请安装 tzdata。','HISTORY_TOO_LARGE'=>'历史成交过多，请缩短同步日期范围。','TOO_MANY_POSITIONS'=>'超过单次 2000 个仓位，请缩短同步日期范围。','HISTORY_UNAVAILABLE'=>'MT5 未返回交易历史，请检查终端连接。','POSITIONS_UNAVAILABLE'=>'无法确认当前持仓，本次未同步。'];
        $message=$messages[$data['code']??'']??'MT5 读取失败，请确认终端已连接并重试。';
        throw new RuntimeException(mb_substr($message,0,500));
    }
    return $data+['terminal_id'=>$id];
}

function mt5AccountIdentity(array $input): array
{
    $login=$input['login']??null;$server=$input['server']??null;
    if(is_int($login))$login=(string)$login;
    if(!is_string($login)||!preg_match('/^[1-9][0-9]{0,19}$/D',$login)||!is_string($server)||$server===''||strlen($server)>200||preg_match('/[\x00-\x1F\x7F]/',$server))throw new InvalidArgumentException('MT5 未返回有效的已登录账户，请在终端中登录后重新检测。');
    return ['login'=>$login,'server'=>$server];
}

function mt5AccountHash(array $account): string
{
    $account=mt5AccountIdentity($account);return hash('sha256',$account['server']."\0".$account['login']);
}

function mt5DeletionRegistryPath(): string {return defined('MT5_DELETION_REGISTRY')?MT5_DELETION_REGISTRY:dirname(__DIR__).'/bridge/runtime/deleted-tickets.json';}
function mt5DeletedTickets(array $account): array
{
    $path=mt5DeletionRegistryPath();if(!is_file($path))return [];
    try{$data=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);}catch(JsonException){throw new RuntimeException('已删除订单的忽略列表损坏，已停止同步。');}
    if(!is_array($data))throw new RuntimeException('同步忽略列表格式无效。');
    $tickets=$data[mt5AccountHash($account)]??[];if(!is_array($tickets)||!array_is_list($tickets))throw new RuntimeException('同步忽略列表格式无效。');
    $out=[];foreach($tickets as $ticket)$out[statementImportTicket($ticket)]=true;return $out;
}

function mt5Warnings(array $warnings): array
{
    $messages=[
        'opening_before_sync_date'=>'开仓时间早于同步起始日，已跳过',
        'position_still_open'=>'仍有未平仓仓位，已跳过',
        'reversal_not_supported'=>'反手仓位暂不支持，已跳过',
        'opening_deal_missing'=>'缺少完整开仓成交，已跳过',
        'position_not_fully_closed'=>'仓位尚未完整平仓，已跳过',
        'outside_selected_range'=>'平仓时间不在所选日期范围内，已跳过',
        'unallocated_account_adjustments'=>'存在无法归属仓位的账户调整，未计入单笔 R',
    ];
    $out=[];
    foreach(array_slice($warnings,0,20) as $warning){
        if(is_string($warning)){$out[]=mb_substr($warning,0,200);continue;}
        if(!is_array($warning)||!is_string($warning['code']??null))continue;
        $code=$warning['code'];$count=max(0,min(100000,(int)($warning['count']??0)));
        $out[]=($messages[$code]??'仓位成交数据不完整或不一致，已跳过').' · '.$count;
    }
    return $out;
}

function ensureMt5SyncSchema(PDO $pdo): void
{
    if($pdo->inTransaction())throw new RuntimeException('MT5 同步初始化必须在保存前完成。');
    $pdo->prepare('CREATE TABLE IF NOT EXISTS mt5_sync_state (id TINYINT UNSIGNED NOT NULL PRIMARY KEY,account_hash CHAR(64) NOT NULL,bound_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,last_import_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')->execute();
}

function mt5CheckBinding(PDO $pdo,array $account): void
{
    ensureMt5SyncSchema($pdo);$q=$pdo->prepare('SELECT account_hash FROM mt5_sync_state WHERE id=:id');$q->execute(['id'=>1]);$hash=$q->fetchColumn();
    if($hash!==false&&!hash_equals((string)$hash,mt5AccountHash($account)))throw new InvalidArgumentException('此日志已绑定另一个 MT5 账户，请切回原账户。当前版本不会混合同票据号的多个账户。');
}

function mt5BuildPreview(PDO $pdo,array $bridge): array
{
    $account=mt5AccountIdentity($bridge['account']??[]);mt5CheckBinding($pdo,$account);
    $rows=$bridge['rows']??null;
    if(!is_array($rows)||!array_is_list($rows)||count($rows)>2000)throw new RuntimeException('MT5 返回的订单数量或格式无效，请缩短同步范围。');
    $exists=$pdo->prepare('SELECT symbol,direction,trade_time,close_time,import_source,r_multiple FROM trades WHERE external_ticket_id=:ticket LIMIT 1');$validated=[];$seen=[];$differentR=0;$manualMatches=0;$deleted=mt5DeletedTickets($account);$deletedCount=0;
    $manual=$pdo->prepare("SELECT id FROM trades WHERE external_ticket_id IS NULL AND import_source='manual' AND symbol=:symbol AND direction=:direction AND trade_time BETWEEN :start_time AND :end_time LIMIT 1");
    foreach($rows as $row){
        if(!is_array($row)||($row['import_source']??null)!=='mt5')throw new RuntimeException('MT5 读取结果格式无效。');
        $trade=validateStatementImportRow($row);$ticket=$trade['external_ticket_id'];
        if(isset($seen[$ticket]))throw new RuntimeException('MT5 返回重复仓位，请重新读取。');$seen[$ticket]=true;
        if(isset($deleted[$ticket])){$validated[]=$trade+['is_duplicate'=>true,'skip_reason'=>'deleted'];$deletedCount++;continue;}
        $exists->execute(['ticket'=>$ticket]);$existing=$exists->fetch();
        if($existing&&($existing['import_source']!=='mt5'||$existing['symbol']!==$trade['symbol']||$existing['direction']!==$trade['direction']||$existing['trade_time']!==$trade['open_time']||$existing['close_time']!==$trade['close_time']))throw new InvalidArgumentException('存在同订单号但成交资料不同的记录。为保护已有日志，本次同步已停止，请核对账户与报表时区。');
        if($existing&&number_format((float)$existing['r_multiple'],2,'.','')!==$trade['r_multiple'])$differentR++;
        $possibleManual=false;
        if(!$existing){$opened=new DateTimeImmutable($trade['open_time']);$manual->execute(['symbol'=>$trade['symbol'],'direction'=>$trade['direction'],'start_time'=>$opened->modify('-60 seconds')->format('Y-m-d H:i:s'),'end_time'=>$opened->modify('+60 seconds')->format('Y-m-d H:i:s')]);$possibleManual=$manual->fetchColumn()!==false;if($possibleManual)$manualMatches++;}
        $validated[]=$trade+['is_duplicate'=>(bool)$existing||$possibleManual,'skip_reason'=>$possibleManual?'manual_match':($existing?'imported':null)];
    }
    $warnings=mt5Warnings($bridge['warnings']??[]);
    if($differentR)$warnings[]='已有订单的 R 与终端结果不同，已保留原日志，请人工核对 · '.$differentR;
    if($manualMatches)$warnings[]='发现可能已手写记录的订单，已跳过自动导入，请人工核对 · '.$manualMatches;
    if($deletedCount)$warnings[]='已跳过你删除的订单 · '.$deletedCount;
    return ['account'=>$account+['currency'=>(string)($bridge['account']['currency']??'')],'rows'=>$validated,'warnings'=>$warnings];
}

/** The chosen journal start date applies to opening dates, including overnight trades. */
function mt5ApplyOpeningFloor(array $bridge,string $since): array
{
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$since);
    if(!$date||$date->format('Y-m-d')!==$since)throw new InvalidArgumentException('同步起始日期无效。');
    $rows=$bridge['rows']??null;if(!is_array($rows)||!array_is_list($rows))throw new RuntimeException('MT5 成交格式无效。');
    $filtered=[];$skipped=0;$boundary=$since.' 00:00:00';
    foreach($rows as $row){if(!is_array($row))throw new RuntimeException('MT5 成交格式无效。');$open=statementImportTime($row['open_time']??null,'开仓时间');if($open>=$boundary)$filtered[]=$row;else$skipped++;}
    $bridge['rows']=$filtered;if($skipped)$bridge['warnings'][]=['code'=>'opening_before_sync_date','count'=>$skipped];return $bridge;
}

function mt5StorePreview(array $preview): array
{
    $token=bin2hex(random_bytes(32));$expires=time()+300;
    if(session_status()!==PHP_SESSION_ACTIVE)session_start();
    $_SESSION['mt5_sync_preview']=['token'=>$token,'expires'=>$expires,'preview'=>$preview];session_write_close();
    return ['ok'=>true]+$preview+['sync_token'=>$token,'expires_at'=>$expires];
}

function mt5ConsumePreview(array $input): array
{
    $token=$input['sync_token']??null;if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InvalidArgumentException('请先预览待同步订单。');
    if(session_status()!==PHP_SESSION_ACTIVE)session_start();$saved=$_SESSION['mt5_sync_preview']??null;
    if(!is_array($saved)||!hash_equals((string)$saved['token'],$token)||($saved['expires']??0)<time()){session_write_close();throw new InvalidArgumentException('同步预览已失效，请重新读取订单。');}
    unset($_SESSION['mt5_sync_preview']);session_write_close();return $saved['preview'];
}

function mt5ImportPreview(PDO $pdo,array $preview): array
{
    $account=mt5AccountIdentity($preview['account']??[]);mt5CheckBinding($pdo,$account);
    $rows=array_values(array_filter($preview['rows'],fn($row)=>!$row['is_duplicate']));
    if(!$rows)return ['ok'=>true,'imported_count'=>0,'duplicate_count'=>count($preview['rows']),'message'=>'没有新的已平仓订单。'];
    $bind=$pdo->prepare('INSERT INTO mt5_sync_state (id,account_hash) VALUES (:id,:hash) ON DUPLICATE KEY UPDATE account_hash=account_hash');$bind->execute(['id'=>1,'hash'=>mt5AccountHash($account)]);
    mt5CheckBinding($pdo,$account);
    $rows=array_map(function($row){unset($row['is_duplicate'],$row['skip_reason']);return $row;},$rows);
    $result=importStatementTrades($pdo,['trades'=>$rows],true,fn()=>mt5DeletedTickets($account));
    $result['duplicate_count']+=count($preview['rows'])-count($rows);
    $q=$pdo->prepare('UPDATE mt5_sync_state SET last_import_at=:time WHERE id=:id');$q->execute(['id'=>1,'time'=>date('Y-m-d H:i:s')]);
    return $result;
}
