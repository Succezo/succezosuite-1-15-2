<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/media.php';
if (APP_ENV!=='test' || getenv('BOOKME_TEST_DATABASE')!==DB_NAME || !getenv('BOOKME_TEST_MEDIA_DIR') || getenv('BOOKME_TEST_MEDIA_DIR')!==MEDIA_STORAGE_PATH) throw new RuntimeException('Isolated media/database required');
$data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$owner=$data['id'] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$owner)) throw new RuntimeException('Invalid fixture owner');
$pdo=Database::getConnection();
$q=$pdo->prepare('SELECT id FROM media WHERE admin_id=?'); $q->execute([$owner]);
foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) MediaLibrary::delete($pdo,$id,$owner);
echo 'OK';
