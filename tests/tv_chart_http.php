<?php
declare(strict_types=1);

/**
 * Live public TradingView URL -> actual HTTP endpoint -> isolated MySQL + PNG.
 * php -d xdebug.mode=off tests/tv_chart_http.php --write-test-data
 * Uses only execution_journal_tv_url_test and tests/runtime/tv-url-http.
 * The dedicated DB must start empty; records remain available for inspection.
 */
if (PHP_SAPI !== 'cli' || !in_array('--write-test-data', $argv, true)) {
    fwrite(STDERR, "php tests/tv_chart_http.php --write-test-data\n");
    exit(2);
}

const TV_HTTP_DATABASE = 'execution_journal_tv_url_test';
const TV_HTTP_BASE = 'http://127.0.0.1:8027';
const TV_HTTP_URL = 'https://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/';
$root = dirname(__DIR__);
$runtime = __DIR__ . '/runtime/tv-url-http';
if (!is_dir($runtime)) mkdir($runtime, 0750, true);
$cookies = $runtime . '/cookies.txt';
$server = null;
$checks = 0;

function tvHttpCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
    echo 'PASS: ' . $message . "\n";
}

function tvHttpRequest(string $path, ?array $data = null, ?string $token = null, bool $multipart = false): array
{
    global $cookies;
    $curl = curl_init(TV_HTTP_BASE . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>65,
        CURLOPT_CONNECTTIMEOUT=>2, CURLOPT_PROXY=>'', CURLOPT_COOKIEJAR=>$cookies,
        CURLOPT_COOKIEFILE=>$cookies]);
    if ($data !== null) {
        $headers = ['X-CSRF-Token: ' . ($token ?? '')];
        if (!$multipart) $headers[] = 'Content-Type: application/json';
        curl_setopt_array($curl, [CURLOPT_POST=>true, CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_POSTFIELDS=>$multipart ? $data : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }
    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($body === false) throw new RuntimeException('HTTP transport: ' . $error);
    return ['status'=>$status, 'body'=>$body];
}

function tvHttpJson(string $path, ?array $data = null, ?string $token = null, bool $multipart = false): array
{
    $result = tvHttpRequest($path, $data, $token, $multipart);
    $result['json'] = json_decode($result['body'], true, 64, JSON_THROW_ON_ERROR);
    return $result;
}

function tvHttpScalar(PDO $pdo, string $sql): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute();
    return $statement->fetchColumn();
}

