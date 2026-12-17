<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/functions.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV !== 'test') throw new RuntimeException('Disposable database required');
$data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$id=$data['id'] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$id)) throw new RuntimeException('Invalid fixture identity');
$pdo=Database::getConnection();
if (($argv[1] ?? '')==='setup') {
    $pdo->prepare("INSERT INTO pages (id,admin_id,title,slug,content,is_published,status) VALUES (?,?,'Chat fixture',?,?,1,'published')")->execute([$id.'-page',$id,$id.'-page',json_encode([['type'=>'hero','content'=>['title'=>'Chat fixture']],['type'=>'chat','content'=>['title'=>'Business chat']]])]);
    $pdo->prepare("INSERT INTO chat_sessions (id,admin_id,page_id,visitor_name) VALUES (?,?,?,'Previous visitor')")->execute([$id.'-chat',$id,$id.'-page']);
    $pdo->prepare("INSERT INTO chat_messages (id,session_id,admin_id,message,sender_type) VALUES (?,?,?,?,'visitor')")->execute([$id.'-message',$id.'-chat',$id,$id.' secret old conversation']);
} elseif (($argv[1] ?? '')==='cleanup') {
    $pdo->prepare('DELETE FROM chat_messages WHERE admin_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM chat_sessions WHERE admin_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM pages WHERE admin_id=?')->execute([$id]);
} else throw new RuntimeException('Unknown action');
echo 'OK';
