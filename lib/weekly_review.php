<?php
declare(strict_types=1);

/** A selected calendar date identifies its local Monday-Sunday review window. */
function weeklyReviewWeek(mixed $value): array
{
    if (!is_string($value)) throw new InvalidArgumentException('请选择有效的复盘周日期。');
    $zone = new DateTimeZone(APP_TIMEZONE);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
    if (!$date || $date->format('Y-m-d') !== $value || (int)$date->format('Y') < 1001 || (int)$date->format('Y') > 9998) {
        throw new InvalidArgumentException('复盘周日期格式无效。');
    }
    $start = $date->modify('-' . ((int)$date->format('N') - 1) . ' days');
    $today = new DateTimeImmutable('today', $zone);
    return [
        'start'=>$start->format('Y-m-d'), 'end'=>$start->modify('+6 days')->format('Y-m-d'),
        'end_exclusive'=>$start->modify('+7 days')->format('Y-m-d'),
        'previous_start'=>$start->modify('-7 days')->format('Y-m-d'),
        'next_start'=>$start->modify('+7 days')->format('Y-m-d'),
        'is_current'=>$today >= $start && $today < $start->modify('+7 days'),
    ];
}

/** Accept only bounded personal reflection fields; no generated financial text is saved. */
function validateWeeklyReview(array $input): array
{
    $week = weeklyReviewWeek($input['week_start'] ?? $input['date'] ?? null);
    $data = ['week_start'=>$week['start']];
    foreach (['wins','lessons','next_week_focus','action_plan'] as $key) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !preg_match('//u', $value)
            || (function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) > 8000
            || strlen($value) > 32000 || str_contains($value, "\0")) {
            throw new InvalidArgumentException('每周复盘文本格式无效，单项最多 8000 字。');
        }
        $data[$key] = trim($value);
    }
    return $data;
}

function weeklyReviewRead(PDO $pdo, string $weekStart): ?array
{
    $query = $pdo->prepare('SELECT week_start,wins,lessons,next_week_focus,action_plan,updated_at FROM weekly_reviews WHERE week_start=:week_start');
    $query->execute(['week_start'=>$weekStart]);
    $review = $query->fetch(PDO::FETCH_ASSOC);
    return $review === false ? null : $review;
}

function saveWeeklyReview(PDO $pdo, array $input): array
{
    $data = validateWeeklyReview($input);
    return withJournalWrite($pdo, function () use ($pdo, $data): array {
        $query = $pdo->prepare('INSERT INTO weekly_reviews (week_start,wins,lessons,next_week_focus,action_plan) VALUES (:week_start,:wins,:lessons,:next_week_focus,:action_plan) ON DUPLICATE KEY UPDATE wins=VALUES(wins),lessons=VALUES(lessons),next_week_focus=VALUES(next_week_focus),action_plan=VALUES(action_plan)');
        $query->execute($data);
        return weeklyReviewRead($pdo, $data['week_start']) ?? throw new RuntimeException('每周复盘已保存，请重新读取。');
    });
}

