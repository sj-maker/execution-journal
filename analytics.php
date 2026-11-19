<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/layout.php';
$views = ['overview'=>'总览', 'performance'=>'交易表现', 'time'=>'时间分析', 'risk'=>'风险分布', 'drawdown'=>'回撤健康', 'behaviour'=>'交易行为','exits'=>'保本与离场','psychology'=>'心理与下一笔','matrix'=>'交叉分析'];
$view = is_string($_GET['view'] ?? null) && isset($views[$_GET['view']]) ? $_GET['view'] : 'overview';
pageStart('analytics', $view);
?>
<div class="analytics-layout"><div class="analytics-main"><div class="analytics-context"><p id="analyticsDescription">按实际交易记录分析执行与结果。</p><span id="analyticsSample">正在加载</span></div>
<p id="executionSample" class="analytics-method" aria-live="polite"></p>
<nav class="analytics-tabs" aria-label="分析导航"><?php foreach ($views as $key=>$label): ?><a class="<?= $key===$view?'selected':'' ?>" href="analytics.php?view=<?= $key ?>" <?= $key===$view?'aria-current="page"':'' ?>><?= $label ?></a><?php endforeach; ?></nav>
<?php require __DIR__.'/lib/views/analysis-filters.php'; ?>
<p id="chartSampleNotice" class="chart-sample-notice" hidden></p>
<section id="analyticsContent" class="analytics-content" aria-live="polite"></section>
<p class="analytics-method">统计以已记录的开仓时间及最终 R 值为准。R 曲线是累计交易结果，不代表账户百分比收益；未提供的数据不会被推算为真实值。</p>
</div></div>
<?php pageEnd(); ?>
