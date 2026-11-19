<?php
declare(strict_types=1);
/** Additive migration checks. Only two fixed, dedicated test databases are used. */
if(PHP_SAPI!=='cli'||!in_array('--database',$argv,true)){
    fwrite(STDERR,"php tests/statement_migrations.php --database [--reset-test-databases]\n");exit(2);
}
require_once dirname(__DIR__).'/lib/trade_import_schema.php';
$passed=0;
function migrationCheck(bool $pass,string $name):void{global$passed;if(!$pass)throw new RuntimeException('FAIL: '.$name);$passed++;echo 'PASS: '.$name."\n";}
function migrationScalar(PDO$pdo,string$sql,array$params=[]):mixed{$query=$pdo->prepare($sql);$query->execute($params);return$query->fetchColumn();}
function migrationSnapshot(PDO$pdo):array{$query=$pdo->prepare('SELECT id,seed_key,execution_score,net_pnl FROM trades ORDER BY id');$query->execute();return$query->fetchAll(PDO::FETCH_ASSOC);}
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4','root','',$options);
$names=['execution_journal_statement_legacy_test','execution_journal_statement_manual_test'];
$tables=[];
foreach($names as$name){
    if(in_array('--reset-test-databases',$argv,true)){
        // Exact fixed identifiers only. Never accept a database name from input.
        $admin->prepare($name===$names[0]?'DROP DATABASE IF EXISTS execution_journal_statement_legacy_test':'DROP DATABASE IF EXISTS execution_journal_statement_manual_test')->execute();
    }
    if((int)migrationScalar($admin,'SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=:name',['name'=>$name])!==0)throw new RuntimeException('Dedicated migration DB already exists; refusing overwrite: '.$name);
    $schema=file_get_contents(dirname(__DIR__).'/setup.sql');
    $schema=preg_replace('/^  (?:external_ticket_id|import_source|audit_status|open_time|close_time|entry_price|close_price) .*\R/m','',$schema);
    $schema=preg_replace('/^  (?:UNIQUE KEY uq_trades_external_ticket_id|KEY idx_trades_audit_status) .*\R/m','',$schema);
    $schema=str_replace('execution_score INT NULL DEFAULT 0','execution_score INT NOT NULL DEFAULT 0',$schema);
    $schema=str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal','USE execution_journal;'],['CREATE DATABASE IF NOT EXISTS '.$name,'USE '.$name.';'],$schema);
    $schema=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$schema);
    foreach(explode(';',$schema)as$sql)if(trim($sql)!=='')$admin->prepare($sql)->execute();
    $pdo=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.$name.';charset=utf8mb4','root','',$options);
    require_once __DIR__.'/load_demo_fixture.php';
    loadIsolatedDemoFixture($pdo);
    // Simulate one monetary value from an older version, never a user statement.
    // The additive migration must not erase or rewrite any existing data.
    $old=$pdo->prepare('UPDATE trades SET net_pnl=:legacy_fixture WHERE seed_key=:seed');$old->execute(['legacy_fixture'=>'123.45','seed'=>'demo-perfect-win']);
    $tables[$name]=['pdo'=>$pdo,'before'=>migrationSnapshot($pdo)];
    migrationCheck(count($tables[$name]['before'])===8,'Legacy fixture begins with eight trades: '.$name);
    migrationCheck((int)migrationScalar($pdo,'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name',['table_name'=>'trades','column_name'=>'audit_status'])===0,'Importer metadata absent before upgrade: '.$name);
}
$auto=$tables[$names[0]]['pdo'];
$auto->beginTransaction();
try{ensureTradeImportSchema($auto);throw new LogicException('Schema upgrade incorrectly ran in transaction');}catch(RuntimeException$error){migrationCheck(str_contains($error->getMessage(),'事务'),'Automatic migration refuses first invocation inside an active transaction');}
$auto->rollBack();
ensureTradeImportSchema($auto);
$fresh=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.$names[0].';charset=utf8mb4','root','',$options);
ensureTradeImportSchema($fresh);ensureTradeImportSchema($auto);
migrationCheck(migrationSnapshot($auto)===$tables[$names[0]]['before'],'Repeated automatic upgrade preserves all old scores, IDs and historical amounts');
$manual=$tables[$names[1]]['pdo'];
// Emulation sends PREPARE/EXECUTE migration commands through MySQL's text
// protocol, exactly as an SQL client imports the manual migration file.
$manualCommands=new PDO('mysql:host=127.0.0.1;port=33079;dbname='.$names[1].';charset=utf8mb4','root','',array_replace($options,[PDO::ATTR_EMULATE_PREPARES=>true]));
$script=str_replace('USE execution_journal;','USE '.$names[1].';',file_get_contents(dirname(__DIR__).'/migrations/add_trade_importer.sql'));
$script=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$script);
for($pass=1;$pass<=2;$pass++){
    foreach(explode(';',$script)as$sql)if(trim($sql)!==''){$step=$manualCommands->prepare($sql);$step->execute();$step->closeCursor();}
    migrationCheck(migrationSnapshot($manual)===$tables[$names[1]]['before'],'Manual migration pass '.$pass.' preserves all legacy records and values');
}
foreach($tables as$name=>$fixture){
    $pdo=$fixture['pdo'];
    migrationCheck((int)migrationScalar($pdo,'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table_name AND COLUMN_NAME IN (:ticket,:source,:audit,:opened,:closed,:entry,:exit_price)',['table_name'=>'trades','ticket'=>'external_ticket_id','source'=>'import_source','audit'=>'audit_status','opened'=>'open_time','closed'=>'close_time','entry'=>'entry_price','exit_price'=>'close_price'])===7,'Seven importer fields exist: '.$name);
    migrationCheck((int)migrationScalar($pdo,'SELECT COUNT(*) FROM trades WHERE external_ticket_id IS NULL AND import_source=:source AND audit_status=:status',['source'=>'manual','status'=>'audited'])===8,'Legacy defaults remain manual/audited with null tickets: '.$name);
    migrationCheck(migrationScalar($pdo,'SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name',['table_name'=>'trades','column_name'=>'execution_score'])==='YES','Execution score supports genuinely unscored pending rows: '.$name);
    migrationCheck((int)migrationScalar($pdo,'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table_name AND INDEX_NAME=:index_name AND NON_UNIQUE=:non_unique',['table_name'=>'trades','index_name'=>'uq_trades_external_ticket_id','non_unique'=>0])===1,'Exactly one unique external-ticket index exists: '.$name);
    migrationCheck((int)migrationScalar($pdo,'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table_name AND INDEX_NAME=:index_name',['table_name'=>'trades','index_name'=>'idx_trades_audit_status'])===3,'Audit queue composite index exists once: '.$name);
    migrationCheck((int)migrationScalar($pdo,'SELECT COUNT(*) FROM trades WHERE execution_score IS NULL')===0,'Historical audited scores were never cleared: '.$name);
    migrationCheck(migrationScalar($pdo,'SELECT net_pnl FROM trades WHERE seed_key=:seed',['seed'=>'demo-perfect-win'])==='123.45','Historical compatibility amount remains unchanged: '.$name);
}
echo 'All '.$passed." importer migration checks passed. Only the two dedicated migration databases were written.\n";
