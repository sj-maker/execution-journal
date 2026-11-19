'use strict';

const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const assert=require('node:assert/strict');

// Actual evidence UI with DOM events and a memory-only transport. No browser,
// network, screenshots or database writes are used by this regression test.
const elements=new Map();
class Element{
  constructor(tag,id=''){
    this.tagName=tag;this.id=id;this.children=[];this.parentElement=null;this.attributes={};
    this.listeners=new Map();this._text='';this._value='';this.disabled=false;this.required=false;
    this.hidden=false;this.open=false;this.files=[];this.defaultValue='';this.name='';
    const classes=new Set();
    this.classList={toggle:(name,on)=>{if(on===undefined)on=!classes.has(name);on?classes.add(name):classes.delete(name);return on;},contains:name=>classes.has(name)};
  }
  set textContent(value){this._text=String(value);this.children=[];}
  get textContent(){return this._text+this.children.map(child=>typeof child==='string'?child:child.textContent).join('');}
  set value(value){this._value=String(value);if(this.type==='file'&&!this._value)this.files=[];}
  get value(){return this._value;}
  append(...children){for(const child of children){if(child&&typeof child!=='string')child.parentElement=this;this.children.push(child);}}
  replaceChildren(...children){this._text='';this.children=[];this.append(...children);}
  replaceWith(replacement){const index=this.parentElement?.children.indexOf(this);if(index>=0){this.parentElement.children[index]=replacement;replacement.parentElement=this.parentElement;}}
  setAttribute(name,value){this.attributes[name]=String(value);}
  getAttribute(name){return this.attributes[name]??null;}
  addEventListener(type,callback,options){if(!this.listeners.has(type))this.listeners.set(type,[]);this.listeners.get(type).push({callback,once:Boolean(options?.once)});}
  async fire(type,extra={}){const event={target:this,currentTarget:this,preventDefault(){this.defaultPrevented=true;},...extra};for(const entry of [...this.listeners.get(type)||[]]){await entry.callback(event);if(entry.once)this.listeners.set(type,this.listeners.get(type).filter(item=>item!==entry));}return event;}
  descendants(predicate){const found=[];for(const child of this.children){if(typeof child==='string')continue;if(predicate(child))found.push(child);found.push(...child.descendants(predicate));}return found;}
  querySelectorAll(selector){return selector==='button'?this.descendants(child=>child.tagName==='button'):[];}
  reportValidity(){if(this.elements)return this.elements.every(control=>control.reportValidity());if(this.disabled)return true;if(this.required&&this.type==='file')return this.files.length>0;return!this.required||Boolean(this.value);}
  reset(){for(const control of this.elements||[]){control.value=control.defaultValue;if(control.type==='file')control.files=[];}}
}
const markup=fs.readFileSync(path.join(__dirname,'../lib/views/evidence-timeline.php'),'utf8');
for(const match of markup.matchAll(/<([a-z][a-z0-9]*)\b([^>]*\bid="([^"]+)"[^>]*)>/gi)){
  const element=new Element(match[1],match[3]);
  for(const attr of match[2].matchAll(/([\w-]+)(?:="([^"]*)")?/g)){
    const name=attr[1],value=attr[2]??'';element.setAttribute(name,value);
    if(['name','type','value'].includes(name))element[name]=value;
    if(['hidden','disabled','required'].includes(name))element[name]=true;
  }
  elements.set(element.id,element);
}
const $=id=>elements.get(id);
const form=$('evidenceForm');form.elements=[];
for(const [name,tag,type,defaultValue]of[
  ['stage','select','','PLAN'],['occurred_at','input','datetime-local',''],
  ['source_type','select','','LINK'],['tv_url','input','url',''],
  ['screenshot','input','file',''],['notes','textarea','',''],
]){
  const control=name==='source_type'?$('evidenceSource'):new Element(tag);
  control.name=name;control.type=type;control.defaultValue=defaultValue;control.value=defaultValue;
  control.required=['occurred_at','tv_url'].includes(name);
  form.elements.push(control);form.elements[name]=control;form.append(control);
}
form.elements.push($('evidenceSave'));form.append($('evidenceSave'));
const root=$('evidenceTimeline');
for(const element of elements.values())if(element!==root&&element!==$('evidenceSave'))root.append(element);
class MemoryFormData{
  constructor(form){this.values=new Map();if(form)for(const control of form.elements){if(!control.name||control.disabled)continue;this.values.set(control.name,control.type==='file'?(control.files[0]??''):control.value);}}
  set(name,value){this.values.set(name,typeof value==='number'?String(value):value);}
  get(name){return this.values.get(name)??null;}
  delete(name){this.values.delete(name);}
  keys(){return this.values.keys();}
}
const listeners=new Map(),requests=[],pending=[];
let language='zh-CN',refreshes=0,fetchOverride=null;
const item=(id,stage,notes=id===0?'原始交易截图，阶段与时间按开仓记录展示，无法单独证明实际操作先后。':'User evidence note')=>({id,trade_id:1,stage,occurred_at:`2026-01-05 ${stage==='PLAN'?'09':'10'}:00:00`,local_image_path:`uploads/chart_${id}.png`,notes,is_legacy:id===0});
const makeState=(tradeId=1,items=[item(0,'ENTRY'),item(11,'PLAN')],review={analysis:'Saved timeline report',status:'LOCAL',is_stale:false,created_at:'2026-01-05 12:00:00',checks:{custom:'UNKNOWN'}})=>({
  ok:true,trade_id:tradeId,items:structuredClone(items),stage_counts:Object.fromEntries(['PLAN','ENTRY','MANAGEMENT','EXIT'].map(stage=>[stage,items.filter(row=>row.stage===stage).length])),review,max_items:20,
});
const states=new Map([[1,makeState()],[2,makeState(2,[{...item(22,'EXIT','Second trade note'),trade_id:2}],null)],[3,makeState(3,[],null)]]);
const response=data=>({ok:data.ok!==false,json:async()=>structuredClone(data)});
const defer=()=>{let resolve,reject;const promise=new Promise((yes,no)=>{resolve=yes;reject=no;});return{promise,resolve,reject};};
const fetch=async(url,options)=>{
  const parsed=new URL(url,'http://localhost/'),action=parsed.searchParams.get('action');
  requests.push({url,action,options});
  if(fetchOverride){const handler=fetchOverride;fetchOverride=null;return handler({url,action,options});}
  if(action==='evidence')return response(states.get(Number(parsed.searchParams.get('trade_id'))));
  if(action==='evidence_save'){
    const body=options.body,id=Number(body.get('trade_id'));
    const before=states.get(id),added={...item(33,body.get('stage'),body.get('notes')),trade_id:id,occurred_at:body.get('occurred_at').replace('T',' ')};
    const next=makeState(id,[...before.items,added],before.review&&{...before.review,is_stale:true});states.set(id,next);return response({...next,message:'Saved'});
  }
  if(action==='evidence_delete'){
    const body=JSON.parse(options.body),before=states.get(body.trade_id),next=makeState(body.trade_id,before.items.filter(row=>row.id!==body.id),null);
    states.set(body.trade_id,next);return response({...next,message:'Removed'});
  }
  if(action==='evidence_review'){
    const body=JSON.parse(options.body),before=states.get(body.trade_id),next=makeState(body.trade_id,before.items,{analysis:'Joint review result',status:'VERIFIED',is_stale:false,created_at:'2026-01-05 13:00:00',checks:{custom:'PASS'}});
    states.set(body.trade_id,next);return response(next);
  }
  throw new Error('Unexpected action '+action);
};
const context={document:{getElementById:$,createElement:tag=>new Element(tag),querySelector:selector=>selector==='meta[name="csrf-token"]'?{content:'test-token'}:null},
  FormData:MemoryFormData,fetch,AbortController,setTimeout,clearTimeout,
  window:{
    JournalPreferences:{maskDollarAmounts:value=>String(value??'').replace(/\$[\d,.]+/g,'***')},
    JournalI18n:{t:value=>language==='en'?`EN:${value}`:value,getLanguage:()=>language,refresh:()=>{refreshes++;}},
    confirm:()=>true,
    addEventListener:(type,callback)=>{if(!listeners.has(type))listeners.set(type,[]);listeners.get(type).push(callback);},
  },
};
vm.createContext(context);vm.runInContext(fs.readFileSync(path.join(__dirname,'../assets/evidence.js'),'utf8'),context);
const settle=async()=>{for(let i=0;i<3;i++)await new Promise(resolve=>setImmediate(resolve));};
const emit=async(type,detail)=>{for(const callback of listeners.get(type)||[])callback({detail});await settle();};
const trade=id=>({id,trade_time:'2026-01-05 10:00:00',model_snapshot:{rules:[{id:'custom',label:'My custom rule'}]}});
const requestCount=action=>requests.filter(row=>row.action===action).length;
const buttons=()=> $('evidenceItems').descendants(node=>node.tagName==='button');
const stage=label=>$('evidenceStages').children.find(button=>button.textContent.startsWith(label));

