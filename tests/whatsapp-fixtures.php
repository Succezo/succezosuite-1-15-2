<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/functions.php';
if (getenv('BOOKME_TEST_DATABASE')!==DB_NAME || APP_ENV!=='test') throw new RuntimeException('Disposable database required');
$data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$id=$data['id'] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$id)) throw new RuntimeException('Invalid fixture identity');
$pdo=Database::getConnection();
switch ($argv[1] ?? '') {
    case 'setup':
        foreach (['whatsapp_phone_id'=>'phone_id','whatsapp_app_secret'=>'secret','whatsapp_verify_token'=>'verify'] as $key=>$field) set_setting($pdo,$key,$data[$field],$id);
        $pdo->prepare("INSERT INTO chat_messages (id,admin_id,phone,direction,message,status,meta) VALUES (?,?,'919876543210','outbound','Previously accepted fixture','accepted',?)")
            ->execute([$id.'-outbound',$id,json_encode(['channel'=>'whatsapp','provider_message_id'=>'provider-'.$id])]);
        break;
    case 'phone': set_setting($pdo,'whatsapp_phone_id',$data['phone_id'],$id); break;
    case 'snapshot':
        $q=$pdo->prepare('SELECT id,admin_id,phone,direction,message,status FROM chat_messages WHERE admin_id=?'); $q->execute([$id]);
        echo json_encode($q->fetchAll()); exit;
    case 'cleanup':
        $pdo->prepare('DELETE FROM chat_messages WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM settings WHERE admin_id=?')->execute([$id]);
        break;
    default: throw new RuntimeException('Invalid action');
}
echo 'OK';
