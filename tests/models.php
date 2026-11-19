<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/models.php';
$passed = 0;
function modelAssert(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    $passed++;
}
function modelRejects(callable $action, string $label): void
{
    try { $action(); } catch (InvalidArgumentException) { modelAssert(true, $label); return; }
    modelAssert(false, $label);
}
$rules = [
    ['id'=>'context','label'=>'My own context','description'=>'User-defined context only.','weight'=>30],
    ['id'=>'entry','label'=>'My own entry','description'=>'User-defined entry evidence.','weight'=>50],
    ['id'=>'management','label'=>'My own management','weight'=>20],
];
$model = normalizeModelInput(['name'=>'S1','description'=>'No built-in trading strategy.','rules'=>$rules]);
modelAssert($model['rules'][0]['violation']==='NONE','Default rules have no behavioral inference');
modelAssert($model['name']==='S1' && count($model['rules'])===3,'Custom name and criterion count retained');
modelAssert(normalizeModelInput(['id'=>'1','version'=>'2','name'=>'Model 3','rules'=>$rules])['version']===2,'Edit version normalized');
modelRejects(fn()=>normalizeModelInput(['id'=>1,'name'=>'S1','rules'=>$rules]),'Missing edit version rejected');
modelRejects(fn()=>normalizeModelInput(['name'=>'','rules'=>$rules]),'Empty name rejected');
modelRejects(fn()=>normalizeModelInput(['name'=>'S1','rules'=>[]]),'No criteria rejected');
modelRejects(fn()=>normalizeModelInput(['name'=>'S1','rules'=>array_fill(0,13,$rules[0])]),'More than twelve criteria rejected');
$bad=$rules;$bad[1]['id']='context';modelRejects(fn()=>normalizeModelInput(['name'=>'S1','rules'=>$bad]),'Duplicate criterion ids rejected');
$bad=$rules;$bad[0]['weight']=29;modelRejects(fn()=>normalizeModelInput(['name'=>'S1','rules'=>$bad]),'Non-100 weight sum rejected');
$bad=$rules;$bad[0]['weight']='1e2';modelRejects(fn()=>normalizeModelInput(['name'=>'S1','rules'=>$bad]),'Scientific notation rejected');
$bad=$rules;$bad[0]['violation']='GUESS';modelRejects(fn()=>normalizeModelInput(['name'=>'S1','rules'=>$bad]),'Invalid violation association rejected');
$trade=['model_snapshot'=>$model,'self_checks'=>['context'=>true,'entry'=>true,'management'=>true],'self_emotion_tag'=>'CALM'];
foreach([-1,0,2.5] as $r)modelAssert(scoreModelTrade($trade+['r_multiple'=>$r])['score']===100,'Model score independent of R');
modelAssert(scoreModelTrade($trade,8)['score']===50,'Revenge interval penalty');
modelAssert(scoreModelTrade($trade,15)['score']===100,'Exactly fifteen minutes allowed');
modelAssert(scoreModelTrade($trade+['ai_checks'=>['entry'=>'FAIL']])['score']===50,'AI may deny only claimed criterion weight');
$missing=$trade;$missing['self_checks']['entry']=false;
modelAssert(scoreModelTrade($missing)['emotion']==='CALM','Missing unmarked custom rule does not invent FOMO');
modelAssert(scoreModelTrade($missing+['ai_checks'=>['entry'=>'PASS']])['score']===50,'AI cannot add unclaimed points');
modelAssert(scoreModelTrade($trade+['ai_checks'=>['entry'=>'UNKNOWN']])['score']===100,'Unknown evidence retains self-assessment');
$mapped=$trade;$mapped['model_snapshot']['rules'][1]['violation']='FOMO_CHASE';$mapped['self_checks']['entry']=false;
modelAssert(scoreModelTrade($mapped)['score']===10 && scoreModelTrade($mapped)['fomo'],'User-assigned FOMO association applied once');
$mapped['self_emotion_tag']='FOMO_CHASE';modelAssert(scoreModelTrade($mapped)['score']===10,'FOMO mapping and self tag not deducted twice');
$mapped['self_checks']['management']=false;$mapped['model_snapshot']['rules'][2]['violation']='EARLY_BE_PANIC';
modelAssert(scoreModelTrade($mapped,8)['score']===0,'Combined penalties clamp to zero');
$stored=$trade;$stored['model_snapshot']=json_encode($model);$stored['self_checks']=json_encode($trade['self_checks']);$stored['ai_checks']=json_encode(['context'=>'FAIL']);
modelAssert(scoreModelTrade($stored)['score']===70,'Stored JSON snapshot and decisions supported');
$changed=$model;$changed['rules'][0]['weight']=40;$changed['rules'][1]['weight']=40;
modelAssert(scoreModelTrade($stored)['score']===70,'Later model edits cannot mutate stored snapshot scoring');
$unicode=['name'=>str_repeat('模',80),'rules'=>[['id'=>'custom','label'=>str_repeat('标',180),'description'=>str_repeat('说',1000),'weight'=>100]]];
modelAssert(strlen(normalizeModelInput($unicode)['name'])===240,'Character limits support Chinese');
$unicode['name'].='模';modelRejects(fn()=>normalizeModelInput($unicode),'Overlong Chinese name rejected');
echo "PASS: $passed setup-model normalization and immutable scoring checks. No database required.\n";
