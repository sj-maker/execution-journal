<?php
declare(strict_types=1);

// Pure by default. --database writes only to a newly named localhost test DB.
defined('DB_HOST') || define('DB_HOST','127.0.0.1');
defined('DB_PORT') || define('DB_PORT',33079);
defined('DB_NAME') || define('DB_NAME','execution_journal_weekly_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'_test');
defined('DB_USER') || define('DB_USER','root');
defined('DB_PASS') || define('DB_PASS','');
defined('OPENAI_API_KEY') || define('OPENAI_API_KEY','');
require_once dirname(__DIR__).'/lib/journal.php';
require_once dirname(__DIR__).'/lib/weekly_review.php';
require_once dirname(__DIR__).'/lib/weekly_review_schema.php';

$checks=0;
function weeklyAssert(bool $condition,string $message):void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
    $checks++;
}
function weeklyReject(callable $callback,string $message):void
{
    try {$callback();}catch(InvalidArgumentException){weeklyAssert(true,$message);return;}
    weeklyAssert(false,$message);
}
function weeklyFixture(string $time,float $r,int|null $score=100,int $version=1):array
{
    return ['id'=>1,'trade_time'=>$time,'symbol'=>'NAS100','direction'=>'BUY','r_multiple'=>$r,
        'execution_score'=>$score,'audit_status'=>$score===null?'pending':'audited',
        'model_id'=>7,'model_snapshot'=>['id'=>7,'name'=>'My user model','version'=>$version,'rules'=>[
            ['id'=>'entry','label'=>'My entry criterion','description'=>'','weight'=>100,'violation'=>'NONE'],
        ]],'self_checks'=>['entry'=>1],'ai_checks'=>['entry'=>'UNKNOWN'],
        'self_emotion_tag'=>'CALM','time_since_last_loss_mins'=>null,'plan_penalty_points'=>0,
        'session_plan_id'=>null,'aligned_with_bias'=>1,'plan_violation_tags'=>null,
        'net_pnl'=>'999999.99'];
}

$week=weeklyReviewWeek('2026-11-15');
weeklyAssert($week['start']==='2026-11-09'&&$week['end']==='2026-11-15'&&$week['end_exclusive']==='2026-11-16','Sunday belongs to the previous local Monday');
weeklyAssert($week['previous_start']==='2026-11-02'&&$week['next_start']==='2026-11-16','Adjacent weeks use seven calendar days');
weeklyAssert(weeklyReviewWeek('2026-11-09')['start']==='2026-11-09','Monday remains the week start');
weeklyAssert(weeklyReviewWeek('2027-01-03')['start']==='2026-12-28','Week boundary crosses the calendar year');
weeklyAssert(weeklyReviewWeek('2024-02-29')['end']==='2024-03-03','Leap day week is correct');
foreach(['2026-02-29','2026-11-31','2026-1-01','1000-01-01','9999-12-31','2026-11-15T00:00:00',null]as$date)weeklyReject(fn()=>weeklyReviewWeek($date),'Invalid or unrepresentable week date rejected');
$valid=validateWeeklyReview(['date'=>'2026-11-15','wins'=>'  Kept my process.  ','lessons'=>'中文笔记','next_week_focus'=>'One thing','action_plan'=>'Check before entry']);
weeklyAssert($valid['week_start']==='2026-11-09'&&$valid['wins']==='Kept my process.','Saved review normalizes Monday and trims text');
weeklyAssert(validateWeeklyReview(['date'=>'2026-11-15'])['next_week_focus']==='','Empty-week personal reflection is allowed');
weeklyReject(fn()=>validateWeeklyReview(['date'=>'2026-11-15','lessons'=>[]]),'Non-text personal notes rejected');
weeklyReject(fn()=>validateWeeklyReview(['date'=>'2026-11-15','lessons'=>str_repeat('a',8001)]),'Overlong personal notes rejected');
weeklyReject(fn()=>validateWeeklyReview(['date'=>'2026-11-15','lessons'=>"a\0b"]),'NUL bytes rejected');
weeklyReject(fn()=>validateWeeklyReview(['date'=>'2026-11-15','lessons'=>"\xC0\xAF"]),'Malformed UTF-8 rejected');
$empty=weeklyReviewAggregate([],[],'2026-11-15');
weeklyAssert($empty['stats']['trade_count']===0&&$empty['stats']['average_score']===null,'No trades means no invented execution average');
weeklyAssert(count($empty['daily'])===7&&$empty['daily'][6]['date']==='2026-11-15','Empty trend still contains exactly seven dated days');
weeklyAssert($empty['stats']['total_r']===0&&$empty['stats']['win_rate']===null,'Zero activity has 0R and no win-rate sample');
weeklyAssert($empty['insight']['status']==='empty'&&$empty['model_groups']===[],'Empty report has no synthetic groups');

