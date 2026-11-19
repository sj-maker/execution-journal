<?php
declare(strict_types=1);

/** Pure checks by default; --database creates a new disposable test database.
 * Does not connect to MT5, read credentials, call OpenAI or reset any database.
 */
if(PHP_SAPI!=='cli')exit(2);
$databaseTests=in_array('--database',$argv,true);
$testName='execution_journal_mt5_sync_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(3)).'_test';
if(!preg_match('/^execution_journal_mt5_sync_[0-9]{8}_[0-9]{6}_[a-f0-9]{6}_test$/D',$testName))throw new RuntimeException('Invalid isolated test database name.');
define('DB_HOST','127.0.0.1');define('DB_PORT',33079);define('DB_NAME',$testName);define('DB_USER','root');define('DB_PASS','');define('OPENAI_API_KEY','');
define('MT5_DELETION_REGISTRY',__DIR__.'/runtime/'.$testName.'-deleted.json');
require_once dirname(__DIR__).'/lib/mt5_sync.php';
$checks=0;
function mt5Test(bool $condition,string $label):void{global$checks;if(!$condition)throw new RuntimeException('FAIL: '.$label);$checks++;echo 'PASS: '.$label."\n";}
function mt5Reject(callable $callback,string $label):void{try{$callback();}catch(InvalidArgumentException|RuntimeException){mt5Test(true,$label);return;}throw new RuntimeException('FAIL: '.$label.' (accepted)');}
function mt5Row(string $ticket='1001'):array{return ['external_ticket_id'=>$ticket,'import_source'=>'mt5','symbol'=>'NAS100.cash','direction'=>'SELL','open_time'=>'2026-01-05 10:00:00','close_time'=>'2026-01-05 10:05:00','entry_price'=>'20000.000000','close_price'=>'20001.000000','r_multiple'=>'-0.30'];}
function mt5Query(PDO$pdo,string$sql,array$params=[]):array{$q=$pdo->prepare($sql);$q->execute($params);return$q->fetchAll();}

