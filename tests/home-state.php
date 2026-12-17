<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
$pdo=Database::getConnection();
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Use disposable test DB');
if (($argv[1] ?? '') === 'empty') {
    $blocks=$pdo->query("SELECT blocks FROM landing_pages WHERE id='seo-home'")->fetchColumn();
    if (!$blocks) throw new RuntimeException('Run fixtures first');
    $pdo->exec("UPDATE landing_pages SET blocks='[]' WHERE id='seo-home'");
    echo $blocks;
} elseif (($argv[1] ?? '') === 'restore') {
    $blocks=stream_get_contents(STDIN); json_decode($blocks,true,512,JSON_THROW_ON_ERROR);
    $pdo->prepare("UPDATE landing_pages SET blocks=? WHERE id='seo-home'")->execute([$blocks]);
}
