'use strict';

(() => {
  const byId = id => document.getElementById(id);
  if (!byId('sessionPlanForm')) return;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const today = byId('sessionPlanDate').value;
  const requestedDate=new URLSearchParams(location.search).get('date');
  const initialDate=/^\d{4}-\d{2}-\d{2}$/.test(requestedDate||'')?requestedDate:today;
  let reviewAnchorHandled=false;
  const state = {date:today, plan:null, trades:[], risk:{}, loaded:false, loading:false, busy:false, dirty:false, reviewDirty:false, sequence:0, previewSequence:0, previewTimer:null, previewController:null, lastFocus:null, privateDrafts:{liquidity_targets:'',post_review_notes:''}};
  const mask = value => window.JournalPreferences?.maskDollarAmounts(value) ?? String(value??'');
  const make = (tag, className, text) => {const element=document.createElement(tag);if(className)element.className=className;if(text!==undefined)element.textContent=mask(text);return element;};
  const number = (value, fallback=0) => Number.isFinite(Number(value)) ? Number(value) : fallback;
  const split = value => (Array.isArray(value)?value:String(value||'').split(/[,，;；]/)).map(item=>String(item).trim()).filter(Boolean);
  const selected = name => Array.from(document.querySelectorAll(`#sessionPlanForm input[name="${name}"]:checked`), input=>input.value);
  const isLocked = () => Boolean(state.plan && (Number(state.plan.is_locked) === 1 || state.plan.locked_at || state.risk.locked === true || Number(state.risk.locked) === 1));
  const formatR = value => {const n=number(value);const rounded=Math.abs(n)<0.005?0:n;return `${rounded>0?'+':rounded<0?'−':''}${Math.abs(rounded).toFixed(2).replace(/\.?0+$/,'')}R`;};
  const localImagePath = path => typeof path==='string' && /^(?:uploads\/[A-Za-z0-9_-]+\.png|assets\/demo-chart\.svg)$/.test(path) ? path : '';

  async function api(action, body=null, params={}, signal) {
    const query = new URLSearchParams({action,...params});
    const controller = new AbortController();
    const timer = setTimeout(()=>controller.abort(),60000);
    const abort = () => controller.abort();
    signal?.addEventListener('abort',abort,{once:true});
    try {
      if(signal?.aborted)controller.abort();
      const response=await fetch(`api.php?${query}`,{method:body?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:body?{'Content-Type':'application/json','X-CSRF-Token':csrf,Accept:'application/json'}:{Accept:'application/json'},...(body?{body:JSON.stringify(body)}:{}),signal:controller.signal});
      let data;
      try{data=await response.json();}catch{throw new Error('本地服务未返回有效数据，请确认 PHP 和数据库正在运行。');}
      if(!response.ok||data.ok!==true){const error=new Error(data.message||'操作未完成，请稍后重试。');error.status=response.status;throw error;}
      return data;
    } catch(error) {
      if(error.name==='AbortError' && !signal?.aborted)throw new Error('请求超时，请重新读取确认结果，避免重复提交。');
      if(error instanceof TypeError)throw new Error('无法连接本地服务，请确认 PHP 与 MySQL 正在运行。');
      throw error;
    } finally{clearTimeout(timer);signal?.removeEventListener('abort',abort);}
  }

  function showError(message) {byId('sessionPlanError').textContent=mask(message);byId('sessionPlanError').hidden=!message;}
  function notify(message) {byId('sessionPlanNotice').textContent=mask(message);byId('sessionPlanNotice').hidden=!message;}
  function setPrivateText(id,key,value,hintId) {const raw=String(value??'');const hidden=mask(raw);state.privateDrafts[key]=raw;if(byId(id).value!==hidden)byId(id).value=hidden;byId(id).readOnly=hidden!==raw;byId(hintId).hidden=hidden===raw;byId(id).setAttribute('aria-describedby',hidden!==raw?hintId:'');}
  function readPrivateText(id,key) {return byId(id).readOnly?state.privateDrafts[key]:byId(id).value;}
  function timeLabel(value) {return typeof value==='string'&&value.length>=16?value.slice(11,16):'';}
  function setChecks(name, values) {const choices=new Set(split(values));document.querySelectorAll(`#sessionPlanForm input[name="${name}"]`).forEach(input=>input.checked=choices.has(input.value));}
  function formDraft() {
    return {trade_date:state.date,target_session:selected('target_session').join(','),news_alert:byId('planNewsRisk').value,mental_state:byId('planMentalState').value,watchlist_pairs:selected('watchlist_pairs').join(','),htf_bias:byId('planHtfBias').value,liquidity_targets:readPrivateText('planLiquidityTargets','liquidity_targets').trim(),pre_chart_url:byId('planPreChartUrl').value.trim(),max_daily_loss_r:number(byId('planMaxDailyLoss').value,-2),max_trades_limit:number(byId('planMaxTrades').value,2)};
  }

  function renderPlan() {
    const plan=state.plan;
    setChecks('target_session',plan?.target_session||'');
    setChecks('watchlist_pairs',plan?.watchlist_pairs||'');
    byId('planNewsRisk').value=plan?.news_alert||'无重大新闻';
    byId('planMentalState').value=plan?.mental_state||'冷静专注';
    byId('planHtfBias').value=plan?.htf_bias||'Bullish';
    setPrivateText('planLiquidityTargets','liquidity_targets',plan?.liquidity_targets||'','sessionLiquidityPrivacy');
    byId('planPreChartUrl').value=plan?.pre_chart_url||'';
    byId('planMaxDailyLoss').value=String(plan?.max_daily_loss_r??-2);
    byId('planMaxTrades').value=String(plan?.max_trades_limit??2);
    byId('planFollowedPlan').value=plan?.followed_plan||'';
    byId('planSessionScore').value=plan?.session_score===null||plan?.session_score===undefined?'':String(plan.session_score);
    setPrivateText('planPostReviewNotes','post_review_notes',plan?.post_review_notes||'','sessionReviewPrivacy');
    state.dirty=false;state.reviewDirty=false;
    byId('sessionPlanSavedAt').textContent=plan?.updated_at?`保存于 ${timeLabel(plan.updated_at)}`:'';
    byId('sessionReviewSavedAt').textContent=plan?.followed_plan&&plan?.session_score!==null?'盘后复盘已保存，可以继续补充。':'盘后复盘可单独保存和继续补充。';
    resetPreview();
    const image=localImagePath(plan?.pre_chart_image_path||plan?.pre_image_path||plan?.local_image_path);
    if(image)showPreviewImage(image);
    else if(plan?.pre_chart_url&&validTradingViewUrl(plan.pre_chart_url))schedulePreview();
    updateStatus();renderRisk();renderTrades();
  }

  function updateStatus() {
    const locked=isLocked();
    const pill=byId('sessionPlanStatus');
    pill.classList.toggle('locked',locked);pill.classList.toggle('draft',Boolean(state.plan&&!locked));
    pill.textContent=state.loading?'正在读取…':!state.loaded?'读取失败':locked?`盘前已锁定${timeLabel(state.plan?.locked_at)?' '+timeLabel(state.plan.locked_at):''}`:state.plan?'草稿未锁定':'未创建计划';
    byId('sessionPlanReadonly').hidden=!locked;
    byId('sessionPlanFields').disabled=!state.loaded||state.loading||state.busy||locked;
    byId('sessionReviewFields').disabled=!state.loaded||state.loading||state.busy;
    byId('saveSessionPlanDraft').disabled=!state.loaded||state.loading||state.busy||locked;
    byId('lockSessionPlan').disabled=!state.loaded||state.loading||state.busy||locked;
    byId('saveSessionReview').disabled=!state.loaded||state.loading||state.busy;
    byId('reloadSessionPlan').disabled=state.loading||state.busy;
    ['sessionPlanDate','previousPlanDate','nextPlanDate','todayPlanDate'].forEach(id=>byId(id).disabled=state.busy);
    byId('sessionPlanActionHint').textContent=locked?'盘前计划已锁定，保持原始内容供当天与历史复盘核对。':state.dirty?'当前修改尚未保存。':'草稿可以修改；锁定前请确认所有计划内容。';
    byId('saveSessionPlanDraft').textContent=state.busy?'正在处理…':'保存草稿';
    byId('lockSessionPlan').textContent=locked?'盘前计划已锁定':'锁定盘前计划';
    byId('planMindWarning').hidden=!['疲惫睡眠不足','急躁想回本'].includes(byId('planMentalState').value);
  }

  function renderRisk() {
    const draft=formDraft();const risk=state.risk||{};
    const total=number(risk.total_r,state.trades.reduce((sum,trade)=>sum+number(trade.r_multiple),0));
    const maxLoss=number(isLocked()?risk.max_daily_loss_r??state.plan?.max_daily_loss_r:draft.max_daily_loss_r,-2);
    const maxTrades=number(isLocked()?risk.max_trades_limit??state.plan?.max_trades_limit:draft.max_trades_limit,2);
    const count=number(risk.trade_count,state.trades.length);
    const remaining=Math.max(0,total-maxLoss);
    byId('sessionDailyR').textContent=formatR(total);byId('sessionDailyR').classList.toggle('positive',total>0);byId('sessionDailyR').classList.toggle('negative',total<0);
    byId('sessionLossLimit').textContent=` / ${formatR(maxLoss)}`;
    byId('sessionTradeUsage').textContent=`${count} / ${maxTrades}`;
    byId('sessionBiasAlignment').textContent=risk.aligned_percent===null||risk.aligned_percent===undefined?'—':`${number(risk.aligned_percent).toFixed(0)}%`;
    byId('sessionRemainingRisk').textContent=formatR(remaining);
    byId('sessionRemainingRisk').classList.toggle('negative',remaining<=0);
    byId('sessionTargetLabel').textContent=selected('target_session').join(' · ')||'尚未选择';
    byId('sessionWatchlistLabel').textContent=selected('watchlist_pairs').join(' · ')||'尚未选择';
    byId('sessionBiasLabel').textContent=draft.htf_bias;
    byId('sessionNewsLabel').textContent=draft.news_alert;
    const proportion=maxLoss<0?Math.min(100,Math.max(0,-total/Math.abs(maxLoss)*100)):0;
    byId('sessionLossMeter').style.width=`${proportion}%`;
    byId('sessionLossMeter').classList.toggle('exceeded',proportion>=100);
    const reasons=Array.isArray(risk.reasons)?risk.reasons.map(String):[];
    const triggered=risk.triggered===true||Number(risk.triggered)===1;
    byId('sessionRiskMessage').textContent=triggered?'已触及计划边界，请停止新增交易并复盘。':!state.plan?'先完成盘前计划，再开始记录交易。':isLocked()?'风险边界来自已锁定的盘前计划。':'风险边界为当前草稿，确认后再锁定。';
    byId('sessionRiskMessage').classList.toggle('alert',triggered);
    byId('sessionRiskReasons').replaceChildren(...reasons.map(reason=>make('li','',reason)));
    byId('sessionRiskReasons').hidden=!reasons.length;
  }

  function renderTrades() {
    byId('sessionTradeCount').textContent=String(state.trades.length);
    byId('sessionGalleryLink').href=`gallery.php?date=${encodeURIComponent(state.date)}`;
    if(!state.trades.length){byId('sessionPlanTrades').replaceChildren(make('p','session-empty-trades','当天还没有交易记录。记录后会在这里显示执行情况。'));return;}
    byId('sessionPlanTrades').replaceChildren(...state.trades.map(trade=>{
      const card=make('a','session-execution-trade');card.href=`gallery.php?trade=${encodeURIComponent(String(trade.id))}`;
      const cover=make('div','session-execution-cover');const path=localImagePath(trade.local_image_path);
      if(path){const image=make('img');image.src=path;image.alt=`${trade.symbol||'交易'} 图表截图`;image.loading='lazy';cover.append(image);}else cover.append(make('span','','暂无截图'));
      const score=number(trade.execution_score);cover.append(make('span','session-execution-score',trade.audit_status==='pending'?'待复盘':`${score}%`));
      const body=make('div','session-execution-body');const title=make('div','session-execution-title');title.append(make('strong','',trade.symbol||'—'),make('span','',trade.direction==='BUY'?'BUY · 多':trade.direction==='SELL'?'SELL · 空':'—'));
      const timestamp=make('p','session-execution-time',typeof trade.trade_time==='string'?trade.trade_time.slice(0,16):'');
      const result=make('div','session-execution-result');const r=number(trade.r_multiple);result.append(make('strong',r>0?'positive':r<0?'negative':'',r===0?'0R BE':formatR(r)),make('span','',trade.session_plan_id?'已关联计划':'未关联锁定计划'));
      const tags=split(trade.plan_violation_tags);const penalty=number(trade.plan_penalty_points);
      const tagRow=make('div','session-execution-tags');tags.forEach(tag=>tagRow.append(make('span','session-violation-tag',tag)));
      if(penalty>0)tagRow.append(make('span','session-violation-tag',`计划违规 −${penalty} 分`));
      if(!tags.length&&trade.session_plan_id&&Number(trade.aligned_with_bias)===1)tagRow.append(make('span','session-aligned-tag','顺应 Bias'));
      body.append(title,timestamp,result);if(tagRow.childElementCount)body.append(tagRow);card.append(cover,body);return card;
    }));
  }

  async function loadPlan(date=state.date) {
    const sequence=++state.sequence;state.date=date;state.loading=true;state.loaded=false;state.dirty=false;state.reviewDirty=false;
    byId('sessionPlanDate').value=date;showError('');notify('');resetPreview();updateStatus();
    try {
      const data=await api('session_plan',null,{date});
      if(sequence!==state.sequence)return;
      state.plan=data.plan||null;state.trades=Array.isArray(data.trades)?data.trades:[];state.risk=data.risk||{};state.loaded=true;renderPlan();
      if(!reviewAnchorHandled&&location.hash==='#postReview'){reviewAnchorHandled=true;requestAnimationFrame(revealPostReview);}
    } catch(error) {if(sequence===state.sequence)showError(error.message);}
    finally{if(sequence===state.sequence){state.loading=false;updateStatus();}}
  }

  function revealPostReview() {
    if(location.hash!=='#postReview')return;
    const container=document.querySelector('.workspace-content'),anchor=byId('postReview');
    window.scrollTo({top:0,left:0,behavior:'instant'});
    if(container&&anchor)container.scrollTo({top:container.scrollTop+anchor.getBoundingClientRect().top-container.getBoundingClientRect().top-18,behavior:'instant'});
  }
  window.addEventListener('load',()=>{if(location.hash==='#postReview')requestAnimationFrame(revealPostReview);});
  window.addEventListener('hashchange',()=>requestAnimationFrame(revealPostReview));
  document.querySelectorAll('a[href="#postReview"]').forEach(link=>link.addEventListener('click',event=>{event.preventDefault();history.replaceState(null,'','#postReview');revealPostReview();}));

  function canSwitchDate() {return !state.busy&&(!(state.dirty||state.reviewDirty)||window.confirm(window.JournalI18n?.t('当前修改尚未保存。切换日期会放弃这些修改，是否继续？')||'当前修改尚未保存。切换日期会放弃这些修改，是否继续？'));}
  function changeDate(date) {if(!/^\d{4}-\d{2}-\d{2}$/.test(date)){byId('sessionPlanDate').value=state.date;return;}if(!canSwitchDate()){byId('sessionPlanDate').value=state.date;return;}const url=new URL(location.href);url.searchParams.set('date',date);history.replaceState(null,'',url);loadPlan(date);}
  function moveDate(delta) {const date=new Date(`${state.date}T12:00:00Z`);date.setUTCDate(date.getUTCDate()+delta);changeDate(date.toISOString().slice(0,10));}
  function validatePlan() {
    if(!byId('sessionPlanForm').reportValidity())return false;
    if(!selected('target_session').length){showError('请至少选择一个目标 Session。');document.querySelector('input[name="target_session"]')?.focus();return false;}
    if(!selected('watchlist_pairs').length){showError('请至少选择一个关注品种。');document.querySelector('input[name="watchlist_pairs"]')?.focus();return false;}
    return true;
  }

  async function saveDraft(announce=true) {
    if(state.busy||isLocked()||!state.loaded||!validatePlan())return false;
    const payload=formDraft();state.busy=true;showError('');notify('');updateStatus();
    try {
      const data=await api('session_plan_save',payload);
      state.plan=data.plan||{...state.plan,...payload};state.dirty=false;
      if(Array.isArray(data.trades))state.trades=data.trades;if(data.risk)state.risk=data.risk;renderTrades();
      byId('sessionPlanSavedAt').textContent='草稿已保存';
      if(announce)notify(data.message||'盘前草稿已保存。确认准备就绪后，再锁定计划。');
      window.dispatchEvent(new CustomEvent('session-plan-saved',{detail:{trade_date:state.date}}));
      return true;
    } catch(error){showError(error.message);return false;}
    finally{state.busy=false;updateStatus();renderRisk();}
  }

  function openLockDialog() {
    const draft=formDraft();const fields=[['计划日期',state.date],['目标 Session',split(draft.target_session).join(' · ')],['关注品种',split(draft.watchlist_pairs).join(' · ')],['高周期方向',draft.htf_bias],['每日最大亏损',formatR(draft.max_daily_loss_r)],['最多交易笔数',`${draft.max_trades_limit} 笔`]];
    byId('sessionLockSummary').replaceChildren(...fields.map(([label,value])=>{const row=make('div');row.append(make('dt','',label),make('dd','',value));return row;}));
    state.lastFocus=document.activeElement;byId('sessionLockDialog').showModal();byId('cancelSessionLock').focus();
  }
  function closeLockDialog() {if(!state.busy)byId('sessionLockDialog').close();}
  async function confirmLock() {
    if(state.busy||isLocked()||!state.loaded)return;
    state.busy=true;showError('');byId('confirmSessionLock').disabled=true;byId('cancelSessionLock').disabled=true;byId('closeSessionLock').disabled=true;updateStatus();
    const unsavedReview=state.reviewDirty?{followed_plan:byId('planFollowedPlan').value,session_score:byId('planSessionScore').value,post_review_notes:readPrivateText('planPostReviewNotes','post_review_notes')}:null;
    try {
      const data=await api('session_plan_lock',{trade_date:state.date});
      state.busy=false;byId('sessionLockDialog').close();await loadPlan(state.date);notify(data.message||'盘前计划已锁定，盘前内容不可再修改。盘后复盘可以继续填写。');
      if(unsavedReview){byId('planFollowedPlan').value=unsavedReview.followed_plan;byId('planSessionScore').value=unsavedReview.session_score;setPrivateText('planPostReviewNotes','post_review_notes',unsavedReview.post_review_notes,'sessionReviewPrivacy');state.reviewDirty=true;byId('sessionReviewSavedAt').textContent='复盘修改尚未保存。';}
      window.dispatchEvent(new CustomEvent('session-plan-saved',{detail:{trade_date:state.date}}));
    } catch(error){showError(error.message);byId('sessionLockDialog').close();}
    finally{state.busy=false;byId('confirmSessionLock').disabled=false;byId('cancelSessionLock').disabled=false;byId('closeSessionLock').disabled=false;updateStatus();}
  }

  async function saveReview(event) {
    event.preventDefault();if(state.busy||!state.loaded||!byId('sessionReviewForm').reportValidity())return;
    const payload={trade_date:state.date,followed_plan:byId('planFollowedPlan').value,session_score:number(byId('planSessionScore').value),post_review_notes:readPrivateText('planPostReviewNotes','post_review_notes').trim()};
    state.busy=true;showError('');notify('');updateStatus();byId('saveSessionReview').textContent='正在保存…';
    try {
      const data=await api('session_plan_review',payload);
      state.plan=data.plan||{...state.plan,...payload};state.reviewDirty=false;
      if(Array.isArray(data.trades))state.trades=data.trades;if(data.risk)state.risk=data.risk;renderRisk();renderTrades();
      byId('sessionReviewSavedAt').textContent='盘后复盘已保存';notify(data.message||'盘后复盘已保存。');
    } catch(error){showError(error.message);}
    finally{state.busy=false;byId('saveSessionReview').textContent='保存盘后复盘';updateStatus();}
  }

  function resetPreview() {
    clearTimeout(state.previewTimer);state.previewController?.abort();state.previewSequence++;
    byId('sessionPreChartPreview').hidden=true;byId('sessionPreChartImage').hidden=true;byId('sessionPreChartImage').removeAttribute('src');byId('sessionPreviewError').hidden=true;byId('sessionPreviewStatus').textContent='';
  }
  function showPreviewImage(path) {byId('sessionPreChartPreview').hidden=false;byId('sessionPreChartImage').src=path;byId('sessionPreChartImage').hidden=false;byId('sessionPreviewError').hidden=true;byId('sessionPreviewStatus').textContent='已保存到本机';}
  function validTradingViewUrl(value) {
    try{const url=new URL(value);return url.protocol==='https:'&&!url.username&&!url.password&&(!url.port||url.port==='443')&&((['www.tradingview.com','tradingview.com'].includes(url.hostname)&&(/^(?:\/x\/[A-Za-z0-9_-]+|\/chart\/[A-Za-z0-9._:-]+\/[A-Za-z0-9]{8}(?:-[A-Za-z0-9_-]+)?)\/?$/.test(url.pathname)))||(url.hostname==='s3.tradingview.com'&&/^\/(?:snapshots\/[A-Za-z0-9_/-]+|[A-Za-z0-9]\/[A-Za-z0-9]{8}(?:_(?:big|mid|small|[0-9]+_[0-9]+))?)\.png$/.test(url.pathname)));}catch{return false;}
  }
  function schedulePreview() {
    resetPreview();const url=byId('planPreChartUrl').value.trim();if(!url)return;
    byId('sessionPreChartPreview').hidden=false;
    if(!validTradingViewUrl(url)){byId('sessionPreviewStatus').textContent='等待有效的 TradingView 图表链接';return;}
    byId('sessionPreviewStatus').textContent='准备读取原图…';const sequence=state.previewSequence;
    state.previewTimer=setTimeout(async()=>{
      const controller=new AbortController();state.previewController=controller;byId('sessionPreviewStatus').textContent='正在下载本地预览…';
      try{const data=await api('session_plan_preview',{url},{},controller.signal);if(sequence!==state.previewSequence)return;const path=localImagePath(data.local_image_path);if(!path)throw new Error('预览未返回有效的本地图片。');showPreviewImage(path);}
      catch(error){if(sequence!==state.previewSequence||controller.signal.aborted)return;byId('sessionPreviewStatus').textContent='暂时无法预览';byId('sessionPreviewError').textContent=mask(error.message);byId('sessionPreviewError').hidden=false;}
    },700);
  }

  byId('sessionPlanForm').addEventListener('submit',event=>{event.preventDefault();saveDraft();});
  byId('sessionPlanForm').addEventListener('input',event=>{if(event.target.closest('#sessionPlanFields')){state.dirty=true;updateStatus();renderRisk();}});
  byId('sessionPlanForm').addEventListener('change',event=>{if(event.target.closest('#sessionPlanFields')){state.dirty=true;updateStatus();renderRisk();}});
  byId('sessionReviewForm').addEventListener('input',()=>{state.reviewDirty=true;byId('sessionReviewSavedAt').textContent='复盘修改尚未保存。';});
  byId('sessionReviewForm').addEventListener('change',()=>{state.reviewDirty=true;byId('sessionReviewSavedAt').textContent='复盘修改尚未保存。';});
  byId('sessionReviewForm').addEventListener('submit',saveReview);
  byId('sessionPlanDate').addEventListener('change',event=>changeDate(event.target.value));
  byId('previousPlanDate').addEventListener('click',()=>moveDate(-1));byId('nextPlanDate').addEventListener('click',()=>moveDate(1));byId('todayPlanDate').addEventListener('click',()=>changeDate(today));
  byId('reloadSessionPlan').addEventListener('click',()=>{if(canSwitchDate())loadPlan(state.date);});
  byId('lockSessionPlan').addEventListener('click',async()=>{if(await saveDraft(false))openLockDialog();});
  byId('confirmSessionLock').addEventListener('click',confirmLock);byId('closeSessionLock').addEventListener('click',closeLockDialog);byId('cancelSessionLock').addEventListener('click',closeLockDialog);
  byId('sessionLockDialog').addEventListener('cancel',event=>{if(state.busy)event.preventDefault();});
  byId('sessionLockDialog').addEventListener('close',()=>state.lastFocus?.isConnected&&state.lastFocus.focus());
  byId('planPreChartUrl').addEventListener('input',schedulePreview);
  byId('planPreChartUrl').addEventListener('change',schedulePreview);
  byId('planLiquidityTargets').addEventListener('input',event=>setPrivateText('planLiquidityTargets','liquidity_targets',event.target.value,'sessionLiquidityPrivacy'));
  byId('planPostReviewNotes').addEventListener('input',event=>setPrivateText('planPostReviewNotes','post_review_notes',event.target.value,'sessionReviewPrivacy'));
  byId('sessionPreChartImage').addEventListener('error',()=>{byId('sessionPreChartImage').hidden=true;byId('sessionPreviewStatus').textContent='本地图片暂不可用';});
  const refreshIfSafe = () => {if(state.loaded&&!state.busy&&!state.loading&&!state.dirty&&!state.reviewDirty&&!byId('sessionLockDialog').open)loadPlan(state.date);};
  window.addEventListener('focus',refreshIfSafe);window.addEventListener('trade-saved',refreshIfSafe);window.addEventListener('session-plan-changed',refreshIfSafe);
  window.addEventListener('journal-trades-refreshed',refreshIfSafe);
  loadPlan(initialDate);
})();
