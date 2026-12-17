<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/security_guard.php';
require_once __DIR__.'/../includes/chat.php';
header('Content-Type: application/json');
$pdo=Database::getConnection();
$method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
$parts=explode('/',trim(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),'/'));
try {
    if ($method==='POST') {
        $data=get_json_input();
        if (($parts[2] ?? '')==='reply') {
            guard_api();
            ChatService::reply($pdo,(string)($parts[3] ?? ''),(string)($data['message'] ?? ''),(string)require_auth()['id']);
            json_response(['success'=>true,'message'=>'Sent']);
        }
        guard_public_booking();
        check_rate_limit('chat:'.get_client_ip(),20,60);
        json_response(ChatService::visitorSend($pdo,(string)($data['page_id'] ?? ''),(string)($data['message'] ?? ''),(string)($data['visitor_name'] ?? 'Visitor'),(string)($data['visitor_email'] ?? '')));
    }
    if ($method==='GET') {
        if (isset($_GET['page_id'])) {
            $page=ChatService::page($pdo,(string)$_GET['page_id']);
            $session=ChatService::visitorSession($pdo,$page);
            json_response(['session_id'=>$session ? $session['id'] : null,'messages'=>$session ? ChatService::history($pdo,$session['id']) : []]);
        }
        if (($_GET['action'] ?? '')==='sessions') {
            guard_api();
            json_response(['sessions'=>ChatService::sessions($pdo,(string)require_auth()['id'])]);
        }
        $id=(string)($_GET['session_id'] ?? $parts[2] ?? '');
        if ($id==='') json_response(['error'=>'session_id required'],400);
        if (in_array($id,$_SESSION['visitor_chats'] ?? [],true)) json_response(['messages'=>ChatService::history($pdo,$id)]);
        $actor=current_user();
        if ($actor && account_can_access($actor,'chat_wizard')) {
            // An operator still has to own the selected conversation.
            json_response(['messages'=>ChatService::history($pdo,$id,(string)$actor['id'])]);
        }
        json_response(['messages'=>ChatService::history($pdo,$id)]);
    }
    header('Allow: GET, POST');
    json_response(['error'=>'Method not allowed'],405);
} catch (ResourceNotFound $e) { json_response(['error'=>$e->getMessage()],404);
} catch (InvalidArgumentException $e) { json_response(['error'=>$e->getMessage()],422);
} catch (DomainException $e) { json_response(['error'=>$e->getMessage()],409);
} catch (Throwable $e) { error_log('Chat request failed: '.$e->getMessage()); json_response(['error'=>'Chat is unavailable'],500); }
