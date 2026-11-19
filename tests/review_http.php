<?php
declare(strict_types=1);
/** Real local HTTP coverage. Writes only the fixed isolated test DB and runtime. */
if(PHP_SAPI!=='cli'||!in_array('--write-test-data',$argv,true)){fwrite(STDERR,"php tests/review_http.php --write-test-data [--reset-test-database]\n");exit(2);}
const REVIEW_HTTP_DATABASE='execution_journal_review_features_test';
const REVIEW_HTTP_BASE='http://127.0.0.1:8031';
$root=dirname(__DIR__);$runtime=__DIR__.'/runtime/review-http';$server=null;$checks=0;$csrf='';
if(!is_dir($runtime))mkdir($runtime,0750,true);
$cookies=$runtime.'/cookies.txt';$fixture=$runtime.'/isolated-chart.png';
function reviewHttpCheck(bool $condition,string $label):void {global$checks;if(!$condition)throw new RuntimeException('FAIL: '.$label);$checks++;echo 'PASS: '.$label."\n";}
function reviewHttpRequest(string $path,?array $data=null,?string $token=null,bool $multipart=false):array {
    global$cookies;$curl=curl_init(REVIEW_HTTP_BASE.$path);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>65,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_PROXY=>'',CURLOPT_COOKIEJAR=>$cookies,CURLOPT_COOKIEFILE=>$cookies]);
    if($data!==null){$headers=['X-CSRF-Token: '.($token??'')];if(!$multipart)$headers[]='Content-Type: application/json';curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_POSTFIELDS=>$multipart?$data:json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);}
    $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
    if($body===false)throw new RuntimeException('HTTP transport: '.$error);
    return['status'=>$status,'body'=>$body];
}
function reviewHttpJson(string $path,?array $data=null,?string $token=null,bool $multipart=false):array {
    $result=reviewHttpRequest($path,$data,$token,$multipart);$result['json']=json_decode($result['body'],true,64,JSON_THROW_ON_ERROR);return$result;
}
function reviewHttpScalar(PDO $pdo,string $sql,array $params=[]):mixed {$query=$pdo->prepare($sql);$query->execute($params);return$query->fetchColumn();}
function reviewHttpTrade(array $model,string $time,string $r):array {
    global$csrf,$fixture;return reviewHttpJson('/tv_import_and_analyze.php',['source_type'=>'UPLOAD','tv_url'=>'','symbol'=>'NAS100','direction'=>'BUY','trade_time'=>$time,'r_multiple'=>$r,'emotion_tag'=>'CALM','notes'=>'Isolated evidence HTTP fixture only.','model_id'=>(string)$model['id'],'model_version'=>(string)$model['version'],'self_checks'=>'{"custom":1}','screenshot'=>new CURLFile($fixture,'image/png','chart.png')],$csrf,true);
}
function reviewHttpEvidence(int $tradeId,string $stage,string $time):array {
    global$csrf,$fixture;return reviewHttpJson('/api.php?action=evidence_save',['trade_id'=>(string)$tradeId,'stage'=>$stage,'occurred_at'=>$time,'source_type'=>'UPLOAD','notes'=>'Isolated stage evidence.','screenshot'=>new CURLFile($fixture,'image/png','evidence.png')],$csrf,true);
}
try {
    $socket=@fsockopen('127.0.0.1',8031,$errno,$error,0.2);if($socket){fclose($socket);throw new RuntimeException('Port 8031 is occupied; no server was replaced.');}
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
    $admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
    $previewCount=(int)reviewHttpScalar($admin,'SELECT COUNT(*) FROM execution_journal_preview.trades');
    if(in_array('--reset-test-database',$argv,true)){
        if(REVIEW_HTTP_DATABASE!=='execution_journal_review_features_test'||!str_ends_with(REVIEW_HTTP_DATABASE,'_test'))throw new RuntimeException('Refuse unsafe DB target.');
        $admin->prepare('DROP DATABASE IF EXISTS execution_journal_review_features_test')->execute();
    }
    $admin->prepare('CREATE DATABASE IF NOT EXISTS execution_journal_review_features_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
    $pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.REVIEW_HTTP_DATABASE.';charset=utf8mb4','root','',$options);
    reviewHttpCheck((int)reviewHttpScalar($pdo,'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')===0,'Fixed isolated test database starts empty');
    $schema=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS '.REVIEW_HTTP_DATABASE,'USE '.REVIEW_HTTP_DATABASE.';'],file_get_contents($root.'/setup.sql'));
    $schema=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$schema);foreach(explode(';',$schema)as$sql)if(trim($sql)!=='')$pdo->prepare($sql)->execute();
    reviewHttpCheck((int)reviewHttpScalar($pdo,'SELECT COUNT(*) FROM trades')===0,'Production setup contains no demo trades');
    $image=imagecreatetruecolor(1200,700);$bg=imagecolorallocate($image,20,23,29);$grid=imagecolorallocate($image,42,48,58);$green=imagecolorallocate($image,34,197,150);$red=imagecolorallocate($image,230,92,92);$white=imagecolorallocate($image,200,210,220);imagefill($image,0,0,$bg);
    for($x=50;$x<1200;$x+=70)imageline($image,$x,60,$x,650,$grid);for($y=100;$y<700;$y+=70)imageline($image,25,$y,1170,$y,$grid);
    for($n=0;$n<42;$n++){$x=45+$n*26;$y=480-(int)($n*5+sin($n*.8)*65);$color=$n%3===0?$red:$green;imageline($image,$x,$y-28,$x,$y+40,$color);imagefilledrectangle($image,$x-5,$y-9,$x+5,$y+19,$color);}
    imagestring($image,5,28,20,'ISOLATED TEST EVIDENCE - NOT A REAL TRADE',$white);imagestring($image,3,30,666,'Stage labels and times are declarations; screenshots do not prove execution order.',$white);imagepng($image,$fixture);imagedestroy($image);
    $server=proc_open([PHP_BINARY,'-d','xdebug.mode=off','-S','127.0.0.1:8031',__DIR__.'/review-router.php'],[0=>['pipe','r'],1=>['file',$runtime.'/server.out.log','a'],2=>['file',$runtime.'/server.err.log','a']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($server))throw new RuntimeException('Unable to start isolated server.');fclose($pipes[0]);$ready=false;
    for($n=0;$n<50;$n++){$socket=@fsockopen('127.0.0.1',8031,$errno,$error,0.2);if($socket){fclose($socket);$ready=true;break;}usleep(100000);}
    reviewHttpCheck($ready,'Isolated localhost:8031 deployment starts');
    $page=reviewHttpRequest('/');reviewHttpCheck($page['status']===200&&preg_match('/name="csrf-token" content="([a-f0-9]+)"/',$page['body'],$match)===1,'Real page issues session and CSRF token');$csrf=$match[1];
    reviewHttpCheck(reviewHttpJson('/api.php?action=evidence_save')['status']===405,'Evidence writes reject GET');
    reviewHttpCheck(reviewHttpJson('/api.php?action=weekly_review_save')['status']===405,'Weekly writes reject GET');
    reviewHttpCheck(reviewHttpJson('/api.php?action=evidence',['trade_id'=>1],$csrf)['status']===405,'Evidence reads reject POST');
    reviewHttpCheck(reviewHttpJson('/api.php?action=weekly_review',[],$csrf)['status']===405,'Weekly reads reject POST');
    reviewHttpCheck(reviewHttpJson('/api.php?action=evidence&trade_id=0')['status']===422,'Evidence IDs validated at HTTP boundary');
    reviewHttpCheck(reviewHttpJson('/api.php?action=weekly_review&date=2026-02-30')['status']===422,'Weekly date validated at HTTP boundary');
    $made=reviewHttpJson('/api.php?action=model_save',['name'=>'Evidence HTTP custom model','description'=>'Synthetic fixture only.','rules'=>[['id'=>'custom','label'=>'User-defined condition','description'=>'Only the user-defined condition applies.','weight'=>100,'violation'=>'NONE']]],$csrf);
    reviewHttpCheck($made['status']===200&&($made['json']['ok']??false),'Saved custom model is created through the real API');$model=$made['json']['model'];
    $created=reviewHttpTrade($model,'2026-01-06T10:00:00','2.50');reviewHttpCheck($created['status']===200&&$created['json']['trade']['execution_score']===85,'Original trade uploads and scores without changing existing plan penalty');$trade=$created['json']['trade'];$tradeId=$trade['id'];
    $other=reviewHttpTrade($model,'2026-01-06T12:00:00','0.00');reviewHttpCheck($other['status']===200,'Second isolated trade supports ownership checks');$otherId=$other['json']['trade']['id'];
    $initial=reviewHttpJson('/api.php?action=evidence&trade_id='.$tradeId)['json'];reviewHttpCheck(count($initial['items'])===1&&$initial['items'][0]['id']===0&&$initial['items'][0]['is_legacy'],'Existing source chart appears as read-only virtual evidence');
    reviewHttpCheck($initial['missing_stages']===['PLAN','MANAGEMENT','EXIT'],'Timeline reports missing stages without inventing evidence');
    reviewHttpCheck(reviewHttpJson('/api.php?action=evidence_save',['trade_id'=>$tradeId,'stage'=>'PLAN','occurred_at'=>'2026-01-06T09:00:00','source_type'=>'LINK','tv_url'=>'https://www.tradingview.com/x/abc/'],null)['status']===419,'CSRF required before screenshot processing');
    $bad=reviewHttpJson('/api.php?action=evidence_save',['trade_id'=>$tradeId,'stage'=>'PLAN','occurred_at'=>'2026-01-06T09:00:00','source_type'=>'LINK','tv_url'=>'https://127.0.0.1/chart.png'],$csrf);
    reviewHttpCheck($bad['status']===422&&(int)reviewHttpScalar($pdo,'SELECT COUNT(*) FROM trade_evidence')===0,'Invalid remote URL cannot create evidence');
    foreach(['PLAN'=>'09:00:00','MANAGEMENT'=>'10:20:00','EXIT'=>'11:00:00']as$stage=>$time){$added=reviewHttpEvidence($tradeId,$stage,'2026-01-06T'.$time);reviewHttpCheck($added['status']===200&&$added['json']['stage_counts'][$stage]===1,'Actual multipart screenshot archives '.$stage.' evidence');}
    $state=$added['json'];reviewHttpCheck(count($state['items'])===4&&$state['missing_stages']===[],'Four-stage timeline preserves the source chart');
    $entry=array_values(array_filter($state['items'],static fn(array$item):bool=>$item['stage']==='PLAN'))[0];
    $served=reviewHttpRequest('/'.$entry['local_image_path']);reviewHttpCheck($served['status']===200&&$served['body']===file_get_contents($fixture),'Evidence image is served byte-for-byte from isolated archive');
    $cross=reviewHttpJson('/api.php?action=evidence_delete',['trade_id'=>$otherId,'id'=>$entry['id']],$csrf);reviewHttpCheck($cross['status']===422&&is_file($runtime.'/'.$entry['local_image_path']),'Wrong-trade deletion preserves record and image');
    $report=reviewHttpJson('/api.php?action=evidence_review',['trade_id'=>$tradeId,'language'=>'en'],$csrf);
    reviewHttpCheck($report['status']===200&&$report['json']['review']['status']==='LOCAL'&&$report['json']['review']['checks']===['custom'=>'UNKNOWN']&&!$report['json']['review']['is_stale'],'Empty API key stores model-specific local review without invented visual verdicts');
    reviewHttpCheck(str_contains($report['json']['review']['analysis'],'Local evidence check completed')&&(int)reviewHttpScalar($pdo,'SELECT execution_score FROM trades WHERE id=:id',['id'=>$tradeId])===85,'English review persists independently from original execution score');
    $link=reviewHttpJson('/api.php?action=evidence_save',['trade_id'=>$tradeId,'stage'=>'ENTRY','occurred_at'=>'2026-01-06T10:00:30','source_type'=>'LINK','tv_url'=>'https://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/','notes'=>'Exact public chart URL regression.'],$csrf);
    reviewHttpCheck($link['status']===200&&count($link['json']['items'])===5&&$link['json']['review']['is_stale'],'Published TradingView URL adds evidence and marks old report stale');
    $linked=array_values(array_filter($link['json']['items'],static fn(array$item):bool=>($item['tv_url']??'')==='https://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/'))[0];$size=getimagesize($runtime.'/'.$linked['local_image_path']);
    reviewHttpCheck($size[0]===1829&&$size[1]===998,'Evidence URL archives the full original 1829 by 998 chart');
    reviewHttpJson('/api.php?action=evidence_review',['trade_id'=>$tradeId,'language'=>'zh-CN'],$csrf);
    $delete=reviewHttpJson('/api.php?action=evidence_delete',['trade_id'=>$tradeId,'id'=>$entry['id']],$csrf);
    reviewHttpCheck($delete['status']===200&&$delete['json']['review']['is_stale']&&!is_file($runtime.'/'.$entry['local_image_path']),'Deleting own evidence removes only its generated file and invalidates report');
    reviewHttpCheck(is_file($runtime.'/'.$trade['local_image_path']),'Original trade screenshot remains intact after evidence deletion');
    reviewHttpEvidence($tradeId,'PLAN','2026-01-06T09:00:00');reviewHttpJson('/api.php?action=evidence_review',['trade_id'=>$tradeId,'language'=>'en'],$csrf);
    $pending=reviewHttpJson('/api/import_trades.php',['trades'=>[['external_ticket_id'=>'REVIEW-PENDING-1','import_source'=>'mt5','symbol'=>'XAUUSD','direction'=>'SELL','open_time'=>'2026-01-07 14:00:00','close_time'=>'2026-01-07 14:30:00','entry_price'=>'2000.000000','close_price'=>'2001.000000','r_multiple'=>'-1.00']]],$csrf);
    reviewHttpCheck($pending['status']===200&&$pending['json']['imported_count']===1,'Imported pending order is available for weekly audit coverage');
    $weekly=reviewHttpJson('/api.php?action=weekly_review&date=2026-01-07');$week=$weekly['json'];
    reviewHttpCheck($weekly['status']===200&&$week['week']['start']==='2026-01-05'&&$week['week']['end']==='2026-01-11'&&count($week['daily'])===7,'Weekly API normalizes selected date to local Monday-Sunday');
    reviewHttpCheck($week['stats']['trade_count']===3&&$week['stats']['pending_count']===1&&$week['stats']['audited_count']===2&&$week['stats']['average_score']==85&&$week['stats']['total_r']==1.5,'Weekly R includes pending outcome while execution averages exclude pending score');
    reviewHttpCheck($week['comparison']['has_previous']===false&&$week['comparison']['total_r_change']===null,'Missing previous-week baseline is represented as unknown, not zero');
    reviewHttpCheck(!str_contains($weekly['body'],'net_pnl')&&!preg_match('/\"(?:Profit|Commission|Swap|net_amount)\"/',$weekly['body']),'Weekly response excludes currency amount fields');
    $notes=['week_start'=>'2026-01-07','wins'=>'Kept evidence for each decision.','lessons'=>'Review unknown facts without guessing.','next_week_focus'=>'Save stop-change evidence.','action_plan'=>'Capture before and after each adjustment.'];
    reviewHttpCheck(reviewHttpJson('/api.php?action=weekly_review_save',$notes,null)['status']===419,'Weekly notes require CSRF');
    $saved=reviewHttpJson('/api.php?action=weekly_review_save',$notes,$csrf);reviewHttpCheck($saved['status']===200&&$saved['json']['review']['week_start']==='2026-01-05'&&$saved['json']['review']['next_week_focus']===$notes['next_week_focus'],'Weekly reflection saves under normalized Monday key');
    $notes['week_start']='2026-01-09';$notes['lessons']='Updated reflection, same week.';$again=reviewHttpJson('/api.php?action=weekly_review_save',$notes,$csrf);
    reviewHttpCheck($again['status']===200&&$again['json']['review']['lessons']===$notes['lessons']&&(int)reviewHttpScalar($pdo,'SELECT COUNT(*) FROM weekly_reviews')===1,'Saving another date in same week updates one review row');
    $baseline=reviewHttpTrade($model,'2025-12-30T10:00:00','0.00');reviewHttpCheck($baseline['status']===200,'A real zero-R previous-week baseline is recorded in isolated fixture');
    $week=reviewHttpJson('/api.php?action=weekly_review&date=2026-01-07')['json'];reviewHttpCheck($week['comparison']['has_previous']&&$week['comparison']['previous']['total_r']==0&&$week['comparison']['total_r_change']==1.5,'Existing zero-R baseline remains distinct from missing baseline');
    reviewHttpCheck((int)reviewHttpScalar($pdo,'SELECT COUNT(*) FROM trades WHERE net_pnl IS NOT NULL')===0,'No currency amounts were persisted by evidence or weekly workflow');
    reviewHttpCheck((int)reviewHttpScalar($admin,'SELECT COUNT(*) FROM execution_journal_preview.trades')===$previewCount,'Personal preview journal remains unchanged');
    echo "All $checks review HTTP checks passed. Fixture kept in ".REVIEW_HTTP_DATABASE." and tests/runtime/review-http; server stopped.\n";
}finally{
    if(is_resource($server)){proc_terminate($server);proc_close($server);}
    if(is_file($cookies))unlink($cookies);
}
