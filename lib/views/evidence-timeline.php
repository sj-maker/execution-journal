<section id="evidenceTimeline" class="evidence-section" aria-labelledby="evidenceTitle">
  <div class="evidence-heading"><div><p class="eyebrow">TRADE EVIDENCE</p><h3 id="evidenceTitle">交易证据时间线</h3></div><span id="evidenceCount" class="mini-label">—</span></div>
  <p class="evidence-hint">按阶段补齐决策证据。标注时间由你填写，截图不足以证明的先后顺序会保留为无法判断。</p>
  <div id="evidenceStages" class="evidence-stages" role="group" aria-label="按证据阶段筛选"></div>
  <div id="evidenceMessage" class="evidence-message" role="status" hidden></div>
  <div id="evidenceError" class="form-error" role="alert" hidden></div>
  <button id="evidenceReload" class="text-button" type="button" hidden>重新读取证据</button>
  <div id="evidenceItems" class="evidence-items" aria-live="polite"></div>
  <details id="evidenceAddPanel" class="evidence-add-panel"><summary>＋ 添加阶段证据</summary>
    <form id="evidenceForm" class="evidence-form">
      <div class="form-grid"><label class="field"><span>证据阶段</span><select name="stage"><option value="PLAN">盘前计划</option><option value="ENTRY">入场执行</option><option value="MANAGEMENT">止损管理</option><option value="EXIT">离场结果</option></select></label><label class="field"><span>证据对应时间</span><input name="occurred_at" type="datetime-local" step="1" required></label></div>
      <label class="field"><span>图表来源</span><select id="evidenceSource" name="source_type"><option value="LINK">TradingView 链接</option><option value="UPLOAD">上传截图</option></select></label>
      <label id="evidenceLinkField" class="field"><span>TradingView 图表链接</span><input name="tv_url" type="url" maxlength="500" required placeholder="https://www.tradingview.com/chart/…"><small>支持公开图表 /chart/…、/x/ 快照与官方 PNG 原图</small></label>
      <label id="evidenceUploadField" class="field" hidden><span>阶段图表截图</span><input name="screenshot" type="file" accept="image/png,image/jpeg,image/webp" disabled><small>PNG、JPEG 或 WebP，最大 12 MB。</small></label>
      <label class="field"><span>当时的决定与依据</span><textarea name="notes" rows="3" maxlength="6000" placeholder="记录当时看见的结构、采取的操作，以及对应的模型标准。请使用 R 描述风险。"></textarea></label>
      <div class="evidence-form-actions"><small>证据保存在本机，原交易和评分保持独立。</small><button id="evidenceSave" class="button button-primary" type="submit">保存阶段证据</button></div>
    </form>
  </details>
  <section class="evidence-review" aria-labelledby="evidenceReviewTitle"><div class="evidence-heading"><h4 id="evidenceReviewTitle">时间线联合核查</h4><button id="evidenceReview" type="button" class="button button-ghost">核查整条时间线</button></div><p class="evidence-hint">按这笔交易保存的模型版本核查。未配置 AI 或接口失败时保留本地完整性检查；此报告不改写执行力得分。</p><p id="evidenceReviewStatus" class="evidence-review-status"></p><div id="evidenceReport" class="evidence-report" data-i18n-skip hidden></div><div id="evidenceChecks" class="evidence-checks"></div></section>
</section>
