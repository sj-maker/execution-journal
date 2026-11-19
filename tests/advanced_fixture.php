<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('DB_HOST','127.0.0.1');define('DB_PORT',33079);define('DB_NAME','execution_journal_advanced_test');define('DB_USER','root');define('DB_PASS','');define('OPENAI_API_KEY','');
require_once dirname(__DIR__).'/lib/journal.php';
$pdo=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=:db');$q->execute(['db'=>DB_NAME]);
if($q->fetchColumn())throw new RuntimeException('Isolated test database already exists; no data was reset.');
$sql=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS '.DB_NAME,'USE '.DB_NAME.';'],file_get_contents(dirname(__DIR__).'/setup.sql'));
$sql=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$sql);
foreach(explode(';',$sql)as$s)if(trim($s)!=='')$pdo->prepare($s)->execute();
$pdo=db();$insert=$pdo->prepare("INSERT INTO trades(symbol,direction,trade_time,r_multiple,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,execution_score,ai_analysis,notes,post_trade_emotion,close_time,exit_reason,mfe_r,mae_r) VALUES(:symbol,:direction,:time,:r,'','',1,1,1,1,100,'Isolated test report','ISOLATED TEST ONLY',:emotion,:close,:reason,:mfe,:mae)");
foreach([
 ['symbol'=>'NAS100','direction'=>'SELL','time'=>'2026-01-05 10:00:00','r'=>0,'emotion'=>'FRUSTRATED','close'=>'2026-01-05 10:30:00','reason'=>'BE','mfe'=>1.8,'mae'=>.25],
 ['symbol'=>'NAS100','direction'=>'BUY','time'=>'2026-01-05 10:38:00','r'=>-1,'emotion'=>'CALM','close'=>'2026-01-05 10:50:00','reason'=>'STOP_LOSS','mfe'=>.2,'mae'=>1],
 ['symbol'=>'XAUUSD','direction'=>'BUY','time'=>'2026-01-06 10:00:00','r'=>2.5,'emotion'=>'RELIEVED','close'=>'2026-01-06 11:00:00','reason'=>'TAKE_PROFIT','mfe'=>3,'mae'=>.5]
]as$row)$insert->execute($row);
echo 'Created isolated advanced-analysis fixture; personal journal untouched.'.PHP_EOL;
