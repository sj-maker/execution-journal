'use strict';
const assert=require('node:assert/strict'),P=require('../assets/chart-presentation.js');
const rows=[
 {id:3,trade_time:'2026-11-18 12:00:00',direction:'SELL',r_multiple:.3,execution_score:99,audit_status:'pending',model:2},
 {id:2,trade_time:'2026-11-16 11:00:00',direction:'BUY',r_multiple:-.2,execution_score:0,audit_status:'audited',model:1},
 {id:1,trade_time:'2026-11-16 10:00:00',direction:'SELL',r_multiple:-.1,execution_score:100,audit_status:'audited',model:1}
];
assert.deepEqual(P.equity(rows).values,[0,-.1,-.3,0]);assert.deepEqual(P.equity(rows,'day').values,[0,-.3,0]);assert.deepEqual(P.equity(rows,'day').counts,[0,2,1]);assert.deepEqual(P.equity(rows,'day').drawdown,[0,-.3,0]);
assert.equal(P.stats(rows).score,50);assert.equal(P.stats(rows).count,3);assert.equal(P.stats(rows).scored,2);
const trend=P.rolling([-1,0,2,-1,1].map((r,i)=>({id:i,trade_time:`2026-11-${String(14+i).padStart(2,'0')} 10:00:00`,r_multiple:r})),3);
assert.deepEqual(trend.average,[null,null,.33,.33,.67]);assert.deepEqual(trend.winRate,[null,null,33.33,33.33,66.67]);assert.equal(trend.windows,3);assert.equal(P.rolling(rows,10).windows,0);
const heat=P.timeCells([...rows,{id:4,trade_time:'2026-11-18 13:00:00',r_multiple:0,execution_score:null,audit_status:'pending'}]);assert.equal(heat[2][13].count,1);assert.equal(heat[2][13].total_r,0);assert.equal(heat[2][14].count,0);assert.equal(heat[0][11].score,0);
const matrix=P.matrix(rows,r=>r.model);assert.equal(matrix.rows.length,2);assert.equal(matrix.rows[1].cells.SELL.score,100);assert.equal(matrix.rows[0].cells.SELL.score,null);
assert.equal(P.format(null),'—');assert.equal(P.format(0),'0R');assert.equal(P.format(-.001),'0R');assert.equal(P.round(-1.005),-1.01);assert(!P.format(1).includes('$'));
const countOptions=P.options('trades');assert.equal(countOptions.scales.y.title.text,'交易笔数');assert.equal(countOptions.plugins.tooltip.callbacks.label({dataset:{label:'Count'},parsed:{y:5}}),'Count: 5');
const horizontal=P.options('R',{horizontal:true});assert.equal(horizontal.indexAxis,'y');assert.equal(horizontal.plugins.tooltip.callbacks.label({dataset:{label:'R'},parsed:{x:-1}}),'R: -1R');
console.log('PASS: exact-cent equity/day aggregation, complete rolling windows, zero-vs-missing heat cells, pending-score exclusions, matrix identity and chart units.');
