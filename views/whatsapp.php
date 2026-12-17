<?php
require_once __DIR__ . '/_init.php';
require_account_access('whatsapp',($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='GET');
$pdo = Database::getConnection();
$messageQuery=$pdo->prepare("SELECT phone,direction,message,status,created_at FROM chat_messages WHERE admin_id=? AND JSON_UNQUOTE(JSON_EXTRACT(meta,'$.channel'))='whatsapp' ORDER BY created_at DESC LIMIT 100");
$messageQuery->execute([$user['id']]);
$whatsappMessages=$messageQuery->fetchAll();

$currentView = 'whatsapp';
$pageTitle = 'WhatsApp';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';
?>
<div class="grid md:grid-cols-2 gap-4">
<section class="bg-white border rounded p-4"><h1 class="text-xl font-semibold">WhatsApp messages</h1>
<?php foreach ($whatsappMessages as $whatsappMessage): ?>
  <article class="border-b py-3"><strong><?= e($whatsappMessage['phone']) ?></strong><p><?= nl2br(e($whatsappMessage['message'])) ?></p><small><?= e($whatsappMessage['direction'].' · '.$whatsappMessage['status'].' · '.$whatsappMessage['created_at']) ?></small></article>
<?php endforeach ?>
<?php if (!$whatsappMessages): ?><p>No WhatsApp messages have been recorded for this business.</p><?php endif ?>
</section>
<section class="bg-white border rounded p-4"><h2 class="font-semibold">Send a message</h2>
<p class="text-sm mb-3">Configure your business’s Meta credentials and supported Graph API version in <a href="/admin.php?view=settings">Settings</a>. Provider acceptance and delivery are shown separately.</p>
<form id="whatsapp-send" class="space-y-3">
<label class="block" for="wa-recipient">International phone number</label><input class="border rounded p-2 w-full" id="wa-recipient" name="phone" type="tel" required>
<label class="block" for="wa-message">Message</label><textarea class="border rounded p-2 w-full" id="wa-message" name="message" maxlength="4096" required></textarea>
<button class="bg-brand-600 text-white rounded px-4 py-2">Send message</button>
<p id="wa-result" role="status" aria-live="polite"></p>
</form></section></div>
<script>
document.getElementById('whatsapp-send').addEventListener('submit',async event=>{
    event.preventDefault();
    const form=event.target, button=form.querySelector('button'), status=document.getElementById('wa-result');
    button.disabled=true;
    try {
        const response=await fetch('/api/whatsapp.php?action=send',{method:'POST',body:new FormData(form)});
        const result=await response.json();
        if (!response.ok || !result.success) throw new Error((result.error || 'Message was not sent.')+(result.request_id ? ' Reference: '+result.request_id : ''));
        status.textContent='Provider accepted the message. Reference: '+result.request_id;
        form.elements.message.value='';
    } catch (error) { status.textContent=error.message || 'Unable to send the message.';
    } finally { button.disabled=false; }
});
</script>
