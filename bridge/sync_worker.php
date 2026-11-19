<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
$runtime=__DIR__.'/runtime';$profile=json_decode((string)@file_get_contents($runtime.'/profile.json'),true);
if(!is_array($profile)||($profile['enabled']??false)!==true)exit(0);
if(!is_dir($runtime))exit(2);
$lock=fopen($runtime.'/worker.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit(0);
$db=$profile['database']??[];
if(!is_array($db)||!in_array($db['host']??null,['127.0.0.1','localhost'],true)||!is_int($db['port']??null)||$db['port']<1||$db['port']>65535||!is_string($db['name']??null)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$db['name']))exit(2);
define('DB_HOST',$db['host']);define('DB_PORT',$db['port']);define('DB_NAME',$db['name']);define('OPENAI_API_KEY','');
require_once dirname(__DIR__).'/lib/mt5_background.php';
$previous=mt5ReadJson($runtime.'/status.json');
try{$state=mt5RunBackgroundCycle(db(),$profile,$previous);}
catch(Throwable $error){$state=['ok'=>false,'last_checked_at'=>gmdate('c'),'last_success_at'=>$previous['last_success_at']??null,'total_imported'=>$previous['total_imported']??0,'message'=>$error instanceof PDOException?'无法连接本地数据库，请保持 MySQL 运行。':($error instanceof RuntimeException||$error instanceof InvalidArgumentException?$error->getMessage():'后台同步未完成，下次将重试。')];}
mt5WriteJson($runtime.'/status.json',$state);flock($lock,LOCK_UN);fclose($lock);exit($state['ok']?0:1);
