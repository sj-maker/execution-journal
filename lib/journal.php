<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/vision.php';
require_once __DIR__ . '/models.php';
require_once __DIR__ . '/session_plans.php';
require_once __DIR__ . '/post_trade_mental.php';

const SOP_FLAGS = ['liquidity_raided', 'ifvg_formed', 'ifvg_limit_entry', 'mss_be_followed'];
const EMOTION_TAGS = ['CALM', 'FOMO_CHASE', 'REVENGE', 'EARLY_BE_PANIC', 'BOREDOM'];

function inputText(array $input, string $key, int $maximum, string $default = ''): string
{
    $value = $input[$key] ?? $default;
    if (!is_string($value) || strlen($value) > $maximum) {
        throw new InvalidArgumentException('字段 ' . $key . ' 格式不正确或内容过长。');
    }
    return trim($value);
}

function inputDecimal(array $input, string $key, int $integerDigits, ?string $default = null): string
{
    $value = $input[$key] ?? $default;
    if ($value === '' && $default !== null) {
        $value = $default;
    }
    if ((!is_string($value) && !is_int($value) && !is_float($value))
        || !preg_match('/^[+-]?\d{1,' . $integerDigits . '}(?:\.\d{1,2})?$/D', trim((string) $value))) {
        throw new InvalidArgumentException($key === 'r_multiple' ? 'R 倍数需要为最多两位小数的有效数字。' : '净盈亏金额需要为最多两位小数的有效数字。');
    }
    return number_format((float) $value, 2, '.', '');
}

function validateTrade(array $input, bool $update = false): array
{
    $trade = validatePostTradeMental($input,$update);
    foreach (SOP_FLAGS as $flag) {
        $value = $input[$flag] ?? 0;
        if (!in_array($value, [0, 1, '0', '1', false, true], true)) {
            throw new InvalidArgumentException('SOP 勾选状态格式不正确。');
        }
        $trade[$flag] = (int) (bool) $value;
    }
    $emotion = inputText($input, 'emotion_tag', 32, 'CALM');
    if (!in_array($emotion, EMOTION_TAGS, true)) {
        throw new InvalidArgumentException('请选择有效的情绪标签。');
    }
    $trade['emotion_tag'] = $emotion;
    $trade['self_emotion_tag'] = $emotion;
    $trade['notes'] = inputText($input, 'notes', 40000);
    if ($update) {
        $id = $input['id'] ?? null;
        if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9]\d{0,9}$/D', (string) $id)) {
            throw new InvalidArgumentException('交易编号无效。');
        }
        $trade['id'] = (int) $id;
        return $trade;
    }
    $trade['symbol'] = strtoupper(inputText($input, 'symbol', 30));
    if (!preg_match('/^[A-Z0-9][A-Z0-9._\/ -]{0,29}$/D', $trade['symbol'])) {
        throw new InvalidArgumentException('请输入有效的交易品种，例如 NAS100、XAUUSD 或 EURUSD。');
    }
    $trade['direction'] = inputText($input, 'direction', 4);
    if (!in_array($trade['direction'], ['BUY', 'SELL'], true)) {
        throw new InvalidArgumentException('交易方向必须为 BUY 或 SELL。');
    }
    $rawTime = inputText($input, 'trade_time', 19);
    $date = false;
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s'] as $format) {
        $candidate = DateTimeImmutable::createFromFormat('!' . $format, $rawTime);
        if ($candidate !== false && $candidate->format($format) === $rawTime) {
            $date = $candidate;
            break;
        }
    }
    if ($date === false || (int) $date->format('Y') < 1000 || $date > new DateTimeImmutable('+1 minute')) {
        throw new InvalidArgumentException('开仓时间无效，且不能晚于当前时间。');
    }
    $trade['trade_time'] = $date->format('Y-m-d H:i:s');
    $trade['r_multiple'] = inputDecimal($input, 'r_multiple', 3);
    $trade['net_pnl'] = null; // Compatibility input is ignored: never persist a currency amount.
    $trade['tv_url'] = inputText($input, 'tv_url', 255);
    if ($trade['tv_url'] === '' && ($input['source_type'] ?? 'LINK') !== 'UPLOAD') {
        throw new InvalidArgumentException('请粘贴 TradingView 图表快照链接。');
    }
    return $trade;
}

