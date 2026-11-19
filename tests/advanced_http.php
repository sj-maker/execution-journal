<?php
declare(strict_types=1);
// Only the dedicated, pre-existing test deployment is writable by this test.
if(PHP_SAPI!=='cli')exit(2);
$base='http://127.0.0.1:8035';$cookie=__DIR__.'/runtime/advanced-cookie.txt';
function req(string $path,?array $input=null,string $token=''):array{global $base,$cookie;$c=curl_init($base.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie,CURLOPT_TIMEOUT=>30,CURLOPT_PROXY=>'']);if($input!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.$token],CURLOPT_POSTFIELDS=>json_encode($input)]);$s=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);if($s===false)throw new RuntimeException(curl_error($c));curl_close($c);return [$status,$s];}
function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo 'PASS: '.$label."\n";}
[$status,$html]=req('/analytics.php?view=exits');verify($status===200&&str_contains($html,'analysisFilters'),'Analysis route and filters');preg_match('/name="csrf-token" content="([^"]+)"/',$html,$m);$token=$m[1]??throw new RuntimeException('Missing CSRF');
[$status,$html]=req('/broker_sync.php');verify($status===200&&str_contains($html,'brokerManualEntry')&&str_contains($html,'brokerFileImport'),'Separate optional broker module retains manual entry');
[$status,$json]=req('/api.php?action=dashboard');$data=json_decode($json,true,512,JSON_THROW_ON_ERROR);$trade=$data['trades'][0]??throw new RuntimeException('Run isolated post-mental fixture test first');
$pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname=execution_journal_advanced_test;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$get=$pdo->prepare('SELECT * FROM trades WHERE id=:id');$get->execute(['id'=>$trade['id']]);$before=$get->fetch();
$input=['id'=>$trade['id'],'close_time'=>$trade['close_time']??'','exit_reason'=>'BE','planned_r'=>'2.50','mfe_r'=>'1.2','mae_r'=>'0.4'];
try{
 [$status,$json]=req('/api.php?action=exit_review',$input,'bad');verify($status===419,'Exit annotation rejects missing page token');
 [$status,$json]=req('/api.php?action=exit_review',$input,$token);$saved=json_decode($json,true,512,JSON_THROW_ON_ERROR);verify($status===200&&($saved['ok']??false),'Independent exit annotation saves');
 $get->execute(['id'=>$trade['id']]);$after=$get->fetch();foreach(['r_multiple','execution_score','ai_analysis','ai_checks','model_snapshot','self_checks','post_trade_emotion','plan_penalty_points','net_pnl'] as $key)verify($before[$key]===$after[$key],'Preserved '.$key);
 verify((float)$after['mfe_r']===1.2&&$saved['trade']['mfe_r']===1.2,'Excursion persisted and returned as R');
}finally{$restore=$pdo->prepare('UPDATE trades SET exit_reason=:exit_reason,planned_r=:planned_r,mfe_r=:mfe_r,mae_r=:mae_r,close_time=:close_time WHERE id=:id');$values=['id'=>$trade['id']];foreach(['exit_reason','planned_r','mfe_r','mae_r','close_time'] as $key)$values[$key]=$before[$key];$restore->execute($values);}