try{
    $account=['login'=>123456,'server'=>'Broker-Test'];
    mt5Test(mt5AccountIdentity($account)===['login'=>'123456','server'=>'Broker-Test'],'Numeric account ID normalizes without financial data');
    mt5Test(strlen(mt5AccountHash($account))===64,'Persistable account binding is a fixed hash');
    mt5Test(mt5AccountHash($account)===mt5AccountHash(['login'=>'123456','server'=>'Broker-Test']),'Account hash is stable across integer/string ID');
    mt5Test(mt5AccountHash($account)!==mt5AccountHash(['login'=>123456,'server'=>'Other-Broker']),'Server participates in account identity');
    foreach([['login'=>0,'server'=>'Broker'],['login'=>-1,'server'=>'Broker'],['login'=>[],'server'=>'Broker'],['login'=>true,'server'=>'Broker'],['login'=>'123','server'=>''],['login'=>'123','server'=>"Broker\nTest"],['login'=>'123','server'=>str_repeat('X',201)]]as$bad)mt5Reject(fn()=>mt5AccountIdentity($bad),'Invalid account identity is rejected');
    $row=validateStatementImportRow(mt5Row());
    mt5Test($row['symbol']==='NAS100'&&$row['r_multiple']==='-0.30','Bridge row normalizes broker symbol and preserves net R');
    foreach(['profit','commission','swap','net_pnl','balance']as$field)mt5Reject(fn()=>validateStatementImportRow(mt5Row()+[$field=>'999']),'Currency field '.$field.' cannot enter import whitelist');
    mt5Reject(fn()=>validateStatementImportRow(array_replace(mt5Row(),['import_source'=>'unknown'])),'Unsupported import source is rejected');
    mt5Reject(fn()=>validateStatementImportRow(array_replace(mt5Row(),['close_time'=>'2026-01-05 09:59:00'])),'Close time before entry is rejected');
    mt5Reject(fn()=>mt5ConsumePreview(['sync_token'=>'bad']),'Malformed confirmation token cannot consume a preview');
    if(!$databaseTests){echo "PASS: $checks pure MT5 checks. Add --database for isolated database checks.\n";exit;}

    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
    $admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
    $exists=$admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=:db');$exists->execute(['db'=>DB_NAME]);
    mt5Test((int)$exists->fetchColumn()===0,'Random isolated database is new; no reset or deletion');
    $sql=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS '.DB_NAME,'USE '.DB_NAME.';'],file_get_contents(dirname(__DIR__).'/setup.sql'));
    $sql=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$sql);
    foreach(explode(';',$sql)as$statement)if(trim($statement)!=='')$admin->prepare($statement)->execute();
    $pdo=db();
    mt5Test(mt5Query($pdo,'SELECT id FROM trades')===[],'Schema initialization contains no demonstration trades');
    $insert=$pdo->prepare("INSERT INTO trades(symbol,direction,trade_time,r_multiple,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,execution_score,ai_analysis,ai_status,ai_checks,notes,post_trade_emotion,post_trade_notes) VALUES(:symbol,:direction,:time,:r,:url,:image,1,1,1,1,:score,:report,:status,:checks,:notes,:emotion,:mental_notes)");
    $insert->execute(['symbol'=>'NAS100','direction'=>'SELL','time'=>'2026-01-05 10:08:00','r'=>'1.50','url'=>'https://www.tradingview.com/x/ISOLATEDTEST/','image'=>'','score'=>93,'report'=>'Preserve existing isolated AI audit.','status'=>'VERIFIED','checks'=>'{"saved":"PASS"}','notes'=>'Manual notes remain independent.','emotion'=>'RELIEVED','mental_notes'=>'Saved handwritten post-trade reflection.']);
    $manualId=(int)$pdo->lastInsertId();$manualBefore=mt5Query($pdo,'SELECT * FROM trades WHERE id=:id',['id'=>$manualId])[0];
    $bridge=['account'=>$account+['currency'=>'USD'],'rows'=>[mt5Row()], 'warnings'=>[]];
    $preview=mt5BuildPreview($pdo,$bridge);
    mt5Test(count($preview['rows'])===1&&!$preview['rows'][0]['is_duplicate'],'New closed position is importable');
    foreach(['profit','commission','swap','net_pnl']as$field){$bad=$bridge;$bad['rows'][0][$field]='999';mt5Reject(fn()=>mt5BuildPreview($pdo,$bad),'Preview rejects injected '.$field.' before writing');}
    $bad=$bridge;$bad['rows'][]=mt5Row();mt5Reject(fn()=>mt5BuildPreview($pdo,$bad),'Repeated position in one preview is rejected');
    mt5Test(count(mt5Query($pdo,'SELECT id FROM trades'))===1,'Rejected previews leave the journal untouched');
    $imported=mt5ImportPreview($pdo,$preview);
    mt5Test(($imported['ok']??false)&&$imported['imported_count']===1,'Confirmed MT5 preview imports one new position');
    $created=mt5Query($pdo,'SELECT * FROM trades WHERE external_ticket_id=:ticket',['ticket'=>'1001'])[0];
    mt5Test($created['audit_status']==='pending'&&$created['execution_score']===null,'Imported order is pending without an invented execution score');
    mt5Test($created['ai_status']==='LOCAL'&&$created['ai_checks']===null,'MT5 import does not run or manufacture an AI review');
    mt5Test($created['net_pnl']===null&&$created['r_multiple']==='-0.30','Only converted R is saved; legacy currency field remains NULL');
    mt5Test($created['session_plan_id']===null&&(int)$created['plan_penalty_points']===15&&str_contains($created['plan_violation_tags'],'无计划交易'),'Imported order carries the existing pre-session gate trace');
    mt5Test(mt5Query($pdo,'SELECT * FROM trades WHERE id=:id',['id'=>$manualId])[0]===$manualBefore,'Historical MT5 insertion preserves every existing manual field including score, R, AI and notes');
    $again=mt5BuildPreview($pdo,$bridge);mt5Test($again['rows'][0]['is_duplicate']===true,'Same account position is marked duplicate on reread');
    $repeat=mt5ImportPreview($pdo,$again);mt5Test($repeat['imported_count']===0&&count(mt5Query($pdo,'SELECT id FROM trades'))===2,'Repeated sync does not create a second order');
    $conflict=$bridge;$conflict['rows'][0]['direction']='BUY';mt5Reject(fn()=>mt5BuildPreview($pdo,$conflict),'Existing ticket with different execution metadata stops sync');
    $other=['login'=>999999,'server'=>'Broker-Test'];mt5Reject(fn()=>mt5CheckBinding($pdo,$other),'Bound journal rejects switching to a different account');
    $changed=$bridge;$changed['account']=$other+['currency'=>'USD'];$changed['rows']=[mt5Row('1002')];mt5Reject(fn()=>mt5BuildPreview($pdo,$changed),'Different account cannot preview new tickets into the bound journal');
    $state=mt5Query($pdo,'SELECT * FROM mt5_sync_state')[0];mt5Test($state['account_hash']===mt5AccountHash($account)&&!isset($state['login'],$state['server'],$state['balance']),'Sync state stores fingerprint and timestamps only');
    mt5Test(mt5Query($pdo,'SELECT * FROM trades WHERE id=:id',['id'=>$manualId])[0]===$manualBefore,'Duplicate and rejected sync attempts leave handwritten logs intact');
    file_put_contents(mt5DeletionRegistryPath(),json_encode([mt5AccountHash($account)=>['1003']],JSON_THROW_ON_ERROR));
    $suppressed=$bridge;$suppressed['rows']=[mt5Row('1003')];$excluded=mt5BuildPreview($pdo,$suppressed);
    mt5Test($excluded['rows'][0]['is_duplicate']&&$excluded['rows'][0]['skip_reason']==='deleted','Explicitly deleted tickets are suppressed on future reads');
    $suppressedImport=mt5ImportPreview($pdo,$excluded);mt5Test($suppressedImport['imported_count']===0,'Deleted preview cannot import a ticket again');
    $oldPreview=['account'=>$account,'rows'=>[validateStatementImportRow(mt5Row('1003'))+['is_duplicate'=>false]],'warnings'=>[]];$stale=mt5ImportPreview($pdo,$oldPreview);mt5Test($stale['imported_count']===0,'A stale confirmation snapshot checks deletion exclusions inside the write lock');
    mt5Test(mt5DeletedTickets(['login'=>888888,'server'=>'Other-Server'])===[],'Deleted tickets are scoped to the confirmed account');
    echo "PASS: $checks MT5 checks. Isolated fixture retained in ".DB_NAME.". No terminal or personal database was accessed.\n";
}catch(Throwable$error){fwrite(STDERR,'FAIL: '.$error->getMessage()."\n");exit(1);}
