<?php
/**
 * SuccezoSuite - Shop / E-Commerce API
 * Products, categories, cart, orders, reviews, coupons, wishlist, checkout, shipping
 */
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $input['action'] ?? ($_GET['action'] ?? '');

function jsonResponse($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}
function jsonError($msg, $code = 400) {
    global $pdo;
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => $msg], $code);
}
function fmtCurrency($amount, $currency = 'USD') {
    $s = ['USD'=>'$','EUR'=>'EUR','GBP'=>'GBP','INR'=>'INR','AUD'=>'A$','CAD'=>'C$'];
    return ($s[$currency] ?? '$') . number_format((float)$amount, 2);
}
function getSessionId() {
    return session_id() ?: ($_COOKIE[session_name()] ?? bin2hex(random_bytes(16)));
}

try {
    $pdo = Database::getConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = strtolower(trim($action));
        switch ($action) {

            case 'list_products': {
                $adminId = $_GET['admin_id'] ?? '';
                $categorySlug = $_GET['category'] ?? '';
                $search = trim($_GET['search'] ?? '');
                $featured = isset($_GET['featured']) ? (bool)$_GET['featured'] : false;
                $page = max(1, (int)($_GET['page'] ?? 1));
                $limit = min(48, max(1, (int)($_GET['limit'] ?? 12)));
                $offset = ($page - 1) * $limit;
                $sort = $_GET['sort'] ?? 'newest';
                $where = ["p.is_active=1", "p.status='published'"];
                $params = [];
                if ($adminId) { $where[] = "p.admin_id=?"; $params[] = $adminId; }
                if ($categorySlug) { $where[] = "pc.slug=?"; $params[] = $categorySlug; }
                if ($featured) { $where[] = "p.is_featured=1"; }
                if ($search) {
                    $where[] = "(p.name LIKE ? OR p.description LIKE ? OR p.sku LIKE ? OR p.tags LIKE ?)";
                    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
                }
                $orderBy = match($sort) {
                    'price_asc'  => "p.price ASC",
                    'price_desc' => "p.price DESC",
                    'name_asc'   => "p.name ASC",
                    'name_desc'  => "p.name DESC",
                    'newest'     => "p.created_at DESC",
                    'oldest'     => "p.created_at ASC",
                    'popular'    => "p.views DESC",
                    default      => "p.created_at DESC",
                };
                $whereSql = implode(' AND ', $where);
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN product_categories pc ON p.category_id=pc.id WHERE $whereSql");
                $countStmt->execute($params);
                $total = (int)$countStmt->fetchColumn();
                $stmt = $pdo->prepare("SELECT p.*, pc.name as category_name, pc.slug as category_slug, COALESCE(AVG(r.rating),0) as avg_rating, COUNT(DISTINCT r.id) as review_count FROM products p LEFT JOIN product_categories pc ON p.category_id=pc.id LEFT JOIN product_reviews r ON r.product_id=p.id AND r.is_approved=1 WHERE $whereSql GROUP BY p.id ORDER BY $orderBy LIMIT $limit OFFSET $offset");
                $stmt->execute($params);
                $products = $stmt->fetchAll();
                foreach ($products as &$prod) {
                    $prod['images'] = json_decode($prod['images'] ?? '[]', true) ?: [];
                    $prod['variants'] = json_decode($prod['variants'] ?? '[]', true) ?: [];
                    $prod['tags'] = json_decode($prod['tags'] ?? '[]', true) ?: [];
                    $prod['avg_rating'] = round((float)$prod['avg_rating'], 1);
                    $prod['formatted_price'] = fmtCurrency($prod['price'], $prod['currency'] ?? 'USD');
                    if ($prod['compare_price']) {
                        $prod['formatted_compare_price'] = fmtCurrency($prod['compare_price']);
                        $prod['discount_percent'] = round((1 - $prod['price'] / $prod['compare_price']) * 100);
                    }
                }
                jsonResponse(['products'=>$products,'pagination'=>['page'=>$page,'limit'=>$limit,'total'=>$total,'total_pages'=>(int)ceil($total/$limit)]]);
            }

            case 'get_product': {
                $id = $_GET['id'] ?? '';
                $slug = $_GET['slug'] ?? '';
                if ($id) $stmt = $pdo->prepare("SELECT * FROM products WHERE id=? AND is_active=1 AND status='published'");
                elseif ($slug) $stmt = $pdo->prepare("SELECT * FROM products WHERE slug=? AND is_active=1 AND status='published'");
                else jsonError('Product ID or slug required');
                $stmt->execute([$id ?: $slug]);
                $product = $stmt->fetch();
                if (!$product) jsonError('Product not found', 404);
                $pdo->prepare("UPDATE products SET views=COALESCE(views,0)+1, updated_at=updated_at WHERE id=?")->execute([$product['id']]);
                $product['images'] = json_decode($product['images'] ?? '[]', true) ?: [];
                $product['variants'] = json_decode($product['variants'] ?? '[]', true) ?: [];
                $product['attributes'] = json_decode($product['attributes'] ?? '{}', true) ?: [];
                $product['features'] = json_decode($product['features'] ?? '[]', true) ?: [];
                $product['dimensions'] = json_decode($product['dimensions'] ?? '{}', true) ?: [];
                $product['tags'] = json_decode($product['tags'] ?? '[]', true) ?: [];
                $product['formatted_price'] = fmtCurrency($product['price'], $product['currency'] ?? 'USD');
                if ($product['compare_price']) $product['formatted_compare_price'] = fmtCurrency($product['compare_price']);
                if ($product['category_id']) {
                    $cat = $pdo->prepare("SELECT * FROM product_categories WHERE id=?");
                    $cat->execute([$product['category_id']]);
                    $product['category'] = $cat->fetch();
                }
                $rev = $pdo->prepare("SELECT * FROM product_reviews WHERE product_id=? AND is_approved=1 ORDER BY created_at DESC LIMIT 20");
                $rev->execute([$product['id']]);
                $reviews = $rev->fetchAll();
                $ratingDist = [5=>0,4=>0,3=>0,2=>0,1=>0];
                $totalRating = 0;
                foreach ($reviews as $rv) { $ratingDist[(int)$rv['rating']]++; $totalRating += (int)$rv['rating']; }
                $product['reviews'] = $reviews;
                $product['avg_rating'] = count($reviews) > 0 ? round($totalRating/count($reviews),1) : 0;
                $product['review_count'] = count($reviews);
                $product['rating_distribution'] = $ratingDist;
                jsonResponse(['product' => $product]);
            }

            case 'list_categories': {
                $adminId = $_GET['admin_id'] ?? '';
                $where = "is_active=1"; $params = [];
                if ($adminId) { $where .= " AND admin_id=?"; $params[] = $adminId; }
                $stmt = $pdo->prepare("SELECT *, (SELECT COUNT(*) FROM products WHERE category_id=product_categories.id AND is_active=1) as product_count FROM product_categories WHERE $where ORDER BY sort_order ASC, name ASC");
                $stmt->execute($params);
                jsonResponse(['categories' => $stmt->fetchAll()]);
            }

            case 'list_reviews': {
                $productId = $_GET['product_id'] ?? '';
                if (!$productId) jsonError('product_id required');
                $stmt = $pdo->prepare("SELECT * FROM product_reviews WHERE product_id=? AND is_approved=1 ORDER BY helpful_count DESC, created_at DESC LIMIT 50");
                $stmt->execute([$productId]);
                jsonResponse(['reviews' => $stmt->fetchAll()]);
            }

            case 'validate_coupon': {
                $code = strtoupper(trim($_GET['code'] ?? ''));
                $amount = (float)($_GET['amount'] ?? 0);
                if (!$code) jsonError('Coupon code required');
                $stmt = $pdo->prepare("SELECT * FROM coupons WHERE code=? AND is_active=1");
                $stmt->execute([$code]);
                $coupon = $stmt->fetch();
                if (!$coupon) jsonError('Invalid coupon code');
                $now = date('Y-m-d H:i:s');
                if ($coupon['starts_at'] && $coupon['starts_at'] > $now) jsonError('Coupon not yet active');
                if ($coupon['expires_at'] && $coupon['expires_at'] < $now) jsonError('Coupon expired');
                if ($coupon['usage_limit'] && $coupon['used_count'] >= $coupon['usage_limit']) jsonError('Coupon usage limit reached');
                if ($coupon['min_amount'] && $amount < $coupon['min_amount']) jsonError("Minimum order: " . fmtCurrency($coupon['min_amount']));
                $discount = 0;
                if ($coupon['type'] === 'percentage') {
                    $discount = $amount * ($coupon['value'] / 100);
                    if ($coupon['max_discount']) $discount = min($discount, $coupon['max_discount']);
                } elseif ($coupon['type'] === 'fixed_amount') {
                    $discount = min($coupon['value'], $amount);
                }
                jsonResponse(['success'=>true,'coupon'=>['id'=>$coupon['id'],'code'=>$coupon['code'],'type'=>$coupon['type'],'discount'=>round($discount,2),'formatted_discount'=>fmtCurrency($discount),'free_shipping'=>$coupon['type']==='free_shipping']]);
            }

            case 'search': {
                $query = trim($_GET['q'] ?? '');
                if (strlen($query) < 2) jsonError('Search query too short');
                $params = ["%$query%", "%$query%", "%$query%", "%$query%"];
                $where = "(p.name LIKE ? OR p.description LIKE ? OR p.sku LIKE ? OR p.tags LIKE ?) AND p.is_active=1 AND p.status='published'";
                if (!empty($_GET['admin_id'])) { $where.=' AND p.admin_id=?'; $params[]=$_GET['admin_id']; }
                $stmt = $pdo->prepare("SELECT p.*, pc.name as category_name, COALESCE(AVG(r.rating),0) as avg_rating FROM products p LEFT JOIN product_categories pc ON p.category_id=pc.id LEFT JOIN product_reviews r ON r.product_id=p.id AND r.is_approved=1 WHERE $where GROUP BY p.id ORDER BY p.views DESC, p.created_at DESC LIMIT 24");
                $stmt->execute($params);
                $results = $stmt->fetchAll();
                foreach ($results as &$r) { $r['images'] = json_decode($r['images'] ?? '[]', true) ?: []; $r['formatted_price'] = fmtCurrency($r['price'],$r['currency'] ?? 'USD'); }
                jsonResponse(['results' => $results, 'query' => $query]);
            }

            default:
                jsonError("Invalid action");
        }
        exit;
    }

    $publicActions = ['list_cart','add_to_cart','update_cart','remove_from_cart','clear_cart','create_order'];
    if (in_array($action, $publicActions, true)) {
        guard_public_booking();
        $user = ['id'=>null];
        $adminId = null;
    } else {
        $user = requireAuth();
        guard_api();
        $adminId = $user['id'];
    }

    switch ($action) {
        case 'get_shop_settings':
            jsonResponse(['settings'=>['currency'=>get_setting('shop_currency','USD',$adminId),'tax_rate'=>(float)get_setting('shop_tax_rate',0,$adminId),'shipping_cost'=>(float)get_setting('shop_shipping_cost',0,$adminId)]]);
        case 'save_shop_settings': {
            require_account_access('settings',true);
            $currency=$input['currency'] ?? '';
            if (!in_array($currency,['USD','EUR','GBP','INR','AUD','CAD'],true)) jsonError('Choose a supported currency');
            $tax=filter_var($input['tax_rate'] ?? null,FILTER_VALIDATE_FLOAT);
            $shipping=filter_var($input['shipping_cost'] ?? null,FILTER_VALIDATE_FLOAT);
            if ($tax===false || $tax<0 || $tax>100 || $shipping===false || $shipping<0 || $shipping>1000000) jsonError('Invalid tax or shipping cost');
            $pdo->beginTransaction();
            foreach (['shop_currency'=>$currency,'shop_tax_rate'=>round($tax,2),'shop_shipping_cost'=>round($shipping,2)] as $key=>$value) set_setting($pdo,$key,$value,$adminId);
            $pdo->commit();
            jsonResponse(['saved'=>true]);
        }
        case 'create_product': {
            if (trim($input['name'] ?? '') === '' || (float)($input['price'] ?? 0) < 0) jsonError('Product name and nonnegative price required');
            $slug = strtolower(preg_replace('/[^a-z0-9-]/', '-', $input['name'] ?? ''));
            $slug .= '-' . substr(bin2hex(random_bytes(4)), 0, 8);
            // V1.4: stock_quantity mirrors stock from creation, so POS/inventory see the same level.
            $stmt = $pdo->prepare("INSERT INTO products (id,admin_id,name,slug,description,short_description,price,compare_price,cost_price,sku,category_id,tags,images,variants,attributes,features,weight,dimensions,meta_title,meta_description,status,is_featured,is_digital,stock,stock_quantity) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $productId = generate_token();
            $stmt->execute([$productId,$adminId,$input['name'],$slug,$input['description']??'',$input['short_description']??'',$input['price']??0,$input['compare_price']??null,$input['cost_price']??null,$input['sku']??'',$input['category_id']??null,json_encode($input['tags']??[]),json_encode($input['images']??[]),json_encode($input['variants']??[]),json_encode($input['attributes']??[]),json_encode($input['features']??[]),$input['weight']??null,json_encode($input['dimensions']??[]),$input['seo_title']??'',$input['seo_description']??'',$input['status']??'draft',$input['is_featured']??0,$input['is_digital']??0,$input['stock']??0,$input['stock']??0]);
            $currency=$input['currency'] ?? get_setting('shop_currency','USD',$adminId);
            if (!in_array($currency,['USD','EUR','GBP','INR','AUD','CAD'],true)) $currency='USD';
            $pdo->prepare('UPDATE products SET currency=? WHERE id=?')->execute([$currency,$productId]);
            jsonResponse(['id' => $productId]);
        }

        case 'update_product': {
            $id = $input['id'] ?? '';
            if (!$id) jsonError('Product ID required');
            $allowed = ['name','slug','description','short_description','price','compare_price','cost_price','sku','category_id','tags','images','variants','attributes','features','weight','dimensions','seo_title','seo_description','meta_json','status','is_active','is_featured','is_digital','stock','low_stock_threshold','track_inventory','allow_backorder'];
            $updates = []; $params = [];
            foreach ($allowed as $field) {
                if (isset($input[$field])) {
                    if (in_array($field, ['tags','images','variants','attributes','features','dimensions','meta_json'])) { $updates[] = "$field=?"; $params[] = json_encode($input[$field]); }
                    else { $column = ['seo_title'=>'meta_title','seo_description'=>'meta_description'][$field] ?? $field; $updates[] = "$column=?"; $params[] = $input[$field]; }
                }
            }
            $params[] = $id;
            $params[] = $adminId;
            if (!$updates) jsonError('No product changes supplied');
            $chk = $pdo->prepare("SELECT COUNT(*) FROM products WHERE id=? AND admin_id=?");
            $chk->execute([$id, $adminId]);
            if ((int)$chk->fetchColumn() === 0) jsonError('Product not found', 404);
            $pdo->prepare("UPDATE products SET " . implode(',', $updates) . " WHERE id=? AND admin_id=?")->execute($params);
            // V1.4: keep POS/inventory stock_quantity in step when shop stock is edited.
            if (isset($input['stock'])) $pdo->prepare('UPDATE products SET stock_quantity=stock WHERE id=? AND admin_id=?')->execute([$id, $adminId]);
            jsonResponse(['updated' => true]);
        }

        case 'delete_product': {
            $id = $input['id'] ?? '';
            if (!$id) jsonError('Product ID required');
            $stmt = $pdo->prepare("DELETE FROM products WHERE id=? AND admin_id=?");
            $stmt->execute([$id, $adminId]);
            if ($stmt->rowCount() === 0) jsonError('Product not found', 404);
            jsonResponse(['deleted' => true]);
        }

        case 'list_products_admin': {
            $page = max(1, (int)($input['page'] ?? 1));
            $limit = min(100, (int)($input['limit'] ?? 25));
            $offset = ($page - 1) * $limit;
            $search = trim($input['search'] ?? '');
            $status = $input['status'] ?? '';
            $where = ["admin_id=?"]; $params = [$adminId];
            if ($search) { $where[] = "(name LIKE ? OR sku LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
            if ($status) { $where[] = "status=?"; $params[] = $status; }
            $whereSql = implode(' AND ', $where);
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE $whereSql");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();
            $stmt = $pdo->prepare("SELECT p.*, pc.name as category_name FROM products p LEFT JOIN product_categories pc ON p.category_id=pc.id WHERE $whereSql ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
            $stmt->execute($params);
            $products = $stmt->fetchAll();
            foreach ($products as &$p) { $p['images'] = json_decode($p['images'] ?? '[]', true) ?: []; $p['variants'] = json_decode($p['variants'] ?? '[]', true) ?: []; }
            jsonResponse(['products' => $products, 'total' => $total, 'page' => $page]);
        }

        case 'create_category': {
            $slug = strtolower(preg_replace('/[^a-z0-9-]/', '-', $input['name'] ?? ''));
            $stmt = $pdo->prepare("INSERT INTO product_categories (admin_id,name,slug,description,image,parent_id,sort_order) VALUES (?,?,?,?,?,?,?)");
            $stmt->execute([$adminId,$input['name'],$slug,$input['description']??'',$input['image']??null,$input['parent_id']??null,(int)($input['sort_order']??0)]);
            jsonResponse(['id' => $pdo->lastInsertId()]);
        }

        case 'update_category': {
            $id = $input['id'] ?? '';
            $allowed = ['name','slug','description','image','parent_id','is_active','sort_order'];
            $updates = []; $params = [];
            foreach ($allowed as $f) { if (isset($input[$f])) { $updates[] = "$f=?"; $params[] = $input[$f]; } }
            $params[] = $id; $params[] = $adminId;
            $chk = $pdo->prepare("SELECT COUNT(*) FROM product_categories WHERE id=? AND admin_id=?");
            $chk->execute([$id, $adminId]);
            if ((int)$chk->fetchColumn() === 0) jsonError('Category not found', 404);
            $pdo->prepare("UPDATE product_categories SET " . implode(',', $updates) . " WHERE id=? AND admin_id=?")->execute($params);
            jsonResponse(['updated' => true]);
        }

        case 'delete_category': {
            $id = $input['id'] ?? '';
            // V1.4: parent-clearing was unscoped — it touched other businesses' categories with the same parent id.
            $pdo->prepare("UPDATE product_categories SET parent_id=NULL WHERE parent_id=? AND admin_id=?")->execute([$id, $adminId]);
            $pdo->prepare("UPDATE products SET category_id=NULL WHERE category_id=? AND admin_id=?")->execute([$id, $adminId]);
            $stmt = $pdo->prepare("DELETE FROM product_categories WHERE id=? AND admin_id=?");
            $stmt->execute([$id, $adminId]);
            if ($stmt->rowCount() === 0) jsonError('Category not found', 404);
            jsonResponse(['deleted' => true]);
        }

        case 'list_categories_admin': {
            $stmt = $pdo->prepare("SELECT *, (SELECT COUNT(*) FROM products WHERE category_id=product_categories.id) as product_count FROM product_categories WHERE admin_id=? ORDER BY sort_order ASC, name ASC");
            $stmt->execute([$adminId]);
            jsonResponse(['categories' => $stmt->fetchAll()]);
        }

        case 'list_cart': {
            $sessionId = getSessionId();
            $stmt = $pdo->prepare("SELECT c.*, p.name, p.price, p.currency, p.admin_id, p.images, p.stock, p.allow_backorder, p.is_active, pv.name as variant_name, pv.price as variant_price FROM cart c JOIN products p ON c.product_id=p.id LEFT JOIN product_variants pv ON c.variant_id=pv.id AND pv.product_id=p.id WHERE c.session_id=? AND (c.customer_id=? OR c.customer_id IS NULL) ORDER BY c.created_at DESC");
            $stmt->execute([$sessionId, $user['id'] ?? null]);
            $items = $stmt->fetchAll();
            $subtotal = 0;
            foreach ($items as &$item) {
                $item['images'] = json_decode($item['images'] ?? '[]', true) ?: [];
                $item['line_total'] = (float)($item['variant_price'] ?? $item['price']) * (int)$item['quantity'];
                $subtotal += $item['line_total'];
            }
            unset($item);
            $owner=$items[0]['admin_id'] ?? 'global';
            $currency=$items[0]['currency'] ?? 'USD';
            $taxRate=(float)get_setting('shop_tax_rate',0,$owner);
            $tax=round($subtotal*$taxRate/100,2);
            $shipping=$items ? round((float)get_setting('shop_shipping_cost',0,$owner),2) : 0;
            jsonResponse(['items'=>$items,'subtotal'=>round($subtotal,2),'item_count'=>count($items),'currency'=>$currency,'tax_rate'=>$taxRate,'tax'=>$tax,'shipping_cost'=>$shipping,'total'=>round($subtotal+$tax+$shipping,2)]);
        }
        case 'add_to_cart': {
            $sessionId = getSessionId();
            $productId = $input['product_id'] ?? '';
            $variantId = $input['variant_id'] ?? null;
            $quantity = max(1, (int)($input['quantity'] ?? 1));
            $prod = $pdo->prepare("SELECT * FROM products WHERE id=? AND is_active=1 AND status='published'");
            $prod->execute([$productId]);
            $prod = $prod->fetch();
            if (!$prod) jsonError('Product not found');
            $otherStore=$pdo->prepare('SELECT COUNT(*) FROM cart c JOIN products p ON p.id=c.product_id WHERE c.session_id=? AND (p.admin_id<>? OR p.currency<>?)');
            $otherStore->execute([$sessionId,$prod['admin_id'],$prod['currency']]);
            if ($otherStore->fetchColumn()) jsonError('Your cart contains another store or currency. Finish or clear that cart first.');
            if ($variantId) {
                $variant = $pdo->prepare('SELECT id FROM product_variants WHERE id=? AND product_id=?');
                $variant->execute([$variantId,$productId]);
                if (!$variant->fetchColumn()) jsonError('Invalid product variant');
            }
            if ((int)$prod['stock'] < $quantity && !$prod['allow_backorder']) jsonError("Only {$prod['stock']} in stock");
            $exists = $pdo->prepare("SELECT id,quantity FROM cart WHERE session_id=? AND product_id=? AND (variant_id=? OR (variant_id IS NULL AND ? IS NULL))");
            $exists->execute([$sessionId, $productId, $variantId, $variantId]);
            $existing = $exists->fetch();
            if ($existing) {
                $newQty = $existing['quantity'] + $quantity;
                if (!$prod['allow_backorder'] && $newQty > (int)$prod['stock']) $newQty = (int)$prod['stock'];
                $pdo->prepare("UPDATE cart SET quantity=? WHERE id=?")->execute([$newQty, $existing['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO cart (session_id,customer_id,product_id,variant_id,quantity) VALUES (?,?,?,?,?)");
                $stmt->execute([$sessionId, $user['id'] ?? null, $productId, $variantId, $quantity]);
            }
            jsonResponse(['added' => true]);
        }

        case 'update_cart': {
            $id = $input['id'] ?? '';
            $quantity = (int)($input['quantity'] ?? 0);
            if ($quantity <= 0) { $pdo->prepare("DELETE FROM cart WHERE id=? AND session_id=?")->execute([$id,getSessionId()]); jsonResponse(['removed' => true]); }
            $q=$pdo->prepare('SELECT p.stock,p.allow_backorder FROM cart c JOIN products p ON p.id=c.product_id WHERE c.id=? AND c.session_id=?');
            $q->execute([$id,getSessionId()]); $product=$q->fetch();
            if (!$product) jsonError('Cart item not found',404);
            if (!$product['allow_backorder'] && $quantity>(int)$product['stock']) jsonError('Requested quantity exceeds available stock');
            $pdo->prepare('UPDATE cart SET quantity=? WHERE id=? AND session_id=?')->execute([$quantity,$id,getSessionId()]);
            jsonResponse(['updated' => true]);
        }

        case 'remove_from_cart': {
            $id = $input['id'] ?? '';
            $pdo->prepare("DELETE FROM cart WHERE id=? AND session_id=?")->execute([$id,getSessionId()]);
            jsonResponse(['removed' => true]);
        }

        case 'clear_cart': {
            $sessionId = getSessionId();
            $pdo->prepare("DELETE FROM cart WHERE session_id=?")->execute([$sessionId]);
            jsonResponse(['cleared' => true]);
        }

        case 'wishlist_add': {
            $sessionId = getSessionId();
            $productId = $input['product_id'] ?? '';
            $stmt = $pdo->prepare("INSERT IGNORE INTO wishlist (session_id,customer_id,product_id) VALUES (?,?,?)");
            $stmt->execute([$sessionId, $user['id'] ?? null, $productId]);
            jsonResponse(['added' => true]);
        }

        case 'wishlist_remove': {
            $sessionId = getSessionId();
            $pdo->prepare("DELETE FROM wishlist WHERE session_id=? AND product_id=?")->execute([$sessionId, $input['product_id']]);
            jsonResponse(['removed' => true]);
        }

        case 'get_wishlist': {
            $sessionId = getSessionId();
            $stmt = $pdo->prepare("SELECT w.*, p.name, p.price, p.compare_price, p.images, p.stock, p.is_active, p.status FROM wishlist w JOIN products p ON w.product_id=p.id WHERE w.session_id=? AND (w.customer_id=? OR w.customer_id IS NULL) ORDER BY w.created_at DESC");
            $stmt->execute([$sessionId, $user['id'] ?? null]);
            $items = $stmt->fetchAll();
            foreach ($items as &$i) { $i['images'] = json_decode($i['images'] ?? '[]', true) ?: []; }
            jsonResponse(['items' => $items]);
        }

        case 'add_review': {
            $productId = $input['product_id'] ?? '';
            $rating = (int)($input['rating'] ?? 0);
            if ($rating < 1 || $rating > 5) jsonError('Rating must be 1-5');
            $stmt = $pdo->prepare("INSERT INTO product_reviews (product_id,customer_name,customer_email,rating,title,review) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$productId, $input['customer_name'] ?? ($user['name'] ?? 'Customer'), $input['customer_email'] ?? '', $rating, $input['title'] ?? '', $input['review'] ?? '']);
            jsonResponse(['review_id' => $pdo->lastInsertId()]);
        }

        case 'list_reviews_admin': {
            $productId = $input['product_id'] ?? '';
            $where = 'p.admin_id=?'; $params = [$adminId];
            if ($productId) { $where .= ' AND product_id=?'; $params[] = $productId; }
            $stmt = $pdo->prepare("SELECT r.*, p.name as product_name FROM product_reviews r LEFT JOIN products p ON r.product_id=p.id WHERE $where ORDER BY created_at DESC LIMIT 100");
            $stmt->execute($params);
            jsonResponse(['reviews' => $stmt->fetchAll()]);
        }

        case 'approve_review': {
            $id = $input['id'] ?? '';
            $stmt = $pdo->prepare("UPDATE product_reviews r JOIN products p ON r.product_id=p.id SET r.is_approved=1 WHERE r.id=? AND p.admin_id=?");
            $stmt->execute([$id, $adminId]);
            if ($stmt->rowCount() === 0) jsonError('Review not found', 404);
            jsonResponse(['approved' => true]);
        }

        case 'delete_review': {
            $id = $input['id'] ?? '';
            $stmt = $pdo->prepare("DELETE r FROM product_reviews r JOIN products p ON r.product_id=p.id WHERE r.id=? AND p.admin_id=?");
            $stmt->execute([$id, $adminId]);
            if ($stmt->rowCount() === 0) jsonError('Review not found', 404);
            jsonResponse(['deleted' => true]);
        }
        case 'create_order': {
            if (($input['payment_method'] ?? 'cash') !== 'cash') jsonError('Only cash on delivery is available for this checkout.');
            if (trim($input['customer_name'] ?? '') === '' || !filter_var($input['customer_email'] ?? '', FILTER_VALIDATE_EMAIL)) jsonError('Name and valid email required');
            $pdo->beginTransaction();
            $sessionId = getSessionId();
            $stmt = $pdo->prepare("SELECT c.*, p.name, p.admin_id, p.currency, p.status, p.price, p.stock, p.allow_backorder, p.is_active, p.slug, p.images, p.is_digital, pv.name as variant_name, pv.price as variant_price FROM cart c JOIN products p ON c.product_id=p.id LEFT JOIN product_variants pv ON c.variant_id=pv.id AND pv.product_id=p.id WHERE c.session_id=? AND (c.customer_id=? OR c.customer_id IS NULL) FOR UPDATE");
            $stmt->execute([$sessionId, $user['id'] ?? null]);
            $cartItems = $stmt->fetchAll();
            if (empty($cartItems)) jsonError('Cart is empty');
            $owners = array_unique(array_column($cartItems, 'admin_id'));
            $currencies = array_unique(array_column($cartItems, 'currency'));
            if (count($owners) !== 1 || count($currencies) !== 1) jsonError('Checkout one store and currency at a time');
            $adminId = $cartItems[0]['admin_id'];
            $orderCurrency = $cartItems[0]['currency'];
            // 1.14.3 checkout flow settings (per store, Settings > Checkout).
            if ((string)get_setting('checkout_guest', '1', $adminId) === '0' && empty($user['id'])) jsonError('Login is required to check out at this store');
            if ((string)get_setting('checkout_terms_required', '0', $adminId) === '1' && empty($input['terms_accepted'])) jsonError('Please accept the terms to check out');
            foreach ($cartItems as $item) {
                if (!$item['is_active'] || $item['status'] !== 'published') jsonError('Product unavailable');
                if ((int)$item['stock'] < (int)$item['quantity'] && !$item['allow_backorder']) jsonError("Insufficient stock: {$item['name']}");
            }
            $shippingAddress=$input['shipping_address'] ?? [];
            if (!is_array($shippingAddress)) jsonError('Invalid shipping address');
            $physical=(bool)array_filter($cartItems,static fn($item)=>!$item['is_digital']);
            if ($physical && (!is_string($shippingAddress['address'] ?? null) || trim($shippingAddress['address'])==='' || !is_string($shippingAddress['city'] ?? null) || trim($shippingAddress['city'])==='')) jsonError('Shipping address and city are required for physical products');
            $subtotal = 0;
            $orderItems = [];
            foreach ($cartItems as $item) {
                $price = (float)($item['variant_price'] ?? $item['price']);
                $lineTotal = $price * (int)$item['quantity'];
                $subtotal += $lineTotal;
                $orderItems[] = ['product_id'=>$item['product_id'],'variant_id'=>$item['variant_id']??null,'name'=>$item['name'],'variant_name'=>$item['variant_name']??'','price'=>$price,'quantity'=>(int)$item['quantity'],'line_total'=>$lineTotal,'image'=>(json_decode($item['images']??'[]',true)?:[])[0]??''];
            }
            $discount = 0; $couponId = null; $couponCode = $input['coupon_code'] ?? '';
            if ($couponCode) {
                $stmt = $pdo->prepare("SELECT * FROM coupons WHERE code=? AND admin_id=? AND is_active=1 AND (expires_at IS NULL OR expires_at>NOW()) AND (usage_limit IS NULL OR used_count<usage_limit) FOR UPDATE");
                $stmt->execute([strtoupper($couponCode),$adminId]);
                $coupon = $stmt->fetch();
                if ($coupon) {
                    if ($coupon['type']==='percentage') { $discount=$subtotal*($coupon['value']/100); if($coupon['max_discount']) $discount=min($discount,$coupon['max_discount']); }
                    elseif ($coupon['type']==='fixed_amount') { $discount=min($coupon['value'],$subtotal); }
                    $couponId = $coupon['id'];
                    $pdo->prepare("UPDATE coupons SET used_count=used_count+1 WHERE id=? AND admin_id=?")->execute([$couponId,$adminId]);
                }
            }
            $taxRate = (float)get_setting('shop_tax_rate', 0, $adminId);
            $taxAmount = round(($subtotal - $discount) * ($taxRate / 100),2);
            $shippingCost = round((float)get_setting('shop_shipping_cost', 0, $adminId),2);
            $total = $subtotal - $discount + $taxAmount + $shippingCost;
            $orderNumber = 'ORD-' . strtoupper(substr(uniqid(), -8)) . '-' . date('ymd');
            $stmt = $pdo->prepare("INSERT INTO orders (id,admin_id,order_number,customer_id,customer_name,customer_email,customer_phone,items,subtotal,discount_amount,coupon_id,coupon_code,tax,tax_rate,shipping_cost,total,currency,status,payment_status,shipping_address,billing_address,notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $orderId = generate_token();
            $stmt->execute([$orderId,$adminId,$orderNumber,$user['id']??null,$input['customer_name'],$input['customer_email'],$input['customer_phone']??'',json_encode($orderItems),$subtotal,$discount,$couponId,$couponCode?:null,$taxAmount,$taxRate,$shippingCost,$total,$orderCurrency,'pending','pending',json_encode($input['shipping_address']??[]),json_encode($input['billing_address']??[]),$input['notes']??'']);
            $pdo->prepare("UPDATE orders SET payment_method='cash' WHERE id=? AND admin_id=?")->execute([$orderId, $adminId]);
            foreach ($cartItems as $item) {
                $pdo->prepare("UPDATE products SET stock=stock-? WHERE id=? AND admin_id=?")->execute([(int)$item['quantity'],$item['product_id'],$adminId]);
                // V1.4: keep POS/inventory stock_quantity in step with shop stock.
                $pdo->prepare("UPDATE products SET stock_quantity=stock WHERE id=? AND admin_id=?")->execute([$item['product_id'],$adminId]);
                $pdo->prepare("INSERT INTO stock_movements (admin_id,item_id,type,quantity,reference_type,reference_id,notes) VALUES (?,?,?,?,?,?,?)")->execute([$adminId,$item['product_id'],'sale',-(int)$item['quantity'],'order',$orderId,'Order: '.$orderNumber]);
            }
            $sessionId = getSessionId();
            $pdo->prepare("DELETE FROM cart WHERE session_id=?")->execute([$sessionId]);
            $pdo->prepare("INSERT INTO notifications (id,admin_id,type,title,message,data) VALUES (?,?,?,?,?,?)")->execute([generate_token(),$adminId,'system','New Order Received',"Order $orderNumber placed",json_encode(['order_id'=>$orderId])]);
            $pdo->commit();
            jsonResponse(['order_id'=>$orderId,'order_number'=>$orderNumber,'total'=>round($total,2),'currency'=>$orderCurrency,'formatted_total'=>fmtCurrency($total,$orderCurrency),'status'=>'pending']);
        }

        case 'list_orders': {
            $page = max(1, (int)($input['page'] ?? 1));
            $limit = min(50, (int)($input['limit'] ?? 25));
            $offset = ($page - 1) * $limit;
            $status = $input['status'] ?? ''; $paymentStatus = $input['payment_status'] ?? '';
            $where = ["admin_id=?"]; $params = [$adminId];
            if ($status) { $where[] = "status=?"; $params[] = $status; }
            if ($paymentStatus) { $where[] = "payment_status=?"; $params[] = $paymentStatus; }
            $whereSql = implode(' AND ', $where);
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE $whereSql");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE $whereSql ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
            $stmt->execute($params);
            $orders = $stmt->fetchAll();
            foreach ($orders as &$o) {
                $o['items'] = json_decode($o['items'] ?? '[]', true) ?: [];
                $o['shipping_address'] = json_decode($o['shipping_address'] ?? '{}', true) ?: [];
                $o['billing_address'] = json_decode($o['billing_address'] ?? '{}', true) ?: [];
                $o['formatted_total'] = fmtCurrency($o['total'], $o['currency'] ?? 'USD');
            }
            jsonResponse(['orders' => $orders, 'total' => $total, 'page' => $page]);
        }

        case 'get_order': {
            $id = $input['id'] ?? '';
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id=? AND admin_id=?");
            $stmt->execute([$id, $adminId]);
            $order = $stmt->fetch();
            if (!$order) jsonError('Order not found', 404);
            $order['items'] = json_decode($order['items'] ?? '[]', true) ?: [];
            $order['shipping_address'] = json_decode($order['shipping_address'] ?? '{}', true) ?: [];
            $order['billing_address'] = json_decode($order['billing_address'] ?? '{}', true) ?: [];
            jsonResponse(['order' => $order]);
        }

        case 'update_order': {
            $id = $input['id'] ?? '';
            // Schema ENUMs (database/schema_current.sql, orders table):
            // status: pending/processing/shipped/delivered/cancelled/refunded
            // payment_status: pending/paid/failed/refunded.
            // Anything else previously passed straight through and failed in
            // strict MySQL mode (or silently corrupted the row), and the UI
            // offered 'confirmed', which the ENUM does not contain at all.
            if (isset($input['status']) && !in_array($input['status'], ['pending','processing','shipped','delivered','cancelled','refunded'], true)) jsonError('Invalid order status', 422);
            if (isset($input['payment_status']) && !in_array($input['payment_status'], ['pending','paid','failed','refunded'], true)) jsonError('Invalid payment status', 422);
            $allowed = ['status','payment_status','payment_method','payment_id','tracking_number','shipping_method','notes','admin_notes'];
            $updates = []; $params = [];
            foreach ($allowed as $f) { if (isset($input[$f])) { $updates[] = "$f=?"; $params[] = $input[$f]; } }
            if (empty($updates)) jsonError('Nothing to update', 400);
            $params[] = $id;
            // Existence check, not rowCount: updating an order to the value it
            // already has affects 0 rows in MySQL and must not 404.
            $chk = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE id=? AND admin_id=?");
            $chk->execute([$id, $adminId]);
            if ((int)$chk->fetchColumn() === 0) jsonError('Order not found', 404);
            $pdo->prepare("UPDATE orders SET " . implode(',', $updates) . " WHERE id=? AND admin_id=?")->execute($params);
            jsonResponse(['updated' => true]);
        }

        case 'delete_order': {
            $id = $input['id'] ?? '';
            $stmt = $pdo->prepare("DELETE FROM orders WHERE id=? AND admin_id=?");
            $stmt->execute([$id, $adminId]);
            if ($stmt->rowCount() === 0) jsonError('Order not found', 404);
            jsonResponse(['deleted' => true]);
        }

        case 'create_coupon': {
            $stmt = $pdo->prepare("INSERT INTO coupons (admin_id,code,type,value,min_amount,max_discount,usage_limit,usage_limit_per_customer,applies_to,product_ids,category_ids,starts_at,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$adminId,strtoupper($input['code']),$input['type']??'percentage',$input['value']??0,$input['min_amount']??null,$input['max_discount']??null,$input['usage_limit']??null,$input['usage_limit_per_customer']??1,$input['applies_to']??'all',json_encode($input['product_ids']??[]),json_encode($input['category_ids']??[]),$input['starts_at']??null,$input['expires_at']??null]);
            jsonResponse(['id' => $pdo->lastInsertId()]);
        }

        case 'update_coupon': {
            $id = $input['id'] ?? '';
            $allowed = ['code','type','value','min_amount','max_discount','usage_limit','usage_limit_per_customer','is_active','applies_to','product_ids','category_ids','starts_at','expires_at'];
            $updates = []; $params = [];
            foreach ($allowed as $f) { if (isset($input[$f])) { $updates[] = "$f=?"; $params[] = in_array($f,['product_ids','category_ids']) ? json_encode($input[$f]) : $input[$f]; } }
            $params[] = $id; $params[] = $adminId;
            $chk = $pdo->prepare("SELECT COUNT(*) FROM coupons WHERE id=? AND admin_id=?");
            $chk->execute([$id, $adminId]);
            if ((int)$chk->fetchColumn() === 0) jsonError('Coupon not found', 404);
            $pdo->prepare("UPDATE coupons SET " . implode(',', $updates) . " WHERE id=? AND admin_id=?")->execute($params);
            jsonResponse(['updated' => true]);
        }

        case 'delete_coupon': {
            $id = $input['id'] ?? '';
            $stmt = $pdo->prepare("DELETE FROM coupons WHERE id=? AND admin_id=?");
            $stmt->execute([$id, $adminId]);
            if ($stmt->rowCount() === 0) jsonError('Coupon not found', 404);
            jsonResponse(['deleted' => true]);
        }

        case 'list_coupons_admin': {
            $stmt = $pdo->prepare("SELECT * FROM coupons WHERE admin_id=? ORDER BY created_at DESC");
            $stmt->execute([$adminId]);
            jsonResponse(['coupons' => $stmt->fetchAll()]);
        }

        case 'create_shipping_zone': {
            $stmt = $pdo->prepare("INSERT INTO shipping_zones (admin_id,name,countries,states,cities,zip_codes,method,cost,free_shipping_threshold) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$adminId,$input['name'],json_encode($input['countries']??[]),json_encode($input['states']??[]),json_encode($input['cities']??[]),json_encode($input['zip_codes']??[]),$input['method']??'flat_rate',$input['cost']??0,$input['free_shipping_threshold']??null]);
            jsonResponse(['id' => $pdo->lastInsertId()]);
        }

        case 'list_shipping_zones': {
            $stmt = $pdo->prepare("SELECT * FROM shipping_zones WHERE admin_id=? ORDER BY sort_order ASC");
            $stmt->execute([$adminId]);
            jsonResponse(['zones' => $stmt->fetchAll()]);
        }

        case 'check_stock': {
            $productId = $input['product_id'] ?? '';
            $qty = (int)($input['quantity'] ?? 1);
            $q = $pdo->prepare("SELECT stock, allow_backorder FROM products WHERE id=?");
            $q->execute([$productId]);
            $p = $q->fetch();
            if (!$p) jsonError('Product not found', 404);
            jsonResponse(['in_stock'=>(int)$p['stock']>=$qty||$p['allow_backorder'],'available'=>(int)$p['stock'],'requested'=>$qty,'backorder_allowed'=>(bool)$p['allow_backorder']]);
        }

        case 'shop_stats': {
            $days = (int)($input['days'] ?? 30);
            $since = date('Y-m-d H:i:s', strtotime("-$days days"));
            $orderStats = $pdo->prepare("SELECT COUNT(*) as cnt, SUM(total) as rev FROM orders WHERE admin_id=? AND created_at>=?");
            $orderStats->execute([$adminId, $since]);
            $orderStats = $orderStats->fetch();
            $productStats = $pdo->prepare("SELECT COUNT(*) as cnt, SUM(stock) as total_stock FROM products WHERE admin_id=?");
            $productStats->execute([$adminId]);
            $productStats = $productStats->fetch();
            $lowStmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE admin_id=? AND stock<=low_stock_threshold AND track_inventory=1");
            $lowStmt->execute([$adminId]);
            $lowStock = (int)$lowStmt->fetchColumn();
            $revStmt = $pdo->prepare("SELECT DATE(created_at) as day, SUM(total) as revenue, COUNT(*) as orders FROM orders WHERE admin_id=? AND created_at>=? GROUP BY DATE(created_at) ORDER BY day ASC");
            $revStmt->execute([$adminId, $since]);
            $revenueByDay = $revStmt->fetchAll();
            jsonResponse([
                'orders_count'=>(int)$orderStats['cnt'], 'revenue'=>(float)($orderStats['rev']??0),
                'products_count'=>(int)$productStats['cnt'], 'low_stock_count'=>$lowStock,
                'revenue_by_day'=>$revenueByDay
            ]);
        }

        default:
            jsonError("Invalid action: $action");
    }

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Shop API: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error']);
}
