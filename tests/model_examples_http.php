<?php
declare(strict_types=1);
// Real multipart round trips against a newly generated, isolated test database.
// Never calls OpenAI or writes the personal journal. php tests/model_examples_http.php
if (PHP_SAPI !== 'cli') exit(2);
$root=dirname(__DIR__);$suffix=date('Ymd_His').'_'.bin2hex(random_bytes(3));
$database='execution_journal_examples_'.$suffix.'_test';
$runtime=__DIR__.'/runtime/model-examples-'.$suffix;
mkdir($runtime,0750,true);$base='http://127.0.0.1:8043';$cookies=$runtime.'/cookies.txt';$server=null;$checks=0;
function exampleCheck(bool $value,string $message):void{global $checks;if(!$value)throw new RuntimeException($message);$checks++;}
function exampleHttp(string $path,?array $body=null,?string $token=null,bool $multipart=false):array{
    global $base,$cookies;
    $c=curl_init($base.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_PROXY=>'',CURLOPT_COOKIEJAR=>$cookies,CURLOPT_COOKIEFILE=>$cookies]);
    if($body!==null){$headers=['X-CSRF-Token: '.($token??'')];if(!$multipart)$headers[]='Content-Type: application/json';curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_POSTFIELDS=>$multipart?$body:json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);}
    $text=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);$error=curl_error($c);curl_close($c);if(!is_string($text))throw new RuntimeException($error);
    return ['status'=>$status,'text'=>$text,'json'=>json_decode($text,true)];
}
function examplePng():string{
    $chunk=static fn($type,$bytes)=>pack('N',strlen($bytes)).$type.$bytes.pack('N',crc32($type.$bytes));
    $pixels=str_repeat("\0".str_repeat("\x21\x45\x67",160),120);
    return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',160,120,8,2,0,0,0)).$chunk('IDAT',gzcompress($pixels)).$chunk('IEND','');
}
try{
    $socket=@fsockopen('127.0.0.1',8043,$errno,$error,0.2);if($socket){fclose($socket);throw new RuntimeException('Test-only port 8043 is occupied.');}
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
    $admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
    $schema=str_replace('execution_journal',$database,file_get_contents($root.'/setup.sql'));
    $schema=preg_replace('/^  reference_images_json LONGTEXT NULL,\R/m','',$schema);
    $schema=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$schema);
    foreach(explode(';',$schema) as $sql)if(trim($sql)!=='')$admin->prepare($sql)->execute();
    $pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.$database.';charset=utf8mb4','root','',$options);
    $router="<?php\ndefine('DB_HOST','127.0.0.1');define('DB_PORT',33079);define('DB_NAME',".var_export($database,true).");define('DB_USER','root');define('DB_PASS','');define('OPENAI_API_KEY','');define('APP_ROOT',__DIR__);define('UPLOAD_DIR',__DIR__.'/uploads');\n";
    $router.='$path=(string)parse_url($_SERVER[\'REQUEST_URI\'],PHP_URL_PATH);if(preg_match(\'~^/uploads/[A-Za-z0-9_-]+\\.png$~D\',$path)&&is_file(__DIR__.$path)){header(\'Content-Type: image/png\');readfile(__DIR__.$path);return true;}return require '.var_export($root.'/router.php',true).';';
    file_put_contents($runtime.'/router.php',$router);file_put_contents($runtime.'/valid.png',examplePng());file_put_contents($runtime.'/invalid.png','not a PNG');
    $server=proc_open([PHP_BINARY,'-d','xdebug.mode=off','-d','upload_max_filesize=16M','-d','post_max_size=20M','-S','127.0.0.1:8043',$runtime.'/router.php'],[0=>['pipe','r'],1=>['file',$runtime.'/server.log','a'],2=>['file',$runtime.'/server.log','a']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($server))throw new RuntimeException('Test server failed to start.');fclose($pipes[0]);
    for($i=0;$i<40;$i++){$socket=@fsockopen('127.0.0.1',8043,$errno,$error,0.1);if($socket){fclose($socket);break;}usleep(100000);}
    $page=exampleHttp('/models.php');exampleCheck($page['status']===200&&preg_match('/name="csrf-token" content="([a-f0-9]+)"/',$page['text'],$match)===1,'Models page and CSRF token');$csrf=$match[1];
    exampleCheck(str_contains($page['text'],'id="setupExampleFiles"')&&str_contains($page['text'],'assets/model-examples.js'),'Upload control and shared photo viewer are delivered');
    $list=exampleHttp('/api.php?action=models');exampleCheck($list['json']['models']===[],'Legacy database migrates without demonstration models');
    $column=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=:db AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name');$column->execute(['db'=>$database,'table_name'=>'setup_models','column_name'=>'reference_images_json']);exampleCheck((int)$column->fetchColumn()===1,'Reference column is added automatically');
    $definition=['name'=>'Photo model test','description'=>'Isolated test only','rules'=>[['id'=>'custom','label'=>'User rule','weight'=>100,'violation'=>'NONE']]];
    $file=static fn()=>new CURLFile($runtime.'/valid.png','image/png','../../original.php');
    $multipart=$definition;$multipart['rules']=json_encode($definition['rules']);$multipart['reference_images']='[]';$multipart['new_image_captions']='["Original reference"]';$multipart['model_images[0]']=$file();
    exampleCheck(exampleHttp('/api.php?action=model_save',$multipart,null,true)['status']===419,'Missing CSRF cannot save model images');
    $created=exampleHttp('/api.php?action=model_save',$multipart,$csrf,true);exampleCheck($created['status']===200,'Real multipart photo save: '.($created['json']['message']??''));$model=$created['json']['model'];$id=$model['id'];$original=$model['reference_images'][0];
    exampleCheck($model['version']===1&&count($model['reference_images'])===1&&preg_match('~^uploads/[A-Za-z0-9_-]+\.png$~D',$original['path'])===1,'PNG has a random safe path and model version 1');
    exampleCheck($original['caption']==='Original reference'&&exampleHttp('/'.$original['path'])['text']===examplePng(),'Full-resolution local PNG and caption can be read back');
    $pngCount=static fn()=>count(glob($runtime.'/uploads/*.png')?:[]);
    $before=$pngCount();$bad=$multipart;$bad['id']=(string)$id;$bad['version']='1';$bad['new_image_captions']='["First","Invalid"]';$bad['model_images[1]']=new CURLFile($runtime.'/invalid.png','image/png','invalid.png');
    exampleCheck(exampleHttp('/api.php?action=model_save',$bad,$csrf,true)['status']===422,'Invalid photo content is rejected');exampleCheck($pngCount()===$before,'A later invalid photo cleans up earlier uncommitted photos');
    $other=exampleHttp('/api.php?action=model_save',array_replace($definition,['name'=>'Another model']),$csrf)['json']['model'];
    $foreign=array_replace($definition,['id'=>$other['id'],'version'=>1,'reference_images'=>[$original]]);exampleCheck(exampleHttp('/api.php?action=model_save',$foreign,$csrf)['status']===422,'Other model photo cannot be attached by supplying its path');
    $tooMany=$multipart;$tooMany['new_image_captions']=json_encode(array_fill(0,5,''));for($i=1;$i<5;$i++)$tooMany['model_images['.$i.']']=$file();exampleCheck(exampleHttp('/api.php?action=model_save',$tooMany,$csrf,true)['status']===422,'More than four photos is rejected');
    file_put_contents($runtime.'/large.png',examplePng().str_repeat('x',7*1024*1024));
    $tooLarge=$multipart;$tooLarge['new_image_captions']='["First","Second"]';$tooLarge['model_images[0]']=new CURLFile($runtime.'/large.png','image/png','large-a.png');$tooLarge['model_images[1]']=new CURLFile($runtime.'/large.png','image/png','large-b.png');$before=$pngCount();
    exampleCheck(exampleHttp('/api.php?action=model_save',$tooLarge,$csrf,true)['status']===422&&$pngCount()===$before,'Combined uploads over 12 MB are rejected before archiving');
    if(function_exists('imagejpeg')&&function_exists('imagewebp')){
        $image=imagecreatetruecolor(160,120);imagefill($image,0,0,imagecolorallocate($image,20,40,60));imagejpeg($image,$runtime.'/fixture.jpg');imagewebp($image,$runtime.'/fixture.webp');imagedestroy($image);
        $formats=$multipart;$formats['model_images[0]']=new CURLFile($runtime.'/fixture.jpg','image/jpeg','fixture.jpg');$formats['model_images[1]']=new CURLFile($runtime.'/fixture.webp','image/webp','fixture.webp');$formats['new_image_captions']='["JPEG","WebP"]';
        $converted=exampleHttp('/api.php?action=model_save',$formats,$csrf,true);exampleCheck($converted['status']===200&&count($converted['json']['model']['reference_images'])===2,'JPEG and WebP model references upload successfully');
        foreach($converted['json']['model']['reference_images'] as $photo){$convertedBytes=exampleHttp('/'.$photo['path'])['text'];exampleCheck(str_starts_with($convertedBytes,"\x89PNG\r\n\x1a\n")&&getimagesizefromstring($convertedBytes)[0]===160,'Converted reference is a local full-resolution PNG');}
    }
    $trade=['source_type'=>'UPLOAD','symbol'=>'TEST','direction'=>'BUY','trade_time'=>'2026-01-01T12:00:00','r_multiple'=>'0','emotion_tag'=>'CALM','model_id'=>(string)$id,'model_version'=>'1','self_checks'=>'{"custom":1}','screenshot'=>$file()];
    $savedTrade=exampleHttp('/tv_import_and_analyze.php',$trade,$csrf,true);exampleCheck($savedTrade['status']===200,'Isolated trade saves against illustrated model');$tradeId=$savedTrade['json']['trade']['id'];exampleCheck($savedTrade['json']['trade']['model_snapshot']['reference_images']===[$original]&&$savedTrade['json']['trade']['ai_status']==='LOCAL','Trade pins model photos with no paid AI request');
    $edit=array_replace($definition,['id'=>$id,'version'=>1]);$saved=exampleHttp('/api.php?action=model_save',$edit,$csrf);exampleCheck($saved['json']['model']['version']===2&&$saved['json']['model']['reference_images']===[$original],'Legacy JSON edits preserve existing images when field is omitted');
    $second=$multipart;$second['id']=(string)$id;$second['version']='2';$second['reference_images']=json_encode([array_replace($original,['caption'=>'Updated caption'])]);$second['new_image_captions']='["Second reference"]';
    $saved=exampleHttp('/api.php?action=model_save',$second,$csrf,true);exampleCheck($saved['status']===200&&count($saved['json']['model']['reference_images'])===2&&$saved['json']['model']['version']===3,'Caption edits and an added photo save as one new version');
    $before=$pngCount();$second['version']='1';exampleCheck(exampleHttp('/api.php?action=model_save',$second,$csrf,true)['status']===409&&$pngCount()===$before,'Stale model saves do not create orphan PNGs');
    $removed=exampleHttp('/api.php?action=model_save',array_replace($definition,['id'=>$id,'version'=>3,'reference_images'=>[]]),$csrf);exampleCheck($removed['status']===200&&$removed['json']['model']['reference_images']===[],'Removing model references saves a new empty-photo version');
    $dashboard=exampleHttp('/api.php?action=dashboard');$stored=$dashboard['json']['trades'][0];exampleCheck($stored['id']===$tradeId&&$stored['model_snapshot']['reference_images']===[$original]&&exampleHttp('/'.$original['path'])['status']===200,'Historical trade keeps its original photo and caption after model removal');
    $archived=exampleHttp('/api.php?action=model_archive',['id'=>$id,'version'=>4],$csrf);exampleCheck($archived['json']['model']['is_active']===0,'Archive remains supported');
    $second['version']='5';exampleCheck(exampleHttp('/api.php?action=model_save',$second,$csrf,true)['status']===409,'Archived models cannot receive new photos');
    $query=$pdo->prepare('SELECT DATABASE()');$query->execute();exampleCheck($query->fetchColumn()===$database,'All writes used the unique isolated database');
    echo "PASS: $checks model-photo HTTP checks (multipart, migration, storage, CSRF, limits, ownership, conflict cleanup and immutable snapshots). No personal journal writes or AI requests.\n";
}catch(Throwable $error){fwrite(STDERR,get_class($error).': '.$error->getMessage()."\n");$failed=true;}
finally{if(is_resource($server)){proc_terminate($server);proc_close($server);}}
if($failed??false)exit(1);
