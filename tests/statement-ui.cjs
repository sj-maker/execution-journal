'use strict';

const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const assert=require('node:assert/strict');
const {File}=require('node:buffer');

// Execute the actual private UI script with DOM events and a fake in-memory
// fetch transport. This test never opens a browser, uploads files or uses MySQL.
const elements=new Map();
let document;
class Element {
  constructor(tag,id=''){
    this.tagName=tag;this.id=id;this.children=[];this.parentElement=null;
    this.attributes={};this.listeners=new Map();this._text='';this._value='';
    this.hidden=false;this.disabled=false;this.checked=false;this.required=false;
    this.indeterminate=false;this.open=false;this.files=[];this.isConnected=true;
    const classes=new Set();
    this.classList={add:(...names)=>names.forEach(name=>classes.add(name)),remove:(...names)=>names.forEach(name=>classes.delete(name)),contains:name=>classes.has(name),toggle:(name,on)=>{if(on===undefined)on=!classes.has(name);if(on)classes.add(name);else classes.delete(name);return on;}};
  }
  set textContent(value){this._text=String(value);this.children=[];}
  get textContent(){return this._text+this.children.map(child=>typeof child==='string'?child:child.textContent).join('');}
  set value(value){this._value=String(value);if(this.type==='file'&&!this._value)this.files=[];}
  get value(){return this._value;}
  append(...children){for(const child of children){if(child&&typeof child!=='string')child.parentElement=this;this.children.push(child);}}
  replaceChildren(...children){this._text='';this.children=[];this.append(...children);}
  setAttribute(name,value){this.attributes[name]=String(value);}
  getAttribute(name){return this.attributes[name]??null;}
  addEventListener(type,listener){if(!this.listeners.has(type))this.listeners.set(type,[]);this.listeners.get(type).push(listener);}
  async fire(type,extra={}){const event={target:this,currentTarget:this,preventDefault(){this.defaultPrevented=true;},...extra};for(const listener of this.listeners.get(type)||[])await listener(event);return event;}
  showModal(){this.open=true;}
  close(){this.open=false;for(const listener of this.listeners.get('close')||[])listener({target:this});}
  focus(){document.activeElement=this;}
  contains(target){return target===this||this.children.some(child=>typeof child!=='string'&&child.contains(target));}
  reportValidity(){if(this.disabled)return true;if(this.required&&!this.value)return false;if(this.type==='number'){const value=Number(this.value);if(!Number.isFinite(value))return false;if(this.min!==undefined&&value<Number(this.min))return false;if(this.max!==undefined&&value>Number(this.max))return false;}return true;}
  descendants(predicate){const result=[];for(const child of this.children){if(typeof child==='string')continue;if(predicate(child))result.push(child);result.push(...child.descendants(predicate));}return result;}
  querySelectorAll(selector){if(selector==='input[type=number]')return this.descendants(child=>child.tagName==='input'&&child.type==='number');return[];}
  getBoundingClientRect(){return{left:0,right:1000,top:0,bottom:800};}
}
const markup=fs.readFileSync(path.join(__dirname,'../lib/views/statement-dialog.php'),'utf8');
for(const match of markup.matchAll(/<([a-z][a-z0-9]*)\b([^>]*\bid="([^"]+)"[^>]*)>/gi)){
  const element=new Element(match[1],match[3]);
  for(const attr of match[2].matchAll(/([\w-]+)(?:="([^"]*)")?/g)){
    const name=attr[1],value=attr[2]??'';element.setAttribute(name,value);
    if(['value','type','min','max','step'].includes(name))element[name]=value;
    if(['hidden','disabled','required'].includes(name))element[name]=true;
  }
  elements.set(element.id,element);
}
elements.set('openStatementImport',new Element('button','openStatementImport'));
const $=id=>elements.get(id);
const dialog=$('statementImportDialog');
for(const element of elements.values())if(element!==dialog)dialog.append(element);
const body=new Element('body');body.append(dialog);
document={
  body,activeElement:$('openStatementImport'),getElementById:$,
  createElement:tag=>new Element(tag),
  querySelector:selector=>selector==='meta[name="csrf-token"]'?{content:'test-token'}:selector==='meta[name="app-timezone"]'?{content:'Asia/Kuala_Lumpur'}:selector==='dialog[open]'&&dialog.open?dialog:null,
};
let preferences={default_1r_risk:100,defaultBlind:true,defaultPeriod:'week',density:'compact',language:'en'};
const preferenceWrites=[],requests=[],events=[];
const previewRows=[
  {external_ticket_id:'A-001',import_source:'ctrader',symbol:'NAS100',direction:'BUY',open_time:'2026-01-05 10:00:00',close_time:'2026-01-05 11:00:00',entry_price:'21000.000000',close_price:'21001.000000',r_multiple:1.85,net_amount:185,is_duplicate:false,plan:{id:7,is_locked:1,htf_bias:'Bullish'}},
  {external_ticket_id:'A-002',import_source:'ctrader',symbol:'XAUUSD',direction:'SELL',open_time:'2026-01-06 10:00:00',close_time:'2026-01-06 11:00:00',entry_price:'2800.000000',close_price:'2799.000000',r_multiple:-1,net_amount:-100,is_duplicate:false,plan:null},
  {external_ticket_id:'A-003',import_source:'ctrader',symbol:'EURUSD',direction:'BUY',open_time:'2026-01-07 10:00:00',close_time:'2026-01-07 11:00:00',entry_price:'1.100000',close_price:'1.110000',r_multiple:0.5,net_amount:50,is_duplicate:true,plan:null},
];
const fetch=async(url,options)=>{
  requests.push({url,options});
  if(url==='api/parse_statement.php'){
    assert(options.body instanceof FormData);
    assert.equal(options.headers['X-CSRF-Token'],'test-token');
    assert.equal(options.body.get('timezone'),'Asia/Kuala_Lumpur');
    assert(options.body.get('statement') instanceof File);
    return{ok:true,json:async()=>({ok:true,source:'ctrader',rows:structuredClone(previewRows),warnings:[]})};
  }
  if(url==='api/import_trades.php')return{ok:true,json:async()=>({ok:true,imported_count:1,duplicate_count:0,trade_ids:[101],pending_count:1})};
  throw new Error('Unexpected network target: '+url);
};
const context={
  document,fetch,FormData,AbortController,setTimeout,clearTimeout,
  window:{
    JournalPreferences:{read:()=>({...preferences}),write:value=>{preferences={...value};preferenceWrites.push({...value});},maskDollarAmounts:value=>String(value??'')},
    dispatchEvent:event=>events.push(event),
  },
  CustomEvent:class{constructor(type,options={}){this.type=type;this.detail=options.detail;}},
};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(__dirname,'../assets/statement-import.js'),'utf8'),context);
const numberInputs=()=> $('statementPreviewRows').descendants(node=>node.tagName==='input'&&node.type==='number');
const checks=()=> $('statementPreviewRows').descendants(node=>node.tagName==='input'&&node.type==='checkbox');
const file=new File(['Synthetic statement for memory-only UI tests'], 'synthetic.csv',{type:'text/csv'});
async function preview(){
  $('statementFile').files=[file];$('statementFile').value='synthetic.csv';
  await $('statementFile').fire('change');
  assert.equal($('statementError').hidden,true,$('statementError').textContent);
  assert.equal($('statementPreview').hidden,false);
  assert.equal(numberInputs().length,3);
}

