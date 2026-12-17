<?php
class Landing {
    private static bool $hasHero = false;
    public static function renderPage(array $blocks, string $title): string {
        self::$hasHero = false;
        $hasHero = (bool)array_filter($blocks, static fn($block) => ($block['type'] ?? '') === 'hero');
        $html = $hasHero ? '' : '<h1 class="text-3xl font-bold text-center py-8">' . htmlspecialchars($title) . '</h1>';
        foreach ($blocks as $index => $block) {
            if ($index === 0 && ($block['type'] ?? '') === 'image') $block['_priority'] = true;
            $html .= self::renderBlock($block);
        }
        $previous = 0;
        return preg_replace_callback('#<h([1-6])(\b[^>]*)>(.*?)</h\1>#s', static function ($match) use (&$previous) {
            $level = min((int)$match[1], $previous + 1);
            $previous = $level;
            return '<h' . $level . $match[2] . '>' . $match[3] . '</h' . $level . '>';
        }, $html);
    }
    public static function image(string $src, string $alt, string $classes = '', bool $priority = false): string {
        $size = '';
        $file = realpath(dirname(__DIR__) . '/' . ltrim(parse_url($src, PHP_URL_PATH) ?: '', '/'));
        if (!str_starts_with($src, '/') || !$file || !str_starts_with($file, realpath(dirname(__DIR__)) . DIRECTORY_SEPARATOR)) $file = false;
        if (str_starts_with($src, '/') && $file && str_starts_with($file, realpath(dirname(__DIR__)) . DIRECTORY_SEPARATOR) && is_file($file)) {
            $dimensions = @getimagesize($file);
            if ($dimensions) $size = ' width="' . (int)$dimensions[0] . '" height="' . (int)$dimensions[1] . '"';
        }
        $html = '<img src="' . htmlspecialchars($src) . '" alt="' . htmlspecialchars($alt) . '"' . $size . ($priority ? ' fetchpriority="high" loading="eager"' : ' loading="lazy"') . ' decoding="async" class="' . htmlspecialchars($classes) . '">';
        if ($file && is_file($file . '.variants.json')) {
            $variants = json_decode(file_get_contents($file . '.variants.json'), true) ?: [];
            $sources = '';
            foreach (['avif','webp'] as $format) {
                $set = [];
                foreach ($variants[$format] ?? [] as $variant) {
                    if (!preg_match('#^/(?:uploads|assets)/[^?<>]+$#D', $variant['src'] ?? '') || str_contains($variant['src'], '..')) continue;
                    $set[] = htmlspecialchars($variant['src']) . ' ' . (int)$variant['width'] . 'w';
                }
                if ($set) $sources .= '<source type="image/' . $format . '" srcset="' . implode(', ', $set) . '" sizes="(max-width: 640px) 100vw, 1200px">';
            }
            if ($sources) $html = '<picture>' . $sources . $html . '</picture>';
        }
        return $html;
    }
    public static function list($pdo, $adminId = null) {
        $q = "SELECT * FROM landing_pages WHERE 1=1";
        $params = [];
        if ($adminId) { $q .= " AND admin_id = ?"; $params[] = $adminId; }
        $q .= " ORDER BY updated_at DESC";
        $stmt = $pdo->prepare($q);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    public static function get($pdo, $id) {
        $stmt = $pdo->prepare("SELECT * FROM landing_pages WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
    public static function getBySlug($pdo, $slug) {
        $stmt = $pdo->prepare("SELECT * FROM landing_pages WHERE slug = ? AND status = 'published' AND deleted_at IS NULL LIMIT 1");
        $stmt->execute([$slug]);
        return $stmt->fetch();
    }
    public static function create($pdo, $data, $userId) {
        $id = generate_token(16);
        $stmt = $pdo->prepare("INSERT INTO landing_pages (id, title, slug, blocks, custom_css, theme, status, is_published, admin_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
        return $stmt->execute([$id, $data['title'], $data['slug'], $data['blocks'], $data['custom_css'], $data['theme'], $data['status'], $data['is_published'] ?? 0, $userId]);
    }
    public static function update($pdo, $id, $data, $adminId = null) {
        $fields = [];
        $params = [];
        foreach (['title','slug','blocks','custom_css','theme','status'] as $f) {
            if (isset($data[$f])) { $fields[] = "$f = ?"; $params[] = $data[$f]; }
        }
        $fields[] = "updated_at = NOW()";
        $params[] = $id;
        $where = "id = ?";
        if ($adminId !== null) { $where .= " AND admin_id = ?"; $params[] = $adminId; }
        return $pdo->prepare("UPDATE landing_pages SET " . implode(', ', $fields) . " WHERE $where")->execute($params);
    }
    public static function delete($pdo, $id, $adminId = null) {
        $where = "id = ?";
        $params = [$id];
        if ($adminId !== null) { $where .= " AND admin_id = ?"; $params[] = $adminId; }
        $stmt = $pdo->prepare("DELETE FROM landing_pages WHERE $where");
        return $stmt->execute($params);
    }
    public static function recordView($pdo, $pageId) {
        $pdo->prepare("UPDATE landing_pages SET views = views + 1, updated_at = updated_at WHERE id = ?")->execute([$pageId]);
    }
    public static function renderBlock($block) {
        $type = $block['type'] ?? '';
        $c = $block['content'] ?? [];
        $s = $block['styles'] ?? [];
        switch ($type) {
            case 'hero':
                $heading = self::$hasHero ? 'h2' : 'h1';
                self::$hasHero = true;
                return '<section class="py-20 px-6 text-center" style="background:linear-gradient(135deg,' . ($c['bgColor'] ?? '#667eea') . ',' . ($c['bgColor2'] ?? '#764ba2') . ');color:white"><div class="max-w-4xl mx-auto"><' . $heading . ' class="text-4xl sm:text-5xl lg:text-6xl font-bold mb-4">' . htmlspecialchars($c['heading'] ?? 'Welcome') . '</' . $heading . '><p class="text-xl mb-8 opacity-90">' . htmlspecialchars($c['subtitle'] ?? '') . '</p>' . (!empty($c['buttonText']) ? '<a href="' . htmlspecialchars($c['buttonLink'] ?? '/booking/') . '" class="inline-block px-8 py-3 bg-white text-blue-700 font-bold rounded-full">' . htmlspecialchars($c['buttonText']) . '</a>' : '') . '</div></section>';
            case 'heading':
                $level = in_array($c['level'] ?? '', ['h2','h3','h4','h5','h6'], true) ? $c['level'] : 'h2';
                return '<div class="py-8 px-6"><' . $level . ' class="text-3xl font-bold text-center">' . htmlspecialchars($c['text'] ?? 'Heading') . '</' . $level . '></div>';
            case 'text':
                return '<div class="py-6 px-6"><p class="text-gray-700 max-w-3xl mx-auto leading-relaxed">' . nl2br(htmlspecialchars($c['content'] ?? '')) . '</p></div>';
            case 'button':
                $cls = ($c['style'] ?? 'primary') === 'secondary' ? 'bg-gray-200 text-gray-800' : 'bg-blue-600 text-white';
                return '<div class="my-6 text-center"><a href="' . htmlspecialchars($c['link'] ?? '#') . '" class="inline-block px-6 py-3 ' . $cls . ' font-medium rounded-lg">' . htmlspecialchars($c['text'] ?? 'Click Me') . '</a></div>';
            case 'cta':
                return '<section class="py-16 px-6 text-center" style="background:linear-gradient(135deg,#3b82f6,#8b5cf6);color:white"><h2 class="text-4xl font-bold mb-3">' . htmlspecialchars($c['heading'] ?? 'Ready?') . '</h2><p class="text-lg mb-6">' . htmlspecialchars($c['subtitle'] ?? '') . '</p><a href="' . htmlspecialchars($c['buttonLink'] ?? '#') . '" class="inline-block px-8 py-3 bg-white text-blue-700 font-bold rounded-lg">' . htmlspecialchars($c['buttonText'] ?? 'Sign Up') . '</a></section>';
            case 'features':
                $items = [];
                for ($i = 1; $i <= 6; $i++) if (!empty($c['item' . $i])) $items[] = $c['item' . $i];
                $html = '<section class="py-12 px-6"><h3 class="text-2xl font-bold text-center mb-8">' . htmlspecialchars($c['title'] ?? 'Features') . '</h3><div class="grid grid-cols-1 md:grid-cols-3 gap-6 max-w-5xl mx-auto">';
                $icons = explode(',', $c['icons'] ?? '⭐,✅,🚀,💡,🎯,🌟');
                foreach ($items as $idx => $item) {
                    $html .= '<div class="text-center p-4"><div class="text-3xl mb-2">' . ($icons[$idx] ?? '⭐') . '</div><p class="font-medium">' . htmlspecialchars($item) . '</p></div>';
                }
                $html .= '</div></section>';
                return $html;
            case 'testimonial':
                if (empty($c['text']) || empty($c['author'])) return '';
                return '<section class="py-12 px-6 bg-gray-50"><div class="max-w-2xl mx-auto text-center"><i class="fas fa-quote-left text-3xl text-blue-300 mb-3"></i><p class="text-lg italic mb-4">"' . htmlspecialchars($c['text'] ?? '') . '"</p><p class="font-bold">' . htmlspecialchars($c['author'] ?? '') . '</p><p class="text-sm text-gray-500">' . htmlspecialchars($c['role'] ?? '') . '</p></div></section>';
            case 'columns':
                return '<div class="my-4 grid grid-cols-2 gap-4 px-6"><div class="p-4 bg-gray-50 rounded">' . nl2br(htmlspecialchars($c['left'] ?? '')) . '</div><div class="p-4 bg-gray-50 rounded">' . nl2br(htmlspecialchars($c['right'] ?? '')) . '</div></div>';
            case 'spacer':
                return '<div style="height:' . ($c['height'] ?? 40) . 'px"></div>';
            case 'image':
                return '<div class="px-6 py-4">' . self::image($c['src'] ?? '', $c['alt'] ?? '', 'max-w-full mx-auto rounded-lg', !empty($block['_priority'])) . '</div>';
            case 'form':
                return '<section class="py-12 px-6 bg-gray-50"><form class="max-w-md mx-auto bg-white p-6 rounded-xl shadow"><h3 class="text-xl font-bold mb-4">' . htmlspecialchars($c['heading'] ?? 'Sign Up') . '</h3><input type="text" aria-label="Name" placeholder="Name" class="w-full mb-3 px-3 py-2 border rounded-lg"><input type="email" aria-label="Email" placeholder="Email" class="w-full mb-3 px-3 py-2 border rounded-lg"><button class="w-full bg-blue-600 text-white py-2 rounded-lg font-medium">' . htmlspecialchars($c['submit'] ?? 'Submit') . '</button></form></section>';
            case 'video':
                $url = $c['url'] ?? '';
                if (preg_match('/youtube\.com\/watch\?v=([\w-]+)/', $url, $m)) $url = 'https://www.youtube.com/embed/' . $m[1];
                return '<div class="my-6 px-6"><div class="max-w-3xl mx-auto"><iframe title="Video" loading="lazy" src="' . htmlspecialchars($url) . '" class="w-full aspect-video rounded-lg" allowfullscreen></iframe></div></div>';
            case 'gallery':
                $html = '<div class="my-4 grid grid-cols-2 sm:grid-cols-3 gap-2 px-6">';
                for ($i = 1; $i <= 6; $i++) { if (!empty($c['img' . $i])) $html .= self::image($c['img' . $i], $c['alt' . $i] ?? '', 'w-full h-48 object-cover rounded-lg'); }
                $html .= '</div>';
                return $html;
            case 'booking_form':
                return '<section id="book" class="my-8 mx-auto max-w-2xl p-6 border-2 border-blue-500 rounded-xl text-center"><h3 class="text-xl font-bold mb-4">' . htmlspecialchars($c['heading'] ?? 'Book Appointment') . '</h3><p class="text-gray-500 text-sm mb-4">Select a service, date & time to book</p><a href="/booking/" class="inline-block bg-blue-600 text-white px-6 py-3 rounded-lg">Book appointment</a></section>';
            case 'chat_wizard':
                return '<div class="my-6 p-4 bg-green-50 border-2 border-green-400 rounded-xl mx-auto max-w-2xl"><div class="flex items-center gap-3 mb-2"><span class="w-9 h-9 bg-green-500 rounded-full flex items-center justify-center text-white">💬</span><div><strong>' . htmlspecialchars($c['title'] ?? 'Chat') . '</strong><p class="text-xs text-gray-500">' . htmlspecialchars($c['subtitle'] ?? '') . '</p></div></div><div class="bg-white rounded-lg p-3 text-sm">' . htmlspecialchars($c['welcomeMsg'] ?? 'Hi! How can we help?') . '</div></div>';
            case 'whatsapp_float':
                $phone = preg_replace('/[^0-9]/', '', $c['phone'] ?? '');
                $msg = urlencode($c['message'] ?? 'Hello!');
                if ($phone) return '<div class="fixed bottom-5 right-5 z-50"><a href="https://wa.me/' . $phone . '?text=' . $msg . '" target="_blank" class="flex items-center gap-2 bg-green-500 text-white px-4 py-3 rounded-full shadow-lg hover:bg-green-600 transition"><i class="fab fa-whatsapp text-xl"></i><span class="text-sm font-medium">' . htmlspecialchars($c['text'] ?? 'Chat') . '</span></a></div>';
                return '<div class="p-4 bg-green-50 border border-green-400 rounded-xl text-center">WhatsApp: ' . htmlspecialchars($c['phone'] ?? '') . '</div>';
            case 'map':
                return '<div class="my-4 px-6"><div class="bg-gray-200 rounded-lg flex items-center justify-center text-gray-500" style="height:' . ($c['height'] ?? 300) . 'px">🗺 ' . htmlspecialchars($c['address'] ?? 'Map') . '</div></div>';
            case 'counter':
                $vals = explode(',', $c['values'] ?? '0');
                $lbls = explode(',', $c['labels'] ?? '');
                $html = '<section class="py-12 px-6 text-white" style="background:' . ($c['bgColor'] ?? '#3b82f6') . '"><div class="grid grid-cols-2 md:grid-cols-4 gap-4 max-w-4xl mx-auto text-center">';
                foreach ($vals as $i => $v) $html .= '<div><div class="text-3xl font-bold">' . htmlspecialchars($v) . '</div><div class="text-sm opacity-80">' . htmlspecialchars($lbls[$i] ?? '') . '</div></div>';
                $html .= '</div></section>';
                return $html;
            case 'pricing':
                $plans = explode(',', $c['plans'] ?? '');
                $prices = explode(',', $c['prices'] ?? '');
                $html = '<section class="py-12 px-6"><h3 class="text-2xl font-bold text-center mb-8">' . htmlspecialchars($c['title'] ?? 'Pricing') . '</h3><div class="flex gap-4 justify-center flex-wrap max-w-4xl mx-auto">';
                foreach ($plans as $j => $p) {
                    $hl = ($c['highlighted'] ?? '') == (string)$j;
                    $html .= '<div class="border-2 ' . ($hl ? 'border-blue-500 shadow-lg' : 'border-gray-200') . ' rounded-xl p-6 min-w-48 text-center' . ($hl ? ' transform scale-105' : '') . '"><div class="font-bold">' . htmlspecialchars($p) . '</div><div class="text-3xl font-bold text-blue-600 my-2">' . htmlspecialchars($prices[$j] ?? '$0') . '</div></div>';
                }
                $html .= '</div></section>';
                return $html;
            case 'faq':
                $items = explode(',', $c['items'] ?? '');
                $html = '<section class="my-6 max-w-2xl mx-auto px-6"><h3 class="text-xl font-bold text-center mb-4">' . htmlspecialchars($c['title'] ?? 'FAQ') . '</h3>';
                foreach ($items as $item) {
                    $parts = explode('|', $item, 2);
                    $html .= '<details class="border rounded-lg mb-2 p-3"><summary class="font-medium cursor-pointer text-sm">' . htmlspecialchars($parts[0]) . '</summary><p class="text-sm text-gray-500 mt-2">' . htmlspecialchars($parts[1] ?? '') . '</p></details>';
                }
                $html .= '</section>';
                return $html;
            case 'team':
                $members = explode(',', $c['members'] ?? '');
                $html = '<section class="py-12 px-6 text-center"><h3 class="text-xl font-bold mb-6">' . htmlspecialchars($c['title'] ?? 'Our Team') . '</h3><div class="flex gap-4 justify-center flex-wrap">';
                foreach ($members as $m) {
                    $p = explode('|', $m, 2);
                    $html .= '<div class="text-center"><div class="w-16 h-16 bg-gray-200 rounded-full mx-auto mb-2 flex items-center justify-center text-2xl">👤</div><p class="text-sm font-medium">' . htmlspecialchars($p[0]) . '</p><p class="text-xs text-gray-500">' . htmlspecialchars($p[1] ?? '') . '</p></div>';
                }
                $html .= '</div></section>';
                return $html;
            case 'services':
                $svcs = explode(',', $c['items'] ?? '');
                $html = '<section class="py-12 px-6"><h3 class="text-2xl font-bold text-center mb-8">' . htmlspecialchars($c['title'] ?? 'Services') . '</h3><div class="grid grid-cols-1 sm:grid-cols-3 gap-4 max-w-4xl mx-auto">';
                foreach ($svcs as $svc) {
                    $html .= '<div class="p-4 border rounded-xl text-center hover:shadow-lg transition"><div class="w-12 h-12 bg-blue-100 rounded-lg mx-auto mb-3 flex items-center justify-center text-xl">🛎</div><div class="font-medium">' . htmlspecialchars($svc) . '</div></div>';
                }
                $html .= '</div></section>';
                return $html;
            case 'custom_html':
                return '<div class="my-4">' . ($c['html'] ?? '') . '</div>';
            case 'divider':
                return '<hr style="border:none;border-top:' . ($c['thickness'] ?? 1) . 'px ' . ($c['style'] ?? 'solid') . ' ' . ($c['color'] ?? '#e2e8f0') . '" class="my-4">';
            case 'footer':
                return '<footer class="py-6 px-6 text-center text-sm rounded-lg" style="background:' . ($c['bgColor'] ?? '#1e293b') . ';color:' . ($c['textColor'] ?? '#94a3b8') . '">' . nl2br(htmlspecialchars($c['copyright'] ?? '')) . '</footer>';
            default:
                return '';
        }
    }
    public static function renderBlockPreview($type, $content = [], $styles = []) {
        return '<div class="block-preview">' . self::renderBlock(['type' => $type, 'content' => $content, 'styles' => $styles]) . '</div>';
    }
}
?>
