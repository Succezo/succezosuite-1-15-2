<?php
declare(strict_types=1);

/** Shared public-page metadata. Transactional and authenticated routes stay private. */
final class Seo
{
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function foreground(string $background): string
    {
        if (!preg_match('/^#([a-f0-9]{6})$/i', $background, $match)) return '#111827';
        $rgb = array_map(static function ($v) { $n = hexdec($v) / 255; return $n <= .04045 ? $n / 12.92 : (($n + .055) / 1.055) ** 2.4; }, str_split($match[1], 2));
        return (.2126 * $rgb[0] + .7152 * $rgb[1] + .0722 * $rgb[2]) <= .179 ? '#ffffff' : '#111827';
    }

    public static function textColor(string $color): string
    {
        if (!preg_match('/^#[a-f0-9]{6}$/iD', $color)) return '#1d4ed8';
        while (self::foreground($color) !== '#ffffff') {
            $rgb = array_map(static fn($v) => max(0, (int)floor(hexdec($v) * .9)), str_split(substr($color,1),2));
            $color = sprintf('#%02x%02x%02x', ...$rgb);
        }
        return $color;
    }

    public static function origin(): string
    {
        $configured = defined('APP_URL') ? rtrim((string) APP_URL, '/') : '';
        $host = strtolower((string) parse_url($configured, PHP_URL_HOST));
        if (filter_var($configured, FILTER_VALIDATE_URL) && in_array(parse_url($configured, PHP_URL_SCHEME), ['http', 'https'], true)
            && !in_array($host, ['yourdomain.com', 'example.com', 'www.yourdomain.com'], true)) {
            return $configured;
        }
        return AppConfig::baseUrl();
    }

    public static function local(): bool
    {
        $host = strtolower((string) parse_url(self::origin(), PHP_URL_HOST));
        return in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)
            || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')
            || (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
    }

    public static function indexable(): bool
    {
        return APP_ENV === 'production' && !self::local() && defined('APP_URL')
            && rtrim((string)APP_URL, '/') === self::origin() && str_starts_with(self::origin(), 'https://');
    }

    public static function url(string $path): string
    {
        return self::origin() . '/' . ltrim($path, '/');
    }

    public static function home(PDO $pdo): ?array
    {
        static $cache = [];
        $key = spl_object_id($pdo);
        if (!array_key_exists($key, $cache)) $cache[$key] = $pdo->query("SELECT * FROM landing_pages WHERE status = 'published' AND deleted_at IS NULL ORDER BY is_default DESC, created_at, id LIMIT 1")->fetch() ?: null;
        return $cache[$key];
    }

