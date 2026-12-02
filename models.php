<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/layout.php';
pageStart('models');
?>
<section class="section-intro setup-library-intro"><div><h2>你的模型，由你定义。</h2><p>保存 S1、S2、Model 3 等交易模型；每次审单先选择模型，再让 AI 按该版本的规则核查图表。</p></div><button id="createSetupModel" class="button button-primary" type="button">＋ 创建模型</button></section>

<div class="setup-library-note"><span class="setup-note-icon" aria-hidden="true">◇</span><p>这里保存的是你自己的 Setup 定义，没有预设交易策略。交易会保留所选模型的版本快照，之后编辑模型不会改写已有复盘。</p><a href="preferences.php">AI 配置与状态 ↗</a></div>

<div class="setup-library-toolbar"><div><strong>模型库</strong><span id="setupModelCount" class="count-pill">0</span></div><div class="setup-library-filters"><label class="search-input"><span aria-hidden="true">⌕</span><input id="setupModelSearch" type="search" placeholder="搜索模型名称或说明" aria-label="搜索模型名称或说明"></label><select id="setupModelFilter" aria-label="筛选模型状态"><option value="active">可用模型</option><option value="all">全部模型（含归档）</option></select><button id="reloadSetupModels" class="button button-ghost" type="button">重新读取</button></div></div>

<div id="modelLibraryError" class="form-error" role="alert" hidden></div>
<div id="modelLibraryStatus" class="setup-library-status" role="status" aria-live="polite">正在读取本地模型…</div>
<section id="setupModelCards" class="setup-model-grid" aria-label="已保存的交易模型"><div class="setup-library-empty"><span class="loading-dot"></span><p>正在读取模型库…</p></div></section>

<dialog id="setupModelDialog" class="modal setup-model-dialog" aria-labelledby="setupModelDialogTitle">
  <div class="modal-header"><div><p class="eyebrow">YOUR SETUP, YOUR RULES</p><h2 id="setupModelDialogTitle">创建交易模型</h2></div><button id="closeSetupModel" class="icon-button" type="button" aria-label="关闭模型编辑器">×</button></div>
  <form id="modelsForm" class="setup-model-form">
    <div class="setup-model-form-top"><label class="field"><span>模型名称 <b>*</b></span><input id="setupModelName" name="name" type="text" required maxlength="80" autocomplete="off" placeholder="例如 S1、S2、Model 3"></label><div class="setup-editor-meta"><span id="setupModelVersion" class="mini-label">新模型</span><small>保存后可在新建交易中选择</small></div></div>
    <label class="field"><span>模型说明与审单指引</span><textarea id="setupModelDescription" name="description" rows="4" maxlength="12000" placeholder="用自己的话描述这个 Setup 的适用条件、触发顺序、入场要求和失效条件。AI 将结合下面的逐项标准核查。"></textarea></label>
    <section class="setup-example-editor" aria-labelledby="setupExampleHeading"><div class="setup-example-heading"><div><h3 id="setupExampleHeading">模型示例图</h3><p>上传示意图或标注截图，让这个 Setup 的形态一目了然。</p></div><label id="setupExampleUploadLabel" class="button button-ghost"><span>＋ 添加示例图</span><input id="setupExampleFiles" type="file" accept="image/png,image/jpeg,image/webp" multiple aria-label="添加模型示例图"></label><span id="setupExampleCount" class="setup-example-count">0 / 4</span></div><div id="setupExampleRows" class="setup-example-rows"></div><p id="setupExampleEmpty" class="setup-example-empty">还没有示例图，保存文字模型后也可随时补充。</p><p class="setup-example-help">最多 4 张，支持 PNG、JPEG、WebP；单次上传合计不超过 12 MB。第一张作为模型封面。</p><p id="setupExampleEditorError" class="setup-example-error" role="status" hidden></p></section>
    <div class="setup-rules-heading"><div><h3>评估标准</h3><p>1–12 项，每项设置权重，合计必须为 100 分。</p></div><div><button id="distributeRuleWeights" class="button button-ghost" type="button">平均分配</button><button id="addSetupRule" class="button button-ghost" type="button">＋ 添加标准</button></div></div>
    <div id="setupRuleRows" class="setup-rule-rows"></div>
    <div class="setup-weight-bar"><span>权重合计</span><strong id="setupWeightTotal">100 / 100</strong><small id="setupWeightHint">每一项都来自你的模型定义。</small></div>
    <div class="setup-audit-guidance"><strong>AI 会逐项给出证据</strong><p>确认、否定或无法判断。缺少图表标记时不会假装知道真实下单行为；API 不可用时仍可用你对此模型的自评完成本地评分。</p></div>
    <div id="setupModelError" class="form-error" role="alert" hidden></div>
    <div class="setup-model-actions"><span id="setupModelSaveHint">模型版本会随每笔交易一同保存。</span><button id="loadLatestSetupModel" class="button button-ghost" type="button" hidden>载入最新版本</button><button id="cancelSetupModel" class="button button-ghost" type="button">取消</button><button id="saveSetupModel" class="button button-primary" type="submit">保存模型</button></div>
  </form>
</dialog>
<?php pageEnd(); ?>
