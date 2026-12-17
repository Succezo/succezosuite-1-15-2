<?php
require_once __DIR__.'/../includes/contact-imports.php';
if (!$connection['connected']) return;
$contactPrefix = OAuthConnections::prefix($contactProvider);
$contactAccount = (string)($settings[$contactPrefix.'_oauth_subject'] ?? '');
$importedContacts = ContactImports::recent($pdo,$contactProvider,(string)$user['id'],$contactAccount);
$contactAction = $contactProvider === 'google' ? '/api/google/workspace.php?action=sync_contacts' : '/api/microsoft/contacts.php?action=sync';
?>
<section class="bg-white rounded-xl border p-6 mt-4" aria-labelledby="contactsHeading">
    <h2 id="contactsHeading" class="text-xl font-semibold mb-3">Contacts</h2>
    <form method="post" action="<?= e($contactAction) ?>" data-contact-import class="mb-3">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Import contacts</button>
    </form>
    <p data-contact-status role="status" class="mb-3" hidden></p>
    <p class="text-sm text-gray-500 mb-3">Showing up to 20 recently imported contacts from this connected account.</p>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <caption class="sr-only">Imported contacts</caption>
            <thead><tr><?php foreach (['Name','Email','Phone','Company'] as $contactHeading): ?><th scope="col" class="p-2 border-b"><?= e($contactHeading) ?></th><?php endforeach ?></tr></thead>
            <tbody data-contact-rows>
            <?php foreach ($importedContacts as $importedContact): ?><tr><?php foreach (['name','email','phone','company'] as $contactField): ?><td class="p-2 border-b"><?= e($importedContact[$contactField] ?: '—') ?></td><?php endforeach ?></tr><?php endforeach ?>
            <?php if (!$importedContacts): ?><tr><td colspan="4" class="p-2">No contacts imported from this account yet.</td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
</section>
<script src="/js/contact-imports.js" defer></script>
