'use strict';
// Read-only deployment checks: no journal writes, broker connections or AI calls.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
function fetch(url, options={}) {
  return new Promise((resolve,reject)=>{
    // Consume each response fully, including assets and retired endpoints.
    const request=http.request(url,{method:options.method||'GET',agent:false},response=>{
      const chunks=[];
      response.on('data',chunk=>chunks.push(chunk));
      response.on('end',()=>{
        const body=Buffer.concat(chunks).toString('utf8');
        resolve({status:response.statusCode,text:async()=>body,json:async()=>JSON.parse(body)});
      });
      response.on('error',reject);
    });
    request.on('error',reject);
    request.setTimeout(10000,()=>request.destroy(new Error('Local journal response timed out')));
    request.end();
  });
}
const root = path.join(__dirname, '..');
const layout = fs.readFileSync(path.join(root, 'lib/layout-capitalio.php'), 'utf8');
for (const removed of ['broker_sync','openStatementImport','statement-dialog','statement-import','mt5-sync']) {
  assert(!layout.includes(removed), 'Removed shared import surface: '+removed);
}
assert(layout.includes('id="openImport"'), 'Manual trade button remains available');
assert(layout.includes('/views/model-examples.php'), 'Setup photo viewer remains available');
assert(!fs.existsSync(path.join(root,'bridge/sync_worker.php')), 'No background sync worker remains');
assert(!fs.existsSync(path.join(root,'bridge/manage-background.ps1')), 'No task installer remains');
console.log('PASS: removed broker UI and sync executables; preserved manual entry and Setup photos.');

if (process.argv.includes('--live')) (async()=>{
  const base='http://127.0.0.1:8000';
  const data=await fetch(base+'/api.php?action=dashboard').then(r=>r.json());
  assert(data.ok && Array.isArray(data.trades), 'Journal data stays readable');
  for (const page of ['dashboard','gallery','analytics','models','session_plan','weekly_review','preferences']) {
    const response=await fetch(base+'/'+page+'.php');
    assert.equal(response.status,200, page+' is accessible');
    const html=await response.text();
    assert(html.includes('id="openImport"'),page+' keeps manual entry');
    assert(html.includes('id="importDialog"'),page+' keeps the trade dialog');
    assert(!/broker_sync\.php|openStatementImport|statementImportDialog|statement-import\.(?:js|css)|mt5-sync\.(?:js|css)/.test(html),page+' has no import controls');
    // Validate every local script and stylesheet, including the model photo feature.
    for (const [,asset] of html.matchAll(/(?:src|href)="(assets\/[^"?#]+\.(?:js|css)(?:\?[^"#]*)?)"/g)) {
      assert.equal((await fetch(base+'/'+asset)).status,200,'Live asset '+asset);
    }
  }
  for (const route of ['/broker_sync.php','/api/parse_statement.php','/api/import_trades.php','/assets/statement-import.js','/assets/mt5-sync.js']) {
    assert.equal((await fetch(base+route)).status,404,'Removed route '+route);
  }
  for (const action of ['mt5_background_status','mt5_background_enable','mt5_background_disable','mt5_terminals','mt5_check','mt5_preview','mt5_import']) {
    for (const method of ['GET','POST']) {
      const response=await fetch(base+'/api.php?action='+action,{method});
      assert.equal(response.status,404,'Removed API '+method+' '+action);
      assert.equal((await response.json()).ok,false);
    }
  }
  assert.equal((await fetch(base+'/tv_import_and_analyze.php')).status,405,'Manual save route remains POST-only');
  const reread=await fetch(base+'/api.php?action=dashboard').then(r=>r.json());
  assert.equal(reread.revision,data.revision,'Read-only verification preserves journal data');
  console.log('PASS: seven pages and all local assets load; retired endpoints reject requests; '+data.trades.length+' journal records remain readable.');
})().catch(error=>{console.error(error);process.exitCode=1;});
