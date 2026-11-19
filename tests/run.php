<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/journal.php';
require_once dirname(__DIR__) . '/lib/media.php';

$passed = 0;
function check(bool $condition, string $name): void
{
    global $passed;
    if (!$condition) {
        fwrite(STDERR, "FAIL: $name\n");
        exit(1);
    }
    $passed++;
}
function rejects(callable $action, string $name): void
{
    try {
        $action();
    } catch (Throwable) {
        check(true, $name);
        return;
    }
    check(false, $name);
}
$perfect = array_fill_keys(SOP_FLAGS, 1) + ['self_emotion_tag' => 'CALM'];
foreach ([-1, 0, 2.5] as $r) {
    check(scoreTrade($perfect + ['r_multiple' => $r])['score'] === 100, "Perfect SOP independent of R=$r");
}
check(scoreTrade($perfect, 8)['score'] === 50, 'Eight-minute revenge deducts 50');
check(scoreTrade($perfect, 14)['emotion'] === 'REVENGE', 'Under 15 minutes forced revenge');
check(scoreTrade($perfect, 15)['score'] === 100, 'Exactly 15 minutes no automatic penalty');
check(scoreTrade($perfect, null)['emotion'] === 'CALM', 'No prior loss does not imply revenge');
check(scoreTrade(array_replace($perfect, ['self_emotion_tag' => 'REVENGE']), 8)['score'] === 50, 'Revenge not deducted twice');
check(scoreTrade(array_replace($perfect, ['ifvg_limit_entry' => 0, 'self_emotion_tag' => 'FOMO_CHASE']))['score'] === 35, 'FOMO missing flag plus tag deducted once');
check(scoreTrade(array_replace($perfect, ['mss_be_followed' => 0, 'self_emotion_tag' => 'EARLY_BE_PANIC']))['score'] === 60, 'Early BE deducted once');
check(scoreTrade(array_replace($perfect, ['ifvg_limit_entry' => 0, 'mss_be_followed' => 0]), 8)['score'] === 0, 'Combined penalties clamp at zero');
check(scoreTrade($perfect + ['ai_checks' => ['ifvg_limit_entry' => 'FAIL']])['score'] === 35, 'AI rejection affects base and FOMO');
check(scoreTrade($perfect + ['ai_checks' => array_fill_keys(SOP_FLAGS, 'UNKNOWN')])['score'] === 100, 'Unknown evidence does not fabricate rejection');
check(scoreTrade(array_replace($perfect, ['liquidity_raided' => 0, 'ai_checks' => ['liquidity_raided' => 'PASS']]))['score'] === 75, 'AI cannot add unclaimed points');
check(scoreTrade($perfect + ['ai_checks' => json_encode(['mss_be_followed' => 'FAIL'])])['score'] === 60, 'Stored JSON checks applied');

$valid = $perfect + ['symbol' => 'NAS100', 'direction' => 'BUY', 'trade_time' => '2026-01-01T10:00', 'r_multiple' => '-1.00', 'tv_url' => 'https://www.tradingview.com/x/AbCd1234/'];
check(validateTrade($valid)['trade_time'] === '2026-01-01 10:00:00', 'Datetime-local normalized');
check(validateTrade($valid)['net_pnl'] === null, 'Optional amount remains absent');
foreach ([['direction' => 'DROP'], ['liquidity_raided' => 2], ['r_multiple' => '1e3'], ['trade_time' => '2026-02-30T10:00'], ['emotion_tag' => 'invented'], ['symbol' => "';DROP TABLE trades;"]] as $bad) {
    rejects(fn() => validateTrade(array_replace($valid, $bad)), 'Invalid field rejected: ' . key($bad));
}
foreach (['https://www.tradingview.com/x/AbCd1234/', 'https://tradingview.com/x/abc', 'https://s3.tradingview.com/snapshots/a/AbCd1234.png'] as $url) {
    check(validateTradingViewUrl($url) === $url, 'Accepted TradingView URL');
}
foreach (['http://www.tradingview.com/x/abc/', 'https://evil.test/x/abc/', 'https://tradingview.com.evil.test/x/abc/', 'https://user@www.tradingview.com/x/abc/', 'https://www.tradingview.com:8443/x/abc/', 'https://127.0.0.1/a.png', 'https://s3.tradingview.com/snapshots/a/../secret.png', 'https://s3.tradingview.com/snapshots/a/a.php', 'https://www.tradingview.com/chart/abc'] as $url) {
    rejects(fn() => validateTradingViewUrl($url), 'Disallowed URL rejected');
}
$imageUrl = 'https://s3.tradingview.com/snapshots/a/AbCd1234.png';
check(extractTvImageUrl('<html><meta content="' . $imageUrl . '" property="og:image"></html>') === $imageUrl, 'og:image regardless of attribute order');
check(extractTvImageUrl('<script>var image="' . $imageUrl . '";</script>') === $imageUrl, 'Raw S3 image fallback');
rejects(fn() => extractTvImageUrl('<meta property="og:image" content="https://127.0.0.1/private">'), 'Untrusted metadata blocked');
$json = json_encode(['checks' => array_fill_keys(SOP_FLAGS, 'UNKNOWN'), 'report' => '五项核查：截图证据不足，保留自评。']);
check(parseVisionResult($json)['status'] === 'VERIFIED', 'Valid structured report');
rejects(fn() => parseVisionResult('{"checks":{},"report":"incomplete"}'), 'Incomplete AI response rejected');
rejects(fn() => parseVisionResult('not json'), 'Non-JSON AI response rejected');
check(safeVision('uploads/not-present.png', $perfect)['analysis'] === LOCAL_ANALYSIS, 'Unavailable AI always local fallback');
echo "PASS: $passed checks. No database or OpenAI key required.\n";
