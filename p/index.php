<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = Database::getConnection();
$stmt = $pdo->prepare("SELECT * FROM landing_pages WHERE slug = ? AND status = 'published' AND deleted_at IS NULL");
$stmt->execute([$_GET['page'] ?? '']);
$page = $stmt->fetch();
if (!$page) { http_response_code(404); exit('<h1>Page not found</h1>'); }
Seo::redirect(Seo::landingPath($pdo, $page));
