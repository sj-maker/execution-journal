<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/design-icons.php';

function pageStart(string $page, string $view = ''): void
{
    bootSession();
    $csrf = htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8');
    $titles = ['dashboard'=>['执行总览','Dashboard'], 'gallery'=>['交易画廊','Trade gallery'], 'analytics'=>['数据分析','Analytics'], 'preferences'=>['偏好设置','Preferences'], 'models'=>['模型库','Setup Library'], 'session_plan'=>['交易计划','Session Plan'], 'weekly_review'=>['每周复盘','Weekly Review'], 'broker_sync'=>['券商导入','Broker import']];
    [$title, $english] = $titles[$page];
    $charts = in_array($page, ['dashboard','analytics','weekly_review'], true);
    $periodId = $page === 'gallery' ? 'galleryPeriod' : 'analyticsPeriod';
    ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="<?= $csrf ?>"><meta name="app-timezone" content="<?= htmlspecialchars(APP_TIMEZONE, ENT_QUOTES, 'UTF-8') ?>"><meta name="referrer" content="no-referrer"><meta name="color-scheme" content="dark"><title><?= $title ?> · 执行力</title><link rel="stylesheet" href="assets/app.css"><link rel="stylesheet" href="assets/capitalio.css?v=4">
<link rel="stylesheet" href="assets/capitalio-theme.css?v=9"><link rel="stylesheet" href="assets/advanced-analysis.css?v=2"><script src="assets/workspace-settings.js?v=9" defer></script><script src="assets/i18n.js?v=24" defer></script><link rel="stylesheet" href="assets/statement-import.css?v=8"><script src="assets/statement-import.js?v=9" defer></script><?php if ($charts): ?><link rel="stylesheet" href="assets/analysis-charts.css?v=2"><link rel="stylesheet" href="assets/chart-zoom.css?v=1"><script src="assets/chart-zoom.js?v=1" defer></script><script src="assets/chart-presentation.js?v=2" defer></script><script src="assets/analytics-visuals.js?v=2" defer></script><script id="chartLibrary" src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js" async crossorigin="anonymous" referrerpolicy="no-referrer"></script><script src="assets/analysis-engine.js?v=2" defer></script><script src="assets/analytics.js?v=13" defer></script><?php endif; ?><script src="assets/app.js?v=16" defer></script><script src="assets/exit-review.js?v=1" defer></script><?php if ($page==='analytics'): ?><script src="assets/advanced-analysis.js?v=4" defer></script><?php endif; ?><link rel="stylesheet" href="assets/post-trade-mental.css?v=1"><script src="assets/post-trade-mental.js?v=2" defer></script><link rel="stylesheet" href="assets/evidence.css?v=3"><script src="assets/evidence.js?v=2" defer></script><?php if ($page==='weekly_review'): ?><link rel="stylesheet" href="assets/weekly-review.css?v=1"><script src="assets/weekly-review.js?v=4" defer></script><?php endif; ?><?php if ($page==='session_plan'): ?><link rel="stylesheet" href="assets/session-plan.css?v=6"><script src="assets/session-plan.js?v=12" defer></script><?php endif; ?><?php if ($page==='models'): ?><link rel="stylesheet" href="assets/models.css?v=5"><script src="assets/models.js?v=8" defer></script><?php endif; ?></head>
<body data-page="<?= $page ?>" data-view="<?= htmlspecialchars($view, ENT_QUOTES, 'UTF-8') ?>">
<button id="sidebarScrim" class="sidebar-scrim" type="button" aria-label="关闭侧边导航" hidden></button>
<aside class="sidebar" id="mainSidebar"><a class="brand" href="dashboard.php" aria-label="执行力首页"><span class="brand-mark"><?= designIcon('brand') ?></span><span>执行力<small>EXECUTION JOURNAL</small></span></a>
<nav class="primary-nav" aria-label="主导航"><div class="nav-caption">工作台 <span>WORKSPACE</span></div>
<?php foreach (['dashboard'=>'home','session_plan'=>'calendar','gallery'=>'gallery','analytics'=>'analytics','weekly_review'=>'calendar','broker_sync'=>'export'] as $key=>$icon): ?>
<a class="nav-item <?= $page === $key ? 'active' : '' ?>" href="<?= $key ?>.php" aria-label="<?= $titles[$key][0] ?>" <?= $page === $key ? 'aria-current="page"' : '' ?>><span class="nav-icon"><?= designIcon($icon) ?></span><span class="nav-text"><?= $titles[$key][0] ?></span><?php if ($key==='gallery'): ?><span id="navCount" class="nav-count">—</span><?php else: ?><span class="nav-active-dot"></span><?php endif; ?></a>
<?php endforeach; ?>
<div class="nav-caption model-caption">我的 Setup <span>SETUP LIBRARY</span></div><a class="nav-item <?= $page === 'models' ? 'active' : '' ?>" href="models.php" <?= $page === 'models' ? 'aria-current="page"' : '' ?>><span class="nav-icon"><?= designIcon('gallery') ?></span><span class="nav-text">模型库</span><span class="nav-active-dot"></span></a><p class="sidebar-model-hint">保存自己的交易模型，<br>让每次审单都有明确依据。</p></nav>
<div class="sidebar-bottom"><div class="local-status"><span class="status-dot"></span>仅本机访问</div><a class="nav-item <?= $page === 'preferences' ? 'active' : '' ?>" href="preferences.php" aria-label="偏好设置" <?= $page === 'preferences' ? 'aria-current="page"' : '' ?>><span class="nav-icon"><?= designIcon('settings') ?></span><span class="nav-text">偏好设置</span></a><div class="sidebar-account"><span class="account-avatar">我</span><div><strong>个人交易工作区</strong><span class="account-plan">LOCAL &amp; PRIVATE</span></div><span class="account-lock"><?= designIcon('shield') ?></span></div></div></aside>
<main class="workspace"><header class="topbar"><div class="topbar-heading"><button id="sidebarToggle" class="icon-button sidebar-toggle" type="button" aria-label="展开侧边导航" aria-expanded="false">☰</button><div><h1><?= $title ?><span><?= $english ?></span></h1><div class="topbar-meta"><span>更新于 <strong id="lastUpdated">—</strong></span><i></i><span>以 <strong>R</strong> 衡量执行</span><span id="modeBadge" class="badge mode-badge">读取评分模式中</span><span class="blind-toggle r-only-label" id="blindToggle" aria-label="全站仅展示 R 倍数"><span class="toggle-track"><span></span></span><span>盈亏盲盒 <strong id="blindLabel">R ONLY</strong></span></span></div></div></div>
<div class="topbar-actions"><label class="language-control"><span class="sr-only">Language</span><select id="languageSelect" aria-label="Language"><option value="zh-CN">中文</option><option value="en">English</option></select></label><?php if (!in_array($page,['preferences','models','session_plan','weekly_review','broker_sync'],true)): ?><div class="date-control"><span><?= designIcon('calendar') ?><span id="scopeDateLabel">所有交易记录</span></span><select id="<?= $periodId ?>" aria-label="统计范围"><option value="all">全部时间</option><option value="week">本周</option><option value="month">本月</option><option value="year">今年</option></select></div><button id="exportTrades" class="button button-ghost" type="button"><?= designIcon('export') ?><span>导出 CSV</span></button><?php endif; ?><button id="openStatementImport" class="button button-ghost" type="button"><?= designIcon('export') ?><span>导入账单</span></button><button id="openImport" class="button button-primary" type="button"><span>＋</span>新建交易</button></div></header>
<div class="workspace-content">
<div id="pageError" class="error-banner" role="alert" hidden><span id="pageErrorText"></span><button id="retryLoad" type="button">重新连接</button></div>
<?php
}

function pageEnd(): void
{
    $defaultTime = htmlspecialchars(date('Y-m-d\TH:i'), ENT_QUOTES, 'UTF-8');
    echo '<footer class="workspace-footer"><span>Execution Journal · 本地执行力复盘</span><span>遵循模型，让过程可以重复。</span></footer></div></main>';
    require __DIR__ . '/views/dialogs.php';
    require __DIR__ . '/views/statement-dialog.php';
    require __DIR__ . '/views/chart-zoom.php';
    echo '</body></html>';
}
