<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/page-slugs.php';
$pdo = Database::getConnection();
$user = require_auth();
guard_api();
header('Content-Type: application/json');

// Ensure admin only
if (!in_array($user['role'], ['admin', 'super_admin'], true)) json_response(['error' => 'Admin only'], 403);

$data = get_json_input();

// Services CRUD
if (($_SERVER['REQUEST_METHOD'] === 'GET') && (($_GET['resource'] ?? '') === 'services')) {
    $options = ['options'=>['min_range'=>1,'max_range'=>2147483647]];
    $page = filter_var($_GET['page'] ?? 1,FILTER_VALIDATE_INT,$options);
    $per = filter_var($_GET['per_page'] ?? 20,FILTER_VALIDATE_INT,$options);
    if ($page === false || $per === false) json_response(['error'=>'page and per_page must be positive integers'],422);
    $per = min(50,$per);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM services WHERE admin_id=? AND deleted_at IS NULL');
        $stmt->execute([$user['id']]); $total = (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT * FROM services WHERE admin_id=? AND deleted_at IS NULL ORDER BY sort_order,name,id LIMIT ? OFFSET ?');
        $stmt->bindValue(1,$user['id']); $stmt->bindValue(2,$per,PDO::PARAM_INT); $stmt->bindValue(3,($page-1)*$per,PDO::PARAM_INT);
        $stmt->execute(); $rows = $stmt->fetchAll();
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Admin service listing failed: '.$error->getMessage());
        json_response(['error'=>'Service listing is unavailable'],500);
    }
    json_response(['data'=>$rows,'pagination'=>['page'=>$page,'per_page'=>$per,'total'=>$total,'total_pages'=>(int)ceil($total/$per)]]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($data['resource'] ?? '') === 'services') {
    verify_csrf();
    $id = generate_token(16);
    $pdo->prepare("INSERT INTO services (id, admin_id, name, description, duration, price, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?)")->execute([
        $id, $user['id'], $data['name'], $data['description'] ?? '', $data['duration'] ?? 30, $data['price'] ?? 0, $data['is_active'] ?? 1, $data['sort_order'] ?? 0
    ]);
    audit_log($user['id'], 'service.create', 'service', $id);
    json_response(['id' => $id]);
}
if ($_SERVER['REQUEST_METHOD'] === 'PUT' && preg_match('#/services/([^/]+)$#', $_SERVER['PATH_INFO'] ?? '', $m)) {
    verify_csrf();
    $id = $m[1];
    $set = []; $params = [];
    foreach (['name','description','duration','price','is_active','sort_order'] as $f) { if (isset($data[$f])) { $set[] = "$f=?"; $params[] = $data[$f]; } }
    if ($set) { $params[] = $id; $params[] = $user['id']; $pdo->prepare("UPDATE services SET " . implode(',', $set) . " WHERE id=? AND admin_id=?")->execute($params); }
    json_response(['message' => 'Updated']);
}
if ($_SERVER['REQUEST_METHOD'] === 'DELETE' && preg_match('#/services/([^/]+)$#', $_SERVER['PATH_INFO'] ?? '', $m)) {
    verify_csrf();
    $id = $m[1];
    $pdo->prepare("UPDATE services SET deleted_at=NOW() WHERE id=? AND admin_id=?")->execute([$id, $user['id']]);
    audit_log($user['id'], 'service.delete', 'service', $id);
    json_response(['message' => 'Deleted']);
}

// Staff CRUD
if (($_SERVER['REQUEST_METHOD'] === 'GET') && (($_GET['resource'] ?? '') === 'staff')) {
    $stmt = $pdo->prepare("SELECT * FROM staff WHERE admin_id = ? AND deleted_at IS NULL ORDER BY sort_order, name");
    $stmt->execute([$user['id']]); json_response(['data' => $stmt->fetchAll()]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($data['resource'] ?? '') === 'staff') {
    verify_csrf();
    $id = generate_token(16);
    $pdo->prepare("INSERT INTO staff (id, admin_id, name, email, phone, color, bio, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?,?)")->execute([
        $id, $user['id'], $data['name'], $data['email'] ?? '', $data['phone'] ?? '', $data['color'] ?? '#2563eb', $data['bio'] ?? '', $data['is_active'] ?? 1, $data['sort_order'] ?? 0
    ]);
    json_response(['id' => $id]);
}
if ($_SERVER['REQUEST_METHOD'] === 'PUT' && preg_match('#/staff/([^/]+)$#', $_SERVER['PATH_INFO'] ?? '', $m)) {
    verify_csrf();
    $id = $m[1];
    $set = []; $params = [];
    foreach (['name','email','phone','color','bio','is_active','sort_order'] as $f) { if (isset($data[$f])) { $set[] = "$f=?"; $params[] = $data[$f]; } }
    if ($set) { $params[] = $id; $params[] = $user['id']; $pdo->prepare("UPDATE staff SET " . implode(',', $set) . " WHERE id=? AND admin_id=?")->execute($params); }
    json_response(['message' => 'Updated']);
}
if ($_SERVER['REQUEST_METHOD'] === 'DELETE' && preg_match('#/staff/([^/]+)$#', $_SERVER['PATH_INFO'] ?? '', $m)) {
    verify_csrf();
    $id = $m[1];
    $pdo->prepare("UPDATE staff SET deleted_at=NOW() WHERE id=? AND admin_id=?")->execute([$id, $user['id']]);
    json_response(['message' => 'Deleted']);
}

// Pages CRUD
if (($_SERVER['REQUEST_METHOD'] === 'GET') && (($_GET['resource'] ?? '') === 'pages')) {
    $stmt = $pdo->prepare("SELECT * FROM pages WHERE admin_id = ? AND deleted_at IS NULL ORDER BY created_at DESC");
    $stmt->execute([$user['id']]); json_response(['data' => $stmt->fetchAll()]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($data['resource'] ?? '') === 'pages') {
    verify_csrf();
    $title = $data['title'] ?? '';
    if (!is_string($title) || trim($title) === '' || mb_strlen($title)>200) json_response(['error'=>'Page title is required (maximum 200 characters)'],422);
    $content = $data['content'] ?? [];
    try { if (is_string($content)) $content = json_decode($content,true,64,JSON_THROW_ON_ERROR); }
    catch (JsonException) { json_response(['error'=>'Page content must be valid JSON blocks'],422); }
    if (!is_array($content) || !array_is_list($content) || array_filter($content,static fn($block)=>!is_array($block))) json_response(['error'=>'Page content must be a list of blocks'],422);
    $encoded = json_encode($content,JSON_THROW_ON_ERROR);
    if (strlen($encoded)>1048576) json_response(['error'=>'Page content exceeds the supported size'],422);
    $status = $data['status'] ?? 'draft';
    $flag = filter_var($data['is_published'] ?? false,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
    if (!in_array($status,['draft','published'],true) || $flag === null) json_response(['error'=>'Invalid publication status'],422);
    $published = $status === 'published' || $flag;
    if ($published && !$content) json_response(['error'=>'Add page content before publishing'],422);
    $id = generate_token(16);
    try {
        $slug = ensure_unique_slug($pdo,$title,$user['id']);
        $pdo->prepare('INSERT INTO pages (id,admin_id,title,slug,content,status,is_published,published_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$id,$user['id'],trim($title),$slug,$encoded,$published ? 'published' : 'draft',(int)$published,$published ? now() : null]);
    } catch (DomainException $error) { json_response(['error'=>$error->getMessage()],409);
    } catch (Throwable $error) { error_log('Legacy page creation failed: '.$error->getMessage()); json_response(['error'=>'Page could not be saved'],500); }
    json_response(['id' => $id, 'slug' => $slug]);
}
if ($_SERVER['REQUEST_METHOD'] === 'PUT' && preg_match('#/pages/([^/]+)$#', $_SERVER['PATH_INFO'] ?? '', $m)) {
    verify_csrf();
    $id = $m[1];
    $set = []; $params = [];
    foreach (['title','content','status','is_published'] as $f) { if (isset($data[$f])) { $set[] = "$f=?"; $params[] = $data[$f]; } }
    if ($set) { $params[] = $id; $params[] = $user['id']; $pdo->prepare("UPDATE pages SET " . implode(',', $set) . " WHERE id=? AND admin_id=?")->execute($params); }
    json_response(['message' => 'Updated']);
}
if ($_SERVER['REQUEST_METHOD'] === 'DELETE' && preg_match('#/pages/([^/]+)$#', $_SERVER['PATH_INFO'] ?? '', $m)) {
    verify_csrf();
    $id = $m[1];
    $pdo->prepare("UPDATE pages SET deleted_at=NOW() WHERE id=? AND admin_id=?")->execute([$id, $user['id']]);
    json_response(['message' => 'Deleted']);
}

// Dashboard stats
if (($_SERVER['REQUEST_METHOD'] === 'GET') && (($_GET['resource'] ?? '') === 'dashboard')) {
    $period = $_GET['period'] ?? 'week';
    if (!is_string($period) || !in_array($period,['day','week','month','year'],true)) json_response(['error'=>'Invalid dashboard period'],422);
    $since = match($period) { 'day' => '1 DAY', 'week' => '7 DAY', 'month' => '30 DAY', 'year' => '365 DAY' };
    $stats = [];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE admin_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL {$since})");
    $stmt->execute([$user['id']]);
    $stats['bookings_total'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE admin_id = ? AND status = 'pending' AND created_at >= DATE_SUB(NOW(), INTERVAL {$since})");
    $stmt->execute([$user['id']]);
    $stats['bookings_pending'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE admin_id = ? AND status = 'completed' AND created_at >= DATE_SUB(NOW(), INTERVAL {$since})");
    $stmt->execute([$user['id']]);
    $stats['bookings_completed'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM pages WHERE admin_id = ? AND is_published = 1");
    $stmt->execute([$user['id']]);
    $stats['pages_published'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM contacts WHERE admin_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL {$since})");
    $stmt->execute([$user['id']]);
    $stats['contacts'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM chat_sessions WHERE admin_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL {$since})");
    $stmt->execute([$user['id']]);
    $stats['chats'] = (int)$stmt->fetchColumn();

    // Chart data
    $chart = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $c = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE admin_id = ? AND date = ?");
        $c->execute([$user['id'], $d]);
        $chart[] = ['date' => $d, 'count' => (int)$c->fetchColumn()];
    }
    $stats['chart'] = $chart;
    json_response($stats);
}

json_response(['error' => 'Not found'], 404);
