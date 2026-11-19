<?php
declare(strict_types=1);

const EXIT_REASONS=['BE','STOP_LOSS','TAKE_PROFIT','MANUAL','OTHER'];

function ensureExitReviewSchema(PDO $pdo): void
{
    static $checked=null;$checked??=new WeakMap();if(isset($checked[$pdo]))return;
    if($pdo->inTransaction())throw new RuntimeException('离场分析结构升级需要在保存事务之前完成。');
    $query=$pdo->prepare('SELECT DATABASE()');$query->execute();$database=(string)$query->fetchColumn();
    $name='execution_exit_'.substr(hash('sha256',$database),0,24);
    $lock=$pdo->prepare('SELECT GET_LOCK(:name,15)');$lock->execute(['name'=>$name]);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('离场分析正在初始化，请稍后重试。');
    try{
        $check=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=:db AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name');
        foreach(['exit_reason'=>'VARCHAR(32)','planned_r'=>'DECIMAL(5,2)','mfe_r'=>'DECIMAL(5,2)','mae_r'=>'DECIMAL(5,2)'] as $column=>$type){
            $check->execute(['db'=>$database,'table_name'=>'trades','column_name'=>$column]);
            if(!(int)$check->fetchColumn())$pdo->prepare('ALTER TABLE trades ADD COLUMN '.$column.' '.$type.' NULL DEFAULT NULL')->execute();
        }
        $checked[$pdo]=true;
    }finally{$release=$pdo->prepare('SELECT RELEASE_LOCK(:name)');$release->execute(['name'=>$name]);}
}

function validateExitReview(array $input,array $trade): array
{
    $reason=$input['exit_reason']??null;if($reason==='')$reason=null;
    if($reason!==null&&(!is_string($reason)||!in_array($reason,EXIT_REASONS,true)))throw new InvalidArgumentException('请选择有效的离场原因。');
    $data=['exit_reason'=>$reason];
    foreach(['planned_r','mfe_r','mae_r'] as $key){
        $value=$input[$key]??null;
        if($value===null||$value===''){$data[$key]=null;continue;}
        if((!is_string($value)&&!is_int($value)&&!is_float($value))||!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D',(string)$value))throw new InvalidArgumentException('计划目标、MFE 和 MAE 需要填写非负 R 值，最多两位小数。');
        if($key==='planned_r'&&(float)$value<=0)throw new InvalidArgumentException('计划目标 R 必须大于 0，未设定时请留空。');
        $data[$key]=number_format((float)$value,2,'.','');
    }
    $raw=$input['close_time']??null;$data['close_time']=null;
    if($raw!==null&&$raw!==''){
        if(!is_string($raw))throw new InvalidArgumentException('平仓时间格式无效。');
        $date=false;foreach(['Y-m-d\TH:i','Y-m-d\TH:i:s','Y-m-d H:i:s'] as $format){$d=DateTimeImmutable::createFromFormat('!'.$format,$raw);if($d&&$d->format($format)===$raw){$date=$d;break;}}
        if(!$date||$date<new DateTimeImmutable($trade['trade_time'])||$date>new DateTimeImmutable('+1 minute'))throw new InvalidArgumentException('平仓时间不能早于开仓或晚于当前时间。');
        $data['close_time']=$date->format('Y-m-d H:i:s');
    }
    // Imported broker timestamps remain authoritative; annotations cannot replace them.
    if(($trade['import_source']??'manual')!=='manual'&&$data['close_time']!==($trade['close_time']??null))throw new InvalidArgumentException('账单导入的平仓时间保持原始记录，不可在离场复盘中修改。');
    return $data;
}

function saveExitReview(PDO $pdo,array $input): array
{
    ensureExitReviewSchema($pdo);$id=modelPositiveInteger($input['id']??null,'交易编号');
    withJournalWrite($pdo,function()use($pdo,$id,$input):void{
        $get=$pdo->prepare('SELECT id,trade_time,close_time,import_source FROM trades WHERE id=:id FOR UPDATE');$get->execute(['id'=>$id]);$trade=$get->fetch();
        if(!$trade)throw new InvalidArgumentException('未找到这笔交易，请刷新列表。');
        $data=validateExitReview($input,$trade);
        $query=$pdo->prepare('UPDATE trades SET close_time=:close_time,exit_reason=:exit_reason,planned_r=:planned_r,mfe_r=:mfe_r,mae_r=:mae_r WHERE id=:id');$query->execute($data+['id'=>$id]);
    });
    return findTrade($pdo,$id)??throw new RuntimeException('离场记录已保存，请刷新列表。');
}
