<?php
declare(strict_types=1);

/**
 * Real HTTP integration, including actual PHP multipart uploads and CSRF cookies.
 * php -d xdebug.mode=off tests/model_http.php --write-test-data
 * Requires the isolated local MySQL instance on port 33079. No production config
 * or preview records are changed. The dedicated test DB and fixtures remain.
 */
if (PHP_SAPI !== 'cli' || !in_array('--write-test-data', $argv, true)) {
    fwrite(STDERR, "Use an isolated MySQL instance: php tests/model_http.php --write-test-data\n");
    exit(2);
}

const MODEL_HTTP_DATABASE = 'execution_journal_models_test';
const MODEL_HTTP_BASE = 'http://127.0.0.1:8019';
$root = dirname(__DIR__);
$runtime = __DIR__ . '/runtime';
if (!is_dir($runtime)) mkdir($runtime, 0750, true);
$cookies = $runtime . '/model-http-cookies.txt';
$server = null;
$checks = 0;

function modelHttpCheck(bool $pass, string $label): void
{
    global $checks;
    if (!$pass) throw new RuntimeException('FAIL: ' . $label);
    $checks++;
    echo 'PASS: ' . $label . "\n";
}

function modelHttpRequest(string $path, ?array $data = null, ?string $csrf = null, bool $multipart = false): array
{
    global $cookies;
    $curl = curl_init(MODEL_HTTP_BASE . $path);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_PROXY => '',
        CURLOPT_COOKIEJAR => $cookies, CURLOPT_COOKIEFILE => $cookies,
    ]);
    if ($data !== null) {
        $headers = ['X-CSRF-Token: ' . ($csrf ?? '')];
        if (!$multipart) $headers[] = 'Content-Type: application/json';
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $multipart ? $data : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => $headers,
        ]);
    }
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($body === false) throw new RuntimeException('HTTP transport failed: ' . $error);
    return ['status' => $status, 'body' => $body];
}

function modelHttpJson(string $path, ?array $data = null, ?string $csrf = null, bool $multipart = false): array
{
    $response = modelHttpRequest($path, $data, $csrf, $multipart);
    $response['json'] = json_decode($response['body'], true, 64, JSON_THROW_ON_ERROR);
    return $response;
}