(async()=>{
  await emit('journal-trade-detail',{trade:trade(1)});
  assert.equal(form.elements.occurred_at.value,'2026-01-05T10:00:00');
  assert.equal($('evidenceStages').children.length,5);
  assert.equal($('evidenceItems').children.length,2);
  assert.equal(buttons().length,1,'The original screenshot has no delete control');
  assert.equal($('evidenceReport').hidden,false);
  assert.equal($('evidenceReport').textContent,'Saved timeline report');
  assert($('evidenceChecks').textContent.includes('My custom rule'));
  assert.equal(form.elements.tv_url.required,true);assert.equal(form.elements.tv_url.disabled,false);
  assert.equal(form.elements.screenshot.required,false);assert.equal(form.elements.screenshot.disabled,true);
  await stage('入场执行').fire('click');
  assert.equal($('evidenceItems').children.length,1);assert.equal(buttons().length,0);
  assert.equal(stage('入场执行').getAttribute('aria-pressed'),'true');
  await stage('离场结果').fire('click');assert($('evidenceItems').textContent.includes('此阶段还没有截图'));
  await stage('全部').fire('click');
  form.elements.source_type.value='UPLOAD';await $('evidenceSource').fire('change');
  assert.equal($('evidenceUploadField').hidden,false);assert.equal($('evidenceLinkField').hidden,true);
  assert.equal(form.elements.screenshot.required,true);assert.equal(form.elements.screenshot.disabled,false);
  assert.equal(form.elements.tv_url.required,false);assert.equal(form.elements.tv_url.disabled,true);
  form.elements.stage.value='MANAGEMENT';form.elements.notes.value='Risk moved at 0.5R';
  const file={name:'local.png',size:1200,type:'image/png'};form.elements.screenshot.files=[file];
  await form.fire('submit');await settle();
  const saved=requests.find(row=>row.action==='evidence_save');assert(saved);
  assert(saved.options.body instanceof MemoryFormData);assert.equal(saved.options.headers['X-CSRF-Token'],'test-token');
  assert.equal(saved.options.body.get('screenshot'),file);assert.equal(saved.options.body.get('trade_id'),'1');
  assert.equal(saved.options.body.get('stage'),'MANAGEMENT');assert.equal(saved.options.body.get('tv_url'),null);
  assert.deepEqual([...saved.options.body.keys()].sort(),['notes','occurred_at','screenshot','source_type','stage','trade_id']);
  for(const key of ['net_pnl','net_amount','profit','commission','swap'])assert.equal(saved.options.body.get(key),null);
  assert.equal(form.elements.notes.value,'');assert.equal(form.elements.screenshot.files.length,0);
  assert($('evidenceReviewStatus').textContent.includes('已更新'));
  assert.equal($('evidenceItems').children.length,3);

  form.elements.source_type.value='LINK';await $('evidenceSource').fire('change');
  form.elements.tv_url.value='https://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/';
  form.elements.stage.value='EXIT';
  const pendingWrite=defer();fetchOverride=()=>pendingWrite.promise;
  await form.fire('submit');await settle();
  assert.equal($('evidenceSave').disabled,true);assert.equal($('evidenceReview').disabled,true);
  const beforeDouble=requestCount('evidence_save');
  await form.fire('submit');await $('evidenceReview').fire('click');await settle();
  assert.equal(requestCount('evidence_save'),beforeDouble,'A pending save blocks repeated submit events');
  assert.equal(requestCount('evidence_review'),0,'A pending save blocks review clicks');
  const linkRequest=requests.filter(row=>row.action==='evidence_save').at(-1);
  assert.equal(linkRequest.options.body.get('tv_url'),'https://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/');
  assert.equal(linkRequest.options.body.get('screenshot'),null,'Link saves omit the stale upload field');
  const beforeReload=requestCount('evidence');
  await emit('journal-trade-detail',{trade:trade(1)});
  assert.equal(requestCount('evidence'),beforeReload,'Same-trade reload waits for the in-flight write');
  pendingWrite.resolve(response(states.get(1)));await settle();
  assert.equal($('evidenceSave').disabled,false);assert.equal(requestCount('evidence'),beforeReload+1,'Deferred reload follows the completed write');

  await $('evidenceReview').fire('click');await settle();
  const reviewed=requests.find(row=>row.action==='evidence_review');
  assert.deepEqual(JSON.parse(reviewed.options.body),{trade_id:1,language:'zh-CN'});
  assert.equal($('evidenceReport').textContent,'Joint review result');assert($('evidenceChecks').textContent.includes('已确认'));
  assert.equal($('evidenceReport').hidden,false);
  language='en';await emit('journal-language-changed');
  assert(stage('EN:盘前计划'));assert($('evidenceChecks').textContent.includes('EN:已确认'));
  assert($('evidenceChecks').textContent.includes('My custom rule'),'User model names are retained');
  assert(!$('evidenceItems').textContent.includes('EN:User evidence note'),'User evidence notes are retained');
  assert(refreshes>0);
  language='zh-CN';await emit('journal-language-changed');

  const failedLoad=defer();fetchOverride=()=>failedLoad.promise;
  await emit('journal-trade-detail',{trade:trade(2)});
  assert.equal($('evidenceReport').hidden,true);assert.equal($('evidenceReport').textContent,'');
  assert.equal($('evidenceChecks').children.length,0);assert.equal($('evidenceStages').children.length,0);
  assert.equal($('evidenceCount').textContent,'—','Old trade count is cleared immediately');
  failedLoad.resolve(response({ok:false,message:'Memory-only server error'}));await settle();
  assert.equal($('evidenceError').hidden,false);assert.equal($('evidenceReload').hidden,false);
  assert.equal($('evidenceReport').hidden,true,'Load failure cannot reveal the previous trade report');
  assert.equal($('evidenceSave').disabled,true);
  await $('evidenceReload').fire('click');await settle();
  assert($('evidenceItems').textContent.includes('Second trade note'));

  const oldGet=defer();fetchOverride=()=>oldGet.promise;
  await emit('journal-trade-detail',{trade:trade(1)});
  await emit('journal-trade-detail',{trade:trade(3)});
  assert.equal($('evidenceCount').textContent,'0 · 阶段证据');
  oldGet.resolve(response(states.get(1)));await settle();
  assert.equal($('evidenceCount').textContent,'0 · 阶段证据','An old GET from another trade cannot overwrite the active trade');
  assert.equal($('evidenceReview').disabled,true,'Empty timeline cannot be reviewed');
  assert.equal($('evidenceReport').hidden,true);

  await emit('journal-trade-detail',{trade:trade(1)});
  const remove=buttons()[0];assert(remove);
  await remove.fire('click');await settle();
  const deleted=requests.find(row=>row.action==='evidence_delete');assert(deleted);
  assert.deepEqual(Object.keys(JSON.parse(deleted.options.body)).sort(),['id','trade_id']);
  assert.equal(JSON.parse(deleted.options.body).id,11,'Only supplementary evidence can be deleted');
  assert($('evidenceItems').textContent.includes('原交易图表'));
  console.log('PASS: actual evidence UI stage/source events, private multipart payloads, double-submit protection, deferred write reload, report clearing on failure, stale GET isolation, original-image deletion protection and language rerender.');
})().catch(error=>{console.error(error);process.exitCode=1;});
