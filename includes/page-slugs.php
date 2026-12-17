<?php
declare(strict_types=1);
require_once __DIR__.'/ownership.php';

/** Legacy pages share /page/<slug>, so allocation must span all business owners. */
function ensure_unique_slug(PDO $pdo,string $requested,string $owner,?string $exclude=null): string {
    $owner = resource_owner_id($owner);
    static $held = null;
    $held ??= new WeakMap();
    if (!isset($held[$pdo])) {
        $database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        $lock = 'bookme-page-slug:'.substr(hash('sha256',$database),0,40);
        $stmt = $pdo->prepare('SELECT GET_LOCK(?,5)'); $stmt->execute([$lock]);
        if ((int)$stmt->fetchColumn() !== 1) throw new DomainException('Page URL allocation is busy; retry saving');
        $held[$pdo] = true;
        // Retain the lease through the caller's subsequent INSERT/UPDATE. MySQL also
        // releases it on connection termination, including abnormal request exits.
        register_shutdown_function(static function() use ($pdo,$lock): void {
            try { $stmt=$pdo->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([$lock]); }
            catch (Throwable) { error_log('Page URL lease ended with the database connection'); }
        });
    }
    if ($exclude !== null) {
        $stmt = $pdo->prepare('SELECT id FROM pages WHERE id=? AND admin_id=? AND deleted_at IS NULL FOR UPDATE'); $stmt->execute([$exclude,$owner]);
        if (!$stmt->fetchColumn()) throw new ResourceNotFound('Page not found');
    }
    $requested = strtolower(trim($requested));
    $base = preg_match('/^[a-z0-9_-]{1,100}$/D',$requested) ? $requested : rtrim(substr(slugify($requested),0,100),'-');
    $base = $base ?: 'page';
    $candidate = $base;
    $stmt = $pdo->prepare('SELECT id FROM pages WHERE slug=? AND deleted_at IS NULL AND id<>? LIMIT 1 FOR UPDATE');
    for ($attempt=0; $attempt<10; $attempt++) {
        $stmt->execute([$candidate,$exclude ?? '']);
        if (!$stmt->fetchColumn()) return $candidate;
        $candidate = rtrim(substr($base,0,89),'-').'-'.bin2hex(random_bytes(5));
    }
    throw new DomainException('A unique page URL could not be allocated; retry saving');
}
