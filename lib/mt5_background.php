<?php
declare(strict_types=1);
require_once __DIR__.'/mt5_sync.php';

function mt5RuntimeDir(): string {return defined('MT5_BACKGROUND_DIR')?MT5_BACKGROUND_DIR:dirname(__DIR__).'/bridge/runtime';}
function mt5ReadJson(string $path): array {if(!is_file($path))return [];try{$v=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);return is_array($v)?$v:[];}catch(JsonException){throw new RuntimeException('后台同步配置或状态文件无效。');}}
function mt5WriteJson(string $path,array $data): void {
    $dir=dirname($path);if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('无法创建后台同步目录。');
    $temp=tempnam($dir,'mt5_');if($temp===false)throw new RuntimeException('无法创建后台同步状态。');
    try{if(file_put_contents($temp,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),LOCK_EX)===false||!rename($temp,$path))throw new RuntimeException('无法保存后台同步状态。');}finally{if(is_file($temp))unlink($temp);}
}
function mt5ValidateBackgroundProfile(array $input): array {
    $identity=mt5AccountIdentity(['login'=>$input['expected_login']??null,'server'=>$input['expected_server']??null]);
    $terminal=$input['terminal_id']??'';$config=mt5LocalConfig();
    if(!is_string($terminal)||!isset($config['terminals'][$terminal]))throw new InvalidArgumentException('请选择已配置的 MT5 终端。');
    $since=$input['since']??'';$date=is_string($since)?DateTimeImmutable::createFromFormat('!Y-m-d',$since):false;
    if(!$date||$date->format('Y-m-d')!==$since||$since<'2000-01-01'||$since>date('Y-m-d'))throw new InvalidArgumentException('请选择有效的首次同步开始日期。');
    return ['terminal_id'=>$terminal,'expected_login'=>$identity['login'],'expected_server'=>$identity['server'],'risk_per_1r'=>statementRiskPerR($input['risk_per_1r']??null),'since'=>$since];
}
function mt5BackgroundStatus(): array {
    $profile=mt5ReadJson(mt5RuntimeDir().'/profile.json');$state=mt5ReadJson(mt5RuntimeDir().'/status.json');
    return ['ok'=>true,'enabled'=>($profile['enabled']??false)===true,'profile'=>$profile?array_intersect_key($profile,array_flip(['terminal_id','expected_login','expected_server','risk_per_1r','since'])):null,'status'=>$state,'interval_seconds'=>60];
}
function mt5TaskCommand(string $mode): array {
    $exe=(getenv('WINDIR')?:'C:/Windows').'/System32/WindowsPowerShell/v1.0/powershell.exe';
    $command=[$exe,'-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass','-File',dirname(__DIR__).'/bridge/manage-background.ps1','-Mode',$mode];
    $proc=@proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),null,['bypass_shell'=>true,'create_new_console'=>false]);
    if(!is_resource($proc))throw new RuntimeException('无法配置 Windows 后台任务。');fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$out='';$deadline=microtime(true)+40;$timeout=false;
    try{do{$out.=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);$state=proc_get_status($proc);if(!$state['running'])break;if(microtime(true)>$deadline){$timeout=true;proc_terminate($proc);break;}usleep(20000);}while(true);$out.=stream_get_contents($pipes[1]);}finally{fclose($pipes[1]);fclose($pipes[2]);proc_close($proc);}
    $result=json_decode(trim($out),true);if($timeout||!is_array($result)||!($result['ok']??false))throw new RuntimeException('Windows 后台任务配置失败；同步尚未开启，请查看本地任务计划程序。');return $result;
}
function mt5EnableBackground(PDO $pdo,array $input): array {
    $profile=mt5ValidateBackgroundProfile($input);
    // Verify the account and readable history before enabling an unattended job.
    $bridge=mt5ApplyOpeningFloor(mt5RunBridge($profile,'preview'),$profile['since']);mt5BuildPreview($pdo,$bridge);
    $profile+=['enabled'=>false,'database'=>['host'=>DB_HOST,'port'=>DB_PORT,'name'=>DB_NAME],'installed_at'=>gmdate('c')];
    // PHP_BINDIR can refer to the build machine, rather than the installed runtime.
    $candidates=[mt5LocalConfig()['php_background']??'',dirname(PHP_BINARY).'/php-win.exe',PHP_BINDIR.'/php-win.exe'];
    $php=null;foreach($candidates as $candidate)if(is_string($candidate)&&is_file($candidate)){$php=$candidate;break;}
    if($php===null)throw new RuntimeException('未找到 PHP 后台程序，请配置本地 php_background 路径。');
    $profile['php_executable']=$php;mt5WriteJson(mt5RuntimeDir().'/profile.json',$profile);
    try{$task=mt5TaskCommand('Install');$profile['enabled']=true;$profile['task_name']=$task['task_name'];mt5WriteJson(mt5RuntimeDir().'/profile.json',$profile);mt5TaskCommand('Run');}
    catch(Throwable $error){$profile['enabled']=false;mt5WriteJson(mt5RuntimeDir().'/profile.json',$profile);throw $error;}
    return mt5BackgroundStatus()+['message'=>'后台同步已开启，每分钟检查一次，关闭网页后继续运行。'];
}
function mt5DisableBackground(): array {
    $path=mt5RuntimeDir().'/profile.json';$profile=mt5ReadJson($path);if($profile){$profile['enabled']=false;mt5WriteJson($path,$profile);}
    mt5TaskCommand('Disable');return mt5BackgroundStatus()+['message'=>'后台同步已停止。'];
}
function mt5RunBackgroundCycle(PDO $pdo,array $profile,array $previous=[],?callable $reader=null): array {
    $readProfile=mt5ValidateBackgroundProfile($profile);
    if(is_string($previous['last_success_at']??null)){try{$overlap=(new DateTimeImmutable($previous['last_success_at']))->setTimezone(new DateTimeZone(APP_TIMEZONE))->modify('-3 days')->format('Y-m-d');$readProfile['since']=max($readProfile['since'],min(date('Y-m-d'),$overlap));}catch(Exception){}}
    $bridge=$reader?$reader($readProfile):mt5RunBridge($readProfile,'preview');
    if(mt5AccountHash($bridge['account']??[])!==mt5AccountHash(['login'=>$profile['expected_login'],'server'=>$profile['expected_server']]))throw new InvalidArgumentException('MT5 当前账户与已确认账户不同，本次未同步。');
    $bridge=mt5ApplyOpeningFloor($bridge,$profile['since']);
    $preview=mt5BuildPreview($pdo,$bridge);$result=mt5ImportPreview($pdo,$preview);
    return ['ok'=>true,'last_checked_at'=>gmdate('c'),'last_success_at'=>gmdate('c'),'imported_count'=>$result['imported_count'],'duplicate_count'=>$result['duplicate_count'],'total_imported'=>(int)($previous['total_imported']??0)+$result['imported_count'],'warnings'=>$preview['warnings'],'message'=>'后台检查完成'];
}
