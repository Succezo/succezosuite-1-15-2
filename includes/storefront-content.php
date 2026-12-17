<?php require_once __DIR__ . '/landing.php'; ?>
<nav aria-label="Breadcrumb" class="container py-3"><a href="/">Home</a> / <a href="/shop<?= $adminId ? '?admin_id='.rawurlencode($adminId) : '' ?>">Store</a><?php if ($catalogPath !== '/shop'): ?> / <?= e($catalogTitle) ?><?php endif; ?></nav>
<div class="container py-6">
<header class="shop-introduction"><p class="text-sm text-gray-600"><?= e(Branding::value('brand_tagline')) ?></p><h1 class="text-3xl font-bold mb-6"><?= e($catalogTitle) ?></h1><?php if (!$catalogProduct): ?><p class="text-gray-600 mb-6"><?= e($catalogDescription) ?></p><?php endif; ?></header>
<?php if ($catalogProduct): $productImages = json_decode($catalogProduct['images'] ?? '[]', true) ?: []; ?>
<article class="grid md:grid-cols-2 gap-8">
<div><?php foreach ($productImages as $i => $image): ?><?= Landing::image($image,$catalogProduct['name'],'w-full object-contain', $i === 0) ?><?php endforeach; ?></div>
<div><p class="mb-4"><?= nl2br(e($catalogProduct['description'] ?? '')) ?></p><p class="font-bold text-2xl mb-4"><?= e($catalogProduct['currency'] ?: 'USD') ?> <?= number_format((float)$catalogProduct['price'], 2) ?></p><button type="button" class="bg-brand-600 text-white px-6 py-3 rounded-lg" data-product-id="<?= e($catalogProduct['id']) ?>" <?= (int)($catalogProduct['stock'] ?? $product['stock'] ?? 0)<=0 && !($catalogProduct['allow_backorder'] ?? $product['allow_backorder'] ?? false) ? 'disabled aria-label="Out of stock"' : '' ?> onclick="addToCart(this.dataset.productId)">Add to cart</button></div>
</article>
<?php
$reviews = $pdo->prepare('SELECT customer_name, title, review, rating FROM product_reviews WHERE product_id=? AND is_approved=1 ORDER BY created_at DESC LIMIT 20');
$reviews->execute([$catalogProduct['id']]);
$features = json_decode($catalogProduct['features'] ?? '[]', true) ?: [];
?>
<?php if ($features): ?><section class="py-6"><h2 class="text-xl font-bold mb-3">Features</h2><ul class="list-disc pl-6"><?php foreach ($features as $feature): ?><li><?= e(is_scalar($feature) ? $feature : '') ?></li><?php endforeach; ?></ul></section><?php endif; ?>
<section class="py-6"><h2 class="text-xl font-bold mb-3">Customer reviews</h2><?php foreach ($reviews as $review): ?><article class="border-b py-3"><h3 class="font-bold"><?= e($review['title'] ?: $review['customer_name']) ?></h3><p><?= (int)$review['rating'] ?> / 5 · <?= e($review['customer_name']) ?></p><p><?= e($review['review']) ?></p></article><?php endforeach; ?></section>
<?php else: ?>
<nav aria-label="Product categories" class="flex flex-wrap gap-3 mb-6"><a href="/shop<?= e($catalogSuffix) ?>">All products</a><?php foreach ($catalogCategories as $category): ?><a href="/shop/category/<?= rawurlencode($category['slug']) ?><?= $adminId !== '' ? '?admin_id=' . rawurlencode($adminId) : '' ?>"><?= e($category['name']) ?></a><?php endforeach; ?></nav>
<form method="get" action="<?= e($catalogPath) ?>" class="flex gap-3 items-center mb-6"><input type="hidden" name="admin_id" value="<?= e($adminId) ?>"><input type="hidden" name="search" value="<?= e($search) ?>"><label for="catalog-sort">Sort products</label><select id="catalog-sort" name="sort" class="border rounded p-2"><?php foreach ([''=>'Newest first','oldest'=>'Oldest first','price_asc'=>'Price: low to high','price_desc'=>'Price: high to low','name_asc'=>'Name: A-Z','name_desc'=>'Name: Z-A'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= ($_GET['sort'] ?? '')===$value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select><button class="border rounded px-3 py-2">Apply</button><span><?= (int)$catalogCount ?> <?= $catalogCount===1 ? 'product' : 'products' ?></span></form>
<div id="products-container" class="grid gap-6 md:grid-cols-2 lg:grid-cols-4">
<?php foreach ($catalogProducts as $product): $images = json_decode($product['images'] ?? '[]', true) ?: []; $productUrl = '/shop/product/' . rawurlencode($product['slug']) . ($adminId !== '' ? '?admin_id=' . rawurlencode($adminId) : ''); ?>
<article class="product-card bg-white rounded-xl border border-gray-200 overflow-hidden p-4"><a href="<?= e($productUrl) ?>"><?php if ($images): ?><img src="<?= e($images[0]) ?>" alt="<?= e($product['name']) ?>" width="400" height="400" loading="lazy" decoding="async" class="w-full h-48 object-cover"><?php endif; ?><h2 class="font-bold my-3"><?= e($product['name']) ?></h2></a><p><?= e($product['currency'] ?: 'USD') ?> <?= number_format((float)$product['price'], 2) ?></p><button type="button" class="bg-brand-600 text-white px-4 py-2 rounded-lg mt-3" data-product-id="<?= e($product['id']) ?>" <?= (int)($catalogProduct['stock'] ?? $product['stock'] ?? 0)<=0 && !($catalogProduct['allow_backorder'] ?? $product['allow_backorder'] ?? false) ? 'disabled aria-label="Out of stock"' : '' ?> onclick="addToCart(this.dataset.productId)">Add to cart</button></article>
<?php endforeach; ?>
<?php if (!$catalogProducts): ?><p>No products found.</p><?php endif; ?>
</div>
<nav aria-label="Pagination" class="public-links"><?php for ($i = 1; $i <= (int)ceil($catalogCount / 24); $i++): $pageParams = ($adminId !== '' ? '&admin_id=' . rawurlencode($adminId) : '') . ($search !== '' ? '&search=' . rawurlencode($search) : '') . (!empty($_GET['sort']) ? '&sort='.rawurlencode($_GET['sort']) : ''); $pageHref = $i === 1 ? $catalogPath . ($pageParams !== '' ? '?' . ltrim($pageParams, '&') : '') : $catalogPath . '?page=' . $i . $pageParams; ?><a <?= $i === $catalogPage ? 'aria-current="page"' : '' ?> href="<?= e($pageHref) ?>"><?= $i ?></a><?php endfor; ?></nav>
<?php endif; ?>
</div>
