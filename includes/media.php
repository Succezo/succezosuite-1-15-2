<?php
declare(strict_types=1);
require_once __DIR__.'/ownership.php';
require_once __DIR__.'/authorization.php';

final class MediaLibrary {
    public const EXTENSIONS=['jpg','jpeg','png','gif','svg','webp','avif','pdf','mp4','mp3'];
    private const MIMES=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','svg'=>'image/svg+xml','webp'=>'image/webp','avif'=>'image/avif','pdf'=>'application/pdf','mp4'=>'video/mp4','mp3'=>'audio/mpeg'];

    public static function root(): string { return MEDIA_STORAGE_PATH!=='' ? MEDIA_STORAGE_PATH : AppConfig::DATA_PATH.'/media'; }

    private static function svg(string $bytes): string {
        if (strlen($bytes)>1048576 || preg_match('/<!DOCTYPE|<!ENTITY/i',$bytes)) throw new InvalidArgumentException('Unsafe SVG content');
        $previous=libxml_use_internal_errors(true);
        try {
            $doc=new DOMDocument();
            if (!$doc->loadXML($bytes,LIBXML_NONET|LIBXML_NOBLANKS) || !$doc->documentElement || $doc->documentElement->localName!=='svg') throw new InvalidArgumentException('Invalid SVG');
            if ((new DOMXPath($doc))->query('//processing-instruction()')->length) throw new InvalidArgumentException('SVG processing instructions are not allowed');
            $tags=['svg','g','path','rect','circle','ellipse','line','polyline','polygon','defs','linearGradient','radialGradient','stop','clipPath','mask','pattern','use','title','desc','text','tspan'];
            $attributes=['id','x','y','x1','x2','y1','y2','cx','cy','r','rx','ry','width','height','viewBox','preserveAspectRatio','d','points','transform','fill','fill-opacity','fill-rule','stroke','stroke-width','stroke-opacity','stroke-linecap','stroke-linejoin','stroke-dasharray','stroke-dashoffset','stroke-miterlimit','opacity','offset','stop-color','stop-opacity','gradientUnits','gradientTransform','spreadMethod','fx','fy','clip-path','clipPathUnits','mask','maskUnits','patternUnits','patternContentUnits','patternTransform','href','font-size','font-family','font-weight','text-anchor','dx','dy','role','aria-label'];
            foreach ($doc->getElementsByTagName('*') as $node) {
                if ($node->namespaceURI!=='http://www.w3.org/2000/svg' || !in_array($node->localName,$tags,true)) throw new InvalidArgumentException('SVG contains unsupported active content');
                foreach ($node->attributes as $attribute) {
                    if ($attribute->namespaceURI==='http://www.w3.org/2000/xmlns/') {
                        if (!in_array($attribute->value,['http://www.w3.org/2000/svg','http://www.w3.org/1999/xlink'],true)) throw new InvalidArgumentException('Unsupported SVG namespace');
                        continue;
                    }
                    if (!in_array($attribute->localName,$attributes,true) || ($attribute->namespaceURI && $attribute->namespaceURI!=='http://www.w3.org/1999/xlink')) throw new InvalidArgumentException('SVG contains unsupported attributes');
                    $value=trim($attribute->value);
                    if ($attribute->localName==='href' && !preg_match('/^#[a-zA-Z_][a-zA-Z0-9_.:-]*$/D',$value)) throw new InvalidArgumentException('SVG external references are not allowed');
                    if (preg_match('/(?:javascript:|data:|https?:|\/\/)/i',$value)) throw new InvalidArgumentException('SVG external resources are not allowed');
                    if (stripos($value,'url')!==false && !preg_match('/^url\(#[a-zA-Z_][a-zA-Z0-9_.:-]*\)$/D',$value)) throw new InvalidArgumentException('SVG external resources are not allowed');
                }
            }
            return $doc->saveXML($doc->documentElement);
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    }

    public static function upload(PDO $pdo, string $owner, array $file, array $allowed=self::EXTENSIONS, int $maxSize=10485760): array {
        $owner=resource_owner_id($owner);
        if ($pdo->inTransaction()) throw new DomainException('Media upload requires an independent transaction');
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new InvalidArgumentException('Upload was missing, incomplete or exceeded the server limit');
        $temporary=$file['tmp_name'] ?? '';
        if (!is_string($temporary) || !is_uploaded_file($temporary)) throw new InvalidArgumentException('Invalid uploaded file');
        $size=filesize($temporary);
        if (!$size || $size>min($maxSize,10485760)) throw new InvalidArgumentException('File must be between 1 byte and 10 MB');
        $original=(string)($file['name'] ?? '');
        $extension=strtolower(pathinfo($original,PATHINFO_EXTENSION));
        if (!in_array($extension,$allowed,true) || !isset(self::MIMES[$extension])) throw new InvalidArgumentException('File type is not allowed');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($temporary);
        $svg=null;
        if ($extension==='svg') { $svg=self::svg(file_get_contents($temporary)); $mime='image/svg+xml'; }
        elseif ($mime!==self::MIMES[$extension]) throw new InvalidArgumentException('File contents do not match the extension');
        elseif (str_starts_with($mime,'image/')) {
            $dimensions=@getimagesize($temporary);
            if (!$dimensions || $dimensions[0]>8192 || $dimensions[1]>8192 || $dimensions[0]*$dimensions[1]>25000000) throw new InvalidArgumentException('Image dimensions are invalid or too large');
            if (!@imagecreatefromstring(file_get_contents($temporary))) throw new InvalidArgumentException('Image cannot be decoded');
        }
        $id=bin2hex(random_bytes(32));
        $filename=$id.'.'.($extension==='jpeg' ? 'jpg' : $extension);
        $relative=hash('sha256',$owner).'/'.$filename;
        $directory=self::root().'/'.hash('sha256',$owner);
        if (!is_dir($directory) && !mkdir($directory,0700,true) && !is_dir($directory)) throw new RuntimeException('Media storage unavailable');
        $target=self::root().'/'.$relative;
        if (!move_uploaded_file($temporary,$target)) throw new RuntimeException('Unable to store uploaded file');
        $started=!$pdo->inTransaction();
        try {
            if ($svg!==null && file_put_contents($target,$svg,LOCK_EX)===false) throw new RuntimeException('Unable to store validated SVG');
            chmod($target,0600);
            $public=str_starts_with($mime,'image/');
            $url='/api/media.php?file='.$id;
            if ($started) $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO media (id,admin_id,filename,original_name,mime_type,size,folder,url,path,type,mime) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$id,$owner,$filename,mb_substr(basename(str_replace('\\','/',$original)),0,500),$mime,filesize($target),$public ? 'public' : 'private',$url,$relative,$mime,$mime]);
            audit_log($owner,'media.upload','media',$id,['mime'=>$mime,'size'=>filesize($target),'visibility'=>$public ? 'public' : 'private']);
            if ($started) $pdo->commit();
            return ['success'=>true,'id'=>$id,'url'=>$url,'path'=>$url,'filename'=>$filename,'type'=>$mime,'size'=>filesize($target),'visibility'=>$public ? 'public' : 'private'];
        } catch (Throwable $e) { if ($started && $pdo->inTransaction()) $pdo->rollBack(); if (is_file($target)) unlink($target); throw $e; }
    }

    public static function filePath(array $record): string {
        $relative=(string)($record['path'] ?? '');
        if (!preg_match('#^[a-f0-9]{64}/[a-f0-9]{64}\.(?:jpg|png|gif|svg|webp|avif|pdf|mp4|mp3)$#D',$relative)) throw new DomainException('Legacy media requires a storage migration');
        $base=realpath(self::root());
        $target=realpath(self::root().'/'.$relative);
        if (!$base || !$target || !str_starts_with(strtolower($target),strtolower($base.DIRECTORY_SEPARATOR)) || !is_file($target)) throw new ResourceNotFound('File not found');
        return $target;
    }

    public static function delete(PDO $pdo, string $id, string $owner): array {
        $owner=resource_owner_id($owner);
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare('SELECT * FROM media WHERE id=? AND admin_id=? FOR UPDATE'); $q->execute([$id,$owner]);
            $record=$q->fetch();
            if (!$record) throw new ResourceNotFound('File not found');
            $path=self::filePath($record);
            $pdo->prepare('DELETE FROM media WHERE id=? AND admin_id=?')->execute([$id,$owner]);
            audit_log($owner,'media.delete','media',$id);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        $cleaned=@unlink($path);
        if (!$cleaned) error_log('Media storage cleanup required: '.$id);
        return ['deleted'=>true,'cleanup_pending'=>!$cleaned];
    }
}

/** Compatibility entry for older internal upload callers; returns a persisted media record. */
function upload_file(array $file,array $allowed=MediaLibrary::EXTENSIONS,int $maxSize=10485760): array {
    require_account_access('media',true);
    requireCsrfToken();
    try { return MediaLibrary::upload(Database::getConnection(),(string)require_auth()['id'],$file,$allowed,$maxSize);
    } catch (InvalidArgumentException $e) { return ['success'=>false,'error'=>$e->getMessage()]; }
}
