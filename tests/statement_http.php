<?php
declare(strict_types=1);
/**
 * Actual upload/import/audit integration, using fixed disposable local fixtures.
 * php -d xdebug.mode=off tests/statement_http.php --write-test-data
 * Optional --reset-test-database resets ONLY execution_journal_statement_http_test.
 * Requires isolated MySQL on localhost:33079. Uses PHP workers on ports 8025/8026.
 */
if(PHP_SAPI!=='cli'||!in_array('--write-test-data',$argv,true)){
    fwrite(STDERR,"php tests/statement_http.php --write-test-data [--reset-test-database]\n");exit(2);
}
const STATEMENT_HTTP_DATABASE='execution_journal_statement_http_test';
const STATEMENT_HTTP_BASE='http://127.0.0.1:8025';
$root=dirname(__DIR__);$runtime=__DIR__.'/runtime/statement-http';
if(!is_dir($runtime))mkdir($runtime,0750,true);
$cookies=$runtime.'/cookies.txt';$servers=[];$checks=0;$csrf='';
$fields=['external_ticket_id','import_source','symbol','direction','open_time','close_time','entry_price','close_price','r_multiple'];

function statementHttpCheck(bool $pass,string $message):void{
    global$checks;if(!$pass)throw new RuntimeException('FAIL: '.$message);$checks++;echo 'PASS: '.$message."\n";
}
function statementHttpRequest(string $path,?array $data=null,?string $token=null,bool $multipart=false):array{
    global$cookies;$curl=curl_init(STATEMENT_HTTP_BASE.$path);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>80,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_PROXY=>'',CURLOPT_COOKIEJAR=>$cookies,CURLOPT_COOKIEFILE=>$cookies]);
    if($data!==null){$headers=['X-CSRF-Token: '.($token??'')];if(!$multipart)$headers[]='Content-Type: application/json';curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$multipart?$data:json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>$headers]);}
    $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
    if($body===false)throw new RuntimeException('HTTP transport failed: '.$error);
    return ['status'=>$status,'body'=>$body];
}
function statementHttpJson(string $path,?array $data=null,?string $token=null,bool $multipart=false):array{
    $result=statementHttpRequest($path,$data,$token,$multipart);$result['json']=json_decode($result['body'],true,64,JSON_THROW_ON_ERROR);return$result;
}
function statementHttpPreview(string $file,array $changes=[]):array{
    global$csrf;return statementHttpJson('/api/parse_statement.php',array_replace(['statement'=>new CURLFile($file,'application/octet-stream',basename($file)),'risk_per_1r'=>'100','source'=>'auto'],$changes),$csrf,true);
}
function statementHttpMetadata(array $row):array{
    global$fields;return array_intersect_key($row,array_flip($fields));
}
function statementHttpImport(array $rows):array{
    global$csrf;return statementHttpJson('/api/import_trades.php',['trades'=>$rows],$csrf);
}
function statementHttpDashboard():array{return statementHttpJson('/api.php?action=dashboard')['json'];}
function statementHttpPlan(string $date,array $changes=[]):array{
    global$csrf;$payload=array_replace(['trade_date'=>$date,'target_session'=>'NY AM','news_alert'=>'无重大新闻','mental_state'=>'冷静专注','watchlist_pairs'=>'NAS100,XAUUSD,EURUSD','htf_bias'=>'Bullish','liquidity_targets'=>'Synthetic statement integration fixture only.','pre_chart_url'=>'','max_daily_loss_r'=>'-99','max_trades_limit'=>255],$changes);
    $saved=statementHttpJson('/api.php?action=session_plan_save',$payload,$csrf);statementHttpCheck($saved['status']===200,'Save fixture plan '.$date);
    $locked=statementHttpJson('/api.php?action=session_plan_lock',['trade_date'=>$date],$csrf);statementHttpCheck($locked['status']===200&&$locked['json']['plan']['is_locked']===1,'Lock fixture plan '.$date);return$locked['json']['plan'];
}
function statementHttpRow(string $ticket,string $date,string $time='09:00:00',array $changes=[]):array{
    return array_replace(['external_ticket_id'=>$ticket,'import_source'=>'mt5','symbol'=>'NAS100','direction'=>'BUY','open_time'=>$date.' '.$time,'close_time'=>$date.' '.substr($time,0,3).'30:00','entry_price'=>'20000.100000','close_price'=>'20001.100000','r_multiple'=>'0.00'],$changes);
}
function statementHttpScalar(PDO $pdo,string $sql,array $parameters=[]):mixed{$query=$pdo->prepare($sql);$query->execute($parameters);return$query->fetchColumn();}

