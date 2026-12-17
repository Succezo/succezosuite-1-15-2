<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/security_guard.php';
require_once __DIR__.'/../includes/media.php';
$pdo=Database::getConnection();
$method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($method==='GET' && isset($_GET['file'])) {
        $q=$pdo->prepare('SELECT * FROM media WHERE id=?'); $q->execute([(string)$_GET['file']]); $record=$q->fetch();
        if (!$record) throw new ResourceNotFound('File not found');
        $public=$record['folder']==='public' && str_starts_with((string)$record['mime_type'],'image/');
        if (!$public) {
            guard_api();
            if ($record['admin_id']!==require_auth()['id']) throw new ResourceNotFound('File not found');
        }
        $path=MediaLibrary::filePath($record);
        $stream=@fopen($path,'rb');
        if (!$stream) throw new ResourceNotFound('File not found');
        header('Content-Type: '.$record['mime_type']);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Content-Disposition: '.($public ? 'inline' : 'attachment').'; filename="'.$record['filename'].'"');
        header('Content-Length: '.fstat($stream)['size']);
        header('Cache-Control: '.($public ? 'public, max-age=3600' : 'private, no-store'));
        fpassthru($stream); fclose($stream); exit;
    }
    guard_api();
    $owner=(string)require_auth()['id'];
    if ($method==='GET') {
        $q=$pdo->prepare('SELECT id,filename,original_name,mime_type,size,folder,url,created_at FROM media WHERE admin_id=? ORDER BY created_at DESC LIMIT 100');
        $q->execute([$owner]); json_response(['data'=>$q->fetchAll()]);
    }
    if ($method==='POST') {
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>10551296 || in_array($_FILES['file']['error'] ?? null,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)) json_response(['error'=>'Upload exceeds the application or server size limit'],413);
        if (!isset($_FILES['file'])) json_response(['error'=>'No uploaded file was received'],400);
        json_response(MediaLibrary::upload($pdo,$owner,$_FILES['file']),201);
    }
    if ($method==='DELETE') json_response(MediaLibrary::delete($pdo,(string)($_GET['id'] ?? ''),$owner));
    header('Allow: GET, POST, DELETE'); json_response(['error'=>'Method not allowed'],405);
} catch (ResourceNotFound $e) { json_response(['error'=>$e->getMessage()],404);
} catch (InvalidArgumentException $e) { json_response(['error'=>$e->getMessage()],422);
} catch (DomainException $e) { json_response(['error'=>$e->getMessage()],409);
} catch (Throwable $e) { error_log('Media operation failed: '.$e->getMessage()); json_response(['error'=>'Media operation failed'],500); }
