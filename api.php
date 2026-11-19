<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/journal.php';

runJsonEndpoint(function (): array {
    $action = $_GET['action'] ?? 'dashboard';
    if($action==='mt5_background_status') {
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET')jsonResponse(['ok'=>false,'message'=>'此操作需要 GET 请求。'],405);
        require_once __DIR__.'/lib/mt5_background.php';
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        return mt5BackgroundStatus();
    }
    if(in_array($action,['mt5_background_enable','mt5_background_disable'],true)) {
        $input=requestJson();require_once __DIR__.'/lib/mt5_background.php';
        return $action==='mt5_background_enable'?mt5EnableBackground(db(),$input):mt5DisableBackground();
    }
    if ($action === 'mt5_terminals') {
        if (($_SERVER['REQUEST_METHOD']??'')!=='GET') jsonResponse(['ok'=>false,'message'=>'此操作需要 GET 请求。'],405);
        require_once __DIR__.'/lib/mt5_sync.php';
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        return mt5TerminalList();
    }
    if (in_array($action,['mt5_check','mt5_preview','mt5_import'],true)) {
        $input=requestJson();
        require_once __DIR__.'/lib/mt5_sync.php';
        if($action==='mt5_check') {
            $checked=mt5RunBridge($input,'check');
            $identity=mt5AccountIdentity($checked['account']??[]);
            return ['ok'=>true,'terminal_id'=>$checked['terminal_id'],'account'=>$identity+['currency'=>(string)($checked['account']['currency']??'')]];
        }
        if($action==='mt5_preview')return mt5StorePreview(mt5BuildPreview(db(),mt5ApplyOpeningFloor(mt5RunBridge($input,'preview'),$input['since'])));
        return mt5ImportPreview(db(),mt5ConsumePreview($input));
    }
    if ($action === 'exit_review') {
        $input=requestJson();
        require_once __DIR__.'/lib/exit_review.php';
        return ['ok'=>true,'trade'=>saveExitReview(db(),$input),'message'=>'离场记录已保存，最终 R 与执行分保持不变。'];
    }
    if ($action === 'post_trade_mental') {
        $input=requestJson(65536);
        require_once __DIR__.'/lib/post_trade_mental.php';
        return ['ok'=>true,'trade'=>savePostTradeMental(db(),$input),'message'=>'交易后感受已保存，执行力得分保持不变。'];
    }
    if ($action === 'evidence') {
        if (($_SERVER['REQUEST_METHOD']??'') !== 'GET') jsonResponse(['ok'=>false,'message'=>'此操作需要 GET 请求。'],405);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        require_once __DIR__.'/lib/evidence.php';
        return listTradeEvidence(db(),evidenceTradeId($_GET['trade_id']??null));
    }
    if (in_array($action,['evidence_save','evidence_delete','evidence_review'],true)) {
        require_once __DIR__.'/lib/evidence.php';
        $input=$action==='evidence_save'?requestTradeInput():requestJson();
        return match($action) {
            'evidence_save'=>saveTradeEvidence(db(),$input,$_FILES['screenshot']??null),
            'evidence_delete'=>deleteTradeEvidence(db(),$input),
            'evidence_review'=>reviewTradeEvidence(db(),$input),
        };
    }
    if ($action === 'weekly_review') {
        if (($_SERVER['REQUEST_METHOD']??'') !== 'GET') jsonResponse(['ok'=>false,'message'=>'此操作需要 GET 请求。'],405);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        require_once __DIR__.'/lib/weekly_review.php';
        return weeklyReviewState(db(),sessionPlanDate($_GET['date']??date('Y-m-d')));
    }
    if ($action === 'weekly_review_save') {
        $input=requestJson(262144);
        require_once __DIR__.'/lib/weekly_review.php';
        $pdo=db();$review=saveWeeklyReview($pdo,$input);
        return weeklyReviewState($pdo,$review['week_start'])+['message'=>'每周复盘已保存。'];
    }
    if ($action === 'session_plan') {
        if (($_SERVER['REQUEST_METHOD']??'') !== 'GET') jsonResponse(['ok'=>false,'message'=>'此操作需要 GET 请求。'],405);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        return sessionPlanState(db(),sessionPlanDate($_GET['date'] ?? date('Y-m-d')));
    }
    if (in_array($action,['session_plan_save','session_plan_lock','session_plan_review'],true)) {
        $input=requestJson(131072);$pdo=db();
        $plan=match($action) {'session_plan_save'=>saveSessionPlan($pdo,$input),'session_plan_lock'=>lockSessionPlan($pdo,$input),'session_plan_review'=>reviewSessionPlan($pdo,$input)};
        return sessionPlanState($pdo,$plan['trade_date']) + ['message'=>$action==='session_plan_lock'?'盘前计划已锁定，盘前字段不可修改。':($action==='session_plan_review'?'盘后复盘已保存。':'计划草稿已保存。')];
    }
    if ($action === 'session_plan_preview') {
        $input=requestJson();
        return ['ok'=>true,'local_image_path'=>previewSessionChart(inputText($input,'url',500))];
    }
    if ($action === 'models') {
        if (($_SERVER['REQUEST_METHOD']??'')!=='GET') jsonResponse(['ok'=>false,'message'=>'此操作需要 GET 请求。'],405);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        return ['ok'=>true,'models'=>listSetupModels(db())];
    }
    if ($action === 'model_save') {
        $model=saveSetupModel(db(),requestJson(262144));
        return ['ok'=>true,'model'=>$model,'message'=>'模型已保存。历史交易保留原模型版本。'];
    }
    if ($action === 'model_archive') {
        $model=archiveSetupModel(db(),requestJson());
        return ['ok'=>true,'model'=>$model,'message'=>'模型已归档，原有交易复盘不受影响。'];
    }
    if ($action === 'dashboard') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            jsonResponse(['ok' => false, 'message' => '看板只支持 GET 请求。'], 405);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        return dashboard(db());
    }
    if ($action === 'audit_imported') {
        require_once __DIR__.'/lib/pending_audit.php';
        $input=requestTradeInput();
        $trade=auditPendingTrade(db(),$input,$_FILES['screenshot']??null);
        return ['ok'=>true,'message'=>'订单复盘已完成，执行力评分与图表已更新。','trade'=>$trade,'mode'=>modeState()];
    }
    if ($action === 'update') {
        $input = requestJson();
        $trade = updateTrade(db(), $input);
        return ['ok' => true, 'message' => '复盘已保存，执行力与后续行为评分已重新计算。', 'trade' => $trade, 'mode' => modeState()];
    }
    jsonResponse(['ok' => false, 'message' => '不存在此接口。'], 404);
});
