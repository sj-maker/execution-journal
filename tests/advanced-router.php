<?php
declare(strict_types=1);
define('DB_HOST','127.0.0.1');define('DB_PORT',33079);define('DB_NAME','execution_journal_advanced_test');
define('DB_USER','root');define('DB_PASS','');define('OPENAI_API_KEY','');
return require dirname(__DIR__).'/router.php';
