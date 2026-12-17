<?php if (php_sapi_name() !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
?>
<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/chat.php';
require_once __DIR__ . '/../includes/security_guard.php';
$pdo = Database::getConnection();
$pageId = $_GET['page'] ?? '';
$visitorName = '';
$messages = [];
$chatError = '';
$page = null;
$csrfToken = csrfToken();
header('Cache-Control: no-store');
try {
    if ($pageId !== '') $page = ChatService::page($pdo,(string)$pageId);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf($_POST['csrf'] ?? '')) { http_response_code(403); exit('Invalid request'); }
        check_rate_limit('chat:'.get_client_ip(),20,60);
        ChatService::visitorSend($pdo,(string)$pageId,(string)($_POST['message'] ?? ''),(string)($_POST['name'] ?? 'Visitor'));
    }
    $chatSession = $page ? ChatService::visitorSession($pdo,$page) : false;
    if ($chatSession) {
        $visitorName=$chatSession['visitor_name'];
        $messages=ChatService::history($pdo,$chatSession['id']);
    }
} catch (ResourceNotFound $e) { http_response_code(404); $chatError=$e->getMessage();
} catch (InvalidArgumentException $e) { http_response_code(422); $chatError=$e->getMessage();
} catch (Throwable $e) { http_response_code(500); error_log('Public chat failed: '.$e->getMessage()); $chatError='Chat is unavailable.'; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Chat - <?= htmlspecialchars(get_setting('site_name', 'SuccezoSuite')) ?></title>
<link rel="stylesheet" href="/css/app.css">
<style>body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif}</style>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<script src="/js/request.js"></script>
</head>
<body class="bg-gray-50 min-h-screen flex items-center justify-center p-4">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
  <div class="bg-brand-600 p-4 text-white">
    <h2 class="font-bold text-lg">Chat With Us</h2>
    <p class="text-sm text-blue-100">Send a message to the business</p>
  </div>
  <div id="messages" class="h-80 overflow-y-auto p-4 space-y-2">
    <?php if ($chatError): ?><p role="alert"><?= e($chatError) ?></p><?php endif ?>
    <?php if (!$page && !$chatError): ?><p>Open chat from a published business page to start a conversation.</p><?php endif ?>
    <?php if (empty($messages)): ?>
      <p class="text-gray-400 text-sm text-center py-8">Start a conversation by sending a message below.</p>
    <?php else: ?>
      <?php foreach ($messages as $m): ?>
      <div class="<?= $m['sender'] === 'visitor' ? 'text-right' : 'text-left' ?>">
        <div class="inline-block max-w-xs px-4 py-2 rounded-xl text-sm <?= $m['sender'] === 'visitor' ? 'bg-brand-600 text-white' : 'bg-gray-100 text-gray-800' ?>">
          <p class="font-medium text-xs mb-1"><?= htmlspecialchars($m['sender'] === 'visitor' ? ($m['visitor_name'] ?? 'You') : 'Support') ?></p>
          <?= nl2br(htmlspecialchars($m['message'])) ?>
        </div>
        <p class="text-xs text-gray-400 mt-1"><?= date('H:i', strtotime($m['created_at'])) ?></p>
      </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php if ($page): ?><form method="POST" class="p-4 border-t flex gap-2">
    <input type="hidden" name="csrf" value="<?= $csrfToken ?>">
    <label class="sr-only" for="visitor-name">Your name</label><input id="visitor-name" type="text" name="name" maxlength="100" value="<?= htmlspecialchars($visitorName) ?>" placeholder="Your name" required class="px-3 py-2 border rounded-lg text-sm w-1/3">
    <label class="sr-only" for="visitor-message">Message</label><input aria-label="Type your message..." id="visitor-message" type="text" name="message" maxlength="2000" placeholder="Type your message..." required autofocus class="flex-1 px-3 py-2 border rounded-lg text-sm">
    <button type="submit" class="bg-brand-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-brand-700">Send</button>
  </form><?php endif ?>
</div>
<script>
document.querySelector('input[name="message"]')?.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') this.form.submit();
});
<?php if (!empty($chatSession)): ?>
setInterval(async () => {
    try {
        const response = await fetch('/api/chat/' + <?= json_encode($chatSession['id']) ?>);
        if (!response.ok) return;
        const data = await response.json();
        const container = document.getElementById('messages');
        container.replaceChildren();
        for (const message of data.messages || []) {
            const row = document.createElement('div');
            row.className = 'border-b py-2';
            const label = document.createElement('strong');
            label.textContent = message.sender_type === 'visitor' ? (message.visitor_name || 'You') : 'Business';
            const text = document.createElement('p');
            text.textContent = message.message;
            row.append(label,text);
            container.append(row);
        }
    } catch (_) { /* Preserve the displayed conversation during a transient network failure. */ }
}, 3000);
<?php endif ?>
</script>
</body>
</html>
