<?php
require_once __DIR__.'/_init.php';
require_once __DIR__.'/../includes/media.php';
require_account_access('media',($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='GET');
$mediaError='';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
    requireCsrfToken();
    try {
        if (($_POST['action'] ?? '')==='delete') {
            $deleted=MediaLibrary::delete($pdo,(string)($_POST['id'] ?? ''),(string)$user['id']);
            $msg=$deleted['cleanup_pending'] ? 'File removed from the library; storage cleanup is pending.' : 'File deleted.';
        } else {
            MediaLibrary::upload($pdo,(string)$user['id'],$_FILES['file'] ?? []);
            $msg='File uploaded.';
        }
    } catch (ResourceNotFound $e) { http_response_code(404); $mediaError=$e->getMessage();
    } catch (InvalidArgumentException|DomainException $e) { http_response_code(422); $mediaError=$e->getMessage();
    } catch (Throwable $e) { http_response_code(500); error_log('Media form failed: '.$e->getMessage()); $mediaError='Unable to update media.'; }
}
$q=$pdo->prepare('SELECT id,original_name,filename,mime_type,url,size,folder FROM media WHERE admin_id=? ORDER BY created_at DESC LIMIT 100');
$q->execute([$user['id']]);
$mediaItems=$q->fetchAll();
$currentView='media'; $pageTitle='Media library';
include __DIR__.'/../templates/layout.php';
?>
<div class="space-y-4"><h1 class="text-2xl font-bold">Media library</h1>
<?php if ($msg): ?><p role="status"><?= e($msg) ?></p><?php endif ?>
<?php if ($mediaError): ?><p role="alert"><?= e($mediaError) ?></p><?php endif ?>
<p>Images are public assets for your published pages. Documents, audio and video require your business account to download. Files may be up to 10 MB; your server’s upload limit may be lower.</p>
<form method="post" enctype="multipart/form-data" class="bg-white border rounded p-4 flex flex-wrap gap-3 items-center">
<input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><label for="media-file">Upload file</label><input id="media-file" type="file" name="file" required accept=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg,.pdf,.mp3,.mp4"><button class="bg-brand-600 text-white rounded px-4 py-2">Upload</button></form>
<div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
<?php foreach ($mediaItems as $mediaItem): ?>
<article class="bg-white border rounded p-4">
<?php if (str_starts_with($mediaItem['mime_type'] ?? '','image/') && $mediaItem['folder']==='public'): ?><img src="<?= e($mediaItem['url']) ?>" alt="<?= e($mediaItem['original_name'] ?: $mediaItem['filename']) ?>" loading="lazy" class="w-full h-40 object-contain"><?php endif ?>
<p class="break-all"><?= e($mediaItem['original_name'] ?: $mediaItem['filename']) ?></p><p class="text-sm"><?= e($mediaItem['folder']) ?> · <?= number_format($mediaItem['size']) ?> bytes</p>
<a class="block text-blue-700" href="<?= e($mediaItem['url']) ?>">Open file</a>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= e($mediaItem['id']) ?>"><button name="action" value="delete" class="text-red-700">Delete</button></form>
</article>
<?php endforeach ?>
<?php if (!$mediaItems): ?><p>No media files yet.</p><?php endif ?>
</div></div>
