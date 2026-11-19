<?php
declare(strict_types=1);

class SessionPlanLockedException extends RuntimeException {}

function sessionPlanDate(mixed $value): string
{
    if (!is_string($value)) throw new InvalidArgumentException('请选择有效的计划日期。');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value || (int)$date->format('Y') < 1000) throw new InvalidArgumentException('计划日期格式无效。');
    return $value;
}

function sessionPlanChoices(mixed $value, array $allowed, string $label): string
{
    $values = is_string($value) ? explode(',', $value) : $value;
    if (!is_array($values) || !array_is_list($values) || !$values) throw new InvalidArgumentException('请选择' . $label . '。');
    foreach ($values as $item) if (!is_string($item) || !in_array(trim($item), $allowed, true)) throw new InvalidArgumentException($label . '选项无效。');
    $values = array_map('trim', $values);
    return implode(',', array_values(array_intersect($allowed, $values)));
}

function validateSessionPlan(array $input): array
{
    $result = ['trade_date'=>sessionPlanDate($input['trade_date'] ?? null)];
    $result['target_session'] = sessionPlanChoices($input['target_session'] ?? null, ['London','NY AM','NY PM'], '目标时段');
    $result['watchlist_pairs'] = sessionPlanChoices($input['watchlist_pairs'] ?? null, ['NAS100','XAUUSD','EURUSD'], '关注品种');
    foreach (['news_alert'=>['无重大新闻','CPI','NFP','FOMC','高影响数据'], 'mental_state'=>['冷静专注','正常','疲惫睡眠不足','急躁想回本'], 'htf_bias'=>['Bullish','Bearish','Range']] as $key=>$allowed) {
        $value = $input[$key] ?? ($key === 'news_alert' ? '无重大新闻' : null);
        if (!is_string($value) || !in_array($value,$allowed,true)) throw new InvalidArgumentException('请选择有效的 ' . $key . '。');
        $result[$key] = $value;
    }
    $result['liquidity_targets'] = modelTextValue($input, 'liquidity_targets', 14000, true);
    $url = modelTextValue($input, 'pre_chart_url', 500);
    if ($url !== '') { require_once __DIR__ . '/media.php'; $url = validateTradingViewUrl($url); }
    $result['pre_chart_url'] = $url === '' ? null : $url;
    $result['max_daily_loss_r'] = inputDecimal($input, 'max_daily_loss_r', 3, '-2.00');
    if ((float)$result['max_daily_loss_r'] >= 0) throw new InvalidArgumentException('单日亏损红线必须为负 R 值，例如 -2.00R。');
    $result['max_trades_limit'] = modelPositiveInteger($input['max_trades_limit'] ?? 2, '单日开单上限', 255);
    return $result;
}

