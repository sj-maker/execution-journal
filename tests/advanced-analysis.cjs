const assert=require('node:assert/strict');
const A=require('../assets/analysis-engine.js');
const rows=[
 {id:1,trade_time:'2026-01-01 10:00:00',trade_open_ts:100,trade_close_ts:200,symbol:'NAS100',direction:'BUY',r_multiple:0,execution_score:100,audit_status:'audited',mfe_r:2,mae_r:null,post_trade_emotion:'FRUSTRATED',model_snapshot:{id:2,version:1}},
 {id:2,trade_time:'2026-01-01 10:10:00',trade_open_ts:260,trade_close_ts:300,symbol:'NAS100',direction:'SELL',r_multiple:-1,execution_score:null,audit_status:'pending',mfe_r:null,mae_r:0.4,model_snapshot:{id:2,version:2}},
 {id:3,trade_time:'2026-01-02 10:00:00',trade_open_ts:400,trade_close_ts:null,symbol:'XAUUSD',direction:'BUY',r_multiple:3,execution_score:90,audit_status:'audited',mfe_r:2,post_trade_emotion:'CALM'}
];
assert.deepEqual(A.filter(rows,{symbol:'NAS100',direction:'SELL',audit:'pending'}).map(x=>x.id),[2]);
assert.deepEqual(A.filter(rows,{min_score:'80',model:'2@1'}).map(x=>x.id),[1]);
assert.equal(A.filter(rows,{account:'1'}).length,3);
assert.deepEqual(A.filter(rows,{from:'2026-01-02',to:'2026-01-02'}).map(x=>x.id),[3]);
assert.equal(A.metrics(rows).score,95);assert.equal(A.metrics(rows).pending,1);
const s=A.exits(rows);assert.equal(s.average_mfe,2);assert.equal(s.average_mae,.4);assert.equal(s.capture,null);assert.equal(s.inconsistent,1);
const p=A.transitions(rows,rows);assert.equal(p.pairs.length,1);assert.equal(p.pairs[0].next.id,2);assert.equal(p.pairs[0].minutes,1);assert.equal(p.groups[0].score,null);assert.equal(p.groups[0].violation_rate,null);assert.equal(p.missing_close,1);
assert.equal(A.transitions(rows,[rows[2]]).pairs.length,0);
assert.equal(A.transitions(rows.map(x=>x.id===2?{...x,account_id:2}:x),rows.map(x=>x.id===2?{...x,account_id:2}:x)).pairs.some(p=>p.next.id===2),false);
assert.equal(A.exits([{r_multiple:0,mfe_r:null,mae_r:null,trade_close_ts:null}]).missing,1);
assert.equal(A.groups(rows,x=>A.modelKey(x)).length,3);
console.log('PASS: multidimensional filters, model versions, pending exclusion, missing-data handling, MFE consistency and chronological mental-state pairing.');
