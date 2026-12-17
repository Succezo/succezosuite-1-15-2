<?php
declare(strict_types=1);
require_once __DIR__.'/oauth.php';
require_once __DIR__.'/security_guard.php';

function oauth_auth_controller(string $provider,bool $callback=false): never {
    header('Cache-Control: private, no-store');
    header('Referrer-Policy: no-referrer');
    $actor=require_auth();
    require_account_access($provider,true);
    $service=new OAuthConnections(Database::getConnection());
    try {
        if ($callback) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='GET') { header('Allow: GET'); json_response(['error'=>'GET required'],405); }
            foreach (['state','code','error'] as $field) if (isset($_GET[$field]) && !is_string($_GET[$field])) json_response(['error'=>'Invalid OAuth callback'],400);
            $result=$service->finish($provider,(string)$actor['id'],$_GET['state'] ?? '',$_GET['code'] ?? '',$_GET['error'] ?? '');
            header('Location: /admin.php?view='.$provider.'&oauth='.(!empty($result['cancelled']) ? 'cancelled' : 'connected'),true,303); exit;
        }
        guard_api();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='POST') { header('Allow: POST'); json_response(['error'=>'POST required'],405); }
        $input=get_json_input();
        $action=$input['action'] ?? $_GET['action'] ?? '';
        if ($action==='disconnect') {
            $service->disconnect($provider,(string)$actor['id']);
            if (($input['redirect'] ?? '')==='1') { header('Location: /admin.php?view='.$provider.'&oauth=disconnected',true,303); exit; }
            json_response(['success'=>true]);
        }
        if ($action!=='connect') json_response(['error'=>'Invalid action'],400);
        $modules=$input['modules'] ?? (isset($input['modules_selected']) ? [] : ['mail','calendar','contacts','files']);
        if (!is_array($modules)) throw new InvalidArgumentException('Services must be a list');
        $result=$service->begin($provider,(string)$actor['id'],$modules);
        if (($input['redirect'] ?? '')==='1') { header('Location: '.$result['auth_url'],true,303); exit; }
        json_response($result);
    } catch (OAuthStateFailure $e) { json_response(['error'=>$e->getMessage()],400);
    } catch (InvalidArgumentException $e) { json_response(['error'=>$e->getMessage()],422);
    } catch (DomainException $e) { json_response(['error'=>$e->getMessage()],409);
    } catch (OAuthProviderFailure $e) { error_log('OAuth provider request failed: '.$provider); json_response(['error'=>'Provider connection failed; start the connection again'],502);
    } catch (Throwable $e) { error_log('OAuth connection failed: '.$e->getMessage()); json_response(['error'=>'Provider connection could not be saved'],500); }
}

function integration_access_token(string $provider,string $owner): string {
    try { return (new OAuthConnections(Database::getConnection()))->accessToken($provider,$owner);
    } catch (DomainException $e) { json_response(['error'=>$e->getMessage()],409);
    } catch (Throwable $e) { error_log('OAuth token refresh failed: '.$provider); json_response(['error'=>'Provider connection unavailable'],502); }
}
