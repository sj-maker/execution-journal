'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
class E{constructor(id){this.id=id;this.value='';this.disabled=false;this.hidden=false;this.textContent='';this.children=[];this.listeners={};this.classList={toggle(){}};}addEventListener(t,fn){(this.listeners[t]??=[]).push(fn);}async fire(t){if(this.disabled)return;for(const fn of this.listeners[t]??[])await fn({target:this,preventDefault(){}});}replaceChildren(...n){this.children=n;}append(n){this.children.push(n);}setAttribute(){}}
const markup=fs.readFileSync('broker_sync.php','utf8'),elements=new Map([...markup.matchAll(/id="([^"]+)"/g)].map(m=>[m[1],new E(m[1])]));
const $=id=>elements.get(id);$('mt5Risk').value='100';$('mt5Since').value='2026-01-01';
const requests=[],events=[],timers=[];let enabled=false,failNext=null;
const profile={terminal_id:'metatrader',expected_login:'123456',expected_server:'Broker-Test',risk_per_1r:100,since:'2026-01-01'};
const state=()=>({ok:true,enabled,profile:enabled?profile:null,status:enabled?{ok:true,last_checked_at:new Date().toISOString(),last_success_at:new Date().toISOString(),total_imported:1,imported_count:1}: {}});
const window={JournalI18n:{t:s=>s,getLanguage:()=> 'zh-CN'},JournalPreferences:{read:()=>({default_1r_risk:100,language:'zh-CN'}),write(v){this.saved=v;}},addEventListener(){},dispatchEvent(e){events.push(e);}};
const fetch=async(url,options)=>{const action=new URL(url,'http://local/').searchParams.get('action'),body=options.body?JSON.parse(options.body):null;requests.push({action,body,options});if(failNext===action){failNext=null;return {ok:false,json:async()=>({ok:false,message:'Connection failed'})};}let result;
 if(action==='mt5_terminals')result={ok:true,available:true,terminals:[{id:'metatrader',label:'My MT5',available:true}]};
 else if(action==='mt5_background_status')result=state();
 else if(action==='mt5_check')result={ok:true,account:{login:'123456',server:'Broker-Test',currency:'USD'}};
 else if(action==='mt5_preview')result={ok:true,sync_token:'a'.repeat(64),warnings:[],rows:[{external_ticket_id:'501',symbol:'NAS100',direction:'SELL',open_time:'2026-01-01 10:00:00',close_time:'2026-01-01 11:00:00',r_multiple:'1.50',is_duplicate:false}]};
 else if(action==='mt5_import')result={ok:true,imported_count:1,duplicate_count:0};
 else if(action==='mt5_background_enable'){enabled=true;result={...state(),message:'Enabled'};}
 else if(action==='mt5_background_disable'){assert.deepEqual(body,{stop:true});enabled=false;result={...state(),message:'Stopped'};}
 else throw new Error('Unexpected action '+action);
 return {ok:true,json:async()=>result};};
class CustomEvent{constructor(type,options){this.type=type;this.detail=options.detail;}}
vm.runInNewContext(fs.readFileSync('assets/mt5-sync.js','utf8'),{window,document:{getElementById:$,hidden:false,querySelector:s=>({content:s.includes('csrf')?'test-token':'Asia/Kuala_Lumpur'}),createElement:tag=>new E(tag)},fetch,CustomEvent,AbortController,setTimeout,clearTimeout,setInterval:fn=>{timers.push(fn);},Date,Intl,console});
const settle=async()=>{for(let i=0;i<4;i++)await new Promise(setImmediate);};
(async()=>{
 await settle();assert.deepEqual(requests.map(r=>r.action),['mt5_terminals','mt5_background_status']);assert($('mt5EnableBackground').disabled,'No automatic account read or sync on page load');
 await $('mt5Check').fire('click');assert.equal($('mt5Login').value,'123456');assert.equal($('mt5EnableBackground').disabled,false);
 await $('mt5Preview').fire('click');assert.equal($('mt5Import').disabled,false);assert.equal($('mt5PreviewRows').children[0].children[5].textContent,'+1.50R');
 $('mt5Risk').value='200';await $('mt5Risk').fire('input');assert($('mt5Import').disabled,'Changing risk invalidates prior confirmation');assert.equal(window.JournalPreferences.saved.default_1r_risk,200);
 await $('mt5Preview').fire('click');await $('mt5Import').fire('click');const imported=requests.find(r=>r.action==='mt5_import');assert.deepEqual(Object.keys(imported.body),['sync_token']);assert.equal(imported.options.headers['X-CSRF-Token'],'test-token');assert($('mt5Import').disabled,'Consumed preview cannot be imported twice');assert(events.some(e=>e.type==='trades-imported'));
 await $('mt5EnableBackground').fire('click');assert(enabled);assert.equal($('mt5DisableBackground').disabled,false);await $('mt5DisableBackground').fire('click');assert(!enabled);assert($('mt5DisableBackground').disabled);
 failNext='mt5_check';await $('mt5Check').fire('click');assert($('mt5EnableBackground').disabled);assert.equal($('mt5Error').hidden,false);assert.equal($('mt5Login').value,'','Failed reconnect clears prior identity');
 console.log('PASS: no unsolicited MT5 read; explicit account/preview/import; R-only rows; CSRF token; risk invalidation; background enable/stop; failed reconnect isolation.');
})().catch(e=>{console.error(e);process.exitCode=1;});
