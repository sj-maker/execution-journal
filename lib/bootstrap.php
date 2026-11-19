<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
date_default_timezone_set(APP_TIMEZONE);
ini_set('display_errors', '0');

function aiConfigured(): bool
{
    return defined('OPENAI_API_KEY') && is_string(OPENAI_API_KEY) && trim(OPENAI_API_KEY) !== '';
}

/** WAMP/XAMPP on Windows may have no PEM bundle. Use the verified OS trust store. */
function curlTlsOptions(): array
{
    return PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && trim((string) ini_get('curl.cainfo')) === ''
        ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]
        : [];
}

function jsonResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function bootSession(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    $hostHeader = $_SERVER['HTTP_HOST'] ?? '';
    $host = parse_url('http://' . $hostHeader, PHP_URL_HOST);
    $host = is_string($host) ? strtolower(trim($host, '[]')) : '';
    if (!in_array($remote, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)
        || !in_array($host, APP_ALLOWED_HOSTS, true)) {
        jsonResponse(['ok' => false, 'message' => '此系统仅允许本机访问，请使用 localhost 或配置中的本地域名。'], 403);
    }
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('execution_journal_session');
        session_set_cookie_params([
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Strict',
            'path' => '/',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function csrfToken(): string
{
    return (string) ($_SESSION['csrf_token'] ?? '');
}

function db(): PDO
{
    static $connection = null;
    if ($connection === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $connection = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $stmt = $connection->prepare('SET time_zone = :zone');
        $stmt->execute(['zone' => (new DateTimeImmutable())->format('P')]);
        require_once __DIR__ . '/models.php';
        ensureModelSchema($connection);
        require_once __DIR__ . '/session_plan_schema.php';
        ensureSessionPlanSchema($connection);
        require_once __DIR__ . '/trade_import_schema.php';
        ensureTradeImportSchema($connection);
        require_once __DIR__ . '/evidence_schema.php';
        ensureEvidenceSchema($connection);
        require_once __DIR__ . '/weekly_review_schema.php';
        ensureWeeklyReviewSchema($connection);
        require_once __DIR__ . '/post_trade_mental_schema.php';
        ensurePostTradeMentalSchema($connection);
        require_once __DIR__.'/exit_review.php';
        ensureExitReviewSchema($connection);
    }
    return $connection;
}

function requestJson(int $maximum = 65536): array
{
    // Windows counts network waits against PHP's execution limit. Allow bounded
    // TradingView redirects plus the 25-second optional AI call to finish.
    @set_time_limit(260);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        jsonResponse(['ok' => false, 'message' => '此操作需要 POST 请求。'], 405);
    }
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals(csrfToken(), $token)) {
        jsonResponse(['ok' => false, 'message' => '页面验证已失效，请刷新页面后重新提交。'], 419);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close(); // 下载截图或等待 AI 时，不占用其他页面请求的会话锁。
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $maximum) {
        jsonResponse(['ok' => false, 'message' => '提交内容过长。'], 413);
    }
    $body = file_get_contents('php://input', false, null, 0, $maximum + 1);
    if (!is_string($body) || strlen($body) > $maximum) {
        throw new InvalidArgumentException('提交内容过长。');
    }
    try {
        $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new InvalidArgumentException('提交内容必须为有效的 JSON。');
    }
    if (!is_array($data) || array_is_list($data)) {
        throw new InvalidArgumentException('提交内容格式不正确。');
    }
    return $data;
}

function requestTradeInput(): array
{
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) return requestJson();
    @set_time_limit(260);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); jsonResponse(['ok'=>false,'message'=>'此操作需要 POST 请求。'],405); }
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || $token==='' || !hash_equals(csrfToken(),$token)) jsonResponse(['ok'=>false,'message'=>'页面验证已失效，请刷新后重试。'],419);
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>20*1024*1024) jsonResponse(['ok'=>false,'message'=>'上传内容超过 20 MB 请求上限。'],413);
    if (!$_POST && !$_FILES) throw new InvalidArgumentException('截图超过 PHP 上传限制，请检查 upload_max_filesize 和 post_max_size。');
    return $_POST;
}

function runJsonEndpoint(callable $callback): never
{
    try {
        bootSession();
        jsonResponse($callback());
    } catch (InvalidArgumentException $error) {
        jsonResponse(['ok' => false, 'message' => $error->getMessage()], 422);
    } catch (PDOException $error) {
        error_log('Execution Journal database failure: ' . $error->getCode());
        jsonResponse(['ok' => false, 'message' => '数据库连接或写入失败，请检查 config.php 并确认已导入 setup.sql。'], 503);
    } catch (ModelConflictException|SessionPlanLockedException $error) {
        jsonResponse(['ok' => false, 'message' => $error->getMessage()], 409);
    } catch (RuntimeException $error) {
        jsonResponse(['ok' => false, 'message' => $error->getMessage()], 400);
    } catch (Throwable $error) {
        error_log('Execution Journal request failure: ' . get_class($error));
        jsonResponse(['ok' => false, 'message' => '操作未完成，请检查 PHP 扩展及本地服务状态后重试。'], 500);
    }
}
