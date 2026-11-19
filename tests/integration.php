<?php
declare(strict_types=1);
// Only a deliberately named test database may be used. Does not use config.php's production database.
if (!in_array('--database', $argv, true)) {
    fwrite(STDERR, "Run: php tests/integration.php --database (creates a separate *_test database)\n");
    exit(2);
}
$testName = getenv('EXECUTION_TEST_DB') ?: 'execution_journal_test';
if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*_tests?$/D', $testName)) {
    throw new RuntimeException('EXECUTION_TEST_DB must end in _test or _tests.');
}
define('DB_NAME', $testName);
define('DB_PORT', (int) (getenv('EXECUTION_TEST_PORT') ?: 3306));
define('DB_HOST', getenv('EXECUTION_TEST_HOST') ?: '127.0.0.1');
define('DB_USER', getenv('EXECUTION_TEST_USER') ?: 'root');
define('DB_PASS', getenv('EXECUTION_TEST_PASS') ?: '');
require_once dirname(__DIR__) . '/lib/journal.php';

$pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$exists = $pdo->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :name');
$exists->execute(['name' => DB_NAME]);
if ($exists->fetchColumn() !== false) {
    throw new RuntimeException('Test database already exists. Choose an unused EXECUTION_TEST_DB to preserve existing data.');
}
$script = str_replace('execution_journal', DB_NAME, file_get_contents(dirname(__DIR__) . '/setup.sql'));
$statements = preg_split('/;\s*(?:\r?\n|$)/', $script);
$runSetup = static function () use ($pdo, $statements): void {
    foreach ($statements as $sql) {
        if (trim($sql) !== '') {
            $pdo->prepare($sql)->execute();
        }
    }
};
$runSetup();
$runSetup();
$empty=$pdo->prepare('SELECT COUNT(*) FROM trades');$empty->execute();
if ((int)$empty->fetchColumn()!==0) throw new RuntimeException('Fresh setup must not create demo trades.');
echo "PASS: setup twice starts with zero trades.\n";
require_once __DIR__.'/load_demo_fixture.php';
loadIsolatedDemoFixture($pdo);
loadIsolatedDemoFixture($pdo);
$assert = static function (bool $ok, string $name): void {
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $name);
    }
    echo 'PASS: ' . $name . "\n";
};
$data = dashboard($pdo);
$assert(count($data['trades']) === 8, 'explicit isolated fixture twice remains exactly 8 demo trades');
$assert($data['stats']['average_score'] === 68.1 && $data['stats']['revenge_30d'] === 1 && $data['stats']['fomo_30d'] === 2, 'demo KPI values');
$assert($data['stats']['sop']['win_rate'] === 75.0 && $data['stats']['violation']['be_rate'] === 25.0, 'SOP win and violation BE rates');
$assert($data['charts']['discipline']['values'][1] > $data['charts']['discipline']['values'][0], 'perfect -1R still lifts discipline');
$assert($data['charts']['discipline']['values'][2] < $data['charts']['discipline']['values'][1], '8-minute revenge drops discipline');
withJournalWrite($pdo, fn() => recomputeJournal($pdo));
$recomputed = dashboard($pdo);
$assert(array_column($data['trades'], 'execution_score') === array_column($recomputed['trades'], 'execution_score'), 'seed scores match actual scoring');
$assert(array_column($data['trades'], 'time_since_last_loss_mins') === array_column($recomputed['trades'], 'time_since_last_loss_mins'), 'seed loss intervals match chronological recomputation');
$edit = $data['trades'][0];
$input = ['id' => $edit['id'], 'emotion_tag' => 'CALM', 'notes' => 'integration edit'] + array_fill_keys(SOP_FLAGS, 1);
$updated = updateTrade($pdo, $input);
$assert($updated['execution_score'] === 100 && $updated['ai_status'] === 'LOCAL' && $updated['ai_analysis'] === LOCAL_ANALYSIS, 'edit recalculates and missing AI falls back');

$make = static function (string $time, string $r) use ($pdo): int {
    $stmt = $pdo->prepare('INSERT INTO trades (symbol,direction,trade_time,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes) VALUES (:symbol,:direction,:time,:r,:pnl,:url,:path,:raid,:ifvg,:entry,:be,:emotion,:self,:score,:analysis,:notes)');
    $stmt->execute(['symbol'=>'TEST','direction'=>'BUY','time'=>$time,'r'=>$r,'pnl'=>null,'url'=>'','path'=>'assets/demo-chart.svg','raid'=>1,'ifvg'=>1,'entry'=>1,'be'=>1,'emotion'=>'CALM','self'=>'CALM','score'=>100,'analysis'=>LOCAL_ANALYSIS,'notes'=>'integration historical test']);
    return (int) $pdo->lastInsertId();
};
$day = (new DateTimeImmutable('-60 days'))->format('Y-m-d');
$laterId = withJournalWrite($pdo, function () use ($make, $day, $pdo) {
    $id = $make($day . ' 10:08:00', '2.00');
    recomputeJournal($pdo);
    return $id;
});
$assert(findTrade($pdo, $laterId)['execution_score'] === 100, 'initial historical win has no earlier loss');
withJournalWrite($pdo, function () use ($make, $day, $pdo) {
    $make($day . ' 10:00:00', '-1.00');
    recomputeJournal($pdo);
});
$later = findTrade($pdo, $laterId);
$assert($later['execution_score'] === 50 && $later['emotion_tag'] === 'REVENGE' && $later['time_since_last_loss_mins'] === 8, 'backfilled loss updates later trade to forced revenge');
$same = withJournalWrite($pdo, function () use ($make, $day, $pdo) {
    $id = $make($day . ' 10:00:00', '0.00');
    recomputeJournal($pdo);
    return $id;
});
$assert(findTrade($pdo, $same)['time_since_last_loss_mins'] === 0, 'same timestamp tie resolved by id');
echo 'All integration checks passed. Test database preserved for inspection: ' . DB_NAME . "\n";