    public static function landingPath(PDO $pdo, array $page): string
    {
        $home = self::home($pdo);
        return $home && $home['id'] === $page['id'] ? '/' : '/p/' . rawurlencode($page['slug']);
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . self::url($path), true, 301);
        exit;
    }

    /** Consistent 404: correct status, never indexable, never a soft 200. */
    public static function notFound(string $message = 'Page not found'): never
    {
        http_response_code(404);
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: private, no-store');
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="en"><head><title>Page not found</title><meta name="robots" content="noindex, nofollow"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><main><h1>Page not found</h1><p>' . self::escape($message) . '</p><p><a href="/">Home</a></p></main></body></html>';
        exit;
    }

    public static function head(string $title, string $description, string $path, string $image = '', array $entities = [], bool $valuable = true): string
    {
        if (FORCE_HTTPS && !self::local() && str_starts_with(self::origin(), 'https://') && !AppConfig::isHttps()) self::redirect($path);
        $title = trim(strip_tags($title));
        $brand = Branding::name();
        if ($title === '') $title = Branding::value('seo_title', $brand);
        if ($description === '') $description = Branding::value('seo_description');
        if ($image === '') $image = Branding::image('brand_social_image') ?: Branding::image('brand_logo');
        if ($brand !== '' && mb_stripos($title, $brand) === false) $title .= ' | ' . $brand;
        $description = trim(preg_replace('/\s+/u', ' ', strip_tags($description)) ?? '');
        if ($description === '') $description = $title;
        $url = self::url($path);
        $valuable = $valuable && Branding::value('seo_noindex','0') !== '1' && !isset($_GET['preview']) && !isset($_GET['token']);
        $robots = $valuable && self::indexable() && http_response_code() < 400 ? 'index, follow, max-image-preview:large' : 'noindex, follow';
        header('X-Robots-Tag: ' . $robots);
        header('Cache-Control: private, no-store'); // HTML contains session-specific CSRF tokens.
        $html = '<title>' . self::escape($title) . '</title>' . "\n";
        foreach (['description' => $description, 'robots' => $robots, 'twitter:card' => $image ? 'summary_large_image' : 'summary', 'twitter:title' => $title, 'twitter:description' => $description] as $key => $value) {
            $html .= '<meta name="' . $key . '" content="' . self::escape($value) . '">' . "\n";
        }
        $html .= '<link rel="canonical" href="' . self::escape($url) . '">' . "\n";
        foreach (['og:type' => 'website', 'og:title' => $title, 'og:description' => $description, 'og:url' => $url, 'og:site_name' => $brand] as $key => $value) {
            $html .= '<meta property="' . $key . '" content="' . self::escape($value) . '">' . "\n";
        }
        if ($image !== '' && (str_starts_with($image, '/') || filter_var($image, FILTER_VALIDATE_URL))) {
            $image = str_starts_with($image, '/') ? self::url($image) : $image;
            $html .= '<meta property="og:image" content="' . self::escape($image) . '"><meta name="twitter:image" content="' . self::escape($image) . '">';
        }
        $entities[] = ['@type' => 'WebPage', '@id' => $url . '#page', 'url' => $url, 'name' => $title, 'description' => $description];
        if ($path === '/') $entities[] = ['@type'=>'WebSite','@id'=>self::origin().'#website','url'=>self::url('/'),'name'=>$brand];
        if ($path !== '/') $entities[] = ['@type'=>'BreadcrumbList','itemListElement'=>[['@type'=>'ListItem','position'=>1,'name'=>'Home','item'=>self::url('/')],['@type'=>'ListItem','position'=>2,'name'=>$title,'item'=>$url]]];
        $html .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $entities], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
        if (SEARCH_CONSOLE_VERIFICATION !== '') $html .= '<meta name="google-site-verification" content="' . self::escape(SEARCH_CONSOLE_VERIFICATION) . '">';
        if (BING_SITE_VERIFICATION !== '') $html .= '<meta name="msvalidate.01" content="' . self::escape(BING_SITE_VERIFICATION) . '">';
        $analytics = self::indexable() && preg_match('/^G-[A-Z0-9]+$/D', GA_MEASUREMENT_ID) ? GA_MEASUREMENT_ID : '';
        if ($analytics || RUM_ENABLED) $html .= '<script type="module" src="/js/observability.js" data-ga="' . self::escape($analytics) . '" data-rum="' . (RUM_ENABLED ? '1' : '0') . '" data-csrf="' . self::escape(function_exists('csrf_token') ? csrf_token() : '') . '"></script>';
        return $html . '<link rel="stylesheet" href="/css/accessibility.css">';
    }

    /** Only actual published content is discoverable; sitemap and navigation share this registry. */
    public static function pages(PDO $pdo): array
    {
        $defaultOwner=self::home($pdo)['admin_id'] ?? 'global';
        $pages = [['path' => '/', 'title' => 'Home', 'updated' => '', 'owner'=>$defaultOwner]];
        foreach ($pdo->query("SELECT * FROM landing_pages WHERE status = 'published' AND deleted_at IS NULL ORDER BY slug") as $page) {
            // Defense in depth for the publish-time AI gate (content-policy.php):
            // an AI-sourced page that somehow lacks a recorded human review or
            // sources must never reach the sitemap, even if it is published.
            $theme = is_array($page['theme'] ?? null) ? $page['theme'] : (json_decode($page['theme'] ?? '{}', true) ?: []);
            $prov = $theme['content_provenance'] ?? [];
            if (($prov['source'] ?? '') === 'ai' && (empty($prov['human_reviewed']) || empty($prov['sources']))) continue;
            $path = self::landingPath($pdo, $page);
            if ($path !== '/') $pages[] = ['path' => $path, 'title' => $page['title'], 'updated' => $page['updated_at'] ?? '', 'owner'=>$page['admin_id']];
        }
        foreach ($pdo->query('SELECT slug, title, updated_at, admin_id FROM pages WHERE is_published = 1 AND deleted_at IS NULL ORDER BY slug') as $page) {
            $pages[] = ['path' => '/page/' . rawurlencode($page['slug']), 'title' => $page['title'], 'updated' => $page['updated_at'] ?? '', 'owner'=>$page['admin_id']];
        }
        $pages[] = ['path' => '/shop', 'title' => 'Store', 'updated' => '', 'owner'=>$defaultOwner];
        foreach ($pdo->query("SELECT slug, name, updated_at, admin_id FROM products WHERE status = 'published' AND is_active = 1 AND slug IS NOT NULL AND slug <> '' ORDER BY slug") as $page) {
            $pages[] = ['path' => '/shop/product/' . rawurlencode($page['slug']), 'title' => $page['name'], 'updated' => $page['updated_at'] ?? '', 'owner'=>$page['admin_id']];
        }
        foreach ($pdo->query("SELECT c.slug, c.name, c.updated_at, c.admin_id FROM product_categories c WHERE c.is_active = 1 AND c.slug IS NOT NULL AND c.slug <> '' AND EXISTS (SELECT 1 FROM products p WHERE p.category_id = c.id AND p.status = 'published' AND p.is_active = 1) ORDER BY c.slug") as $page) {
            $pages[] = ['path' => '/shop/category/' . rawurlencode($page['slug']), 'title' => $page['name'], 'updated' => $page['updated_at'] ?? '', 'owner'=>$page['admin_id']];
        }
        $hidden=$pdo->query("SELECT COALESCE(admin_id,'global') FROM settings WHERE key_name='seo_noindex' AND value='1'")->fetchAll(PDO::FETCH_COLUMN);
        $pages=array_values(array_filter($pages,static fn($page)=>!in_array($page['owner'],$hidden,true)));
        // One URL per path: the home page, a landing page and a legacy page
        // must never emit the same loc twice.
        $seen = [];
        $pages = array_values(array_filter($pages, static function ($page) use (&$seen) {
            if (isset($seen[$page['path']])) return false;
            $seen[$page['path']] = true;
            return true;
        }));
        foreach ($pages as &$page) unset($page['owner']);
        unset($page);
        return $pages;
    }

    public static function navigation(PDO $pdo): string
    {
        $html = '<nav aria-label="Explore" class="public-links">';
        foreach (self::pages($pdo) as $page) {
            if (str_starts_with($page['path'], '/shop/')) continue;
            $html .= '<a href="' . self::escape($page['path']) . '">' . self::escape($page['title']) . '</a> ';
        }
        return $html . '</nav>';
    }
}