(async()=>{
  await $('openStatementImport').fire('click');
  assert.equal(dialog.open,true);
  assert.equal($('statementRisk').value,'100');
  await preview();
  assert.equal(requests[0].options.body.get('risk_per_1r'),'100');
  assert.deepEqual(numberInputs().map(node=>node.value),['1.85','-1.00','0.50']);
  assert.deepEqual(checks().map(node=>node.checked),[true,true,false]);
  assert.equal(checks()[2].disabled,true,'Duplicate orders cannot be selected');
  assert(!dialog.textContent.includes('185'),'Raw net amount is never rendered as text');
  assert(!dialog.textContent.includes('-100'),'Raw loss amount is never rendered as text');

  $('statementRisk').value='200';
  await $('statementRisk').fire('input');
  assert.deepEqual(numberInputs().map(node=>node.value),['0.93','-0.50','0.25']);
  assert.equal(requests.length,1,'R edits recalculate locally without resubmitting the statement');
  assert.equal(preferences.default_1r_risk,200);
  assert.equal(preferences.defaultPeriod,'week');
  assert.equal(preferences.density,'compact');
  assert.equal(preferences.language,'en');
  assert(!JSON.stringify(preferenceWrites).includes('net_amount'));
  assert(!JSON.stringify(preferenceWrites).includes('185'));

  numberInputs()[0].value='1.25';
  await numberInputs()[0].fire('input');
  assert($('statementPreviewRows').textContent.includes('+1.25R'));
  checks()[1].checked=false;await checks()[1].fire('change');
  numberInputs()[1].value='9999';await numberInputs()[1].fire('input');
  assert.equal($('confirmStatementImport').listeners.get('click')?.length,1,'The confirmation button must invoke the import handler');
  await $('confirmStatementImport').fire('click');
  const imported=requests.find(request=>request.url==='api/import_trades.php');
  assert(imported,'An invalid unselected row must not block a valid selected order: '+$('statementError').textContent);
  const payload=JSON.parse(imported.options.body);
  assert.deepEqual(Object.keys(payload),['trades']);
  assert.equal(payload.trades.length,1);
  assert.equal(payload.trades[0].r_multiple,1.25);
  assert.deepEqual(Object.keys(payload.trades[0]).sort(),['external_ticket_id','import_source','symbol','direction','open_time','close_time','entry_price','close_price','r_multiple'].sort());
  for(const forbidden of ['net_amount','net_pnl','profit','commission','swap','risk_per_1r','default_1r_risk','is_duplicate','plan'])assert(!(forbidden in payload.trades[0]),forbidden+' must not be sent to the import endpoint');
  assert.equal($('statementImportSuccess').hidden,false);
  assert.equal($('statementPreviewRows').children.length,0);
  assert.equal($('statementFile').value,'');
  assert.equal($('confirmStatementImport').disabled,true);
  $('statementRisk').value='300';await $('statementRisk').fire('input');
  assert.equal($('statementPreviewRows').children.length,0,'Success clears private rows; changing risk cannot reconstruct old orders');
  assert(events.some(event=>event.type==='trades-imported'));
  assert(events.some(event=>event.type==='trade-saved'));

  await $('cancelStatementImport').fire('click');
  assert.equal(dialog.open,false);
  assert.equal(document.activeElement,$('openStatementImport'));
  await $('openStatementImport').fire('click');
  assert.equal($('statementRisk').value,'300','Only the saved risk baseline is restored');
  await preview();
  await $('closeStatementImport').fire('click');
  assert.equal($('statementPreviewRows').children.length,0);
  assert.equal($('statementFile').files.length,0);
  assert.equal($('statementPreview').hidden,true);
  $('statementRisk').value='200';await $('statementRisk').fire('input');
  assert.equal($('statementPreviewRows').children.length,0,'Closing clears private rows and source file');
  assert.equal(requests.filter(request=>request.url==='api/import_trades.php').length,1);
  console.log('PASS: actual statement UI events, local 185/-100 to R conversion, risk 100→200, manual R edits, duplicate/selection rules, amount-free JSON, merged preferences and private preview clearing on success/close.');
})().catch(error=>{console.error(error);process.exitCode=1;});
