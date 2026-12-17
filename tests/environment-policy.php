<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
if (getenv('APP_ENV')!=='test' || !getenv('BOOKME_TEST_DATABASE') || getenv('BOOKME_TEST_DATABASE')!==getenv('DB_NAME')) throw new RuntimeException('Explicit test environment required');
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'bookme-env-test-'.bin2hex(random_bytes(8));
$config=$root.DIRECTORY_SEPARATOR.'config';
mkdir($config,0700,true);
copy(__DIR__.'/../config/environment.php',$config.'/environment.php');
$checks=0;
function environment_check(bool $ok,string $message): void { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
function environment_load(array $overrides): array {
    global $config;
    $env=getenv();
    foreach ($overrides as $key=>$value) { if ($value===null) unset($env[$key]); else $env[$key]=$value; }
    $code='require $argv[1]; echo json_encode(["url"=>defined("APP_URL")?APP_URL:null,"debug"=>APP_DEBUG,"password"=>DB_PASS]);';
    $process=proc_open([PHP_BINARY,'-r',$code,$config.'/environment.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if (!is_resource($process)) throw new RuntimeException('Environment test process failed');
    fclose($pipes[0]); $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process)!==0) throw new RuntimeException('Environment child failed: '.$error);
    return json_decode($output,true,16,JSON_THROW_ON_ERROR);
}
try {
    $result=environment_load(['APP_URL'=>'http://127.0.0.1:8096','APP_DEBUG'=>'false','DB_PASS'=>'']);
    environment_check($result['url']==='http://127.0.0.1:8096','Process APP_URL must load without any dotenv or legacy configuration');
    environment_check($result['debug']===false && $result['password']==='','False process values and empty password defaults remain valid');
    file_put_contents($root.'/.env',"APP_URL=https://dotenv.example.test\nAPP_DEBUG=true\nDB_PASS=dotenv-test-password\n");
    $result=environment_load(['APP_URL'=>'http://127.0.0.1:8096','APP_DEBUG'=>'false','DB_PASS'=>'process-test-password']);
    environment_check($result['url']==='http://127.0.0.1:8096' && $result['debug']===false && $result['password']==='process-test-password','Process environment wins over dotenv');
    $result=environment_load(['APP_URL'=>null]);
    environment_check($result['url']==='https://dotenv.example.test','Dotenv URL is used when no process value exists');
    // Windows removes empty process environment entries; exercise empty dotenv values explicitly.
    file_put_contents($root.'/.env',"APP_URL=https://dotenv.example.test\nDB_PASS=\"\"\n");
    environment_check(environment_load(['DB_PASS'=>null])['password']==='','Quoted empty dotenv password remains empty');
    file_put_contents($config.'/env.php',"<?php return ['APP_URL'=>'https://legacy.example.test'];");
    environment_check(environment_load(['APP_URL'=>null])['url']==='https://dotenv.example.test','Dotenv wins over legacy configuration');
    unlink($root.'/.env');
    environment_check(environment_load(['APP_URL'=>null])['url']==='https://legacy.example.test','Legacy URL remains supported');
    unlink($config.'/env.php');
    environment_check(environment_load(['APP_URL'=>null])['url']==='','Missing URL has an explicit empty default');
    echo "PASS $checks process/dotenv/legacy environment checks\n";
} finally {
    foreach ([$root.'/.env',$config.'/env.php',$config.'/environment.php'] as $file) if (is_file($file)) unlink($file);
    rmdir($config); rmdir($root);
}
