<?php
declare(strict_types=1);
// Test deployment only; all writes stay in the dedicated test DB and fixture tree.
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 33079);
define('DB_NAME', 'execution_journal_session_test');
define('DB_USER', 'root');
define('DB_PASS', '');
define('OPENAI_API_KEY', '');
define('APP_ROOT', __DIR__ . '/runtime/session-http');
define('UPLOAD_DIR', APP_ROOT . '/uploads');
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if (preg_match('~^/uploads/[a-zA-Z0-9_-]+\.png$~D', $path) && is_file(APP_ROOT . $path)) {
    header('Content-Type: image/png');
    header('X-Content-Type-Options: nosniff');
    readfile(APP_ROOT . $path);
    return true;
}
return require dirname(__DIR__) . '/router.php';
