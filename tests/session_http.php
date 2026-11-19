<?php
declare(strict_types=1);

/**
 * Real multipart/CSRF Session Plan integration on localhost:8023.
 * php -d xdebug.mode=off tests/session_http.php --write-test-data
 * Optional --reset-test-database resets ONLY execution_journal_session_test.
 * MySQL test service must run on 127.0.0.1:33079, root with an empty password.
 */
if (PHP_SAPI !== 'cli' || !in_array('--write-test-data', $argv, true)) {
    fwrite(STDERR, "php tests/session_http.php --write-test-data [--reset-test-database]\n");
    exit(2);
}
const SESSION_HTTP_DATABASE = 'execution_journal_session_test';
const SESSION_HTTP_BASE = 'http://127.0.0.1:8023';
$root = dirname(__DIR__);
$runtime = __DIR__ . '/runtime/session-http';
if (!is_dir($runtime)) mkdir($runtime, 0750, true);
$cookies = $runtime . '/cookies.txt';
$server = null;
$checks = 0;

function sessionHttpCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    echo 'PASS: ' . $message . "\n";
    $checks++;
}

function sessionHttpRequest(string $path, ?array $data = null, ?string $token = null, bool $multipart = false): array
{
    global $cookies;
    $curl = curl_init(SESSION_HTTP_BASE . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>65, CURLOPT_CONNECTTIMEOUT=>2,
        CURLOPT_COOKIEJAR=>$cookies, CURLOPT_COOKIEFILE=>$cookies, CURLOPT_PROXY=>'']);
    if ($data !== null) {
        $headers = ['X-CSRF-Token: ' . ($token ?? '')];
        if (!$multipart) $headers[]='Content-Type: application/json';
        curl_setopt_array($curl, [CURLOPT_POST=>true, CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_POSTFIELDS=>$multipart ? $data : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }
    $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
    if ($body===false) throw new RuntimeException('HTTP transport: ' . $error);
    return ['status'=>$status,'body'=>$body];
}

function sessionHttpJson(string $path, ?array $data = null, ?string $token = null, bool $multipart = false): array
{
    $result=sessionHttpRequest($path,$data,$token,$multipart);
    $result['json']=json_decode($result['body'],true,64,JSON_THROW_ON_ERROR);
    return $result;
}

function sessionHttpPlan(string $date, array $changes = [], bool $lock = true): array
{
    global $csrf;
    $data=array_replace(['trade_date'=>$date,'target_session'=>['London','NY AM'],'news_alert'=>'无重大新闻',
        'mental_state'=>'冷静专注','watchlist_pairs'=>['NAS100','XAUUSD'],'htf_bias'=>'Bullish',
        'liquidity_targets'=>'HTTP 隔离测试：记录自定盘前观察目标。','pre_chart_url'=>'',
        'max_daily_loss_r'=>'-99.00','max_trades_limit'=>255],$changes);
    $response=sessionHttpJson('/api.php?action=session_plan_save',$data,$csrf);
    sessionHttpCheck($response['status']===200 && !empty($response['json']['plan']), 'Save plan ' . $date);
    if ($lock) {
        $response=sessionHttpJson('/api.php?action=session_plan_lock',['trade_date'=>$date],$csrf);
        sessionHttpCheck($response['status']===200 && $response['json']['plan']['is_locked']===1, 'Lock plan ' . $date);
    }
    return $response['json']['plan'];
}

function sessionHttpTrade(string $date, string $time = '09:00:00', array $changes = []): array
{
    global $csrf,$model,$fixture;
    $data=array_replace(['source_type'=>'UPLOAD','tv_url'=>'','symbol'=>'NAS100','direction'=>'BUY',
        'trade_time'=>$date.'T'.$time,'r_multiple'=>'0.00','net_pnl'=>'999.99','emotion_tag'=>'CALM',
        'notes'=>'Session Plan HTTP 测试，不是真实成交。','model_id'=>(string)$model['id'],
        'model_version'=>(string)$model['version'],'self_checks'=>json_encode(['custom'=>1]),
        'aligned_with_bias'=>'1','screenshot'=>new CURLFile($fixture,'image/png','chart.png')],$changes);
    $response=sessionHttpJson('/tv_import_and_analyze.php',$data,$csrf,true);
    sessionHttpCheck($response['status']===200 && !empty($response['json']['trade']), 'Create multipart trade ' . $date . ' ' . $time);
    return $response['json']['trade'];
}

try {
    $socket=@fsockopen('127.0.0.1',8023,$errno,$error,0.2);
    if ($socket) {fclose($socket);throw new RuntimeException('Port 8023 is occupied; refusing another deployment.');}
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
    $admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
    if (in_array('--reset-test-database',$argv,true)) {
        // Fixed test-only identifier; no production/preview name can be supplied.
        $admin->prepare('DROP DATABASE IF EXISTS execution_journal_session_test')->execute();
    }
    $admin->prepare('CREATE DATABASE IF NOT EXISTS execution_journal_session_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
    $pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.SESSION_HTTP_DATABASE.';charset=utf8mb4','root','',$options);
    if ((int)$pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()!==0) {
        throw new RuntimeException('Test DB is not empty. Use --reset-test-database only to reset this dedicated fixture database.');
    }
    $schema=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],
        ['CREATE DATABASE IF NOT EXISTS '.SESSION_HTTP_DATABASE,'USE '.SESSION_HTTP_DATABASE.';'],file_get_contents($root.'/setup.sql'));
    $schema=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$schema);
    foreach(explode(';',$schema) as $sql) if(trim($sql)!=='') $pdo->prepare($sql)->execute();
    require_once __DIR__.'/load_demo_fixture.php';
    loadIsolatedDemoFixture($pdo);
    $initialCount=(int)$pdo->query('SELECT COUNT(*) FROM trades')->fetchColumn();
    $fixture=$runtime.'/fixture.png';
    $chunk=static fn(string $type,string $data):string=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
    file_put_contents($fixture,"\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',160,120,8,2,0,0,0))
        .$chunk('IDAT',gzcompress(str_repeat("\0".str_repeat("\x15\x1a\x20",160),120))).$chunk('IEND',''));
    $server=proc_open([PHP_BINARY,'-d','xdebug.mode=off','-d','upload_max_filesize=16M','-d','post_max_size=20M',
        '-S','127.0.0.1:8023',__DIR__.'/session-router.php'],
        [0=>['pipe','r'],1=>['file',$runtime.'/server.out.log','a'],2=>['file',$runtime.'/server.err.log','a']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($server)) throw new RuntimeException('Unable to start test server.');
    fclose($pipes[0]);
    for($i=0;$i<40;$i++) {$socket=@fsockopen('127.0.0.1',8023,$errno,$error,0.2);if($socket){fclose($socket);break;}usleep(100_000);}
    $page=sessionHttpRequest('/index.php');
    sessionHttpCheck($page['status']===200 && preg_match('/name="csrf-token" content="([a-f0-9]+)"/',$page['body'],$match)===1,'Session cookie and CSRF token issued');
    $csrf=$match[1];
    $javascript=sessionHttpRequest('/assets/app.js');
    sessionHttpCheck($javascript['status']===200 && $javascript['body']===file_get_contents($root.'/assets/app.js'),'Static assets served completely');
    $blank=sessionHttpJson('/api.php?action=session_plan&date=2024-01-01');
    sessionHttpCheck($blank['status']===200 && $blank['json']['plan']===null && $blank['json']['trades']===[],'Unplanned historical day returns empty state');
    sessionHttpCheck(sessionHttpJson('/api.php?action=session_plan&date=2024-02-30')['status']===422,'Impossible calendar date rejected');
    sessionHttpCheck(sessionHttpJson('/api.php?action=session_plan_lock',['trade_date'=>'2024-01-01'])['status']===419,'CSRF enforced for plan mutations');
    $made=sessionHttpJson('/api.php?action=model_save',['name'=>'Session HTTP generic','description'=>'隔离测试模型。',
        'rules'=>[['id'=>'custom','label'=>'自定条件','description'=>'测试评分连接。','weight'=>100,'violation'=>'NONE']]],$csrf);
    sessionHttpCheck($made['status']===200,'Generic model fixture created');$model=$made['json']['model'];

    $missing=sessionHttpTrade('2024-01-01');
    sessionHttpCheck($missing['execution_score']===85 && $missing['plan_penalty_points']===15 && $missing['session_plan_id']===null,'Missing plan applies fixed 15 points once');
    sessionHttpCheck($missing['net_pnl']===null,'Raw amount is permanently absent from public trade JSON');
    $draft=sessionHttpPlan('2024-01-02',[],false);
    $unlocked=sessionHttpTrade('2024-01-02');
    sessionHttpCheck($draft['is_locked']===0 && $unlocked['execution_score']===85 && $unlocked['session_plan_id']===null,'Unlocked draft also counts as unplanned');
    $plan=sessionHttpPlan('2024-01-02',['max_trades_limit'=>2,'max_daily_loss_r'=>'-2.00']);
    $old=sessionHttpJson('/api.php?action=session_plan&date=2024-01-02')['json']['trades'][0];
    sessionHttpCheck($old['plan_penalty_points']===15 && $old['session_plan_id']===null,'Later plan lock never retroactively links or forgives old trade');
    $attempt=sessionHttpJson('/api.php?action=session_plan_save',['trade_date'=>'2024-01-02','target_session'=>['London'],
        'news_alert'=>'CPI','mental_state'=>'正常','watchlist_pairs'=>['EURUSD'],'htf_bias'=>'Bearish',
        'liquidity_targets'=>'试图绕过锁定。','pre_chart_url'=>'','max_daily_loss_r'=>'-9.00','max_trades_limit'=>99,'is_locked'=>0],$csrf);
    sessionHttpCheck($attempt['status']===409 && !$attempt['json']['ok'],'Direct API cannot edit or unlock a locked plan');
    $state=sessionHttpJson('/api.php?action=session_plan&date=2024-01-02')['json'];
    sessionHttpCheck($state['plan']['htf_bias']==='Bullish' && $state['plan']['max_trades_limit']===2 && $state['plan']['is_locked']===1,'Rejected locked edit preserves bias and risk limits');
    $review=sessionHttpJson('/api.php?action=session_plan_review',['trade_date'=>'2024-01-02','followed_plan'=>'Partial',
        'session_score'=>73,'post_review_notes'=>'锁定后仍可完成盘后复盘。','htf_bias'=>'Bearish'],$csrf);
    sessionHttpCheck($review['status']===200 && $review['json']['plan']['session_score']===73
        && $review['json']['plan']['htf_bias']==='Bullish' && $review['json']['plan']['followed_plan']==='Partial','Post-review remains writable without changing pre-plan');

    sessionHttpPlan('2024-01-03',['max_trades_limit'=>2]);
    $first=sessionHttpTrade('2024-01-03','09:00:00');
    $cap=sessionHttpTrade('2024-01-03','10:00:00');
    $over=sessionHttpTrade('2024-01-03','11:00:00');
    sessionHttpCheck($first['execution_score']===100 && $cap['execution_score']===100 && $cap['plan_penalty_points']===0,'Trade exactly at daily count cap remains unpenalized');
    sessionHttpCheck($over['execution_score']===85 && $over['plan_penalty_points']===15,'Only the next trade beyond cap receives limit penalty');
    $capRisk=sessionHttpJson('/api.php?action=session_plan&date=2024-01-03')['json']['risk'];
    sessionHttpCheck($capRisk['triggered'] && $capRisk['trade_count']===3,'Daily risk banner recognizes count threshold');

    sessionHttpPlan('2024-01-04',['max_daily_loss_r'=>'-2.00']);
    $loss=sessionHttpTrade('2024-01-04','09:00:00',['r_multiple'=>'-2.00']);
    $afterLoss=sessionHttpTrade('2024-01-04','10:00:00');
    sessionHttpCheck($loss['execution_score']===100 && $loss['plan_penalty_points']===0,'Trade that first reaches loss redline is not retroactively penalized');
    sessionHttpCheck($afterLoss['execution_score']===85 && $afterLoss['plan_penalty_points']===15,'Next trade at exact cumulative loss threshold receives 15 points');
    sessionHttpPlan('2024-01-05',['max_trades_limit'=>1,'max_daily_loss_r'=>'-2.00']);
    sessionHttpTrade('2024-01-05','09:00:00',['r_multiple'=>'-2.00']);
    $both=sessionHttpTrade('2024-01-05','10:00:00');
    sessionHttpCheck($both['plan_penalty_points']===15 && $both['execution_score']===85,'Count and loss limit reasons share a single 15-point penalty');

    sessionHttpPlan('2024-01-06',['max_trades_limit'=>1]);
    $opposite=sessionHttpTrade('2024-01-06','09:00:00',['direction'=>'SELL','aligned_with_bias'=>'1']);
    $stacked=sessionHttpTrade('2024-01-06','10:00:00',['direction'=>'SELL','aligned_with_bias'=>'1']);
    sessionHttpCheck($opposite['aligned_with_bias']===0 && $opposite['execution_score']===90 && $opposite['plan_penalty_points']===10,'Server enforces opposite bias despite submitted aligned=1');
    sessionHttpCheck($stacked['plan_penalty_points']===25 && $stacked['execution_score']===75,'Bias and daily-limit penalties stack to 25 once');
    $rescore=sessionHttpJson('/api.php?action=update',['id'=>$stacked['id'],'emotion_tag'=>'CALM','notes'=>'重新复盘不能擦除计划违规。',
        'self_checks'=>['custom'=>1],'aligned_with_bias'=>1,'plan_penalty_points'=>0],$csrf);
    sessionHttpCheck($rescore['status']===200 && $rescore['json']['trade']['execution_score']===75
        && $rescore['json']['trade']['plan_penalty_points']===25,'Detail rescore preserves stored penalty and prevents client tampering');
    sessionHttpPlan('2024-01-07',['htf_bias'=>'Range']);
    $unchecked=sessionHttpTrade('2024-01-07','09:00:00',['aligned_with_bias'=>'0']);
    sessionHttpCheck($unchecked['aligned_with_bias']===0 && $unchecked['plan_penalty_points']===10,'Explicit unchecked bias confirmation receives 10 points even in range');

    sessionHttpPlan('2024-01-10',['max_trades_limit'=>1]);
    sessionHttpPlan('2024-01-11',['max_trades_limit'=>1]);
    sessionHttpTrade('2024-01-10','23:59:59');
    $midnight=sessionHttpTrade('2024-01-11','00:00:00');
    $dayA=sessionHttpJson('/api.php?action=session_plan&date=2024-01-10')['json'];
    $dayB=sessionHttpJson('/api.php?action=session_plan&date=2024-01-11')['json'];
    sessionHttpCheck(count($dayA['trades'])===1 && count($dayB['trades'])===1 && $midnight['plan_penalty_points']===0,'Midnight starts a new date-bounded count and plan');
    $low1=sessionHttpTrade('2024-01-20','09:00:00',['self_checks'=>json_encode(['custom'=>0])]);
    $low2=sessionHttpTrade('2024-01-20','10:00:00',['self_checks'=>json_encode(['custom'=>0])]);
    $lowRisk=sessionHttpJson('/api.php?action=session_plan&date=2024-01-20')['json']['risk'];
    sessionHttpCheck($low1['execution_score']===0 && $low2['execution_score']===0 && !$lowRisk['locked'] && $lowRisk['triggered']
        && str_contains(implode(' ',$lowRisk['reasons']),'60'),'Last two low execution scores trigger risk without a locked plan');
    sessionHttpTrade('2024-01-21','09:00:00',['emotion_tag'=>'FOMO_CHASE']);
    sessionHttpTrade('2024-01-21','10:00:00',['emotion_tag'=>'REVENGE']);
    $moodRisk=sessionHttpJson('/api.php?action=session_plan&date=2024-01-21')['json']['risk'];
    sessionHttpCheck(!$moodRisk['locked'] && $moodRisk['triggered'] && str_contains(implode(' ',$moodRisk['reasons']),'FOMO'),'Mixed consecutive FOMO/revenge tags trigger risk without a locked plan');
    $invalidPreview=sessionHttpJson('/api.php?action=session_plan_preview',['url'=>'http://127.0.0.1/private.png'],$csrf);
    sessionHttpCheck($invalidPreview['status']===422,'Plan preview rejects non-TradingView URL');
    $previewUrl='https://www.tradingview.com/x/YEc3xlVy/';
    $preview=sessionHttpJson('/api.php?action=session_plan_preview',['url'=>$previewUrl],$csrf);
    sessionHttpCheck($preview['status']===200 && preg_match('~^uploads/plan_[a-f0-9]{64}\.png$~D',$preview['json']['local_image_path'] ?? '')===1,'Real TradingView pre-plan screenshot is cached locally');
    $previewImage=sessionHttpRequest('/'.$preview['json']['local_image_path']);
    sessionHttpCheck($previewImage['status']===200 && str_starts_with($previewImage['body'],"\x89PNG\r\n\x1a\n"),'Pre-plan cached PNG is served locally');
    $cached=sessionHttpJson('/api.php?action=session_plan_preview',['url'=>$previewUrl],$csrf);
    sessionHttpCheck($cached['status']===200 && $cached['json']['local_image_path']===$preview['json']['local_image_path'],'Repeated plan preview reuses the cached image path');
    $dashboard=sessionHttpJson('/api.php?action=dashboard')['json'];
    sessionHttpCheck(count($dashboard['trades'])>$initialCount && count(array_filter($dashboard['trades'],static fn(array $t):bool=>$t['net_pnl']!==null))===0,'All dashboard amounts remain hidden as null after seeded and new trades');
    sessionHttpCheck(count($dashboard['charts']['discipline']['values'])===count($dashboard['trades']),'Dashboard charts refresh for all session-linked trades');
    echo "All $checks Session Plan HTTP checks passed. Only ".SESSION_HTTP_DATABASE." and tests/runtime/session-http were written.\n";
} finally {
    if(is_resource($server)){proc_terminate($server);proc_close($server);}
    if(is_file($cookies))unlink($cookies);
}
