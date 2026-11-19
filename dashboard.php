<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/layout.php';
pageStart('dashboard', 'dashboard');
?>
<div class="dashboard-context"><span id="analyticsSample">正在读取本地记录</span><span id="analyticsDescription" class="sr-only">以执行过程衡量每一笔交易。</span></div>
<p id="executionSample" class="analytics-method" aria-live="polite"></p>
<a id="dashboardPending" class="pending-reminder" href="gallery.php?status=pending#pendingAuditQueue" hidden></a>
<section id="dashboardRisk" class="dashboard-risk" aria-label="今日风控状态" aria-live="polite"></section>
<?php require __DIR__ . '/lib/views/overview.php'; ?>
<section id="dashboardInsights" class="analytics-content" aria-label="执行洞察与交易日历"></section>
<section class="dashboard-recent analysis-panel"><div class="analysis-panel-head"><div><h2>最近记录的交易</h2><p>先看执行，再看结果。</p></div><a href="gallery.php" class="button button-ghost">打开交易画廊 ↗</a></div><div id="dashboardRecent" class="recent-trades"></div></section>
<?php pageEnd(); ?>