/** Calculate execution habits from saved model versions, never from today's library. */
function weeklyReviewAggregate(array $trades, array $plans, string $selectedDate): array
{
    $week = weeklyReviewWeek($selectedDate);
    $start = $week['start'];
    $end = $week['end_exclusive'];
    $stats = ['trade_count'=>0,'audited_count'=>0,'pending_count'=>0,'active_days'=>0,
        'total_r'=>0.0,'average_score'=>null,'wins'=>0,'losses'=>0,'breakevens'=>0,
        'win_rate'=>null,'decided_win_rate'=>null,'perfect_count'=>0];
    $daily = [];
    $day = new DateTimeImmutable($start, new DateTimeZone(APP_TIMEZONE));
    for ($i=0; $i<7; $i++) $daily[$day->modify('+' . $i . ' days')->format('Y-m-d')] = [
        'date'=>$day->modify('+' . $i . ' days')->format('Y-m-d'), 'trade_count'=>0, 'total_r'=>0.0,
        'average_score'=>null, 'pending_count'=>0, '_r_cents'=>0, '_score_sum'=>0, '_audited'=>0,
    ];
    $behaviorLabels = ['revenge'=>'报复性交易','fomo'=>'FOMO 追单','early_be'=>'提前移保本',
        'no_plan'=>'无计划交易','bias_deviation'=>'逆势偏离 Bias','over_limit'=>'超限强行开单'];
    $behaviors = [];
    foreach ($behaviorLabels as $key=>$label) $behaviors[$key] = ['key'=>$key,'label'=>$label,'count'=>0];
    $groups = $rules = $activeDays = [];
    $rCents = $scoreSum = $linked = $aligned = 0;
    $normalLosingExecutions = 0;
    foreach ($trades as $trade) {
        $date = substr((string)($trade['trade_time'] ?? ''), 0, 10);
        if ($date < $start || $date >= $end || !isset($daily[$date])) continue;
        $pending = ($trade['audit_status'] ?? 'audited') === 'pending' || !isset($trade['execution_score']);
        $r = (int)round((float)($trade['r_multiple'] ?? 0) * 100);
        $stats['trade_count']++;
        $stats[$r > 0 ? 'wins' : ($r < 0 ? 'losses' : 'breakevens')]++;
        $rCents += $r;
        $daily[$date]['trade_count']++;
        $daily[$date]['_r_cents'] += $r;
        $activeDays[$date] = true;
        if (!empty($trade['session_plan_id'])) {
            $linked++;
            $aligned += !empty($trade['aligned_with_bias']) ? 1 : 0;
        }
        $behavior = scoreTrade($trade);
        foreach (['revenge'=>'revenge','fomo'=>'fomo','early_be'=>'early'] as $key=>$field) {
            if (!empty($behavior[$field])) $behaviors[$key]['count']++;
        }
        $tags = (string)($trade['plan_violation_tags'] ?? '');
        foreach (['no_plan'=>'无计划交易','bias_deviation'=>'逆势偏离Bias','over_limit'=>'超限强行开单'] as $key=>$needle) {
            if (str_contains($tags,$needle)) $behaviors[$key]['count']++;
        }
        $snapshot = modelArrayValue($trade['model_snapshot'] ?? null);
        $modelId = isset($snapshot['id']) ? (int)$snapshot['id'] : (isset($trade['model_id']) ? (int)$trade['model_id'] : null);
        $name = is_string($snapshot['name'] ?? null) ? $snapshot['name'] : ($pending ? '未选择模型' : '历史模型');
        $version = isset($snapshot['version']) ? (int)$snapshot['version'] : null;
        $groupKey = json_encode([$modelId,$name,$version], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!isset($groups[$groupKey])) $groups[$groupKey] = [
            'model_id'=>$modelId,'name'=>$name,'version'=>$version,'trade_count'=>0,'audited_count'=>0,
            'total_r'=>0.0,'average_score'=>null,'win_rate'=>null,'_r_cents'=>0,'_score_sum'=>0,'_wins'=>0,
        ];
        $group =& $groups[$groupKey];
        $group['trade_count']++;
        $group['_r_cents'] += $r;
        $group['_wins'] += $r > 0 ? 1 : 0;
        if ($pending) {
            $stats['pending_count']++;
            $daily[$date]['pending_count']++;
        } else {
            $score = max(0, min(100, (int)$trade['execution_score']));
            $stats['audited_count']++;
            $scoreSum += $score;
            $stats['perfect_count'] += $score >= 80 ? 1 : 0;
            $normalLosingExecutions += $r < 0 && $score >= 80 ? 1 : 0;
            $daily[$date]['_score_sum'] += $score;
            $daily[$date]['_audited']++;
            $group['audited_count']++;
            $group['_score_sum'] += $score;
            foreach ($snapshot['rules'] ?? [] as $rule) {
                if (!is_array($rule) || !is_string($rule['id'] ?? null) || !is_string($rule['label'] ?? null)) continue;
                $key = $groupKey . ':' . $rule['id'];
                if (!isset($rules[$key])) $rules[$key] = [
                    'key'=>$key,'model_name'=>$name,'version'=>$version,'rule_id'=>$rule['id'],
                    'label'=>$rule['label'],'failed_count'=>0,'sample_count'=>0,
                ];
                $rules[$key]['sample_count']++;
                if (empty($behavior['effective_flags'][$rule['id']])) $rules[$key]['failed_count']++;
            }
        }
        unset($group);
    }
    $stats['active_days'] = count($activeDays);
    $stats['total_r'] = $rCents/100;
    $stats['average_score'] = $stats['audited_count'] ? round($scoreSum/$stats['audited_count'],1) : null;
    $stats['win_rate'] = $stats['trade_count'] ? round($stats['wins']/$stats['trade_count']*100,1) : null;
    $decided = $stats['wins']+$stats['losses'];
    $stats['decided_win_rate'] = $decided ? round($stats['wins']/$decided*100,1) : null;
    foreach ($daily as &$row) {
        $row['total_r'] = $row['_r_cents']/100;
        $row['average_score'] = $row['_audited'] ? round($row['_score_sum']/$row['_audited'],1) : null;
        unset($row['_r_cents'],$row['_score_sum'],$row['_audited']);
    }
    unset($row);
    foreach ($groups as &$group) {
        $group['total_r'] = $group['_r_cents']/100;
        $group['average_score'] = $group['audited_count'] ? round($group['_score_sum']/$group['audited_count'],1) : null;
        $group['win_rate'] = round($group['_wins']/$group['trade_count']*100,1);
        unset($group['_r_cents'],$group['_score_sum'],$group['_wins']);
    }
    unset($group);
    $groups = array_values($groups);
    usort($groups, static fn(array $a,array $b):int=>$b['trade_count']<=>$a['trade_count'] ?: strcmp($a['name'],$b['name']));
    $rules = array_values(array_filter($rules,static fn(array $rule):bool=>$rule['failed_count']>0));
    usort($rules,static fn(array $a,array $b):int=>$b['failed_count']<=>$a['failed_count'] ?: strcmp($a['key'],$b['key']));
    $planSummary = ['plan_count'=>0,'locked_count'=>0,'reviewed_count'=>0,'linked_trades'=>$linked,
        'aligned_trades'=>$aligned,'alignment_percent'=>$linked ? round($aligned/$linked*100,1) : null,'fully_followed_count'=>0];
    foreach ($plans as $plan) {
        $date = (string)($plan['trade_date'] ?? '');
        if ($date < $start || $date >= $end) continue;
        $planSummary['plan_count']++;
        $planSummary['locked_count'] += !empty($plan['is_locked']) ? 1 : 0;
        $planSummary['reviewed_count'] += in_array($plan['followed_plan']??null,['Full','Partial','None'],true) ? 1 : 0;
        $planSummary['fully_followed_count'] += ($plan['followed_plan']??null)==='Full' ? 1 : 0;
    }
    return ['stats'=>$stats,'daily'=>array_values($daily),'behaviors'=>array_values($behaviors),
        'model_groups'=>$groups,'rule_failures'=>$rules,'plan_summary'=>$planSummary,
        'insight'=>weeklyReviewInsight($stats,array_values($behaviors),$rules,$normalLosingExecutions)];
}

