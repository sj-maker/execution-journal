<?php
declare(strict_types=1);
require_once __DIR__.'/post_trade_mental_schema.php';

const POST_TRADE_EMOTIONS=['CALM','RELIEVED','FRUSTRATED','REGRET','OVERCONFIDENT','ANXIOUS','TIRED'];

/** Missing fields in partial updates are omitted, so older clients preserve notes. */
function validatePostTradeMental(array $input,bool $partial=false): array
{
    $data=[];
    if (!$partial||array_key_exists('post_trade_emotion',$input)) {
        $value=$input['post_trade_emotion']??null;
        if ($value==='') $value=null;
        if ($value!==null&&(!is_string($value)||!in_array($value,POST_TRADE_EMOTIONS,true))) {
            throw new InvalidArgumentException('请选择有效的交易后心理状态。');
        }
        $data['post_trade_emotion']=$value;
    }
    if (!$partial||array_key_exists('post_trade_notes',$input)) {
        $value=$input['post_trade_notes']??'';
        if (!is_string($value)||strlen($value)>16000||preg_match('//u',$value)!==1||str_contains($value,"\0")) {
            throw new InvalidArgumentException('交易后感受笔记需要为有效文本，最多 4000 字。');
        }
        $length=function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):preg_match_all('/./us',$value);
        if ($length>4000) throw new InvalidArgumentException('交易后感受笔记需要为有效文本，最多 4000 字。');
        $data['post_trade_notes']=trim($value);
    }
    return $data;
}

/** Trusted column names only; values always use PDO bindings. */
function postTradeMentalAssignments(array $data): string
{
    $assignments='';
    foreach (['post_trade_emotion','post_trade_notes'] as $key) {
        if (array_key_exists($key,$data)) $assignments.=$key.' = :'.$key.', ';
    }
    return $assignments;
}

/** This lightweight save never calls AI or changes R, scores or entry emotion. */
function savePostTradeMental(PDO $pdo,array $input): array
{
    ensurePostTradeMentalSchema($pdo);
    $id=modelPositiveInteger($input['id']??null,'交易编号');
    $changes=validatePostTradeMental($input,true);
    if (!$changes) throw new InvalidArgumentException('请填写交易后心理状态或感受笔记。');
    withJournalWrite($pdo,function()use($pdo,$id,$changes):void {
        $check=$pdo->prepare('SELECT id FROM trades WHERE id=:id FOR UPDATE');$check->execute(['id'=>$id]);
        if ($check->fetchColumn()===false) throw new InvalidArgumentException('未找到这笔交易，请刷新列表。');
        $assignments=rtrim(postTradeMentalAssignments($changes),', ');
        $update=$pdo->prepare('UPDATE trades SET '.$assignments.' WHERE id=:id');
        $update->execute($changes+['id'=>$id]);
    });
    return findTrade($pdo,$id)??throw new RuntimeException('交易后感受已保存，请刷新列表。');
}
