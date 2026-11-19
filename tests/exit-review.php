<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/lib/exit_review.php';
$trade=['trade_time'=>'2025-01-01 10:00:00','import_source'=>'manual','close_time'=>null];
$count=0;
function check(bool $test):void{global $count;if(!$test)throw new RuntimeException('Assertion failed');$count++;}
function invalid(array $input,array $trade):void{try{validateExitReview($input,$trade);}catch(InvalidArgumentException){check(true);return;}throw new RuntimeException('Expected rejection');}
$data=validateExitReview(['exit_reason'=>'BE','planned_r'=>'2.5','mfe_r'=>'0','mae_r'=>'0.30','close_time'=>'2025-01-01T11:00:00'],$trade);
check($data['close_time']==='2025-01-01 11:00:00');check($data['mfe_r']==='0.00');check($data['planned_r']==='2.50');
check(validateExitReview([],$trade)['mfe_r']===null);
invalid(['mae_r'=>'-1'],$trade);invalid(['planned_r'=>'0'],$trade);invalid(['mfe_r'=>'1000'],$trade);invalid(['exit_reason'=>'invented'],$trade);invalid(['close_time'=>'2025-01-01T09:59'],$trade);
$broker=$trade;$broker['import_source']='mt5';$broker['close_time']='2025-01-01 11:00:00';
invalid(['close_time'=>'2025-01-01T12:00'],$broker);
check(validateExitReview(['close_time'=>'2025-01-01T11:00:00'],$broker)['close_time']===$broker['close_time']);
echo "PASS: $count exit annotation checks; no AI or outcome updates.\n";
