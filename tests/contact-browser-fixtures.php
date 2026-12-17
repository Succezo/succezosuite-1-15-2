<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/oauth.php';
require __DIR__.'/../includes/contact-imports.php';
if (APP_ENV !== 'test' || getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Disposable database required');
$owner = $argv[1] ?? ''; $provider = $argv[2] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$owner)) throw new RuntimeException('Invalid fixture owner');
$pdo = Database::getConnection();
if ($provider === 'cleanup') {
    foreach (['gmail_contacts','outlook_contacts'] as $table) $pdo->prepare("DELETE FROM `$table` WHERE admin_id=?")->execute([$owner]);
    exit;
}
$prefix = OAuthConnections::prefix($provider);
set_setting($pdo,$prefix.'_client_id','fixture-browser-client',$owner);
set_setting($pdo,$prefix.'_client_secret','fixture-browser-secret',$owner);
$oauth = new OAuthConnections($pdo,static function($url,$method) use ($provider) {
    return ['status'=>200,'body'=>$method === 'POST' ? ['access_token'=>'fixture-browser-token','refresh_token'=>'fixture-browser-refresh','expires_in'=>3600,'token_type'=>'Bearer','scope'=>$provider === 'google' ? 'https://www.googleapis.com/auth/contacts' : 'Contacts.ReadWrite'] : [$provider === 'google' ? 'sub' : 'id'=>'fixture-browser-subject','email'=>'contact-fixture@example.test']];
});
$start = $oauth->begin($provider,$owner,['contacts']);
parse_str(parse_url($start['auth_url'],PHP_URL_QUERY),$query);
$oauth->finish($provider,$owner,$query['state'],'fixture-code');
ContactImports::persist($pdo,$provider,$owner,'fixture-browser-subject',[$provider === 'google' ? ['resourceName'=>'people/browser-ssr','names'=>[['displayName'=>'Persisted Google contact']],'emailAddresses'=>[['value'=>'saved-google@example.test']]] : ['id'=>'browser-ssr','displayName'=>'Persisted Microsoft contact','emailAddresses'=>[['address'=>'saved-microsoft@example.test']]]]);
echo "OK\n";
