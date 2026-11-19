const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const period = {value:'all'};
const context = {window:{},Intl,Date,document:{getElementById:id=>id==='analyticsPeriod'?period:null,querySelector:()=>({content:'Asia/Kuala_Lumpur'})}};
vm.createContext(context);
vm.runInContext(fs.readFileSync(require('node:path').join(__dirname,'../assets/analytics.js'),'utf8'),context);
const fixture = {trades:[
 {id:3,trade_time:'2026-01-01 10:23:00',r_multiple:-1,execution_score:50,time_since_last_loss_mins:8,emotion_tag:'REVENGE',self_emotion_tag:'CALM',ifvg_limit_entry:1,mss_be_followed:1},
 {id:2,trade_time:'2026-01-01 10:15:00',r_multiple:-1,execution_score:100,time_since_last_loss_mins:null,emotion_tag:'CALM',self_emotion_tag:'CALM',ifvg_limit_entry:1,mss_be_followed:1},
 {id:1,trade_time:'2026-01-01 09:45:00',r_multiple:2.5,execution_score:100,time_since_last_loss_mins:null,emotion_tag:'CALM',self_emotion_tag:'CALM',ifvg_limit_entry:1,mss_be_followed:1}
]};
const data=context.window.JournalAnalytics.scope(fixture);
assert.equal(data.stats.sop.total,2);
assert.equal(data.stats.sop.win_rate,50);
assert.equal(data.charts.discipline.values.join(','),'10,20,-30');
assert.equal(data.charts.score_bands.values[0],null);
assert.equal(data.charts.score_bands.values[3],.75);
assert.equal(data.charts.score_bands.counts[3],2);
assert.equal(fixture.trades.length,3);
const empty=context.window.JournalAnalytics.scope({trades:[]});
assert.equal(empty.stats.average_score,null);
assert.equal(empty.stats.sop.win_rate,null);
console.log('PASS: analytics grouping, perfect-loss reward, revenge drop, null empty bands and immutable source.');

const custom = context.window.JournalAnalytics.scope({trades:[{id:4,trade_time:'2026-01-01 11:00:00',r_multiple:-1,execution_score:100,time_since_last_loss_mins:null,emotion_tag:'CALM',self_emotion_tag:'CALM',effective_flags:{custom_entry:1},behavior:{revenge:false,fomo:false,early:false}}]});
assert.equal(custom.charts.discipline.values.join(','),'10');
assert.equal(custom.stats.sop.total,1);
console.log('PASS: custom model behavior does not require legacy trading criteria.');

const pendingData=context.window.JournalAnalytics.scope({trades:[{id:10,trade_time:'2026-01-01 12:00:00',r_multiple:1.85,execution_score:null,audit_status:'pending',time_since_last_loss_mins:null,emotion_tag:'CALM',behavior:{revenge:false,fomo:false,early:false}},...fixture.trades]});
assert.equal(pendingData.trades.length,4);
assert.equal(pendingData.stats.pending_count,1);
assert.equal(pendingData.stats.average_score,250/3);
assert.equal(pendingData.charts.discipline.values.join(','),'10,20,-30');
assert.equal(pendingData.charts.score_bands.counts.join(','),'0,1,0,2');
console.log('PASS: pending orders retain R data without inventing execution scores or discipline changes.');
