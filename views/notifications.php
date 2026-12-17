<?php
/**
 * Notifications centre (V1.2) — the notifications API existed, but there
 * was no screen for it, so in-app reminders (including the cron reminders
 * fixed in V1.2) were write-only. This view reads only this admin's rows
 * and marks only this admin's rows read. All roles may open it (see
 * authorization.php: notifications is in the always-allowed list).
 */
require_once __DIR__ . "/_init.php";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all_read') {
    requireCsrfToken();
    $pdo->prepare("UPDATE notifications SET is_read=1, read_at=NOW() WHERE admin_id=? AND is_read=0")->execute([$user['id']]);
    $msg = 'All notifications marked as read.';
}
$unread = 0;
try { $s = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE admin_id=? AND is_read=0"); $s->execute([$user['id']]); $unread = (int)$s->fetchColumn(); } catch (Throwable) {}
$notes = [];
try { $s = $pdo->prepare("SELECT id, type, title, message, is_read, created_at FROM notifications WHERE admin_id=? ORDER BY created_at DESC LIMIT 100"); $s->execute([$user['id']]); $notes = $s->fetchAll(); } catch (Throwable) {}
$currentView = 'notifications'; $pageTitle = 'Notifications';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <div><h1 class="text-2xl font-bold text-gray-800">Notifications</h1><p class="text-sm text-gray-500"><?= (int)$unread ?> unread · booking reminders, meetings and system messages for this business only.</p></div>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="mark_all_read"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg text-sm">Mark all read</button></form>
    </div>
    <?php if (!empty($msg)): ?><p role="status" class="bg-green-50 text-green-800 p-3 rounded-lg text-sm"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if (!$notes): ?><div class="bg-white rounded-xl border p-8 text-center text-gray-400 text-sm">No notifications yet. Cron reminders and new bookings will appear here.</div>
    <?php else: foreach ($notes as $n): ?><div class="bg-white rounded-xl border p-4 flex justify-between <?= $n['is_read'] ? 'opacity-60' : '' ?>">
        <div><p class="font-medium text-sm"><?= htmlspecialchars($n['title'] ?: ucfirst($n['type'] ?? 'notification')) ?></p><p class="text-sm text-gray-500"><?= htmlspecialchars($n['message'] ?? '') ?></p></div>
        <span class="text-xs text-gray-400 whitespace-nowrap ml-4"><?= htmlspecialchars($n['created_at'] ?? '') ?><?= $n['is_read'] ? '' : ' · ● unread' ?></span>
    </div><?php endforeach; endif; ?>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
