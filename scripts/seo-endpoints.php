<?php
// Included only through the public router.
define('BOOKME_STATELESS', true);
require_once __DIR__ . '/../config/config.php';
$isRobots = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/robots.txt';
header('X-Robots-Tag: noindex');
if ($isRobots) {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: public, max-age=300');
    echo "User-agent: *\n";
    if (!Seo::indexable()) { echo "Disallow: /\n"; exit; }
    echo "Allow: /\nAllow: /css/\nAllow: /js/\nAllow: /assets/\nAllow: /uploads/\nDisallow: /admin.php\nDisallow: /api/\nDisallow: /manage/\nDisallow: /install/\nDisallow: /login.php\nDisallow: /reset.php\nDisallow: /verify-2fa.php\nDisallow: /pos/\nDisallow: /public/pos/\nDisallow: /portal.php\nDisallow: /payment/\nDisallow: /checkout\n";
    echo 'Sitemap: ' . Seo::url('/sitemap.xml') . "\n";
    exit;
}
$pdo = Database::getConnection();
header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=300');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach (Seo::indexable() ? Seo::pages($pdo) : [] as $page) {
    echo '<url><loc>' . htmlspecialchars(Seo::url($page['path']), ENT_XML1, 'UTF-8') . '</loc>';
    if ($page['updated'] && ($time = strtotime($page['updated'])) !== false) echo '<lastmod>' . gmdate(DATE_ATOM, $time) . '</lastmod>';
    echo '</url>';
}
echo '</urlset>';
