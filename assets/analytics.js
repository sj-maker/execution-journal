'use strict';
window.JournalAnalytics = (() => {
  let charts = [];
  let calendarMonth = null;
  const $ = id => document.getElementById(id);
  const node = (tag, cls, text) => { const el=document.createElement(tag); el.className=cls||''; if(text!==undefined)el.textContent=text; return el; };
  const reviewed = trade => trade.audit_status!=='pending'&&trade.execution_score!==null&&trade.execution_score!==undefined&&Number.isFinite(Number(trade.execution_score));
  const translate = value => window.JournalI18n?.t(value) ?? value;
  const round = v => Number(v.toFixed(2));
  const sum = list => list.reduce((a,b)=>a+b,0);
  const average = list => list.length ? sum(list)/list.length : null;
  const ratio = (n,d) => d ? `${round(n/d*100)}%` : '—';
  const r = value => value===null || !Number.isFinite(value) ? '—' : `${value>0?'+':''}${round(value)}R`;
  const localToday = () => {
    const parts=Object.fromEntries(new Intl.DateTimeFormat('en',{timeZone:document.querySelector('meta[name="app-timezone"]').content,year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(p=>[p.type,p.value]));
    return `${parts.year}-${parts.month}-${parts.day}`;
  };
  function behavior(trade) {
    if (trade.behavior) return trade.behavior;
    const flags=trade.effective_flags||trade;
    return {revenge:trade.emotion_tag==='REVENGE'||(trade.time_since_last_loss_mins!==null && trade.time_since_last_loss_mins<15), fomo:!flags.ifvg_limit_entry || trade.self_emotion_tag==='FOMO_CHASE', early:!flags.mss_be_followed || trade.self_emotion_tag==='EARLY_BE_PANIC'};
  }
  function scope(data) {
    const period=$('analyticsPeriod')?.value||'all';
    const today=localToday(); const monday=new Date(today+'T12:00:00Z'); monday.setUTCDate(monday.getUTCDate()-(monday.getUTCDay()+6)%7);
    let trades=data.trades.filter(t=>period==='all'||(period==='month'&&t.trade_time.startsWith(today.slice(0,7)))||(period==='year'&&t.trade_time.startsWith(today.slice(0,4)))||(period==='week'&&t.trade_time.slice(0,10)>=monday.toISOString().slice(0,10)&&t.trade_time.slice(0,10)<=today));
    if(document.body?.dataset.page==='analytics'&&window.JournalAnalysis)trades=window.JournalAnalysis.filter(trades,window.JournalAnalysis.selectedFilters);
    const groups={sop:{total:0,wins:0,be:0},violation:{total:0,wins:0,be:0}};
    const bands={labels:['0–39 分','40–59 分','60–79 分','80–100 分'],values:[0,0,0,0],counts:[0,0,0,0]};
    const discipline={labels:[],values:[]}; let running=0; const now=Date.now();
    let revenge=0,fomo=0;
    [...trades].reverse().forEach(t=>{
      const b=behavior(t);const score=t.execution_score;
      const gap=now-(Number.isFinite(t.trade_open_ts)?t.trade_open_ts*1000:Date.parse(t.trade_time.replace(' ','T')+localOffset()));
      if(gap>=0&&gap<=30*86400000){revenge+=b.revenge;fomo+=b.fomo;}
      if(!reviewed(t))return;
      const g=groups[score>=80?'sop':'violation'];g.total++;g.wins+=t.r_multiple>0;g.be+=t.r_multiple===0;
      running+=b.revenge||b.fomo?-((b.revenge?50:0)+(b.fomo?40:0)):(score>=80?10:-Math.max(5,Math.round((100-score)/5)));
      discipline.labels.push(t.trade_time+' '+t.symbol);discipline.values.push(running);
      const i=score<40?0:score<60?1:score<80?2:3;bands.values[i]+=t.r_multiple;bands.counts[i]++;
    });
    Object.values(groups).forEach(g=>{g.win_rate=g.total?round(g.wins/g.total*100):null;g.be_rate=g.total?round(g.be/g.total*100):null;});
    bands.values=bands.values.map((v,i)=>bands.counts[i]?round(v/bands.counts[i]):null);
    return {...data,trades,stats:{average_score:average(trades.filter(reviewed).map(t=>t.execution_score)),audited_count:trades.filter(reviewed).length,pending_count:trades.filter(t=>!reviewed(t)).length,revenge_30d:revenge,fomo_30d:fomo,...groups},charts:{discipline,score_bands:bands}};
  }
  function localOffset() {
    // Resolve today's configured zone offset; no implicit browser timezone conversion.
    const value=new Intl.DateTimeFormat('en',{timeZone:document.querySelector('meta[name="app-timezone"]').content,timeZoneName:'longOffset'}).formatToParts(new Date()).find(p=>p.type==='timeZoneName').value;
    return value==='GMT'?'+00:00':value.replace('GMT','');
  }
  function card(label,value,detail,cls='') {
    const el=node('article','metric-card '+cls);el.append(node('span','metric-label',label),node('strong','metric-value',value),node('p','metric-detail',detail));return el;
  }
  function cards(items) { const el=node('div','metric-grid');items.forEach(x=>el.append(card(...x)));return el; }
  function panel(title,subtitle='') { const el=node('article','analysis-panel');const h=node('div','analysis-panel-head');h.append(node('h2','',title),node('p','',subtitle));el.append(h);return el; }
  function table(title,headers,rows) {
    const el=panel(title);const scroll=node('div','analysis-table-scroll');const t=node('table');const head=node('tr');headers.forEach(v=>head.append(node('th','',v)));const thead=node('thead');thead.append(head);t.append(thead);const body=node('tbody');
    rows.forEach(values=>{const row=node('tr');values.forEach(v=>row.append(node('td','',String(v))));body.append(row);});t.append(body);scroll.append(t);el.append(scroll);return el;
  }
  let plotSampleCount=0;
  function plot(title,subtitle,labels,values,type='bar',colors=null,extra=[],meta={}) {
    const P=window.JournalCharts,unit=meta.unit||'R',el=panel(title,subtitle);el.classList.add('chart-presentation');
    const head=el.querySelector('.analysis-panel-head');head.append(node('span','chart-sample-badge',`${translate('样本')} · ${meta.sampleCount??plotSampleCount}`));
    const wrap=node('div','analysis-chart');el.append(wrap);
    const color=meta.color||P?.colors.positive||'#24cda5',negative=P?.colors.negative||'#f3747d',neutral=P?.colors.blue||'#54a3ff';
    const palette=colors||values.map(v=>v===null?'transparent':v<0?negative:v===0?neutral:color);
    const format=v=>P?P.format(v,unit):unit==='R'?r(v):String(v??'—');
    const datasets=[{label:translate(title),unit,data:values,borderColor:type==='line'?color:palette,backgroundColor:type==='line'?color+'20':palette,fill:type==='line',borderWidth:type==='line'?2:0,pointRadius:type==='line'&&values.length<=35?3:0,pointHoverRadius:5,pointHitRadius:10,tension:0,spanGaps:false,borderRadius:4,maxBarThickness:meta.horizontal?20:44,minBarLength:0},...extra.map(item=>({...item,unit:item.unit||unit,label:translate(item.label),tension:0,spanGaps:false}))];
    let chart=null;
    if(meta.sampleCount===0||!values.some(v=>v!==null&&Number.isFinite(Number(v)))){wrap.append(node('div','chart-empty',translate('当前没有可绘制的有效样本。')));}
    else if(!window.Chart) { const fall=node('div','analysis-fallback');fall.append(node('p','','图表库暂不可用，以下统计仍由本地数据计算。'));labels.forEach((label,i)=>fall.append(node('p','',`${label} · ${values[i]===null?'无样本':format(values[i])}`)));wrap.append(fall); }
    else {
      const canvas=node('canvas');canvas.setAttribute('role','img');canvas.setAttribute('aria-label',title);wrap.append(canvas);
      const options=P?P.options(unit,{...meta,axisLabel:unit==='trades'?translate('交易笔数'):meta.axisLabel}):{responsive:true,maintainAspectRatio:false,animation:false};
      if(options.plugins?.tooltip&&meta.counts)options.plugins.tooltip.callbacks.afterLabel=ctx=>`${translate('交易笔数')}: ${meta.counts[ctx.dataIndex]??0}`;
      chart=new Chart(canvas,{type,data:{labels:labels.map(translate),datasets},options,plugins:P?[P.cursorPlugin]:[]});charts.push(chart);
    }
    const legend=node('div','chart-legend-strip');datasets.forEach((ds,index)=>{const item=node(chart?'button':'span','');if(chart){item.type='button';item.setAttribute('aria-pressed','true');item.addEventListener('click',()=>{const show=item.getAttribute('aria-pressed')!=='true';chart.setDatasetVisibility(index,show);chart.update();item.setAttribute('aria-pressed',String(show));});}const dot=node('i');dot.style.backgroundColor=Array.isArray(ds.borderColor)?color:ds.borderColor;item.append(dot,node('span','',ds.label));legend.append(item);});el.append(legend);el.journalChart=chart;return el;
  }
  function calendar(trades) {
    const today=localToday();calendarMonth ||= today.slice(0,7);
    const dates={};trades.forEach(t=>{const key=t.trade_time.slice(0,10);dates[key] ||= {r:0,count:0};dates[key].r+=t.r_multiple;dates[key].count++;});
    const el=panel('交易日历 · P&L calendar','每日累计 R · 点击有记录的日期，打开对应的交易画廊');
    const controls=node('div','calendar-controls');const prev=node('button','','‹');prev.type='button';prev.setAttribute('aria-label','上个月');const next=node('button','','›');next.type='button';next.setAttribute('aria-label','下个月');controls.append(prev,node('strong','',calendarMonth),next);el.append(controls);
    const move=delta=>{const date=new Date(calendarMonth+'-01T12:00:00Z');date.setUTCMonth(date.getUTCMonth()+delta);calendarMonth=date.toISOString().slice(0,7);el.replaceWith(calendar(trades));};prev.addEventListener('click',()=>move(-1));next.addEventListener('click',()=>move(1));
    const grid=node('div','calendar-grid');['一','二','三','四','五','六','日'].forEach(d=>grid.append(node('span','calendar-weekday',d)));
    const first=new Date(calendarMonth+'-01T12:00:00Z');for(let i=0;i<(first.getUTCDay()+6)%7;i++)grid.append(node('span','calendar-blank'));
    const last=new Date(first);last.setUTCMonth(last.getUTCMonth()+1);last.setUTCDate(0);
    for(let day=1;day<=last.getUTCDate();day++){const key=calendarMonth+'-'+String(day).padStart(2,'0');const record=dates[key];const cell=node(record?'a':'div',`calendar-day ${record?(record.r>0?'green':record.r<0?'red':'flat'):''} ${key===today?'today':''}`);cell.append(node('span','',String(day)));if(record){cell.href='gallery.php?date='+key;cell.append(node('strong','',r(record.r)),node('small','',record.count+' 笔'));cell.setAttribute('aria-label',`${key} ${record.count}笔 ${r(record.r)}`);}grid.append(cell);}
    el.append(grid);return el;
  }
  function sparkline(values,color) {
    const clean=values.filter(v=>v!==null && Number.isFinite(v));const wrap=node('div','metric-sparkline');
    if(!clean.length){wrap.append(node('span','','样本不足'));return wrap;}
    const list=clean.length===1?[...clean,...clean]:clean;const min=Math.min(...list),max=Math.max(...list),range=max-min||1;
    const points=list.map((v,i)=>[round(i/(list.length-1)*280),round(52-(v-min)/range*44)]);
    const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');svg.setAttribute('viewBox','0 0 280 60');svg.setAttribute('preserveAspectRatio','none');svg.setAttribute('aria-label','范围内实际记录趋势');svg.setAttribute('role','img');
    const fill=document.createElementNS(svg.namespaceURI,'polygon');fill.setAttribute('points','0,60 '+points.map(p=>p.join(',')).join(' ')+' 280,60');fill.setAttribute('fill',color+'18');
    const line=document.createElementNS(svg.namespaceURI,'polyline');line.setAttribute('points',points.map(p=>p.join(',')).join(' '));line.setAttribute('fill','none');line.setAttribute('stroke',color);line.setAttribute('stroke-width','2');svg.append(fill,line);wrap.append(svg);return wrap;
  }
  function renderDashboardVisuals(scoped,rows) {
    const colors=['#00c896','#0088ff','#8064ff','#ff8500'];
    let sopWins=0,sopCount=0;
    const auditedRows=rows.filter(reviewed);
    const rates=auditedRows.map(t=>{if(t.execution_score>=80){sopCount++;sopWins+=t.r_multiple>0;}return sopCount?sopWins/sopCount*100:null;});
    const sources=[auditedRows,rows,auditedRows,auditedRows];
    const series=[auditedRows.map(t=>t.execution_score),rows.map(t=>behavior(t).revenge?1:0),auditedRows.map(t=>behavior(t).fomo?1:0),rates];
    document.querySelectorAll('.kpi-card').forEach((card,i)=>{
      card.querySelector('.kpi-mini')?.remove();
      const mini=node('div','kpi-mini');mini.append(sparkline(series[i],colors[i]));
      const axis=node('div','mini-axis');const samples=sources[i],middle=Math.floor((samples.length-1)/2);[samples[0],samples[middle],samples.at(-1)].forEach(t=>axis.append(node('span','',t?.trade_time.slice(5,10)||'—')));mini.append(axis);card.append(mini);
    });
    $('executionDonut').hidden=false;
    const bands=scoped.charts.score_bands;
    const values=[bands.counts[3],bands.counts[2],bands.counts[1],bands.counts[0]];
    const labels=['80–100 分','60–79 分','40–59 分','0–39 分'];
    const auditedCount=values.reduce((a,b)=>a+b,0);$('donutTotal').textContent=String(auditedCount);
    $('donutLegend').replaceChildren(...labels.map((label,i)=>{const line=node('div','donut-legend-row');const marker=node('i');marker.style.background=colors[i];const name=node('span','',label);line.append(marker,name,node('strong','',values[i]+' 笔'),node('small','',ratio(values[i],auditedCount)));return line;}));
    if(window.Chart) charts.push(new Chart($('executionDonut'),{type:'doughnut',data:{labels:labels.map(translate),datasets:[{data:values,backgroundColor:colors,borderColor:'#141414',borderWidth:7,borderRadius:7,hoverOffset:3}]},options:{responsive:true,maintainAspectRatio:false,cutout:'74%',animation:false,plugins:{legend:{display:false},tooltip:{callbacks:{label:ctx=>ctx.label+'：'+ctx.raw+' 笔'}}}}}));
  }
  function render(data,masked) {
    window.JournalChartZoom?.beforeRender();
    window.JournalAnalytics.latestData=data;
    const isDashboard=document.body.dataset.page==='dashboard';
    const target=isDashboard?$('dashboardInsights'):$('analyticsContent');if(!target)return;
    charts.forEach(c=>c.destroy());charts=[];target.replaceChildren();
    const scoped=scope(data),rows=[...scoped.trades].reverse(),n=rows.length,values=rows.map(t=>t.r_multiple),wins=rows.filter(t=>t.r_multiple>0),losses=rows.filter(t=>t.r_multiple<0),be=n-wins.length-losses.length,total=sum(values),mean=average(values);
    const days={};rows.forEach(t=>{const key=t.trade_time.slice(0,10);days[key] ||= {r:0,count:0};days[key].r+=t.r_multiple;days[key].count++;});
    const dayKeys=Object.keys(days),pf=losses.length?round(sum(wins.map(t=>t.r_multiple))/-sum(losses.map(t=>t.r_multiple))):null;
    const labels=['起点',...rows.map(t=>t.trade_time.slice(5,16))];const equity=[0],underwater=[0];let peak=0,maxDrawdown=0;rows.forEach(t=>{const current=equity.at(-1)+t.r_multiple;equity.push(round(current));peak=Math.max(peak,current);underwater.push(round(current-peak));maxDrawdown=Math.min(maxDrawdown,current-peak);});
    plotSampleCount=n;
    if($('chartSampleNotice')){$('chartSampleNotice').hidden=!(n>0&&n<20);$('chartSampleNotice').textContent=translate('当前少于 20 笔记录，图表仅描述已有样本，不判断稳定优势。');}
    $('analyticsSample').textContent=`${n} 笔交易 · ${dayKeys.length} 个交易日`;
    const view=document.body.dataset.view;
    const descriptions={dashboard:'一笔按计划完成的止损，也是一笔值得记录的好交易。',overview:'你的交易，全局视角。执行质量与最终结果分开看。',performance:'观察交易结果、胜负分布与期望值，保本单计入样本。',time:'按开仓时间聚合，寻找执行更稳定的时间段。',risk:'理解单笔结果的分散程度与极端值。',drawdown:'累计 R 距离历史高点有多远，又用了多久恢复。',behaviour:'观察亏损后的再入场、自报情绪和模型纪律。',exits:'比较保本、离场原因与已记录的过程数据。',psychology:'观察上一笔感受与下一笔执行的关联。',matrix:'按模型版本、品种与方向交叉比较。'};
    $('analyticsDescription').textContent=descriptions[view];
    if(!isDashboard&&window.JournalAdvanced?.render(target,rows,data.trades,view))return;
    if(!n){target.append(panel('暂无符合范围的交易','调整统计范围，或前往交易画廊录入第一笔交易。'));if($('dashboardRecent'))$('dashboardRecent').replaceChildren(node('p','empty-recent','当前范围暂无交易。'));if(isDashboard){$('donutTotal').textContent='0';$('executionDonut').hidden=true;$('donutLegend').replaceChildren();document.querySelectorAll('.kpi-mini').forEach(el=>el.remove());}return;}
    if(isDashboard) {
      renderDashboardVisuals(scoped,rows);
      const grid=node('div','analysis-two');
      const insights=panel('执行洞察','从本地记录中发现，需要坚持的下一件事。');
      insights.append(cards([['平均 R',r(mean),'每一笔交易的平均最终结果'],['盈利因子',pf===null?'—':String(pf),'盈利 R ÷ 亏损 R 绝对值'],['守规矩交易',String(rows.filter(t=>t.execution_score>=80).length),'执行分 ≥80'],['最大 R 回撤',r(maxDrawdown),'距离累计结果历史高点']]));
      const note=node('div','insight-note');note.append(node('strong','','接受模型的正常成本。'),node('p','','满分执行的 -1R 止损，仍然累积纪律积分。按所选模型的标准等待与执行。'));insights.append(note);
      grid.append(insights,calendar(rows));target.append(grid);
      const recent=rows.slice(-5).reverse().map(t=>{
        const link=node('a','recent-trade');link.href='gallery.php?trade='+t.id;
        const summary=node('div','recent-symbol');summary.append(node('span','recent-symbol-icon',t.symbol.slice(0,2)),node('strong','',t.symbol),node('span','recent-direction',t.direction));
        link.append(summary,node('span','recent-time',t.trade_time),node('strong',t.r_multiple>=0?'result-positive':'result-negative',r(t.r_multiple)),node('span','recent-score',reviewed(t)?t.execution_score+'% 执行':'待复盘'),node('span','recent-arrow','↗'));return link;
      });$('dashboardRecent').replaceChildren(...recent);
      return;
    }
    if(view==='overview') {
      let sopTotal=0,otherTotal=0;
      const sopLine=[0],otherLine=[0];rows.forEach(t=>{if(reviewed(t)){if(t.execution_score>=80)sopTotal+=t.r_multiple;else otherTotal+=t.r_multiple;}sopLine.push(round(sopTotal));otherLine.push(round(otherTotal));});
      const performance=plot('累计交易表现','累计 R 包含待复盘订单；执行分组仅包含已复盘订单',labels,equity,'line',null,[
        {label:'SOP ≥80分（R）',data:sopLine,borderColor:'#0088ff',backgroundColor:'transparent',borderDash:[6,5],borderWidth:2,pointRadius:0,fill:false},
        {label:'违规交易（R）',data:otherLine,borderColor:'#8064ff',backgroundColor:'transparent',borderDash:[3,5],borderWidth:2,pointRadius:0,fill:false}
      ]);
      performance.classList.add('performance-feature');
      window.JournalVisuals?.equityControls(performance,rows);
      const featureHead=performance.querySelector('.analysis-panel-head');
      const tools=node('div','feature-tools');tools.append(node('span','detail-tag',r(total)));
      featureHead.append(tools);target.append(performance);
      const metrics=cards([['交易期望',r(mean),'每笔最终 R 的平均值'],['交易胜率',ratio(wins.length,n),wins.length+' 胜 · '+losses.length+' 负 · '+be+' 保本'],['盈利因子',pf===null?'—':String(pf),'盈利 R 总和 ÷ 亏损 R 绝对总和']]);metrics.classList.add('analytics-feature-metrics');
      let winCount=0,gain=0,loss=0;const winTrend=[],factorTrend=[];rows.forEach((t,i)=>{winCount+=t.r_multiple>0;winTrend.push(winCount/(i+1)*100);if(t.r_multiple>0)gain+=t.r_multiple;if(t.r_multiple<0)loss-=t.r_multiple;factorTrend.push(loss?gain/loss:null);});
      [dayKeys.map(d=>days[d].r),winTrend,factorTrend].forEach((values,i)=>metrics.children[i].append(sparkline(values,['#00c896','#ff453a','#ff8500'][i])));target.append(metrics);
      if(window.JournalVisuals)target.append(window.JournalVisuals.rolling(rows));
      const months={},symbols={};rows.forEach(t=>{const m=t.trade_time.slice(0,7);months[m]=(months[m]||0)+t.r_multiple;symbols[t.symbol]=(symbols[t.symbol]||0)+t.r_multiple;});
      const lower=node('div','analysis-two');lower.append(plot('月度结果','当前范围按开仓月份累计 R',Object.keys(months),Object.values(months).map(round)),plot('品种表现','比较范围内不同交易品种的累计 R',Object.keys(symbols),Object.values(symbols).map(round),'bar',null,[],{horizontal:true,counts:Object.keys(symbols).map(symbol=>rows.filter(tr=>tr.symbol===symbol).length)}));target.append(lower);return;
    }
    if(view==='performance') {
      target.append(cards([['累计 R',r(total),`${n} 笔交易`],['交易胜率',ratio(wins.length,n),`${wins.length} 胜 / ${losses.length} 负 / ${be} 保本`],['盈利因子',pf===null?'—':String(pf),'无亏损样本时不计算'],['交易期望',r(mean),'最终 R 的算术平均']]));
      if(window.JournalVisuals)target.append(window.JournalVisuals.scatter(rows));
      const distribution=[values.filter(v=>v<-1).length,values.filter(v=>v>=-1&&v<0).length,be,values.filter(v=>v>0&&v<=1).length,values.filter(v=>v>1&&v<=2).length,values.filter(v=>v>2).length];
      target.append(plot('单笔结果分布','纵轴为交易笔数；保本单独展示',['< −1R','−1R 至 < 0','BE','> 0 至 1R','> 1 至 2R','> 2R'],distribution,'bar',['#f3747d','#f3747d','#8b95ad','#24cda5','#24cda5','#24cda5'],[],{unit:'trades'}));
      target.append(plot('累计 R 曲线','按开仓顺序累计最终结果；不是盘中权益曲线',labels,equity,'line',null,[{label:'距离高点（R）',data:underwater,borderColor:'#ef5c62',backgroundColor:'#ef5c6210',pointRadius:0,fill:true}]));
      const months={};rows.forEach(t=>{const month=t.trade_time.slice(0,7);months[month]=(months[month]||0)+t.r_multiple;});target.append(table('每月结果',['月份','累计 R','交易笔数'],Object.entries(months).map(([m,v])=>[m,r(v),rows.filter(t=>t.trade_time.startsWith(m)).length])));
    }
    if(view==='time') {
      if(window.JournalVisuals)target.append(window.JournalVisuals.timeHeatmap(rows));
      const hours=Array(24).fill(0),counts=Array(24).fill(0),weekdays=Array(7).fill(0),wc=Array(7).fill(0);rows.forEach(t=>{const h=Number(t.trade_time.slice(11,13));hours[h]+=t.r_multiple;counts[h]++;const w=(new Date(t.trade_time.slice(0,10)+'T12:00:00Z').getUTCDay()+6)%7;weekdays[w]+=t.r_multiple;wc[w]++;});
      const active=hours.map((v,i)=>({v,i})).filter(x=>counts[x.i]);const best=[...active].sort((a,b)=>b.v-a.v)[0],worst=[...active].sort((a,b)=>a.v-b.v)[0];
      target.append(cards([['最佳开仓小时',String(best.i).padStart(2,'0')+':00',r(best.v)],['最差开仓小时',String(worst.i).padStart(2,'0')+':00',r(worst.v)],['活跃交易日',String(dayKeys.length),'有交易记录的自然日'],['每活跃日交易',String(round(n/dayKeys.length)),'按开仓日期统计']]));
      target.append(plot('按小时的累计 R','空时段没有交易，柱状图使用最终 R；以配置时区为准',hours.map((_,i)=>String(i).padStart(2,'0')+':00'),hours.map((v,i)=>counts[i]?round(v):null)));
      target.append(plot('按星期的累计 R','周一到周日；无交易日不等于保本',['周一','周二','周三','周四','周五','周六','周日'],weekdays.map((v,i)=>wc[i]?round(v):null)));
      target.append(table('开仓小时明细',['小时','笔数','累计 R','平均 R'],active.map(x=>[String(x.i).padStart(2,'0')+':00',counts[x.i],r(x.v),r(x.v/counts[x.i])])));
    }
    if(view==='risk') {
      const sorted=[...values].sort((a,b)=>a-b);const sd=n>1?Math.sqrt(sum(values.map(v=>(v-mean)**2))/(n-1)):null;
      const quantile=p=>{const k=(n-1)*p,lo=Math.floor(k),hi=Math.ceil(k);return sorted[lo]+(sorted[hi]-sorted[lo])*(k-lo);};
      target.append(cards([['最差单笔',r(sorted[0]),'本范围实际记录'],['最佳单笔',r(sorted.at(-1)),'本范围实际记录'],['样本标准差',sd===null?'—':round(sd)+'R','结果波动，非账户收益率'],['结果中位数',r(quantile(.5)),'按 R 值排序的中间位置']]));
      target.append(plot('每日 R 分布','按交易日累计；不包含没有开仓记录的日期',dayKeys,dayKeys.map(d=>round(days[d].r))));
      target.append(table('分布与样本',['指标','结果'],[['第 5 百分位',r(quantile(.05))],['第 95 百分位',r(quantile(.95))],['亏损交易占比',ratio(losses.length,n)],['保本占比',ratio(be,n)],['样本量',n+' 笔 · '+dayKeys.length+' 个交易日']]));
      target.append(panel('先看样本，再解释统计',n<30?'当前少于 30 笔，极端分位值仅描述现有记录，不作风险预测。':'分位数采用线性插值，只描述本范围历史样本。'));
    }
    if(view==='drawdown') {
      const episodes=[];let episode=null;let high=0;let cum=0;rows.forEach(t=>{cum+=t.r_multiple;const date=t.trade_time.slice(0,10);if(cum<high){if(!episode)episode={start:date,trough:date,depth:cum-high,end:null};if(cum-high<episode.depth){episode.depth=cum-high;episode.trough=date;}}else {if(episode){episode.end=date;episodes.push(episode);episode=null;}high=cum;}});if(episode)episodes.push(episode);
      const duration=e=>Math.round((Date.parse((e.end||localToday())+'T00:00:00Z')-Date.parse(e.start+'T00:00:00Z'))/86400000)+1;
      target.append(cards([['当前 R 回撤',r(underwater.at(-1)),'距累计结果历史高点'],['最大 R 回撤',r(maxDrawdown),'按交易最终结果计算'],['回撤阶段',String(episodes.length),'包含未恢复阶段'],['最长回撤',episodes.length?Math.max(...episodes.map(duration))+' 天':'0 天','自然日；未恢复计至今日']]));
      target.append(plot('水下曲线 · Underwater','0R 表示处于历史高点；负数表示距离高点的 R 差值',labels,underwater,'line',null,[],{color:'#f3747d'}));
      target.append(table('回撤阶段',['开始日期','谷底日期','恢复日期','深度','持续时间'],episodes.length?episodes.map(e=>[e.start,e.trough,e.end||'尚未恢复',r(e.depth),duration(e)+' 天']):[['—','—','没有回撤','0R','0 天']]));
    }
    if(view==='behaviour') {
      const afterLoss=[],afterWin=[];rows.forEach(t=>{const index=data.trades.findIndex(x=>x.id===t.id);const previous=data.trades[index+1];if(previous?.r_multiple<0)afterLoss.push(t);if(previous?.r_multiple>0)afterWin.push(t);});
      const revenge=rows.filter(t=>behavior(t).revenge),fomo=rows.filter(t=>behavior(t).fomo),early=rows.filter(t=>behavior(t).early);const gaps=rows.filter(t=>t.time_since_last_loss_mins!==null).map(t=>t.time_since_last_loss_mins);
      target.append(cards([['亏损后下一笔胜率',ratio(afterLoss.filter(t=>t.r_multiple>0).length,afterLoss.length),`${afterLoss.length} 笔；前一笔按完整时间线判断`],['盈利后下一笔胜率',ratio(afterWin.filter(t=>t.r_multiple>0).length,afterWin.length),`${afterWin.length} 笔样本`],['冷静期违规',String(revenge.length),'15 分钟规则或自报 REVENGE'],['追单次数',String(fomo.length),'模型关联的追单违规或自报 FOMO']]));
      const ranges=[[0,1],[1,5],[5,15],[15,30],[30,60],[60,Infinity]];
      target.append(plot('距此前最近亏损单的间隔','按开仓时间差；不是亏损平仓到再次入场的时间差',['0–<1 分','1–<5 分','5–<15 分','15–<30 分','30–<60 分','60+ 分'],ranges.map(([a,b])=>gaps.filter(g=>g>=a&&g<b).length),'bar',['#edb76b','#edb76b','#edb76b','#a391ff','#a391ff','#a391ff'],[],{unit:'trades',sampleCount:gaps.length}));
      target.append(table('行为与结果',['系统行为','笔数','累计 R','平均执行分'],[['报复性交易',revenge],['FOMO 追单',fomo],['过早移保本',early],['全部交易',rows]].map(([label,list])=>[label,list.length,r(list.length?sum(list.map(t=>t.r_multiple)):null),list.some(reviewed)?round(average(list.filter(reviewed).map(t=>t.execution_score)))+'%':'—'])));
      target.append(panel('心理诊断的边界','行为标签来自你的自评、截图核查和指定冷静期规则。时间接近并不能证明真实心理；一笔交易可能同时计入多种行为。'));
    }
  }
  return {scope,render,plot,registerChart:chart=>charts.push(chart),removeChart:chart=>{charts=charts.filter(c=>c!==chart);chart.destroy();}};
})();