try {
    $socket = @fsockopen('127.0.0.1', 8027, $errno, $error, 0.2);
    if ($socket) { fclose($socket); throw new RuntimeException('Port 8027 is occupied.'); }
    $options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false];
    $admin = new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4', 'root', '', $options);
    $admin->prepare('CREATE DATABASE IF NOT EXISTS execution_journal_tv_url_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
    $pdo = new PDO('mysql:host=127.0.0.1;port=33079;dbname=' . TV_HTTP_DATABASE . ';charset=utf8mb4', 'root', '', $options);
    tvHttpCheck((int)tvHttpScalar($pdo, 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()') === 0,
        'Dedicated integration database starts empty');
    $previewCount = (int)tvHttpScalar($admin, 'SELECT COUNT(*) FROM execution_journal_preview.trades');
    tvHttpCheck($previewCount === 0, 'User preview journal contains no test or demo trades');

    $schema = str_replace(['CREATE DATABASE IF NOT EXISTS execution_journal', 'USE execution_journal;'],
        ['CREATE DATABASE IF NOT EXISTS ' . TV_HTTP_DATABASE, 'USE ' . TV_HTTP_DATABASE . ';'], file_get_contents($root . '/setup.sql'));
    $schema = preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m', '', $schema);
    foreach (explode(';', $schema) as $sql) if (trim($sql) !== '') $pdo->prepare($sql)->execute();
    tvHttpCheck((int)tvHttpScalar($pdo, 'SELECT COUNT(*) FROM trades') === 0,
        'Fresh setup creates no demonstration trades');

    $server = proc_open([PHP_BINARY, '-d', 'xdebug.mode=off', '-S', '127.0.0.1:8027', __DIR__ . '/tv-chart-router.php'],
        [0=>['pipe','r'], 1=>['file',$runtime . '/server.out.log','a'], 2=>['file',$runtime . '/server.err.log','a']],
        $pipes, $root, null, ['bypass_shell'=>true]);
    if (!is_resource($server)) throw new RuntimeException('Unable to start isolated PHP server.');
    fclose($pipes[0]);
    $ready = false;
    for ($i=0; $i<40; $i++) {
        $socket = @fsockopen('127.0.0.1', 8027, $errno, $error, 0.2);
        if ($socket) { fclose($socket); $ready=true; break; }
        usleep(100_000);
    }
    tvHttpCheck($ready, 'Isolated HTTP server starts on localhost:8027');
    $page = tvHttpRequest('/index.php');
    tvHttpCheck($page['status'] === 200 && preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $page['body'], $token) === 1,
        'Real page issues a session cookie and CSRF token');
    $csrf = $token[1];
    $created = tvHttpJson('/api.php?action=model_save', [
        'name'=>'Public URL integration criterion', 'description'=>'Isolated regression fixture only.',
        'rules'=>[['id'=>'custom', 'label'=>'User-defined condition', 'description'=>'Generic test criterion.', 'weight'=>100, 'violation'=>'NONE']],
    ], $csrf);
    tvHttpCheck($created['status'] === 200 && ($created['json']['ok'] ?? false), 'Custom model is created through the authenticated API');
    $model = $created['json']['model'];
    $input = [
        'source_type'=>'LINK', 'tv_url'=>TV_HTTP_URL, 'symbol'=>'NAS100', 'direction'=>'BUY',
        'trade_time'=>'2026-01-01T12:00:00', 'r_multiple'=>'2.50', 'emotion_tag'=>'CALM',
        'notes'=>'Isolated HTTP regression, not a user trade.', 'model_id'=>(string)$model['id'],
        'model_version'=>(string)$model['version'], 'self_checks'=>json_encode(['custom'=>1], JSON_THROW_ON_ERROR),
    ];
    $imported = tvHttpJson('/tv_import_and_analyze.php', $input, $csrf, true);
    tvHttpCheck($imported['status'] === 200 && ($imported['json']['ok'] ?? false),
        'Actual multipart endpoint accepts the exact supplied published-chart URL');
    $trade = $imported['json']['trade'];
    tvHttpCheck($trade['tv_url'] === TV_HTTP_URL && $trade['evaluation_source'] === 'LINK' && $trade['r_multiple'] === 2.5,
        'Original chart URL, link source and 2.5R are preserved');
    tvHttpCheck($trade['execution_score'] === 85 && $trade['plan_penalty_points'] === 15 && $trade['session_plan_id'] === null,
        '100-point custom criterion receives the existing 15-point no-plan deduction');
    tvHttpCheck($trade['ai_status'] === 'LOCAL' && $trade['ai_checks'] === ['custom'=>'UNKNOWN']
        && $imported['json']['mode']['ai_enabled'] === false,
        'Empty API key completes local scoring without an AI request');
    tvHttpCheck((bool)preg_match('~^uploads/[A-Za-z0-9_-]+\.png$~D', $trade['local_image_path']),
        'Remote chart is stored using a random local PNG path');
    $file = $runtime . '/' . $trade['local_image_path'];
    $size = getimagesize($file);
    tvHttpCheck($size !== false && $size[2] === IMAGETYPE_PNG && $size[0] === 1829 && $size[1] === 998,
        'Archive is the full 1829 by 998 PNG rather than a social preview');
    $image = tvHttpRequest('/' . $trade['local_image_path']);
    tvHttpCheck($image['status'] === 200 && $image['body'] === file_get_contents($file),
        'Archived original chart image is served unchanged through HTTP');
    $dashboard = tvHttpJson('/api.php?action=dashboard');
    tvHttpCheck($dashboard['status'] === 200 && count($dashboard['json']['trades']) === 1
        && count($dashboard['json']['charts']['discipline']['values']) === 1
        && array_sum($dashboard['json']['charts']['score_bands']['counts']) === 1,
        'Saved URL trade appears in dashboard and both chart datasets');
    tvHttpCheck((int)tvHttpScalar($pdo, 'SELECT COUNT(*) FROM trades') === 1
        && (string)tvHttpScalar($pdo, 'SELECT tv_url FROM trades LIMIT 1') === TV_HTTP_URL,
        'Only one isolated trade was inserted with the exact original URL');
    tvHttpCheck((int)tvHttpScalar($admin, 'SELECT COUNT(*) FROM execution_journal_preview.trades') === $previewCount,
        'User preview journal remains empty and untouched');
    echo "All $checks TradingView URL HTTP integration checks passed. Only " . TV_HTTP_DATABASE . " and tests/runtime were written.\n";
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if (is_file($cookies)) unlink($cookies);
}