function weeklyReviewInsight(array $stats, array $behaviors, array $rules, int $normalLosses = 0): array
{
    $observations = ['所有结果按开仓日期归入本周，包含待复盘订单；平均执行分仅统计已复盘订单。'];
    if (!$stats['trade_count']) return ['status'=>'empty','headline'=>'本周暂无交易记录',
        'observations'=>['选择有交易记录的周，或先记录本周的观察与下周目标。'],
        'suggested_focus'=>'下周先锁定盘前计划，并为每个关键决策保留截图。'];
    if ($stats['pending_count']) $observations[] = '待复盘订单尚不能代表执行质量，请补齐模型自评和截图。';
    if ($normalLosses) $observations[] = '本周存在高执行分的正常亏损，复盘重点应放在过程而非单笔结果。';
    $ranked = $behaviors;
    usort($ranked,static fn(array $a,array $b):int=>$b['count']<=>$a['count']);
    $top = $ranked[0] ?? ['count'=>0,'key'=>''];
    $focus = [
        'revenge'=>'下周亏损后先完成冷静期与复盘，再决定是否继续记录新交易。',
        'fomo'=>'下周入场前先核对自己的模型条件，缺少条件时记录观察而不是追单。',
        'early_be'=>'下周调整止损前先核对模型条件，并保存调整前后的证据。',
        'no_plan'=>'下周每个交易日前先锁定计划，再记录新交易。',
        'bias_deviation'=>'下周入场前核对已锁定的方向，偏离时先写清原因。',
        'over_limit'=>'下周触及笔数或亏损红线后，转入盘后复盘。',
    ];
    $repeated = $top['count'] >= 2;
    if ($repeated) $observations[] = '相同行为在本周重复出现，优先选择一项行为建立具体检查步骤。';
    if ($rules) $observations[] = '模型标准统计使用每笔交易保存的版本，标准漏项包含自评未勾选和 AI 明确否决。';
    return [
        'status'=>$stats['pending_count'] ? 'pending' : ($top['count'] ? 'attention' : 'steady'),
        'headline'=>$stats['pending_count'] ? '先补齐待复盘订单' : ($repeated ? '优先处理重复违规' : '保持可重复的执行过程'),
        'observations'=>$observations,
        'suggested_focus'=>$stats['pending_count'] ? '先补齐本周待复盘订单的截图与 SOP，再确定下周的一项改进行为。'
            : ($top['count'] ? $focus[$top['key']] : ($rules ? '下周只选择一项最常漏掉的模型标准，入场前逐条核对并留存证据。' : '下周继续按已锁定的计划执行，并保留入场、管理和离场证据。')),
    ];
}

