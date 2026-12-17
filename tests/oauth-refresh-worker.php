<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/oauth.php';
if (APP_ENV!=='test' || getenv('BOOKME_TEST_DATABASE')!==DB_NAME || !getenv('BOOKME_TEST_MEDIA_DIR') || getenv('BOOKME_TEST_MEDIA_DIR')!==MEDIA_STORAGE_PATH) throw new RuntimeException('Isolated database/storage required');
$mode=$argv[1] ?? ''; $owner=$argv[2] ?? ''; $provider=$argv[3] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$owner) || !in_array($provider,['google','microsoft'],true)) throw new RuntimeException('Invalid fixture context');
$pdo=Database::getConnection(); $prefix=OAuthConnections::prefix($provider);
$counter=MEDIA_STORAGE_PATH.'/oauth-refresh-'.$owner.'.json';
if ($mode==='setup') {
    $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Refresh concurrency','unused','admin')")->execute([$owner,$owner.'@example.test']);
    set_setting($pdo,$prefix.'_client_id','fixture-client',$owner); set_setting($pdo,$prefix.'_client_secret','fixture-secret',$owner);
    $service=new OAuthConnections($pdo,static fn($url,$method,$headers,$body)=>['status'=>200,'body'=>$method==='GET' ? ($provider==='google' ? ['sub'=>'fixture-subject'] : ['id'=>'fixture-subject']) : ['access_token'=>'initial-access','refresh_token'=>'initial-refresh','token_type'=>'Bearer','expires_in'=>3600]]);
    $url=$service->begin($provider,$owner)['auth_url']; parse_str(parse_url($url,PHP_URL_QUERY),$query);
    $service->finish($provider,$owner,$query['state'],'fixture-code');
    set_setting($pdo,$prefix.'_token_expires_at','1',$owner);
    echo 'OK';
} elseif ($mode==='worker') {
    echo "READY\n"; flush();
    if (trim((string)fgets(STDIN))!=='go') throw new RuntimeException('Missing concurrency barrier');
    $service=new OAuthConnections($pdo,static function($url,$method,$headers,$body) use ($counter) {
        $file=fopen($counter,'c+');
        if (!$file || !flock($file,LOCK_EX)) throw new RuntimeException('Counter unavailable');
        $count=(int)stream_get_contents($file); rewind($file); ftruncate($file,0); fwrite($file,(string)($count+1)); fflush($file); flock($file,LOCK_UN); fclose($file);
        usleep(300000);
        return ['status'=>200,'body'=>['access_token'=>'shared-refreshed-access','refresh_token'=>'rotated-once-refresh','token_type'=>'Bearer','expires_in'=>3600]];
    });
    echo $service->accessToken($provider,$owner)."\n";
} elseif ($mode==='cleanup') {
    $pdo->prepare('DELETE FROM settings WHERE admin_id=?')->execute([$owner]);
    $pdo->prepare('DELETE FROM audit_log WHERE admin_id=?')->execute([$owner]);
    $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$owner]);
    if (is_file($counter)) unlink($counter);
    echo 'OK';
} else throw new RuntimeException('Unknown command');
