<?php
declare(strict_types=1);

// Development server only: php -S 127.0.0.1:8000 router.php
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if (!in_array($remote, ['127.0.0.1', '::1'], true)
    || !preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::\d+)?$/D', $host)) {
    http_response_code(403);
    exit('仅允许本机访问。');
}
$scripts = ['/' => 'index.php', '/index.php' => 'index.php', '/dashboard.php' => 'dashboard.php', '/preferences.php' => 'preferences.php', '/gallery.php' => 'gallery.php', '/models.php' => 'models.php', '/session_plan.php' => 'session_plan.php', '/weekly_review.php'=>'weekly_review.php', '/broker_sync.php'=>'broker_sync.php', '/analytics.php' => 'analytics.php', '/api.php' => 'api.php', '/api/parse_statement.php'=>'api/parse_statement.php', '/api/import_trades.php'=>'api/import_trades.php', '/tv_import_and_analyze.php' => 'tv_import_and_analyze.php'];
if (isset($scripts[$path])) {
    require __DIR__ . '/' . $scripts[$path];
    return true;
}
$allowed = preg_match('~^/assets/[a-zA-Z0-9_-]+\.(css|js|svg)$~D', $path)
    || preg_match('~^/uploads/[a-zA-Z0-9_-]+\.png$~D', $path);
if ($allowed && is_file(__DIR__ . $path)) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    return false;
}
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo '资源不存在。';
return true;
