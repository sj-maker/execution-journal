<?php
declare(strict_types=1);

// Pure validation checks: no database, network, AI or user records are touched.
require_once dirname(__DIR__).'/lib/journal.php';
require_once dirname(__DIR__).'/lib/post_trade_mental.php';
$checks=0;
function mentalCheck(bool $condition,string $label):void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    $checks++;
}
function mentalReject(callable $operation,string $label):void {
    try {$operation();} catch (InvalidArgumentException) {mentalCheck(true,$label);return;}
    throw new RuntimeException('FAIL: '.$label);
}

$blank=validatePostTradeMental([]);
mentalCheck($blank['post_trade_emotion']===null && $blank['post_trade_notes']==='', 'New records start unreported rather than inventing calm');
mentalCheck(validatePostTradeMental([],true)===[], 'Older clients omit mental fields without clearing them');
mentalCheck(validatePostTradeMental(['post_trade_emotion'=>'REGRET'],true)===['post_trade_emotion'=>'REGRET'], 'Partial emotion update leaves notes absent');
mentalCheck(validatePostTradeMental(['post_trade_notes'=>'  A reflection.  '],true)===['post_trade_notes'=>'A reflection.'], 'Partial note update preserves emotion and trims text');
foreach (POST_TRADE_EMOTIONS as $emotion) {
    $valid=validatePostTradeMental(['post_trade_emotion'=>$emotion,'post_trade_notes'=>'Accept the recorded outcome.']);
    mentalCheck($valid['post_trade_emotion']===$emotion && $valid['post_trade_notes']==='Accept the recorded outcome.', 'Allowed state persists independently');
}
foreach (['',null] as $value) mentalCheck(validatePostTradeMental(['post_trade_emotion'=>$value])['post_trade_emotion']===null,'Explicit empty state clears to unknown');
foreach (['FOMO_CHASE','REVENGE','calm','UNKNOWN',[],true,42] as $value) mentalReject(fn()=>validatePostTradeMental(['post_trade_emotion'=>$value]),'Reject unsupported state or type');
foreach ([[],42,true] as $value) mentalReject(fn()=>validatePostTradeMental(['post_trade_notes'=>$value]),'Reject non-text notes');
mentalReject(fn()=>validatePostTradeMental(['post_trade_notes'=>"bad\xFF"]),'Reject malformed UTF-8');
mentalReject(fn()=>validatePostTradeMental(['post_trade_notes'=>str_repeat('x',4001)]),'Reject notes over 4000 characters');
mentalReject(fn()=>validatePostTradeMental(['post_trade_notes'=>str_repeat('感',4001)]),'Reject too many multibyte characters');
mentalCheck(validatePostTradeMental(['post_trade_notes'=>str_repeat('感',4000)])['post_trade_notes']===str_repeat('感',4000),'Accept 4000 Chinese characters without byte truncation');
mentalCheck(validatePostTradeMental(['emotion_tag'=>'REVENGE','r_multiple'=>'999.00'])===$blank,'Entry emotion and R cannot substitute for a post-trade report');
mentalCheck(scoreTrade(['model_snapshot'=>['id'=>1,'name'=>'Own model','version'=>1,'rules'=>[['id'=>'rule','label'=>'Own criterion','weight'=>100,'violation'=>'NONE']]],'self_checks'=>['rule'=>1],'self_emotion_tag'=>'CALM','post_trade_emotion'=>'FRUSTRATED','post_trade_notes'=>'A difficult result.'])['score']===100,'Post-trade feelings are not execution violations');
echo "PASS: $checks post-trade mental validation checks. No database, network or AI key required.\n";

if (in_array('--database',$argv,true)) {
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
    $admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
    $suffix=gmdate('Ymd_His').'_'.bin2hex(random_bytes(3));
    $databases=[];
    foreach (['auto','sql'] as $mode) {
        $name='execution_journal_mental_'.$mode.'_'.$suffix.'_test';
        if (!preg_match('/^execution_journal_mental_(?:auto|sql)_[0-9_]+[a-f0-9]+_test$/D',$name)) throw new RuntimeException('Unsafe test database name');
        $admin->prepare('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
        $pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.$name.';charset=utf8mb4','root','',$options);
        $pdo->prepare('CREATE TABLE trades (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,r_multiple DECIMAL(5,2) NOT NULL,execution_score INT NOT NULL) ENGINE=InnoDB')->execute();
        $insert=$pdo->prepare('INSERT INTO trades (r_multiple,execution_score) VALUES (:r,:score)');$insert->execute(['r'=>'-0.30','score'=>95]);
        if ($mode==='auto') {
            ensurePostTradeMentalSchema($pdo);
            $repeat=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.$name.';charset=utf8mb4','root','',$options);
            ensurePostTradeMentalSchema($repeat);
        } else {
            $sql=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',file_get_contents(dirname(__DIR__).'/migrations/add_post_trade_mental.sql'));
            foreach(explode(';',$sql) as $step)if(trim($step)!=='')$pdo->prepare($step)->execute();
        }
        $read=$pdo->prepare('SELECT * FROM trades WHERE id=:id');$read->execute(['id'=>1]);$record=$read->fetch();
        mentalCheck($record['post_trade_emotion']===null&&$record['post_trade_notes']===null,$mode.' upgrade does not invent feelings for historical rows');
        mentalCheck($record['r_multiple']==='-0.30'&&(int)$record['execution_score']===95,$mode.' upgrade preserves historical R and execution');
        $change=$pdo->prepare('UPDATE trades SET post_trade_emotion=:emotion,post_trade_notes=:notes WHERE id=:id');$change->execute(['emotion'=>'REGRET','notes'=>'Keep my saved reflection.','id'=>1]);
        if ($mode==='auto') {
            $third=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.$name.';charset=utf8mb4','root','',$options);
            ensurePostTradeMentalSchema($third);
        } else {
            foreach(explode(';',$sql) as $step)if(trim($step)!=='')$pdo->prepare($step)->execute();
        }
        $read->execute(['id'=>1]);$after=$read->fetch();
        mentalCheck($after['post_trade_emotion']==='REGRET'&&$after['post_trade_notes']==='Keep my saved reflection.',$mode.' repeated migration preserves stored report');
        $databases[]=$name;
    }
    echo "PASS: $checks checks including legacy-schema upgrades; isolated databases retained: ".implode(', ',$databases)."\n";
}
