<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/functions.php';
if (APP_ENV!=='test' || getenv('BOOKME_TEST_DATABASE')!==DB_NAME) throw new RuntimeException('Disposable database required');
$data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$id=$data['id'] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$id)) throw new RuntimeException('Invalid fixture');
$pdo=Database::getConnection();
if (($argv[1] ?? '')==='setup') {
    $pdo->prepare("INSERT INTO landing_pages (id,admin_id,title,slug,blocks,status,is_default) VALUES (?,?,?,?,?,'published',0)")
        ->execute([$id,$id,'Brand story',$id,json_encode([['type'=>'text','content'=>['content'=>'Our independent business.']]])]);
} elseif (($argv[1] ?? '')==='discovery') {
    echo json_encode(array_column(Seo::pages($pdo),'path')); exit;
} elseif (($argv[1] ?? '')==='cleanup') {
    require_once __DIR__.'/../includes/media.php';
    $q=$pdo->prepare('SELECT id FROM media WHERE admin_id=?'); $q->execute([$id]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $media) MediaLibrary::delete($pdo,$media,$id);
    $pdo->prepare('DELETE c FROM cart c JOIN products p ON p.id=c.product_id WHERE p.admin_id=?')->execute([$id]);
    foreach (['stock_movements','notifications','orders','products','landing_pages'] as $table) $pdo->prepare("DELETE FROM $table WHERE admin_id=?")->execute([$id]);
} else throw new RuntimeException('Unknown action');
echo "OK\n";
