'use strict';
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');

// Run the real post-trade script and its real app integration handlers against
// a memory DOM/transport. No browser, personal record or database is touched.
class Element{
  constructor(id){this.id=id;this.value='';this.disabled=false;this.hidden=false;this.readOnly=false;this.textContent='';this.listeners=new Map();this.attributes={};this.open=true;}
  addEventListener(type,callback){if(!this.listeners.has(type))this.listeners.set(type,[]);this.listeners.get(type).push(callback);}
  async fire(type){const event={target:this,currentTarget:this,preventDefault(){}};for(const callback of this.listeners.get(type)||[])await callback(event);}
  setAttribute(name,value){this.attributes[name]=value;}
  focus(){this.focused=true;}
  replaceChildren(...children){this.children=children;}
  reset(){for(const field of Object.values(this.elements??{}))field.value='';}
  reportValidity(){return true;}
}
const markup=fs.readFileSync(path.join(__dirname,'../lib/views/post-trade-mental.php'),'utf8');
const elements=new Map([...markup.matchAll(/\bid="([^"]+)"/g)].map(match=>[match[1],new Element(match[1])]));
elements.set('detailDialog',new Element('detailDialog'));
const $=id=>elements.get(id),form=$('postTradeMentalForm'),note=$('detailPostTradeNotes'),emotion=$('detailPostTradeEmotion');
for(const id of ['importForm','importPostMentalPrivacy','pendingAuditInfo','importTitle','importSubmit'])elements.set(id,new Element(id));
$('importForm').elements={};for(const name of ['post_trade_emotion','post_trade_notes','symbol','trade_time','r_multiple','direction','notes'])$('importForm').elements[name]=new Element(name);
const listeners=new Map(),requests=[],events=[];let language='zh-CN',override=null;
const trade=(id,extra={})=>({id,symbol:'NAS100',direction:'SELL',trade_time:'2026-01-05 10:00:00',r_multiple:0,execution_score:85,emotion_tag:'CALM',self_emotion_tag:'CALM',post_trade_emotion:null,post_trade_notes:'',...extra});
const rows=new Map([[1,trade(1)],[2,trade(2)],[3,trade(3,{post_trade_emotion:'RELIEVED',post_trade_notes:'Stayed calm after $50 changed to 0R.'})]]);
const appState={activeTrade:rows.get(1),data:{trades:[...rows.values()]},detailDraftNotes:'Unsaved SOP draft must stay untouched.',pendingAuditId:null};
const clone=value=>JSON.parse(JSON.stringify(value));
const response=data=>({ok:data.ok!==false,json:async()=>clone(data)});
const window={JournalI18n:{getLanguage:()=>language,t:value=>language==='en'?`EN:${value}`:value,refresh(){}},JournalPreferences:{maskDollarAmounts:value=>String(value??'').replace(/\$[\d,.]+/g,'***')},
  addEventListener(type,callback){if(!listeners.has(type))listeners.set(type,[]);listeners.get(type).push(callback);},
  dispatchEvent(event){events.push(event);for(const callback of listeners.get(event.type)||[])callback(event);return true;},
};
const fetch=async(url,options)=>{const body=JSON.parse(options.body);requests.push({url,options,body});if(override){const next=override;override=null;return next({url,options,body});}
  const record={...rows.get(body.id),post_trade_emotion:body.post_trade_emotion||null,post_trade_notes:body.post_trade_notes};rows.set(body.id,record);return response({ok:true,trade:record});};
class CustomEvent{constructor(type,options={}){this.type=type;this.detail=options.detail;}}
const context={window,document:{getElementById:$,querySelector:()=>({content:'mental-csrf-token'})},fetch,CustomEvent,AbortController,setTimeout,clearTimeout,state:appState,$,console,importPostMentalOriginal:null,renderedModelKey:'',maskDollarAmounts:window.JournalPreferences.maskDollarAmounts,setText:(id,text)=>{$(id).textContent=text;},renderDashboard(){},renderImportSource(){},renderImportModel(){},rText:value=>`${value}R`,element:()=>new Element('')};
vm.createContext(context);
const appSource=fs.readFileSync(path.join(__dirname,'../assets/app.js'),'utf8');
const begin=appSource.indexOf("  window.addEventListener('journal-trade-detail-request'"),end=appSource.indexOf("  $('importForm').elements.post_trade_notes.addEventListener",begin);
assert(begin>=0&&end>begin,'Real app integration handlers are present');
vm.runInContext(appSource.slice(begin,end),context);
const importBegin=appSource.indexOf('  function initializeImportMental('),importEnd=appSource.indexOf('  function renderCapturedPlanGate()',importBegin);
assert(importBegin>=0&&importEnd>importBegin);vm.runInContext(appSource.slice(importBegin,importEnd),context);
vm.runInContext(fs.readFileSync(path.join(__dirname,'../assets/post-trade-mental.js'),'utf8'),context);
const settle=async()=>{for(let i=0;i<3;i++)await new Promise(resolve=>setImmediate(resolve));};
const open=async id=>{appState.activeTrade=appState.data.trades.find(row=>row.id===id)||rows.get(id);window.dispatchEvent(new CustomEvent('journal-trade-detail',{detail:{trade:appState.activeTrade}}));await settle();};
const defer=()=>{let resolve;const promise=new Promise(yes=>resolve=yes);return{promise,resolve};};

(async()=>{
  assert(events.some(event=>event.type==='journal-trade-detail-request'),'Late module requests the currently open detail record');
  assert.equal(emotion.value,'','Blank historical state never inherits CALM from entry emotion');
  assert.equal(note.value,'');assert.equal($('postTradeMentalSave').disabled,false);
  const importForm=$('importForm');importForm.elements.post_trade_emotion.value='REGRET';importForm.elements.post_trade_notes.value='Unsaved new-trade mental draft.';
  vm.runInContext('setImportAuditMode(null)',context);
  assert.equal(importForm.elements.post_trade_emotion.value,'REGRET');assert.equal(importForm.elements.post_trade_notes.value,'Unsaved new-trade mental draft.','Reopening ordinary New trade preserves its unsaved mental fields');
  context.pendingMentalTrade=trade(3,{post_trade_emotion:'RELIEVED',post_trade_notes:'Hidden $50 in a pending trade.'});
  vm.runInContext('setImportAuditMode(pendingMentalTrade)',context);
  assert.equal(importForm.elements.post_trade_emotion.value,'RELIEVED');assert.equal(importForm.elements.post_trade_notes.value,'Hidden *** in a pending trade.');assert.equal(importForm.elements.post_trade_notes.readOnly,true);
  importForm.reset();vm.runInContext('initializeImportMental(null);setImportAuditMode(null)',context);
  assert.equal(importForm.elements.post_trade_notes.value,'');assert.equal(importForm.elements.post_trade_emotion.value,'');assert.equal(importForm.elements.post_trade_notes.readOnly,false);assert.equal(context.importPostMentalOriginal,'');assert.equal($('importPostMentalPrivacy').hidden,true,'Successful import cleanup prevents masked raw notes leaking to the next record');
  assert((/form\.reset\(\);\s+initializeImportMental\(null\);/).test(appSource),'Real import success handler invokes the cleanup');
  emotion.value='FRUSTRATED';await emotion.fire('change');note.value='BE was frustrating. I waited for my next setup.';await note.fire('input');
  const dirtyText=note.value;
  await open(1);assert.equal(note.value,dirtyText,'Same-record SOP save/detail refresh preserves unsaved mental notes');assert.equal(emotion.value,'FRUSTRATED');
  await form.fire('submit');await settle();
  assert.equal(requests.length,1);assert.equal(requests[0].url,'api.php?action=post_trade_mental');
  assert.equal(requests[0].options.headers['X-CSRF-Token'],'mental-csrf-token');
  assert.deepEqual(Object.keys(requests[0].body).sort(),['id','post_trade_emotion','post_trade_notes']);
  assert.equal(requests[0].body.post_trade_emotion,'FRUSTRATED');assert.equal(requests[0].body.post_trade_notes,dirtyText);
  assert.equal(appState.data.trades[0].post_trade_emotion,'FRUSTRATED','Dedicated success merges mental fields into cached trade');
  assert.equal(appState.activeTrade.r_multiple,0);assert.equal(appState.activeTrade.execution_score,85);assert.equal(appState.activeTrade.emotion_tag,'CALM');
  assert.equal(appState.detailDraftNotes,'Unsaved SOP draft must stay untouched.');
  assert.equal($('postTradeMentalSaved').textContent,'感受已保存');

  note.value='Keep this draft if saving fails.';await note.fire('input');
  override=()=>response({ok:false,message:'Retry this save.'});await form.fire('submit');await settle();
  assert.equal(note.value,'Keep this draft if saving fails.');assert.equal($('postTradeMentalError').hidden,false);assert.equal($('postTradeMentalSave').disabled,false);
  language='en';window.dispatchEvent(new CustomEvent('journal-language-changed'));assert.equal(note.value,'Keep this draft if saving fails.');assert.equal(emotion.value,'FRUSTRATED');assert($('postTradeMentalSave').textContent.startsWith('EN:'));
  language='zh-CN';window.dispatchEvent(new CustomEvent('journal-language-changed'));
  await form.fire('submit');await settle();assert.equal($('postTradeMentalError').hidden,true);

  await open(3);assert.equal(note.value,'Stayed calm after *** changed to 0R.');assert.equal(note.readOnly,true);assert.equal($('postTradeMentalPrivacy').hidden,false);
  await form.fire('submit');await settle();assert.equal(requests.at(-1).body.post_trade_notes,'Stayed calm after $50 changed to 0R.','Masked existing note preserves raw text during a normal save');
  await $('rewritePostTradeMental').fire('click');assert.equal(note.readOnly,false);assert.equal(note.value,'Stayed calm after *** changed to 0R.');assert.equal($('postTradeMentalPrivacy').hidden,true);
  await form.fire('submit');await settle();assert.equal(requests.at(-1).body.post_trade_notes,'Stayed calm after *** changed to 0R.','Only explicit R rewrite replaces masked raw text');

  await open(2);assert.equal(emotion.value,'');assert.equal(note.value,'');assert.equal($('postTradeMentalError').hidden,true);
  note.value='Record raw $20 and mask it.';await note.fire('input');assert.equal(note.value,'Record raw *** and mask it.');assert.equal(note.readOnly,true);
  await form.fire('submit');await settle();assert.equal(requests.at(-1).body.post_trade_notes,'Record raw $20 and mask it.');

  await open(1);emotion.value='REGRET';await emotion.fire('change');note.value='Slow save belongs only to trade one.';await note.fire('input');
  const slow=defer();override=()=>slow.promise;const pending=form.fire('submit');await settle();const count=requests.length;
  assert.equal($('postTradeMentalSave').disabled,true);await form.fire('submit');assert.equal(requests.length,count,'Repeated submit is blocked until the first save finishes');
  await open(2);assert.equal(emotion.value,'');assert.equal(note.value,'Record raw *** and mask it.');
  const savedOne={...rows.get(1),post_trade_emotion:'REGRET',post_trade_notes:'Slow save belongs only to trade one.'};rows.set(1,savedOne);slow.resolve(response({ok:true,trade:savedOne}));await pending;await settle();
  assert.equal(emotion.value,'','A late response from trade one cannot replace trade two fields');assert.equal(note.value,'Record raw *** and mask it.');
  assert.equal(appState.activeTrade.id,2);assert.equal(appState.data.trades[0].post_trade_emotion,'REGRET','Background success updates the correct cached record');
  await open(1);assert.equal(emotion.value,'REGRET');assert.equal(note.value,'Slow save belongs only to trade one.');

  emotion.value='';await emotion.fire('change');note.value='';await note.fire('input');await form.fire('submit');await settle();
  assert.equal(requests.at(-1).body.post_trade_emotion,'');assert.equal(appState.activeTrade.post_trade_emotion,null,'Explicit empty selection clears the recorded feeling');
  assert(requests.every(request=>request.url==='api.php?action=post_trade_mental'),'Mental-only saves never call score update or AI endpoints');
  const codes=[...markup.matchAll(/<option value="([A-Z_]+)"/g)].map(match=>match[1]);assert.deepEqual(codes,['CALM','RELIEVED','FRUSTRATED','REGRET','OVERCONFIDENT','ANXIOUS','TIRED']);
  const dialogs=fs.readFileSync(path.join(__dirname,'../lib/views/dialogs.php'),'utf8');assert(dialogs.includes('name="post_trade_emotion"'));assert(dialogs.includes('name="post_trade_notes"'));assert(dialogs.includes('maxlength="4000"'));
  console.log('PASS: actual post-trade mental UI ready sync, blank defaults, independent CSRF save, SOP draft preservation, failures, currency privacy, clear action, stale-trade isolation and bilingual rerender.');
})().catch(error=>{console.error(error);process.exitCode=1;});
