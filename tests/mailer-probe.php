<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
define('BOOKME_STATELESS',true);
require __DIR__.'/../config/config.php';
require __DIR__.'/../includes/mailer.php';
if (APP_ENV!=='test') throw new RuntimeException('Test environment required');
$input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
if (($input['settings']['smtp_host'] ?? '')!=='127.0.0.1') throw new RuntimeException('Loopback SMTP fixture required');
$mailer=new Mailer($input['settings']);
echo json_encode($mailer->send($input['to'] ?? 'recipient@example.test',$input['subject'] ?? 'SMTP regression',$input['html'] ?? '<p>Test body</p>',$input['plain'] ?? "Test body\n.Leading dot\nEnd"),JSON_THROW_ON_ERROR);
