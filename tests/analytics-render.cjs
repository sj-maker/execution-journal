'use strict';
// Execute production renderers against a memory DOM. No browser or user data writes.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
class E{
 constructor(tag='div'){this.tagName=tag;this.children=[];this.parent=null;this.attrs={};this.dataset={};this.style={setProperty(k,v){this[k]=v;}};this.value='';this.hidden=false;this.listeners={};this.className='';this.classList={add:n=>{this.className+=' '+n;},toggle:()=>{}};}
 set textContent(v){this.text=String(v);this.children=[];}get textContent(){return (this.text??'')+this.children.map(n=>n.textContent??'').join('');}get firstChild(){return this.children[0];}
 append(...nodes){for(const n of nodes){n.parent=this;this.children.push(n);}}replaceChildren(...nodes){this.text='';this.children=[];this.append(...nodes);}setAttribute(k,v){this.attrs[k]=String(v);}getAttribute(k){return this.attrs[k];}addEventListener(t,fn){(this.listeners[t]??=[]).push(fn);}fire(t){for(const fn of this.listeners[t]??[])fn({target:this,preventDefault(){}});}remove(){if(this.parent)this.parent.children=this.parent.children.filter(n=>n!==this);}replaceWith(n){if(this.parent){const i=this.parent.children.indexOf(this);this.parent.children[i]=n;n.parent=this.parent;}}
 querySelector(s){const match=n=>s[0]==='.'?n.className.split(' ').includes(s.slice(1)):n.tagName===s;for(const c of this.children){if(match(c))return c;const found=c.querySelector(s);if(found)return found;}return null;}
}
class Event{constructor(type,options={}){this.type=type;this.detail=options.detail;}}
const fixture={trades:[
 {id:3,symbol:'NAS100',direction:'SELL',trade_time:'2026-11-18 11:00:00',trade_open_ts:3000,trade_close_ts:4000,r_multiple:1.5,execution_score:null,audit_status:'pending',emotion_tag:'CALM',time_since_last_loss_mins:null,behavior:{revenge:false,fomo:false,early:false}},
 {id:2,symbol:'NAS100',direction:'BUY',trade_time:'2026-11-17 11:00:00',trade_open_ts:2000,trade_close_ts:2500,r_multiple:-1,execution_score:100,audit_status:'audited',emotion_tag:'CALM',time_since_last_loss_mins:null,behavior:{revenge:false,fomo:false,early:false},post_trade_emotion:'FRUSTRATED',mfe_r:.5,mae_r:1,exit_reason:'STOP_LOSS',model_snapshot:{id:2,name:'My setup',version:1}},
 {id:1,symbol:'XAUUSD',direction:'SELL',trade_time:'2026-11-16 10:00:00',trade_open_ts:1000,trade_close_ts:1500,r_multiple:0,execution_score:85,audit_status:'audited',emotion_tag:'CALM',time_since_last_loss_mins:null,behavior:{revenge:false,fomo:false,early:false},mfe_r:null,mae_r:null,model_snapshot:{id:1,name:'My setup',version:1}}
]};
function harness(page,view,charts=true){
 const ids=new Map(),get=id=>ids.get(id),add=id=>{const e=new E();ids.set(id,e);return e;};
 for(const id of ['analyticsPeriod','analyticsSample','analyticsDescription','executionDonut','donutTotal','donutLegend','dashboardRecent'])add(id);get('analyticsPeriod').value='all';
 const target=add(page==='dashboard'?'dashboardInsights':'analyticsContent'),kpis=Array.from({length:4},()=>new E()),tabs=['overview','performance','time','risk','drawdown','behaviour','exits','psychology','matrix'].map(v=>{const e=new E('a');e.href=`http://local/analytics.php?view=${v}`;return e;});
 if(page==='analytics'){const form=add('analysisFilters');form.elements={};for(const key of ['from','to','symbol','direction','model','min_score','max_score','plan','emotion','audit','account'])form.elements[key]=new E('input');for(const id of ['analysisFilterCount','analysisFilterError','analysisReset','analysisPresetName','analysisSavePreset','analysisPreset','analysisDeletePreset'])add(id);}
 const listeners={},storage=new Map(),draws=[];
 class Chart{constructor(canvas,config){this.config=config;draws.push(config);}destroy(){if(this.dead)throw new Error('Chart destroyed twice');this.dead=true;}setDatasetVisibility(){}update(){}}
 const window={JournalPreferences:{maskDollarAmounts:s=>String(s).replace(/\$[\d,.]+/g,'***')},JournalI18n:{t:s=>s},addEventListener(t,fn){(listeners[t]??=[]).push(fn);},dispatchEvent(e){for(const fn of listeners[e.type]??[])fn(e);}};if(charts)window.Chart=Chart;
 const document={body:{dataset:{page,view}},getElementById:get,querySelector:()=>({content:'Asia/Kuala_Lumpur'}),querySelectorAll:s=>s==='.analytics-tabs a'?tabs:s==='.kpi-card'?kpis:[],createElement:t=>new E(t),createElementNS:(ns,t)=>{const e=new E(t);e.namespaceURI=ns;return e;}};
 const context={window,document,Intl,Date,Node:E,CustomEvent:Event,URL,URLSearchParams,location:{search:'',href:'http://local/analytics.php'},localStorage:{getItem:k=>storage.get(k)??null,setItem:(k,v)=>storage.set(k,v)},FormData:class{constructor(form){this.form=form;}*[Symbol.iterator](){for(const [k,v]of Object.entries(this.form.elements))yield[k,v.value];}},console,Chart};
 vm.createContext(context);for(const file of ['chart-presentation','analysis-engine','analytics-visuals','analytics','advanced-analysis'])vm.runInContext(fs.readFileSync(`assets/${file}.js`,'utf8'),context);
 let data=fixture;window.addEventListener('journal-analysis-refresh',()=>window.JournalAnalytics.render(data,true));
 function receive(value){data=value;window.dispatchEvent(new Event('journal-analysis-data',{detail:{data}}));window.JournalAnalytics.render(data,true);}
 return {receive,window,get,target,draws,tabs,location:context.location};
}
const views=['overview','performance','time','risk','drawdown','behaviour','exits','psychology','matrix'];
for(const charts of [true,false])for(const view of ['dashboard',...views]){const h=harness(view==='dashboard'?'dashboard':'analytics',view,charts);h.receive(fixture);assert(h.target.children.length>0,view+' has connected content');if(view!=='dashboard')assert.equal(h.get('analysisFilters').elements.account.children.length,2,'Missing account_name must not crash filter initialization');h.receive({trades:[]});assert(h.target.children.length>0,'Empty '+view+' remains usable');}
const h=harness('analytics','matrix');h.receive(fixture);const form=h.get('analysisFilters');form.elements.symbol.value='NAS100';form.fire('submit');assert.equal(h.get('analysisFilterCount').textContent,'2 / 3');assert(h.tabs.every(a=>new URL(a.href).searchParams.has('af')),'Tabs preserve applied filters');
form.elements.min_score.value='90';form.fire('input');h.receive(fixture);assert.equal(form.elements.min_score.value,'90','Background data does not overwrite unsubmitted filters');form.fire('submit');assert.equal(h.get('analysisFilterCount').textContent,'1 / 3','Execution filters exclude pending rows');
const matrix=harness('analytics','matrix');matrix.receive({trades:fixture.trades.filter(t=>t.model_snapshot)});const modelTable=matrix.target.children.find(n=>n.querySelector('h2')?.textContent==='模型与方向交叉分析');const body=modelTable.children[1].children[0].children[1];assert.equal(body.children.length,2,'Different model IDs sharing a name/version must not merge');
const d=harness('dashboard','dashboard');d.receive(fixture);assert.equal(d.get('donutTotal').textContent,'2','Execution distribution counts audited trades only');assert.equal(d.window.JournalAnalytics.scope(fixture).stats.audited_count,2);
function nodes(root,test){return [...(test(root)?[root]:[]),...root.children.flatMap(n=>nodes(n,test))];}
const overview=harness('analytics','overview');overview.receive(fixture);const equityPanel=overview.target.children[0];equityPanel.querySelector('.chart-toolbar').children[1].fire('click');assert.equal(overview.draws[0].data.labels[1],'2026-11-16','Equity grouping switches to actual trading days');assert.equal(overview.draws[0].data.datasets[0].data.at(-1),.5);
const rollingPanel=overview.target.children.find(c=>c.querySelector('h2')?.textContent==='滚动交易表现');const beforeRolling=overview.draws.length;rollingPanel.querySelector('.chart-toolbar').children[0].fire('click');assert.equal(overview.draws.length,beforeRolling+2,'Complete rolling window draws two aligned panes');assert.equal(overview.draws.at(-2).options.scales.y.title.text,'R');assert.equal(overview.draws.at(-1).options.scales.y.title.text,'%');assert.equal(overview.draws.at(-1).options.scales.y.max,100);assert.equal(overview.draws.at(-1).options.scales.y1,undefined,'Units are not overlaid on one grid');rollingPanel.querySelector('.chart-toolbar').children[3].fire('click');overview.receive(fixture);
const time=harness('analytics','time');time.receive(fixture);const heatCell=nodes(time.target,n=>n.className==='heat-cell'&&n.disabled===false)[0];assert(heatCell);heatCell.fire('click');assert(nodes(time.target,n=>n.tagName==='a'&&n.href?.startsWith('gallery.php?trade=')).length>0,'Heat cells expose actual source trades');
const scatter=harness('analytics','performance');scatter.receive(fixture);const points=scatter.draws.find(c=>c.type==='scatter');assert.equal(points.data.datasets.reduce((n,ds)=>n+ds.data.length,0),2,'Pending scores never enter score scatter');points.options.onClick(null,[{datasetIndex:0,index:0}]);assert(scatter.location.href.startsWith('gallery.php?trade='));
const m=harness('analytics','matrix');m.receive(fixture);const visualMatrix=m.target.children[0].children[0];visualMatrix.querySelector('.chart-toolbar').children[1].fire('click');assert(nodes(visualMatrix,n=>n.className==='heat-cell').some(n=>n.textContent.includes('样本 0 / 1')&&n.textContent.startsWith('—')),'Pending-only matrix cell remains missing after switching to execution scores');
console.log('PASS: all 10 views render with/without Chart.js and empty data; account options; filters and draft preservation; model identity; pending-score exclusion.');
if(process.argv.includes('--live'))(async()=>{
 const base='http://127.0.0.1:8000';
 async function api(path){const response=await fetch(base+path);const result=await response.json();assert(response.ok&&result.ok,'Live read endpoint '+path);return result;}
 const data=await api('/api.php?action=dashboard');assert.match(data.revision,/^[a-f0-9]{64}$/);
 for(const view of ['dashboard',...views]){const h=harness(view==='dashboard'?'dashboard':'analytics',view);h.receive(data);assert(h.target.children.length,'Live '+view+' render');}
 const scoped=harness('dashboard','dashboard').window.JournalAnalytics.scope(data);
 assert.equal(scoped.stats.audited_count,data.stats.audited_count);assert.equal(scoped.stats.pending_count,data.stats.pending_count);
 assert(Math.abs(scoped.stats.average_score-data.stats.average_score)<=.051);
 assert.deepEqual(JSON.parse(JSON.stringify(scoped.charts.score_bands)),data.charts.score_bands);
 assert.deepEqual(JSON.parse(JSON.stringify(scoped.charts.discipline)),data.charts.discipline);
 const date=data.session_today.date,day=await api('/api.php?action=session_plan&date='+date);
 const today=data.trades.filter(t=>t.trade_time.startsWith(date));const cents=list=>list.reduce((sum,t)=>sum+Math.round(t.r_multiple*100),0);
 assert.equal(day.trades.length,today.length);assert.equal(Math.round(day.risk.total_r*100),cents(today));assert.equal(data.session_today.risk.trade_count,day.risk.trade_count);
 const weekly=await api('/api.php?action=weekly_review&date='+date);const inWeek=data.trades.filter(t=>t.trade_time.slice(0,10)>=weekly.week.start&&t.trade_time.slice(0,10)<weekly.week.end_exclusive);
 assert.equal(weekly.stats.trade_count,inWeek.length);assert.equal(Math.round(weekly.stats.total_r*100),cents(inWeek));assert.equal(weekly.stats.pending_count,inWeek.filter(t=>t.audit_status==='pending').length);
 const scored=inWeek.filter(t=>t.audit_status!=='pending'&&t.execution_score!==null);assert.equal(weekly.stats.audited_count,scored.length);if(scored.length)assert(Math.abs(weekly.stats.average_score-scored.reduce((s,t)=>s+t.execution_score,0)/scored.length)<=.051);
 const mode=await api('/api.php?action=mt5_background_status');assert.equal(typeof mode.enabled,'boolean');
 const reread=await api('/api.php?action=dashboard');assert.equal(reread.revision,data.revision,'Read verification must not mutate trades');
 console.log('PASS: live dashboard/client charts/daily risk/weekly review share the same records and R totals. '+JSON.stringify({total:data.trades.length,audited:data.stats.audited_count,pending:data.stats.pending_count,today:today.length,selected_week:inWeek.length,background_sync:mode.enabled}));
})().catch(error=>{console.error(error);process.exitCode=1;});
