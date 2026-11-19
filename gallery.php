<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/layout.php';
pageStart('gallery');
?>
<div class="gallery-workspace"><section class="section-intro"><div><h2>交易记录</h2><p>本地图表存档、自评与执行报告。</p></div><span class="mini-label"><strong id="tradeCount">0</strong> 笔交易已归档</span></section>
<details id="pendingAuditQueue" class="pending-audit-queue" open hidden><summary><span>📋 待复盘专区</span><strong id="pendingQueueCount">0</strong><small>补充截图与 Setup，完成执行力评分</small></summary><div id="pendingAuditCards" class="trade-gallery pending-audit-grid"></div></details>
<div class="audit-filter-tabs" role="group" aria-label="复盘状态"><button type="button" data-audit-filter="all" class="active" aria-pressed="true">全部状态</button><button type="button" data-audit-filter="pending" aria-pressed="false">待复盘 (<span id="pendingFilterCount">0</span>)</button><button type="button" data-audit-filter="audited" aria-pressed="false">已复盘</button></div>
<div id="gallerySummary" class="gallery-summary"></div>
<div class="gallery-toolbar"><div class="period-tabs" role="group" aria-label="交易日期范围"><button class="period-tab active" data-period="all" aria-pressed="true">▦ 全部</button><button class="period-tab" data-period="week" aria-pressed="false">本周</button><button class="period-tab" data-period="month" aria-pressed="false">本月</button><button class="period-tab" data-period="year" aria-pressed="false">今年</button></div><div class="gallery-tools"><label class="search-input"><span>⌕</span><input id="searchInput" type="search" placeholder="搜索品种或笔记" aria-label="搜索品种或笔记"></label><select id="emotionFilter" aria-label="筛选交易情绪"><option value="ALL">全部情绪</option><option value="CALM">冷静执行</option><option value="FOMO_CHASE">FOMO 追单</option><option value="REVENGE">报复性交易</option><option value="EARLY_BE_PANIC">过早移保本</option><option value="BOREDOM">无聊交易</option></select><select id="gallerySort" aria-label="排序交易"><option value="newest">最新优先</option><option value="oldest">最早优先</option><option value="score">执行分最高</option></select><button id="openImportGallery" class="button button-primary" type="button">＋ 新建交易</button></div></div>
<p id="tableStatus" class="gallery-status" aria-live="polite">正在读取本地记录…</p><section id="tradeGallery" class="trade-gallery" aria-label="已记录的交易"><p class="gallery-empty">正在加载你的交易…</p></section>
<p class="gallery-footnote">截图保存在本机 · 点击卡片查看完整图表、自评和审计报告</p></div>
<?php pageEnd(); ?>
