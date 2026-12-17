<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/inventory.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
Database::getConnection();
guard_api();
$action = $_GET['action'] ?? '';
switch ($action) {
    case 'barcode_scan':
        $code = $_GET['barcode'] ?? $_POST['barcode'] ?? '';
        $stmt = Database::getConnection()->prepare("SELECT * FROM products WHERE admin_id = ? AND (barcode = ? OR sku = ?) AND is_active=1 LIMIT 1");
        $stmt->execute([require_auth()['id'], $code, $code]);
        $item = $stmt->fetch();
        if ($item) echo json_encode(['success' => true, 'item' => $item]);
        else echo json_encode(['success' => false, 'error' => 'Product not found']);
        break;
    case 'products':
        $items = Inventory::items(Database::getConnection(), ['limit' => 500]);
        echo json_encode(['success' => true, 'products' => $items]);
        break;
    default:
        echo json_encode(['success' => false, 'error' => 'Unknown action']);
}
