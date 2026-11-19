<?php
declare(strict_types=1);

/** Actual HTTP regressions. Fixed isolated DB must start empty; no reset/delete flag. */
if (PHP_SAPI!=='cli' || !in_array('--write-test-data',$argv,true)) {
    fwrite(STDERR,"php tests/post_mental_http.php --write-test-data\n");exit(2);
}
const MENTAL_HTTP_DATABASE='execution_journal_post_mental_test';
const MENTAL_HTTP_BASE='http://127.0.0.1:8033';
$root=dirname(__DIR__);$runtime=__DIR__.'/runtime/post-mental-http';$checks=0;$server=null;$csrf='';
if (!is_dir($runtime)) mkdir($runtime,0750,true);
$cookies=$runtime.'/cookies.txt';$fixture=$runtime.'/isolated-chart.png';
function mentalHttpCheck(bool $condition,string $label):void {
    global $checks;if (!$condition) throw new RuntimeException('FAIL: '.$label);$checks++;echo 'PASS: '.$label."\n";
}
function mentalHttpRequest(string $path,?array $body=null,?string $token=null,bool $multipart=false):array {
    global $cookies;
    $curl=curl_init(MENTAL_HTTP_BASE.$path);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>65,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_PROXY=>'',CURLOPT_COOKIEFILE=>$cookies,CURLOPT_COOKIEJAR=>$cookies]);
    if ($body!==null) {
        $headers=['X-CSRF-Token: '.($token??'')];if (!$multipart)$headers[]='Content-Type: application/json';
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_POSTFIELDS=>$multipart?$body:json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }
    $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
    if ($body===false) throw new RuntimeException('HTTP transport: '.$error);
    return ['status'=>$status,'body'=>$body];
}
function mentalHttpJson(string $path,?array $body=null,?string $token=null,bool $multipart=false):array {
    $result=mentalHttpRequest($path,$body,$token,$multipart);$result['json']=json_decode($result['body'],true,64,JSON_THROW_ON_ERROR);return $result;
}
function mentalHttpScalar(PDO $pdo,string $sql,array $params=[]):mixed {
    $query=$pdo->prepare($sql);$query->execute($params);return $query->fetchColumn();
}
function mentalHttpRow(PDO $pdo,int $id):array {
    $query=$pdo->prepare('SELECT * FROM trades WHERE id=:id');$query->execute(['id'=>$id]);return $query->fetch()?:throw new RuntimeException('Missing fixture trade');
}
function mentalHttpStable(array $row):array {
    return array_intersect_key($row,array_flip(['id','symbol','direction','trade_time','r_multiple','execution_score','emotion_tag','self_emotion_tag','model_id','model_snapshot','self_checks','ai_analysis','ai_checks','ai_status','plan_penalty_points','plan_violation_tags']));
}
function mentalHttpMigration(PDO $pdo):void {
    global $root;
    $sql=file_get_contents($root.'/migrations/add_post_trade_mental.sql');
    $sql=preg_replace('/^USE\s+[^;]+;/mi','USE '.MENTAL_HTTP_DATABASE.';',$sql);
    if (str_contains(strtoupper($sql),'DELIMITER')) throw new RuntimeException('Migration format changed; update the SQL migration test before claiming coverage.');
    $sql=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$sql);
    foreach (explode(';',$sql) as $statement) if (trim($statement)!=='')$pdo->prepare($statement)->execute();
}
try {
    $socket=@fsockopen('127.0.0.1',8033,$errno,$error,.2);if($socket){fclose($socket);throw new RuntimeException('Port 8033 is occupied. No service was replaced.');}
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
    $admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
    $preview=$admin->prepare('SELECT id,r_multiple,execution_score FROM execution_journal_preview.trades ORDER BY id');$preview->execute();$previewHash=hash('sha256',json_encode($preview->fetchAll(),JSON_THROW_ON_ERROR));
    $admin->prepare('CREATE DATABASE IF NOT EXISTS execution_journal_post_mental_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
    $pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.MENTAL_HTTP_DATABASE.';charset=utf8mb4','root','',$options);
    mentalHttpCheck((int)mentalHttpScalar($pdo,'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'Dedicated fixture database starts empty');
    $schema=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS '.MENTAL_HTTP_DATABASE,'USE '.MENTAL_HTTP_DATABASE.';'],file_get_contents($root.'/setup.sql'));
    $schema=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$schema);foreach(explode(';',$schema)as$sql)if(trim($sql)!=='')$pdo->prepare($sql)->execute();
    mentalHttpCheck((int)mentalHttpScalar($pdo,'SELECT COUNT(*) FROM trades')===0,'Initialization still contains no demo trades');
    $image=imagecreatetruecolor(640,360);$bg=imagecolorallocate($image,20,23,29);$text=imagecolorallocate($image,180,200,210);$green=imagecolorallocate($image,35,190,145);imagefill($image,0,0,$bg);imagestring($image,4,20,20,'ISOLATED POST-TRADE TEST - NOT A REAL TRADE',$text);
    for($n=0;$n<18;$n++){$x=30+$n*31;$y=260-$n*7;imageline($image,$x,$y-15,$x,$y+20,$green);imagefilledrectangle($image,$x-4,$y-6,$x+4,$y+10,$green);}imagepng($image,$fixture);imagedestroy($image);
    $server=proc_open([PHP_BINARY,'-d','xdebug.mode=off','-S','127.0.0.1:8033',__DIR__.'/post-mental-router.php'],[0=>['pipe','r'],1=>['file',$runtime.'/server.out.log','a'],2=>['file',$runtime.'/server.err.log','a']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($server))throw new RuntimeException('Unable to start fixture server.');fclose($pipes[0]);$ready=false;
    for($n=0;$n<50;$n++){$socket=@fsockopen('127.0.0.1',8033,$errno,$error,.2);if($socket){fclose($socket);$ready=true;break;}usleep(100000);}
    mentalHttpCheck($ready,'Isolated local HTTP deployment starts');
    $page=mentalHttpRequest('/');mentalHttpCheck($page['status']===200&&preg_match('/name="csrf-token" content="([a-f0-9]+)"/',$page['body'],$match)===1,'Shared page creates session and CSRF token');$csrf=$match[1];
    mentalHttpCheck(mentalHttpJson('/api.php?action=post_trade_mental')['status']===405,'Mental-state writes reject GET');
    mentalHttpCheck(mentalHttpJson('/api.php?action=post_trade_mental',['id'=>1,'post_trade_emotion'=>'REGRET','post_trade_notes'=>'No token'])['status']===419,'Mental-state writes require CSRF');
    $made=mentalHttpJson('/api.php?action=model_save',['name'=>'Post-trade test model','description'=>'Isolated fixture only.','rules'=>[['id'=>'custom','label'=>'User-defined criterion','description'=>'Generic custom condition.','weight'=>100,'violation'=>'NONE']]],$csrf);
    mentalHttpCheck($made['status']===200&&($made['json']['ok']??false),'Custom fixture model saves through API');$model=$made['json']['model'];
    $input=['source_type'=>'UPLOAD','tv_url'=>'','symbol'=>'NAS100','direction'=>'SELL','trade_time'=>'2026-01-06T10:00:00','r_multiple'=>'0.00','emotion_tag'=>'CALM','notes'=>'Isolated post-trade fixture.','model_id'=>(string)$model['id'],'model_version'=>(string)$model['version'],'self_checks'=>'{"custom":1}','post_trade_emotion'=>'REGRET','post_trade_notes'=>'Accepted the BE outcome, but felt regret.','screenshot'=>new CURLFile($fixture,'image/png','chart.png')];
    $created=mentalHttpJson('/tv_import_and_analyze.php',$input,$csrf,true);
    mentalHttpCheck($created['status']===200&&($created['json']['ok']??false),'New trade accepts optional post-trade state and notes');$trade=$created['json']['trade'];$id=(int)$trade['id'];
    mentalHttpCheck($trade['post_trade_emotion']==='REGRET'&&$trade['post_trade_notes']===$input['post_trade_notes'],'New-trade response returns the independently saved mental report');
    $before=mentalHttpRow($pdo,$id);mentalHttpCheck($before['emotion_tag']==='CALM'&&$before['self_emotion_tag']==='CALM'&&$before['execution_score']==85,'Regret after BE does not change entry emotion or score');
    $dashboard=mentalHttpJson('/api.php?action=dashboard')['json'];$found=array_values(array_filter($dashboard['trades'],static fn(array$t):bool=>(int)$t['id']===$id))[0];
    mentalHttpCheck($found['post_trade_emotion']==='REGRET'&&$found['post_trade_notes']===$input['post_trade_notes'],'Dashboard reload returns the saved mental report');
    $sentinel=$pdo->prepare('UPDATE trades SET ai_analysis=:analysis,ai_status=:status,ai_checks=:checks WHERE id=:id');$sentinel->execute(['analysis'=>'Existing audit must remain intact.','status'=>'VERIFIED','checks'=>'{"custom":"PASS"}','id'=>$id]);$before=mentalHttpRow($pdo,$id);
    $saved=mentalHttpJson('/api.php?action=post_trade_mental',['id'=>$id,'post_trade_emotion'=>'FRUSTRATED','post_trade_notes'=>'有些不甘，但接受 0R 保本。'],$csrf);
    mentalHttpCheck($saved['status']===200&&$saved['json']['trade']['post_trade_emotion']==='FRUSTRATED'&&$saved['json']['trade']['post_trade_notes']==='有些不甘，但接受 0R 保本。','Dedicated mental-only action saves Chinese reflections');
    mentalHttpCheck(mentalHttpStable($before)===mentalHttpStable(mentalHttpRow($pdo,$id)),'Mental-only save does not alter R, execution score, entry emotion, model or prior AI audit');
    $old=['id'=>$id,'emotion_tag'=>'CALM','notes'=>'Old client review edit.','self_checks'=>['custom'=>1]];
    $updated=mentalHttpJson('/api.php?action=update',$old,$csrf);
    mentalHttpCheck($updated['status']===200&&$updated['json']['trade']['post_trade_emotion']==='FRUSTRATED'&&$updated['json']['trade']['post_trade_notes']==='有些不甘，但接受 0R 保本。','Older general-review client cannot erase omitted mental fields');
    $snapshot=mentalHttpRow($pdo,$id);
    foreach ([['post_trade_emotion'=>'REVENGE','post_trade_notes'=>'Wrong enum'],['post_trade_emotion'=>[],'post_trade_notes'=>'Wrong type'],['post_trade_emotion'=>'CALM','post_trade_notes'=>str_repeat('x',4001)],['post_trade_emotion'=>'CALM','post_trade_notes'=>[]]] as $bad) {
        $rejected=mentalHttpJson('/api.php?action=post_trade_mental',['id'=>$id]+$bad,$csrf);
        mentalHttpCheck($rejected['status']===422&&mentalHttpRow($pdo,$id)===$snapshot,'Invalid state or reflection is rejected without changing the trade');
    }
    mentalHttpCheck(mentalHttpJson('/api.php?action=post_trade_mental',['id'=>0,'post_trade_emotion'=>'CALM','post_trade_notes'=>'Invalid ID'],$csrf)['status']===422,'Mental action validates trade identifier');
    mentalHttpCheck(mentalHttpJson('/api.php?action=post_trade_mental',['id'=>999999,'post_trade_emotion'=>'CALM','post_trade_notes'=>'Missing trade'],$csrf)['status']===422,'Mental action rejects missing trade');
    $cleared=mentalHttpJson('/api.php?action=post_trade_mental',['id'=>$id,'post_trade_emotion'=>'','post_trade_notes'=>''],$csrf);
    mentalHttpCheck($cleared['status']===200&&$cleared['json']['trade']['post_trade_emotion']===null&&$cleared['json']['trade']['post_trade_notes']==='','User can explicitly clear a report without inventing calm');
    mentalHttpJson('/api.php?action=post_trade_mental',['id'=>$id,'post_trade_emotion'=>'RELIEVED','post_trade_notes'=>'Accepted the planned BE and stopped.'],$csrf);
    $persisted=mentalHttpRow($pdo,$id);mentalHttpMigration($pdo);mentalHttpMigration($pdo);
    mentalHttpCheck(mentalHttpRow($pdo,$id)===$persisted,'Manual migration is repeatable and preserves stored reflections');
    $import=mentalHttpJson('/api/import_trades.php',['trades'=>[['external_ticket_id'=>'MENTAL-TEST-PENDING-1','import_source'=>'mt5','symbol'=>'XAUUSD','direction'=>'BUY','open_time'=>'2026-01-07 11:00:00','close_time'=>'2026-01-07 11:30:00','entry_price'=>'2000.000000','close_price'=>'2000.000000','r_multiple'=>'0.00']]],$csrf);
    mentalHttpCheck($import['status']===200&&$import['json']['imported_count']===1,'Imported pending order is created without assigning feelings');
    $pendingId=(int)mentalHttpScalar($pdo,'SELECT id FROM trades WHERE external_ticket_id=:ticket',['ticket'=>'MENTAL-TEST-PENDING-1']);$pending=mentalHttpRow($pdo,$pendingId);
    mentalHttpCheck($pending['post_trade_emotion']===null&&($pending['post_trade_notes']===null||$pending['post_trade_notes']===''),'Pending import has no fabricated mental state or reflection');
    $audit=$input;$audit['id']=(string)$pendingId;$audit['post_trade_emotion']='TIRED';$audit['post_trade_notes']='Finished trading and rested.';
    $audited=mentalHttpJson('/api.php?action=audit_imported',$audit,$csrf,true);
    mentalHttpCheck($audited['status']===200&&$audited['json']['trade']['audit_status']==='audited'&&$audited['json']['trade']['post_trade_emotion']==='TIRED'&&$audited['json']['trade']['post_trade_notes']===$audit['post_trade_notes'],'Pending audit saves the optional post-trade mental report');
    mentalHttpCheck((int)mentalHttpScalar($pdo,'SELECT COUNT(*) FROM trades WHERE net_pnl IS NOT NULL')===0,'No currency amounts are persisted by mental workflow');
    $preview->execute();mentalHttpCheck(hash('sha256',json_encode($preview->fetchAll(),JSON_THROW_ON_ERROR))===$previewHash,'Personal journal trades and results remain unchanged');
    echo "All $checks post-trade mental HTTP checks passed. Fixtures retained only in ".MENTAL_HTTP_DATABASE." and tests/runtime/post-mental-http. Server stopped.\n";
} finally {
    if (is_resource($server)) {proc_terminate($server);proc_close($server);}
    if (is_file($cookies)) unlink($cookies);
}