try{
    foreach([8025,8026]as$port){$socket=@fsockopen('127.0.0.1',$port,$errno,$error,0.2);if($socket){fclose($socket);throw new RuntimeException('Test port '.$port.' is occupied; refusing another deployment.');}}
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
    $admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
    if(in_array('--reset-test-database',$argv,true))$admin->prepare('DROP DATABASE IF EXISTS execution_journal_statement_http_test')->execute();
    $admin->prepare('CREATE DATABASE IF NOT EXISTS execution_journal_statement_http_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
    $pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.STATEMENT_HTTP_DATABASE.';charset=utf8mb4','root','',$options);
    if((int)statementHttpScalar($pdo,'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=:name',['name'=>STATEMENT_HTTP_DATABASE])!==0)throw new RuntimeException('Dedicated test DB is not empty; use the explicit reset flag only for this fixture database.');
    $schema=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS '.STATEMENT_HTTP_DATABASE,'USE '.STATEMENT_HTTP_DATABASE.';'],file_get_contents($root.'/setup.sql'));
    $schema=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$schema);foreach(explode(';',$schema)as$sql)if(trim($sql)!=='')$pdo->prepare($sql)->execute();
    require_once __DIR__.'/load_demo_fixture.php';
    loadIsolatedDemoFixture($pdo);
    $fixture=$runtime.'/fixture.png';$chunk=static fn(string$type,string$data):string=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
    file_put_contents($fixture,"\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',160,120,8,2,0,0,0)).$chunk('IDAT',gzcompress(str_repeat("\0".str_repeat("\x16\x1b\x21",160),120))).$chunk('IEND',''));
    foreach([8025,8026]as$port){$server=proc_open([PHP_BINARY,'-d','xdebug.mode=off','-d','upload_max_filesize=16M','-d','post_max_size=20M','-S','127.0.0.1:'.$port,__DIR__.'/statement-router.php'],[0=>['pipe','r'],1=>['file',$runtime.'/server-'.$port.'.out.log','a'],2=>['file',$runtime.'/server-'.$port.'.err.log','a']],$pipes,$root,null,['bypass_shell'=>true]);if(!is_resource($server))throw new RuntimeException('Unable to start worker '.$port);fclose($pipes[0]);$servers[]=$server;
        for($attempt=0;$attempt<50;$attempt++){$socket=@fsockopen('127.0.0.1',$port,$errno,$error,0.2);if($socket){fclose($socket);break;}usleep(100000);}}
    $page=statementHttpRequest('/');statementHttpCheck($page['status']===200&&preg_match('/name="csrf-token" content="([a-f0-9]+)"/',$page['body'],$match)===1,'Page issues local session and CSRF token');$csrf=$match[1];
    statementHttpCheck(statementHttpRequest('/assets/statement-import.js')['body']===file_get_contents($root.'/assets/statement-import.js'),'Statement UI static asset served completely');
    $initial=statementHttpDashboard();$initialCount=count($initial['trades']);
    statementHttpCheck($initialCount===8&&$initial['pending_count']===0,'Explicit isolated fixture contains eight audited records');
    statementHttpCheck((int)statementHttpScalar($pdo,'SELECT COUNT(*) FROM trades WHERE net_pnl IS NOT NULL')===0,'Isolated fixture contains no currency values');
    statementHttpCheck(statementHttpJson('/api/import_trades.php',['trades'=>[]])['status']===419,'CSRF required for statement import');
    $fixtures=__DIR__.'/fixtures/statements';
    statementHttpCheck(statementHttpJson('/api/parse_statement.php',['statement'=>new CURLFile($fixtures.'/ctrader.csv','text/csv','ctrader.csv'),'risk_per_1r'=>'100'],null,true)['status']===419,'CSRF required for statement parsing');
    statementHttpCheck(statementHttpPreview($fixtures.'/ctrader.csv',['risk_per_1r'=>'0'])['status']===422,'Invalid 1R baseline rejected');
    statementHttpCheck(statementHttpPreview($fixtures.'/ctrader.csv',['risk_per_1r'=>'1000000001'])['status']===422,'Oversized 1R baseline rejected consistently');
    $wrong=statementHttpPreview($fixtures.'/ctrader.csv',['statement'=>new CURLFile($fixtures.'/ctrader.csv','text/plain','statement.exe')]);statementHttpCheck($wrong['status']===422,'Unsupported upload extension rejected');
    $plan=statementHttpPlan('2026-11-02');
    $parsed=statementHttpPreview($fixtures.'/ctrader.csv');statementHttpCheck($parsed['status']===200&&$parsed['json']['source']==='ctrader'&&count($parsed['json']['rows'])===2,'Actual cTrader CSV multipart parses two closed positions');$ct=$parsed['json']['rows'];
    statementHttpCheck($ct[0]['symbol']==='NAS100'&&$ct[1]['symbol']==='XAUUSD','Broker aliases and suffixes normalize');
    statementHttpCheck(abs($ct[0]['r_multiple']-1.85)<0.00001&&abs($ct[1]['r_multiple']+1)<0.00001,'Net cTrader amount converts to R in preview memory');
    statementHttpCheck($ct[0]['entry_price']==='20000.123457'&&$ct[0]['plan']['id']===$plan['id'],'Prices round to six decimals and locked plan matches opening date');
    statementHttpCheck(!$ct[0]['is_duplicate']&&!$ct[1]['is_duplicate']&&$ct[1]['aligned_with_bias']===0,'Preview identifies new rows and opposite bias');
    $resized=statementHttpPreview($fixtures.'/ctrader.csv',['risk_per_1r'=>'200']);statementHttpCheck(abs($resized['json']['rows'][0]['r_multiple']-0.93)<0.00001,'Changed 1R baseline recalculates preview R');
    $import=statementHttpImport(array_map('statementHttpMetadata',$ct));statementHttpCheck($import['status']===200&&$import['json']['imported_count']===2&&$import['json']['pending_count']===2,'Confirm imports two pending rows');$ctIds=$import['json']['trade_ids'];
    $after=statementHttpDashboard();$new=array_values(array_filter($after['trades'],static fn(array$t):bool=>in_array($t['id'],$ctIds,true)));
    statementHttpCheck(count($after['trades'])===$initialCount+2&&count($new)===2,'Batch inserts actual rows rather than previews only');
    statementHttpCheck(count(array_filter($new,static fn(array$t):bool=>$t['audit_status']==='pending'&&$t['execution_score']===null&&$t['model_snapshot']===null))===2,'Pending imported records have no model or invented score');
    statementHttpCheck($after['stats']['average_score']===$initial['stats']['average_score']&&count($after['charts']['discipline']['values'])===count($initial['charts']['discipline']['values'])&&array_sum($after['charts']['score_bands']['counts'])===8,'Pending trades do not pollute execution KPIs or charts');
    statementHttpCheck(count(array_filter($new,static fn(array$t):bool=>!$t['behavior']['fomo']&&$t['net_pnl']===null))===2,'Pending missing SOP flags do not invent FOMO or expose money');
    $repeated=statementHttpPreview($fixtures.'/ctrader.csv');statementHttpCheck(count(array_filter($repeated['json']['rows'],static fn(array$r):bool=>$r['is_duplicate']))===2,'Preview marks already imported tickets as duplicates');
    $again=statementHttpImport(array_map('statementHttpMetadata',$ct));statementHttpCheck($again['json']['imported_count']===0&&$again['json']['duplicate_count']===2,'Commit rechecks duplicates without changing stored R');
    foreach(['net_amount','net_pnl','Profit','Commission','Swap','risk_per_1r']as$key){$bad=statementHttpMetadata($ct[0]);$bad['external_ticket_id']='BLOCK-'.$key;$bad[$key]=777;$result=statementHttpImport([$bad]);statementHttpCheck($result['status']===422,'Monetary or extra row field blocked: '.$key);}
    $utf=statementHttpPreview($fixtures.'/mt5-utf16.csv');statementHttpCheck($utf['status']===200&&$utf['json']['source']==='mt5'&&$utf['json']['encoding']==='UTF-16LE'&&count($utf['json']['rows'])===2,'MT5 UTF-16LE tab-delimited report parses');
    statementHttpCheck(abs($utf['json']['rows'][0]['r_multiple']-1)<0.00001&&abs($utf['json']['rows'][1]['r_multiple']+1)<0.00001,'MT5 Profit plus Commission plus Swap becomes net R');
    statementHttpCheck(statementHttpImport(array_map('statementHttpMetadata',$utf['json']['rows']))['json']['imported_count']===2,'MT5 positions import as pending');
    $html=statementHttpPreview($fixtures.'/mt5-positions.html');statementHttpCheck($html['status']===200&&count($html['json']['rows'])===1&&$html['json']['rows'][0]['external_ticket_id']==='H1001','MT5 HTML imports Positions only and excludes Deals');
    statementHttpCheck(abs($html['json']['rows'][0]['r_multiple']-1.85)<0.00001&&!str_contains($html['body'],'<script>'),'HTML script never reaches rendered preview data');
    statementHttpCheck(statementHttpImport(array_map('statementHttpMetadata',$html['json']['rows']))['json']['imported_count']===1,'MT5 HTML position imports');
    $timezoneCsv=$runtime.'/timezone.csv';file_put_contents($timezoneCsv,"Position ID,Symbol,Opening Direction,Opening Time,Closing Time,Entry Price,Closing Price,Net\nTZ1001,EURUSD.r,Buy,2024-03-04 23:30:00,2024-03-05 00:30:00,1.1,1.2,100\n");$tzPlan=statementHttpPlan('2024-03-05',['htf_bias'=>'Bearish']);$tz=statementHttpPreview($timezoneCsv,['timezone'=>'UTC']);
    statementHttpCheck($tz['status']===200&&$tz['json']['rows'][0]['open_time']==='2024-03-05 07:30:00'&&$tz['json']['rows'][0]['plan']['id']===$tzPlan['id'],'Source timezone conversion matches local opening-date plan across midnight');
    statementHttpCheck(statementHttpImport(array_map('statementHttpMetadata',$tz['json']['rows']))['json']['imported_count']===1,'Timezone-normalized row imports');
    $noPlan=statementHttpImport([statementHttpRow('NP1001','2024-03-01')]);$npId=$noPlan['json']['trade_ids'][0];$np=statementHttpJson('/api.php?action=session_plan&date=2024-03-01')['json']['trades'][0];
    statementHttpCheck($np['session_plan_id']===null&&$np['plan_penalty_points']===15&&str_contains($np['plan_violation_tags'],'无计划交易'),'Unplanned import captures permanent fifteen-point trail');
    statementHttpPlan('2024-03-01');
    $capPlan=statementHttpPlan('2024-03-02',['max_daily_loss_r'=>'-1','max_trades_limit'=>1]);
    $cap=statementHttpImport([statementHttpRow('CAP2','2024-03-02','11:00:00',['direction'=>'SELL']),statementHttpRow('CAP1','2024-03-02','09:00:00',['r_multiple'=>'-1'])]);statementHttpCheck($cap['json']['imported_count']===2,'Unsorted rows import chronologically under journal lock');
    $day=statementHttpJson('/api.php?action=session_plan&date=2024-03-02')['json'];$byTicket=array_column($day['trades'],null,'external_ticket_id');$capTrade=$byTicket['CAP2'];
    statementHttpCheck($byTicket['CAP1']['plan_penalty_points']===0&&$capTrade['plan_penalty_points']===25&&$capTrade['aligned_with_bias']===0,'Bias ten plus one limit fifteen apply after threshold, not on cap-th row');
    statementHttpCheck($day['risk']['total_r']==-1&&$day['risk']['trade_count']===2&&count($day['risk']['reasons'])===2,'Pending R/count affect limits while unknown scores do not trigger low-score warnings');
    $same=statementHttpRow('DOUBLE1','2024-03-03');$double=statementHttpImport([$same,$same]);statementHttpCheck($double['json']['imported_count']===1&&$double['json']['duplicate_count']===1,'Duplicate tickets in one confirmation insert once');
    $beforeInvalid=(int)statementHttpScalar($pdo,'SELECT COUNT(*) FROM trades');$invalid=statementHttpRow('INVALID2','2024-03-03')+['Profit'=>123];$blocked=statementHttpImport([statementHttpRow('INVALID1','2024-03-03'),$invalid]);
    statementHttpCheck($blocked['status']===422&&(int)statementHttpScalar($pdo,'SELECT COUNT(*) FROM trades')===$beforeInvalid,'Invalid batch writes no partial first row');
    $race=statementHttpRow('RACE1','2024-03-06');$multi=curl_multi_init();$handles=[];
    foreach([8025,8026]as$port){$ch=curl_init('http://127.0.0.1:'.$port.'/api/import_trades.php');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['trades'=>[$race]],JSON_THROW_ON_ERROR),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_COOKIEFILE=>$cookies,CURLOPT_PROXY=>'',CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.$csrf]]);curl_multi_add_handle($multi,$ch);$handles[]=$ch;}
    do{$status=curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,0.2);}while($running&&$status===CURLM_OK);$raceResults=[];foreach($handles as$ch){$raceResults[]=json_decode(curl_multi_getcontent($ch),true,64,JSON_THROW_ON_ERROR);curl_multi_remove_handle($multi,$ch);curl_close($ch);}curl_multi_close($multi);
    statementHttpCheck(array_sum(array_column($raceResults,'imported_count'))===1&&array_sum(array_column($raceResults,'duplicate_count'))===1,'Two PHP workers concurrently importing one ticket create only one order');
    statementHttpCheck((int)statementHttpScalar($pdo,'SELECT COUNT(*) FROM trades WHERE external_ticket_id=:ticket',['ticket'=>'RACE1'])===1,'Database unique ticket independently confirms race result');
    $made=statementHttpJson('/api.php?action=model_save',['name'=>'Statement HTTP generic','description'=>'Synthetic audit fixture only.','rules'=>[['id'=>'custom','label'=>'自定标准','description'=>'按截图中的用户标记核查。','weight'=>100,'violation'=>'NONE']]],$csrf);statementHttpCheck($made['status']===200,'Custom model fixture saved');$model=$made['json']['model'];
    $audit=['id'=>$capTrade['id'],'model_id'=>$model['id'],'model_version'=>$model['version'],'source_type'=>'LINK','tv_url'=>'https://example.com/forbidden.png','self_checks'=>['custom'=>1],'emotion_tag'=>'CALM','notes'=>'Synthetic pending audit.'];
    $failed=statementHttpJson('/api.php?action=audit_imported',$audit,$csrf);statementHttpCheck($failed['status']===422,'Invalid TradingView evidence fails without completing audit');
    $still=statementHttpJson('/api.php?action=session_plan&date=2024-03-02')['json']['trades'][0];statementHttpCheck($still['id']===$capTrade['id']&&$still['audit_status']==='pending'&&$still['execution_score']===null,'Failed evidence leaves the original pending record intact');
    statementHttpCheck(statementHttpJson('/api.php?action=update',['id'=>$capTrade['id'],'notes'=>'Cannot bypass audit.','self_checks'=>['custom'=>1]],$csrf)['status']===422,'Normal update cannot bypass pending screenshot/model review');
    $original=$capTrade;$audit['source_type']='UPLOAD';$audit['tv_url']='';$audit['self_checks']=json_encode(['custom'=>1]);$audit['screenshot']=new CURLFile($fixture,'image/png','chart.png');$audit['r_multiple']='999';$audit['symbol']='FORGED';$audit['external_ticket_id']='FORGED';$audit['plan_penalty_points']='0';
    $completed=statementHttpJson('/api.php?action=audit_imported',$audit,$csrf,true);statementHttpCheck($completed['status']===200&&$completed['json']['trade']['audit_status']==='audited','Actual PNG and model checklist complete pending audit in place');$finished=$completed['json']['trade'];
    statementHttpCheck($finished['id']===$original['id']&&$finished['external_ticket_id']===$original['external_ticket_id']&&$finished['import_source']==='mt5'&&$finished['symbol']===$original['symbol']&&$finished['r_multiple']===$original['r_multiple']&&$finished['open_time']===$original['open_time']&&$finished['close_time']===$original['close_time'],'Audit preserves original ticket/source/positions/R and opening/closing times');
    statementHttpCheck($finished['session_plan_id']===$original['session_plan_id']&&$finished['plan_penalty_points']===25&&$finished['execution_score']===75,'Audit preserves captured plan gate and deducts twenty-five points once');
    statementHttpCheck($finished['ai_status']==='LOCAL'&&$finished['model_snapshot']['name']==='Statement HTTP generic'&&$finished['net_pnl']===null,'Empty API key uses local model scoring without money output');
    $png=statementHttpRequest('/'.$finished['local_image_path']);statementHttpCheck($png['status']===200&&str_starts_with($png['body'],"\x89PNG\r\n\x1a\n"),'Completed audit screenshot is actually served from isolated local archive');
    $repeat=statementHttpJson('/api.php?action=audit_imported',$audit,$csrf,true);statementHttpCheck($repeat['status']===409,'Repeat audit returns conflict instead of duplicating order');
    $rescore=statementHttpJson('/api.php?action=update',['id'=>$finished['id'],'emotion_tag'=>'CALM','notes'=>'Rescore once.','self_checks'=>['custom'=>1]],$csrf);statementHttpCheck($rescore['status']===200&&$rescore['json']['trade']['execution_score']===75,'Later rescore preserves one captured plan penalty');
    $npAudit=$audit;$npAudit['id']=$npId;$npDone=statementHttpJson('/api.php?action=audit_imported',$npAudit,$csrf,true);statementHttpCheck($npDone['status']===200&&$npDone['json']['trade']['session_plan_id']===null&&$npDone['json']['trade']['plan_penalty_points']===15&&$npDone['json']['trade']['execution_score']===85,'Creating a plan later never relinks or forgives the original unplanned import');
    $final=statementHttpDashboard();$databasePending=(int)statementHttpScalar($pdo,'SELECT COUNT(*) FROM trades WHERE audit_status=:status',['status'=>'pending']);
    statementHttpCheck($final['pending_count']===$databasePending&&count($final['charts']['discipline']['values'])===8+2&&array_sum($final['charts']['score_bands']['counts'])===8+2,'Pending queue/count and audited-only charts refresh after in-place reviews');
    statementHttpCheck((int)statementHttpScalar($pdo,'SELECT COUNT(*) FROM trades WHERE external_ticket_id IS NOT NULL AND net_pnl IS NOT NULL')===0,'Every imported database row has NULL in the legacy currency column');
    statementHttpCheck((int)statementHttpScalar($pdo,'SELECT COUNT(*) FROM trades WHERE external_ticket_id=:ticket',['ticket'=>$original['external_ticket_id']])===1,'Audit close-loop retains a single original order');
    statementHttpCheck(glob($runtime.'/uploads/*.csv')===[]&&glob($runtime.'/uploads/*.html')===[]&&glob($runtime.'/uploads/*.htm')===[],'Uploaded source statements are not archived with screenshots');
    echo 'All '.$checks.' statement HTTP checks passed. Only '.STATEMENT_HTTP_DATABASE." and tests/runtime/statement-http were written.\n";
}finally{
    foreach($servers as$server)if(is_resource($server)){proc_terminate($server);proc_close($server);}
    if(is_file($cookies))unlink($cookies);
}
