<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/chat.php';
require_account_access('chat_wizard',($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='GET');
$pdo = Database::getConnection();
$chatError='';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
        requireCsrfToken();
        ChatService::reply($pdo,(string)($_POST['session_id'] ?? ''),(string)($_POST['message'] ?? ''),(string)$user['id']);
        $msg='Reply sent.';
    }
    $chatSessions=ChatService::sessions($pdo,(string)$user['id']);
    $activeChat=!empty($_GET['session']) ? ChatService::ownedSession($pdo,(string)$_GET['session'],(string)$user['id']) : null;
    $chatMessages=$activeChat ? ChatService::history($pdo,$activeChat['id'],(string)$user['id']) : [];
} catch (ResourceNotFound $e) { http_response_code(404); $chatError=$e->getMessage();
} catch (InvalidArgumentException|DomainException $e) { http_response_code(422); $chatError=$e->getMessage();
} catch (Throwable $e) { http_response_code(500); error_log('Chat operator failed: '.$e->getMessage()); $chatError='Unable to load conversation.'; }

$currentView = 'chat_wizard';
$pageTitle = 'Chat Wizard';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';
?>
<?php if ($chatError): ?><p role="alert"><?= e($chatError) ?></p><?php endif ?>
<?php if ($msg): ?><p role="status"><?= e($msg) ?></p><?php endif ?>
<div class="grid md:grid-cols-2 gap-4">
  <section class="bg-white border rounded p-4"><h1 class="text-xl font-semibold">Conversations</h1>
  <?php foreach ($chatSessions ?? [] as $chatSession): ?>
    <a class="block border-b py-3" href="/admin.php?view=chat_wizard&amp;session=<?= urlencode($chatSession['id']) ?>"><strong><?= e($chatSession['visitor_name']) ?></strong><p><?= e($chatSession['last_message'] ?? '') ?></p><small><?= e($chatSession['status']) ?></small></a>
  <?php endforeach ?>
  <?php if (empty($chatSessions)): ?><p>No conversations yet.</p><?php endif ?>
  </section>
  <section class="bg-white border rounded p-4"><h2 class="font-semibold">Messages</h2>
  <?php foreach ($chatMessages ?? [] as $chatMessage): ?>
    <article class="border-b py-3"><strong><?= $chatMessage['sender_type']==='visitor' ? e($chatMessage['visitor_name'] ?: 'Visitor') : 'Business' ?></strong><p><?= nl2br(e($chatMessage['message'])) ?></p><small><?= e($chatMessage['created_at']) ?></small></article>
  <?php endforeach ?>
  <?php if (!empty($activeChat) && $activeChat['status']==='open'): ?>
    <form method="post" class="mt-4"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="session_id" value="<?= e($activeChat['id']) ?>">
      <label for="operator-reply">Reply</label><textarea class="block border rounded w-full p-2" id="operator-reply" name="message" required maxlength="2000"></textarea><button class="bg-brand-600 text-white rounded px-4 py-2 mt-2">Send reply</button>
    </form>
  <?php endif ?>
  </section>
</div>
