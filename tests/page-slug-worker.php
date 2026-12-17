<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/page-slugs.php';
if (APP_ENV !== 'test' || getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Disposable database required');
$owner = $argv[2] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$owner)) throw new RuntimeException('Invalid fixture owner');
$owners = [$owner,$owner.'-b']; $pdo = Database::getConnection();
switch ($argv[1] ?? '') {
    case 'setup':
        foreach ($owners as $id) $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Slug concurrency','unused','admin')")->execute([$id,$id.'@example.test']);
        break;
    case 'worker':
        $actor = $argv[3] ?? '';
        if (!in_array($actor,$owners,true)) throw new RuntimeException('Invalid worker owner');
        echo "READY\n"; flush();
        if (trim((string)fgets(STDIN)) !== 'go') throw new RuntimeException('Concurrency barrier required');
        $slug = ensure_unique_slug($pdo,$owner.'-shared-page',$actor);
        usleep(150000); // Force overlap between allocation and the actual insert.
        $pdo->prepare("INSERT INTO pages (id,admin_id,title,slug,content) VALUES (?,?,'Concurrency page',?,'[]')")->execute([generate_token(),$actor,$slug]);
        echo $slug;
        break;
    case 'list':
        $stmt = $pdo->prepare('SELECT slug FROM pages WHERE admin_id IN (?,?)'); $stmt->execute($owners);
        echo json_encode($stmt->fetchAll(PDO::FETCH_COLUMN));
        break;
    case 'ambiguous':
        foreach ($owners as $index=>$actor) $pdo->prepare("INSERT INTO pages (id,admin_id,title,slug,content,status,is_published) VALUES (?,?,?,?, '[]','published',1)")->execute([generate_token(),$actor,'Private ambiguous owner '.$index,$owner.'-ambiguous']);
        break;
    case 'long':
        $id = generate_token(); $slug = $owner.'_'.str_repeat('a',60);
        $pdo->prepare("INSERT INTO pages (id,admin_id,title,slug,content) VALUES (?,?,'Existing long URL',?,'[]')")->execute([$id,$owner,$slug]);
        echo json_encode(['expected'=>$slug,'actual'=>ensure_unique_slug($pdo,$slug,$owner,$id)]);
        break;
    case 'cleanup':
        $pdo->prepare('DELETE FROM pages WHERE admin_id IN (?,?)')->execute($owners);
        $pdo->prepare('DELETE FROM admins WHERE id IN (?,?)')->execute($owners);
        break;
    default: throw new RuntimeException('Unknown fixture action');
}
