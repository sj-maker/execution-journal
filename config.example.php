<?php
declare(strict_types=1);

// Copy this file to config.php. Keep your real config.php on this computer only.
defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'execution_journal');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');
defined('APP_TIMEZONE') || define('APP_TIMEZONE', 'Asia/Kuala_Lumpur');

// Optional: enable vision checks. Empty key, API errors or exhausted balance
// automatically fall back to local scoring. Images are sent to OpenAI only
// when this key is configured.
defined('OPENAI_API_KEY') || define('OPENAI_API_KEY', '');
defined('OPENAI_MODEL') || define('OPENAI_MODEL', 'gpt-4o');

defined('APP_ROOT') || define('APP_ROOT', __DIR__);
defined('UPLOAD_DIR') || define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');
defined('APP_ALLOWED_HOSTS') || define('APP_ALLOWED_HOSTS', ['localhost', '127.0.0.1', '::1', 'execution-journal.test']);
