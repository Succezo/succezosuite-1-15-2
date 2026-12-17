<?php
declare(strict_types=1);
require_once __DIR__.'/ownership.php';

final class OAuthStateFailure extends DomainException {}
final class OAuthProviderFailure extends RuntimeException {}

/** OAuth connections belong to one administrator and never authenticate an application user. */
final class OAuthConnections {
    public function __construct(private PDO $pdo,private mixed $transport=null) {}
    public static function prefix(string $provider): string {
        return match ($provider) { 'google'=>'google','microsoft'=>'ms',default=>throw new InvalidArgumentException('Unknown provider') };
    }
    public static function callback(string $provider): string {
        self::prefix($provider);
        return app_url($provider==='google' ? 'api/google/auth/callback' : 'api/microsoft/callback.php');
    }
    public static function modules(string $provider): array {
        return $provider==='google' ? [
            'mail'=>['https://www.googleapis.com/auth/gmail.send','https://www.googleapis.com/auth/gmail.readonly'],
            'calendar'=>['https://www.googleapis.com/auth/calendar'],
            'files'=>['https://www.googleapis.com/auth/drive.file'],
            'contacts'=>['https://www.googleapis.com/auth/contacts'],
        ] : [
            'mail'=>['Mail.ReadWrite','Mail.Send'],'calendar'=>['Calendars.ReadWrite'],
            'files'=>['Files.ReadWrite'],'contacts'=>['Contacts.ReadWrite'],
            'meetings'=>['OnlineMeetings.ReadWrite'],'teams'=>['Team.ReadBasic.All','ChannelMessage.Send'],
            'sharepoint'=>['Sites.Read.All'],
        ];
    }
    private static function base64url(string $bytes): string { return rtrim(strtr(base64_encode($bytes),'+/','-_'),'='); }
    private function config(string $provider,string $owner): array {
        $prefix=self::prefix($provider);
        unset($GLOBALS['bookme_settings'][$owner]);
        $settings=get_admin_settings($owner);
        $id=trim((string)($settings[$prefix.'_client_id'] ?? ''));
        $secret=(string)($settings[$prefix.'_client_secret'] ?? '');
        if ($id==='' || $secret==='') throw new DomainException('Save this business’s OAuth client credentials in Settings');
        $tenant=trim((string)($settings['ms_tenant_id'] ?? 'common')) ?: 'common';
        if ($provider==='microsoft' && !preg_match('/^[a-zA-Z0-9.-]{1,255}$/D',$tenant)) throw new InvalidArgumentException('Invalid Microsoft tenant');
        $redirect=self::callback($provider);
        $fingerprint=hash('sha256',json_encode([$id,$secret,$provider==='microsoft' ? $tenant : '',$redirect],JSON_THROW_ON_ERROR));
        return compact('prefix','id','secret','tenant','redirect','fingerprint','settings');
    }
    public function begin(string $provider,string $owner,array $modules=['mail','calendar','contacts','files']): array {
        $owner=resource_owner_id($owner);
        $config=$this->config($provider,$owner);
        if (!array_is_list($modules) || count($modules)>7) throw new InvalidArgumentException('Invalid service selection');
        $catalog=self::modules($provider);
        $scopes=$provider==='google' ? ['openid','email','profile'] : ['offline_access','User.Read'];
        foreach ($modules as $module) {
            if (!is_string($module) || !isset($catalog[$module])) throw new InvalidArgumentException('Unknown service');
            $scopes=array_merge($scopes,$catalog[$module]);
        }
        $state=self::base64url(random_bytes(32));
        $verifier=self::base64url(random_bytes(64));
        foreach ($_SESSION['oauth_pending'] ?? [] as $key=>$pending) if (($pending['expires'] ?? 0)<time()) unset($_SESSION['oauth_pending'][$key]);
        if (count($_SESSION['oauth_pending'] ?? [])>=8) array_shift($_SESSION['oauth_pending']);
        $_SESSION['oauth_pending'][$state]=['provider'=>$provider,'owner'=>$owner,'expires'=>time()+600,'verifier'=>$verifier,'fingerprint'=>$config['fingerprint'],'redirect'=>$config['redirect']];
        $params=['client_id'=>$config['id'],'redirect_uri'=>$config['redirect'],'response_type'=>'code','scope'=>implode(' ',array_unique($scopes)),'state'=>$state,'code_challenge'=>self::base64url(hash('sha256',$verifier,true)),'code_challenge_method'=>'S256'];
        if ($provider==='google') $params+=['access_type'=>'offline','prompt'=>'consent','include_granted_scopes'=>'true'];
        else $params['response_mode']='query';
        $endpoint=$provider==='google' ? 'https://accounts.google.com/o/oauth2/v2/auth' : 'https://login.microsoftonline.com/'.rawurlencode($config['tenant']).'/oauth2/v2.0/authorize';
        return ['success'=>true,'auth_url'=>$endpoint.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986)];
    }
    public function finish(string $provider,string $owner,string $state,string $code,string $error=''): array {
        $owner=resource_owner_id($owner);
        $pending=$_SESSION['oauth_pending'][$state] ?? null;
        if (!is_array($pending) || $pending['provider']!==$provider || $pending['owner']!==$owner || $pending['expires']<time() || !preg_match('/^[a-zA-Z0-9_-]{43}$/D',$state)) throw new OAuthStateFailure('Invalid or expired OAuth state');
        unset($_SESSION['oauth_pending'][$state]);
        if ($error!=='') return ['cancelled'=>true];
        if ($code==='' || strlen($code)>8192) throw new InvalidArgumentException('Authorization code is missing or invalid');
        $config=$this->config($provider,$owner);
        if (!hash_equals($pending['fingerprint'],$config['fingerprint']) || $pending['redirect']!==$config['redirect']) throw new OAuthStateFailure('OAuth configuration changed; start again');
        $fields=['grant_type'=>'authorization_code','client_id'=>$config['id'],'client_secret'=>$config['secret'],'code'=>$code,'code_verifier'=>$pending['verifier'],'redirect_uri'=>$pending['redirect']];
        $tokens=$this->tokenRequest($provider,$config,$fields);
        $profile=$this->request($provider==='google' ? 'https://openidconnect.googleapis.com/v1/userinfo' : 'https://graph.microsoft.com/v1.0/me','GET',['Authorization: Bearer '.$tokens['access_token']],null);
        $subject=$profile[$provider==='google' ? 'sub' : 'id'] ?? '';
        if (!is_string($subject) || $subject==='' || strlen($subject)>255) throw new OAuthProviderFailure('Provider did not return an account identity');
        $display=mb_substr((string)($profile['email'] ?? $profile['mail'] ?? $profile['userPrincipalName'] ?? $profile['name'] ?? $profile['displayName'] ?? $subject),0,255);
        $prefix=$config['prefix'];
        $old=$config['settings'];
        $refresh=$tokens['refresh_token'] ?? '';
        if ($refresh==='' && ($old[$prefix.'_oauth_subject'] ?? '')===$subject && ($old[$prefix.'_oauth_fingerprint'] ?? '')===$config['fingerprint']) $refresh=$old[$prefix.'_refresh_token'] ?? '';
        $this->persist($owner,$prefix,$tokens,$refresh,$config['fingerprint'],$subject,$display);
        return ['connected'=>true,'account'=>$display,'refresh_available'=>$refresh!==''];
    }
    private function tokenRequest(string $provider,array $config,array $fields): array {
        $endpoint=$provider==='google' ? 'https://oauth2.googleapis.com/token' : 'https://login.microsoftonline.com/'.rawurlencode($config['tenant']).'/oauth2/v2.0/token';
        $tokens=$this->request($endpoint,'POST',['Content-Type: application/x-www-form-urlencoded'],http_build_query($fields,'','&',PHP_QUERY_RFC3986));
        if (!is_string($tokens['access_token'] ?? null) || $tokens['access_token']==='' || preg_match('/[\r\n]/',$tokens['access_token']) || strcasecmp((string)($tokens['token_type'] ?? ''),'Bearer')!==0 || filter_var($tokens['expires_in'] ?? null,FILTER_VALIDATE_INT)===false || $tokens['expires_in']<1 || $tokens['expires_in']>2592000) throw new OAuthProviderFailure('Invalid provider token response');
        if (isset($tokens['refresh_token']) && (!is_string($tokens['refresh_token']) || $tokens['refresh_token']==='' || preg_match('/[\r\n]/',$tokens['refresh_token']))) throw new OAuthProviderFailure('Invalid provider refresh token');
        return $tokens;
    }
    private function request(string $url,string $method,array $headers,?string $body): array {
        if ($this->transport) $response=($this->transport)($url,$method,$headers,$body);
        else {
            $ch=curl_init($url);
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
            if ($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,$body);
            $raw=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_HTTP_CODE);
            if ($raw===false) throw new OAuthProviderFailure('OAuth provider unavailable');
            try { $decoded=json_decode($raw,true,64,JSON_THROW_ON_ERROR); } catch (JsonException) { throw new OAuthProviderFailure('Invalid provider response'); }
            $response=['status'=>$status,'body'=>$decoded];
        }
        if (($response['status'] ?? 0)<200 || $response['status']>=300 || !is_array($response['body'] ?? null) || isset($response['body']['error'])) throw new OAuthProviderFailure('OAuth provider rejected the request');
        return $response['body'];
    }
    private function persist(string $owner,string $prefix,array $tokens,string $refresh,string $fingerprint,string $subject,string $display): void {
        $started=!$this->pdo->inTransaction();
        if ($started) $this->pdo->beginTransaction();
        try {
            $q=$this->pdo->prepare('SELECT id FROM admins WHERE id=? AND deleted_at IS NULL FOR UPDATE'); $q->execute([$owner]);
            if (!$q->fetchColumn()) throw new ResourceNotFound('Account not found');
            foreach (['access_token'=>$tokens['access_token'],'refresh_token'=>$refresh,'token_expires_at'=>(string)(time()+(int)$tokens['expires_in']),'oauth_fingerprint'=>$fingerprint,'oauth_subject'=>$subject,'oauth_account'=>$display,'oauth_scopes'=>(string)($tokens['scope'] ?? '')] as $key=>$value) set_setting($this->pdo,$prefix.'_'.$key,$value,$owner);
            audit_log($owner,'oauth.connected',$prefix,null,['subject'=>$subject]);
            if ($started) $this->pdo->commit();
        } catch (Throwable $e) { if ($started && $this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }
    public function accessToken(string $provider,string $owner): string {
        $owner=resource_owner_id($owner);
        $started=!$this->pdo->inTransaction();
        if ($started) $this->pdo->beginTransaction();
        try {
            $q=$this->pdo->prepare('SELECT id FROM admins WHERE id=? AND deleted_at IS NULL FOR UPDATE'); $q->execute([$owner]);
            if (!$q->fetchColumn()) throw new ResourceNotFound('Account not found');
            $config=$this->config($provider,$owner); $prefix=$config['prefix']; $settings=$config['settings'];
            if (!hash_equals((string)($settings[$prefix.'_oauth_fingerprint'] ?? ''),$config['fingerprint'])) throw new DomainException('Reconnect this provider after configuring OAuth');
            $token=$settings[$prefix.'_access_token'] ?? '';
            if ($token!=='' && (int)($settings[$prefix.'_token_expires_at'] ?? 0)>time()+60) {
                if ($started) $this->pdo->commit(); return $token;
            }
            $refresh=$settings[$prefix.'_refresh_token'] ?? '';
            if ($refresh==='') throw new DomainException('Provider connection expired; reconnect');
            $tokens=$this->tokenRequest($provider,$config,['grant_type'=>'refresh_token','client_id'=>$config['id'],'client_secret'=>$config['secret'],'refresh_token'=>$refresh]);
            $tokens+=['scope'=>$settings[$prefix.'_oauth_scopes'] ?? ''];
            $this->persist($owner,$prefix,$tokens,$tokens['refresh_token'] ?? $refresh,$config['fingerprint'],$settings[$prefix.'_oauth_subject'] ?? '',$settings[$prefix.'_oauth_account'] ?? '');
            if ($started) $this->pdo->commit();
            return $tokens['access_token'];
        } catch (Throwable $e) { if ($started && $this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }
    public function disconnect(string $provider,string $owner): void {
        $owner=resource_owner_id($owner); $prefix=self::prefix($provider);
        $keys=array_map(static fn($key)=>$prefix.'_'.$key,['access_token','refresh_token','token_expires_at','oauth_fingerprint','oauth_subject','oauth_account','oauth_scopes']);
        $q=$this->pdo->prepare('DELETE FROM settings WHERE admin_id=? AND key_name IN ('.implode(',',array_fill(0,count($keys),'?')).')');
        $q->execute([$owner,...$keys]); unset($GLOBALS['bookme_settings'][$owner]);
        foreach ($_SESSION['oauth_pending'] ?? [] as $key=>$pending) if ($pending['owner']===$owner && $pending['provider']===$provider) unset($_SESSION['oauth_pending'][$key]);
        audit_log($owner,'oauth.disconnected',$prefix);
    }
    public function status(string $provider,string $owner): array {
        $owner=resource_owner_id($owner); $prefix=self::prefix($provider);
        $settings=get_admin_settings($owner);
        $saved=!empty($settings[$prefix.'_access_token']);
        $status=['state'=>'disconnected','connected'=>false,'token_saved'=>$saved,'account'=>''];
        if (!$saved) return $status;
        try { $config=$this->config($provider,$owner);
        } catch (DomainException|InvalidArgumentException) { $status['state']='configuration_required'; return $status; }
        if (empty($settings[$prefix.'_oauth_subject']) || !hash_equals((string)($settings[$prefix.'_oauth_fingerprint'] ?? ''),$config['fingerprint'])) { $status['state']='reconnect_required'; return $status; }
        if ((int)($settings[$prefix.'_token_expires_at'] ?? 0)<=time() && empty($settings[$prefix.'_refresh_token'])) { $status['state']='expired'; return $status; }
        return ['state'=>'saved','connected'=>true,'token_saved'=>true,'account'=>(string)($settings[$prefix.'_oauth_account'] ?? '')];
    }
}

function guard_integration_api(string $provider,array $readActions): void {
    require_once __DIR__.'/security_guard.php';
    guard_api();
    require_account_access($provider);
    $action=$_POST['action'] ?? $_GET['action'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='GET' && !in_array($action,$readActions,true)) { header('Allow: POST'); json_response(['error'=>'POST required'],405); }
}
