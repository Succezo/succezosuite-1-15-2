<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/security_guard.php';
require_once __DIR__.'/../includes/whatsapp-webhook.php';
header('Content-Type: application/json');
$pdo=Database::getConnection();
$action=$_GET['action'] ?? 'list';
$method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($action==='webhook_verify') {
    if ($method!=='GET') json_response(['error'=>'GET required'],405);
    if (($_GET['hub_mode'] ?? '')!=='subscribe' || !WhatsAppWebhook::challenge($pdo,(string)($_GET['hub_verify_token'] ?? ''))) json_response(['error'=>'Invalid verify token'],403);
    header('Content-Type: text/plain');
    echo (string)($_GET['hub_challenge'] ?? ''); exit;
}
if ($action==='webhook') {
    if ($method!=='POST') json_response(['error'=>'POST required'],405);
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>262144) json_response(['error'=>'Payload too large'],413);
    $raw=file_get_contents('php://input',false,null,0,262145);
    if (strlen($raw)>262144) json_response(['error'=>'Payload too large'],413);
    try { json_response(WhatsAppWebhook::receive($pdo,$raw,(string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '')));
    } catch (DomainException $e) { json_response(['error'=>'Invalid webhook credentials'],401);
    } catch (InvalidArgumentException|JsonException $e) { json_response(['error'=>'Invalid webhook payload'],400);
    } catch (Throwable $e) { error_log('WhatsApp webhook failed: '.$e->getMessage()); json_response(['error'=>'Webhook could not be stored'],503); }
}
guard_api();
$actor=require_auth();
$settings=get_admin_settings((string)$actor['id']);
if ($action==='list' && $method==='GET') {
    $q=$pdo->prepare("SELECT id,phone,direction,message,status,created_at FROM chat_messages WHERE admin_id=? AND JSON_UNQUOTE(JSON_EXTRACT(meta,'$.channel'))='whatsapp' ORDER BY created_at DESC LIMIT 100");
    $q->execute([$actor['id']]);
    json_response(['messages'=>$q->fetchAll()]);
}
if (!in_array($action,['send','send_template'],true)) json_response(['error'=>'Invalid action'],400);
if ($method!=='POST') { header('Allow: POST'); json_response(['error'=>'POST required'],405); }
check_rate_limit('wa-send:'.$actor['id'],20,60);
$data=get_json_input();
$phone=preg_replace('/[^0-9]/','',(string)($data['phone'] ?? ''));
if (!preg_match('/^[0-9]{7,15}$/D',$phone)) json_response(['error'=>'A valid international phone number is required'],422);
$token=$settings['whatsapp_access_token'] ?? $settings['wa_token'] ?? $settings['wa_meta_token'] ?? '';
$phoneId=$settings['whatsapp_phone_id'] ?? $settings['wa_phone_id'] ?? '';
$version=$settings['whatsapp_api_version'] ?? $settings['wa_meta_version'] ?? '';
if ($token==='' || !preg_match('/^[0-9]{5,30}$/D',$phoneId) || !preg_match('/^v[0-9]{1,3}\.[0-9]{1,2}$/D',$version)) json_response(['error'=>'Configure this business’s Meta token, phone ID and supported API version in Settings'],503);
$payload=['messaging_product'=>'whatsapp','to'=>$phone];
if ($action==='send') {
    $message=trim((string)($data['message'] ?? ''));
    if ($message==='' || mb_strlen($message)>4096) json_response(['error'=>'Message must contain 1–4096 characters'],422);
    $payload+=['type'=>'text','text'=>['body'=>$message]];
} else {
    $template=(string)($data['template'] ?? '');
    if (ctype_digit($template)) $template=(string)($settings['wa_template_'.$template] ?? '');
    if (!preg_match('/^[a-z][a-z0-9_]{0,511}$/D',$template)) json_response(['error'=>'An approved Meta template name is required'],422);
    $language=(string)($data['language'] ?? 'en_US');
    if (!preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/D',$language)) json_response(['error'=>'Invalid template language'],422);
    $message=$template;
    $payload+=['type'=>'template','template'=>['name'=>$template,'language'=>['code'=>$language]]];
    if (!empty($data['vars'])) {
        if (!is_array($data['vars']) || count($data['vars'])>20) json_response(['error'=>'Invalid template parameters'],422);
        $parameters=[];
        foreach ($data['vars'] as $value) {
            if (!is_scalar($value) || mb_strlen((string)$value)>1024) json_response(['error'=>'Invalid template parameter'],422);
            $parameters[]=['type'=>'text','text'=>(string)$value];
        }
        $payload['template']['components']=[['type'=>'body','parameters'=>$parameters]];
    }
}
// Provider acceptance is not a delivery receipt. Unknown outcomes must not be silently retried.
$intent=bin2hex(random_bytes(32));
$pdo->prepare("INSERT INTO chat_messages (id,admin_id,phone,direction,message,status,meta) VALUES (?,?,?,'outbound',?,'sending',?)")
    ->execute([$intent,$actor['id'],$phone,$message,json_encode(['channel'=>'whatsapp'])]);
try {
    $ch=curl_init('https://graph.facebook.com/'.$version.'/'.$phoneId.'/messages');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    $raw=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE);
    if ($raw===false) throw new RuntimeException('Unknown provider outcome');
    $response=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    $providerId=$response['messages'][0]['id'] ?? '';
    if ($code<200 || $code>=300 || !is_string($providerId) || $providerId==='') {
        $pdo->prepare("UPDATE chat_messages SET status='failed' WHERE id=? AND admin_id=?")->execute([$intent,$actor['id']]);
        json_response(['success'=>false,'error'=>'WhatsApp provider rejected the message','request_id'=>$intent],502);
    }
    $pdo->prepare("UPDATE chat_messages SET status='accepted',meta=? WHERE id=? AND admin_id=?")->execute([json_encode(['channel'=>'whatsapp','provider_message_id'=>$providerId]),$intent,$actor['id']]);
    json_response(['success'=>true,'status'=>'accepted','request_id'=>$intent]);
} catch (Throwable $e) {
    error_log('WhatsApp outcome requires reconciliation: '.$intent);
    json_response(['success'=>false,'error'=>'Provider outcome is unknown; check the request before retrying','request_id'=>$intent],502);
}
