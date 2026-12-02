const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const assert = require('node:assert/strict');
let raw = null;
const context = {window:{localStorage:{getItem:()=>raw,setItem:(_key,value)=>{raw=value;}}}};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(__dirname,'../assets/workspace-settings.js'),'utf8'), context);
const prefs=context.window.JournalPreferences;
assert.equal(prefs.read().defaultBlind,true);
raw='{broken';assert.equal(prefs.read().defaultPeriod,'all');
raw=JSON.stringify({defaultBlind:false,defaultPeriod:'month',density:'compact'});
assert.equal(prefs.read().defaultBlind,true, 'Legacy reveal setting cannot restore currency display');
assert.equal(prefs.read().defaultPeriod,'month');
assert.equal(prefs.normalize({defaultBlind:false}).defaultBlind,true);
prefs.write({defaultBlind:false,defaultPeriod:'week',density:'compact',key:'do-not-save'});
assert.equal(prefs.read().defaultBlind,true);
assert.equal(JSON.parse(raw).defaultBlind,true);
assert.equal(prefs.read().defaultPeriod,'week');
assert.equal(prefs.read().density,'compact');
assert.equal(raw.includes('do-not-save'),false);
prefs.write({defaultBlind:'false',defaultPeriod:'javascript:bad',density:'unknown'});
assert.equal(prefs.read().defaultBlind,true);
assert.equal(prefs.read().defaultPeriod,'all');
assert.equal(prefs.read().density,'comfortable');
const monetaryExamples = [
  '$250', 'US$-1,234.56 USD', 'US $ 250', 'USD250', 'USD -250.50', '250 USD',
  'EUR 123,45', '€1.234,56', '1 234,56 €', 'GBP25', '£25.50', '250 GBP',
  'JPY1,000', 'CNY 250', 'RMB250', '¥250', '￥250', '250 CNY', '人民币500元', '500日元',
  'RM1,500.25', 'MYR 250', '250 MYR', 'SGD 250', 'HK$250', 'AUD250', 'CAD250',
  '$.50', '-.50 USD', '$2.5k', '250美元', 'USD 1\u202f234.50', 'USD (1,000.25)', '(250.00) EUR',
];
monetaryExamples.forEach(value=>assert.equal(prefs.maskDollarAmounts(value),'***',value));
const nonMonetary='-1R / +2.5R / 0R BE / 100% / S1 / Model 3 / NAS100 / EURUSD 1.02345';
assert.equal(prefs.maskDollarAmounts(nonMonetary),nonMonetary);
assert.equal(prefs.maskDollarAmounts('(US$250)'), '(***)');
assert.equal(prefs.maskDollarAmounts('Profit $250; next target +2.5R.'),'Profit ***; next target +2.5R.');
assert.equal(prefs.maskDollarAmounts(null),'');
const fixture=[{symbol:'NAS100',direction:'BUY',trade_time:'2026-11-14 10:00:00',r_multiple:-1,net_pnl:-9876543.21,execution_score:100,emotion_tag:'CALM',ai_status:'LOCAL',notes:'=SUM(1,2)\nLoss $250, target 1,500 USD; -1R / +2.5R; MYR 500'}];
const hidden=prefs.buildCsv(fixture,true);
assert.equal(hidden.includes('$250'),false);
assert.equal(hidden.includes('1,500 USD'),false);
assert.equal(hidden.includes('MYR 500'),false);
assert.equal(hidden.includes('净盈亏'),false);
assert.equal(hidden.includes('9876543.21'),false);
assert.equal(hidden.includes("'=SUM"),true);
assert.equal(hidden.includes('"-1"'),true);
assert.equal(hidden.includes('-1R / +2.5R'),true);
assert.equal(hidden.startsWith('\uFEFF'),true);
assert.equal(prefs.buildCsv(fixture,false),hidden,'Removed masked flag cannot restore private currency exports');
assert.equal(fixture[0].notes.includes('$250'),true);
assert.equal(fixture[0].net_pnl,-9876543.21);
const preferencesMarkup=fs.readFileSync(path.join(__dirname,'../preferences.php'),'utf8');
assert.equal(preferencesMarkup.includes('id="prefBlind"'),false);
assert.equal(preferencesMarkup.includes('id="prefRonly"'),true);
console.log('PASS: permanent R-only preferences, currency redaction, CSV privacy, formula escaping and original data preservation.');

assert.equal('default_1r_risk' in prefs.normalize({default_1r_risk:100}),false,'Removed broker risk setting is discarded');
prefs.write({...prefs.read(),default_1r_risk:250,language:'en'});
assert.equal('default_1r_risk' in prefs.read(),false);
assert.equal(prefs.read().language,'en');
assert.equal(prefs.normalize({language:'invented'}).language,'zh-CN');
const pendingCsv=prefs.buildCsv([{symbol:'NAS100',direction:'BUY',trade_time:'2026-01-01 12:00:00',r_multiple:1.85,execution_score:null,audit_status:'pending',external_ticket_id:'X123',import_source:'mt5'}]);
assert.equal(pendingCsv.includes('待复盘'),true);
assert.equal(pendingCsv.includes('X123'),true);
console.log('PASS: retired import risk preference discarded; language and historical audit CSV metadata preserved.');

const mentalTrade={...fixture[0],post_trade_emotion:'FRUSTRATED',post_trade_notes:'=Keep rules; gave back $300 but protected 0R.'};
const mentalCsv=prefs.buildCsv([mentalTrade]);
assert.equal(mentalCsv.includes('交易后心理状态'),true);
assert.equal(mentalCsv.includes('FRUSTRATED'),true);
assert.equal(mentalCsv.includes('$300'),false);
assert.equal(mentalCsv.includes("'=Keep rules"),true);
assert.equal(mentalCsv.includes('protected 0R'),true);
assert.equal(mentalTrade.post_trade_notes.includes('$300'),true);
console.log('PASS: post-trade mental CSV fields preserve R, redact currency and escape spreadsheet formulas.');
