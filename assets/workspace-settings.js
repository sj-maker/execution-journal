'use strict';
window.JournalPreferences = (() => {
  const defaults = Object.freeze({defaultBlind:true, defaultPeriod:'all', density:'comfortable', default_1r_risk:100, language:'zh-CN'});
  const key = 'execution-journal:display:v1';
  function normalize(value) {
    const source = value && typeof value === 'object' ? value : {};
    return {
      // Historical browser settings must never restore the removed reveal mode.
      defaultBlind: true,
      default_1r_risk:Number.isFinite(Number(source.default_1r_risk))&&Number(source.default_1r_risk)>0&&Number(source.default_1r_risk)<=1000000000?Number(source.default_1r_risk):100,
      language:source.language==='en'?'en':'zh-CN',
      defaultPeriod: ['all','week','month','year'].includes(source.defaultPeriod) ? source.defaultPeriod : 'all',
      density: ['comfortable','compact'].includes(source.density) ? source.density : 'comfortable',
    };
  }
  function read() {
    try { return normalize(JSON.parse(window.localStorage.getItem(key))); }
    catch { return {...defaults}; }
  }
  function write(value) {
    const normalized = normalize(value);
    window.localStorage.setItem(key, JSON.stringify(normalized));
    return normalized;
  }
  const gap = '[ \\t\\u00A0\\u202F]*';
  const currencyCode = '(?:USD|EUR|GBP|JPY|CNY|RMB|MYR|RM|AUD|CAD|CHF|SGD|HKD|NZD)';
  const currencyName = '(?:人民币|人民幣|美元|美金|欧元|歐元|英镑|英鎊|日元|日圆|日圓|马币|馬幣|令吉|港元|港币|港幣|新元|元|(?:dollars?|euros?|pounds?|yen)(?![A-Za-z]))';
  const currencySymbol = '(?:(?:(?:US|HK|SG|NZ|AU|CA|A|C|S)' + gap + ')?[$€£¥￥＄])';
  const amountValue = '(?:[+\\-−]' + gap + ')?(?:(?:\\d{1,3}(?:[,. \\u00A0\\u202F]\\d{3})+|\\d+)(?:[.,]\\d+)?|[.,]\\d+)(?:' + gap + '(?:[kmb](?![A-Za-z])|万|萬|亿|億))?';
  const amount = '(?:\\(' + gap + amountValue + gap + '\\)|' + amountValue + ')';
  const currencyPrefix = '(?:' + currencySymbol + '|(?<![A-Za-z])' + currencyCode + '(?![A-Za-z])|' + currencyName + ')';
  const currencySuffix = '(?:' + currencyCode + '(?![A-Za-z])|' + currencyName + '|' + currencySymbol + ')';
  // Only explicit currency expressions are redacted; -1R, +2.5R, prices and
  // ordinary numbers remain available for execution review.
  const monetaryExpression = new RegExp('(?:[+\\-−]' + gap + ')?' + currencyPrefix + gap + amount + '(?:' + gap + currencySuffix + ')?|' + amount + gap + currencySuffix, 'gi');
  function maskDollarAmounts(value) {
    return String(value ?? '').replace(monetaryExpression, '***');
  }
  function csvCell(value) {
    let text = String(value ?? '');
    if (typeof value !== 'number' && /^[\s]*[=+@\-\t\r]/.test(text)) text = "'" + text;
    return '"' + text.replace(/"/g,'""') + '"';
  }
  function buildCsv(trades) {
    const header = ['品种','方向','开仓时间','最终R','执行分','行为标签','审单模式','复盘笔记','审计状态','订单号','来源','交易后心理状态','交易后感受笔记'];
    const rows = trades.map(t => [t.symbol,t.direction,t.trade_time,Number(t.r_multiple),t.execution_score===null?'待复盘':Number(t.execution_score),t.emotion_tag,t.ai_status,maskDollarAmounts(t.notes),t.audit_status||'audited',t.external_ticket_id||'',t.import_source||'manual',t.post_trade_emotion||'',maskDollarAmounts(t.post_trade_notes)]);
    const tr=value=>window.JournalI18n?.t(value)??value;
    return '\uFEFF' + [header.map(tr),...rows.map(row=>row.map(value=>value==='待复盘'?tr(value):value))].map(row=>row.map(csvCell).join(',')).join('\r\n');
  }
  return {defaults, normalize, read, write, maskDollarAmounts, buildCsv};
})();
