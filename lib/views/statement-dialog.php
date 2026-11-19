<dialog id="statementImportDialog" class="modal statement-import-modal" aria-labelledby="statementImportTitle">
  <div class="modal-header"><div><p class="eyebrow">IMPORT, THEN REVIEW</p><h2 id="statementImportTitle">导入 cTrader / MT5 账单</h2></div><button id="closeStatementImport" class="icon-button" type="button" aria-label="关闭账单导入窗口">×</button></div>
  <div class="statement-import-body">
    <div class="statement-import-intro"><span class="statement-step-number">01</span><div><h3>上传账单与设置 R 基准</h3><p>先把已平仓订单换算为净 R，再进入待复盘队列补充图表与 Setup。</p></div><span class="mini-label">R ONLY</span></div>
    <form id="statementUploadForm" class="statement-upload-form">
      <label id="statementDropzone" class="statement-dropzone"><input id="statementFile" name="statement" type="file" accept=".csv,.html,.htm,text/csv,text/html" aria-label="选择 cTrader 或 MT5 账单文件"><span class="statement-upload-symbol" aria-hidden="true">↥</span><strong>拖拽账单到这里，或点击选择文件</strong><span>CSV / HTML / HTM · 单份不超过 8 MB</span><small id="statementFileLabel">账单内容仅在本次预览中解析，不保存原文件。</small></label>
      <div class="statement-upload-settings"><label class="field"><span>当前账户 1R 基准金额</span><input id="statementRisk" name="risk_per_1r" type="number" min="0.01" max="1000000000" step="0.01" value="100" required inputmode="decimal"><small>仅此换算基准保存在当前浏览器。订单金额不会入库。</small></label><label class="field"><span>账单平台</span><select id="statementSource" name="source"><option value="auto">自动识别</option><option value="ctrader">cTrader</option><option value="mt5">MetaTrader 5</option></select></label><label class="field"><span>报表时区</span><input id="statementTimezone" name="timezone" type="text" maxlength="64" autocomplete="off" placeholder="例如 Asia/Kuala_Lumpur"><small>与账单时间一致，用于匹配正确的计划日期。</small></label><button id="parseStatement" class="button button-ghost" type="submit">解析并预览</button></div>
    </form>
    <div id="statementError" class="form-error" role="alert" hidden></div>
    <div id="statementStatus" class="statement-status" role="status" aria-live="polite">选择一份已平仓交易账单开始。</div>
    <div id="statementWarnings" class="statement-warnings" hidden></div>
    <section id="statementPreview" class="statement-preview" aria-labelledby="statementPreviewTitle" hidden>
      <div class="statement-preview-heading"><div><span class="statement-step-number">02</span><h3 id="statementPreviewTitle">入库前核对</h3><span id="statementDetectedSource" class="mini-label"></span></div><span id="statementSelectionCount">0 笔已选</span></div>
      <p class="statement-preview-note">只展示净 R。可微调单笔结果；更改 1R 基准会重新计算全部 R，并覆盖手动调整。重复订单会自动禁用。</p>
      <div class="statement-table-scroll"><table class="statement-preview-table"><thead><tr><th class="statement-selection-column"><input id="statementSelectAll" type="checkbox" aria-label="全选可导入订单"></th><th scope="col">订单号</th><th scope="col">品种</th><th scope="col">方向</th><th scope="col">开仓 / 平仓时间</th><th scope="col">计划匹配状态</th><th scope="col">净 R 结果</th></tr></thead><tbody id="statementPreviewRows"></tbody></table></div>
      <div class="statement-preview-footer"><span id="statementDuplicateCount"></span><span>入库后状态：待复盘 · 尚未评分</span></div>
    </section>
    <div id="statementImportSuccess" class="statement-import-success" role="status" hidden><strong id="statementSuccessMessage"></strong><p>订单已保存为待复盘；到交易画廊补充 TradingView 图表和模型自评。</p><a id="statementQueueLink" class="button button-ghost" href="gallery.php?audit=pending">前往待复盘队列 ↗</a></div>
    <div class="statement-import-privacy"><span aria-hidden="true">◇</span><p>Profit、Commission、Swap 等金额只用于本次 R 换算。确认导入时仅发送净 R 与订单资料，不将账单金额写入数据库。</p></div>
  </div>
  <div class="statement-import-actions"><span id="statementActionHint">导入不会自动认定 Setup 已通过。</span><button id="cancelStatementImport" class="button button-ghost" type="button">取消</button><button id="confirmStatementImport" class="button button-primary" type="button" disabled>确认导入选中订单</button></div>
</dialog>
