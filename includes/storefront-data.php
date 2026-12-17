<?php
// Server-render the same published catalog used by the storefront API.
$pdo = Database::getConnection();
$catalogPage = max(1, (int)($_GET['page'] ?? 1));
$catalogProduct = null;
if ($viewType === 'product' && $productId === '' && $productSlug === '') { Seo::notFound('Product not found'); }
$catalogCategory = null;
$catalogPath = '/shop';
$catalogTitle = 'Store';
$catalogDescription = 'Browse available products.';
$catalogEntities = [];
$catalogImage = '';
$catalogParams = [];
$catalogWhere = "p.is_active = 1 AND p.status = 'published'";
if ($adminId !== '') { $catalogWhere .= ' AND p.admin_id = ?'; $catalogParams[] = $adminId; }
if ($productId !== '' || $productSlug !== '') {
    $q = $pdo->prepare('SELECT p.* FROM products p WHERE ' . $catalogWhere . ' AND p.' . ($productId !== '' ? 'id' : 'slug') . ' = ?');
    $q->execute([...$catalogParams, $productId ?: $productSlug]);
    $catalogProduct = $q->fetch();
    if (!$catalogProduct) { Seo::notFound('Product not found'); }
    $viewType = 'product';
    $catalogPath = '/shop/product/' . rawurlencode($catalogProduct['slug']);
    $catalogTitle = $catalogProduct['meta_title'] ?: $catalogProduct['name'];
    $catalogDescription = $catalogProduct['meta_description'] ?: $catalogProduct['short_description'] ?: $catalogProduct['description'] ?: $catalogProduct['name'];
    $catalogImage = (json_decode($catalogProduct['images'] ?? '[]', true) ?: [])[0] ?? '';
    $catalogEntities[] = ['@type'=>'Product', 'name'=>$catalogProduct['name'], 'description'=>strip_tags($catalogProduct['description'] ?? ''), 'url'=>Seo::url($catalogPath), 'offers'=>['@type'=>'Offer', 'url'=>Seo::url($catalogPath), 'price'=>(string)$catalogProduct['price'], 'priceCurrency'=>$catalogProduct['currency'] ?: 'USD', 'availability'=>(int)$catalogProduct['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock']];
} elseif ($categorySlug !== '') {
    $q = $pdo->prepare('SELECT * FROM product_categories WHERE slug = ? AND is_active = 1' . ($adminId !== '' ? ' AND admin_id = ?' : '') . ' LIMIT 1');
    $q->execute($adminId !== '' ? [$categorySlug, $adminId] : [$categorySlug]);
    $catalogCategory = $q->fetch();
    if (!$catalogCategory) { Seo::notFound('Category not found'); }
    $catalogWhere .= ' AND p.category_id = ?'; $catalogParams[] = $catalogCategory['id'];
    $catalogPath = '/shop/category/' . rawurlencode($catalogCategory['slug']);
    $catalogTitle = $catalogCategory['name'];
    $catalogDescription = $catalogCategory['description'] ?: $catalogTitle;
}
$brandOwner=$catalogProduct['admin_id'] ?? $catalogCategory['admin_id'] ?? ($adminId ?: (Seo::home($pdo)['admin_id'] ?? 'global'));
Branding::useOwner($brandOwner);
if (!$catalogProduct && !$catalogCategory && $adminId==='' && $brandOwner!=='global') { $catalogWhere.=' AND p.admin_id=?'; $catalogParams[]=$brandOwner; }
if ($catalogPath==='/shop' && !$catalogProduct) { $catalogTitle=Branding::value('shop_heading') ?: Branding::value('seo_title') ?: Branding::name().' store'; $catalogDescription=Branding::value('shop_description') ?: Branding::value('seo_description') ?: 'Browse available products.'; }
$shopSettings['currency']=Branding::value('shop_currency','USD');
$shopSettings['tax_rate']=(float)Branding::value('shop_tax_rate','0');
if ($search !== '') { $catalogWhere .= ' AND (p.name LIKE ? OR p.description LIKE ?)'; $catalogParams[] = '%' . $search . '%'; $catalogParams[] = '%' . $search . '%'; }
$q = $pdo->prepare('SELECT COUNT(*) FROM products p WHERE ' . $catalogWhere);
$q->execute($catalogParams); $catalogCount = (int)$q->fetchColumn();
if ($catalogPage > 1 && ($catalogPage - 1) * 24 >= $catalogCount) { Seo::notFound('This shop page does not exist.'); }
$catalogSort = ['price_asc'=>'p.price ASC','price_desc'=>'p.price DESC','name_asc'=>'p.name ASC','name_desc'=>'p.name DESC','oldest'=>'p.created_at ASC'][$_GET['sort'] ?? ''] ?? 'p.created_at DESC';
$q = $pdo->prepare('SELECT p.* FROM products p WHERE ' . $catalogWhere . ' ORDER BY ' . $catalogSort . ', p.id LIMIT 24 OFFSET ' . (($catalogPage - 1) * 24));
$q->execute($catalogParams); $catalogProducts = $q->fetchAll();
$q = $pdo->prepare('SELECT * FROM product_categories WHERE is_active = 1' . ($brandOwner !== 'global' ? ' AND admin_id = ?' : '') . ' ORDER BY sort_order, name');
$q->execute($brandOwner !== 'global' ? [$brandOwner] : []); $catalogCategories = $q->fetchAll();
$catalogSuffix = $adminId !== '' ? '?admin_id=' . rawurlencode($adminId) : '';
if ($catalogPage > 1) $catalogSuffix .= ($catalogSuffix ? '&' : '?') . 'page=' . $catalogPage;
// Canonical strips faceted parameters: a search or sort view is a duplicate
// of the clean listing, never a separate indexable URL (the head already
// marks search/sort views noindex). admin_id and page are kept: admin_id is
// the store's identity and page is a distinct paginated listing.
$catalogCanonical = $catalogPath . $catalogSuffix;
if (in_array($viewType, ['cart', 'checkout'], true)) $catalogCanonical = '/shop?view=' . $viewType . ($adminId !== '' ? '&admin_id=' . rawurlencode($adminId) : '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && in_array($viewType, ['shop', 'product'], true) && $search === '' && (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== $catalogPath || ($catalogPage === 1 && isset($_GET['page'])))) Seo::redirect($catalogCanonical);
