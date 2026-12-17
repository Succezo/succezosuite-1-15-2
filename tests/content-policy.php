<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/content-policy.php';
$pdo=Database::getConnection();
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Use a disposable database');
$q=$pdo->query("SELECT * FROM landing_pages WHERE id='seo-draft'"); $page=$q->fetch();
if (!$page) throw new RuntimeException('Run SEO fixtures first');
$theme=['content_provenance'=>['source'=>'ai','human_reviewed'=>false,'sources'=>[]]];
$blocks=[['type'=>'text','content'=>['content'=>'Original reviewed information about booking a consultation.']]];
try { assert_publication($pdo,$page['id'],$page['admin_id'],['theme'=>$theme,'blocks'=>$blocks]); throw new RuntimeException('Unreviewed AI content was accepted'); }
catch (DomainException) {}
$theme['content_provenance']['human_reviewed']=true;
$theme['content_provenance']['sources']=['Internal service catalog reviewed by the business owner'];
assert_publication($pdo,$page['id'],$page['admin_id'],['theme'=>$theme,'blocks'=>$blocks]);
try { assert_publication($pdo,$page['id'],$page['admin_id'],['theme'=>$theme,'blocks'=>[]]); throw new RuntimeException('Empty content was accepted'); }
catch (DomainException) {}
echo "PASS unreviewed AI rejected, reviewed sourced content accepted, empty publication rejected\n";
