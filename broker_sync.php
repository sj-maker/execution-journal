<?php
declare(strict_types=1);
require_once __DIR__.'/lib/layout.php';
pageStart('broker_sync');
?>
<section class="analysis-panel"><div class="analysis-panel-head"><div><p class="eyebrow">BROKER IMPORT · OPTIONAL</p><h2>MT5 / cTrader 独立导入模块</h2></div><span class="badge">文件导入</span></div>
<p>手动填写交易日志是主要录入方式。此模块用于补录券商已平仓订单；导入后进入待复盘，不替代你的模型、自评和笔记。</p>
<div class="metric-grid"><article class="metric-card"><span class="metric-label">01 · 从终端导出</span><h3>已平仓账单</h3><p>支持 MT5 HTML / CSV 与 cTrader CSV。选择正确的报表时区。</p></article><article class="metric-card"><span class="metric-label">02 · 核对净 R</span><h3>预览后确认</h3><p>上传、换算和去重均需由你确认。原始账单与具体金额不写入数据库。</p></article><article class="metric-card"><span class="metric-label">03 · 手写复盘</span><h3>补充自己的判断</h3><p>到待复盘队列补充截图、模型清单、交易后感受与离场记录。</p></article></div>
<div class="analysis-filter-actions"><button id="brokerFileImport" class="button button-primary" type="button">选择账单并预览</button><a class="button button-ghost" href="gallery.php?audit=pending">前往待复盘队列</a><button id="brokerManualEntry" class="button button-ghost" type="button">手动填写交易</button></div>
</section>
<link rel="stylesheet" href="assets/mt5-sync.css?v=1">
<section id="mt5SyncPanel" class="analysis-panel mt5-panel"><div class="analysis-panel-head"><div><p class="eyebrow">MT5 · READ ONLY</p><h2>MT5 自动同步</h2></div><span id="mt5BackgroundBadge" class="badge" role="status">读取状态中</span></div>
<p>先在本机 MT5 登录账户，再检测、预览或启用后台同步。手写日志继续保留，自动导入订单进入待复盘。</p>
<div class="mt5-grid"><label class="field"><span>本机 MT5 终端</span><select id="mt5Terminal"><option value="">正在加载</option></select></label><label class="field"><span>账户号</span><input id="mt5Login" readonly placeholder="检测后显示"></label><label class="field"><span>服务器</span><input id="mt5Server" readonly placeholder="检测后显示"></label><label class="field"><span>1R 基准（账户币种）</span><input id="mt5Risk" type="number" min="0.01" max="1000000000" step="0.01" value="100"></label><label class="field"><span>首次同步开仓日期</span><input id="mt5Since" type="date" value="<?= htmlspecialchars(date('Y-m-d',strtotime('-30 days')),ENT_QUOTES,'UTF-8') ?>" max="<?= date('Y-m-d') ?>"></label><div class="field"><span>连接币种</span><strong id="mt5Currency">—</strong><small>1R 基准与账户币种一致。</small></div></div>
<div class="analysis-filter-actions"><button id="mt5Check" class="button button-ghost" type="button">检测已登录账户</button><button id="mt5Preview" class="button button-ghost" type="button" disabled>预览已平仓订单</button><button id="mt5EnableBackground" class="button button-primary" type="button" disabled>开启后台自动同步</button><button id="mt5DisableBackground" class="button button-ghost" type="button" disabled>停止后台同步</button><button id="mt5Refresh" class="button button-ghost" type="button">刷新状态</button></div>
<div id="mt5Error" class="form-error" role="alert" hidden></div><p id="mt5ConnectionStatus" class="mt5-status" role="status">尚未检测连接。</p><p id="mt5LastSync" class="mt5-status"></p><div id="mt5Warnings" class="analysis-data-note" hidden></div>
<div id="mt5PreviewPanel" hidden><h3>同步前核对</h3><div class="analysis-table-scroll"><table class="mt5-table"><thead><tr><th>订单号</th><th>品种</th><th>方向</th><th>开仓时间</th><th>平仓时间</th><th>净 R</th><th>状态</th></tr></thead><tbody id="mt5PreviewRows"></tbody></table></div><button id="mt5Import" class="button button-primary" type="button" disabled>确认同步预览订单</button></div>
<p class="analysis-data-note">后台每分钟检查一次，关闭网页后继续运行。电脑需保持开机、Windows 用户已登录，MT5 和 MySQL 可用。休眠、关机或退出 Windows 后暂停，恢复后补查历史。修改账户或 1R 基准后需重新开启后台任务。</p>
<a class="button button-ghost" href="gallery.php?audit=pending">前往待复盘队列</a></section>
<script src="assets/broker-sync.js?v=2" defer></script>
<script src="assets/mt5-sync.js?v=3" defer></script>
<?php pageEnd(); ?>