function findSessionPlan(PDO $pdo, string $date, bool $forUpdate = false): ?array
{
    $query = $pdo->prepare('SELECT * FROM session_plans WHERE trade_date = :trade_date' . ($forUpdate ? ' FOR UPDATE' : ''));
    $query->execute(['trade_date'=>$date]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if ($row === false) return null;
    foreach (['id','max_trades_limit','is_locked'] as $key) $row[$key]=(int)$row[$key];
    $row['max_daily_loss_r']=(float)$row['max_daily_loss_r'];
    $row['session_score']=$row['session_score'] === null ? null : (int)$row['session_score'];
    $row['pre_chart_image_path']=sessionPlanCachedImage($row['pre_chart_url']);
    return $row;
}

function sessionPlanCachedImage(?string $url): ?string
{
    if (!$url) return null;
    $path='uploads/plan_' . hash('sha256',$url) . '.png';
    return is_file(UPLOAD_DIR . '/' . basename($path)) ? $path : null;
}

function previewSessionChart(string $url): string
{
    require_once __DIR__ . '/media.php';
    $url=validateTradingViewUrl($url);
    if ($cached=sessionPlanCachedImage($url)) return $cached;
    $download=archiveTradingView($url);
    $target='uploads/plan_' . hash('sha256',$url) . '.png';
    if (is_file(UPLOAD_DIR . '/' . basename($target))) { @unlink(UPLOAD_DIR . '/' . basename($download)); return $target; }
    if (!@rename(UPLOAD_DIR . '/' . basename($download), UPLOAD_DIR . '/' . basename($target))) {
        if (is_file(UPLOAD_DIR . '/' . basename($target))) { @unlink(UPLOAD_DIR . '/' . basename($download)); return $target; }
        @unlink(UPLOAD_DIR . '/' . basename($download));
        throw new RuntimeException('盘前截图缓存失败，请检查 uploads 写入权限。');
    }
    return $target;
}

function saveSessionPlan(PDO $pdo, array $input): array
{
    $data=validateSessionPlan($input);
    return withJournalWrite($pdo, function() use($pdo,$data):array {
        $before=findSessionPlan($pdo,$data['trade_date'],true);
        if ($before && $before['is_locked']) throw new SessionPlanLockedException('盘前计划已锁定，不能修改方向、风控红线或其他盘前字段。');
        if ($before) {
            $query=$pdo->prepare('UPDATE session_plans SET target_session=:target_session,news_alert=:news_alert,mental_state=:mental_state,watchlist_pairs=:watchlist_pairs,htf_bias=:htf_bias,liquidity_targets=:liquidity_targets,pre_chart_url=:pre_chart_url,max_daily_loss_r=:max_daily_loss_r,max_trades_limit=:max_trades_limit WHERE trade_date=:trade_date AND is_locked=0');
        } else {
            $query=$pdo->prepare('INSERT INTO session_plans (trade_date,target_session,news_alert,mental_state,watchlist_pairs,htf_bias,liquidity_targets,pre_chart_url,max_daily_loss_r,max_trades_limit) VALUES (:trade_date,:target_session,:news_alert,:mental_state,:watchlist_pairs,:htf_bias,:liquidity_targets,:pre_chart_url,:max_daily_loss_r,:max_trades_limit)');
        }
        $query->execute($data);
        return findSessionPlan($pdo,$data['trade_date']) ?? throw new RuntimeException('计划已保存，请刷新页面。');
    });
}

function lockSessionPlan(PDO $pdo, array $input): array
{
    $date=sessionPlanDate($input['trade_date'] ?? null);
    return withJournalWrite($pdo,function()use($pdo,$date):array {
        $plan=findSessionPlan($pdo,$date,true);
        if (!$plan) throw new InvalidArgumentException('请先保存盘前计划草稿，再确认锁定。');
        if (!$plan['is_locked']) {
            $query=$pdo->prepare('UPDATE session_plans SET is_locked=:locked,locked_at=:locked_at WHERE id=:id AND is_locked=0');
            $query->execute(['locked'=>1,'locked_at'=>date('Y-m-d H:i:s'),'id'=>$plan['id']]);
        }
        return findSessionPlan($pdo,$date) ?? throw new RuntimeException('计划已锁定，请刷新页面。');
    });
}

function reviewSessionPlan(PDO $pdo,array $input):array
{
    $date=sessionPlanDate($input['trade_date'] ?? null);
    $followed=$input['followed_plan'] ?? null;
    if (!in_array($followed,['Full','Partial','None'],true)) throw new InvalidArgumentException('请选择计划执行度。');
    $score=$input['session_score'] ?? null;
    if ((!is_int($score)&&!is_string($score)) || !preg_match('/^(?:100|[0-9]{1,2})$/D',(string)$score)) throw new InvalidArgumentException('盘后纪律分必须为 0–100 的整数。');
    $notes=modelTextValue($input,'post_review_notes',14000);
    return withJournalWrite($pdo,function()use($pdo,$date,$followed,$score,$notes):array {
        if (!findSessionPlan($pdo,$date,true)) throw new InvalidArgumentException('请先保存该日期的计划草稿，再填写盘后复盘。');
        $query=$pdo->prepare('UPDATE session_plans SET followed_plan=:followed_plan,session_score=:session_score,post_review_notes=:post_review_notes WHERE trade_date=:trade_date');
        $query->execute(['followed_plan'=>$followed,'session_score'=>(int)$score,'post_review_notes'=>$notes,'trade_date'=>$date]);
        return findSessionPlan($pdo,$date) ?? throw new RuntimeException('盘后复盘已保存，请刷新页面。');
    });
}

function sessionDayBounds(string $date):array
{
    $day=new DateTimeImmutable(sessionPlanDate($date));
    return [$day->format('Y-m-d 00:00:00'),$day->modify('+1 day')->format('Y-m-d 00:00:00')];
}

function sessionDayTrades(PDO $pdo,string $date):array
{
    [$start,$end]=sessionDayBounds($date);
    $query=$pdo->prepare('SELECT * FROM trades WHERE trade_time>=:start_time AND trade_time<:end_time ORDER BY trade_time DESC,id DESC');
    $query->execute(['start_time'=>$start,'end_time'=>$end]);
    return array_map('publicTrade',$query->fetchAll(PDO::FETCH_ASSOC));
}

function sessionRisk(array $trades,?array $plan,string $date):array
{
    $cents=array_sum(array_map(static fn(array $t):int=>(int)round((float)$t['r_multiple']*100),$trades));
    $locked=!empty($plan['is_locked']);
    $limit=$plan ? (int)round($plan['max_daily_loss_r']*100) : null;
    $count=count($trades);
    $linked=array_filter($trades,static fn(array $t):bool=>!empty($t['session_plan_id']));
    $aligned=count(array_filter($linked,static fn(array $t):bool=>!empty($t['aligned_with_bias'])));
    $reasons=[];
    if ($locked && $cents<=$limit) $reasons[]='今日累计结果 ' . number_format($cents/100,2) . 'R，已触及盘前设定的 ' . number_format($limit/100,2) . 'R 单日止损底线';
    if ($locked && $count >= $plan['max_trades_limit']) $reasons[]='今日开单已达 ' . $count . '/' . $plan['max_trades_limit'] . ' 笔上限';
    $last=array_slice($trades,0,2);
    if (count($last)===2) {
        if ($last[0]['execution_score']!==null && $last[1]['execution_score']!==null && $last[0]['execution_score']<60 && $last[1]['execution_score']<60) $reasons[]='今日最近连续 2 笔交易的执行力均低于 60 分';
        $bad=static fn(array $t):bool=>!empty($t['behavior']['fomo']) || !empty($t['behavior']['revenge']) || in_array($t['emotion_tag'],['FOMO_CHASE','REVENGE'],true);
        if ($bad($last[0]) && $bad($last[1])) $reasons[]='今日最近连续 2 笔交易出现 FOMO / 报复性交易标记';
    }
    return ['date'=>$date,'total_r'=>$cents/100,'trade_count'=>$count,'aligned_percent'=>$linked?round($aligned/count($linked)*100,1):null,'linked_trade_count'=>count($linked),'max_daily_loss_r'=>$plan['max_daily_loss_r']??null,'max_trades_limit'=>$plan['max_trades_limit']??null,'loss_remaining_r'=>$locked?max(0,($cents-$limit)/100):null,'locked'=>$locked,'triggered'=>(bool)$reasons,'reasons'=>$reasons];
}

function sessionPlanState(PDO $pdo,string $date):array
{
    $date=sessionPlanDate($date);
    $plan=findSessionPlan($pdo,$date);
    $trades=sessionDayTrades($pdo,$date);
    return ['ok'=>true,'plan'=>$plan,'trades'=>$trades,'risk'=>sessionRisk($trades,$plan,$date),'date'=>$date];
}

/** Called under the shared journal lock: capture the gate once at insert time. */
function sessionTradeGate(PDO $pdo,array $trade,array $input):array
{
    $date=substr($trade['trade_time'],0,10);
    $plan=findSessionPlan($pdo,$date,true);
    $result=['session_plan_id'=>null,'aligned_with_bias'=>1,'plan_penalty_points'=>0,'plan_violation_tags'=>null];
    if (!$plan || !$plan['is_locked']) {
        $result['plan_penalty_points']=15;$result['plan_violation_tags']='无计划交易(-15分)';return $result;
    }
    $result['session_plan_id']=$plan['id'];
    $aligned=$input['aligned_with_bias']??1;
    if (!in_array($aligned,[0,1,'0','1',false,true],true)) throw new InvalidArgumentException('Bias 勾选状态格式不正确。');
    $opposite=($plan['htf_bias']==='Bullish' && $trade['direction']==='SELL') || ($plan['htf_bias']==='Bearish' && $trade['direction']==='BUY');
    $result['aligned_with_bias']=(int)(!$opposite && (bool)$aligned);
    $tags=[];
    if (!$result['aligned_with_bias']) {$result['plan_penalty_points']+=10;$tags[]='逆势偏离Bias(-10分)';}
    [$start,$end]=sessionDayBounds($date);
    $query=$pdo->prepare('SELECT COUNT(*) AS trade_count,COALESCE(SUM(r_multiple),0) AS total_r FROM trades WHERE trade_time>=:start_time AND trade_time<:end_time');
    $query->execute(['start_time'=>$start,'end_time'=>$end]);$day=$query->fetch(PDO::FETCH_ASSOC);
    if ((int)$day['trade_count']>=$plan['max_trades_limit'] || (int)round((float)$day['total_r']*100)<=(int)round($plan['max_daily_loss_r']*100)) {
        $result['plan_penalty_points']+=15;$tags[]='超限强行开单(-15分)';
    }
    $result['plan_violation_tags']=$tags?implode('；',$tags):null;
    return $result;
}
