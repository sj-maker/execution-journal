<?php
declare(strict_types=1);

// Pure checks run without MySQL. Add --database for isolated integration checks.
defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', 33079);
defined('DB_NAME') || define('DB_NAME', 'execution_journal_session_pure_test');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');
defined('OPENAI_API_KEY') || define('OPENAI_API_KEY', '');
require_once dirname(__DIR__) . '/lib/journal.php';
require_once dirname(__DIR__) . '/lib/session_plans.php';

$sessionPlanChecks = 0;
function sessionPlanAssert(bool $condition, string $label): void
{
    global $sessionPlanChecks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    $sessionPlanChecks++;
}
function sessionPlanReject(callable $action, string $label, string $class = InvalidArgumentException::class): void
{
    try { $action(); } catch (Throwable $error) {
        if (!$error instanceof $class) throw $error;
        sessionPlanAssert(true, $label);
        return;
    }
    sessionPlanAssert(false, $label);
}
function sessionPlanFixture(string $date): array
{
    return [
        'trade_date'=>$date, 'target_session'=>['NY AM','London','NY AM'],
        'mental_state'=>'冷静专注', 'watchlist_pairs'=>['EURUSD','NAS100'],
        'htf_bias'=>'Bullish', 'liquidity_targets'=>'用户自己的盘前观察与预期。',
        'pre_chart_url'=>'', 'max_daily_loss_r'=>'-2.00', 'max_trades_limit'=>2,
    ];
}

sessionPlanAssert(sessionPlanDate('2024-02-29')==='2024-02-29', 'Leap-day date accepted');
foreach (['2023-02-29','2024-13-01','2024-01-32','2024-2-01','0999-01-01','2024-01-01 00:00:00'] as $date) {
    sessionPlanReject(fn()=>sessionPlanDate($date), 'Invalid date rejected: '.$date);
}
sessionPlanReject(fn()=>sessionPlanDate(null), 'Missing date rejected');
sessionPlanAssert(sessionDayBounds('2024-12-31')===['2024-12-31 00:00:00','2025-01-01 00:00:00'], 'Day bounds cross year at next midnight');
sessionPlanAssert(sessionDayBounds('2024-02-29')===['2024-02-29 00:00:00','2024-03-01 00:00:00'], 'Day bounds handle leap day');
$valid = validateSessionPlan(sessionPlanFixture('2024-01-01'));
sessionPlanAssert($valid['target_session']==='London,NY AM' && $valid['watchlist_pairs']==='NAS100,EURUSD', 'Selections normalize order and remove duplicates');
sessionPlanAssert($valid['news_alert']==='无重大新闻' && $valid['pre_chart_url']===null, 'Defaults retain no-news status and absent chart');
sessionPlanAssert($valid['max_daily_loss_r']==='-2.00' && $valid['max_trades_limit']===2, 'Risk values normalize to exact cents and integer cap');
foreach ([['target_session'=>[]],['target_session'=>['Invalid']],['watchlist_pairs'=>['UNKNOWN']],['mental_state'=>'猜测'],['htf_bias'=>'Buy'],['news_alert'=>'other'],['max_daily_loss_r'=>'0'],['max_daily_loss_r'=>'2'],['max_daily_loss_r'=>'-2.001'],['max_trades_limit'=>0],['max_trades_limit'=>256],['liquidity_targets'=>''],['pre_chart_url'=>'https://example.com/chart.png']] as $changes) {
    sessionPlanReject(fn()=>validateSessionPlan(array_replace(sessionPlanFixture('2024-01-01'),$changes)), 'Invalid plan value rejected: '.array_key_first($changes));
}
$comma = sessionPlanFixture('2024-01-01'); $comma['target_session']='NY PM, London';
sessionPlanAssert(validateSessionPlan($comma)['target_session']==='London,NY PM', 'Comma-separated session choices accepted');

