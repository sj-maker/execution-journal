<?php
declare(strict_types=1);

// Pure checks by default. --database writes only a fixed, isolated test database.
define('DB_HOST','127.0.0.1');define('DB_PORT',33079);define('DB_NAME','execution_journal_evidence_test');define('DB_USER','root');define('DB_PASS','');
define('OPENAI_API_KEY','');define('APP_ROOT',__DIR__.'/runtime/evidence-test');define('UPLOAD_DIR',APP_ROOT.'/uploads');
require_once dirname(__DIR__).'/lib/evidence.php';
$checks=0;
function evidenceCheck(bool $condition,string $label):void {global $checks;if(!$condition)throw new RuntimeException('FAIL: '.$label);$checks++;echo 'PASS: '.$label."\n";}
function evidenceReject(callable $call,string $label):void {try{$call();}catch(InvalidArgumentException){evidenceCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
$valid=['trade_id'=>'42','stage'=>'PLAN','occurred_at'=>'2026-01-02T10:00','source_type'=>'LINK','tv_url'=>'https://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/','notes'=>'My own plan.'];
$normalized=normalizeEvidenceInput($valid);
evidenceCheck($normalized['trade_id']===42&&$normalized['occurred_at']==='2026-01-02 10:00:00','Stage, trade ID and declared time normalize');
evidenceCheck($normalized['tv_url']===$valid['tv_url'],'Published chart links remain supported');
$upload=normalizeEvidenceInput(array_replace($valid,['source_type'=>'UPLOAD','tv_url'=>'https://unsafe.test/file']));
evidenceCheck($upload['tv_url']===null,'Uploaded evidence never trusts a supplied path or URL');
foreach (['BEFORE','exit',null,[]] as $stage)evidenceReject(fn()=>normalizeEvidenceInput(array_replace($valid,['stage'=>$stage])),'Reject invalid stage');
foreach (['2026-02-30T12:00','tomorrow','9999-01-01T00:00','1000-01-01T00:00:99'] as $time)evidenceReject(fn()=>normalizeEvidenceInput(array_replace($valid,['occurred_at'=>$time])),'Reject impossible or future timestamps');
foreach (['0','-1','42 OR 1=1',[]] as $id)evidenceReject(fn()=>normalizeEvidenceInput(array_replace($valid,['trade_id'=>$id])),'Reject invalid trade identifiers');
evidenceReject(fn()=>normalizeEvidenceInput(array_replace($valid,['source_type'=>'PATH'])),'Reject arbitrary local file source');
evidenceReject(fn()=>normalizeEvidenceInput(array_replace($valid,['tv_url'=>'https://127.0.0.1/x/a/'])),'Reject private-network chart downloads');
evidenceReject(fn()=>normalizeEvidenceInput(array_replace($valid,['notes'=>str_repeat('x',6001)])),'Bound evidence notes');
foreach (['uploads/../config.php','C:/config.php','uploads/evil.php','assets/chart.png','uploads/%2e%2e/chart.png'] as $path)evidenceCheck(evidenceImageFile($path)===null,'Reject unsafe image path');
$items=[];$id=1;
foreach (EVIDENCE_STAGES as $stage)for($n=0;$n<3;$n++)$items[]=['id'=>$id++,'stage'=>$stage,'occurred_at'=>'2026-01-02 10:0'.$n.':00','notes'=>'Note'];
shuffle($items);$selected=selectEvidenceImages($items);
evidenceCheck(count($selected)===8,'AI takes at most two representative images per stage');
evidenceCheck(array_column($selected,'stage')===['PLAN','PLAN','ENTRY','ENTRY','MANAGEMENT','MANAGEMENT','EXIT','EXIT'],'AI evidence stays in declared stage order');
evidenceCheck($selected[0]['occurred_at']==='2026-01-02 10:00:00'&&$selected[1]['occurred_at']==='2026-01-02 10:02:00','Selection includes earliest and latest per stage');
$summary=evidenceStageSummary([['stage'=>'ENTRY']]);
evidenceCheck($summary['missing_stages']===['PLAN','MANAGEMENT','EXIT']&&$summary['stage_counts']['ENTRY']===1,'Missing evidence stages are explicit');
$trade=['id'=>42,'symbol'=>'NAS100','direction'=>'BUY','trade_time'=>'2026-01-02 10:00:00','r_multiple'=>-1,'notes'=>'','audit_status'=>'audited',
    'model_snapshot'=>['id'=>1,'name'=>'My model','version'=>1,'rules'=>[['id'=>'a','label'=>'User rule','weight'=>100]]],'self_checks'=>['a'=>1]];
$hash=evidenceFingerprint($trade,$items);
evidenceCheck($hash===evidenceFingerprint($trade,$items),'Unchanged inputs keep the review current');
evidenceCheck($hash!==evidenceFingerprint($trade,array_slice($items,1)),'Removing evidence invalidates review');
evidenceCheck($hash!==evidenceFingerprint(array_replace($trade,['self_checks'=>['a'=>0]]),$items),'Changing self-assessment invalidates review');
$local=localEvidenceReview($trade,[['stage'=>'ENTRY']]);
evidenceCheck($local['status']==='LOCAL'&&$local['checks']===['a'=>'UNKNOWN'],'Local fallback never invents visual verdicts');
evidenceCheck(str_contains($local['analysis'],'盘前')&&str_contains($local['analysis'],'原交易执行分保持不变'),'Local report names missing stages and score independence');
$english=localEvidenceReview($trade,[],'en');evidenceCheck(str_contains($english['analysis'],'Missing stages: Planning')&&!preg_match('/\p{Han}/u',$english['analysis']),'Local report honors English preference');
$withoutModel=$trade;unset($withoutModel['model_snapshot']);evidenceCheck(localEvidenceReview($withoutModel,[])['checks']===[],'No saved model means no assumed strategy');
$parsed=parseEvidenceReview('{"checks":{"a":"UNKNOWN"},"report":"Evidence insufficient."}',$trade,2);
evidenceCheck($parsed['status']==='VERIFIED'&&$parsed['image_count']===2,'Strict model-specific AI result includes selected image count');
try {parseEvidenceReview('{"checks":{"other":"PASS"},"report":"No."}',$trade,1);throw new RuntimeException('Unexpected accepted wrong model');}catch(UnexpectedValueException){evidenceCheck(true,'AI cannot substitute another model rule');}
evidenceCheck(analyzeEvidenceTimeline($trade,$items,'en')['status']==='LOCAL','Blank API key falls back without network access');

if (in_array('--database',$argv,true)) {
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
    $admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
    $schema=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS '.DB_NAME,'USE '.DB_NAME.';'],file_get_contents(dirname(__DIR__).'/setup.sql'));
    $schema=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$schema);
    foreach(explode(';',$schema)as$sql)if(trim($sql)!=='')$admin->prepare($sql)->execute();
    $pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.DB_NAME.';charset=utf8mb4','root','',$options);
    ensureEvidenceSchema($pdo);ensureEvidenceSchema($pdo);evidenceCheck(true,'Evidence schema is repeatable and additive');
    $key='evidence_fixture_'.bin2hex(random_bytes(6));$tradeId=null;$pngPath=null;
    if(!is_dir(UPLOAD_DIR))mkdir(UPLOAD_DIR,0750,true);
    try {
        $query=$pdo->prepare('INSERT INTO trades (symbol,direction,trade_time,r_multiple,tv_url,local_image_path,execution_score,ai_analysis,notes,model_snapshot,self_checks,seed_key) VALUES (:symbol,:direction,:time,:r,:url,:path,:score,:analysis,:notes,:model,:checks,:key)');
        $query->execute(['symbol'=>'NAS100','direction'=>'BUY','time'=>'2026-01-02 10:00:00','r'=>'-1.00','url'=>'','path'=>'','score'=>85,'analysis'=>'Isolated test','notes'=>'Isolated test only','model'=>json_encode($trade['model_snapshot']),'checks'=>'{"a":1}','key'=>$key]);
        $tradeId=(int)$pdo->lastInsertId();$state=listTradeEvidence($pdo,$tradeId);
        evidenceCheck($state['items']===[]&&$state['review']===null,'Existing trade starts with no fabricated evidence');
        $image=imagecreatetruecolor(120,120);ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        $pngPath=persistArchivePng($bytes);
        $legacy=$pdo->prepare('UPDATE trades SET local_image_path=:path WHERE id=:id');$legacy->execute(['path'=>$pngPath,'id'=>$tradeId]);
        $state=listTradeEvidence($pdo,$tradeId);
        evidenceCheck(count($state['items'])===1&&$state['items'][0]['is_legacy']===true&&$state['items'][0]['id']===0,'Original chart becomes read-only virtual evidence without copying');
        evidenceReject(fn()=>deleteTradeEvidence($pdo,['trade_id'=>$tradeId,'id'=>0]),'Original chart cannot be deleted through evidence action');
        $reviewed=reviewTradeEvidence($pdo,['trade_id'=>$tradeId,'language'=>'en']);
        evidenceCheck($reviewed['review']['status']==='LOCAL'&&!$reviewed['review']['is_stale'],'Local evidence review persists independently');
        $score=$pdo->prepare('SELECT execution_score FROM trades WHERE id=:id');$score->execute(['id'=>$tradeId]);evidenceCheck((int)$score->fetchColumn()===85,'Review never modifies original execution score');
        $insert=$pdo->prepare('INSERT INTO trade_evidence (trade_id,stage,occurred_at,source_type,tv_url,local_image_path,notes) VALUES (:id,:stage,:time,:source,:url,:path,:notes)');
        $insert->execute(['id'=>$tradeId,'stage'=>'PLAN','time'=>'2026-01-02 09:00:00','source'=>'UPLOAD','url'=>null,'path'=>$pngPath,'notes'=>'Shared path fixture']);$evidenceId=(int)$pdo->lastInsertId();
        evidenceCheck(listTradeEvidence($pdo,$tradeId)['review']['is_stale'],'Adding evidence marks saved review stale');
        evidenceReject(fn()=>deleteTradeEvidence($pdo,['trade_id'=>$tradeId+1,'id'=>$evidenceId]),'Cannot delete evidence through the wrong trade');
        reviewTradeEvidence($pdo,['trade_id'=>$tradeId,'language'=>'zh-CN']);
        $deleted=deleteTradeEvidence($pdo,['trade_id'=>$tradeId,'id'=>$evidenceId]);
        evidenceCheck($deleted['review']['is_stale']&&count($deleted['items'])===1,'Deletion refreshes timeline and marks review stale');
        evidenceCheck(is_file(APP_ROOT.'/'.$pngPath),'Deletion preserves an image still used by original trade');
        $record=normalizeEvidenceInput(array_replace($valid,['trade_id'=>$tradeId]));
        $insert->execute(['id'=>$tradeId,'stage'=>'ENTRY','time'=>$record['occurred_at'],'source'=>'UPLOAD','url'=>null,'path'=>$pngPath,'notes'=>'cascade fixture']);
        $delete=$pdo->prepare('DELETE FROM trades WHERE id=:id AND seed_key=:key');$delete->execute(['id'=>$tradeId,'key'=>$key]);
        $count=$pdo->prepare('SELECT COUNT(*) FROM trade_evidence WHERE trade_id=:id');$count->execute(['id'=>$tradeId]);evidenceCheck((int)$count->fetchColumn()===0,'Evidence foreign key cascades only with its parent trade');
        $count=$pdo->prepare('SELECT COUNT(*) FROM trade_evidence_reviews WHERE trade_id=:id');$count->execute(['id'=>$tradeId]);evidenceCheck((int)$count->fetchColumn()===0,'Independent review follows parent trade lifecycle');
    } finally {
        if($tradeId!==null){$delete=$pdo->prepare('DELETE FROM trades WHERE id=:id AND seed_key=:key');$delete->execute(['id'=>$tradeId,'key'=>$key]);}
        if($pngPath!==null&&($file=evidenceImageFile($pngPath))!==null)unlink($file);
    }
}
echo "All $checks evidence checks passed.".(in_array('--database',$argv,true)?' Isolated DB only.':' No database or network.')."\n";
