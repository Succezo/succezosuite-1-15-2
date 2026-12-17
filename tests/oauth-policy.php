<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/oauth.php';
if (APP_ENV!=='test' || getenv('BOOKME_TEST_DATABASE')!==DB_NAME) throw new RuntimeException('Disposable database required');
$pdo=Database::getConnection();
$owners=['auth-test-'.bin2hex(random_bytes(8)),'auth-test-'.bin2hex(random_bytes(8))];
$checks=0; $requests=[]; $mode='connect'; $subject='provider-account-a';
function oauth_check(bool $ok,string $label): void { global $checks; if (!$ok) throw new RuntimeException($label); $checks++; }
$transport=function($url,$method,$headers,$body) use (&$requests,&$mode,&$subject) {
    $fields=[]; if ($body!==null) parse_str($body,$fields);
    $requests[]=compact('url','method','headers','fields');
    if ($mode==='failure') return ['status'=>503,'body'=>['error'=>'temporarily_unavailable']];
    if ($method==='GET') return ['status'=>200,'body'=>str_contains($url,'googleapis.com') ? ['sub'=>$subject,'email'=>$subject.'@example.test'] : ['id'=>$subject,'userPrincipalName'=>$subject.'@example.test']];
    $tokens=['access_token'=>$mode==='refresh' ? 'refreshed-access' : 'accepted-access','token_type'=>'Bearer','expires_in'=>3600,'scope'=>'fixture-granted-scope'];
    if ($mode!=='no-refresh') $tokens['refresh_token']=$mode==='refresh' ? 'rotated-refresh' : 'accepted-refresh';
    return ['status'=>200,'body'=>$tokens];
};
try {
    foreach ($owners as $owner) {
        $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'OAuth policy','unused','admin')")->execute([$owner,$owner.'@example.test']);
        foreach (['google_client_id'=>'google-fixture-id','google_client_secret'=>'google-fixture-secret','ms_client_id'=>'ms-fixture-id','ms_client_secret'=>'ms-fixture-secret','ms_tenant_id'=>'common'] as $key=>$value) set_setting($pdo,$key,$value,$owner);
    }
    [$owner,$other]=$owners;
    $service=new OAuthConnections($pdo,$transport);
    foreach (['google','microsoft'] as $provider) {
        $requests=[]; $mode='connect'; $subject='provider-account-a';
        $url=$service->begin($provider,$owner)['auth_url']; parse_str(parse_url($url,PHP_URL_QUERY),$query); $state=$query['state'];
        $bad=$service->begin($provider,$owner)['auth_url']; parse_str(parse_url($bad,PHP_URL_QUERY),$badQuery);
        $_SESSION['oauth_pending'][$badQuery['state']]['expires']=time()-1;
        try { $service->finish($provider,$owner,$badQuery['state'],'code'); throw new LogicException('Expired state accepted'); } catch (OAuthStateFailure) { $checks++; }
        oauth_check(!$requests,'Expired state makes no provider request');
        try { $service->finish($provider,$other,$state,'code'); throw new LogicException('Foreign state accepted'); } catch (OAuthStateFailure) { $checks++; }
        $result=$service->finish($provider,$owner,$state,'fixture-code');
        oauth_check($result['connected'] && $result['refresh_available'],'Provider proof persists connection');
        oauth_check(count($requests)===2 && $requests[0]['method']==='POST' && $requests[1]['method']==='GET','Exchange and account identity are both verified');
        $fields=$requests[0]['fields'];
        oauth_check($fields['code']==='fixture-code' && $fields['grant_type']==='authorization_code' && $fields['redirect_uri']===$query['redirect_uri'],'Exchange binds the saved code and redirect');
        oauth_check(rtrim(strtr(base64_encode(hash('sha256',$fields['code_verifier'],true)),'+/','-_'),'=')===$query['code_challenge'],'The actual token request proves the emitted S256 challenge');
        oauth_check(in_array('Authorization: Bearer accepted-access',$requests[1]['headers'],true),'Identity lookup uses the verified bearer token');
        $prefix=OAuthConnections::prefix($provider);
        $settings=get_admin_settings($owner);
        oauth_check($service->status($provider,$owner)['connected'] && !isset($service->status($provider,$owner)['access_token']),'Saved connection status is based on verified metadata without returning secrets');
        oauth_check($settings[$prefix.'_access_token']==='accepted-access' && $settings[$prefix.'_refresh_token']==='accepted-refresh' && $settings[$prefix.'_oauth_subject']===$subject,'Canonical owner settings hold tokens and identity');
        oauth_check(!isset(get_admin_settings($other)[$prefix.'_access_token']),'Other business receives no credentials');
        try { $service->finish($provider,$owner,$state,'fixture-code'); throw new LogicException('Consumed state accepted'); } catch (OAuthStateFailure) { $checks++; }
        $before=count($requests);
        oauth_check($service->accessToken($provider,$owner)==='accepted-access' && count($requests)===$before,'Unexpired access token avoids unnecessary provider refresh');
        set_setting($pdo,$prefix.'_token_expires_at',(string)(time()-60),$owner); $mode='refresh';
        oauth_check($service->accessToken($provider,$owner)==='refreshed-access','Expired token is refreshed');
        $last=$requests[count($requests)-1]['fields'];
        oauth_check($last['grant_type']==='refresh_token' && $last['refresh_token']==='accepted-refresh','Refresh uses the owner’s saved grant');
        oauth_check(get_admin_settings($owner)[$prefix.'_refresh_token']==='rotated-refresh','Rotated refresh credential is saved');
        $mode='failure';
        $next=$service->begin($provider,$owner)['auth_url']; parse_str(parse_url($next,PHP_URL_QUERY),$nextQuery);
        try { $service->finish($provider,$owner,$nextQuery['state'],'bad-code'); throw new LogicException('Provider error accepted'); } catch (OAuthProviderFailure) { $checks++; }
        oauth_check(get_admin_settings($owner)[$prefix.'_access_token']==='refreshed-access','Provider failure preserves the existing connection');
        $mode='no-refresh'; $subject='different-provider-account';
        $next=$service->begin($provider,$owner)['auth_url']; parse_str(parse_url($next,PHP_URL_QUERY),$nextQuery);
        $service->finish($provider,$owner,$nextQuery['state'],'new-account-code');
        oauth_check(get_admin_settings($owner)[$prefix.'_refresh_token']==='','A different account never inherits the prior account’s refresh credential');
        set_setting($pdo,$prefix.'_client_secret','changed-secret',$owner);
        oauth_check($service->status($provider,$owner)['state']==='reconnect_required','Changed client credentials cannot display a valid saved connection');
        try { $service->accessToken($provider,$owner); throw new LogicException('Changed client credentials accepted'); } catch (DomainException) { $checks++; }
        $service->disconnect($provider,$owner);
        oauth_check($service->status($provider,$owner)['state']==='disconnected','Disconnect produces a real disconnected status');
        oauth_check(!isset(get_admin_settings($owner)[$prefix.'_access_token']) && get_admin_settings($owner)[$prefix.'_client_id']!=='','Disconnect removes grants and retains client configuration');
    }
    echo "PASS $checks OAuth state, PKCE, identity, persistence and refresh checks\n";
} finally {
    foreach ($owners as $owner) {
        $pdo->prepare('DELETE FROM settings WHERE admin_id=?')->execute([$owner]);
        $pdo->prepare('DELETE FROM audit_log WHERE admin_id=?')->execute([$owner]);
        $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$owner]);
    }
    unset($GLOBALS['bookme_settings']);
}