$a=weeklyFixture('2026-11-09 00:00:00',2);
$b=weeklyFixture('2026-11-10 12:30:00',-1);
$c=weeklyFixture('2026-11-11 16:00:00',0,45,2);
$c['self_checks']['entry']=0;$c['self_emotion_tag']='FOMO_CHASE';
$c['plan_violation_tags']='无计划交易(-15分)；无计划交易(-15分)；逆势偏离Bias(-10分)';
$c['session_plan_id']=1;$c['aligned_with_bias']=0;
$d=weeklyFixture('2026-11-15 23:59:59',.1,null);
$d['model_snapshot']=null;$d['model_id']=null;$d['time_since_last_loss_mins']=8;
$trades=[$a,$b,$c,$d,weeklyFixture('2026-11-16 00:00:00',99),weeklyFixture('2026-11-08 23:59:59',88)];
$plans=[['id'=>1,'trade_date'=>'2026-11-09','is_locked'=>1,'followed_plan'=>'Full'],['id'=>2,'trade_date'=>'2026-11-10','is_locked'=>0,'followed_plan'=>null],['id'=>3,'trade_date'=>'2026-11-08','is_locked'=>1,'followed_plan'=>'Full']];
$report=weeklyReviewAggregate($trades,$plans,'2026-11-15');
$stats=$report['stats'];
weeklyAssert($stats['trade_count']===4&&$stats['active_days']===4,'Start inclusive and next Monday exclusive');
weeklyAssert($stats['audited_count']===3&&$stats['pending_count']===1,'Pending and audited samples remain separate');
weeklyAssert($stats['total_r']===1.1,'Pending outcomes count toward R and integer cents avoid drift');
weeklyAssert($stats['average_score']===81.7&&$stats['perfect_count']===2,'Pending order does not count as a zero score');
weeklyAssert($stats['wins']===2&&$stats['losses']===1&&$stats['breakevens']===1,'R outcome buckets include all recorded trades');
weeklyAssert($stats['win_rate']===50.0&&$stats['decided_win_rate']===66.7,'All-trade and decided-trade win rates have explicit different denominators');
$behaviors=array_column($report['behaviors'],null,'key');
weeklyAssert($behaviors['revenge']['count']===1&&$behaviors['fomo']['count']===1,'Revenge and FOMO reflect saved model behavior including pending revenge');
weeklyAssert($behaviors['no_plan']['count']===1&&$behaviors['bias_deviation']['count']===1,'Repeated identical tag on one trade is counted once');
weeklyAssert($behaviors['early_be']['count']===0,'Custom model does not invent legacy early-BE violations');
weeklyAssert(count($report['model_groups'])===3,'Model versions and missing models have distinct groups');
weeklyAssert($report['model_groups'][0]['trade_count']===2&&$report['model_groups'][0]['average_score']===100.0,'Historical model group uses its saved version');
weeklyAssert(count($report['rule_failures'])===1&&$report['rule_failures'][0]['label']==='My entry criterion'&&$report['rule_failures'][0]['failed_count']===1,'Rule omission carries user-supplied rule label');
weeklyAssert($report['rule_failures'][0]['version']===2&&$report['rule_failures'][0]['sample_count']===1,'Rule denominator is restricted to the same model version');
weeklyAssert($report['plan_summary']['plan_count']===2&&$report['plan_summary']['locked_count']===1&&$report['plan_summary']['reviewed_count']===1,'Only current-week plans contribute to plan summary');
weeklyAssert($report['plan_summary']['alignment_percent']===0.0&&$report['plan_summary']['linked_trades']===1,'Bias alignment excludes trades without a saved plan link');
weeklyAssert($report['daily'][6]['total_r']===.1&&$report['daily'][6]['average_score']===null,'Pending-only day preserves its R and unscored status');
weeklyAssert($report['insight']['status']==='pending'&&str_contains($report['insight']['suggested_focus'],'待复盘'),'Pending reviews are first actionable priority');
weeklyAssert(!str_contains(json_encode($report,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'999999.99')&&!array_key_exists('net_pnl',$stats),'Raw compatibility currency is never returned');
$aiFail=$a;$aiFail['ai_checks']['entry']='FAIL';
weeklyAssert(weeklyReviewAggregate([$aiFail],[],'2026-11-15')['rule_failures'][0]['failed_count']===1,'Explicit AI FAIL counts an effective unmet criterion');
$r1=$a;$r1['self_emotion_tag']='REVENGE';$r2=$r1;
weeklyAssert(weeklyReviewAggregate([$r1,$r2],[],'2026-11-15')['insight']['headline']==='优先处理重复违规','Repeated behavior gets a deterministic process focus');
weeklyAssert(weeklyReviewAggregate([$a],[],'2026-11-15')['insight']['status']==='steady','Complete disciplined sample produces steady process report');
if(!in_array('--database',$argv??[],true)){echo "PASS: $checks weekly review pure checks. No database or API key required.\n";exit;}

if(DB_HOST!=='127.0.0.1'||DB_PORT!==33079||!preg_match('/^execution_journal_weekly_[a-zA-Z0-9_]+_test$/D',DB_NAME))throw new RuntimeException('Refusing non-isolated database.');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
$checkDb=$admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=:name');$checkDb->execute(['name'=>DB_NAME]);
weeklyAssert((int)$checkDb->fetchColumn()===0,'Database test refuses to reuse an existing schema');
$admin->prepare('CREATE DATABASE `'.DB_NAME.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
$pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.DB_NAME.';charset=utf8mb4','root','',$options);
$schema=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS `'.DB_NAME.'`','USE `'.DB_NAME.'`;'],file_get_contents(dirname(__DIR__).'/setup.sql'));
$schema=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$schema);
foreach(explode(';',$schema)as$sql)if(trim($sql)!=='')$pdo->prepare($sql)->execute();
ensureWeeklyReviewSchema($pdo);
$migration=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',file_get_contents(dirname(__DIR__).'/migrations/add_weekly_reviews.sql'));
foreach(explode(';',$migration)as$sql)if(trim($sql)!=='')$pdo->prepare($sql)->execute();
$emptyState=weeklyReviewState($pdo,'2026-11-15');
weeklyAssert(!$emptyState['comparison']['has_previous']&&$emptyState['comparison']['total_r_change']===null,'Missing previous week is not fabricated as a comparison');
$saved=saveWeeklyReview($pdo,$valid);
weeklyAssert($saved['wins']==='Kept my process.'&&$saved['week_start']==='2026-11-09','Review persists to canonical Monday');
$again=saveWeeklyReview($pdo,array_replace($valid,['wins'=>'Updated only in test']));
$count=$pdo->prepare('SELECT COUNT(*) FROM weekly_reviews');$count->execute();
weeklyAssert((int)$count->fetchColumn()===1&&$again['wins']==='Updated only in test','Saving same week updates one row');
$insert=$pdo->prepare('INSERT INTO trades (symbol,direction,trade_time,r_multiple,tv_url,local_image_path,execution_score,ai_analysis,notes,model_snapshot,self_checks,ai_checks,self_emotion_tag,audit_status) VALUES (:symbol,:direction,:trade_time,:r_multiple,:tv_url,:local_image_path,:execution_score,:ai_analysis,:notes,:model_snapshot,:self_checks,:ai_checks,:self_emotion_tag,:audit_status)');
foreach([$a,$b,weeklyFixture('2026-11-02 12:00:00',0,80)]as$t)$insert->execute(['symbol'=>$t['symbol'],'direction'=>$t['direction'],'trade_time'=>$t['trade_time'],'r_multiple'=>$t['r_multiple'],'tv_url'=>'','local_image_path'=>'','execution_score'=>$t['execution_score'],'ai_analysis'=>'isolated test','notes'=>'isolated test','model_snapshot'=>json_encode($t['model_snapshot'],JSON_THROW_ON_ERROR),'self_checks'=>json_encode($t['self_checks'],JSON_THROW_ON_ERROR),'ai_checks'=>json_encode($t['ai_checks'],JSON_THROW_ON_ERROR),'self_emotion_tag'=>$t['self_emotion_tag'],'audit_status'=>$t['audit_status']]);
$state=weeklyReviewState($pdo,'2026-11-15');
weeklyAssert($state['stats']['trade_count']===2&&$state['stats']['total_r']===1,'Real range query selects only current-week trades');
weeklyAssert($state['comparison']['has_previous']&&$state['comparison']['previous']['total_r']===0,'Real 0R previous sample remains a valid baseline');
weeklyAssert($state['comparison']['total_r_change']===1.0&&$state['comparison']['average_score_change']===20.0,'Week comparison uses actual previous score and R totals');
weeklyAssert($state['review']['wins']==='Updated only in test','Saved personal reflection is returned separately from live statistics');
echo "PASS: $checks weekly review checks; isolated database ".DB_NAME." retained for inspection.\n";
