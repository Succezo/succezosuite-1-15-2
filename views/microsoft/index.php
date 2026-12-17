<?php
require_once __DIR__ . '/../_init.php';
require_once __DIR__ . '/../../includes/oauth.php';
$settings = get_admin_settings($user['id']);
$connection=(new OAuthConnections($pdo))->status('microsoft',(string)$user['id']);
$currentView = 'microsoft'; $pageTitle = 'Microsoft 365';
include __DIR__ . '/../../templates/layout.php';
?>
<div class="bg-white rounded-xl p-6 border"><h1 class="text-2xl font-bold mb-4">Microsoft 365</h1>
<?php $oauthNotice=['connected'=>$connection['connected'] ? 'Account connected.' : '', 'cancelled'=>'Connection cancelled.','disconnected'=>$connection['state']==='disconnected' ? 'Account disconnected.' : ''][$_GET['oauth'] ?? ''] ?? ''; if ($oauthNotice): ?><p role="status"><?= e($oauthNotice) ?></p><?php endif ?>
<p class="mb-4"><?= $connection['connected'] ? 'Saved connection: '.e($connection['account']) : ($connection['token_saved'] ? 'The saved connection requires reconnection.' : 'Account disconnected. Save your OAuth client credentials in Settings before connecting.') ?></p>
<p class="mb-4">Register this exact callback URL with your Microsoft web application: <code><?= e(OAuthConnections::callback('microsoft')) ?></code></p>
<form method="post" action="/api/microsoft/auth.php?action=connect" class="mb-4">
<input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="redirect" value="1">
<input type="hidden" name="modules_selected" value="1">
<fieldset class="mb-3"><legend>Select services to connect</legend><?php foreach (OAuthConnections::modules('microsoft') as $module=>$scopes): ?><label class="inline-block mr-4"><input type="checkbox" name="modules[]" value="<?= e($module) ?>" <?= in_array($module,['mail','calendar','contacts','files'],true) ? 'checked' : '' ?>> <?= e(ucfirst($module)) ?></label><?php endforeach ?></fieldset>
<button class="bg-blue-600 text-white px-4 py-2 rounded">Connect account</button></form>
<?php if ($connection['token_saved']): ?><form method="post" action="/api/microsoft/auth.php?action=disconnect" class="mb-4"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="redirect" value="1"><button class="border rounded px-4 py-2">Disconnect this app</button></form><?php endif ?>
<a class="ml-4 text-blue-600" href="/admin.php?view=settings">Settings</a></div>
<?php $contactProvider = 'microsoft'; include __DIR__.'/../_contact_import.php'; ?>
<?php include __DIR__ . '/../../templates/layout_end.php'; ?>
