<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
$root=dirname(__DIR__);$name='execution_journal_mt5_http_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(3)).'_test';
$runtime=__DIR__.'/runtime/mt5-http';if(!is_dir($runtime))mkdir($runtime,0750,true);
$port=8037;$base='http://127.0.0.1:'.$port;$server=null;$checks=0;$cookies=$runtime.'/'.bin2hex(random_bytes(8)).'.cookies';
function httpCheck(bool $ok,string $label):void{global$checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'PASS: '.$label."\n";}
function mt5Http(string $path,?array $input=null,string $token=''):array{global$base,$cookies;$c=curl_init($base.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>10,CURLOPT_COOKIEFILE=>$cookies,CURLOPT_COOKIEJAR=>$cookies,CURLOPT_PROXY=>'']);if($input!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($input),CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.$token]]);$body=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);if($body===false)throw new RuntimeException('HTTP transport failed');curl_close($c);return ['status'=>$status,'body'=>$body,'json'=>json_decode($body,true)];}
try{
 $socket=@fsockopen('127.0.0.1',$port,$err,$message,.2);if($socket){fclose($socket);throw new RuntimeException('Isolated port is occupied; no process replaced.');}
 $pdo=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $query=$pdo->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=:name');$query->execute(['name'=>$name]);httpCheck(!(int)$query->fetchColumn(),'New isolated HTTP database');
 $sql=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS '.$name,'USE '.$name.';'],file_get_contents($root.'/setup.sql'));
 $sql=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$sql);foreach(explode(';',$sql)as$s)if(trim($s)!=='')$pdo->prepare($s)->execute();
 $router=$runtime.'/'.$name.'.php';$source= <<<'PHP'
<?php
define('DB_HOST','127.0.0.1');define('DB_PORT',33079);define('DB_USER','root');define('DB_PASS','');define('OPENAI_API_KEY','');
define('DB_NAME',__DATABASE__);
$root=__ROOT__;
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/isolated-mt5-preview'){
 require_once $root.'/lib/mt5_sync.php';
 runJsonEndpoint(function(){
  $preview=['account'=>['login'=>'123456','server'=>'Test-Server','currency'=>'USD'],'rows'=>[['external_ticket_id'=>'5001','import_source'=>'mt5','symbol'=>'NAS100','direction'=>'SELL','open_time'=>'2026-01-02 10:00:00','close_time'=>'2026-01-02 11:00:00','entry_price'=>'20000.000000','close_price'=>'19990.000000','r_multiple'=>'1.50','is_duplicate'=>false]],'warnings'=>[]];
  $result=mt5StorePreview($preview);
  if(isset($_GET['expired'])){session_start();$_SESSION['mt5_sync_preview']['expires']=time()-1;session_write_close();}
  return $result;
 });
}
return require $root.'/router.php';
PHP;
 $source=str_replace(['__DATABASE__','__ROOT__'],[var_export($name,true),var_export($root,true)],$source);file_put_contents($router,$source);
 $server=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,$router],[0=>['pipe','r'],1=>['file',$runtime.'/http.out.log','a'],2=>['file',$runtime.'/http.err.log','a']],$pipes,$root,null,['bypass_shell'=>true,'create_new_console'=>false]);if(!is_resource($server))throw new RuntimeException('Test server failed');fclose($pipes[0]);
 $ready=false;for($i=0;$i<30;$i++){usleep(100000);$socket=@fsockopen('127.0.0.1',$port,$err,$message,.1);if($socket){fclose($socket);$ready=true;break;}}httpCheck($ready,'Isolated HTTP service ready');
 $page=mt5Http('/broker_sync.php');httpCheck($page['status']===200,'Independent broker page loads');preg_match('/name="csrf-token" content="([^"]+)"/',$page['body'],$match);$token=$match[1]??throw new RuntimeException('No page token');
 httpCheck(mt5Http('/api.php?action=mt5_terminals')['json']['ok']===true,'Executable availability is read without account access');
 httpCheck(mt5Http('/api.php?action=mt5_check',['terminal_id'=>'not_configured'],'bad')['status']===419,'Connection action requires page token');
 httpCheck(mt5Http('/api.php?action=mt5_check',['terminal_id'=>'not_configured'],$token)['status']===422,'Unknown executable ID cannot launch a process');
 httpCheck(mt5Http('/api.php?action=mt5_check')['status']===405,'Connection action rejects GET');
 $preview=mt5Http('/isolated-mt5-preview')['json'];httpCheck(strlen($preview['sync_token']??'')===64,'Server-side R-only preview issues confirmation token');
 $saved=mt5Http('/api.php?action=mt5_import',['sync_token'=>$preview['sync_token']],$token);httpCheck($saved['status']===200&&$saved['json']['imported_count']===1,'Confirmed snapshot imports pending order over HTTP');
 httpCheck(mt5Http('/api.php?action=mt5_import',['sync_token'=>$preview['sync_token']],$token)['status']===422,'Consumed snapshot cannot replay');
 $preview=mt5Http('/isolated-mt5-preview')['json'];$again=mt5Http('/api.php?action=mt5_import',['sync_token'=>$preview['sync_token']],$token);httpCheck($again['status']===200&&$again['json']['imported_count']===0&&$again['json']['duplicate_count']===1,'Repeated read deduplicates inside save transaction');
 $expired=mt5Http('/isolated-mt5-preview?expired=1')['json'];httpCheck(mt5Http('/api.php?action=mt5_import',['sync_token'=>$expired['sync_token']],$token)['status']===422,'Expired confirmation requires a new preview');
 $q=$pdo->prepare('SELECT audit_status,execution_score,net_pnl,r_multiple FROM trades WHERE external_ticket_id=:ticket');$q->execute(['ticket'=>'5001']);$row=$q->fetch(PDO::FETCH_ASSOC);httpCheck($row['audit_status']==='pending'&&$row['execution_score']===null&&$row['net_pnl']===null&&$row['r_multiple']==='1.50','HTTP path stores only R and pending state');
 echo "PASS: $checks isolated HTTP checks. No MT5 terminal or personal journal accessed.\n";
}catch(Throwable $error){fwrite(STDERR,'FAIL: '.$error->getMessage()."\n");exit(1);}
finally{if(is_resource($server)){proc_terminate($server);proc_close($server);}}
