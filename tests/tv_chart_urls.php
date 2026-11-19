<?php
declare(strict_types=1);
// Public TradingView URL parsing regression. No trades, models or plans are created.
$network = PHP_SAPI === 'cli' && in_array('--network', $argv, true);
if ($network) {
    define('APP_ROOT', __DIR__ . '/runtime/tv-chart-urls');
    define('UPLOAD_DIR', APP_ROOT . '/uploads');
}
require_once dirname(__DIR__) . '/lib/journal.php';
require_once dirname(__DIR__) . '/lib/media.php';
$passed = 0;
function tvChartCheck(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    $passed++;
}
function tvChartReject(callable $action, string $label): void
{
    try { $action(); } catch (InvalidArgumentException|RuntimeException) { tvChartCheck(true, $label); return; }
    tvChartCheck(false, $label);
}
$idea = 'https://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/';
$original = 'https://s3.tradingview.com/v/v2PQgQ1W.png';
$og = 'https://s3.tradingview.com/v/v2PQgQ1W_big.png';
$numericIdea = 'https://www.tradingview.com/chart/NAS100/5NGTfv2n-LTF';
$numericOriginal = 'https://s3.tradingview.com/5/5NGTfv2n.png';
$numericPreview = 'https://s3.tradingview.com/5/5NGTfv2n_big.png';
tvChartCheck(validateTradingViewUrl($numericIdea) === $numericIdea, 'Accept the supplied digit-leading published-chart link without a trailing slash');
foreach ([$numericOriginal, $numericPreview, 'https://s3.tradingview.com/5/5NGTfv2n_600_400.png'] as $url) {
    tvChartCheck(validateTradingViewUrl($url, true) === $url && tradingViewPublishedImageId($url) === '5NGTfv2n', 'Accept official digit-leading image directories and preserve the chart ID');
}
foreach ([$idea, 'https://tradingview.com/chart/NAS100/v2PQgQ1W-LTF/', 'https://www.tradingview.com/chart/GBPUSD/dqa1HKEe-GBPUSD-1H-Gartley-pattern/', 'https://www.tradingview.com/x/YEc3xlVy/'] as $url) {
    tvChartCheck(validateTradingViewUrl($url) === $url, 'Accept published idea or existing snapshot URL');
}
foreach ([$original, $og, 'https://s3.tradingview.com/v/v2PQgQ1W_mid.png', 'https://s3.tradingview.com/snapshots/y/YEc3xlVy.png'] as $url) {
    tvChartCheck(validateTradingViewUrl($url, true) === $url, 'Accept official chart-image URL');
}
foreach ([
    'http://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/',
    'https://evil.test/chart/NAS100/v2PQgQ1W-LTF/',
    'https://www.tradingview.com.evil.test/chart/NAS100/v2PQgQ1W-LTF/',
    'https://user:secret@www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/',
    'https://www.tradingview.com:8443/chart/NAS100/v2PQgQ1W-LTF/',
    'https://127.0.0.1/chart/NAS100/v2PQgQ1W-LTF/',
    'https://www.tradingview.com/chart/abc',
    'https://www.tradingview.com/chart/NAS100/',
    'https://www.tradingview.com/chart/NAS100/v2PQgQ1W-LTF/../../secret',
    'https://s3.tradingview.com.evil.test/v/v2PQgQ1W.png',
    'https://s3.tradingview.com/v/../../secret.png',
    'https://s3.tradingview.com/v/%2e%2e/secret.png',
    'https://s3.tradingview.com/v/v2PQgQ1W.png.php',
    'https://s3.tradingview.com/v/v2PQgQ1W.svg',
    'https://s3.tradingview.com/snapshots/y/../secret.png',
] as $url) tvChartReject(fn()=>validateTradingViewUrl($url), 'Reject unsafe or non-shareable chart URL');
foreach ([$idea, 'https://www.tradingview.com/x/YEc3xlVy/'] as $url) {
    tvChartReject(fn()=>validateTradingViewUrl($url, true), 'Image-only download refuses HTML pages');
}
$parsed = extractTvImageUrl('<html><meta property="og:image" content="' . $og . '"></html>');
tvChartCheck(in_array($parsed, [$og, $original], true), 'Extract published chart metadata');
tvChartReject(fn()=>extractTvImageUrl('<meta property="og:image" content="https://127.0.0.1/private.png">'), 'Untrusted metadata cannot target local addresses');
$candidates = extractTvImageCandidates('<meta property="og:image" content="' . $og . '"><img src="' . $original . '">');
tvChartCheck($candidates[0] === $original && in_array($og, $candidates, true), 'Explicit original image precedes social preview');
$candidates = extractTvImageCandidates('<meta property="og:image" content="' . $og . '">', $idea);
tvChartCheck($candidates[0] === $original && in_array($og, $candidates, true), 'Published idea ID selects its original image');
tvChartCheck(extractTvImageUrl('<meta property="og:image:secure_url" content="' . $original . '">') === $original, 'Secure Open Graph image is accepted');
tvChartCheck(extractTvImageUrl('<meta name="twitter:image" content="' . $original . '">') === $original, 'Twitter metadata is accepted');
tvChartCheck(extractTvImageUrl('<meta name="twitter:image:src" content="' . $original . '">') === $original, 'Twitter src metadata is accepted');
tvChartCheck(extractTvImageUrl('<meta property="og:image" content="https://evil.test/a.png"><meta name="twitter:image" content="' . $original . '">') === $original, 'Unsafe Open Graph metadata is skipped for safe alternative');
$escaped = $original . '?a=1&amp;b=2';
tvChartCheck(extractTvImageUrl('<meta property="og:image" content="' . $escaped . '">') === $original, 'HTML-escaped metadata is accepted and canonicalized');
$unrelated = 'https://s3.tradingview.com/a/AbCd1234.png';
$candidates = extractTvImageCandidates('<meta property="og:image" content="' . $og . '"><img src="' . $unrelated . '"><img src="' . $original . '">', $idea);
tvChartCheck(!in_array($unrelated, $candidates, true), 'Unrelated embedded chart cannot replace the selected idea');
$candidates = extractTvImageCandidates('<meta property="og:image" content="' . $numericPreview . '"><img src="' . $unrelated . '">', $numericIdea);
tvChartCheck($candidates === [$numericOriginal, $numericPreview], 'Digit-leading idea selects its full-resolution original before its preview and skips unrelated images');
tvChartCheck(extractTvImageUrl('<script>{"image":"' . str_replace('/', '\\/', $numericOriginal) . '"}</script>') === $numericOriginal, 'Digit-leading images can be extracted from escaped embedded metadata');
tvChartReject(fn()=>validateTradingViewUrl('https://s3.tradingview.com/55/5NGTfv2n.png', true), 'Published-image directory remains limited to one alphanumeric character');
if ($network) {
    foreach ([[$idea, 1829, 998], [$numericIdea, 1831, 1007]] as [$url, $width, $height]) {
        $path = archiveTradingView($url);
        try {
            tvChartCheck((bool)preg_match('~^uploads/[A-Za-z0-9_-]+\.png$~D', $path), 'Archive uses a random local PNG name');
            $file = UPLOAD_DIR . '/' . basename($path);
            $size = getimagesize($file);
            tvChartCheck($size !== false && $size[2] === IMAGETYPE_PNG, 'Actual supplied link archives a PNG');
            tvChartCheck($size[0] === $width && $size[1] === $height, 'Archive retains the full original resolution for ' . basename((string)parse_url($url, PHP_URL_PATH)));
        } finally {
            if (preg_match('~^uploads/[A-Za-z0-9_-]+\.png$~D', $path)) @unlink(UPLOAD_DIR . '/' . basename($path));
        }
    }
}
echo 'PASS: ' . $passed . ' TradingView published-chart URL checks' . ($network ? ' including real download' : ' without network or database') . ".\n";
