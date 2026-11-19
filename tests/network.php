<?php
declare(strict_types=1);
// Optional smoke check: downloads a public sample; never sends it to OpenAI.
require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/media.php';
foreach (['https://www.tradingview.com/x/YEc3xlVy/', 'https://s3.tradingview.com/snapshots/y/YEc3xlVy.png'] as $url) {
    try {
        $path = archiveTradingView($url);
        $info = getimagesize(APP_ROOT . '/' . $path);
        echo 'PASS: ' . $url . ' -> local PNG ' . $info[0] . 'x' . $info[1] . "\n";
        unlink(APP_ROOT . '/' . $path); // only the randomly named file created by this check
    } catch (Throwable $error) {
        fwrite(STDERR, 'FAIL: ' . $error->getMessage() . "\n");
        exit(1);
    }
}
