'use strict';

(() => {
  const $ = (id) => document.getElementById(id);
  const translate = value => window.JournalI18n?.t(value) ?? value;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const fields = ['liquidity_raided', 'ifvg_formed', 'ifvg_limit_entry', 'mss_be_followed'];
  const emotions = {
    CALM: ['冷静执行', 'calm'],
    FOMO_CHASE: ['FOMO 追单', 'fomo'],
    REVENGE: ['报复性交易', 'revenge'],
    EARLY_BE_PANIC: ['过早移保本', 'early'],
    BOREDOM: ['无聊交易', 'boredom'],
  };
  let workspaceSettings = window.JournalPreferences.read();
  const state = { data: null, masked: workspaceSettings.defaultBlind, activeId: null, activeTrade: null, detailDraftNotes: '', period: workspaceSettings.defaultPeriod, visibleTrades: [], charts: {}, loading: false, pendingAuditId:null, auditFilter:['pending','audited'].includes(new URLSearchParams(location.search).get('status')||new URLSearchParams(location.search).get('audit'))?(new URLSearchParams(location.search).get('status')||new URLSearchParams(location.search).get('audit')):'all' };
  let toastTimer;
  let detailLastFocus;
  let importLastFocus;
  let dashboardQueue = Promise.resolve();
  let deepLinkHandled=false;
  let importModels=[];
  let modelLoadSequence=0;
  let renderedModelKey="";
  let importPlanState=null;
  let importPostMentalOriginal = null;
  let planLoadSequence=0;

  function element(tag, className, content) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (content !== undefined) node.textContent = window.JournalPreferences.maskDollarAmounts(content);
    return node;
  }

  function setText(id, value) { if ($(id)) $(id).textContent = window.JournalPreferences.maskDollarAmounts(value); }
  function percent(value) {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) return '—';
    return `${Number(value).toFixed(1).replace(/\.0$/, '')}%`;
  }
  function rText(value) {
    const n = Number(value);
    if (!Number.isFinite(n)) return '—';
    if (n === 0) return '0R BE';
    return `${n > 0 ? '+' : ''}${n.toFixed(2).replace(/(\.\d)0$/, '$1')}R`;
  }
  function maskDollarAmounts(value) {
    return window.JournalPreferences.maskDollarAmounts(value);
  }

  function renderDetailPrivacy() {
    const trade = state.activeTrade;
    if (!trade) return;
    const report = trade.ai_status==='VERIFIED' ? (trade.ai_analysis||'') : translate('未启用 AI 视觉分析，已按本地 SOP 规则完成评分');
    setText('aiReport', state.masked ? maskDollarAmounts(report) : report);
    const notes = state.detailDraftNotes;
    const maskedNotes = maskDollarAmounts(notes);
    const notesAreMasked = state.masked && maskedNotes !== notes;
    const textarea = $('detailForm').elements.notes;
    textarea.value = notesAreMasked ? maskedNotes : notes;
    textarea.readOnly = notesAreMasked;
    textarea.setAttribute('aria-describedby', notesAreMasked ? 'notesPrivacyHint' : '');
    $('notesPrivacy').hidden = !notesAreMasked;
  }

  function setBlindMode(masked) {
    state.masked = true;
    $('blindToggle').setAttribute('aria-pressed', String(state.masked));
    setText('blindLabel', 'R ONLY');
    $('moneyLock')?.setAttribute('aria-label', state.masked ? '金额已隐藏' : '金额已显示');
    setText('moneyLock', state.masked ? '◌' : '');
    renderTrades();
    renderDetailPrivacy();
    renderCharts();
    if (state.data) window.JournalAnalytics?.render(state.data, state.masked);
  }
  function resultClass(value) {
    return Number(value) > 0 ? 'result-positive' : Number(value) < 0 ? 'result-negative' : 'result-neutral';
  }
  function tagNode(tag) {
    const info = emotions[tag] || [String(tag || '未记录'), 'boredom'];
    return element('span', `emotion-tag ${info[1]}`, info[0]);
  }

  async function request(url, body) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 90000);
    try {
      const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        headers: body ? { ...(body instanceof FormData ? {} : {'Content-Type': 'application/json'}), 'X-CSRF-Token': csrf, Accept: 'application/json' } : { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
        signal: controller.signal,
        ...(body ? { body: body instanceof FormData ? body : JSON.stringify(body) } : {}),
      });
      let result;
      try { result = await response.json(); } catch {
        throw new Error('服务器未返回有效数据。请确认 PHP 已启动，并已导入 setup.sql。');
      }
      if (!response.ok || result.ok !== true) throw new Error(result.message || '操作未完成，请稍后重试。');
      return result;
    } catch (error) {
      if (error.name === 'AbortError') throw new Error('等待服务器超时。请刷新看板确认记录是否已保存，避免重复录入。');
      if (error instanceof TypeError) throw new Error('无法连接本地服务器，请确认 PHP 与 MySQL 服务正在运行。');
      throw error;
    } finally {
      clearTimeout(timer);
    }
  }

  function loadDashboard(options = {}) {
    const next = dashboardQueue.catch(() => {}).then(() => performDashboardLoad(options));
    dashboardQueue = next;
    return next;
  }

  async function performDashboardLoad({ showError = true } = {}) {
    state.loading = true;
    $('retryLoad').disabled = true;
    try {
      const data = await request('api.php?action=dashboard');
      if (!Array.isArray(data.trades) || !data.stats || !data.charts) throw new Error('看板数据格式不完整，请检查服务端配置。');
      if(window.JournalChartZoom?.isOpen())return data;
      const previous=state.data;
      const changed=!previous||(data.revision&&previous.revision?data.revision!==previous.revision:JSON.stringify(data.trades)!==JSON.stringify(previous.trades));
      state.data = data;
      if(changed)window.dispatchEvent(new CustomEvent('journal-analysis-data',{detail:{data}}));
      setText('lastUpdated', new Intl.DateTimeFormat('en-GB', {timeZone: document.querySelector('meta[name="app-timezone"]').content, hour:'2-digit', minute:'2-digit'}).format(new Date()));
      $('pageError').hidden = true;
      if(changed)renderDashboard();
      if(previous&&changed)window.dispatchEvent(new CustomEvent('journal-trades-refreshed',{detail:{revision:data.revision}}));
      return data;
    } catch (error) {
      if (showError) {
        setText('pageErrorText', error.message);
        $('pageError').hidden = false;
      }
      if (!state.data) {
        renderEmptyTable('尚未连接数据库。请按 README 配置 MySQL 并导入 setup.sql。');
        setText('tableStatus', '数据库连接待就绪');
        setText('modeBadge', '本地工作区 · 等待连接');
      }
      throw error;
    } finally {
      state.loading = false;
      $('retryLoad').disabled = false;
    }
  }

  function renderDashboard() {
    const { stats, trades, mode } = window.JournalAnalytics?.scope(state.data) ?? state.data;
    const average = Number(stats.average_score);
    setText('averageScore', Number.isFinite(average) && stats.average_score !== null ? average.toFixed(1).replace(/\.0$/, '') : '—');
    if ($('averageBar')) $('averageBar').style.width = `${Math.max(0, Math.min(100, average || 0))}%`;
    setText('revengeCount', stats.revenge_30d || 0);
    setText('fomoCount', stats.fomo_30d || 0);
    $('revengeCard')?.classList.toggle('warning', Number(stats.revenge_30d) > 0);
    setText('revengeHint', Number(stats.revenge_30d) > 0 ? '先停下来，守住冷静期' : '亏损后 15 分钟冷静期');
    setText('sopWinRate', percent(stats.sop?.win_rate));
    setText('sopBeRate', percent(stats.sop?.be_rate));
    setText('violationWinRate', percent(stats.violation?.win_rate));
    setText('sopSample', `样本 ${stats.sop?.total || 0} 笔`);
    setText('tradeCount', trades.length);
    setText('executionSample', `执行评分样本 ${stats.audited_count??trades.filter(t=>t.audit_status!=='pending'&&t.execution_score!==null).length} 笔 · 待复盘 ${stats.pending_count??0} 笔`);
    setText('navCount', state.data.trades.length);
    const activePeriod = $('analyticsPeriod') || $('galleryPeriod');
    setText('scopeDateLabel', ({all:'所有交易记录',week:'本周',month:'本月',year:'今年'})[activePeriod?.value]||'所有交易记录');
    $('modeBadge').replaceChildren(element('span', 'status-dot'), document.createTextNode(mode?.label || (mode?.ai_enabled ? 'AI 视觉审单已开启' : '纯本地评分模式')));
    $('modeBadge').classList.toggle('ai-on', Boolean(mode?.ai_enabled));
    $('modeBadge').title = (mode?.configured ?? mode?.ai_enabled) ? '已配置 AI；接口不可用时自动按本地 SOP 评分，下次录入会重新尝试 AI。每笔实际模式见审计列表。' : '全部评分由本机 SOP 规则完成，不发送截图至 OpenAI。';
    renderTrades();
    renderCharts();
    window.JournalAnalytics?.render(state.data, state.masked);
    renderDashboardRisk();
    renderPendingQueues();
    const requestedTrade=new URLSearchParams(location.search).get('trade');
    if(!deepLinkHandled && document.body.dataset.page==='gallery' && /^[1-9]\d*$/.test(requestedTrade||'')){deepLinkHandled=true;openDetail(requestedTrade);}
  }

  function renderEmptyTable(message) {
    if ($('tradeGallery')) { $('tradeGallery').replaceChildren(element('p', 'gallery-empty', message)); return; }
    if (!$('tradeRows')) return;
    const cell = element('td', 'table-empty', message);
    cell.colSpan = 8;
    const row = document.createElement('tr');
    row.append(cell);
    $('tradeRows').replaceChildren(row);
  }

  function renderTrades() {
    if (!state.data || (!$('tradeGallery') && !$('tradeRows'))) return;
    const query = $('searchInput').value.trim().toLowerCase();
    const selectedEmotion = $('emotionFilter').value;
    const dateParam = new URLSearchParams(location.search).get('date') || '';
    const exactDate = /^\d{4}-\d{2}-\d{2}$/.test(dateParam) ? dateParam : '';
    const filtered = state.data.trades.filter((trade) => {
      const matchesText = !query || `${trade.symbol} ${trade.external_ticket_id||''} ${trade.model_snapshot?.name || ''} ${trade.notes || ''}`.toLowerCase().includes(query);
      return (state.auditFilter==='all'||(trade.audit_status||'audited')===state.auditFilter) && matchesText && (!exactDate || trade.trade_time.startsWith(exactDate)) && matchesPeriod(trade.trade_time, state.period) && (selectedEmotion === 'ALL' || trade.emotion_tag === selectedEmotion);
    });
    setText('tableStatus', `共 ${state.data.trades.length} 笔交易${filtered.length !== state.data.trades.length ? ` · 当前显示 ${filtered.length} 笔` : ''}`);
    if (exactDate) $('tableStatus').append(document.createTextNode(` · ${exactDate} `), Object.assign(document.createElement('a'), {href:'gallery.php',textContent:'清除日期筛选'}));
    state.visibleTrades = filtered;
    renderGallerySummary(filtered);
    if (!filtered.length) {
      renderEmptyTable(state.data.trades.length ? '没有符合筛选条件的交易。试试其他品种或情绪标签。' : '还没有交易记录。先在模型库保存 Setup，再新建第一笔复盘。');
      return;
    }
    if ($('tradeGallery')) { renderGallery(filtered); return; }
    const fragment = document.createDocumentFragment();
    filtered.forEach((trade) => {
      const row = element('tr', 'trade-row');
      row.tabIndex = 0;
      row.setAttribute('role', 'button');
      row.setAttribute('aria-label', `查看 ${trade.symbol} ${trade.trade_time} 的交易复盘`);
      row.addEventListener('click', () => openDetail(trade.id));
      row.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openDetail(trade.id); }
      });
      const symbolCell = element('td');
      const symbolWrap = element('div', 'symbol-cell');
      const symbolInfo = element('div');
      symbolInfo.append(element('div', 'symbol-name', trade.symbol), element('div', `direction-line ${trade.direction === 'BUY' ? 'buy' : 'sell'}`, trade.direction === 'BUY' ? '↗ BUY · 做多' : '↘ SELL · 做空'));
      symbolWrap.append(element('span', 'symbol-icon', String(trade.symbol).replace(/[^a-z0-9]/gi, '').slice(0, 2).toUpperCase()), symbolInfo);
      symbolCell.append(symbolWrap);
      const dateCell = element('td');
      const timeParts = String(trade.trade_time || '').split(' ');
      dateCell.append(element('div', 'time-main', timeParts[0] || '—'), element('div', 'time-sub', timeParts[1] || ''));
      const resultCell = element('td', `result-r ${resultClass(trade.r_multiple)}`, rText(trade.r_multiple));
      const scoreCell = element('td');
      const score = Math.max(0, Math.min(100, Number(trade.execution_score) || 0));
      const scoreWrap = element('div', `score-cell${score < 40 ? ' bad' : score < 80 ? ' medium' : ''}`);
      const scoreTrack = element('span', 'score-track');
      const scoreFill = element('span');
      scoreFill.style.width = `${score}%`;
      scoreTrack.append(scoreFill);
      scoreWrap.append(element('span', 'score-value', trade.audit_status==='pending'?'待复盘':`${score}%`), scoreTrack);
      scoreCell.append(scoreWrap);
      const emotionCell = element('td');
      emotionCell.append(tagNode(trade.emotion_tag));
      const modeCell = element('td');
      modeCell.append(element('span', `audit-mode${trade.ai_status === 'VERIFIED' ? ' verified' : ''}`, trade.ai_status === 'VERIFIED' ? '◈ AI + 本地' : '◌ 本地规则'));
      const actionCell = element('td');
      actionCell.append(element('span', 'view-arrow', '↗'));
      row.append(symbolCell, dateCell, resultCell, scoreCell, emotionCell, modeCell, actionCell);
      fragment.append(row);
    });
    $('tradeRows').replaceChildren(fragment);
  }

  function matchesPeriod(time, period) {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en', {timeZone: document.querySelector('meta[name="app-timezone"]').content,year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(p=>[p.type,p.value]));
    const key = `${parts.year}-${parts.month}-${parts.day}`;
    const day = String(time).slice(0,10);
    if (period === 'month') return day.startsWith(key.slice(0,7));
    if (period === 'year') return day.startsWith(key.slice(0,4));
    if (period === 'week') { const date = new Date(key+'T12:00:00Z'); date.setUTCDate(date.getUTCDate() - (date.getUTCDay()+6)%7); return day >= date.toISOString().slice(0,10) && day <= key; }
    return true;
  }

  function renderGallery(trades) {
    const sort = $('gallerySort').value;
    $('tableStatus').append(document.createTextNode(' · '),element('span','',({newest:'最新优先',oldest:'最早优先',score:'执行分最高'})[$('gallerySort').value]));
    trades.sort((a,b) => sort === 'score' ? (b.execution_score??-1)-(a.execution_score??-1) || b.trade_time.localeCompare(a.trade_time) : (sort === 'oldest' ? 1 : -1) * (a.trade_time.localeCompare(b.trade_time) || a.id-b.id));
    const cards = trades.map(trade => {
      if(trade.audit_status==='pending')return pendingTradeCard(trade);
      const card = element('button','trade-card'); card.type='button';
      card.setAttribute('aria-label', `查看 ${trade.symbol} ${trade.trade_time} 的交易复盘`);
      card.addEventListener('click',()=>openDetail(trade.id));
      const cover = element('div','trade-cover');
      const path = safeImagePath(trade.local_image_path);
      if (path) { const img = document.createElement('img'); img.src=path; img.alt=`${trade.symbol} 本地图表`; img.loading='lazy'; img.addEventListener('error',()=>{img.remove();cover.append(element('span','cover-missing','截图暂不可用'));}); cover.append(img); }
      else cover.append(element('span','cover-missing','暂无图表'));
      cover.append(element('span','cover-score',`${trade.execution_score}% 执行`));
      if (trade.seed_key) cover.append(element('span','cover-demo','模拟示意'));
      const body = element('div','trade-card-body');
      const title = element('div','trade-card-title'); title.append(element('strong','',trade.symbol),element('span',trade.direction==='BUY'?'mint':'result-negative',trade.direction==='BUY'?'↗ BUY':'↘ SELL'));
      const result = element('div','trade-card-result'); result.append(element('strong',resultClass(trade.r_multiple),rText(trade.r_multiple)));
      const tags=element('div','trade-card-tags'); tags.append(tagNode(trade.emotion_tag),element('span','audit-mode',trade.ai_status==='VERIFIED'?'AI + 本地':'本地规则'));
      body.append(title,element('p','trade-card-time',trade.trade_time),element('p','trade-model-name',trade.model_snapshot ? `${trade.model_snapshot.name} · v${trade.model_snapshot.version}` : '历史演示记录'),result,tags);
      if(trade.model_snapshot)body.querySelector('.trade-model-name').setAttribute('data-i18n-skip','');
      if(trade.plan_violation_tags) {
        const violations=element('div','trade-plan-tags');
        String(trade.plan_violation_tags).split('；').forEach(tag=>violations.append(element('span','plan-violation-tag',tag)));
        body.append(violations);
      }
      card.append(cover,body); return card;
    });
    const add = element('button','add-trade-card','＋ 新建交易记录'); add.type='button'; add.addEventListener('click',()=> $('openImport').click());
    $('tradeGallery').replaceChildren(...cards,add);
  }

  function renderGallerySummary(trades) {
    if (!$('gallerySummary')) return;
    const totalR = trades.reduce((sum,t)=>sum+t.r_multiple,0);
    const reviewed=trades.filter(t=>t.audit_status!=='pending'&&t.execution_score!==null);
    const average = reviewed.length ? reviewed.reduce((sum,t)=>sum+t.execution_score,0)/reviewed.length : null;
    const sop = trades.filter(t=>t.execution_score>=80).length;
    const metrics = [['范围内交易', String(trades.length), '笔交易'], ['平均执行力', average===null?'—':percent(average), '正确执行，比单笔盈亏更重要'], ['累计结果',trades.length?rText(totalR):'—','最终 R 倍数累计'], ['守规矩的交易',String(sop),'执行分 ≥80']];
    $('gallerySummary').replaceChildren(...metrics.map(([title,value,detail])=>{
      const card = element('article','gallery-summary-card');card.append(element('span','metric-label',title),element('strong','metric-value',value),element('p','metric-detail',detail));return card;
    }));
  }

  function chartFallback(canvasId, fallbackId, labels, values, counts) {
    $(canvasId).hidden = true;
    const fallback = $(fallbackId);
    fallback.hidden = false;
    fallback.replaceChildren(element('p', '', 'Chart.js 暂不可用；本地统计数据照常更新。'));
    if (!labels.length) { fallback.append(element('div', 'fallback-row', '暂无交易数据')); return; }
    labels.forEach((label, index) => {
      const row = element('div', 'fallback-row');
      const value = values[index];
      const content = value === null || value === undefined ? '无样本' : counts ? `${Number(value).toFixed(2)}R · ${counts[index]} 笔` : String(value);
      row.append(element('span', '', String(label)), element('strong', '', content));
      fallback.append(row);
    });
  }

  function renderCharts() {
    if (!state.data || !$('disciplineChart')) return;
    window.JournalChartZoom?.beforeRender();
    const { discipline, score_bands: bands } = (window.JournalAnalytics?.scope(state.data) ?? state.data).charts;
    const disciplineLabels = Array.isArray(discipline?.labels) ? discipline.labels : [];
    const disciplineValues = Array.isArray(discipline?.values) ? discipline.values : [];
    const bandLabels = Array.isArray(bands?.labels) ? bands.labels : [];
    const bandValues = Array.isArray(bands?.values) ? bands.values : [];
    const counts = Array.isArray(bands?.counts) ? bands.counts : [];
    if (!window.Chart) {
      chartFallback('disciplineChart', 'disciplineFallback', disciplineLabels, disciplineValues);
      chartFallback('scoreChart', 'scoreFallback', bandLabels, bandValues, counts);
      return;
    }
    ['disciplineFallback', 'scoreFallback'].forEach((id) => { $(id).hidden = true; });
    ['disciplineChart', 'scoreChart'].forEach((id) => { $(id).hidden = false; });
    Object.values(state.charts).forEach((chart) => chart.destroy());
    state.charts = {};
    Chart.defaults.font.family = '"Segoe UI", "Microsoft YaHei", sans-serif';
    Chart.defaults.color = '#8c919c';
    Chart.defaults.font.size = 9;
    const common = {
      responsive: true,
      maintainAspectRatio: false,
      animation: { duration: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 400 },
      interaction: { intersect: false, mode: 'index' },
      plugins: {
        legend: { display: false },
        tooltip: { backgroundColor: '#202327', titleColor: '#edf0f5', bodyColor: '#afb4c0', borderColor: '#3b4049', borderWidth: 1, padding: 10, displayColors: false },
      },
      scales: {
        x: { grid: { display: false }, border: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 7, color: '#7a808b', padding: 8 } },
        y: { grid: { color: '#2b2e34', drawTicks: false }, border: { display: false }, ticks: { maxTicksLimit: 5, padding: 10, color: '#7a808b' } },
      },
    };
    const sharedChartOptions=window.JournalCharts?.options('points',{axisLabel:translate('纪律积分')});
    if(sharedChartOptions)Object.assign(common,sharedChartOptions);
    const ctx = $('disciplineChart').getContext('2d');
    const gradient = ctx.createLinearGradient(0, 0, 0, 240);
    gradient.addColorStop(0, '#00c89638');
    gradient.addColorStop(1, '#00c89600');
    state.charts.discipline = new Chart(ctx, {
      type: 'line',
      data: { labels: disciplineLabels, datasets: [{ label: translate('纪律积分'), data: disciplineValues, borderColor: '#00c896', backgroundColor: gradient, borderWidth: 2, pointRadius: disciplineValues.length<=35?3:0, pointHoverRadius: 5, pointBackgroundColor: '#00c896', pointBorderColor: '#1d2420', pointBorderWidth: 2, tension: 0, fill: true }] },
      options: { ...common, plugins: { ...common.plugins, tooltip: { ...common.plugins.tooltip, callbacks: { label: (context) => translate(`累计纪律积分：${context.parsed.y}`) } } }, scales: { ...common.scales, x: { ...common.scales.x, ticks: { ...common.scales.x.ticks, callback: function (value) { return String(this.getLabelForValue(value)).slice(5, 10); } } }, y: { ...common.scales.y, beginAtZero: true } } },
    });
    state.charts.bands = new Chart($('scoreChart'), {
      type: 'bar',
      data: { labels: bandLabels.map(translate), datasets: [{ label: translate('平均 R'), data: bandValues, backgroundColor: bandValues.map((value, index) => Number(value)<0?'#f3747d':Number(value)===0?'#8b95ad':'#24cda5'), borderRadius: 4, maxBarThickness: 36, minBarLength: 0 }] },
      options: { ...common, plugins: { ...common.plugins, tooltip: { ...common.plugins.tooltip, callbacks: { title: (items) => items[0]?.label || '', label: (context) => translate(`平均 ${Number(context.parsed.y).toFixed(2)}R · ${counts[context.dataIndex] || 0} 笔`) } } }, scales: { ...common.scales, y: { ...common.scales.y, beginAtZero: true, title:{display:true,text:'R',color:'#98a1b2'}, ticks: { ...common.scales.y.ticks, callback: (value) => `${Number(value).toFixed(1)}R` } } } },
    });
  }

  function showDialog(id) {
    $(id).showModal();
    document.body.classList.add('modal-open');
  }
  function closeDialog(id) { $(id).close(); }
  function showToast(message) {
    clearTimeout(toastTimer);
    setText('toast', message);
    $('toast').hidden = false;
    toastTimer = setTimeout(() => { $('toast').hidden = true; }, 5000);
  }

  function safeImagePath(value) {
    const path = String(value || '').replace(/\\/g, '/');
    return path === 'assets/demo-chart.svg' || /^uploads\/[a-zA-Z0-9_-]+\.png$/.test(path) ? path : null;
  }
  function safeTradingViewUrl(value) {
    try {
      const url = new URL(value);
      return url.protocol === 'https:' && ['tradingview.com', 'www.tradingview.com', 's3.tradingview.com'].includes(url.hostname) && !url.username && !url.password ? url.href : null;
    } catch { return null; }
  }

  function fillDetail(trade) {
    state.activeId = trade.id;
    state.activeTrade = trade;
    state.detailDraftNotes = String(trade.notes || '');
    setText('detailTitle', trade.symbol);
    setText('detailTime', trade.trade_time);
    setText('detailDirection', trade.direction === 'BUY' ? '↗ BUY' : '↘ SELL');
    $('detailDirection').classList.toggle('sell', trade.direction === 'SELL');
    setText('detailScore', `${Number(trade.execution_score) || 0}%`);
    $('detailScore').className = Number(trade.execution_score) >= 80 ? 'mint' : Number(trade.execution_score) >= 40 ? 'amber' : 'result-negative';
    setText('detailR', rText(trade.r_multiple));
    $('detailR').className = resultClass(trade.r_multiple);
    setText('detailAiMode', trade.ai_status === 'VERIFIED' ? 'AI 视觉 + 本地规则' : '纯本地规则');
    $('detailAiMode').classList.toggle('mint', trade.ai_status === 'VERIFIED');
    const path = safeImagePath(trade.local_image_path);
    $('imageEmpty').hidden = Boolean(path);
    $('fullImageLink').hidden = !path;
    if (path) {
      $('detailImage').src = path;
      $('fullImageLink').href = path;
    } else {
      $('detailImage').removeAttribute('src');
      $('fullImageLink').removeAttribute('href');
    }
    const originalUrl = safeTradingViewUrl(trade.tv_url);
    $('originalLink').hidden = !originalUrl;
    if (originalUrl) $('originalLink').href = originalUrl;
    else $('originalLink').removeAttribute('href');
    setText('snapshotCaption', path?.includes('demo') ? '模拟演示图 · 非真实 TradingView 交易截图' : '点击图片，在新窗口查看高清原图');
    $('detailPlanPenalty').hidden=!trade.plan_violation_tags;
    setText('detailPlanPenalty',trade.plan_violation_tags ? `盘前门禁 −${trade.plan_penalty_points} 分 · ${trade.plan_violation_tags}（保存时留痕，重新评分不重复扣分）` : '');
    const minutes = trade.time_since_last_loss_mins;
    const cooldown = minutes !== null && minutes !== undefined && Number(minutes) < 15;
    $('cooldownNote').classList.toggle('alert', cooldown);
    setText('cooldownNote', minutes === null || minutes === undefined ? '本笔之前暂无亏损记录。守住模型，继续积累正确执行。' : cooldown ? `↯ 距上一笔亏损仅 ${minutes} 分钟，触发 15 分钟冷静期防火墙，自动扣 50 分。` : `距上一笔亏损 ${minutes} 分钟。本笔盈亏不参与执行力评分。`);
    const form = $('detailForm');
    form.elements.id.value = trade.id;
    const snapshot=trade.model_snapshot;
    const rules=snapshot?.rules || fields.map((id,index)=>({id,label:`历史检查项 ${index+1}`,description:'保留原记录的自评标准与 25 分权重。',weight:25}));
    $('detailModelName').toggleAttribute('data-i18n-skip',Boolean(snapshot));
    $('detailModelDescription').toggleAttribute('data-i18n-skip',Boolean(snapshot?.description));
    setText('detailModelName',snapshot?.name || '历史模型记录');
    setText('detailModelVersion',snapshot ? `版本 ${snapshot.version} · 已保存快照` : '沿用历史评分');
    setText('detailModelDescription',snapshot?.description || '此记录早于模型库。新交易请从模型库选择自己的 Setup。');
    window.JournalModelExamples?.render($('detailModelExamples'),snapshot?.reference_images||[],{title:snapshot?.name||''});
    renderReviewRules($('detailModelRules'),rules,snapshot ? trade.self_checks : trade,!snapshot);

    form.elements.emotion_tag.value = trade.self_emotion_tag || trade.emotion_tag || 'CALM';
    renderDetailPrivacy();
    const derivedInfo = emotions[trade.emotion_tag];
    setText('derivedEmotion', trade.emotion_tag !== form.elements.emotion_tag.value ? `系统判定：${derivedInfo ? derivedInfo[0] : trade.emotion_tag}` : '');
    let checks = trade.ai_checks;
    if (typeof checks === 'string') { try { checks = JSON.parse(checks); } catch { checks = null; } }
    $('aiChecks').replaceChildren();
    if (trade.ai_status === 'VERIFIED' && checks && typeof checks === 'object') {
      rules.forEach((rule) => {
        const result = checks[rule.id];
        const labels = { PASS: ['已确认', 'pass'], FAIL: ['图示不支持 · 评分已否决', 'fail'], UNKNOWN: ['截图不足以判断', 'unknown'] };
        const verdict = labels[result] || labels.UNKNOWN;
        const line = element('div', 'ai-check-line');
        line.append(element('span', '', rule.label), element('strong', verdict[1], verdict[0]));
        $('aiChecks').append(line);
      });
    }
    $('detailError').hidden = true;
    window.dispatchEvent(new CustomEvent('journal-trade-detail', {detail:{trade}}));
  }

  function openDetail(id) {
    const trade = state.data?.trades.find((item) => String(item.id) === String(id));
    if (!trade) return;
    if(trade.audit_status==='pending'){openPendingAudit(trade);return;}
    detailLastFocus = document.activeElement;
    fillDetail(trade);
    showDialog('detailDialog');
  }

  function planLink(date,review=false) {return `session_plan.php?date=${encodeURIComponent(date)}${review?'#postReview':''}`;}
  function renderDashboardRisk() {
    const target=$('dashboardRisk'),day=state.data?.session_today;if(!target||!day)return;
    const {plan,risk}=day;
    target.className='dashboard-risk '+(risk.triggered?'risk-triggered':risk.locked?'risk-normal':'risk-unplanned');
    const content=element('div','risk-banner-content');
    if(risk.triggered) {
      content.append(element('strong','','🛑 风控红线熔断已触发 — 强制进入冷静期'));
      const reasons=element('ul');risk.reasons.forEach(reason=>reasons.append(element('li','',reason)));content.append(reasons);
    } else if(risk.locked) {
      content.append(element('p','',`🟢 今日交易计划已锁定 · HTF Bias: ${plan.htf_bias} · 今日开单额度: ${risk.trade_count}/${risk.max_trades_limit} 笔 · 亏损缓冲剩余: ${Number(risk.loss_remaining_r).toFixed(2)}R`));
    } else content.append(element('p','','🟡 今日盘前计划尚未锁定 · 点击前往设定今日 Bias 与风控红线'));
    const link=element('a','button button-ghost',risk.triggered?'前往盘后复盘 ↗':risk.locked?'查看今日计划 ↗':'设定今日计划 ↗');link.href=planLink(day.date,risk.triggered);
    target.replaceChildren(content,link);
  }
  async function loadImportPlan() {
    if(state.pendingAuditId){renderCapturedPlanGate();return;}
    const date=$('importForm').elements.trade_time.value.slice(0,10),sequence=++planLoadSequence;
    if(!/^\d{4}-\d{2}-\d{2}$/.test(date))return;
    importPlanState=null;setText('tradePlanGate','正在读取交易日期的盘前计划…');$('tradePlanGate').className='trade-plan-gate';$('tradePlanLimitWarning').hidden=true;$('tradePlanAlignment').hidden=true;
    try {
      const day=await request(`api.php?action=session_plan&date=${encodeURIComponent(date)}`);
      if(sequence!==planLoadSequence)return;importPlanState=day;renderImportPlan(true);
    } catch(error) {if(sequence===planLoadSequence){setText('tradePlanGate','计划状态暂未读取。保存时将由后端核实计划与风控规则。');$('tradePlanGate').className='trade-plan-gate gate-unplanned';}}
  }
  function renderImportPlan(resetAlignment=false) {
    if(!importPlanState)return;
    const {plan,risk,date}=importPlanState,locked=Boolean(plan?.is_locked),banner=$('tradePlanGate');
    banner.className='trade-plan-gate '+(locked?'gate-locked':'gate-unplanned');
    $('tradePlanAlignment').hidden=!locked;
    const aligned=$('importForm').elements.aligned_with_bias;
    if(locked) {
      banner.replaceChildren(element('strong','',`${date} 计划已锁定 · HTF Bias: ${plan.htf_bias}`),element('p','',`关注品种: ${plan.watchlist_pairs} · 流动性目标: ${plan.liquidity_targets}`));
      const direction=$('importForm').elements.direction.value;
      const opposite=(plan.htf_bias==='Bullish'&&direction==='SELL')||(plan.htf_bias==='Bearish'&&direction==='BUY');
      if(resetAlignment)aligned.checked=!opposite;
      setText('tradePlanDirectionHint',opposite?'当前方向与盘前 Bias 相反，保存将扣 10 分。':'不顺应计划时请如实取消勾选。');
      const breach=risk.trade_count>=plan.max_trades_limit||risk.total_r<=plan.max_daily_loss_r;
      $('tradePlanLimitWarning').hidden=!breach;
      setText('tradePlanLimitWarning',breach?`⚠️ ${date} 已有 ${risk.trade_count}/${plan.max_trades_limit} 笔，累计 ${rText(risk.total_r)} / 红线 ${rText(plan.max_daily_loss_r)}。已触及风控限制，继续录入将额外扣 15 分。`:'');
    } else {
      const link=element('a','','前往锁定计划 ↗');link.href=planLink(date);
      banner.replaceChildren(element('strong','',`⚠️ ${date} 尚未锁定盘前交易计划！无计划开单将自动扣除 15 分执行力惩罚分`),link);
      $('tradePlanLimitWarning').hidden=true;aligned.checked=true;
    }
  }

  function pendingTradeCard(trade) {
    const card=element('article','trade-card pending-card');
    const cover=element('div','trade-cover pending-cover');cover.append(element('span','pending-chart-icon','▧'),element('strong','','待粘贴 TradingView 快照'),element('span','pending-label','待复盘'));
    const body=element('div','trade-card-body');const title=element('div','trade-card-title');title.append(element('strong','',trade.symbol),element('span',trade.direction==='BUY'?'mint':'result-negative',trade.direction));
    body.append(title,element('p','trade-card-time',`${trade.import_source==='ctrader'?'cTrader':'MT5'} · #${trade.external_ticket_id}`),element('p','trade-card-time',`开 ${trade.open_time||trade.trade_time}`),element('p','trade-card-time',`平 ${trade.close_time||'—'}`),element('strong',resultClass(trade.r_multiple),rText(trade.r_multiple)),element('p','pending-plan-status',trade.session_plan_id?'已自动关联盘前计划':'未匹配锁定计划'));
    if(trade.plan_violation_tags){const tags=element('div','trade-plan-tags');String(trade.plan_violation_tags).split('；').forEach(tag=>tags.append(element('span','plan-violation-tag',tag)));body.append(tags);}
    const button=element('button','button button-primary pending-audit-action','补充复盘 & 打分');button.type='button';button.addEventListener('click',()=>openPendingAudit(trade));body.append(button);card.append(cover,body);return card;
  }
  function renderPendingQueues() {
    if(!state.data)return;
    const pending=state.data.trades.filter(t=>t.audit_status==='pending');
    if($('dashboardPending')){const link=$('dashboardPending');link.hidden=!pending.length;link.replaceChildren(element('span','',`📋 共有 ${pending.length} 笔导入订单待补充截图与 SOP 复盘 · 前往处理`));}
    if($('pendingAuditQueue')){
      $('pendingAuditQueue').hidden=!pending.length;setText('pendingQueueCount',pending.length);setText('pendingFilterCount',pending.length);
      $('pendingAuditCards').replaceChildren(...pending.map(pendingTradeCard));
      document.querySelectorAll('[data-audit-filter]').forEach(button=>{const on=button.dataset.auditFilter===state.auditFilter;button.classList.toggle('active',on);button.setAttribute('aria-pressed',String(on));});
    }
  }
  function initializeImportMental(trade=null) {
    const form=$('importForm');
    importPostMentalOriginal=String(trade?.post_trade_notes||'');
    form.elements.post_trade_emotion.value=trade?.post_trade_emotion||'';
    form.elements.post_trade_notes.value=maskDollarAmounts(importPostMentalOriginal);
    form.elements.post_trade_notes.readOnly=form.elements.post_trade_notes.value!==importPostMentalOriginal;
    $('importPostMentalPrivacy').hidden=!form.elements.post_trade_notes.readOnly;
  }
  function setImportAuditMode(trade) {
    const wasPending=state.pendingAuditId!==null;
    if(trade||wasPending){$('importForm').reset();renderedModelKey='';}
    state.pendingAuditId=trade?.id??null;
    const form=$('importForm');
    if(trade||wasPending)initializeImportMental(trade);
    ['symbol','trade_time','r_multiple'].forEach(key=>form.elements[key].readOnly=Boolean(trade));
    form.elements.direction.disabled=Boolean(trade);
    $('pendingAuditInfo').hidden=!trade;
    setText('importTitle',trade?'补充复盘 & 打分':'记录一笔真实的执行');
    setText('importSubmit',trade?'补充复盘 & 打分':'归档截图并评分 ↗');
    if(trade){
      form.elements.symbol.value=trade.symbol;form.elements.direction.value=trade.direction;form.elements.trade_time.value=(trade.open_time||trade.trade_time).replace(' ','T');form.elements.r_multiple.value=trade.r_multiple;
      form.elements.notes.value=maskDollarAmounts(trade.notes||'');
      $('pendingAuditInfo').replaceChildren(element('strong','',`${trade.import_source==='ctrader'?'cTrader':'MT5'} · #${trade.external_ticket_id} · ${trade.symbol} ${trade.direction} · ${rText(trade.r_multiple)}`),element('p','',`开仓 ${trade.open_time||trade.trade_time} · 平仓 ${trade.close_time||'—'}`),element('p','',`开仓价 ${trade.entry_price??'—'} · 平仓价 ${trade.close_price??'—'} · 账单基础数据保持不变`));
    }
    renderImportSource();renderImportModel();
  }
  function renderCapturedPlanGate() {
    const trade=state.data?.trades.find(t=>t.id===state.pendingAuditId);if(!trade)return;
    $('tradePlanAlignment').hidden=true;$('tradePlanLimitWarning').hidden=true;
    $('tradePlanGate').className='trade-plan-gate '+(trade.session_plan_id?'gate-locked':'gate-unplanned');
    $('tradePlanGate').replaceChildren(element('strong','',trade.session_plan_id?'已保留导入时关联的盘前计划':'导入时未匹配锁定计划'),element('p','',trade.plan_violation_tags||'导入时无计划违规扣分'),element('small','','完成复盘会保留已记录的计划扣分，不会重复扣除。'));
  }
  function openPendingAudit(trade) {
    importLastFocus=document.activeElement;setImportAuditMode(trade);$('importError').hidden=true;showDialog('importDialog');renderCapturedPlanGate();loadImportModels();
  }

  function renderReviewRules(container,rules,self={},legacy=false) {
    container.replaceChildren(...rules.map((rule,index)=>{
      const label=element('label','check-card');
      const input=element('input');input.type='checkbox';input.dataset.reviewRule=rule.id;
      if(legacy)input.name=rule.id;
      input.checked=Number(self?.[rule.id])===1;
      const text=element('span');text.append(element('strong','',`${String(index+1).padStart(2,'0')} · ${rule.label}`));
      if(rule.description)text.append(element('small','',rule.description));
      label.append(input,element('span','custom-check'),text,element('em','',`${rule.weight} 分`));return label;
    }));
  }
  function readReviewRules(container) {
    return Object.fromEntries([...container.querySelectorAll('[data-review-rule]')].map(input=>[input.dataset.reviewRule,input.checked?1:0]));
  }
  function renderImportModel() {
    const model=importModels.find(item=>String(item.id)===$('importModel').value);
    const key=model ? `${model.id}:${model.version}` : '';
    const checks=key===renderedModelKey ? readReviewRules($('importModelRules')) : {};
    renderedModelKey=key;
    $('importForm').elements.model_version.value=model?.version || '';
    $('importModelDescription').toggleAttribute('data-i18n-skip',Boolean(model?.description));
    setText('importModelDescription',model?.description || (model ? '按下列模型标准逐项自评；AI 将结合图表逐项核查。' : '选择已保存的 Setup，AI 只按该模型的标准审图。'));
    window.JournalModelExamples?.render($('importModelExamples'),model?.reference_images||[],{title:model?.name||''});
    setText('importModelVersion',model ? `${model.name} · v${model.version} · 权重合计 100 分` : '请先选择模型');
    renderReviewRules($('importModelRules'),model?.rules||[],checks);
  }
  async function loadImportModels() {
    const sequence=++modelLoadSequence;
    const selected=$('importModel').value;
    $('importModel').disabled=true;
    try {
      const data=await request('api.php?action=models');
      if(sequence!==modelLoadSequence)return;
      importModels=data.models.filter(model=>Number(model.is_active)===1);
      $('importModel').replaceChildren(element('option','',importModels.length?'请选择本次评估的模型':'请先在模型库创建 Setup'));
      $('importModel').firstChild.value='';
      importModels.forEach(model=>{const option=element('option','',`${model.name} · v${model.version}`);option.value=model.id;$('importModel').append(option);});
      if(importModels.some(model=>String(model.id)===selected))$('importModel').value=selected;
      $('importModelEmpty').hidden=Boolean(importModels.length);
      renderImportModel();
    } catch(error) {
      if(sequence===modelLoadSequence){setText('importError',error.message);$('importError').hidden=false;}
    } finally {if(sequence===modelLoadSequence)$('importModel').disabled=false;}
  }
  function renderImportSource() {
    const form=$('importForm');const upload=form.elements.source_type.value==='UPLOAD';
    $('linkSourceField').hidden=upload;$('uploadSourceField').hidden=!upload;
    form.elements.tv_url.disabled=upload;form.elements.tv_url.required=!upload;
    form.elements.screenshot.disabled=!upload;form.elements.screenshot.required=upload;
  }
  function formPayload(form) {
    const data = Object.fromEntries(new FormData(form));
    delete data.screenshot;
    data.language=window.JournalI18n?.getLanguage()||'zh-CN';
    if ('net_pnl' in data && data.net_pnl === '') data.net_pnl = null;
    if (form === $('detailForm')) {
      data.notes = state.detailDraftNotes;
      if(state.activeTrade?.model_snapshot)data.self_checks=readReviewRules($('detailModelRules'));
      else fields.forEach(key=>{data[key]=form.elements[key].checked?1:0;});
    } else {
      if(form.elements.post_trade_notes.readOnly)data.post_trade_notes=importPostMentalOriginal;
      if(state.pendingAuditId)data.id=state.pendingAuditId;
      data.aligned_with_bias=$('importForm').elements.aligned_with_bias.checked?1:0;
      data.self_checks=readReviewRules($('importModelRules'));
      if(data.source_type==='UPLOAD') {
        const multipart=new FormData();
        Object.entries(data).forEach(([key,value])=>multipart.append(key,key==='self_checks'?JSON.stringify(value):value??''));
        multipart.append('screenshot',form.elements.screenshot.files[0]);return multipart;
      }
    }
    return data;
  }

  $('editUnmaskedNotes').addEventListener('click', () => {
    state.detailDraftNotes=maskDollarAmounts(state.detailDraftNotes);
    renderDetailPrivacy();
    $('detailForm').elements.notes.focus();
  });
  $('detailForm').elements.notes.addEventListener('input', (event) => {
    if (event.target.readOnly) return;
    state.detailDraftNotes = event.target.value;
    if (state.masked && maskDollarAmounts(state.detailDraftNotes) !== state.detailDraftNotes) renderDetailPrivacy();
  });

  document.querySelectorAll('[data-audit-filter]').forEach(button=>button.addEventListener('click',()=>{state.auditFilter=button.dataset.auditFilter;renderTrades();renderPendingQueues();}));
  window.addEventListener('trades-imported',()=>{loadDashboard().catch(()=>{});});
  window.addEventListener('journal-trade-detail-request',()=>{
    if(state.activeTrade&&$('detailDialog').open)window.dispatchEvent(new CustomEvent('journal-trade-detail',{detail:{trade:state.activeTrade}}));
  });
  window.addEventListener('journal-exit-review-saved',event=>{
    const trade=event.detail?.trade;if(!trade)return;const fields={};for(const key of ['close_time','trade_close_ts','exit_reason','planned_r','mfe_r','mae_r'])fields[key]=trade[key]??null;
    const row=state.data?.trades.find(item=>String(item.id)===String(trade.id));if(row)Object.assign(row,fields);
    if(String(state.activeTrade?.id)===String(trade.id))Object.assign(state.activeTrade,fields);
    window.dispatchEvent(new CustomEvent('journal-analysis-refresh'));
  });
  window.addEventListener('journal-analysis-refresh',()=>{if(state.data){renderDashboard();}});
  window.addEventListener('journal-post-trade-mental-saved',event=>{
    const trade=event.detail?.trade;if(!trade)return;
    const fields={post_trade_emotion:trade.post_trade_emotion??null,post_trade_notes:trade.post_trade_notes??''};
    const row=state.data?.trades.find(item=>String(item.id)===String(trade.id));if(row)Object.assign(row,fields);
    if(String(state.activeTrade?.id)===String(trade.id))Object.assign(state.activeTrade,fields);
    window.dispatchEvent(new CustomEvent('journal-analysis-refresh'));
  });
  $('importForm').elements.post_trade_notes.addEventListener('input',event=>{
    if(event.target.readOnly)return;const raw=event.target.value,masked=maskDollarAmounts(raw);
    if(masked!==raw){importPostMentalOriginal=raw;event.target.value=masked;event.target.readOnly=true;$('importPostMentalPrivacy').hidden=false;}
  });
  $('rewriteImportPostMental').addEventListener('click',()=>{
    const field=$('importForm').elements.post_trade_notes;importPostMentalOriginal=maskDollarAmounts(importPostMentalOriginal||field.value);field.value=importPostMentalOriginal;field.readOnly=false;$('importPostMentalPrivacy').hidden=true;field.focus();
  });

  window.addEventListener('journal-language-changed',()=>{renderDetailPrivacy();if(state.data){renderCharts();window.JournalAnalytics?.render(state.data,true);}});
  $('searchInput')?.addEventListener('input', renderTrades);
  $('emotionFilter')?.addEventListener('change', renderTrades);
  $('retryLoad').addEventListener('click', () => { loadDashboard().catch(() => {}); });
  $('openImportGallery')?.addEventListener('click', () => $('openImport').click());
  $('openImport')?.addEventListener('click', () => {
    importLastFocus = document.activeElement;
    setImportAuditMode(null);
    $('importError').hidden = true;
    showDialog('importDialog');
    renderImportSource();
    loadImportModels();
    loadImportPlan();
  });
  let planDateTimer;
  $('importForm').elements.trade_time.addEventListener('input',()=>{clearTimeout(planDateTimer);planDateTimer=setTimeout(loadImportPlan,200);});
  $('importForm').elements.trade_time.addEventListener('change',loadImportPlan);
  $('importForm').elements.direction.addEventListener('change',()=>renderImportPlan(true));
  window.addEventListener('session-plan-saved',()=>{if($('importDialog').open)loadImportPlan();loadDashboard().catch(()=>{});});
  window.addEventListener('focus',()=>{if($('importDialog').open)loadImportPlan();});
  $('importModel').addEventListener('change',renderImportModel);
  document.querySelectorAll('input[name=source_type]').forEach(input=>input.addEventListener('change',renderImportSource));
  window.addEventListener('setup-models-changed',()=>{if($('importDialog').open)loadImportModels();});
  document.querySelectorAll('[data-close]').forEach((button) => button.addEventListener('click', () => closeDialog(button.dataset.close)));
  ['importDialog', 'detailDialog'].forEach((id) => {
    $(id).addEventListener('click', (event) => {
      if (event.target !== $(id)) return;
      const rect = $(id).getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) closeDialog(id);
    });
    $(id).addEventListener('close', () => {
      if (!document.querySelector('dialog[open]')) document.body.classList.remove('modal-open');
      const returnFocus = id === 'detailDialog' ? detailLastFocus : importLastFocus;
      if (returnFocus?.isConnected) returnFocus.focus();
    });
  });

  $('detailImage').addEventListener('error', () => {
    $('fullImageLink').hidden = true;
    $('imageEmpty').hidden = false;
  });

  $('importForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = $('importSubmit');
    if (button.disabled) return;
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    $('importError').hidden = true;
    if($('importModel').disabled || !$('importModel').value){setText('importError','请先创建并选择一个交易模型。');$('importError').hidden=false;return;}
    const file=form.elements.screenshot.files[0];
    if(form.elements.source_type.value==='UPLOAD' && file?.size>12*1024*1024){setText('importError','截图最大支持 12 MB。');$('importError').hidden=false;return;}
    button.disabled = true;
    button.textContent = '正在归档与评分…';
    setText('importHint', (state.data?.mode?.configured ?? state.data?.mode?.ai_enabled) ? '正在归档图表并按所选模型核查；AI 不可用会自动完成本地评分。' : '正在归档图表并按所选模型完成本地评分。');
    try {
      const result = await request(state.pendingAuditId?'api.php?action=audit_imported':'tv_import_and_analyze.php', formPayload(form));
      window.dispatchEvent(new CustomEvent('trade-saved'));
      form.reset();
      initializeImportMental(null);
      importPlanState=null;
      renderedModelKey='';renderImportModel();renderImportSource();
      closeDialog('importDialog');
      setImportAuditMode(null);
      showToast(result.message || '交易已归档，执行力评分已完成。');
      try { await loadDashboard(); } catch { showToast('记录已保存；看板刷新失败，请点击重新连接。'); }
    } catch (error) {
      setText('importError', error.message);
      $('importError').hidden = false;
    } finally {
      button.disabled = false;
      button.textContent = state.pendingAuditId?'补充复盘 & 打分':'归档截图并评分 ↗';
      setText('importHint', '评分衡量执行过程，与这一笔盈亏无关。');
    }
  });

  $('detailForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = $('detailSubmit');
    if (button.disabled) return;
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    const id = form.elements.id.value;
    $('detailError').hidden = true;
    button.disabled = true;
    button.textContent = '正在保存并重新评分…';
    try {
      const result = await request('api.php?action=update', formPayload(form));
      if (result.trade) fillDetail(result.trade);
      window.dispatchEvent(new CustomEvent('trade-saved'));
      try {
        await loadDashboard();
        const trade = state.data?.trades.find((item) => String(item.id) === String(id));
        if (trade) fillDetail(trade);
      } catch {
        setText('detailError', '本次修改已保存，当前详情已更新；看板刷新失败，请关闭详情后点击“重新连接”，无需重复提交。');
        $('detailError').hidden = false;
        showToast('复盘已保存；看板刷新失败，请重新连接。');
        return;
      }
      showToast(result.message || '复盘已保存，所有执行力统计已更新。');
    } catch (error) {
      setText('detailError', error.message);
      $('detailError').hidden = false;
    } finally {
      button.disabled = false;
      button.textContent = '保存并重新评分';
    }
  });

  document.querySelectorAll('.nav-item').forEach((link) => {
    link.addEventListener('click', () => {
      document.querySelectorAll('.nav-item').forEach((other) => other.classList.toggle('active', other === link));
    });
  });
  $('chartLibrary')?.addEventListener('load', () => { if (state.data) { renderCharts(); window.JournalAnalytics?.render(state.data, state.masked); } });
  $('analyticsPeriod')?.addEventListener('change', () => { if (state.data) renderDashboard(); });
  $('galleryPeriod')?.addEventListener('change', () => { state.period=$('galleryPeriod').value; syncPeriodTabs(); if(state.data)renderDashboard(); });
  $('gallerySort')?.addEventListener('change', renderTrades);
  document.querySelectorAll('[data-period]').forEach(button => button.addEventListener('click', () => {
    state.period = button.dataset.period;
    if ($('galleryPeriod')) $('galleryPeriod').value=state.period;
    setText('scopeDateLabel', ({all:'所有交易记录',week:'本周',month:'本月',year:'今年'})[state.period]||'所有交易记录');
    document.querySelectorAll('[data-period]').forEach(item => { item.classList.toggle('active', item === button); item.setAttribute('aria-pressed', String(item === button)); });
    renderTrades();
  }));
  function syncPeriodTabs() {
    document.querySelectorAll('[data-period]').forEach(item=>{const active=item.dataset.period===state.period;item.classList.toggle('active',active);item.setAttribute('aria-pressed',String(active));});
  }
  function applyWorkspaceSettings(value) {
    document.body.dataset.density=value.density;
    state.period=value.defaultPeriod;
    if($('galleryPeriod')) $('galleryPeriod').value=value.defaultPeriod;
    if($('analyticsPeriod')) $('analyticsPeriod').value=value.defaultPeriod;
    syncPeriodTabs();
    setBlindMode(value.defaultBlind);
    if(state.data)renderDashboard();
  }
  function fillPreferences(value) {
    if(!$('preferencesForm'))return;
    $('prefPeriod').value=value.defaultPeriod;
    $('prefDensity').value=value.density;
  }
  $('preferencesForm')?.addEventListener('input',()=>setText('preferencesStatus','有未保存的修改'));
  $('preferencesForm')?.addEventListener('change',()=>setText('preferencesStatus','有未保存的修改'));
  $('preferencesForm')?.addEventListener('submit',event=>{
    event.preventDefault();
    try {
      workspaceSettings=window.JournalPreferences.write({...window.JournalPreferences.read(),defaultBlind:true,defaultPeriod:$('prefPeriod').value,density:$('prefDensity').value});
      applyWorkspaceSettings(workspaceSettings);
      setText('preferencesStatus','偏好已保存');showToast('偏好已保存到当前浏览器。');
    } catch { showToast('浏览器无法保存本地偏好，请检查本地存储权限。'); }
  });
  $('resetPreferences')?.addEventListener('click',()=>{fillPreferences(window.JournalPreferences.defaults);setText('preferencesStatus','默认值已恢复，保存后生效');});
  $('exportTrades')?.addEventListener('click',()=>{
    if(!state.data){showToast('请先等待本地记录加载完成。');return;}
    const trades=document.body.dataset.page==='gallery'?state.visibleTrades:(window.JournalAnalytics?.scope(state.data).trades||state.data.trades);
    const csv=window.JournalPreferences.buildCsv(trades,state.masked);
    const link=document.createElement('a');const url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8;'}));
    link.href=url;link.download=`execution-${document.body.dataset.page}-${Date.now()}.csv`;document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
    showToast('已导出当前范围的 R 倍数与执行记录。');
  });
  function setSidebar(open) {document.body.classList.toggle('sidebar-open',open);$('sidebarToggle')?.setAttribute('aria-expanded',String(open));if($('sidebarScrim'))$('sidebarScrim').hidden=!open;}
  $('sidebarToggle')?.addEventListener('click',()=>setSidebar(!document.body.classList.contains('sidebar-open')));
  $('sidebarScrim')?.addEventListener('click',()=>setSidebar(false));
  document.addEventListener('keydown',event=>{if(event.key==='Escape')setSidebar(false);});
  window.addEventListener('journal-chart-zoom-closed',()=>{if(!state.loading)loadDashboard({showError:false}).catch(()=>{});});
  if(['dashboard','analytics','gallery','weekly_review','session_plan'].includes(document.body.dataset.page)){
    window.addEventListener('focus',()=>{if(!window.JournalChartZoom?.isOpen())loadDashboard({showError:false}).catch(()=>{});});
    document.addEventListener('visibilitychange',()=>{if(!document.hidden&&!window.JournalChartZoom?.isOpen())loadDashboard({showError:false}).catch(()=>{});});
    setInterval(()=>{if(!document.hidden&&!state.loading&&!window.JournalChartZoom?.isOpen())loadDashboard({showError:false}).catch(()=>{});},30000);
  }
  fillPreferences(workspaceSettings);
  applyWorkspaceSettings(workspaceSettings);
  loadDashboard().catch(() => {});
})();