$day='2024-01-01';
$calm=static fn(float $r=0,int $score=100):array=>['r_multiple'=>$r,'execution_score'=>$score,'emotion_tag'=>'CALM','behavior'=>['fomo'=>false,'revenge'=>false],'session_plan_id'=>null,'aligned_with_bias'=>1];
$locked=['is_locked'=>1,'max_daily_loss_r'=>-2.0,'max_trades_limit'=>2];
$draft=$locked; $draft['is_locked']=0;
sessionPlanAssert(!sessionRisk([$calm(-2)],null,$day)['triggered'], 'Loss threshold alone does not invent an absent plan');
sessionPlanAssert(!sessionRisk([$calm(-2),$calm(0)],$draft,$day)['triggered'], 'Draft plan does not activate its loss or count red lines');
sessionPlanAssert(sessionRisk([$calm(-2)],$locked,$day)['triggered'], 'Exact loss red line activates locked-plan alert');
sessionPlanAssert(sessionRisk([$calm(),$calm()],$locked,$day)['triggered'], 'Exact trade cap activates locked-plan alert');
sessionPlanAssert(!sessionRisk([$calm(0,60),$calm(0,60)],null,$day)['triggered'], 'Sixty-point boundary is outside consecutive-low-score alert');
sessionPlanAssert(sessionRisk([$calm(0,59),$calm(0,59)],null,$day)['triggered'], 'Two low execution scores trigger without a locked plan');
sessionPlanAssert(!sessionRisk([$calm(0,59),$calm(0,60)],null,$day)['triggered'], 'One low execution score does not trigger consecutive rule');
$fomo=$calm();$fomo['emotion_tag']='FOMO_CHASE';
$revenge=$calm();$revenge['behavior']['revenge']=true;
sessionPlanAssert(sessionRisk([$fomo,$revenge],null,$day)['triggered'], 'Mixed FOMO and revenge pair triggers independent of locked plan');
sessionPlanAssert(!sessionRisk([$calm(),$fomo,$revenge],null,$day)['triggered'], 'Older behavior flags do not replace the most recent two trades');
$decimalPlan=['is_locked'=>1,'max_daily_loss_r'=>-0.3,'max_trades_limit'=>10];
sessionPlanAssert(sessionRisk([$calm(-0.1),$calm(-0.2)],$decimalPlan,$day)['triggered'], 'Decimal R totals use integer cents at exact threshold');
$linkedGood=$calm();$linkedGood['session_plan_id']=1;
$linkedBad=$linkedGood;$linkedBad['aligned_with_bias']=0;
$alignment=sessionRisk([$linkedGood,$linkedBad,$calm()],null,$day);
sessionPlanAssert($alignment['aligned_percent']===50.0 && $alignment['linked_trade_count']===2, 'Alignment percentage excludes trades with no plan link');

$customTrade=[
    'model_snapshot'=>['name'=>'Custom test','version'=>1,'rules'=>[['id'=>'custom_rule','label'=>'User criterion','description'=>'','weight'=>100,'violation'=>'NONE']]],
    'self_checks'=>['custom_rule'=>1], 'self_emotion_tag'=>'CALM',
];
sessionPlanAssert(scoreTrade($customTrade)['score']===100, 'Absent saved plan penalty does not alter historical scoring');
foreach ([10=>90,15=>85,25=>75] as $penalty=>$expected) {
    sessionPlanAssert(scoreTrade($customTrade+['plan_penalty_points'=>$penalty])['score']===$expected, 'Saved plan penalty subtracts exactly '.$penalty.' once');
}
$alreadyScored=$customTrade+['plan_penalty_points'=>15,'execution_score'=>85];
sessionPlanAssert(scoreTrade($alreadyScored)['score']===85 && scoreTrade($alreadyScored)['base_score']===100, 'Re-scoring ignores cached final score and retains one saved deduction');
$failed=$customTrade;$failed['self_checks']['custom_rule']=0;$failed['plan_penalty_points']=25;
sessionPlanAssert(scoreTrade($failed)['score']===0, 'Plan deductions clamp zero instead of producing negative score');
$legacy=array_fill_keys(SOP_FLAGS,1)+['self_emotion_tag'=>'CALM','plan_penalty_points'=>0];
sessionPlanAssert(scoreTrade($legacy)['score']===100, 'Zero-default legacy trades retain original perfect score');

if (!in_array('--database', $argv ?? [], true)) {
    echo "PASS: $sessionPlanChecks Session Plan pure checks. No database required.\n";
    exit;
}

