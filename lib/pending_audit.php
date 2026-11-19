<?php
declare(strict_types=1);

/** Complete an imported row in place; its broker data and captured plan gate are immutable. */
function auditPendingTrade(PDO $pdo,array $input,?array $upload=null):array
{
    $changes=validateTrade($input,true);
    $before=findTrade($pdo,$changes['id']);
    if (!$before || $before['audit_status']!=='pending') throw new ModelConflictException('这笔订单已完成复盘或不存在，请刷新待复盘队列。');
    $snapshot=journalSelectedModel($pdo,$input);
    $changes['model_id']=$snapshot['id'];
    $changes['model_snapshot']=json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $changes['self_checks']=json_encode(journalSelfChecks($input['self_checks']??[],$snapshot),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $source=$input['source_type']??'LINK';
    if (!in_array($source,['LINK','UPLOAD'],true)) throw new InvalidArgumentException('请选择 TradingView 链接或截图。');
    $changes['tv_url']=$source==='LINK'?inputText($input,'tv_url',255):'';
    $changes['evaluation_source']=$source;
    require_once __DIR__.'/media.php';
    $path=$source==='UPLOAD'?archiveUploadedScreenshot($upload??[]):archiveTradingView($changes['tv_url']);
    $changes['local_image_path']=$path;
    try {
        $candidate=array_replace($before,$changes,['audit_status'=>'audited','ui_language'=>($input['language']??'zh-CN')==='en'?'en':'zh-CN']);
        $candidate['time_since_last_loss_mins']=previousLossMinutes($pdo,$candidate);
        $vision=safeVision($path,$candidate);
        $changes['ai_analysis']=$vision['analysis'];$changes['ai_checks']=json_encode($vision['checks'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$changes['ai_status']=$vision['status'];
        withJournalWrite($pdo,function()use($pdo,$changes):void {
            $check=$pdo->prepare('SELECT audit_status FROM trades WHERE id=:id FOR UPDATE');$check->execute(['id'=>$changes['id']]);
            if ($check->fetchColumn()!=='pending') throw new ModelConflictException('该订单已在其他页面完成复盘，请刷新后查看。');
            $update=$pdo->prepare("UPDATE trades SET ".postTradeMentalAssignments($changes)."audit_status='audited',model_id=:model_id,model_snapshot=:model_snapshot,self_checks=:self_checks,tv_url=:tv_url,local_image_path=:local_image_path,evaluation_source=:evaluation_source,liquidity_raided=:liquidity_raided,ifvg_formed=:ifvg_formed,ifvg_limit_entry=:ifvg_limit_entry,mss_be_followed=:mss_be_followed,emotion_tag=:emotion_tag,self_emotion_tag=:self_emotion_tag,notes=:notes,ai_analysis=:ai_analysis,ai_checks=:ai_checks,ai_status=:ai_status WHERE id=:id AND audit_status='pending'");
            $update->execute($changes);recomputeJournal($pdo);
        });
        recordAiStatus($vision['status']);
    } catch(Throwable $error) {
        if (preg_match('~^uploads/[a-zA-Z0-9_-]+\.png$~D',$path)) @unlink(UPLOAD_DIR.'/'.basename($path));
        throw $error;
    }
    return findTrade($pdo,$changes['id'])??throw new RuntimeException('复盘已保存，请刷新画廊。');
}
