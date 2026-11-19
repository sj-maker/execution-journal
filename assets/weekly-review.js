'use strict';

(() => {
  const byId=id=>document.getElementById(id);
  if(!byId('weeklyReviewForm'))return;
  const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';
  const t=value=>window.JournalI18n?.t(String(value??''))??String(value??'');
  const mask=value=>window.JournalPreferences?.maskDollarAmounts(value)??String(value??'');
  const make=(tag,cls,text)=>{const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=mask(text);return node;};
  const set=(id,value)=>{byId(id).textContent=mask(value);};
  const finite=value=>value!==null&&value!==undefined&&value!==''&&Number.isFinite(Number(value));
  const numeric=value=>finite(value)?Number(value):0;
  const percent=value=>finite(value)?`${Number(value).toFixed(1).replace(/\.0$/,'')}%`:'—';
  const formatR=value=>{if(!finite(value))return '—';const n=Math.abs(Number(value))<0.005?0:Number(value);return `${n>0?'+':n<0?'−':''}${Math.abs(n).toFixed(2).replace(/\.?0+$/,'')}R`;};
  const score=value=>finite(value)?`${Number(value).toFixed(1).replace(/\.0$/,'')}%`:'—';
  const fields={wins:'weeklyWins',lessons:'weeklyLessons',next_week_focus:'weeklyFocus',action_plan:'weeklyAction'};
  const today=byId('weeklyDate').value;
  const initial=new URLSearchParams(location.search).get('date');
  const state={date:/^\d{4}-\d{2}-\d{2}$/.test(initial||'')?initial:today,data:null,dirty:false,loading:false,saving:false,sequence:0,controller:null,chart:null,original:{},errorMessage:'',noticeMessage:''};

  function error(message=''){state.errorMessage=message;set('weeklyError',t(message));byId('weeklyError').hidden=!message;}
  function notice(message=''){state.noticeMessage=message;set('weeklyNotice',t(message));byId('weeklyNotice').hidden=!message;}
  function updateControls(){const blocked=state.loading||state.saving;['weeklyPrevious','weeklyNext','weeklyToday','weeklyDate','weeklyReload'].forEach(id=>byId(id).disabled=state.saving);byId('weeklyReviewFields').disabled=blocked||!state.data;byId('weeklySave').disabled=blocked||!state.data;byId('weeklyUseFocus').disabled=blocked||!state.data?.insight?.suggested_focus;byId('weeklyReviewForm').setAttribute('aria-busy',String(blocked));set('weeklySave',state.saving?'正在保存…':'保存每周复盘');}

  async function request(action,{body=null,date=null,signal=null}={}){
    const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),60000),abort=()=>controller.abort();
    signal?.addEventListener('abort',abort,{once:true});if(signal?.aborted)controller.abort();
    try{
      const query=new URLSearchParams({action,...(date?{date}:{})});
      const response=await fetch(`api.php?${query}`,{method:body?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json',...(body?{'Content-Type':'application/json','X-CSRF-Token':csrf}:{})},...(body?{body:JSON.stringify(body)}:{}),signal:controller.signal});
      let data;try{data=await response.json();}catch{throw new Error('本地服务未返回有效数据，请确认 PHP 和数据库正在运行。');}
      if(!response.ok||data.ok!==true)throw new Error(data.message||'操作未完成，请稍后重试。');
      return data;
    }catch(cause){if(cause.name==='AbortError'&&!signal?.aborted)throw new Error('请求超时，请重新读取确认结果，避免重复提交。');if(cause instanceof TypeError)throw new Error('无法连接本地服务，请确认 PHP 与 MySQL 正在运行。');throw cause;}
    finally{clearTimeout(timer);signal?.removeEventListener('abort',abort);}
  }

  function signClass(node,value){node.classList.toggle('weekly-positive',finite(value)&&Number(value)>0);node.classList.toggle('weekly-negative',finite(value)&&Number(value)<0);}
  function renderKpis(){const {stats,comparison,week}=state.data;set('weeklyRange',`${week.start} — ${week.end}`);set('weeklyTotalR',stats.trade_count?formatR(stats.total_r):'—');signClass(byId('weeklyTotalR'),stats.trade_count?stats.total_r:null);set('weeklyAverageScore',score(stats.average_score));set('weeklyTradeCount',String(stats.trade_count));set('weeklyAuditedCount',String(stats.audited_count));set('weeklyPendingCount',String(stats.pending_count));set('weeklyPerfectRate',stats.audited_count?percent(stats.perfect_count/stats.audited_count*100):'—');set('weeklyActiveDays',`${stats.active_days} ${t('个交易日')}`);set('weeklyLockedPlans',String(state.data.plan_summary.locked_count));set('weeklyAlignment',percent(state.data.plan_summary.alignment_percent));set('weeklyOutcomes',`${stats.wins} / ${stats.losses} / ${stats.breakevens}`);byId('weeklyEmpty').hidden=stats.trade_count>0;byId('weeklyPendingLink').hidden=!stats.pending_count;
    byId('weeklyResultChange').replaceChildren();byId('weeklyScoreChange').replaceChildren();
    if(comparison.has_previous&&stats.trade_count){byId('weeklyResultChange').append(make('span','',t('较上一周')),document.createTextNode(` ${formatR(comparison.total_r_change)}`));}else set('weeklyResultChange',t(stats.trade_count?'上一周无交易，暂无对比基准':'等待本周记录'));
    if(finite(comparison.average_score_change)){const n=Number(comparison.average_score_change);byId('weeklyScoreChange').append(make('span','',t('较上一周')),document.createTextNode(` ${n>0?'+':''}${n.toFixed(1).replace(/\.0$/,'')} `),make('span','',t('个百分点')));}else set('weeklyScoreChange',t('仅统计已复盘订单'));
  }
  function renderDaily(){const rows=byId('weeklyDailyRows');rows.replaceChildren();for(const day of state.data.daily){const row=make('tr');const dateCell=make('td');const link=make('a','weekly-text-link',day.date);link.href=`session_plan.php?date=${encodeURIComponent(day.date)}`;link.style.marginTop='0';dateCell.append(link);const outcome=make('td','',day.trade_count?formatR(day.total_r):'—');signClass(outcome,day.trade_count?day.total_r:null);row.append(dateCell,make('td','',String(day.trade_count)),outcome,make('td','',score(day.average_score)),make('td','',String(day.pending_count)));rows.append(row);}}
  function renderInsight(){const insight=state.data.insight;set('weeklyInsightTitle',t(insight.headline));const list=byId('weeklyObservations');list.replaceChildren();for(const text of insight.observations||[])list.append(make('li','',t(text)));set('weeklySuggestedFocus',t(insight.suggested_focus));}
  function renderBehaviors(){const container=byId('weeklyBehaviors');container.replaceChildren();const behaviors=state.data.behaviors||[],max=Math.max(1,...behaviors.map(row=>numeric(row.count)));for(const behavior of behaviors){const row=make('div','weekly-behavior'),track=make('span','weekly-behavior-track'),fill=make('span');fill.style.width=`${Math.min(100,Math.max(0,numeric(behavior.count)/max*100))}%`;track.append(fill);row.append(make('span','',t(behavior.label)),track,make('strong','',String(behavior.count)));container.append(row);}if(!behaviors.length)container.append(make('p','weekly-muted-empty',t('本周暂无行为样本')));
    const rules=byId('weeklyRuleFailures');rules.replaceChildren();for(const failure of (state.data.rule_failures||[]).slice(0,6)){const row=make('div','weekly-rule-failure'),copy=make('div'),name=make('strong','',failure.label),model=make('small','',`${failure.model_name} · v${failure.version}`);name.dataset.i18nSkip='';model.dataset.i18nSkip='';copy.append(name,model);row.append(copy,make('span','',`${failure.failed_count} / ${failure.sample_count}`));rules.append(row);}if(!state.data.rule_failures?.length)rules.append(make('p','weekly-muted-empty',t('已复盘样本中暂无未完成标准')));
  }
  function renderModels(){const body=byId('weeklyModelRows');body.replaceChildren();const groups=state.data.model_groups||[];byId('weeklyModelsEmpty').hidden=groups.length>0;for(const group of groups){const row=make('tr'),name=make('td','weekly-model-name'),fallback=group.model_id===null&&group.version===null&&['未选择模型','历史模型'].includes(group.name),label=make('span','',fallback?t(group.name):group.name);if(!fallback)label.dataset.i18nSkip='';name.append(label,make('small','weekly-model-version',group.version===null?t(group.name==='未选择模型'?'未分配模型版本':'历史版本'):`v${group.version}`));const r=make('td','',formatR(group.total_r));signClass(r,group.total_r);row.append(name,make('td','',String(group.trade_count)),r,make('td','',score(group.average_score)));body.append(row);}}
  function renderChart(){if(!state.data)return;window.JournalChartZoom?.beforeRender();state.chart?.destroy();state.chart=null;const available=typeof window.Chart==='function';byId('weeklyChartWrap').hidden=!available;byId('weeklyChartUnavailable').hidden=available;if(!available)return;const days=state.data.daily;try{state.chart=new window.Chart(byId('weeklyTrendChart'),{type:'bar',plugins:window.JournalCharts?[window.JournalCharts.cursorPlugin]:[],data:{labels:days.map(day=>day.date.slice(5)),datasets:[{type:'bar',label:t('每日累计 R'),data:days.map(day=>day.trade_count?numeric(day.total_r):null),backgroundColor:days.map(day=>numeric(day.total_r)<0?'#e36c61b3':'#00c896aa'),borderRadius:3,yAxisID:'r',order:2},{type:'line',label:t('平均执行分'),data:days.map(day=>finite(day.average_score)?Number(day.average_score):null),borderColor:'#168dff',backgroundColor:'#168dff',pointRadius:3,borderWidth:2,tension:0,yAxisID:'execution',spanGaps:false,order:1}]},options:{responsive:true,maintainAspectRatio:false,animation:false,interaction:{mode:'index',intersect:false},plugins:{legend:{position:'bottom',labels:{color:'#8d8d8d',boxWidth:8,boxHeight:8,font:{size:9},padding:15}},tooltip:{backgroundColor:'#1a1a1a',borderColor:'#3a3a3a',borderWidth:1,titleColor:'#ddd',bodyColor:'#aaa',callbacks:{label:context=>`${context.dataset.label}: ${context.dataset.yAxisID==='r'?formatR(context.raw):score(context.raw)}`}}},scales:{x:{grid:{display:false},ticks:{color:'#777',font:{size:9}}},r:{position:'left',grid:{color:'#272727'},ticks:{color:'#777',font:{size:9},callback:value=>`${value}R`}},execution:{position:'right',min:0,max:100,grid:{drawOnChartArea:false},ticks:{color:'#6083a1',font:{size:9},stepSize:25,callback:value=>`${value}%`}}}}});}catch{byId('weeklyChartWrap').hidden=true;byId('weeklyChartUnavailable').hidden=false;}window.JournalChartZoom?.enhance();}
  function render(){if(!state.data)return;renderKpis();renderDaily();renderInsight();renderBehaviors();renderModels();renderChart();window.JournalI18n?.refresh();}
  function fillReview(){const review=state.data.review||{};let hidden=false;for(const[key,id]of Object.entries(fields)){const raw=String(review[key]??''),display=mask(raw);state.original[key]=raw;byId(id).value=display;byId(id).readOnly=raw!==display;hidden||=raw!==display;}byId('weeklyPrivacyHint').hidden=!hidden;state.dirty=false;set('weeklySavedStatus',t(review.updated_at?'已保存，可继续补充':'尚未保存本周复盘'));set('weeklyFormState',t('结果与风险请使用 R 表达。'));}
  function mayLeave(){return !state.dirty||window.confirm(t('当前每周复盘尚未保存，切换周会放弃修改，是否继续？'));}
  async function load(date,{confirmDirty=true}={}){if(state.saving)return;if(confirmDirty&&!mayLeave()){byId('weeklyDate').value=state.date;return;}const sequence=++state.sequence;state.controller?.abort();const controller=new AbortController();state.controller=controller;state.loading=true;error();notice();updateControls();
    try{const data=await request('weekly_review',{date,signal:controller.signal});if(sequence!==state.sequence)return;if(!data.week?.start||!data.stats||!Array.isArray(data.daily)||!data.insight||!data.plan_summary)throw new Error('每周复盘数据格式不正确，请重新读取。');state.data=data;state.date=data.week.start;byId('weeklyDate').value=state.date;const url=new URL(location.href);url.searchParams.set('date',state.date);history.replaceState(null,'',url);render();fillReview();}
    catch(cause){if(sequence===state.sequence&&!controller.signal.aborted){error(cause.message);byId('weeklyDate').value=state.date;}}
    finally{if(sequence===state.sequence){state.loading=false;updateControls();}}
  }
  function shift(date,days){const value=new Date(`${date}T12:00:00Z`);value.setUTCDate(value.getUTCDate()+days);return value.toISOString().slice(0,10);}
  byId('weeklyPrevious').addEventListener('click',()=>load(state.data?.week.previous_start||shift(state.date,-7)));
  byId('weeklyNext').addEventListener('click',()=>load(state.data?.week.next_start||shift(state.date,7)));
  byId('weeklyToday').addEventListener('click',()=>load(today));
  byId('weeklyDate').addEventListener('change',event=>{if(event.target.value)load(event.target.value);else event.target.value=state.date;});
  byId('weeklyReload').addEventListener('click',()=>load(state.date));
  byId('weeklyReviewForm').addEventListener('input',()=>{state.dirty=true;set('weeklySavedStatus',t('有未保存的修改'));});
  byId('weeklyUseFocus').addEventListener('click',()=>{if(!state.data?.insight?.suggested_focus||byId('weeklyFocus').readOnly)return;const field=byId('weeklyFocus');if(field.value.trim()&&!window.confirm(t('用自动建议替换当前的下周重点？')))return;field.value=mask(t(state.data.insight.suggested_focus));state.dirty=true;set('weeklySavedStatus',t('有未保存的修改'));field.focus();});
  byId('weeklyReviewForm').addEventListener('submit',async event=>{event.preventDefault();if(state.saving||state.loading||!state.data)return;const payload={week_start:state.data.week.start};for(const[key,id]of Object.entries(fields))payload[key]=byId(id).readOnly?state.original[key]:byId(id).value;state.saving=true;error();notice();updateControls();try{const result=await request('weekly_review_save',{body:payload});state.data.review=result.review||{...payload,updated_at:'saved'};fillReview();notice('每周复盘已保存。');}catch(cause){error(cause.message);}finally{state.saving=false;updateControls();}});
  window.addEventListener('beforeunload',event=>{if(state.dirty){event.preventDefault();event.returnValue='';}});
  window.addEventListener('journal-language-changed',()=>{render();error(state.errorMessage);notice(state.noticeMessage);updateControls();if(state.data){set('weeklySavedStatus',t(state.dirty?'有未保存的修改':state.data.review?.updated_at?'已保存，可继续补充':'尚未保存本周复盘'));set('weeklyFormState',t('结果与风险请使用 R 表达。'));}});
  window.addEventListener('trade-saved',()=>{if(!state.dirty&&!state.loading&&!state.saving&&!window.JournalChartZoom?.isOpen())load(state.date,{confirmDirty:false});else notice('交易记录已更新，保存笔记后可重新读取统计。');});
  window.addEventListener('journal-trades-refreshed',()=>{if(!state.dirty&&!state.loading&&!state.saving&&!window.JournalChartZoom?.isOpen())load(state.date,{confirmDirty:false});else if(state.dirty)notice('交易记录已更新，保存笔记后可重新读取统计。');});
  window.addEventListener('focus',()=>{if(state.data&&!state.dirty&&!state.loading&&!state.saving&&!window.JournalChartZoom?.isOpen())load(state.date,{confirmDirty:false});});
  window.addEventListener('journal-chart-zoom-closed',()=>{if(state.data&&!state.dirty&&!state.loading&&!state.saving)load(state.date,{confirmDirty:false});});
  byId('chartLibrary')?.addEventListener('load',renderChart);
  updateControls();load(state.date,{confirmDirty:false});
})();
