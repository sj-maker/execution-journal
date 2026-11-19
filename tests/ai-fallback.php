<?php
declare(strict_types=1);
// Fault injection: a missing CA file guarantees the optional AI call fails locally.
// No real key is used and no image reaches OpenAI. The fallback must remain usable.
define('OPENAI_API_KEY', 'sk-intentionally-invalid-local-test');
require_once dirname(__DIR__) . '/lib/journal.php';
if (!extension_loaded('gd') || !extension_loaded('curl')) {
    fwrite(STDERR, "SKIP: GD and cURL are required for this fault-injection check.\n");
    exit(2);
}
if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0750, true);
}
$relative = 'uploads/test_' . bin2hex(random_bytes(10)) . '.png';
$fixture = imagecreatetruecolor(160, 120);
imagepng($fixture, APP_ROOT . '/' . $relative);
imagedestroy($fixture);
try {
    ini_set('curl.cainfo', APP_ROOT . '/tests/nonexistent-ca-file.pem');
    $result = safeVision($relative, array_fill_keys(SOP_FLAGS, 1));
    if ($result['status'] !== 'LOCAL' || $result['analysis'] !== LOCAL_ANALYSIS || array_unique(array_values($result['checks'])) !== ['UNKNOWN']) {
        throw new RuntimeException('AI transport failure did not return the local result.');
    }
    echo "PASS: configured key + AI transport failure silently returns local scoring.\n";
} finally {
    @unlink(APP_ROOT . '/' . $relative);
}
