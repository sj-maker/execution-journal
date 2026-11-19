'use strict';
window.JournalVisuals=(()=>{
 const P=window.JournalCharts,t=s=>window.JournalI18n?.t(s)??s;
 const mask=s=>window.JournalPreferences?.maskDollarAmounts(String(s))??String(s);
 const el=(tag,cls,text)=>{const n=document.createElement(tag);n.className=cls||'';if(text!==undefined)n.textContent=mask(text);return n;};
 function card(title,subtitle,count){const panel=el('article','analysis-panel chart-presentation'),head=el('div','analysis-panel-head');head.append(el('h2','',t(title)),el('p','',t(subtitle)),el('span','chart-sample-badge',`${t('样本')} · ${count}`));panel.append(head);return panel;}
 function note(text){return el('p','chart-method-note',t(text));}
 function empty(panel,text){panel.append(el('div','chart-empty',t(text)));}
 function register(chart){window.JournalAnalytics.registerChart(chart);return chart;}
 function links(target,rows){target.replaceChildren();for(const trade of rows.slice(0,50)){const link=el('a','',`${trade.symbol} · ${trade.trade_time} · ${P.format(trade.r_multiple)}`);link.href=`gallery.php?trade=${encodeURIComponent(trade.id)}`;target.append(link);}if(rows.length>50)target.append(el('span','',t('仅列出前 50 笔来源交易。')));}

 function scatter(rows,mode='score'){
  const valid=rows.filter(r=>mode==='score'?r.audit_status!=='pending'&&P.finite(r.execution_score):P.finite(r.mfe_r)&&Number(r.mfe_r)>=Math.max(0,Number(r.r_multiple)));
  const panel=card(mode==='score'?'执行分与结果分布':'MFE 与离场结果',mode==='score'?'每个点是一笔已复盘交易；点击查看原始记录。':'仅展示已补录且口径一致的 MFE；点击查看来源交易。',`${valid.length} / ${rows.length}`);
  if(!valid.length){empty(panel,mode==='score'?'尚无已复盘且有评分的交易。':'尚未记录有效 MFE，请在交易详情补录后查看。');return panel;}
  if(!window.Chart){const list=el('div','heat-selection');links(list,valid);panel.append(list);return panel;}
  const wrap=el('div','analysis-chart'),canvas=el('canvas');canvas.setAttribute('role','img');canvas.setAttribute('aria-label',t(mode==='score'?'执行分与结果分布':'MFE 与离场结果'));wrap.append(canvas);panel.append(wrap);
  const bands=[['盈利',1,P.colors.positive],['亏损',-1,P.colors.negative],['保本',0,P.colors.neutral]],datasets=[];
  for(const[label,sign,color]of bands){const list=valid.filter(r=>Math.sign(Number(r.r_multiple))===sign);if(!list.length)continue;datasets.push({label:t(label),data:list.map(r=>({x:Number(mode==='score'?r.execution_score:r.mfe_r),y:Number(r.r_multiple),id:r.id,symbol:r.symbol,direction:r.direction,time:r.trade_time})),backgroundColor:color+'b0',borderColor:color,borderWidth:1,pointRadius:5,pointHoverRadius:7,pointHitRadius:10,pointStyle:list.map(r=>r.direction==='SELL'?'triangle':'circle')});}
  const options=P.options('R');options.interaction={intersect:true,mode:'nearest'};options.scales.x={type:'linear',min:0,...(mode==='score'?{max:100}:{}),border:{display:false},grid:{color:'#ffffff09'},title:{display:true,text:t(mode==='score'?'执行分（%）':'最大有利波动（R）'),color:'#98a1b2',font:{size:10}},ticks:{color:'#9aa4b6',callback:v=>P.format(v,mode==='score'?'percent':'R')}};
  options.scales.y.title.text=t('最终结果（R）');options.plugins.legend.display=true;
  options.plugins.tooltip.callbacks={title:items=>`${items[0]?.raw.symbol??''} · ${items[0]?.raw.direction??''}`,label:ctx=>`${t('最终 R')}: ${P.format(ctx.raw.y)}`,afterLabel:ctx=>`${t(mode==='score'?'执行分':'MFE')}: ${P.format(ctx.raw.x,mode==='score'?'percent':'R')}\n${ctx.raw.time}`};
  options.onClick=(_event,active)=>{const hit=active[0];if(hit){const point=datasets[hit.datasetIndex].data[hit.index];location.href=`gallery.php?trade=${encodeURIComponent(point.id)}`;}};
  register(new Chart(canvas,{type:'scatter',data:{datasets},options,plugins:[P.cursorPlugin]}));panel.append(note('圆点为 BUY，三角为 SELL。同坐标交易可能重叠，可从来源列表查看。'));const sources=el('details','chart-sources'),summary=el('summary','',t('查看来源交易')),list=el('div','heat-selection');links(list,valid);sources.append(summary,list);panel.append(sources,note('图表仅描述记录之间的关系，不推断因果。'));return panel;
 }

 function timeHeatmap(rows){
  const panel=card('交易时段热力图','按开仓日期与小时分组，观察同一时间段的累计 R。',rows.length),wrap=el('div','time-heatmap-scroll'),grid=el('div','time-heatmap'),cells=P.timeCells(rows),weekdays=['周一','周二','周三','周四','周五','周六','周日'];
  const max=Math.max(1,...cells.flat().map(c=>Math.abs(c.total_r)));grid.append(el('span','heat-axis',''));
  for(let h=0;h<24;h++)grid.append(el('span','heat-axis',String(h).padStart(2,'0')));
  const selected=el('div','heat-selection',t('点击有记录的格子，查看对应交易。'));
  cells.forEach((day,d)=>{grid.append(el('span','heat-axis',t(weekdays[d])));day.forEach((cell,h)=>{const button=el('button','heat-cell',cell.count?(cell.total_r===0?'BE':P.format(cell.total_r)):'—');button.type='button';button.disabled=!cell.count;button.dataset.sign=cell.total_r>0?'positive':cell.total_r<0?'negative':'flat';button.style.setProperty('--heat-alpha',String(.15+.65*Math.abs(cell.total_r)/max));const label=`${t(weekdays[d])} ${String(h).padStart(2,'0')}:00 · ${t('样本')} ${cell.count} · ${cell.count?P.format(cell.total_r):t('无记录')}`;button.setAttribute('aria-label',label);button.title=label;button.addEventListener('click',()=>links(selected,cell.trades));grid.append(button);});});
  wrap.append(grid);panel.append(wrap,el('div','heat-legend',t('红：负 R · 蓝：保本 · 绿：正 R · 灰：无记录')),selected,note('日期与小时使用应用时区。颜色强度只比较当前筛选范围，不代表稳定优势。'));return panel;
 }

 function matrix(rows,kind='model'){
  const A=window.JournalAnalysis,key=r=>kind==='symbol'?r.symbol:A.modelKey(r),data=P.matrix(rows,key),names=new Map();
  for(const row of rows)names.set(key(row),kind==='symbol'?row.symbol:row.model_snapshot?`${row.model_snapshot.name} · v${row.model_snapshot.version}`:t('历史模型'));
  const panel=card(kind==='symbol'?'品种 × 方向热力矩阵':'模型 × 方向热力矩阵','每格同时展示指标与有效样本；点击格子查看来源交易。',rows.length),toolbar=el('div','chart-toolbar'),wrap=el('div','matrix-heatmap-scroll'),selected=el('div','heat-selection',t('点击有记录的格子，查看对应交易。'));let metric='average_r';
  const choices=[['average_r','平均 R'],['score','平均执行分'],['win_rate','胜率']],buttons=[];
  function render(){const table=el('table','matrix-heatmap'),thead=el('thead'),header=el('tr');header.append(el('th','',t(kind==='symbol'?'品种':'模型与版本')),el('th','','BUY'),el('th','','SELL'));thead.append(header);table.append(thead);const body=el('tbody');
   const max=Math.max(1,...data.rows.flatMap(r=>Object.values(r.cells).map(c=>Math.abs(c.average_r??0))));
   for(const group of data.rows){const tr=el('tr'),name=el('th','',names.get(group.key));name.setAttribute('data-i18n-skip','');tr.append(name);for(const column of ['BUY','SELL']){const cell=group.cells[column]??{trades:[],...P.stats([])},value=cell[metric],sample=metric==='score'?cell.scored:cell.count,td=el('td'),button=el('button','heat-cell');button.type='button';button.disabled=!cell.count;button.dataset.sign=metric==='average_r'?(value>0?'positive':value<0?'negative':'flat'):'metric';button.style.setProperty('--heat-alpha',String(.15+.65*(metric==='average_r'?Math.abs(value??0)/max:Number(value??0)/100)));button.append(el('strong','',sample?P.format(value,metric==='average_r'?'R':'percent'):'—'),el('small','',`${t('样本')} ${sample}${metric==='score'?` / ${cell.count}`:''}`));button.title=mask(`${names.get(group.key)} · ${column} · ${t('样本')} ${sample}`);button.addEventListener('click',()=>links(selected,cell.trades));td.append(button);tr.append(td);}body.append(tr);}table.append(body);wrap.replaceChildren(table);for(const item of buttons)item.button.setAttribute('aria-pressed',String(item.metric===metric));}
  for(const[value,label]of choices){const button=el('button','',t(label));button.type='button';button.addEventListener('click',()=>{metric=value;render();});toolbar.append(button);buttons.push({metric:value,button});}
  panel.append(toolbar,wrap,selected,note('执行分仅使用已复盘样本；少于 20 笔只作观察，不判断模型有效性。'));render();return panel;
 }

 function rolling(rows){
  const panel=card('滚动交易表现','只绘制完整窗口，不用不足窗口的数据补齐曲线。',rows.length),toolbar=el('div','chart-toolbar'),content=el('div'),buttons=[];let size=rows.length<10?3:10,instances=[];
  function draw(){for(const chart of instances)window.JournalAnalytics.removeChart(chart);instances=[];content.replaceChildren();const data=P.rolling(rows,size);for(const item of buttons)item.button.setAttribute('aria-pressed',String(item.size===size));if(!data.windows){empty(content,`${t('当前记录不足完整窗口')} · ${rows.length} / ${size}`);return;}
   if(!window.Chart){const list=el('div','analysis-fallback');data.labels.forEach((label,i)=>{if(data.average[i]!==null)list.append(el('p','',`${label} · ${P.format(data.average[i])} · ${P.format(data.winRate[i],'percent')}`));});content.append(list);return;}
   for(const[title,unit,values,color]of [['窗口平均 R','R',data.average,P.colors.positive],['窗口胜率','percent',data.winRate,P.colors.blue]]){
    const pane=el('div','rolling-pane'),wrap=el('div','analysis-chart'),canvas=el('canvas');canvas.setAttribute('role','img');canvas.setAttribute('aria-label',t(title));wrap.append(canvas);pane.append(el('p','rolling-pane-label',t(title)),wrap);content.append(pane);
    const options=P.options(unit);options.scales.y.title.text=unit==='R'?'R':'%';if(unit==='percent'){options.scales.y.min=0;options.scales.y.max=100;}else options.scales.x.ticks.display=false;
    instances.push(register(new Chart(canvas,{type:'line',data:{labels:data.labels,datasets:[{label:t(title),unit,data:values,borderColor:color,backgroundColor:color+'18',fill:unit==='R',tension:0,spanGaps:false,pointRadius:rows.length<=35?3:0,borderWidth:2}]},options,plugins:[P.cursorPlugin]})));
   }
   content.append(note(`${t('完整窗口')} ${data.windows} · ${t('保本计入胜率分母。')}`));
  }
  for(const n of [3,5,10,20]){const button=el('button','',`${n} ${t('笔')}`);button.type='button';button.addEventListener('click',()=>{size=n;draw();});toolbar.append(button);buttons.push({size:n,button});}
  panel.append(toolbar,content,note('上图使用 R 轴，下图使用百分比轴；两图使用相同交易顺序。'));draw();return panel;
 }

 function equityControls(panel,rows){
  const toolbar=el('div','chart-toolbar');let basis='trade';const buttons=[];
  function update(){const ordered=P.chronological(rows),groups=new Map();for(const row of ordered){const key=basis==='day'?row.trade_time.slice(0,10):String(row.id);if(!groups.has(key))groups.set(key,[]);groups.get(key).push(row);}const base=P.equity(rows,basis),sop=[0],other=[0];let s=0,o=0;for(const list of groups.values()){for(const row of list)if(row.audit_status!=='pending'&&P.finite(row.execution_score)){if(row.execution_score>=80)s+=Math.round(row.r_multiple*100);else o+=Math.round(row.r_multiple*100);}sop.push(s/100);other.push(o/100);}const chart=panel.journalChart;if(chart){chart.config.data.labels=base.labels.map(t);chart.config.data.datasets[0].data=base.values;chart.config.data.datasets[1].data=sop;chart.config.data.datasets[2].data=other;chart.config.options.plugins.tooltip.callbacks.afterLabel=ctx=>`${t('该点交易数')}: ${base.counts[ctx.dataIndex]??0}`;chart.update();}else{const fallback=panel.querySelector('.analysis-fallback');if(fallback)fallback.replaceChildren(...base.labels.map((label,i)=>el('p','',`${label} · ${P.format(base.values[i])}`)));}for(const item of buttons)item.button.setAttribute('aria-pressed',String(item.value===basis));}
  for(const[value,label]of [['trade','按交易'],['day','按交易日']]){const button=el('button','',t(label));button.type='button';button.setAttribute('aria-pressed',String(value===basis));button.addEventListener('click',()=>{basis=value;update();});toolbar.append(button);buttons.push({value,button});}panel.append(toolbar);update();
 }
 return {scatter,timeHeatmap,matrix,rolling,equityControls};
})();
