<?php
declare(strict_types=1);

// Isolated integration deployment: never connect to the user's journal database.
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 33079);
define('DB_NAME', 'execution_journal_models_test');
define('DB_USER', 'root');
define('DB_PASS', '');
define('OPENAI_API_KEY', '');
define('UPLOAD_DIR', __DIR__ . '/runtime/uploads');

$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if (preg_match('~^/uploads/[a-zA-Z0-9_-]+\.png$~D', $path)) {
    $file = UPLOAD_DIR . '/' . basename($path);
    if (is_file($file)) {
        header('Content-Type: image/png');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        return true;
    }
}
// Propagate false so PHP's development server actually serves static assets.
return require dirname(__DIR__) . '/router.php';