/** 自评保留；AI 的 FAIL 只能否决对应项，UNKNOWN 不会凭空扣分。 */
function scoreTrade(array $trade, ?int $minutes = null): array
{
    if (($trade['audit_status'] ?? 'audited') === 'pending') {
        $gap=$minutes ?? ($trade['time_since_last_loss_mins'] ?? null);
        $revenge=($gap!==null && $gap>=0 && $gap<15) || ($trade['self_emotion_tag']??'CALM')==='REVENGE';
        return ['score'=>null,'base_score'=>null,'plan_penalty_points'=>(int)($trade['plan_penalty_points']??0),'emotion'=>$revenge?'REVENGE':'CALM','effective_flags'=>[],'revenge'=>$revenge,'fomo'=>false,'early'=>false];
    }
    if (!empty($trade['model_snapshot'])) return applySavedPlanPenalty(scoreModelTrade($trade, $minutes), $trade);
    if ($minutes === null && isset($trade['time_since_last_loss_mins'])) {
        $minutes = (int) $trade['time_since_last_loss_mins'];
    }
    $checks = $trade['ai_checks'] ?? [];
    if (is_string($checks)) {
        $checks = json_decode($checks, true);
    }
    $checks = is_array($checks) ? $checks : [];
    $effective = [];
    foreach (SOP_FLAGS as $flag) {
        $effective[$flag] = (int) (!empty($trade[$flag]) && ($checks[$flag] ?? 'UNKNOWN') !== 'FAIL');
    }
    $selfEmotion = $trade['self_emotion_tag'] ?? $trade['emotion_tag'] ?? 'CALM';
    $revenge = ($minutes !== null && $minutes >= 0 && $minutes < 15) || $selfEmotion === 'REVENGE';
    $fomo = !$effective['ifvg_limit_entry'] || $selfEmotion === 'FOMO_CHASE';
    $early = !$effective['mss_be_followed'] || $selfEmotion === 'EARLY_BE_PANIC';
    $score = max(0, min(100, array_sum($effective) * 25 - ($revenge ? 50 : 0) - ($fomo ? 40 : 0) - ($early ? 15 : 0)));
    $emotion = $revenge ? 'REVENGE' : ($fomo ? 'FOMO_CHASE' : ($early ? 'EARLY_BE_PANIC' : $selfEmotion));
    return applySavedPlanPenalty(['score' => $score, 'emotion' => $emotion, 'effective_flags' => $effective, 'revenge' => $revenge, 'fomo' => $fomo, 'early' => $early], $trade);
}

function applySavedPlanPenalty(array $result, array $trade): array
{
    $penalty = max(0, min(100, (int)($trade['plan_penalty_points'] ?? 0)));
    $result['base_score'] = $result['score'];
    $result['plan_penalty_points'] = $penalty;
    $result['score'] = max(0, $result['score'] - $penalty);
    return $result;
}

function safeVision(string $path, array $trade): array
{
    try {
        $result = analyzeVision($path, $trade);
        if (!is_array($result) || !isset($result['analysis'], $result['checks'], $result['status'])
            || !is_string($result['analysis']) || !is_array($result['checks'])
            || !in_array($result['status'], ['LOCAL', 'VERIFIED'], true)) return localVisionResult($trade);
        foreach (visionRuleIds($trade) as $id) {
            if (!in_array($result['checks'][$id] ?? null, ['PASS','FAIL','UNKNOWN'], true)) return localVisionResult($trade);
        }
        return $result;
    } catch (Throwable) { return localVisionResult($trade); }
}

