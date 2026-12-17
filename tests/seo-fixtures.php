<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
$pdo = Database::getConnection();
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Use a disposable database');
$admin = $pdo->query('SELECT id FROM admins LIMIT 1')->fetchColumn();
$blocks = json_encode([['type'=>'hero','content'=>['heading'=>'Appointment services','subtitle'=>'Schedule a consultation with our team.','buttonText'=>'Book appointment','buttonLink'=>'/booking/']],['type'=>'text','content'=>['content'=>'Choose a service and a convenient appointment time.']],['type'=>'booking_form','content'=>[]]]);
$q = $pdo->prepare("INSERT INTO landing_pages (id, admin_id, title, slug, description, seo_title, seo_description, blocks, status, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE blocks=VALUES(blocks), status=VALUES(status), is_default=VALUES(is_default)");
$q->execute(['seo-home',$admin,'Appointments','seo-home','Schedule an appointment.','Appointments | BookMe','Schedule an appointment with our team.',$blocks,'published',1]);
$q->execute(['seo-about',$admin,'About our services','seo-about','Learn about our appointment services.','About our services | BookMe','Learn about our appointment services.',$blocks,'published',0]);
$q->execute(['seo-draft',$admin,'Draft page','seo-draft','Draft','Draft','Draft',$blocks,'draft',0]);
$pdo->prepare("INSERT INTO product_categories (id,admin_id,name,slug,description) VALUES ('seo-category',?,'Consultations','consultations','Available consultation products.') ON DUPLICATE KEY UPDATE name=VALUES(name)")->execute([$admin]);
$pdo->prepare("INSERT INTO products (id,admin_id,name,slug,description,short_description,price,stock,stock_quantity,status,is_active,category_id) VALUES ('seo-product',?,'Consultation package','consultation-package','A consultation package for scheduled appointments.','Consultation package',125,10,10,'published',1,'seo-category') ON DUPLICATE KEY UPDATE status='published',is_active=1,price=125,stock=10,stock_quantity=10")->execute([$admin]);
$pdo->prepare("INSERT INTO pages (id,admin_id,title,slug,description,content,seo,is_published) VALUES ('seo-legacy',?,'Service information','service-information','Information about appointment services.',?, ?,1) ON DUPLICATE KEY UPDATE is_published=1")->execute([$admin,json_encode([['type'=>'text','content'=>['text'=>'Information about our appointment services.']]]),json_encode(['title'=>'Service information | BookMe','description'=>'Information about appointment services.'])]);
echo "PASS SEO fixtures created in disposable database\n";
// Older browser/smoke runs used fixed titles. Keep synthetic test records distinct on repeated runs.
$pdo->exec("UPDATE landing_pages SET seo_title=CONCAT('Browser test ',slug), seo_description=CONCAT('Editor regression test record ',slug) WHERE slug LIKE 'browser-%'");
$pdo->exec("UPDATE landing_pages SET seo_title=CONCAT('Smoke test ',slug), seo_description=CONCAT('HTTP regression test record ',slug) WHERE slug LIKE 'smoke-%'");
file_put_contents(__DIR__ . '/seo-routes.json', json_encode(array_column(Seo::pages($pdo), 'path'), JSON_PRETTY_PRINT));
