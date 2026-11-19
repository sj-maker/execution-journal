'use strict';

// Execute the actual weekly UI. No browser, database, user records or network.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
class Element {
  constructor(tag='div'){this.tagName=tag;this.children=[];this.listeners={};this.dataset={};this.style={};this.value='';this.hidden=false;this.disabled=false;this.readOnly=false;this.attrs={};this.classes=new Set();this.classList={toggle:(name,on)=>on?this.classes.add(name):this.classes.delete(name)};}
  set textContent(value){this.text=String(value);this.children=[];}
  get textContent(){return (this.text||'')+this.children.map(child=>child.textContent||'').join('');}
  append(...nodes){this.children.push(...nodes);}
  replaceChildren(...nodes){this.text='';this.children=nodes;}
  setAttribute(name,value){this.attrs[name]=String(value);}
  addEventListener(name,fn){this.listeners[name]=fn;}
  focus(){this.focused=true;}
}
const html=fs.readFileSync(path.join(__dirname,'../weekly_review.php'),'utf8');
const elements=new Map([...html.matchAll(/id="([^"]+)"/g)].map(match=>[match[1],new Element()]));
elements.get('weeklyDate').value='2026-11-15';
elements.set('chartLibrary',new Element('script'));
const byId=id=>elements.get(id)||null,requests=[],events={};
let confirmResult=true,confirms=0,language='zh-CN',draws=[];
const translations=new Map([['未选择模型','No model selected'],['历史模型','Historical model'],['未分配模型版本','No model version assigned'],['历史版本','Historical version']]);
const context={console,URL,URLSearchParams,AbortController,setTimeout,clearTimeout,location:{search:'',href:'http://127.0.0.1:8000/weekly_review.php'},history:{replaceState(){}},document:{getElementById:byId,querySelector:()=>({content:'test-csrf'}),createElement:tag=>new Element(tag),createTextNode:value=>({textContent:String(value)})},fetch:(url,options)=>new Promise((resolve,reject)=>requests.push({url,options,resolve,reject})),window:{JournalI18n:{t:value=>language==='en'?(translations.get(value)||value):value,refresh(){}},JournalPreferences:{maskDollarAmounts:value=>String(value??'').replace(/\$\d+/g,'***')},confirm:()=>{confirms++;return confirmResult;},addEventListener:(name,fn)=>events[name]=fn,Chart:class{constructor(canvas,options){draws.push(options);}destroy(){}}}};
vm.createContext(context);vm.runInContext(fs.readFileSync(path.join(__dirname,'../assets/weekly-review.js'),'utf8'),context);
const tick=()=>new Promise(resolve=>setImmediate(resolve));
function fixture(start='2026-11-09'){
  return{ok:true,week:{start,end:'2026-11-15',previous_start:'2026-11-02',next_start:'2026-11-16'},stats:{trade_count:2,audited_count:1,pending_count:1,active_days:1,total_r:0,average_score:0,wins:1,losses:1,breakevens:0,perfect_count:0},comparison:{has_previous:false,average_score_change:null,total_r_change:null},daily:[{date:start,trade_count:2,total_r:0,average_score:0,pending_count:1},{date:'2026-11-10',trade_count:0,total_r:0,average_score:null,pending_count:0}],behaviors:[{key:'fomo',label:'FOMO 追单',count:1}],model_groups:[{model_id:null,name:'未选择模型',version:null,trade_count:1,total_r:1,average_score:null},{model_id:4,name:'未选择模型',version:1,trade_count:1,total_r:-1,average_score:0}],rule_failures:[{label:'执行总览',model_name:'我的模型',version:1,failed_count:1,sample_count:1}],plan_summary:{locked_count:1,alignment_percent:0},insight:{headline:'本周自动复盘',observations:['真实数据'],suggested_focus:'保持等待'},review:{week_start:start,wins:'保留 $100 原文',lessons:'',next_week_focus:'',action_plan:'',updated_at:'2026-11-15 12:00:00'}};
}
async function respond(index,data,status=200){requests[index].resolve({ok:status<400,status,json:async()=>data});await tick();}
async function click(id){byId(id).listeners.click?.({});await tick();}
(async()=>{
  assert.equal(requests.length,1);assert(requests[0].url.includes('action=weekly_review'));
  assert.equal(byId('weeklyReviewFields').disabled,true,'Do not allow edits before data loads');
  await respond(0,fixture());
  assert.equal(byId('weeklyAverageScore').textContent,'0%','A genuine zero score stays zero');
  assert.equal(byId('weeklyTotalR').textContent,'0R','A genuine breakeven total stays visible');
  assert.equal(byId('weeklyPerfectRate').textContent,'0%');
  assert.equal(byId('weeklyDailyRows').children.length,2);
  assert.equal(draws.at(-1).data.datasets[0].data[1],null,'No trade is not a zero-result sample');
  assert.equal(draws.at(-1).data.datasets[1].data[0],0,'A genuine zero score is charted');
  assert.equal(draws.at(-1).data.datasets[1].data[1],null,'Missing score is not a failure');
  assert(!byId('weeklyModelRows').textContent.includes('vnull'));
  assert.equal(byId('weeklyWins').value,'保留 *** 原文');assert.equal(byId('weeklyWins').readOnly,true);
  assert.equal(byId('weeklyRuleFailures').children[0].children[0].children[0].dataset.i18nSkip,'','User criterion is preserved');
  language='en';events['journal-language-changed']();
  assert(byId('weeklyModelRows').children[0].textContent.includes('No model selected'));
  assert(byId('weeklyModelRows').children[1].textContent.includes('未选择模型'),'Custom names equal to a system label stay user content');
  assert(byId('weeklyModelRows').children[0].textContent.includes('No model version assigned'));
  byId('weeklyLessons').value='具体复盘';byId('weeklyReviewForm').listeners.input();
  confirmResult=false;await click('weeklyNext');assert.equal(requests.length,1,'Dirty week change requires confirmation');assert.equal(confirms,1);
  const saving=byId('weeklyReviewForm').listeners.submit({preventDefault(){}});await tick();
  assert.equal(byId('weeklyReviewFields').disabled,true);
  const payload=JSON.parse(requests[1].options.body);assert.equal(payload.wins,'保留 $100 原文','Readonly masked content is preserved');assert.equal(payload.lessons,'具体复盘');assert.equal(requests[1].options.headers['X-CSRF-Token'],'test-csrf');assert.deepEqual(Object.keys(payload).sort(),['week_start','wins','lessons','next_week_focus','action_plan'].sort());
  await respond(1,{ok:false,message:'测试失败'},422);await saving;assert.equal(byId('weeklyLessons').value,'具体复盘','Failure retains edits');
  const retry=byId('weeklyReviewForm').listeners.submit({preventDefault(){}});await tick();await respond(2,{...fixture(),review:{...payload,updated_at:'2026-11-15 12:01:00'}});await retry;assert.equal(byId('weeklyError').hidden,true);assert.equal(byId('weeklyNotice').hidden,false);
  confirmResult=true;await click('weeklyPrevious');await click('weeklyNext');assert.equal(requests.length,5);assert.equal(requests[3].options.signal.aborted,true,'The earlier week request is aborted');
  await respond(4,fixture('2026-11-16'));await respond(3,fixture('2026-11-02'));assert.equal(byId('weeklyDate').value,'2026-11-16','Stale response cannot overwrite the newest week');
  delete context.window.Chart;events['journal-language-changed']();assert.equal(byId('weeklyChartWrap').hidden,true);assert.equal(byId('weeklyChartUnavailable').hidden,false);assert.equal(byId('weeklyDailyRows').children.length,2,'Daily table survives unavailable CDN');
  const beforeRefresh=requests.length;events['journal-trades-refreshed']();await tick();assert.equal(requests.length,beforeRefresh+1,'Changed journal refreshes the selected review week');await respond(beforeRefresh,fixture('2026-11-16'));
  byId('weeklyLessons').value='Keep my unsaved review';byId('weeklyReviewForm').listeners.input();const dirtyCount=requests.length;events['journal-trades-refreshed']();events.focus();await tick();assert.equal(requests.length,dirtyCount,'Data refresh and focus preserve dirty reviews');assert.equal(byId('weeklyLessons').value,'Keep my unsaved review');
  console.log('PASS: weekly UI actual-script checks for true zeros, pending samples, model versions, privacy, CSRF, dirty navigation, save failure/retry, stale requests and offline chart fallback.');
})().catch(error=>{console.error(error);process.exitCode=1;});