function journalSelfChecks(mixed $input, array $snapshot): array
{
    if (is_string($input)) {
        try { $input = json_decode($input, true, 32, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new InvalidArgumentException('模型自评格式无效。'); }
    }
    if (!is_array($input)) throw new InvalidArgumentException('请按选定模型填写自评。');
    $ids = array_column($snapshot['rules'], 'id');
    if (array_diff(array_keys($input), $ids)) throw new InvalidArgumentException('自评与选定模型不一致，请重新选择模型。');
    $checks = [];
    foreach ($ids as $id) {
        $value = $input[$id] ?? 0;
        if (!in_array($value, [0,1,'0','1',false,true], true)) throw new InvalidArgumentException('模型自评必须为勾选状态。');
        $checks[$id] = (int)(bool)$value;
    }
    return $checks;
}

function journalSelectedModel(PDO $pdo, array $input): array
{
    $id = filter_var($input['model_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $version = filter_var($input['model_version'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id || !$version) throw new InvalidArgumentException('请先在 Setup Library 创建并选择一个交易模型。');
    $model = findSetupModel($pdo, $id);
    if (!$model || !$model['is_active']) throw new InvalidArgumentException('选定的交易模型不存在或已归档。');
    if ($model['version'] !== $version) throw new InvalidArgumentException('该模型已更新，请重新选择模型并填写自评。');
    return array_intersect_key($model, array_flip(['id','name','description','rules','version','reference_images']));
}

function recordAiStatus(string $status): void
{
    if (PHP_SAPI !== 'cli') {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['ai_last_status'] = $status;
        session_write_close();
    }
}

function previousLossMinutes(PDO $pdo, array $trade): ?int
{
    if (isset($trade['id'])) {
        $stmt = $pdo->prepare('SELECT trade_time FROM trades WHERE r_multiple < :zero_r AND (trade_time < :earlier_time OR (trade_time = :same_time AND id < :id)) ORDER BY trade_time DESC, id DESC LIMIT 1');
        $stmt->execute(['zero_r' => 0, 'earlier_time' => $trade['trade_time'], 'same_time' => $trade['trade_time'], 'id' => $trade['id']]);
    } else {
        $stmt = $pdo->prepare('SELECT trade_time FROM trades WHERE r_multiple < :zero_r AND trade_time <= :trade_time ORDER BY trade_time DESC, id DESC LIMIT 1');
        $stmt->execute(['zero_r' => 0, 'trade_time' => $trade['trade_time']]);
    }
    $last = $stmt->fetchColumn();
    return $last === false ? null : (int) floor(((new DateTimeImmutable($trade['trade_time']))->getTimestamp() - (new DateTimeImmutable($last))->getTimestamp()) / 60);
}

/** 同库所有写入使用同一锁，保证回填历史交易也能更新后续的行为判断。 */
function withJournalWrite(PDO $pdo, callable $operation): mixed
{
    $name = 'execution_journal_' . substr(hash('sha256', DB_NAME), 0, 30);
    $lock = $pdo->prepare('SELECT GET_LOCK(:name, :wait_seconds)');
    $lock->execute(['name' => $name, 'wait_seconds' => 10]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('另一笔交易正在保存，请稍后重新提交。');
    }
    try {
        $pdo->beginTransaction();
        $result = $operation();
        $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    } finally {
        try {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute(['name' => $name]);
        } catch (Throwable) {
            // 连接结束时 MySQL 也会释放命名锁，不能覆盖已提交的保存结果。
            error_log('Execution Journal lock release deferred to connection close.');
        }
    }
}

function recomputeJournal(PDO $pdo, ?array $onlyIds = null): void
{
    $select = $pdo->prepare('SELECT * FROM trades ORDER BY trade_time ASC, id ASC FOR UPDATE');
    $select->execute();
    $rows = $select->fetchAll();
    $update = $pdo->prepare('UPDATE trades SET time_since_last_loss_mins = :minutes, execution_score = :score, emotion_tag = :emotion WHERE id = :id');
    $lastLoss = null;
    $targets = $onlyIds === null ? null : array_fill_keys($onlyIds, true);
    foreach ($rows as $row) {
        $time = (new DateTimeImmutable($row['trade_time']))->getTimestamp();
        $minutes = $lastLoss === null ? null : (int) floor(($time - $lastLoss) / 60);
        $row['time_since_last_loss_mins'] = $minutes;
        $score = scoreTrade($row, $minutes);
        if ($targets === null || isset($targets[$row['id']])) $update->execute(['minutes' => $minutes, 'score' => $score['score'], 'emotion' => $score['emotion'], 'id' => $row['id']]);
        if ((float) $row['r_multiple'] < 0) {
            $lastLoss = $time;
        }
    }
}

function findTrade(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM trades WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $trade = $stmt->fetch();
    return $trade === false ? null : publicTrade($trade);
}

function publicTrade(array $trade): array
{
    foreach (array_merge(['id'], SOP_FLAGS) as $key) {
        $trade[$key] = (int) $trade[$key];
    }
    $trade['time_since_last_loss_mins'] = $trade['time_since_last_loss_mins'] === null ? null : (int) $trade['time_since_last_loss_mins'];
    $trade['audit_status'] = $trade['audit_status'] ?? 'audited';
    $trade['import_source'] = $trade['import_source'] ?? 'manual';
    $trade['post_trade_emotion'] = in_array($trade['post_trade_emotion']??null,POST_TRADE_EMOTIONS,true) ? $trade['post_trade_emotion'] : null;
    $trade['post_trade_notes'] = is_string($trade['post_trade_notes']??null) ? $trade['post_trade_notes'] : '';
    $trade['exit_reason']=$trade['exit_reason']??null;
    foreach(['planned_r','mfe_r','mae_r'] as $key)$trade[$key]=isset($trade[$key])?(float)$trade[$key]:null;
    foreach(['trade_time'=>'trade_open_ts','close_time'=>'trade_close_ts'] as $key=>$output){
        $date=isset($trade[$key])?DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$trade[$key],new DateTimeZone(APP_TIMEZONE)):false;
        $trade[$output]=$date?$date->getTimestamp():null;
    }
    $trade['execution_score'] = $trade['audit_status']==='pending' || $trade['execution_score']===null ? null : (int)$trade['execution_score'];
    $trade['r_multiple'] = (float) $trade['r_multiple'];
    $trade['net_pnl'] = null; // Historical currency stays in the database; public views are permanently R-only.
    $trade['session_plan_id'] = isset($trade['session_plan_id']) ? (int)$trade['session_plan_id'] : null;
    $trade['aligned_with_bias'] = (int)($trade['aligned_with_bias'] ?? 1);
    $trade['plan_penalty_points'] = (int)($trade['plan_penalty_points'] ?? 0);
    $trade['plan_violation_tags'] = $trade['plan_violation_tags'] ?? null;
    $trade['ai_checks'] = is_string($trade['ai_checks'] ?? null) ? (json_decode($trade['ai_checks'], true) ?: []) : ($trade['ai_checks'] ?? []);
    foreach (['model_snapshot','self_checks'] as $key) {
        $trade[$key] = is_string($trade[$key] ?? null) ? json_decode($trade[$key],true) : ($trade[$key] ?? null);
    }
    $trade['model_id'] = isset($trade['model_id']) ? (int)$trade['model_id'] : null;
    $behavior = scoreTrade($trade);
    $trade['base_execution_score'] = $behavior['base_score'];
    $trade['effective_flags'] = $behavior['effective_flags'];
    $trade['behavior'] = array_intersect_key($behavior, array_flip(['revenge','fomo','early']));
    return $trade;
}

function createTrade(PDO $pdo, array $input, ?array $upload = null): array
{
    $trade = validateTrade($input);
    $snapshot = journalSelectedModel($pdo, $input);
    $trade['model_id'] = $snapshot['id'];
    $trade['model_snapshot'] = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $trade['self_checks'] = json_encode(journalSelfChecks($input['self_checks'] ?? [], $snapshot), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $source = $input['source_type'] ?? 'LINK';
    if (!in_array($source,['LINK','UPLOAD'],true)) throw new InvalidArgumentException('请选择 TradingView 链接或截图上传。');
    $trade['evaluation_source'] = $source;
    if ($source === 'UPLOAD') $trade['tv_url'] = '';
    $minutes = previousLossMinutes($pdo, $trade);
    require_once __DIR__ . '/media.php';
    $path = $source === 'UPLOAD' ? archiveUploadedScreenshot($upload ?? []) : archiveTradingView($trade['tv_url']);
    $trade['local_image_path'] = $path;
    $vision = safeVision($path, $trade + ['time_since_last_loss_mins' => $minutes, 'ui_language'=>($input['language']??'zh-CN')==='en'?'en':'zh-CN']);
    recordAiStatus($vision['status']);
    $trade['ai_analysis'] = $vision['analysis'];
    $trade['ai_checks'] = json_encode($vision['checks'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $trade['ai_status'] = $vision['status'];
    try {
        $id = withJournalWrite($pdo, function () use ($pdo, $trade, $input): int {
            $trade += sessionTradeGate($pdo, $trade, $input);
            $insert = $pdo->prepare('INSERT INTO trades (symbol, direction, trade_time, r_multiple, tv_url, local_image_path, liquidity_raided, ifvg_formed, ifvg_limit_entry, mss_be_followed, emotion_tag, self_emotion_tag, execution_score, ai_analysis, ai_checks, ai_status, notes, post_trade_emotion, post_trade_notes, model_id, model_snapshot, self_checks, evaluation_source, session_plan_id, aligned_with_bias, plan_penalty_points, plan_violation_tags) VALUES (:symbol, :direction, :trade_time, :r_multiple, :tv_url, :local_image_path, :liquidity_raided, :ifvg_formed, :ifvg_limit_entry, :mss_be_followed, :emotion_tag, :self_emotion_tag, :execution_score, :ai_analysis, :ai_checks, :ai_status, :notes, :post_trade_emotion, :post_trade_notes, :model_id, :model_snapshot, :self_checks, :evaluation_source, :session_plan_id, :aligned_with_bias, :plan_penalty_points, :plan_violation_tags)');
            $insert->execute(array_diff_key($trade,['net_pnl'=>true]) + ['execution_score' => 0]);
            $id = (int) $pdo->lastInsertId();
            recomputeJournal($pdo);
            return $id;
        });
    } catch (Throwable $error) {
        // 仅清理本次下载且未入库的随机命名 PNG。
        if (preg_match('~^uploads/[a-zA-Z0-9_-]+\.png$~D', $path)) {
            @unlink(APP_ROOT . '/' . $path);
        }
        throw $error;
    }
    return findTrade($pdo, $id) ?? throw new RuntimeException('交易已保存，但读取结果失败，请刷新页面。');
}

function updateTrade(PDO $pdo, array $input): array
{
    $changes = validateTrade($input, true);
    $before = findTrade($pdo, $changes['id']);
    if ($before === null) {
        throw new InvalidArgumentException('未找到这笔交易，请刷新列表。');
    }
    if (($before['audit_status']??'audited')==='pending') throw new InvalidArgumentException('请先补充截图并选择模型，完成这笔导入订单的复盘。');
    if (!empty($before['model_snapshot'])) {
        $changes['self_checks'] = json_encode(journalSelfChecks($input['self_checks'] ?? [], $before['model_snapshot']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    $candidate = array_replace($before, $changes);
    $candidate['ui_language']=($input['language']??'zh-CN')==='en'?'en':'zh-CN';
    $candidate['time_since_last_loss_mins'] = previousLossMinutes($pdo, $candidate);
    $vision = !empty($before['model_snapshot']) ? safeVision((string)$before['local_image_path'], $candidate) : localVisionResult($candidate);
    recordAiStatus($vision['status']);
    $changes['ai_analysis'] = $vision['analysis'];
    $changes['ai_checks'] = json_encode($vision['checks'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $changes['ai_status'] = $vision['status'];
    withJournalWrite($pdo, function () use ($pdo, $changes): void {
        $custom = array_key_exists('self_checks', $changes) ? 'self_checks = :self_checks, ' : '';
        $custom .= postTradeMentalAssignments($changes);
        $update = $pdo->prepare('UPDATE trades SET ' . $custom . 'liquidity_raided = :liquidity_raided, ifvg_formed = :ifvg_formed, ifvg_limit_entry = :ifvg_limit_entry, mss_be_followed = :mss_be_followed, emotion_tag = :emotion_tag, self_emotion_tag = :self_emotion_tag, notes = :notes, ai_analysis = :ai_analysis, ai_checks = :ai_checks, ai_status = :ai_status WHERE id = :id');
        $update->execute($changes);
        recomputeJournal($pdo);
    });
    return findTrade($pdo, $changes['id']) ?? throw new RuntimeException('交易已更新，请刷新列表。');
}

function dashboard(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT * FROM trades ORDER BY trade_time ASC, id ASC');
    $stmt->execute();
    $rows = array_map('publicTrade', $stmt->fetchAll());
    $cutoff = (new DateTimeImmutable('-30 days'))->format('Y-m-d H:i:s');
    $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
    $totalScore = $revengeCount = $fomoCount = $auditedCount = $pendingCount = 0;
    $groups = ['sop' => ['total' => 0, 'wins' => 0, 'be' => 0], 'violation' => ['total' => 0, 'wins' => 0, 'be' => 0]];
    $discipline = ['labels' => [], 'values' => []];
    $bands = ['labels' => ['0–39 分', '40–59 分', '60–79 分', '80–100 分'], 'values' => [0, 0, 0, 0], 'counts' => [0, 0, 0, 0]];
    $running = 0;
    foreach ($rows as $row) {
        $behavior = scoreTrade($row);
        if ($row['trade_time'] >= $cutoff && $row['trade_time'] <= $now) {
            $revengeCount += (int) $behavior['revenge'];
            $fomoCount += (int) $behavior['fomo'];
        }
        if ($row['audit_status']==='pending' || $row['execution_score']===null) {$pendingCount++;continue;}
        $score=(int)$row['execution_score'];$totalScore+=$score;$auditedCount++;
        $key = $score >= 80 ? 'sop' : 'violation';
        $groups[$key]['total']++;
        $groups[$key]['wins'] += (int) ($row['r_multiple'] > 0);
        $groups[$key]['be'] += (int) ($row['r_multiple'] == 0);
        // 纪律收益完全独立于盈亏，违规惩罚可同时体现 FOMO 与 REVENGE。
        $delta = $behavior['revenge'] || $behavior['fomo']
            ? -(($behavior['revenge'] ? 50 : 0) + ($behavior['fomo'] ? 40 : 0))
            : ($score >= 80 ? 10 : -max(5, (int) round((100 - $score) / 5)));
        $running += $delta;
        $discipline['labels'][] = $row['trade_time'] . ' ' . $row['symbol'];
        $discipline['values'][] = $running;
        $band = $score < 40 ? 0 : ($score < 60 ? 1 : ($score < 80 ? 2 : 3));
        $bands['values'][$band] += $row['r_multiple'];
        $bands['counts'][$band]++;
    }
    foreach ($groups as &$group) {
        $group['win_rate'] = $group['total'] ? round($group['wins'] / $group['total'] * 100, 1) : null;
        $group['be_rate'] = $group['total'] ? round($group['be'] / $group['total'] * 100, 1) : null;
        unset($group['wins'], $group['be']);
    }
    unset($group);
    foreach ($bands['values'] as $index => &$value) {
        $value = $bands['counts'][$index] ? round($value / $bands['counts'][$index], 2) : null;
    }
    unset($value);
    $sessionToday=sessionPlanState($pdo, date('Y-m-d'));$mode=modeState();
    $revision=hash('sha256',json_encode([$rows,$sessionToday,$mode],JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
    return ['ok' => true, 'revision'=>$revision, 'trades' => array_reverse($rows), 'stats' => [
        'average_score' => $auditedCount ? round($totalScore / $auditedCount, 1) : null,
        'audited_count'=>$auditedCount,'pending_count'=>$pendingCount,
        'revenge_30d' => $revengeCount, 'fomo_30d' => $fomoCount,
        'sop' => $groups['sop'], 'violation' => $groups['violation'],
    ], 'charts' => ['discipline' => $discipline, 'score_bands' => $bands], 'pending_count'=>$pendingCount, 'mode' => $mode, 'session_today' => $sessionToday];
}

function modeState(): array
{
    $lastStatus = $_SESSION['ai_last_status'] ?? null;
    $enabled = aiConfigured() && $lastStatus !== 'LOCAL';
    return ['ai_enabled' => $enabled, 'configured' => aiConfigured(), 'last_status' => $lastStatus,
        'label' => $enabled ? 'AI 视觉审单已开启' : '纯本地评分模式'];
}
