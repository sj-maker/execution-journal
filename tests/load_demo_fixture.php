<?php
declare(strict_types=1);

/** Explicit test-only seed; the application and setup.sql never call this. */
function loadIsolatedDemoFixture(PDO $pdo): void
{
    $database=$pdo->prepare('SELECT DATABASE()');$database->execute();
    $name=$database->fetchColumn();
    if (!is_string($name) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*_tests?$/D',$name)) {
        throw new RuntimeException('Demo fixtures may only be loaded into a dedicated *_test database.');
    }
    $sql=file_get_contents(__DIR__.'/fixtures/demo_trades.sql');
    if (!is_string($sql)) throw new RuntimeException('Missing isolated demo fixture.');
    $sql=preg_replace('/^--[^\r\n]*(?:\r?\n|$)/m','',$sql);
    foreach (preg_split('/;\s*(?:\r?\n|$)/',$sql) as $statement) {
        if (trim($statement)!=='') $pdo->prepare($statement)->execute();
    }
}
