<?php
declare(strict_types=1);
// Start a separate local test deployment. Mutations require this explicit CLI flag.
if (!in_array('--write-test-data', $argv, true)) {
    fwrite(STDERR, "Run only against an isolated test database: php tests/http.php --write-test-data\n");
    exit(2);
}
$base = rtrim(getenv('EXECUTION_TEST_URL') ?: 'http://127.0.0.1:8017', '/');
if (!preg_match('~^http://(?:127\.0\.0\.1|localhost):[0-9]+$~D', $base)) {
    throw new RuntimeException('Only a loopback test server is supported.');
}
$cookies = tempnam(sys_get_temp_dir(), 'execution_http_');
function httpTestRequest(string $path, ?array $body = null, ?string $csrf = null): array
{
    global $base, $cookies;
    $curl = curl_init($base . $path);
    $headers = [];
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>100, CURLOPT_COOKIEJAR=>$cookies, CURLOPT_COOKIEFILE=>$cookies, CURLOPT_PROXY=>'', CURLOPT_HEADERFUNCTION=>static function ($curl, $line) use (&$headers) {
        if (str_contains($line, ':')) {
            [$key, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($key))] = trim($value);
        }
        return strlen($line);
    }]);
    if ($body !== null) {
        curl_setopt_array($curl, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($body, JSON_THROW_ON_ERROR), CURLOPT_HTTPHEADER=>['Content-Type: application/json', 'X-CSRF-Token: ' . ($csrf ?? '')]]);
    }
    $result = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($result === false) {
        throw new RuntimeException('HTTP transport: ' . curl_error($curl));
    }
    curl_close($curl);
    return [$status, $result, $headers];
}
function httpCheck(bool $ok, string $name): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $name);
    }
    echo "PASS: $name\n";
}
try {
    [$status, $html] = httpTestRequest('/');
    httpCheck($status === 200 && preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $html, $match) === 1, 'HTML and CSRF token');
    $csrf = $match[1];
    foreach (['/config.php','/setup.sql','/lib/journal.php','/tests/run.php','/uploads/.htaccess','/.git/config'] as $path) {
        httpCheck(httpTestRequest($path)[0] === 404, 'Protected resource ' . $path);
    }
    httpCheck(httpTestRequest('/assets/app.js')[0] === 200, 'Native JavaScript served');
    httpCheck(httpTestRequest('/api.php?action=update', ['id'=>1])[0] === 419, 'Missing CSRF blocked');
    httpCheck(httpTestRequest('/tv_import_and_analyze.php', ['symbol'=>'INVALID'], $csrf)[0] === 422, 'Invalid import rejected without database mutation');
    $data = json_decode(httpTestRequest('/api.php?action=dashboard')[1], true, 64, JSON_THROW_ON_ERROR);
    $demo = null;
    foreach ($data['trades'] as $trade) {
        if (($trade['seed_key'] ?? '') === 'demo-early-be') { $demo = $trade; break; }
    }
    httpCheck($demo !== null, 'Find isolated early-BE fixture (load tests/fixtures/demo_trades.sql into this test deployment first)');
    $payload = ['id'=>$demo['id'], 'emotion_tag'=>'CALM', 'notes'=>$demo['notes']] + array_fill_keys(['liquidity_raided','ifvg_formed','ifvg_limit_entry','mss_be_followed'],1);
    [$status, $body] = httpTestRequest('/api.php?action=update', $payload, $csrf);
    $saved = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
    httpCheck($status === 200 && $saved['trade']['execution_score'] === 100, 'Detail update persists score 100');
    $payload['mss_be_followed'] = 0;
    $payload['emotion_tag'] = 'EARLY_BE_PANIC';
    $restored = json_decode(httpTestRequest('/api.php?action=update', $payload, $csrf)[1], true, 64, JSON_THROW_ON_ERROR);
    httpCheck($restored['trade']['execution_score'] === 60, 'Restore fixture and recalculate');
    $modelInput = ['name'=>'HTTP 通用模型测试', 'description'=>'隔离集成测试使用；不预设任何交易策略。', 'rules'=>[
        ['id'=>'sample_rule', 'label'=>'用户自定测试条件', 'description'=>'仅检查模型选择、快照归档和本地加权评分流程。', 'weight'=>100, 'violation'=>'NONE'],
    ]];
    [$status, $modelBody] = httpTestRequest('/api.php?action=model_save', $modelInput, $csrf);
    $modelResult = json_decode($modelBody, true, 64, JSON_THROW_ON_ERROR);
    httpCheck($status === 200 && ($modelResult['ok'] ?? false), 'Create generic user-defined model for link import');
    $model = $modelResult['model'];
    $import = ['tv_url'=>'https://www.tradingview.com/x/YEc3xlVy/', 'symbol'=>'TEST', 'direction'=>'BUY', 'trade_time'=>(new DateTimeImmutable('-2 hours', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d\TH:i:s'), 'r_multiple'=>'0', 'net_pnl'=>null, 'emotion_tag'=>'CALM', 'notes'=>'【HTTP 集成测试】公开样本截图，不是真实成交记录。', 'model_id'=>$model['id'], 'model_version'=>$model['version'], 'self_checks'=>['sample_rule'=>1]];
    $planDate = substr($import['trade_time'], 0, 10);
    $planState = json_decode(httpTestRequest('/api.php?action=session_plan&date=' . $planDate)[1], true, 64, JSON_THROW_ON_ERROR);
    if (empty($planState['plan']['is_locked'])) {
        [$status, $planBody] = httpTestRequest('/api.php?action=session_plan_save', [
            'trade_date'=>$planDate, 'target_session'=>['London'], 'news_alert'=>'无重大新闻',
            'mental_state'=>'冷静专注', 'watchlist_pairs'=>['NAS100'], 'htf_bias'=>'Range',
            'liquidity_targets'=>'真实链接 HTTP 集成测试计划。', 'pre_chart_url'=>'',
            'max_daily_loss_r'=>'-99.00', 'max_trades_limit'=>255,
        ], $csrf);
        httpCheck($status === 200, 'Save isolated session plan for link import');
        [$status] = httpTestRequest('/api.php?action=session_plan_lock', ['trade_date'=>$planDate], $csrf);
        httpCheck($status === 200, 'Lock link import fixture plan');
    }
    [$status, $body] = httpTestRequest('/tv_import_and_analyze.php', $import, $csrf);
    $created = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
    httpCheck($status === 200 && ($created['ok'] ?? false) && $created['trade']['execution_score'] === 100, 'TradingView import completes local scoring and insert');
    httpCheck($created['trade']['ai_status'] === 'LOCAL' && $created['trade']['net_pnl'] === null, 'Local audit and absent amount preserved');
    httpCheck($created['trade']['model_id'] === $model['id'] && $created['trade']['model_snapshot']['version'] === $model['version']
        && $created['trade']['model_snapshot']['rules'] === $model['rules'] && $created['trade']['self_checks'] === ['sample_rule'=>1], 'TradingView link review stores selected custom model snapshot and checks');
    [$status, $image] = httpTestRequest('/' . $created['trade']['local_image_path']);
    httpCheck($status === 200 && str_starts_with($image,"\x89PNG\r\n\x1a\n"), 'Archived PNG actually served locally');
    $after = json_decode(httpTestRequest('/api.php?action=dashboard')[1], true, 64, JSON_THROW_ON_ERROR);
    httpCheck(count($after['trades']) === count($data['trades']) + 1 && count($after['charts']['discipline']['values']) === count($after['trades']), 'Dashboard and charts refresh after insert');
    echo "All HTTP checks passed. A clearly marked test record remains in the isolated test database.\n";
} finally {
    @unlink($cookies);
}