function modelHttpPng(int $width = 160, int $height = 120): string
{
    $chunk = static fn(string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    $pixels = '';
    for ($y = 0; $y < $height; $y++) {
        $pixels .= "\0";
        for ($x = 0; $x < $width; $x++) {
            $pixels .= abs($y - (80 - intdiv($x, 3))) < 2 ? "\x00\xc8\x96" : "\x13\x16\x1c";
        }
    }
    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        . $chunk('IDAT', gzcompress($pixels, 6)) . $chunk('IEND', '');
}

try {
    // Fail if another service already occupies this test-only HTTP port.
    $socket = @fsockopen('127.0.0.1', 8019, $errno, $error, 0.2);
    if ($socket) {
        fclose($socket);
        throw new RuntimeException('Port 8019 is occupied; stop the previous isolated test server first.');
    }
    $admin = new PDO('mysql:host=127.0.0.1;port=33079;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // This exact fixed name is intentionally different from execution_journal and
    // execution_journal_preview. Never accept a DB name from environment/input.
    $admin->prepare('CREATE DATABASE IF NOT EXISTS execution_journal_models_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
    $pdo = new PDO('mysql:host=127.0.0.1;port=33079;dbname=' . MODEL_HTTP_DATABASE . ';charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $existing = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :database');
    $existing->execute(['database' => MODEL_HTTP_DATABASE]);
    if ((int) $existing->fetchColumn() !== 0) {
        throw new RuntimeException('The isolated execution_journal_models_test database is not empty. Refusing to overwrite prior test data.');
    }
    $schema = file_get_contents($root . '/setup.sql');
    if (!preg_match('~CREATE TABLE IF NOT EXISTS trades \([\s\S]+?\) ENGINE=InnoDB;~', $schema, $match)) {
        throw new RuntimeException('Unable to extract the trades schema from setup.sql.');
    }
    // Start with the previous schema to exercise the real automatic migration.
    $tradeDdl = preg_replace('/^  (?:model_id|model_snapshot|self_checks|evaluation_source|session_plan_id|aligned_with_bias|plan_penalty_points|plan_violation_tags|KEY idx_trades_model|KEY idx_trades_session_plan|CONSTRAINT fk_trades_session_plan) .*\R/m', '', $match[0]);
    $pdo->prepare($tradeDdl)->execute();
    $fixture = $runtime . '/model-http-fixture.png';
    file_put_contents($fixture, modelHttpPng());
    $invalid = $runtime . '/model-http-invalid.png';
    file_put_contents($invalid, "This is text, not an image.\n");
    $server = proc_open([
        PHP_BINARY, '-d', 'xdebug.mode=off', '-d', 'upload_max_filesize=16M',
        '-d', 'post_max_size=20M', '-S', '127.0.0.1:8019', __DIR__ . '/model-router.php',
    ], [0 => ['pipe', 'r'], 1 => ['file', $runtime . '/model-http-server.log', 'a'], 2 => ['file', $runtime . '/model-http-server.log', 'a']], $pipes, $root, null, ['bypass_shell' => true]);
    if (!is_resource($server)) throw new RuntimeException('Unable to start isolated PHP server.');
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $socket = @fsockopen('127.0.0.1', 8019, $errno, $error, 0.2);
        if ($socket) { fclose($socket); $ready = true; break; }
        usleep(100_000);
    }
    modelHttpCheck($ready, 'Isolated PHP server starts on localhost:8019');
    $page = modelHttpRequest('/index.php');
    modelHttpCheck($page['status'] === 200 && preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $page['body'], $token) === 1, 'GET page issues session cookie and CSRF token');
    $javascript = modelHttpRequest('/assets/app.js');
    modelHttpCheck($javascript['status'] === 200 && $javascript['body'] === file_get_contents($root . '/assets/app.js'), 'Test router serves the complete native JavaScript asset');
    $csrf = $token[1];
    $empty = modelHttpJson('/api.php?action=models');
    modelHttpCheck($empty['status'] === 200 && $empty['json']['models'] === [], 'Model library starts empty without strategy seeds');
    $columns = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = :database AND table_name = :table AND column_name IN (:model,:snapshot,:checks,:source)');
    $columns->execute(['database' => MODEL_HTTP_DATABASE, 'table' => 'trades', 'model' => 'model_id', 'snapshot' => 'model_snapshot', 'checks' => 'self_checks', 'source' => 'evaluation_source']);
    modelHttpCheck((int) $columns->fetchColumn() === 4, 'First API request upgrades all four model columns on legacy schema');
    $definition = [
        'name' => 'S1 HTTP test', 'description' => '仅用于隔离测试的自定义 Setup。',
        'rules' => [
            ['id' => 'context', 'label' => '用户自定条件 A', 'description' => '检查截图证据 A。', 'weight' => 70, 'violation' => 'NONE'],
            ['id' => 'trigger', 'label' => '用户自定条件 B', 'description' => '检查截图证据 B。', 'weight' => 30, 'violation' => 'NONE'],
        ],
    ];
    modelHttpCheck(modelHttpJson('/api.php?action=model_save', $definition)['status'] === 419, 'Missing CSRF prevents model writes');
    $created = modelHttpJson('/api.php?action=model_save', $definition, $csrf);
    modelHttpCheck($created['status'] === 200 && ($created['json']['ok'] ?? false), 'Model create API saves custom definition');
    $model = $created['json']['model'];
    modelHttpCheck($model['version'] === 1 && $model['is_active'] === 1 && $model['rules'][0]['weight'] === 70, 'Created model returns normalized rules and version 1');
    $badDefinition = $definition;
    $badDefinition['rules'][0]['weight'] = 69;
    modelHttpCheck(modelHttpJson('/api.php?action=model_save', $badDefinition, $csrf)['status'] === 422, 'Invalid model weights are rejected');
    $numericDefinition = $definition;
    $numericDefinition['rules'][0]['id'] = '0';
    modelHttpCheck(modelHttpJson('/api.php?action=model_save', $numericDefinition, $csrf)['status'] === 422, 'Numeric-only rule IDs are rejected to keep criterion maps as JSON objects');
    $list = modelHttpJson('/api.php?action=models');
    modelHttpCheck(count($list['json']['models']) === 1, 'Invalid save leaves library count unchanged');

    $tradeInput = [
        'source_type' => 'UPLOAD', 'tv_url' => '', 'symbol' => 'TEST', 'direction' => 'BUY',
        'trade_time' => (new DateTimeImmutable('-2 days', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d\TH:i:s'),
        'r_multiple' => '-1.00', 'net_pnl' => '', 'emotion_tag' => 'CALM',
        'notes' => '隔离 HTTP 测试，非真实成交。', 'model_id' => (string) $model['id'], 'model_version' => '1',
        'self_checks' => json_encode(['context' => 1, 'trigger' => 0], JSON_THROW_ON_ERROR),
        'screenshot' => new CURLFile($fixture, 'image/png', 'screenshot.png'),
    ];
    $planDate = substr($tradeInput['trade_time'], 0, 10);
    $plan = modelHttpJson('/api.php?action=session_plan_save', [
        'trade_date'=>$planDate, 'target_session'=>['London'], 'news_alert'=>'无重大新闻',
        'mental_state'=>'冷静专注', 'watchlist_pairs'=>['NAS100'], 'htf_bias'=>'Range',
        'liquidity_targets'=>'通用模型 HTTP 测试计划。', 'pre_chart_url'=>'',
        'max_daily_loss_r'=>'-99.00', 'max_trades_limit'=>255,
    ], $csrf);
    modelHttpCheck($plan['status'] === 200, 'Save isolated session plan for model scoring fixture');
    $lockedPlan = modelHttpJson('/api.php?action=session_plan_lock', ['trade_date'=>$planDate], $csrf);
    modelHttpCheck($lockedPlan['status'] === 200 && $lockedPlan['json']['plan']['is_locked'] === 1, 'Lock model fixture plan before import');
    $import = modelHttpJson('/tv_import_and_analyze.php', $tradeInput, $csrf, true);
    modelHttpCheck($import['status'] === 200 && ($import['json']['ok'] ?? false), 'Actual multipart PNG upload archives and creates trade');
    $trade = $import['json']['trade'];
    modelHttpCheck($trade['execution_score'] === 70 && $trade['emotion_tag'] === 'CALM', 'Custom weights score 70 with no hardcoded model penalty');
    modelHttpCheck($trade['evaluation_source'] === 'UPLOAD' && $trade['model_snapshot']['version'] === 1 && $trade['model_id'] === $model['id'], 'Trade pins chosen model version and screenshot source');
    modelHttpCheck($trade['ai_status'] === 'LOCAL' && $trade['ai_checks'] === ['context' => 'UNKNOWN', 'trigger' => 'UNKNOWN'], 'Empty API key saves complete local audit keyed to custom criteria');
    $archive = modelHttpRequest('/' . $trade['local_image_path']);
    modelHttpCheck($archive['status'] === 200 && $archive['body'] === file_get_contents($fixture), 'Archived full-resolution PNG is served unchanged from isolated upload directory');
    $saved = modelHttpJson('/api.php?action=model_save', $definition + ['id' => $model['id'], 'version' => 1], $csrf);
    modelHttpCheck($saved['status'] === 200 && $saved['json']['model']['version'] === 2, 'Optimistic model edit increments version');
    $model2 = $saved['json']['model'];
    $edited = $definition;
    $edited['id'] = $model['id']; $edited['version'] = 2;
    $edited['name'] = 'S1 HTTP edited';
    $edited['rules'][0]['weight'] = 10; $edited['rules'][1]['weight'] = 90;
    $saved3 = modelHttpJson('/api.php?action=model_save', $edited, $csrf);
    modelHttpCheck($saved3['status'] === 200 && $saved3['json']['model']['version'] === 3, 'Model library supports changing weights in later versions');
    $staleSave = modelHttpJson('/api.php?action=model_save', $edited, $csrf);
    modelHttpCheck($staleSave['status'] === 409 && !$staleSave['json']['ok'], 'Stale model edit returns conflict and cannot overwrite a newer version');
    $dashboard = modelHttpJson('/api.php?action=dashboard');
    $original = $dashboard['json']['trades'][0];
    modelHttpCheck($original['model_snapshot']['name'] === 'S1 HTTP test' && $original['model_snapshot']['rules'][0]['weight'] === 70 && $original['execution_score'] === 70, 'Model edits preserve historical snapshot, name, weights, and score');
    $staleImport = modelHttpJson('/tv_import_and_analyze.php', $tradeInput, $csrf, true);
    modelHttpCheck($staleImport['status'] === 422 && !$staleImport['json']['ok'], 'Import with a stale selected model version is rejected');
    $review = modelHttpJson('/api.php?action=update', ['id' => $trade['id'], 'emotion_tag' => 'CALM', 'notes' => '旧版本快照重新复盘。', 'self_checks' => ['context' => 1, 'trigger' => 1]], $csrf);
    modelHttpCheck($review['status'] === 200 && $review['json']['trade']['execution_score'] === 100 && $review['json']['trade']['model_snapshot']['version'] === 1, 'Existing trade review uses its original snapshot after library edits');
    $partial = modelHttpJson('/api.php?action=update', ['id' => $trade['id'], 'emotion_tag' => 'CALM', 'self_checks' => ['context' => 1, 'trigger' => 0]], $csrf);
    modelHttpCheck($partial['status'] === 200 && $partial['json']['trade']['execution_score'] === 70, 'Rescore retains original 70/30 weights instead of current 10/90');
    $staleArchive = modelHttpJson('/api.php?action=model_archive', ['id' => $model['id'], 'version' => 1], $csrf);
    modelHttpCheck($staleArchive['status'] === 409 && !$staleArchive['json']['ok'], 'Stale archive returns conflict and cannot modify model state');
    $archived = modelHttpJson('/api.php?action=model_archive', ['id' => $model['id'], 'version' => 3], $csrf);
    modelHttpCheck($archived['status'] === 200 && $archived['json']['model']['is_active'] === 0 && $archived['json']['model']['version'] === 4, 'Archive preserves model and increments version');
    $tradeInput['model_version'] = '4';
    modelHttpCheck(modelHttpJson('/tv_import_and_analyze.php', $tradeInput, $csrf, true)['status'] === 422, 'Archived model cannot be used for a new trade');
    $archivedReview = modelHttpJson('/api.php?action=update', ['id' => $trade['id'], 'emotion_tag' => 'CALM', 'self_checks' => ['context' => 1, 'trigger' => 0]], $csrf);
    modelHttpCheck($archivedReview['status'] === 200 && $archivedReview['json']['trade']['execution_score'] === 70, 'Archiving does not prevent review of an existing snapshot');
    $second = modelHttpJson('/api.php?action=model_save', array_replace($definition, ['name' => 'S2 HTTP test']), $csrf);
    $active = $second['json']['model'];
    $tradeInput['model_id'] = (string) $active['id']; $tradeInput['model_version'] = '1';
    $tradeInput['screenshot'] = new CURLFile($invalid, 'image/png', 'forged.png');
    $invalidImport = modelHttpJson('/tv_import_and_analyze.php', $tradeInput, $csrf, true);
    modelHttpCheck($invalidImport['status'] === 422 && !$invalidImport['json']['ok'], 'Forged image MIME and invalid image bytes are rejected');
    $final = modelHttpJson('/api.php?action=dashboard');
    modelHttpCheck(count($final['json']['trades']) === 1 && count($final['json']['charts']['discipline']['values']) === 1 && array_sum($final['json']['charts']['score_bands']['counts']) === 1, 'Rejected imports do not insert trades; all dashboard charts reflect saved record');
    $all = modelHttpJson('/api.php?action=models');
    modelHttpCheck(count($all['json']['models']) === 2 && count(array_filter($all['json']['models'], static fn(array $m): bool => $m['is_active'] === 0)) === 1, 'Archived definitions remain in model library history');
    echo "All $checks model HTTP integration checks passed. Only " . MODEL_HTTP_DATABASE . " and tests/runtime were written.\n";
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if (is_file($cookies)) unlink($cookies);
}