function weeklyReviewState(PDO $pdo, string $date): array
{
    $week = weeklyReviewWeek($date);
    // Explicit columns exclude the legacy compatibility currency field entirely.
    $columns = 'id,symbol,direction,trade_time,r_multiple,time_since_last_loss_mins,execution_score,audit_status,model_id,model_snapshot,self_checks,ai_checks,self_emotion_tag,emotion_tag,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,session_plan_id,aligned_with_bias,plan_penalty_points,plan_violation_tags';
    $query = $pdo->prepare('SELECT ' . $columns . ' FROM trades WHERE trade_time>=:start_time AND trade_time<:end_time ORDER BY trade_time ASC,id ASC');
    $query->execute(['start_time'=>$week['previous_start'].' 00:00:00','end_time'=>$week['end_exclusive'].' 00:00:00']);
    $trades = $query->fetchAll(PDO::FETCH_ASSOC);
    $planQuery = $pdo->prepare('SELECT id,trade_date,is_locked,followed_plan FROM session_plans WHERE trade_date>=:start_date AND trade_date<:end_date ORDER BY trade_date ASC');
    $planQuery->execute(['start_date'=>$week['previous_start'],'end_date'=>$week['end_exclusive']]);
    $plans = $planQuery->fetchAll(PDO::FETCH_ASSOC);
    $current = weeklyReviewAggregate($trades,$plans,$week['start']);
    $previous = weeklyReviewAggregate($trades,$plans,$week['previous_start'])['stats'];
    $hasPrevious = $previous['trade_count'] > 0;
    return ['ok'=>true,'week'=>$week] + $current + [
        'comparison'=>[
            'has_previous'=>$hasPrevious,'previous'=>$previous,
            'total_r_change'=>$hasPrevious ? round($current['stats']['total_r']-$previous['total_r'],2) : null,
            'average_score_change'=>$hasPrevious && $current['stats']['average_score']!==null && $previous['average_score']!==null
                ? round($current['stats']['average_score']-$previous['average_score'],1) : null,
        ],
        'review'=>weeklyReviewRead($pdo,$week['start']),
    ];
}
