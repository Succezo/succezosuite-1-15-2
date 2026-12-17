<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/pos.php';
if (APP_ENV !== 'test' || getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Disposable database required');
$owner = $argv[2] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D',$owner)) throw new RuntimeException('Invalid fixture owner');
$pdo = Database::getConnection();
switch ($argv[1] ?? '') {
    case 'setup':
        $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Session concurrency','unused','admin')")->execute([$owner,$owner.'@example.test']);
        break;
    case 'worker':
        echo "READY\n"; flush();
        if (trim((string)fgets(STDIN)) !== 'go') throw new RuntimeException('Barrier required');
        echo POS::getSession($pdo,$owner)['id']."\n";
        break;
    case 'count':
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pos_sessions WHERE user_id=? AND status='open'");
        $stmt->execute([$owner]); echo $stmt->fetchColumn();
        break;
    case 'cleanup':
        $pdo->prepare('DELETE FROM pos_sessions WHERE user_id=?')->execute([$owner]);
        $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$owner]);
        break;
    default: throw new RuntimeException('Unknown fixture action');
}