// This fixed database is deliberately different from all preview/user databases.
if (DB_NAME !== 'execution_journal_session_pure_test' || DB_PORT !== 33079) throw new RuntimeException('Refusing non-test database configuration.');
$admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$admin->prepare('CREATE DATABASE IF NOT EXISTS execution_journal_session_pure_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
$pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname=execution_journal_session_pure_test;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$setup=file_get_contents(dirname(__DIR__).'/setup.sql');
foreach (['~CREATE TABLE IF NOT EXISTS session_plans \([\s\S]+?\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;~','~CREATE TABLE IF NOT EXISTS trades \([\s\S]+?\) ENGINE=InnoDB;~'] as $pattern) {
    if (!preg_match($pattern,$setup,$match)) throw new RuntimeException('Missing test schema in setup.sql');
    $pdo->prepare($match[0])->execute();
}
function insertSessionGatePlan(PDO $pdo,string $date,int $cap=2,float $loss=-2.0,string $bias='Bullish',bool $locked=true):int
{
    $query=$pdo->prepare('INSERT INTO session_plans (trade_date,target_session,mental_state,watchlist_pairs,htf_bias,liquidity_targets,max_daily_loss_r,max_trades_limit,is_locked) VALUES (:trade_date,:target_session,:mental_state,:watchlist_pairs,:htf_bias,:liquidity_targets,:loss,:cap,:locked)');
    $query->execute(['trade_date'=>$date,'target_session'=>'London','mental_state'=>'正常','watchlist_pairs'=>'NAS100','htf_bias'=>$bias,'liquidity_targets'=>'isolated test','loss'=>$loss,'cap'=>$cap,'locked'=>(int)$locked]);
    return (int)$pdo->lastInsertId();
}
function insertSessionGateTrade(PDO $pdo,string $time,float $r=1.0):void
{
    $query=$pdo->prepare('INSERT INTO trades (symbol,direction,trade_time,r_multiple,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes) VALUES (:symbol,:direction,:time,:r,:url,:image,1,1,1,1,:emotion,:self_emotion,100,:analysis,:notes)');
    $query->execute(['symbol'=>'TEST','direction'=>'BUY','time'=>$time,'r'=>$r,'url'=>'','image'=>'assets/demo-chart.svg','emotion'=>'CALM','self_emotion'=>'CALM','analysis'=>'isolated test','notes'=>'isolated session gate test']);
}
function sessionGate(PDO $pdo,string $date,string $direction='BUY',int $aligned=1):array
{
    return sessionTradeGate($pdo,['trade_time'=>$date.' 12:00:00','direction'=>$direction],['aligned_with_bias'=>$aligned]);
}

$pdo->beginTransaction();
try {
    sessionPlanAssert(sessionGate($pdo,'2001-01-01')['plan_penalty_points']===15, 'No-plan trade is penalized 15 at insert gate');
    insertSessionGatePlan($pdo,'2001-01-02',2,-2,'Bullish',false);
    $unlocked=sessionGate($pdo,'2001-01-02');
    sessionPlanAssert($unlocked['session_plan_id']===null && $unlocked['plan_penalty_points']===15, 'Unlocked draft is treated as no locked plan');
    $id=insertSessionGatePlan($pdo,'2001-01-03');
    sessionPlanAssert(sessionGate($pdo,'2001-01-03')['session_plan_id']===$id && sessionGate($pdo,'2001-01-03')['plan_penalty_points']===0, 'Locked matching plan links trade without penalty');
    $opposite=sessionGate($pdo,'2001-01-03','SELL',1);
    sessionPlanAssert($opposite['aligned_with_bias']===0 && $opposite['plan_penalty_points']===10, 'Server rejects claimed alignment for opposite direction');
    sessionPlanAssert(sessionGate($pdo,'2001-01-03','BUY',0)['plan_penalty_points']===10, 'Unchecked alignment loses 10 even with matching direction');
    insertSessionGateTrade($pdo,'2001-01-03 09:00:00');
    sessionPlanAssert(sessionGate($pdo,'2001-01-03')['plan_penalty_points']===0, 'Cap-th trade is permitted when prior count is cap minus one');
    insertSessionGateTrade($pdo,'2001-01-03 10:00:00');
    sessionPlanAssert(sessionGate($pdo,'2001-01-03')['plan_penalty_points']===15, 'Cap-plus-one trade receives one 15-point penalty');
    sessionPlanAssert(sessionGate($pdo,'2001-01-03','SELL',1)['plan_penalty_points']===25, 'Opposite bias and prior cap violation stack 10 plus 15');
    insertSessionGatePlan($pdo,'2001-01-04',9);
    insertSessionGateTrade($pdo,'2001-01-04 09:00:00',-1);
    sessionPlanAssert(sessionGate($pdo,'2001-01-04')['plan_penalty_points']===0, 'Trade that will breach loss limit is judged on prior realized R');
    insertSessionGateTrade($pdo,'2001-01-04 10:00:00',-1);
    sessionPlanAssert(sessionGate($pdo,'2001-01-04')['plan_penalty_points']===15, 'Next trade after exact loss threshold receives 15');
    insertSessionGatePlan($pdo,'2001-01-05');
    insertSessionGateTrade($pdo,'2001-01-05 09:00:00',-1);insertSessionGateTrade($pdo,'2001-01-05 10:00:00',-1);
    sessionPlanAssert(sessionGate($pdo,'2001-01-05')['plan_penalty_points']===15, 'Count and loss breaches share one 15-point penalty');
    insertSessionGatePlan($pdo,'2001-01-06',1);
    insertSessionGateTrade($pdo,'2001-01-05 23:59:59',-3);insertSessionGateTrade($pdo,'2001-01-07 00:00:00',-3);
    sessionPlanAssert(sessionGate($pdo,'2001-01-06')['plan_penalty_points']===0, 'Risk gate excludes previous-day and next-midnight trades');
    insertSessionGateTrade($pdo,'2001-01-06 23:59:59');
    sessionPlanAssert(count(sessionDayTrades($pdo,'2001-01-06'))===1 && sessionGate($pdo,'2001-01-06')['plan_penalty_points']===15, 'Session day includes final second and excludes next midnight');
} finally { $pdo->rollBack(); }

$savedPlanId=null;
try {
    $plan=saveSessionPlan($pdo,sessionPlanFixture('2001-03-01'));$savedPlanId=$plan['id'];
    sessionPlanAssert($plan['is_locked']===0, 'Saved plan starts as an editable draft');
    $lockedPlan=lockSessionPlan($pdo,['trade_date'=>'2001-03-01']);
    sessionPlanAssert($lockedPlan['is_locked']===1 && $lockedPlan['locked_at']!==null, 'Lock sets immutable draft state and timestamp');
    $changed=sessionPlanFixture('2001-03-01');$changed['htf_bias']='Bearish';
    sessionPlanReject(fn()=>saveSessionPlan($pdo,$changed), 'Locked plan cannot change through backend save', SessionPlanLockedException::class);
    sessionPlanAssert(findSessionPlan($pdo,'2001-03-01')['htf_bias']==='Bullish', 'Rejected locked update preserves original bias');
    $review=reviewSessionPlan($pdo,['trade_date'=>'2001-03-01','followed_plan'=>'Partial','session_score'=>88,'post_review_notes'=>'复盘可写，盘前不可改。']);
    sessionPlanAssert($review['session_score']===88 && $review['followed_plan']==='Partial' && $review['htf_bias']==='Bullish' && $review['is_locked']===1, 'Post-review remains writable without changing locked pre-plan');
    sessionPlanReject(fn()=>reviewSessionPlan($pdo,['trade_date'=>'2001-03-01','followed_plan'=>'Full','session_score'=>101]), 'Post-review score above 100 rejected');
} finally {
    if ($savedPlanId!==null) {
        $delete=$pdo->prepare('DELETE FROM session_plans WHERE id=:id AND trade_date=:date');
        $delete->execute(['id'=>$savedPlanId,'date'=>'2001-03-01']);
    }
}
echo "PASS: $sessionPlanChecks Session Plan pure and isolated database checks. Test fixtures rolled back or removed.\n";
