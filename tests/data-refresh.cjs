'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync('assets/app.js','utf8'),start=source.indexOf('  async function performDashboardLoad('),end=source.indexOf('  function renderDashboard()',start);
const events=[],elements=new Map(),state={data:null},next=[];let renders=0;
const get=id=>{if(!elements.has(id))elements.set(id,{disabled:false,hidden:true,textContent:''});return elements.get(id);};
class Event{constructor(type,options){this.type=type;this.detail=options.detail;}}
const context={state,$:get,request:async()=>{const item=next.shift();if(item instanceof Error)throw item;return item;},window:{dispatchEvent:e=>events.push(e)},document:{querySelector:()=>({content:'Asia/Kuala_Lumpur'})},CustomEvent:Event,Intl,Date,setText:(id,s)=>get(id).textContent=s,renderDashboard:()=>{renders++;},renderEmptyTable(){}};
vm.createContext(context);vm.runInContext(source.slice(start,end),context);
const data=(revision,rows)=>({ok:true,revision,trades:rows,stats:{},charts:{}});
(async()=>{
 next.push(data('first',[{id:1}]));await context.performDashboardLoad();assert.equal(renders,1);assert.deepEqual(events.map(e=>e.type),['journal-analysis-data']);
 next.push(data('first',[{id:1}]));await context.performDashboardLoad();assert.equal(renders,1,'Unchanged server data must not reset forms or charts');
 next.push(data('second',[{id:1},{id:2,audit_status:'pending'}]));await context.performDashboardLoad();assert.equal(renders,2);assert.equal(events.at(-1).type,'journal-trades-refreshed');assert.equal(state.data.trades.length,2);
 next.push(data('third',[{id:1}]));await context.performDashboardLoad();assert.equal(state.data.trades.length,1,'Deleted records are replaced rather than merged into the cache');
 const held=state.data,heldRenders=renders;context.window.JournalChartZoom={isOpen:()=>true};next.push(data('deferred',[{id:1},{id:3}]));await context.performDashboardLoad();assert.equal(state.data,held,'In-flight refresh must not replace the enlarged chart');assert.equal(renders,heldRenders);context.window.JournalChartZoom.isOpen=()=>false;next.push(data('deferred',[{id:1},{id:3}]));await context.performDashboardLoad();assert.equal(state.data.trades.length,2,'Latest data is applied once the enlarged view closes');
 const lastGood=state.data;next.push(new Error('Offline'));await assert.rejects(context.performDashboardLoad({showError:false}));assert.equal(state.data,lastGood,'Temporary failure preserves the last valid dataset');assert.equal(state.loading,false);
 assert(source.includes("['dashboard','analytics','gallery','weekly_review','session_plan']"),'All data pages share periodic/focus refresh');
 console.log('PASS: initial/unchanged/updated/deleted/failed dataset refresh; cross-page invalidation; no stale-row merging.');
})().catch(e=>{console.error(e);process.exitCode=1;});
